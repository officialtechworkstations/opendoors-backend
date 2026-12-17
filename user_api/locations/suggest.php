<?php
require dirname(dirname(dirname(__FILE__))) . '/include/reconfig.php';
require_once dirname(dirname(dirname(__FILE__))) . '/include/locations.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    errorResponse('Method Not Allowed. Expected GET.', 405);
}

$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q, 'UTF-8') > 100) {
    errorResponse('Search text must be 100 characters or fewer.', 422, 'LOCATION_QUERY_TOO_LONG');
}
$limit = filter_var($_GET['limit'] ?? 10, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
if ($limit === false) {
    errorResponse('limit must be between 1 and 20.', 422, 'LOCATION_INVALID_PARAMS');
}
$countryCode = strtoupper(trim((string) ($_GET['country_code'] ?? '')));
if ($countryCode !== '' && ! preg_match('/^[A-Z]{2}$/', $countryCode)) {
    errorResponse('country_code must be a two-letter ISO code.', 422, 'LOCATION_INVALID_PARAMS');
}
$sessionToken = trim((string) ($_GET['session_token'] ?? ''));
if ($sessionToken !== '' && ! preg_match('/^[A-Za-z0-9_-]{1,64}$/', $sessionToken)) {
    errorResponse('session_token may only contain letters, numbers, dashes and underscores.', 422, 'LOCATION_INVALID_PARAMS');
}
$parent = null;
$parentPublicId = trim((string) ($_GET['parent_id'] ?? ''));
if ($parentPublicId !== '') {
    $parent = locationByPublicId($rstate, $parentPublicId);
    if (! $parent || $parent['status'] !== 'resolved') {
        errorResponse('parent_id was not found.', 422, 'LOCATION_NOT_FOUND');
    }
    if ($countryCode !== '' && $parent['country_code'] !== $countryCode) {
        errorResponse('parent_id is not in the requested country.', 422, 'LOCATION_SCOPE_CONFLICT');
    }
}

$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
if (! locationRateLimit($rstate, 'suggest|' . $ip, (int) authConfig('LOCATION_SUGGEST_RATE_LIMIT', 60), 60)) {
    header('Retry-After: 60');
    errorResponse('Too many location searches. Please wait a moment and try again.', 429, 'RATE_LIMITED');
}

$scopeSql = '';
$scopeParams = [];
$scopeTypes = '';
if ($countryCode !== '') {
    $scopeSql .= ' AND country_code = ?';
    $scopeParams[] = $countryCode;
    $scopeTypes .= 's';
}
if ($parent) {
    $scopeSql .= ' AND path LIKE ? AND id <> ?';
    $scopeParams[] = $parent['path'] . '%';
    $scopeParams[] = (int) $parent['id'];
    $scopeTypes .= 'si';
}

$candidates = [];
$norm = locationNormalize($q);

if ($norm === '') {
    $counts = [];
    $result = $rstate->query('SELECT pl.path, COUNT(*) AS c FROM tbl_property p JOIN tbl_location pl ON pl.id = p.location_id WHERE ' . locationVisibleSql() . ' GROUP BY pl.path');
    while ($result && $row = $result->fetch_assoc()) {
        foreach (array_filter(explode('/', trim($row['path'], '/'))) as $id) {
            $counts[(int) $id] = ($counts[(int) $id] ?? 0) + (int) $row['c'];
        }
    }
    if ($counts) {
        $sql = "SELECT * FROM tbl_location WHERE id IN (" . implode(',', array_keys($counts)) . ") AND type IN ('region','city','neighbourhood')" . $scopeSql;
        $stmt = $rstate->prepare($sql);
        if ($scopeTypes !== '') {
            $stmt->bind_param($scopeTypes, ...$scopeParams);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        usort($rows, static fn ($a, $b) => $counts[(int) $b['id']] <=> $counts[(int) $a['id']]);
        foreach (array_slice($rows, 0, $limit) as $row) {
            $candidates[(int) $row['id']] = ['row' => $row, 'score' => $counts[(int) $row['id']]];
        }
    }
    $providerStatus = 'not_used';
} else {
    foreach (locationVariants($rstate, $norm, $countryCode) as $variant) {
        $tokens = locationTokens($variant);
        $tokenSql = '';
        $tokenParams = [];
        if (count($tokens) > 1) {
            $tokenSql = " OR (CONCAT(' ', name_norm) LIKE ?" . str_repeat(" AND CONCAT(' ', path_names) LIKE ?", count($tokens)) . ')';
            $tokenParams[] = '% ' . $tokens[0] . '%';
            foreach ($tokens as $token) {
                $tokenParams[] = '% ' . $token . '%';
            }
        }
        $sql = "SELECT * FROM tbl_location WHERE status = 'resolved' AND merged_into IS NULL AND (name_norm LIKE ? OR name_norm LIKE ? OR path_names LIKE ?" . $tokenSql . ')' . $scopeSql . ' ORDER BY (name_norm = ?) DESC, CHAR_LENGTH(name_norm) ASC LIMIT 25';
        $params = array_merge([$variant . '%', '% ' . $variant . '%', $variant . '%'], $tokenParams, $scopeParams, [$variant]);
        $stmt = $rstate->prepare($sql);
        $stmt->bind_param('sss' . str_repeat('s', count($tokenParams)) . $scopeTypes . 's', ...$params);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $score = $row['name_norm'] === $variant ? 100 : (strpos($row['path_names'], $variant) === 0 ? 80 : (strpos($row['name_norm'], $variant) === 0 ? 60 : ($tokenSql !== '' && strpos($row['name_norm'], $tokens[0]) === 0 ? 70 : 40)));
            $id = (int) $row['id'];
            if (! isset($candidates[$id]) || $candidates[$id]['score'] < $score) {
                $candidates[$id] = ['row' => $row, 'score' => $score];
            }
        }
    }

    $providerStatus = 'disabled';
    if (placesEnabled() && ! $parent && mb_strlen($norm, 'UTF-8') >= 2) {
        $cacheKey = 'autocomplete|' . $countryCode . '|' . $norm;
        $predictions = locationCacheGet($rstate, $cacheKey);
        try {
            if ($predictions === null) {
                $predictions = placesAutocomplete($q, $countryCode, $sessionToken);
                locationCacheSet($rstate, $cacheKey, $predictions, 600);
            }
            $providerStatus = 'ok';
            $labelIndex = [];
            foreach ($candidates as $id => $candidate) {
                $labelIndex[$candidate['row']['type'] . '|' . locationNormalize(locationLabelFor(explode(',', $candidate['row']['label'])))] = $id;
            }
            foreach ($predictions as $position => $prediction) {
                $row = locationByPlaceId($rstate, $prediction['place_id']);
                $labelNorm = locationLevelForTypes($prediction['types']) . '|' . locationNormalize(locationLabelFor(array_map('trim', explode(',', $prediction['label']))));
                if (! $row && isset($labelIndex[$labelNorm]) && empty($candidates[$labelIndex[$labelNorm]]['row']['google_place_id'])) {
                    $row = $candidates[$labelIndex[$labelNorm]]['row'];
                    $stmt = $rstate->prepare('UPDATE tbl_location SET google_place_id = ? WHERE id = ? AND google_place_id IS NULL');
                    $rowId = (int) $row['id'];
                    $stmt->bind_param('si', $prediction['place_id'], $rowId);
                    $stmt->execute();
                }
                if (! $row) {
                    $row = locationPending($rstate, $prediction);
                }
                if (! $row || ($countryCode !== '' && $row['status'] === 'resolved' && $row['country_code'] !== $countryCode)) {
                    continue;
                }
                $id = (int) $row['id'];
                if (! isset($candidates[$id])) {
                    $candidates[$id] = ['row' => $row, 'score' => 50 - $position];
                }
            }
        } catch (PlacesUnavailable $e) {
            $providerStatus = 'unavailable';
        }
    }
}

$locations = [];
foreach ($candidates as $candidate) {
    $api = locationToApi($rstate, $candidate['row']);
    $api['_score'] = $candidate['score'] + ($api['has_properties'] ? 20 : 0);
    $locations[] = $api;
}
usort($locations, static function ($a, $b) {
    return [$b['_score'], $b['property_count']] <=> [$a['_score'], $a['property_count']];
});
$locations = array_slice($locations, 0, $limit);

$labelCounts = array_count_values(array_map(static fn ($l) => mb_strtolower($l['label'], 'UTF-8'), $locations));
foreach ($locations as &$location) {
    unset($location['_score']);
    if ($labelCounts[mb_strtolower($location['label'], 'UTF-8')] > 1 && $location['type']) {
        $location['label'] .= ' (' . $location['type'] . ')';
    }
}
unset($location);

if (! $locations && $providerStatus === 'unavailable') {
    errorResponse('Location suggestions are temporarily unavailable. Please try again.', 503, 'LOCATION_PROVIDER_UNAVAILABLE');
}

header('Cache-Control: private, max-age=60');
successResponse($locations ? 'Locations found.' : 'No matching locations.', [
    'locations' => $locations,
    'provider_status' => $providerStatus,
]);
