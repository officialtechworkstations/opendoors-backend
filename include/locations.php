<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/places.php';

if (! function_exists('locationNormalize')) {
    function locationVisibleSql(string $alias = 'p'): string
    {
        return "{$alias}.status = 1 AND {$alias}.deleted_at IS NULL AND {$alias}.is_sell = 0";
    }

    function locationNormalize(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        if (class_exists('Transliterator')) {
            $folded = Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
            if ($folded) {
                $result = $folded->transliterate($text);
                if (is_string($result)) {
                    $text = $result;
                }
            }
        }
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '';
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    function locationTokens(string $norm): array
    {
        $tokens = array_values(array_unique(array_filter(explode(' ', $norm), static fn ($t) => $t !== '')));
        return array_slice($tokens, 0, 8);
    }

    function locationSessionToken($value): ?string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (! is_scalar($value)) {
            return null;
        }
        $token = trim((string) $value);
        if ($token === '') {
            return '';
        }
        return preg_match('/^[A-Za-z0-9_-]{1,64}$/', $token) ? $token : null;
    }

    function locationNewPublicId(): string
    {
        return 'loc_' . bin2hex(random_bytes(8));
    }

    function locationAliases(mysqli $db): array
    {
        static $aliases = null;
        if ($aliases === null) {
            $aliases = [];
            $result = $db->query('SELECT country_code, alias_norm, canonical, canonical_norm FROM tbl_location_alias');
            while ($result && $row = $result->fetch_assoc()) {
                $aliases[] = $row;
            }
        }
        return $aliases;
    }

    function locationVariants(mysqli $db, string $norm, string $countryCode = ''): array
    {
        $variants = [$norm];
        if ($norm === '') {
            return $variants;
        }
        $padded = ' ' . $norm . ' ';
        foreach (locationAliases($db) as $alias) {
            if ($countryCode !== '' && strcasecmp($alias['country_code'], $countryCode) !== 0) {
                continue;
            }
            $needle = ' ' . $alias['alias_norm'] . ' ';
            if (strpos($padded, $needle) !== false) {
                $variants[] = trim(str_replace($needle, ' ' . $alias['canonical_norm'] . ' ', $padded));
            }
        }
        return array_slice(array_values(array_unique($variants)), 0, 4);
    }

    function locationTokenCondition(string $token, array $columns, array &$params, string &$types): string
    {
        $parts = [];
        $short = mb_strlen($token, 'UTF-8') < 3;
        foreach ($columns as $column) {
            if ($short) {
                $parts[] = "IFNULL({$column}, '') REGEXP ?";
                $params[] = '(^|[^[:alnum:]])' . preg_quote($token, '/') . '([^[:alnum:]]|$)';
            } else {
                $parts[] = "IFNULL({$column}, '') LIKE ?";
                $params[] = '%' . $token . '%';
            }
            $types .= 's';
        }
        return '(' . implode(' OR ', $parts) . ')';
    }

    function locationTextCondition(array $variants, array $columns, array &$params, string &$types): string
    {
        $groups = [];
        foreach ($variants as $variant) {
            $tokens = locationTokens($variant);
            if (! $tokens) {
                continue;
            }
            $conditions = [];
            foreach ($tokens as $token) {
                $conditions[] = locationTokenCondition($token, $columns, $params, $types);
            }
            $groups[] = '(' . implode(' AND ', $conditions) . ')';
        }
        return $groups ? '(' . implode(' OR ', $groups) . ')' : '';
    }

    function locationCountryIds(mysqli $db, string $countryCode): array
    {
        $stmt = $db->prepare('SELECT id FROM tbl_country WHERE iso_code = ?');
        $stmt->bind_param('s', $countryCode);
        $stmt->execute();
        $ids = [];
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }
        return $ids;
    }

    function locationCountryCodeForId(mysqli $db, int $countryId): string
    {
        $stmt = $db->prepare('SELECT iso_code FROM tbl_country WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $countryId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return strtoupper((string) ($row['iso_code'] ?? ''));
    }

    function locationRow(mysqli $db, int $id): ?array
    {
        $stmt = $db->prepare('SELECT * FROM tbl_location WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row ?: null;
    }

    function locationFollowMerge(mysqli $db, ?array $row): ?array
    {
        $guard = 0;
        while ($row && ! empty($row['merged_into']) && $guard++ < 5) {
            $row = locationRow($db, (int) $row['merged_into']);
        }
        return $row;
    }

    function locationByPublicId(mysqli $db, string $publicId): ?array
    {
        if (! preg_match('/^loc_[a-f0-9]{16}$/', $publicId)) {
            return null;
        }
        $stmt = $db->prepare('SELECT * FROM tbl_location WHERE public_id = ? LIMIT 1');
        $stmt->bind_param('s', $publicId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return locationFollowMerge($db, $row ?: null);
    }

    function locationByPlaceId(mysqli $db, string $placeId): ?array
    {
        $stmt = $db->prepare('SELECT * FROM tbl_location WHERE google_place_id = ? LIMIT 1');
        $stmt->bind_param('s', $placeId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return locationFollowMerge($db, $row ?: null);
    }

    function locationAncestors(mysqli $db, array $row): array
    {
        $ids = array_values(array_filter(array_map('intval', explode('/', trim((string) $row['path'], '/')))));
        if (! $ids) {
            return [$row];
        }
        $rows = [];
        $result = $db->query('SELECT * FROM tbl_location WHERE id IN (' . implode(',', $ids) . ')');
        while ($result && $r = $result->fetch_assoc()) {
            $rows[(int) $r['id']] = $r;
        }
        $ordered = [];
        foreach ($ids as $id) {
            if (isset($rows[$id])) {
                $ordered[] = $rows[$id];
            }
        }
        return $ordered;
    }

    function locationLevelForTypes(array $types): ?string
    {
        if (in_array('country', $types, true)) {
            return 'country';
        }
        if (array_intersect(['sublocality', 'sublocality_level_1', 'sublocality_level_2', 'neighborhood'], $types)) {
            return 'neighbourhood';
        }
        if (array_intersect(['locality', 'postal_town', 'administrative_area_level_2', 'administrative_area_level_3'], $types)) {
            return 'city';
        }
        if (in_array('administrative_area_level_1', $types, true)) {
            return 'region';
        }
        return null;
    }

    function locationChainFromComponents(array $components): array
    {
        $pick = static function (array $wanted) use ($components): ?array {
            foreach ($wanted as $type) {
                foreach ($components as $component) {
                    if (in_array($type, $component['types'], true) && trim($component['long']) !== '') {
                        return $component;
                    }
                }
            }
            return null;
        };
        $country = $pick(['country']);
        if (! $country || ! preg_match('/^[A-Za-z]{2}$/', $country['short'])) {
            return [];
        }
        $chain = [['type' => 'country', 'name' => $country['long'], 'country_code' => strtoupper($country['short'])]];
        $region = $pick(['administrative_area_level_1']);
        if ($region) {
            $chain[] = ['type' => 'region', 'name' => $region['long']];
        }
        $city = $pick(['locality', 'postal_town', 'administrative_area_level_2', 'administrative_area_level_3']);
        if ($city) {
            $chain[] = ['type' => 'city', 'name' => $city['long']];
        }
        $neighbourhood = $pick(['sublocality_level_1', 'sublocality', 'neighborhood', 'sublocality_level_2']);
        if ($neighbourhood && (! $city || locationNormalize($neighbourhood['long']) !== locationNormalize($city['long']))) {
            $chain[] = ['type' => 'neighbourhood', 'name' => $neighbourhood['long']];
        }
        return $chain;
    }

    function locationTruncateChain(array $chain, ?string $level): array
    {
        if ($level === null) {
            return $chain;
        }
        $order = ['country' => 0, 'region' => 1, 'city' => 2, 'neighbourhood' => 3];
        return array_values(array_filter($chain, static fn ($item) => $order[$item['type']] <= $order[$level]));
    }

    function locationLabelFor(array $names): string
    {
        $out = [];
        foreach ($names as $name) {
            if (! $out || locationNormalize(end($out)) !== locationNormalize($name)) {
                $out[] = $name;
            }
        }
        return implode(', ', $out);
    }

    function locationFindChild(mysqli $db, ?array $parent, string $type, string $nameNorm, string $countryCode): ?array
    {
        if ($parent) {
            $parentId = (int) $parent['id'];
            $stmt = $db->prepare("SELECT * FROM tbl_location WHERE parent_id = ? AND type = ? AND name_norm = ? AND status = 'resolved' AND merged_into IS NULL LIMIT 1");
            $stmt->bind_param('iss', $parentId, $type, $nameNorm);
        } else {
            $stmt = $db->prepare("SELECT * FROM tbl_location WHERE parent_id IS NULL AND type = ? AND country_code = ? AND status = 'resolved' AND merged_into IS NULL LIMIT 1");
            $stmt->bind_param('ss', $type, $countryCode);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row ?: null;
    }

    function locationWriteResolved(mysqli $db, ?int $existingId, ?array $parent, string $type, string $name, string $countryCode): array
    {
        $nameNorm = locationNormalize($name);
        $label = $parent ? locationLabelFor(array_merge([$name], array_map('trim', explode(',', (string) $parent['label'])))) : $name;
        $pathNames = trim($nameNorm . ' ' . ($parent['path_names'] ?? ''));
        $parentId = $parent ? (int) $parent['id'] : null;
        if ($existingId) {
            $stmt = $db->prepare("UPDATE tbl_location SET type = ?, status = 'resolved', parent_id = ?, country_code = ?, name = ?, name_norm = ?, label = ?, path_names = ? WHERE id = ?");
            $stmt->bind_param('sisssssi', $type, $parentId, $countryCode, $name, $nameNorm, $label, $pathNames, $existingId);
            $stmt->execute();
            $id = $existingId;
        } else {
            $publicId = locationNewPublicId();
            $stmt = $db->prepare("INSERT INTO tbl_location (public_id, type, status, parent_id, country_code, name, name_norm, label, path_names) VALUES (?, ?, 'resolved', ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('ssisssss', $publicId, $type, $parentId, $countryCode, $name, $nameNorm, $label, $pathNames);
            $stmt->execute();
            $id = (int) $db->insert_id;
        }
        $path = ($parent['path'] ?? '/') . $id . '/';
        $stmt = $db->prepare('UPDATE tbl_location SET path = ? WHERE id = ?');
        $stmt->bind_param('si', $path, $id);
        $stmt->execute();
        return locationRow($db, $id);
    }

    function locationUpsertChain(mysqli $db, array $chain, array $leaf = [], ?int $pendingId = null): ?array
    {
        if (! $chain) {
            return null;
        }
        $countryCode = $chain[0]['country_code'];
        $parent = null;
        $last = count($chain) - 1;
        foreach ($chain as $index => $item) {
            $isLeaf = $index === $last;
            $existing = locationFindChild($db, $parent, $item['type'], locationNormalize($item['name']), $countryCode);
            if ($existing) {
                if ($isLeaf && $pendingId && (int) $existing['id'] !== $pendingId) {
                    $stmt = $db->prepare('UPDATE tbl_location SET merged_into = ?, google_place_id = NULL WHERE id = ?');
                    $existingId = (int) $existing['id'];
                    $stmt->bind_param('ii', $existingId, $pendingId);
                    $stmt->execute();
                }
                $parent = $existing;
            } else {
                $parent = locationWriteResolved($db, $isLeaf ? $pendingId : null, $parent, $item['type'], $item['name'], $countryCode);
            }
        }
        if ($leaf) {
            $id = (int) $parent['id'];
            $placeId = (string) ($leaf['place_id'] ?? '');
            if ($placeId !== '' && empty($parent['google_place_id'])) {
                $owner = locationByPlaceId($db, $placeId);
                if (! $owner || (int) $owner['id'] === $id) {
                    $stmt = $db->prepare('UPDATE tbl_location SET google_place_id = ? WHERE id = ?');
                    $stmt->bind_param('si', $placeId, $id);
                    $stmt->execute();
                }
            }
            if (isset($leaf['latitude'], $leaf['longitude']) && $leaf['latitude'] !== null) {
                $lat = (float) $leaf['latitude'];
                $lng = (float) $leaf['longitude'];
                $stmt = $db->prepare('UPDATE tbl_location SET latitude = ?, longitude = ?, provider_fetched_at = NOW() WHERE id = ?');
                $stmt->bind_param('ddi', $lat, $lng, $id);
                $stmt->execute();
            }
            $parent = locationRow($db, $id);
        }
        return $parent;
    }

    function locationResolve(mysqli $db, array $row, string $sessionToken = ''): array
    {
        if ($row['status'] === 'resolved') {
            return $row;
        }
        $details = placesDetails((string) $row['google_place_id'], $sessionToken);
        $chain = locationTruncateChain(locationChainFromComponents($details['components']), locationLevelForTypes($details['types']));
        if (! $chain) {
            throw new PlacesUnavailable('Location could not be resolved.');
        }
        $resolved = locationUpsertChain($db, $chain, $details, (int) $row['id']);
        return locationFollowMerge($db, $resolved);
    }

    function locationPending(mysqli $db, array $prediction): array
    {
        $existing = locationByPlaceId($db, $prediction['place_id']);
        if ($existing) {
            return $existing;
        }
        $level = locationLevelForTypes($prediction['types']);
        $publicId = locationNewPublicId();
        $name = mb_substr($prediction['name'] !== '' ? $prediction['name'] : $prediction['label'], 0, 191);
        $nameNorm = locationNormalize($name);
        $label = mb_substr($prediction['label'], 0, 512);
        $stmt = $db->prepare("INSERT IGNORE INTO tbl_location (public_id, type, status, name, name_norm, label, google_place_id, provider_fetched_at) VALUES (?, ?, 'pending', ?, ?, ?, ?, NOW())");
        $stmt->bind_param('ssssss', $publicId, $level, $name, $nameNorm, $label, $prediction['place_id']);
        $stmt->execute();
        return locationByPlaceId($db, $prediction['place_id']) ?? [];
    }

    function locationFromCoordinates(mysqli $db, float $latitude, float $longitude): ?array
    {
        $results = placesReverseGeocode($latitude, $longitude);
        foreach ($results as $result) {
            $chain = locationChainFromComponents($result['components']);
            if ($chain) {
                return locationUpsertChain($db, $chain);
            }
        }
        return null;
    }

    function locationFromAddress(mysqli $db, string $address, string $countryCode = ''): array
    {
        $results = placesForwardGeocode($address, $countryCode);
        if (! $results) {
            return ['row' => null, 'ambiguous' => false];
        }
        $rows = [];
        foreach (array_slice($results, 0, 5) as $result) {
            $chain = locationChainFromComponents($result['components']);
            $row = $chain ? locationUpsertChain($db, $chain) : null;
            if ($row) {
                $rows[(int) $row['id']] = $row;
            }
        }
        return [
            'row' => $rows ? reset($rows) : null,
            'rows' => array_values($rows),
            'ambiguous' => count($results) > 1 || $results[0]['partial_match'],
        ];
    }

    function locationDistinctLabels(array $options): array
    {
        $counts = array_count_values(array_map(static fn ($o) => mb_strtolower((string) $o['label'], 'UTF-8'), $options));
        foreach ($options as &$option) {
            if ($counts[mb_strtolower((string) $option['label'], 'UTF-8')] > 1 && $option['type']) {
                $option['label'] .= ' (' . $option['type'] . ')';
            }
        }
        unset($option);
        return $options;
    }

    function locationAmbiguity(mysqli $db, string $text, string $countryCode = '', bool $useProvider = true): array
    {
        $result = ['options' => [], 'provider_status' => 'not_used'];
        $norm = locationNormalize($text);
        if ($norm === '') {
            return $result;
        }
        $variants = locationVariants($db, $norm, $countryCode);
        $placeholders = implode(',', array_fill(0, count($variants), '?'));
        $sql = "SELECT * FROM tbl_location WHERE status = 'resolved' AND merged_into IS NULL AND name_norm IN ({$placeholders})" . ($countryCode !== '' ? ' AND country_code = ?' : '') . ' ORDER BY CHAR_LENGTH(path) ASC LIMIT 10';
        $lookup = array_merge($variants, $countryCode !== '' ? [$countryCode] : []);
        $stmt = $db->prepare($sql);
        $stmt->bind_param(str_repeat('s', count($lookup)), ...$lookup);
        $stmt->execute();
        $rows = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $rows[(int) $row['id']] = $row;
        }

        if ($useProvider && placesEnabled() && mb_strlen($norm, 'UTF-8') >= 2) {
            $result['provider_status'] = 'ok';
            try {
                $cacheKey = 'autocomplete|' . $countryCode . '|' . $norm;
                $predictions = locationCacheGet($db, $cacheKey);
                if ($predictions === null) {
                    $predictions = placesAutocomplete($text, $countryCode);
                    locationCacheSet($db, $cacheKey, $predictions, 600);
                }
                $lookups = 0;
                foreach ($predictions as $prediction) {
                    if (! in_array(locationNormalize((string) $prediction['name']), $variants, true)) {
                        continue;
                    }
                    $row = locationByPlaceId($db, $prediction['place_id']) ?? locationPending($db, $prediction);
                    if (! $row) {
                        continue;
                    }
                    if ($row['status'] !== 'resolved') {
                        if ($lookups >= 5) {
                            continue;
                        }
                        $lookups++;
                        try {
                            $row = locationResolve($db, $row);
                        } catch (PlacesUnavailable $e) {
                            continue;
                        }
                    }
                    if (! $row || ($countryCode !== '' && $row['country_code'] !== $countryCode)) {
                        continue;
                    }
                    $rows[(int) $row['id']] = $row;
                }
            } catch (PlacesUnavailable $e) {
                $result['provider_status'] = 'unavailable';
            }
        }

        $options = [];
        foreach (array_slice($rows, 0, 10) as $row) {
            $options[] = locationToApi($db, $row);
        }
        usort($options, static fn ($a, $b) => [$b['property_count'], $a['label']] <=> [$a['property_count'], $b['label']]);
        $result['options'] = locationDistinctLabels(array_slice($options, 0, 5));
        return $result;
    }

    function locationValidCoordinates($latitude, $longitude): ?array
    {
        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            return null;
        }
        $lat = (float) $latitude;
        $lng = (float) $longitude;
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
            return null;
        }
        return [$lat, $lng];
    }

    function locationScopeSql(mysqli $db, array $location, array &$params, string &$types): string
    {
        $params[] = $location['path'] . '%';
        $types .= 's';
        $sql = '(pl.path LIKE ?';
        $columns = ['p.city', 'p.address', 'p.location_input'];
        $variants = locationVariants($db, (string) $location['name_norm'], (string) $location['country_code']);
        $text = locationTextCondition($variants, $columns, $params, $types);
        if ($text !== '') {
            $context = [];
            foreach (locationAncestors($db, $location) as $ancestor) {
                if ((int) $ancestor['id'] !== (int) $location['id'] && in_array($ancestor['type'], ['region', 'city'], true)) {
                    $context[] = (string) $ancestor['name_norm'];
                    $context[] = trim(preg_replace('/\b(state|province|region|county|lga)$/', '', (string) $ancestor['name_norm']) ?? '');
                }
            }
            $context = array_values(array_unique(array_filter($context)));
            if ($context) {
                $text .= ' AND ' . locationTextCondition($context, $columns, $params, $types);
            }
            $countryIds = $location['country_code'] ? locationCountryIds($db, (string) $location['country_code']) : [];
            $countrySql = $countryIds ? ' AND p.country_id IN (' . implode(',', $countryIds) . ')' : '';
            $sql .= ' OR (p.location_id IS NULL AND ' . $text . $countrySql . ')';
        }
        return $sql . ')';
    }

    function locationPropertyCount(mysqli $db, array $location): int
    {
        if ($location['status'] !== 'resolved') {
            return 0;
        }
        $params = [];
        $types = '';
        $scope = locationScopeSql($db, $location, $params, $types);
        $stmt = $db->prepare('SELECT COUNT(*) AS c FROM tbl_property p LEFT JOIN tbl_location pl ON pl.id = p.location_id WHERE ' . locationVisibleSql() . ' AND ' . $scope);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        return (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);
    }

    function locationToApi(mysqli $db, array $row, ?int $count = null): array
    {
        $resolved = $row['status'] === 'resolved';
        $country = null;
        $region = null;
        $city = null;
        $parentPublic = null;
        if ($resolved) {
            foreach (locationAncestors($db, $row) as $ancestor) {
                if ($ancestor['type'] === 'country') {
                    $country = $ancestor['name'];
                } elseif ($ancestor['type'] === 'region') {
                    $region = $ancestor['name'];
                } elseif ($ancestor['type'] === 'city') {
                    $city = $ancestor['name'];
                }
                if ((int) $ancestor['id'] === (int) $row['parent_id']) {
                    $parentPublic = $ancestor['public_id'];
                }
            }
        }
        $count = $count ?? locationPropertyCount($db, $row);
        return [
            'id' => $row['public_id'],
            'label' => $row['label'],
            'name' => $row['name'],
            'type' => $row['type'],
            'country' => $country,
            'country_code' => $row['country_code'],
            'region' => $region,
            'city' => $city,
            'parent_id' => $parentPublic,
            'latitude' => $row['latitude'] !== null ? (float) $row['latitude'] : null,
            'longitude' => $row['longitude'] !== null ? (float) $row['longitude'] : null,
            'has_properties' => $count > 0,
            'property_count' => $count,
            'resolved' => $resolved,
        ];
    }

    function locationCacheGet(mysqli $db, string $key): ?array
    {
        $hash = hash('sha256', $key);
        $stmt = $db->prepare('SELECT payload FROM tbl_location_cache WHERE cache_key = ? AND expires_at > NOW() LIMIT 1');
        $stmt->bind_param('s', $hash);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $data = $row ? json_decode((string) $row['payload'], true) : null;
        return is_array($data) ? $data : null;
    }

    function locationCacheSet(mysqli $db, string $key, array $value, int $ttlSeconds): void
    {
        $hash = hash('sha256', $key);
        $payload = json_encode($value);
        $stmt = $db->prepare('REPLACE INTO tbl_location_cache (cache_key, payload, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))');
        $stmt->bind_param('ssi', $hash, $payload, $ttlSeconds);
        $stmt->execute();
        if (random_int(1, 50) === 1) {
            $db->query('DELETE FROM tbl_location_cache WHERE expires_at < NOW()');
        }
    }

    function locationRateLimit(mysqli $db, string $key, int $limit, int $windowSeconds): bool
    {
        $bucket = hash('sha256', $key);
        $window = (int) (floor(time() / $windowSeconds) * $windowSeconds);
        $stmt = $db->prepare('INSERT INTO tbl_api_rate_limit (bucket, window_start, hits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits = IF(window_start = VALUES(window_start), hits + 1, 1), window_start = VALUES(window_start)');
        $stmt->bind_param('si', $bucket, $window);
        $stmt->execute();
        $stmt = $db->prepare('SELECT hits FROM tbl_api_rate_limit WHERE bucket = ? LIMIT 1');
        $stmt->bind_param('s', $bucket);
        $stmt->execute();
        $hits = (int) ($stmt->get_result()->fetch_assoc()['hits'] ?? 0);
        return $hits <= $limit;
    }

    function locationForListing(mysqli $db, array $data, bool $strict): array
    {
        $publicId = trim((string) ($data['location_id'] ?? ''));
        $input = trim((string) ($data['location_input'] ?? ''));
        if ($input === '') {
            $input = trim(implode(', ', array_filter([(string) ($data['address'] ?? ''), (string) ($data['ccount'] ?? '')])));
        }
        $result = [
            'location' => null,
            'status' => 'unresolved',
            'input' => mb_substr($input, 0, 512),
            'note' => null,
            'did_you_mean' => null,
        ];
        $sessionToken = locationSessionToken($data['session_token'] ?? '');
        if ($sessionToken === null) {
            if ($strict) {
                errorResponse('session_token may only contain letters, numbers, dashes and underscores.', 422, 'LOCATION_INVALID_PARAMS');
            }
            $sessionToken = '';
        }
        $coords = locationValidCoordinates($data['latitude'] ?? null, $data['longtitude'] ?? ($data['longitude'] ?? null));
        try {
            if ($publicId !== '') {
                $row = locationByPublicId($db, $publicId);
                if (! $row) {
                    if ($strict) {
                        errorResponse('The selected location was not found. Choose it again from the suggestions.', 422, 'LOCATION_NOT_FOUND');
                    }
                    return $result;
                }
                $row = locationResolve($db, $row, $sessionToken);
                if ($coords && placesEnabled()) {
                    try {
                        $precise = locationFromCoordinates($db, $coords[0], $coords[1]);
                        if ($precise && strpos((string) $precise['path'], (string) $row['path']) === 0) {
                            $row = $precise;
                        }
                    } catch (PlacesUnavailable $e) {
                        $result['note'] = 'Exact area could not be refined from coordinates.';
                    }
                }
                $result['location'] = $row;
                $result['status'] = 'mapped';
                return $result;
            }
            if ($coords && placesEnabled()) {
                $row = locationFromCoordinates($db, $coords[0], $coords[1]);
                if ($row) {
                    $result['location'] = $row;
                    $result['status'] = 'mapped';
                    return $result;
                }
            }
            if ($input !== '' && placesEnabled()) {
                $found = locationFromAddress($db, $input);
                if ($found['row'] && ! $found['ambiguous']) {
                    $result['location'] = $found['row'];
                    $result['status'] = 'mapped';
                } elseif ($found['row']) {
                    $result['status'] = 'needs_review';
                    $result['note'] = mb_substr('Possible match: ' . $found['row']['label'], 0, 255);
                    $options = array_map(static fn ($row) => locationToApi($db, $row), $found['rows']);
                    $result['did_you_mean'] = ['query' => $result['input'], 'options' => locationDistinctLabels($options)];
                }
            }
        } catch (PlacesUnavailable $e) {
            if ($strict && $publicId !== '') {
                errorResponse('Location service is temporarily unavailable. Please try again.', 503, 'LOCATION_PROVIDER_UNAVAILABLE');
            }
            $result['note'] = 'Location provider unavailable when saved.';
        }
        return $result;
    }

    function locationApplyCountry(mysqli $db, array $resolved, $clientCountryId, bool $strict): int
    {
        $clientCountryId = (int) $clientCountryId;
        if (! $resolved['location']) {
            return $clientCountryId;
        }
        $code = (string) $resolved['location']['country_code'];
        $ids = locationCountryIds($db, $code);
        if (! $ids) {
            if ($strict && $resolved['status'] === 'mapped') {
                errorResponse('Listings are not available in this country yet.', 422, 'LOCATION_COUNTRY_UNSUPPORTED');
            }
            return $clientCountryId;
        }
        return in_array($clientCountryId, $ids, true) ? $clientCountryId : $ids[0];
    }

    function locationSaveForProperty(mysqli $db, int $propertyId, array $resolved): void
    {
        $locationId = $resolved['location'] ? (int) $resolved['location']['id'] : null;
        $status = $resolved['status'];
        $input = $resolved['input'] !== '' ? $resolved['input'] : null;
        $note = $resolved['note'];
        $stmt = $db->prepare('UPDATE tbl_property SET location_id = ?, location_status = ?, location_input = ?, location_note = ? WHERE id = ?');
        $stmt->bind_param('isssi', $locationId, $status, $input, $note, $propertyId);
        $stmt->execute();
    }

    function locationCityName(mysqli $db, array $row): string
    {
        $name = (string) $row['name'];
        foreach (locationAncestors($db, $row) as $ancestor) {
            if ($ancestor['type'] === 'city') {
                $name = (string) $ancestor['name'];
            }
        }
        return $name;
    }

    function locationRefreshProperty(mysqli $db, int $propertyId, array $data): void
    {
        try {
            locationSaveForProperty($db, $propertyId, locationForListing($db, $data, false));
        } catch (Throwable $e) {
            error_log('Location update failed for property ' . $propertyId . ': ' . $e->getMessage());
        }
    }

    function locationForProperty(mysqli $db, array $property): ?array
    {
        if (empty($property['location_id'])) {
            return null;
        }
        $row = locationRow($db, (int) $property['location_id']);
        return $row ? locationToApi($db, $row) : null;
    }
}
