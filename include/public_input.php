<?php
require_once __DIR__ . '/auth.php';

if (! function_exists('publicBrowseInput')) {
    function publicBrowseInput($data, mysqli $db): array
    {
        $data = is_array($data) ? $data : [];
        $data['uid'] = (string) optionalAuth($data['uid'] ?? null);
        foreach (['cid', 'country_id', 'pro_id', 'prop_id', 'orag_id', 'property_id', 'is_featured'] as $key) {
            if (array_key_exists($key, $data)) {
                $value = filter_var($data[$key], FILTER_VALIDATE_INT);
                $data[$key] = $value === false ? '' : (string) $value;
            }
        }
        if (array_key_exists('facility', $data)) {
            $raw = is_array($data['facility']) ? $data['facility'] : (is_scalar($data['facility']) && $data['facility'] !== '' ? explode(',', (string) $data['facility']) : []);
            $data['facility'] = array_values(array_filter(array_map('intval', $raw), static fn ($id) => $id > 0));
        }
        if (array_key_exists('price', $data)) {
            $data['price'] = is_numeric($data['price']) && (float) $data['price'] > 0 ? (string) (float) $data['price'] : '';
        }
        if (array_key_exists('keyword', $data)) {
            $data['keyword'] = is_scalar($data['keyword']) ? $db->real_escape_string(mb_substr(trim((string) $data['keyword']), 0, 100)) : '';
        }
        return $data;
    }
}
