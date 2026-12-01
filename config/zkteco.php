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
    | and "Sync now", served at /{prefix}.
    |
    | middleware:  applied to every dashboard route. 'auth' (and 'auth:guard')
    |              is served by the package's zkteco.auth, which redirects
    |              guests to your "login" route when there is one and answers
    |              401 otherwise (no "Route [login] not defined" error).
    |              Add your own (e.g. 'verified', a role middleware) as needed.
    |
    | permissions: optional Gate ability per action. null = only the
    |              middleware above. Set one ability for everything, or a
    |              different one per action, e.g.
    |
    |   'view'   => 'zkteco.view',
    |   'sync'   => 'zkteco.sync',
    |   'manage' => 'zkteco.manage',
    |
    | Checked with Laravel's `can:` middleware / Gate, so Gate::define(),
    | policies and spatie/laravel-permission all work. Buttons the user may
    | not use are hidden.
    |
    */

    'routes' => [
        'enabled'    => env('ZKTECO_ROUTES', true),
        'prefix'     => env('ZKTECO_ROUTE_PREFIX', 'zkteco'),
        'middleware' => ['web', 'auth'],
        'name'       => 'zkteco.',

        'permissions' => [
            'view'   => env('ZKTECO_PERMISSION_VIEW'),    // attendance list, devices list / info
            'sync'   => env('ZKTECO_PERMISSION_SYNC'),    // Sync buttons
            'manage' => env('ZKTECO_PERMISSION_MANAGE'),  // add / edit / delete / activate devices
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | JSON API
    |--------------------------------------------------------------------------
    |
    | Everything the dashboard does, as JSON, for SPAs / mobile apps / other
    | services: /{prefix}/attendance, /attendance/daily, /sync, /devices ...
    | Responses are always JSON (401 / 403 / 422 included).
    |
    | 'auth:sanctum' uses Laravel Sanctum tokens; if the sanctum guard is not
    | configured the default guard is used. The permissions above
    | (routes.permissions) apply to the API as well.
    |
    */

    'api' => [
        'enabled'    => env('ZKTECO_API', true),
        'prefix'     => env('ZKTECO_API_PREFIX', 'api/zkteco'),
        'middleware' => ['api', 'auth:sanctum'],
        'name'       => 'zkteco.api.',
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
