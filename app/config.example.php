<?php
declare(strict_types=1);

/**
 * Copy this file to app/config.php on the server and fill real values.
 * NEVER commit app/config.php with production credentials.
 */
return [
    'app_env'  => 'production', // local | production
    'app_url'  => 'https://crm.bridgapp.considone.co.ke',
    'timezone' => 'Africa/Nairobi',

    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'bridgapp_crm',
        'user'    => 'bridgapp_crm_user', // Least privilege: SELECT, INSERT, UPDATE, DELETE only
        'pass'    => 'CHANGE_ME',
        'charset' => 'utf8mb4',
    ],

    'smtp' => [
        'host'       => 'mail.bridgapp.africa',
        'port'       => 465,
        'encryption' => 'smtps',
        'user'       => 'crm@bridgapp.africa',
        'pass'       => 'CHANGE_ME',
        'from_email' => 'crm@bridgapp.africa',
        'from_name'  => 'BridgApp CRM',
        'reply_to'   => 'admin@bridgapp.africa',
    ],

    'google_maps' => [
        // Restrict this key in Google Cloud Console to your HTTP referrer (crm.bridgapp.considone.co.ke)
        'api_key' => '',
    ],
];
