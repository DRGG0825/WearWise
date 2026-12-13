<?php
declare(strict_types=1);

// These defaults match a standard local XAMPP installation.
return [
    'host' => getenv('WEARWISE_DB_HOST') ?: '192.168.100.21',
    'name' => getenv('WEARWISE_DB_NAME') ?: 'wearwise',
    'user' => getenv('WEARWISE_DB_USER') ?: 'wearwise_admin',
    'password' => getenv('WEARWISE_DB_PASSWORD') ?: 'wearwise1234@',
];