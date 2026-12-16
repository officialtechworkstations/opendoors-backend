<?php
require dirname(dirname(__FILE__)) . "/include/reconfig.php";
require_once dirname(dirname(__FILE__)) . "/include/auth.php";
require_once dirname(dirname(__FILE__)) . "/include/subscriptions.php";
require_once dirname(dirname(__FILE__)) . "/include/locations.php";
header("Content-type: text/json");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    errorResponse('Method Not Allowed. Expected POST.', 405);
}

$data = json_decode(file_get_contents("php://input"), true);
$data = is_array($data) ? $data : [];
$user_id = requireToken($data["uid"] ?? null);

$text = function ($key) use ($data) {
    return trim(strip_tags((string) ($data[$key] ?? "")));
};

$status = $text("status");
$title = $text("title");
$address = $text("address");
$description = $text("description");
$ccount = $text("ccount");
$facility = implode(",", array_filter(array_map("intval", explode(",", (string) ($data["facility"] ?? ""))), function ($id) {
    return $id > 0;
}));
$ptype = $text("ptype");
$beds = $text("beds");
$bathroom = $text("bathroom");
$sqft = $text("sqft");
$rate = $text("rate");
$latitude = $text("latitude");
$longtitude = $text("longtitude");
$mobile = $text("mobile");
$listing_date = date("Y-m-d H:i:s");
$price = $text("price");
$prop_id = (int) ($data["prop_id"] ?? 0);
$plimit = $text("plimit");
$country_id = $text("country_id");
$pbuysell = $text("pbuysell");
$party_allowed = ! empty($data['party_allowed']) ? 1 : 0;
$party_cost = (float) ($data['party_cost'] ?? 0);
$caution_fee = (float) ($data['caution_fee'] ?? 0);
$requestedLocationId = trim((string) ($data['location_id'] ?? ''));

if (
    $prop_id <= 0 or $pbuysell == "" or $country_id == "" or $plimit == "" or
    $status == "" or $title == "" or $address == "" or
    $description == "" or ($ccount == "" && $requestedLocationId === "") or $facility == "" or $ptype == "" or
    $beds == "" or $bathroom == "" or $sqft == "" or $rate == "" or $latitude == "" or
    $mobile == "" or $price == "" or ($party_allowed == 1 && ! $party_cost)) {
    $returnArr = [
        "ResponseCode" => "401",
        "Result" => "false",
        "ResponseMsg" => "Something Went Wrong!",
    ];
} else {
    $stmt = $rstate->prepare("SELECT id, status, latitude, longtitude, address, city, location_id, location_status FROM tbl_property WHERE id=? AND add_user_id=? AND deleted_at IS NULL LIMIT 1");
    $stmt->bind_param("ii", $prop_id, $user_id);
    $stmt->execute();
    $existingProperty = $stmt->get_result()->fetch_assoc();

    if ($existingProperty && (int) $status === 1 && (int) $existingProperty['status'] !== 1) {
        expireLapsedSubscription($rstate, (int) $user_id);
        $listingLimit = freeListingLimit();
        $listingCounts = hostListingCounts($rstate, (int) $user_id);
        if (! hostHasPaidEntitlement($rstate, (int) $user_id) && $listingCounts['active'] >= $listingLimit) {
            http_response_code(403);
            echo json_encode([
                'ResponseCode' => '403',
                'Result' => 'false',
                'ResponseMsg' => 'Free hosts can have up to ' . $listingLimit . ' active listings. Subscribe to a package to activate more.',
                'error_code' => 'LISTING_LIMIT_REACHED',
                'listing_limit' => $listingLimit,
                'listing_count' => $listingCounts['active'],
            ]);
            exit;
        }
    }

    if ($existingProperty) {
        if (locationValidCoordinates($latitude, $longtitude) === null) {
            errorResponse('latitude and longtitude must be valid map coordinates.', 400, 'PROPERTY_INVALID_COORDINATES');
        }
        $currentLocation = $existingProperty['location_id'] ? locationRow($rstate, (int) $existingProperty['location_id']) : null;
        $requestedLocation = $requestedLocationId !== '' ? locationByPublicId($rstate, $requestedLocationId) : null;
        $locationChanged = $existingProperty['location_status'] !== 'mapped'
            || ($requestedLocationId !== '' && (! $currentLocation || ! $requestedLocation || strpos((string) $currentLocation['path'], (string) $requestedLocation['path']) !== 0))
            || (string) $existingProperty['latitude'] !== $latitude
            || (string) $existingProperty['longtitude'] !== $longtitude
            || (string) $existingProperty['address'] !== $address
            || ($ccount !== '' && (string) $existingProperty['city'] !== $ccount);
        $location = $locationChanged ? locationForListing($rstate, $data, true) : null;
        if ($location) {
            $country_id = locationApplyCountry($rstate, $location, $country_id, true);
        }
        if ($ccount === '') {
            $ccount = $location && $location['location'] ? locationCityName($rstate, $location['location']) : (string) $existingProperty['city'];
        }

        $pbuysell = (int) $pbuysell;
        $country_id = (int) $country_id;
        $plimit = (int) $plimit;
        $status = (int) $status;
        $price = (float) $price;
        $beds = (int) $beds;
        $bathroom = (int) $bathroom;
        $sqft = (int) $sqft;
        $rate = (float) $rate;
        $ptype = (int) $ptype;

        $sql = "UPDATE tbl_property SET pbuysell=?, country_id=?, plimit=?, status=?, title=?, price=?, address=?, facility=?, description=?, beds=?, bathroom=?, sqrft=?, rate=?, ptype=?, latitude=?, longtitude=?, mobile=?, city=?, listing_date=?, party_allowed=?, party_cost=?, caution_fee=?";
        $types = "iiiisdsssiiidisssssidd";
        $values = [$pbuysell, $country_id, $plimit, $status, $title, $price, $address, $facility, $description, $beds, $bathroom, $sqft, $rate, $ptype, $latitude, $longtitude, $mobile, $ccount, $listing_date, $party_allowed, $party_cost, $caution_fee];

        if (($data["img"] ?? "0") != "0") {
            $img = $data["img"];
            $img = str_replace("data:image/png;base64,", "", $img);
            $img = str_replace(" ", "+", $img);
            $path = "images/property/" . uniqid() . ".png";
            file_put_contents(dirname(dirname(__FILE__)) . "/" . $path, base64_decode($img));

            $sql .= ", image=?";
            $types .= "s";
            $values[] = $path;
        }

        $sql .= " WHERE id=? AND add_user_id=?";
        $types .= "ii";
        $values[] = $prop_id;
        $values[] = $user_id;

        $stmt = $rstate->prepare($sql);
        $stmt->bind_param($types, ...$values);
        $stmt->execute();
        if ($location) {
            locationSaveForProperty($rstate, $prop_id, $location);
        }

        $returnArr = [
            "ResponseCode" => "200",
            "Result" => "true",
            "ResponseMsg" => "Property Update Successfully",
        ];
        if ($location) {
            $returnArr['location'] = $location['location'] ? locationToApi($rstate, $location['location']) : null;
            $returnArr['location_status'] = $location['status'];
            $returnArr['did_you_mean'] = $location['did_you_mean'];
        }
    } else {
        $returnArr = [
            "ResponseCode" => "401",
            "Result" => "false",
            "ResponseMsg" => "Edit Your Own Property!",
        ];
    }
}

echo json_encode($returnArr);
exit;
