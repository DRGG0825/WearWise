<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function wearwise_api_request(string $method, string $path, ?array $payload = null): ?array
{
    if (!uses_shared_api() || !function_exists('curl_init')) {
        return null;
    }

    $config = wearwise_config()['api'];
    $curl = curl_init($config['base_url'] . '/' . ltrim($path, '/'));
    $headers = ['Accept: application/json'];

    if ($config['token'] !== '') {
        $headers[] = 'Authorization: Bearer ' . $config['token'];
    }

    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
    }

    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $config['timeout_seconds'],
    ]);

    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);

    if (!is_string($response) || $status < 200 || $status >= 300) {
        return null;
    }

    $decoded = json_decode($response, true);
    return is_array($decoded) ? $decoded : null;
}
