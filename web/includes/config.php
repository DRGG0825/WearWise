<?php
declare(strict_types=1);

function wearwise_config(): array
{
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    $config = [
        'data_source' => getenv('WEARWISE_DATA_SOURCE') ?: 'direct_database',
        'database' => [
            'host' => getenv('WEARWISE_DB_HOST') ?: '127.0.0.1',
            'name' => getenv('WEARWISE_DB_NAME') ?: 'wearwise',
            'user' => getenv('WEARWISE_DB_USER') ?: 'root',
            'password' => getenv('WEARWISE_DB_PASSWORD') ?: '',
        ],
        'api' => [
            'base_url' => rtrim((string) (getenv('WEARWISE_API_BASE_URL') ?: ''), '/'),
            'token' => (string) (getenv('WEARWISE_API_TOKEN') ?: ''),
            'timeout_seconds' => 8,
        ],
    ];

    return $config;
}

function uses_shared_api(): bool
{
    $config = wearwise_config();
    return $config['data_source'] === 'api' && $config['api']['base_url'] !== '';
}
