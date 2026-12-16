<?php
return [
    'host' => getenv('DB_HOST') ?: 'localhost\SQLEXPRESS',
    'name' => getenv('DB_NAME') ?: 'kithkin',
    'user' => getenv('DB_USER') ?: 'sa',
    'pass' => getenv('DB_PASS') ?: '123_4',
];