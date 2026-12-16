<?php
require dirname(dirname(__FILE__)) . "/include/reconfig.php";
require_once dirname(dirname(__FILE__)) . '/include/public_input.php';
require_once dirname(dirname(__FILE__)) . '/include/locations.php';
header("Content-type: text/json");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$raw = json_decode(file_get_contents("php://input"), true);
$raw = is_array($raw) ? $raw : [];
$data = publicBrowseInput($raw, $rstate);

$uid = (int) $data["uid"];
$keyword = is_scalar($raw['keyword'] ?? null) ? mb_substr(trim((string) $raw['keyword']), 0, 100) : '';
$country_id = $data["country_id"] ?? "";
$facility = $data['facility'] ?? [];
$price = $data['price'] ?? '';
$is_featured = $data['is_featured'] ?? '';
$isV2 = (bool) array_intersect(['location_id', 'country_code', 'scope', 'page', 'page_size'], array_keys($raw));

$invalid = static function (string $message, string $code = 'SEARCH_INVALID_PARAMS') {
    errorResponse($message, 422, $code);
};

if (! $isV2 && (($keyword === "" && $price === "" && empty($facility)) || $country_id === "")) {
    echo json_encode([
        "ResponseCode" => "401",
        "Result" => "false",
        "ResponseMsg" => "Something Went Wrong!",
        "search_data" => [
            "keyword" => $keyword,
            "price" => $price,
            "facility" => $facility,
            "uid" => (string) $uid,
            "country_id" => $country_id,
        ],
    ]);
    exit;
}

