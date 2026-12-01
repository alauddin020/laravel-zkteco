<?php

use Alal\Zkteco\Http\Controllers\Api\AttendanceApiController;
use Alal\Zkteco\Http\Controllers\Api\DeviceApiController;
use Alal\Zkteco\Support\Access;
use Illuminate\Support\Facades\Route;

/*
| JSON API. ZktecoServiceProvider loads this file inside a group with
| config('zkteco.api'):
|
|   prefix      'api/zkteco'                   -> /api/zkteco/attendance, ...
|   middleware  ['api', 'auth:sanctum']        -> token login (Sanctum)
|   name        'zkteco.api.'
|
| The same permissions as the dashboard apply (config 'routes.permissions').
*/

$view = Access::middleware('view');
$sync = Access::middleware('sync');
$manage = Access::middleware('manage');

Route::get('attendance', [AttendanceApiController::class, 'index'])->middleware($view)->name('attendance.index');
Route::get('attendance/daily', [AttendanceApiController::class, 'daily'])->middleware($view)->name('attendance.daily');
Route::post('sync', [AttendanceApiController::class, 'sync'])->middleware($sync)->name('attendance.sync');

Route::get('devices', [DeviceApiController::class, 'index'])->middleware($view)->name('devices.index');
Route::post('devices', [DeviceApiController::class, 'store'])->middleware($manage)->name('devices.store');
Route::get('devices/{device}', [DeviceApiController::class, 'show'])->middleware($view)->name('devices.show');
Route::match(['put', 'patch'], 'devices/{device}', [DeviceApiController::class, 'update'])->middleware($manage)->name('devices.update');
Route::delete('devices/{device}', [DeviceApiController::class, 'destroy'])->middleware($manage)->name('devices.destroy');
Route::patch('devices/{device}/toggle', [DeviceApiController::class, 'toggle'])->middleware($manage)->name('devices.toggle');
Route::get('devices/{device}/live', [DeviceApiController::class, 'live'])->middleware($view)->name('devices.live');
Route::get('devices/{device}/attendance', [DeviceApiController::class, 'attendance'])->middleware($view)->name('devices.attendance');
