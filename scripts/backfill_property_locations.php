<?php
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

chdir(dirname(__DIR__));
require 'include/functions.php';
require 'include/locations.php';

$options = getopt('', ['batch::', 'limit::', 'dry-run', 'report', 'retry-review', 'sleep-ms::']);
$batch = max(1, min(500, (int) ($options['batch'] ?? 50)));
$limit = max(0, (int) ($options['limit'] ?? 0));
$dryRun = isset($options['dry-run']);
$sleepMs = max(0, (int) ($options['sleep-ms'] ?? 100));
$statuses = isset($options['retry-review']) ? "'unresolved','needs_review'" : "'unresolved'";

$db = new mysqli(getConfig('DB_SERVER'), getConfig('DB_USER'), getConfig('DB_PASS'), getConfig('DB_NAME'));
$db->set_charset('utf8mb4');

if (isset($options['report'])) {
    $result = $db->query("SELECT location_status, COUNT(*) AS c FROM tbl_property WHERE deleted_at IS NULL GROUP BY location_status");
    while ($row = $result->fetch_assoc()) {
        echo str_pad($row['location_status'], 14) . $row['c'] . "\n";
    }
    $result = $db->query("SELECT id, title, city, address, location_note FROM tbl_property WHERE deleted_at IS NULL AND location_status = 'needs_review' ORDER BY id");
    if ($result->num_rows) {
        echo "\nNeeds review:\n";
    }
    while ($row = $result->fetch_assoc()) {
        echo '#' . $row['id'] . ' ' . $row['title'] . ' | ' . $row['address'] . ', ' . $row['city'] . ' | ' . $row['location_note'] . "\n";
    }
    exit(0);
}

if (! placesEnabled()) {
    fwrite(STDERR, "GOOGLE_PLACES_API_KEY is not configured for this environment.\n");
    exit(1);
}

$mentions = static function (array $chain, string $text): bool {
    $padded = ' ' . locationNormalize($text) . ' ';
    foreach ($chain as $node) {
        if ($node['type'] !== 'country' && strpos($padded, ' ' . $node['name_norm'] . ' ') !== false) {
            return true;
        }
    }
    return false;
};

$priority = "(LOWER(CONCAT_WS(' ', p.city, p.address)) LIKE '%ikoyi%' OR LOWER(CONCAT_WS(' ', p.city, p.address)) LIKE '%lekki%')";
$processed = 0;
$counts = ['mapped' => 0, 'needs_review' => 0, 'unresolved' => 0];

foreach ([$priority, "NOT {$priority}"] as $pass) {
    $lastId = 0;
    while (true) {
        $sql = "SELECT p.id, p.title, p.city, p.address, p.latitude, p.longtitude, p.country_id, c.iso_code, c.title AS country_title FROM tbl_property p LEFT JOIN tbl_country c ON c.id = p.country_id WHERE p.deleted_at IS NULL AND p.location_id IS NULL AND p.location_status IN ({$statuses}) AND p.id > ? AND {$pass} ORDER BY p.id ASC LIMIT ?";
        $stmt = $db->prepare($sql);
        $stmt->bind_param('ii', $lastId, $batch);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (! $rows) {
            break;
        }
        foreach ($rows as $property) {
            if ($limit && $processed >= $limit) {
                break 3;
            }
            $lastId = (int) $property['id'];
            $processed++;
            $text = trim($property['address'] . ', ' . $property['city'], ', ');
            $countryCode = strtoupper((string) $property['iso_code']);
            $db->begin_transaction();
            try {
                $row = null;
                $ambiguous = false;
                $coords = locationValidCoordinates($property['latitude'], $property['longtitude']);
                if ($coords) {
                    $row = locationFromCoordinates($db, $coords[0], $coords[1]);
                }
                if (! $row && $text !== '') {
                    $found = locationFromAddress($db, trim($text . ', ' . $property['country_title'], ', '), $countryCode);
                    $row = $found['row'];
                    $ambiguous = $found['ambiguous'];
                }
                $resolved = ['location' => null, 'status' => 'unresolved', 'input' => mb_substr($text, 0, 512), 'note' => 'No match from the location provider.'];
                if ($row) {
                    $chain = locationAncestors($db, $row);
                    $countryMismatch = $countryCode !== '' && $row['country_code'] !== $countryCode;
                    if ($ambiguous || $countryMismatch || ! $mentions($chain, $text)) {
                        $reason = $countryMismatch ? 'country differs from listing country' : ($ambiguous ? 'several possible matches' : 'address does not mention the matched area');
                        $resolved['status'] = 'needs_review';
                        $resolved['note'] = mb_substr('Possible match: ' . $row['label'] . ' (' . $reason . ')', 0, 255);
                    } else {
                        $resolved['location'] = $row;
                        $resolved['status'] = 'mapped';
                        $resolved['note'] = null;
                    }
                }
                locationSaveForProperty($db, (int) $property['id'], $resolved);
                $dryRun ? $db->rollback() : $db->commit();
                $counts[$resolved['status']]++;
                echo '#' . $property['id'] . ' ' . $resolved['status'] . ' ' . ($resolved['location']['label'] ?? $resolved['note']) . "\n";
            } catch (PlacesUnavailable $e) {
                $db->rollback();
                fwrite(STDERR, 'Stopped at property #' . $property['id'] . ': ' . $e->getMessage() . "\n");
                exit(2);
            }
            if ($sleepMs) {
                usleep($sleepMs * 1000);
            }
        }
    }
}

echo ($dryRun ? '[dry run] ' : '') . "Processed {$processed}: {$counts['mapped']} mapped, {$counts['needs_review']} need review, {$counts['unresolved']} unresolved.\n";
