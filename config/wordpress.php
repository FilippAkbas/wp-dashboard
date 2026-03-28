<?php

return [
    'root'             => env('WP_ROOT', '/opt/wordpress'),
    'db_root_password' => env('WP_DB_ROOT_PASSWORD', ''),
    'db_password'      => env('WP_DB_PASSWORD', ''),
    'db_user'          => env('WP_DB_USER', 'wp_user'),
    'admin_path'       => env('WP_ADMIN_PATH', '/wp-admin'),
    'cf_token'         => env('CLOUDFLARE_API_TOKEN'),
];