$scope = strtolower(trim((string) ($raw['scope'] ?? '')));
if (! in_array($scope, ['', 'global'], true)) {
    $invalid('scope must be "global" or omitted.');
}
$countryCode = strtoupper(trim((string) ($raw['country_code'] ?? '')));
if ($countryCode !== '' && ! preg_match('/^[A-Z]{2}$/', $countryCode)) {
    $invalid('country_code must be a two-letter ISO code.');
}
$sessionToken = locationSessionToken($raw['session_token'] ?? '');
if ($sessionToken === null) {
    $invalid('session_token may only contain letters, numbers, dashes and underscores.');
}
$numberOrZero = static function ($key) use ($raw, $invalid) {
    $value = $raw[$key] ?? 0;
    if ($value === '' || $value === null) {
        return 0;
    }
    if (! is_numeric($value) || (float) $value < 0) {
        $invalid($key . ' must be a non-negative number.');
    }
    return (float) $value;
};
$minPrice = $numberOrZero('min_price');
$maxPrice = $numberOrZero('max_price');
$rooms = (int) $numberOrZero('rooms');
$ptype = (int) $numberOrZero('ptype');
if ($minPrice > 0 && $maxPrice > 0 && $minPrice > $maxPrice) {
    $invalid('min_price cannot be greater than max_price.');
}
$page = 1;
$pageSize = 500;
if ($isV2) {
    $page = filter_var($raw['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
    $pageSize = filter_var($raw['page_size'] ?? 20, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]);
    if ($page === false || $pageSize === false) {
        $invalid('page must be 1 or more and page_size between 1 and 50.');
    }
}

try {
    $location = null;
    $locationPublicId = trim((string) ($raw['location_id'] ?? ''));
    if ($locationPublicId !== '') {
        $location = locationByPublicId($rstate, $locationPublicId);
        if (! $location) {
            $invalid('location_id was not found.', 'LOCATION_NOT_FOUND');
        }
        if ($location['status'] !== 'resolved') {
            try {
                $location = locationResolve($rstate, $location, $sessionToken);
            } catch (PlacesUnavailable $e) {
                errorResponse('Search is temporarily unavailable. Please try again.', 503, 'SEARCH_UNAVAILABLE');
            }
        }
        if ($countryCode !== '' && $location['country_code'] !== $countryCode) {
            $invalid('location_id is not in the requested country_code.', 'LOCATION_SCOPE_CONFLICT');
        }
    }
    if ($country_id !== '' && $scope !== 'global') {
        $legacyCode = locationCountryCodeForId($rstate, (int) $country_id);
        $explicitCode = $location ? (string) $location['country_code'] : $countryCode;
        if ($legacyCode !== '' && $explicitCode !== '' && $legacyCode !== $explicitCode) {
            $invalid('country_id conflicts with the requested location or country_code. Send scope "global" or drop country_id.', 'LOCATION_SCOPE_CONFLICT');
        }
    }

    $where = [locationVisibleSql()];
    $params = [];
    $types = '';

    if ($uid > 0) {
        $where[] = 'p.add_user_id <> ?';
        $params[] = $uid;
        $types .= 'i';
    }

    $variants = [];
    if ($location) {
        $where[] = locationScopeSql($rstate, $location, $params, $types);
    } elseif ($keyword !== '') {
        $variants = locationVariants($rstate, locationNormalize($keyword), $countryCode);
        $text = locationTextCondition($variants, ['p.title', 'p.city', 'p.address', 'p.location_input', 'pl.path_names', 'pc.title'], $params, $types);
        $facilityIds = [];
        $stmt = $rstate->prepare('SELECT id FROM tbl_facility WHERE title LIKE ?');
        $like = '%' . addcslashes($keyword, '%_\\') . '%';
        $stmt->bind_param('s', $like);
        $stmt->execute();
        $facilityResult = $stmt->get_result();
        while ($row = $facilityResult->fetch_assoc()) {
            $facilityIds[] = (int) $row['id'];
        }
        $facilitySql = array_map(static fn ($id) => 'FIND_IN_SET(' . $id . ', p.facility) > 0', $facilityIds);
        $alternatives = array_filter(array_merge([$text], $facilitySql));
        $where[] = $alternatives ? '(' . implode(' OR ', $alternatives) . ')' : '0';
    }

    if ($countryCode !== '') {
        $ids = locationCountryIds($rstate, $countryCode);
        $where[] = $ids
            ? '(pl.country_code = ? OR (p.location_id IS NULL AND p.country_id IN (' . implode(',', $ids) . ')))'
            : 'pl.country_code = ?';
        $params[] = $countryCode;
        $types .= 's';
    } elseif (! $location && $scope !== 'global' && $country_id !== '') {
        $where[] = 'p.country_id = ?';
        $params[] = (int) $country_id;
        $types .= 'i';
    }

    foreach ((array) $facility as $facilityId) {
        $where[] = 'FIND_IN_SET(?, p.facility) > 0';
        $params[] = (string) (int) $facilityId;
        $types .= 's';
    }
    foreach ([['p.price <= ?', $price !== '' ? (float) $price : 0], ['p.price <= ?', $maxPrice], ['p.price >= ?', $minPrice]] as [$sql, $value]) {
        if ($value > 0) {
            $where[] = $sql;
            $params[] = $value;
            $types .= 'd';
        }
    }
    if ($rooms > 0) {
        $where[] = 'p.beds >= ?';
        $params[] = $rooms;
        $types .= 'i';
    }
    if ($ptype > 0) {
        $where[] = 'p.ptype = ?';
        $params[] = $ptype;
        $types .= 'i';
    }
    if ($is_featured) {
        $where[] = 'p.is_featured = 1';
    }

    $from = ' FROM tbl_property p LEFT JOIN tbl_location pl ON pl.id = p.location_id LEFT JOIN tbl_country pc ON pc.id = p.country_id WHERE ' . implode(' AND ', $where);

    $stmt = $rstate->prepare('SELECT COUNT(*) AS c' . $from);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $total = (int) $stmt->get_result()->fetch_assoc()['c'];

    $offset = ($page - 1) * $pageSize;
    $stmt = $rstate->prepare('SELECT p.id, p.title, p.rate, p.pbuysell, p.plimit, p.city, p.image, p.ptype, p.price, p.address, pl.public_id AS location_public_id, pl.label AS location_label' . $from . ' ORDER BY p.is_featured DESC, p.listing_date DESC, p.id DESC LIMIT ? OFFSET ?');
    $pageParams = array_merge($params, [$pageSize, $offset]);
    $stmt->bind_param($types . 'ii', ...$pageParams);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $ids = array_map(static fn ($row) => (int) $row['id'], $rows);
    $ratings = [];
    $favourites = [];
    if ($ids) {
        $idList = implode(',', $ids);
        $result = $rstate->query("SELECT prop_id, SUM(total_rate) / COUNT(*) AS rate_rest FROM tbl_book WHERE prop_id IN ({$idList}) AND book_status = 'Completed' AND total_rate != 0 GROUP BY prop_id");
        while ($row = $result->fetch_assoc()) {
            $ratings[(int) $row['prop_id']] = number_format((float) $row['rate_rest'], 0, ".", "");
        }
        if ($uid > 0) {
            $result = $rstate->query("SELECT DISTINCT property_id FROM tbl_fav WHERE uid = {$uid} AND property_id IN ({$idList})");
            while ($row = $result->fetch_assoc()) {
                $favourites[(int) $row['property_id']] = 1;
            }
        }
    }

    $f = [];
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $f[] = [
            "id" => $row["id"],
            "title" => $row["title"],
            "rate" => $ratings[$id] ?? $row["rate"],
            "buyorrent" => $row["pbuysell"],
            "plimit" => $row["plimit"],
            "city" => $row["city"],
            "image" => $row["image"],
            "property_type" => $row["ptype"],
            "price" => $row["price"],
            "address" => $row["address"],
            "IS_FAVOURITE" => $favourites[$id] ?? 0,
            "location_id" => $row["location_public_id"],
            "location_label" => $row["location_label"],
        ];
    }

    $resolved = null;
    $candidates = [];
    $didYouMean = null;
    if ($location) {
        $resolved = locationToApi($rstate, $location);
    } elseif ($variants) {
        $useProvider = $isV2 && placesEnabled()
            && locationRateLimit($rstate, 'ambiguity|' . (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), (int) authConfig('LOCATION_SUGGEST_RATE_LIMIT', 60), 60);
        try {
            $options = locationAmbiguity($rstate, $keyword, $countryCode, $useProvider)['options'];
        } catch (Throwable $e) {
            error_log('u_search_property ambiguity check failed: ' . $e->getMessage());
            $options = [];
        }
        if (count($options) === 1) {
            $resolved = $options[0];
        } elseif (count($options) > 1) {
            $candidates = $options;
            $didYouMean = ['query' => $keyword, 'options' => $options];
        }
    }
} catch (Throwable $e) {
    error_log('u_search_property failed: ' . $e->getMessage());
    errorResponse('Search is temporarily unavailable. Please try again.', 503, 'SEARCH_UNAVAILABLE');
}

echo json_encode([
    "search_propety" => $f,
    "ResponseCode" => "200",
    "Result" => $f ? "true" : "false",
    "ResponseMsg" => $f ? "Property List Founded!" : "Search Property Not Founded!",
    "total" => $total,
    "page" => $page,
    "page_size" => $pageSize,
    "has_more" => $offset + count($f) < $total,
    "scope" => $location ? 'location' : ($countryCode !== '' ? 'country' : ($scope === 'global' || $country_id === '' ? 'global' : 'legacy_country')),
    "resolved_location" => $resolved,
    "location_candidates" => $candidates,
    "did_you_mean" => $didYouMean,
]);
exit;
