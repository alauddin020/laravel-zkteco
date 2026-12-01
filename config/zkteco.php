<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Database tables
    |--------------------------------------------------------------------------
    |
    | Table names used by the package models and migrations. Change them
    | before running the migrations if they clash with your own tables.
    |
    */

    'tables' => [
        'devices'         => env('ZKTECO_DEVICES_TABLE', 'zkteco_devices'),
        'attendance_logs' => env('ZKTECO_ATTENDANCE_LOGS_TABLE', 'zkteco_attendance_logs'),
    ],

    /*
    | Load the package migrations automatically. Set to false if you publish
    | them (php artisan vendor:publish --tag=zkteco-migrations) and want to
    | edit your own copies.
    */
    'run_migrations' => true,

    /*
    |--------------------------------------------------------------------------
    | Dashboard routes
    |--------------------------------------------------------------------------
    |
    | Attendance list (date-wise, daily In/Out), device CRUD, live device info
    | and "Sync now". Served at /{prefix}. Protect them with your own
    | middleware (the default requires an authenticated user).
    |
    */

    'routes' => [
        'enabled'    => env('ZKTECO_ROUTES', true),
        'prefix'     => env('ZKTECO_ROUTE_PREFIX', 'zkteco'),
        'middleware' => ['web', 'auth'],
        'name'       => 'zkteco.',
    ],

    /*
    |--------------------------------------------------------------------------
    | ADMS / iclock push receiver
    |--------------------------------------------------------------------------
    |
    | Devices in "Cloud Server" (ADMS) mode call http://host:port/iclock/...
    | The path is fixed by the firmware, so these routes are always at the
    | root of your app and run without the "web" group (no CSRF / session).
    |
    | forward_url: also relay every request unchanged to another ADMS server
    | (e.g. ZKBio Time at http://192.168.20.40:8081) and return its reply to
    | the device, so both systems receive the punches.
    |
    */

    'iclock' => [
        'enabled'         => env('ZKTECO_ICLOCK', true),
        'middleware'      => [],
        'forward_url'     => env('ZKTECO_ADMS_FORWARD_URL'),
        'forward_timeout' => (int) env('ZKTECO_ADMS_FORWARD_TIMEOUT', 15),
        'log_requests'    => env('ZKTECO_ICLOCK_LOG', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | ZKBio Time (web, BioTime 8.x) REST API import
    |--------------------------------------------------------------------------
    |
    | When url is set, zkteco:sync also imports transactions from ZKBio Time.
    |
    */

    'biotime' => [
        'url'       => env('BIOTIME_URL'),
        'username'  => env('BIOTIME_USERNAME'),
        'password'  => env('BIOTIME_PASSWORD'),
        'timeout'   => (int) env('BIOTIME_TIMEOUT', 20),
        'page_size' => (int) env('BIOTIME_PAGE_SIZE', 500),
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduler
    |--------------------------------------------------------------------------
    |
    | Registered automatically when enabled (you still need the Laravel
    | scheduler running: php artisan schedule:work, or the cron entry).
    |
    |  - today:     zkteco:sync --today  on this cron expression
    |  - yesterday: zkteco:sync --date=yesterday  once a day at this time,
    |               to pick up punches missed while a device was offline
    |
    */

    'schedule' => [
        'enabled'   => env('ZKTECO_SCHEDULE', true),
        'today'     => env('ZKTECO_SCHEDULE_CRON', '*/5 * * * *'),
        'yesterday' => env('ZKTECO_SCHEDULE_YESTERDAY_AT', '00:05'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Config devices (optional)
    |--------------------------------------------------------------------------
    |
    | Devices normally live in the database (Device model / dashboard). These
    | entries are used by Zkteco::device('name') when no database device has
    | that name, and are copied into the devices table by the migration.
    |
    | protocol: udp (old firmware), tcp (new / secure firmware), auto
    | comm_key: device COMM > Comm Key, e.g. '000000' or 0
    |
    */

    'default' => env('ZKTECO_DEVICE'),

    'devices' => [
        // 'main' => [
        //     'model'    => 'ZMM510-NF24VB Ver2.2.1',
        //     'location' => 'Head office',
        //     'ip'       => '192.168.1.201',
        //     'port'     => 4370,
        //     'comm_key' => '000000',
        //     'protocol' => 'tcp',
        //     'timeout'  => 5,
        //     'status'   => true,
        // ],
    ],

];
