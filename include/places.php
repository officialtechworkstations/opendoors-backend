<?php
require_once __DIR__ . '/auth.php';

if (! class_exists('PlacesUnavailable')) {
    class PlacesUnavailable extends RuntimeException
    {
    }
}

if (! function_exists('placesApiKey')) {
    function placesApiKey(): string
    {
        return trim((string) authConfig('GOOGLE_PLACES_API_KEY', ''));
    }

    function placesEnabled(): bool
    {
        return placesApiKey() !== '';
    }

    function placesHttp(string $method, string $url, array $headers = [], ?array $body = null): array
    {
        $key = placesApiKey();
        if ($key === '') {
            throw new PlacesUnavailable('Google Places API key is not configured.');
        }
        $ch = curl_init($url);
        $headers[] = 'Accept: application/json';
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CUSTOMREQUEST => $method,
        ];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = json_encode($body);
        }
        $options[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $options);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        $ch = null;
        if ($raw === false || $status === 0) {
            error_log('Google Places request failed: ' . $error);
            throw new PlacesUnavailable('Location provider could not be reached.');
        }
        $json = json_decode((string) $raw, true);
        if ($status >= 400 || ! is_array($json)) {
            $message = is_array($json) ? (string) ($json['error']['message'] ?? $json['error_message'] ?? '') : '';
            error_log('Google Places request returned HTTP ' . $status . ($message !== '' ? ': ' . $message : ''));
            throw new PlacesUnavailable('Location provider returned an error.');
        }
        return $json;
    }

    function placesAutocomplete(string $input, string $countryCode = '', string $sessionToken = ''): array
    {
        $body = [
            'input' => $input,
            'includedPrimaryTypes' => ['neighborhood', 'sublocality', 'locality', 'administrative_area_level_1', 'administrative_area_level_2'],
            'languageCode' => 'en',
        ];
        if ($countryCode !== '') {
            $body['includedRegionCodes'] = [strtolower($countryCode)];
        }
        if ($sessionToken !== '') {
            $body['sessionToken'] = $sessionToken;
        }
        $json = placesHttp('POST', 'https://places.googleapis.com/v1/places:autocomplete', [
            'X-Goog-Api-Key: ' . placesApiKey(),
            'X-Goog-FieldMask: suggestions.placePrediction.placeId,suggestions.placePrediction.text,suggestions.placePrediction.structuredFormat,suggestions.placePrediction.types',
        ], $body);
        $out = [];
        foreach ((array) ($json['suggestions'] ?? []) as $suggestion) {
            $prediction = $suggestion['placePrediction'] ?? null;
            if (! is_array($prediction) || empty($prediction['placeId'])) {
                continue;
            }
            $out[] = [
                'place_id' => (string) $prediction['placeId'],
                'label' => (string) ($prediction['text']['text'] ?? ''),
                'name' => (string) ($prediction['structuredFormat']['mainText']['text'] ?? ($prediction['text']['text'] ?? '')),
                'secondary' => (string) ($prediction['structuredFormat']['secondaryText']['text'] ?? ''),
                'types' => array_values(array_map('strval', (array) ($prediction['types'] ?? []))),
            ];
        }
        return $out;
    }

    function placesDetails(string $placeId, string $sessionToken = ''): array
    {
        $url = 'https://places.googleapis.com/v1/places/' . rawurlencode($placeId) . '?languageCode=en';
        if ($sessionToken !== '') {
            $url .= '&sessionToken=' . rawurlencode($sessionToken);
        }
        $json = placesHttp('GET', $url, [
            'X-Goog-Api-Key: ' . placesApiKey(),
            'X-Goog-FieldMask: id,displayName,formattedAddress,addressComponents,location,types',
        ]);
        $components = [];
        foreach ((array) ($json['addressComponents'] ?? []) as $component) {
            $components[] = [
                'long' => (string) ($component['longText'] ?? ''),
                'short' => (string) ($component['shortText'] ?? ''),
                'types' => array_values(array_map('strval', (array) ($component['types'] ?? []))),
            ];
        }
        return [
            'place_id' => (string) ($json['id'] ?? $placeId),
            'name' => (string) ($json['displayName']['text'] ?? ''),
            'formatted_address' => (string) ($json['formattedAddress'] ?? ''),
            'types' => array_values(array_map('strval', (array) ($json['types'] ?? []))),
            'components' => $components,
            'latitude' => isset($json['location']['latitude']) ? (float) $json['location']['latitude'] : null,
            'longitude' => isset($json['location']['longitude']) ? (float) $json['location']['longitude'] : null,
        ];
    }

    function placesGeocode(array $query): array
    {
        $query['key'] = placesApiKey();
        $query['language'] = 'en';
        $json = placesHttp('GET', 'https://maps.googleapis.com/maps/api/geocode/json?' . http_build_query($query));
        $status = (string) ($json['status'] ?? '');
        if ($status === 'ZERO_RESULTS') {
            return [];
        }
        if ($status !== 'OK') {
            error_log('Google Geocoding returned status ' . $status);
            throw new PlacesUnavailable('Location provider returned an error.');
        }
        $results = [];
        foreach ((array) ($json['results'] ?? []) as $result) {
            $components = [];
            foreach ((array) ($result['address_components'] ?? []) as $component) {
                $components[] = [
                    'long' => (string) ($component['long_name'] ?? ''),
                    'short' => (string) ($component['short_name'] ?? ''),
                    'types' => array_values(array_map('strval', (array) ($component['types'] ?? []))),
                ];
            }
            $results[] = [
                'place_id' => (string) ($result['place_id'] ?? ''),
                'formatted_address' => (string) ($result['formatted_address'] ?? ''),
                'types' => array_values(array_map('strval', (array) ($result['types'] ?? []))),
                'partial_match' => ! empty($result['partial_match']),
                'components' => $components,
                'latitude' => isset($result['geometry']['location']['lat']) ? (float) $result['geometry']['location']['lat'] : null,
                'longitude' => isset($result['geometry']['location']['lng']) ? (float) $result['geometry']['location']['lng'] : null,
            ];
        }
        return $results;
    }

    function placesReverseGeocode(float $latitude, float $longitude): array
    {
        return placesGeocode(['latlng' => sprintf('%.7F,%.7F', $latitude, $longitude)]);
    }

    function placesForwardGeocode(string $address, string $countryCode = ''): array
    {
        $query = ['address' => $address];
        if ($countryCode !== '') {
            $query['components'] = 'country:' . strtoupper($countryCode);
        }
        return placesGeocode($query);
    }
}
