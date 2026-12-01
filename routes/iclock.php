<?php

use Alal\Zkteco\Http\Controllers\IclockController;
use Illuminate\Support\Facades\Route;

/*
| ZKTeco ADMS (Cloud Server / push) endpoints. The firmware always calls
| /iclock/cdata, /iclock/registry, /iclock/push, /iclock/getrequest,
| /iclock/devicecmd, /iclock/querydata ... so they are handled by one route.
*/

Route::any('iclock/{path?}', [IclockController::class, 'handle'])
    ->where('path', '.*')
    ->name('zkteco.iclock');
