<?php
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

chdir(dirname(__DIR__));
require 'include/functions.php';
require 'include/locations.php';

$options = getopt('', ['days::', 'limit::']);
$days = max(1, (int) ($options['days'] ?? 30));
$limit = max(1, (int) ($options['limit'] ?? 500));

$db = new mysqli(getConfig('DB_SERVER'), getConfig('DB_USER'), getConfig('DB_PASS'), getConfig('DB_NAME'));
$db->set_charset('utf8mb4');

$stmt = $db->prepare("DELETE l FROM tbl_location l WHERE l.status = 'pending' AND l.provider_fetched_at < DATE_SUB(NOW(), INTERVAL ? DAY) AND NOT EXISTS (SELECT 1 FROM tbl_property p WHERE p.location_id = l.id)");
$stmt->bind_param('i', $days);
$stmt->execute();
echo 'Removed ' . $stmt->affected_rows . " unused pending suggestions.\n";
$db->query('DELETE FROM tbl_location_cache WHERE expires_at < NOW()');

if (! placesEnabled()) {
    $stmt = $db->prepare("UPDATE tbl_location SET latitude = NULL, longitude = NULL WHERE status = 'resolved' AND provider_fetched_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
    $stmt->bind_param('i', $days);
    $stmt->execute();
    echo 'Places API not configured; cleared ' . $stmt->affected_rows . " expired coordinates.\n";
    exit(0);
}

$stmt = $db->prepare("SELECT id, google_place_id FROM tbl_location WHERE status = 'resolved' AND google_place_id IS NOT NULL AND provider_fetched_at < DATE_SUB(NOW(), INTERVAL ? DAY) ORDER BY provider_fetched_at ASC LIMIT ?");
$stmt->bind_param('ii', $days, $limit);
$stmt->execute();
$refreshed = 0;
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
    try {
        $details = placesDetails($row['google_place_id']);
    } catch (PlacesUnavailable $e) {
        fwrite(STDERR, 'Stopped at location #' . $row['id'] . ': ' . $e->getMessage() . "\n");
        $details = null;
    }
    if (! $details) {
        $update = $db->prepare('UPDATE tbl_location SET latitude = NULL, longitude = NULL, provider_fetched_at = NOW() WHERE id = ?');
        $update->bind_param('i', $row['id']);
        $update->execute();
        continue;
    }
    $lat = $details['latitude'];
    $lng = $details['longitude'];
    $update = $db->prepare('UPDATE tbl_location SET latitude = ?, longitude = ?, provider_fetched_at = NOW() WHERE id = ?');
    $update->bind_param('ddi', $lat, $lng, $row['id']);
    $update->execute();
    $refreshed++;
    usleep(100000);
}
echo "Refreshed {$refreshed} locations.\n";
