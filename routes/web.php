<?php

use Alal\Zkteco\Http\Controllers\AttendanceController;
use Alal\Zkteco\Http\Controllers\DeviceController;
use Alal\Zkteco\Support\Access;
use Illuminate\Support\Facades\Route;

/*
| Dashboard routes. ZktecoServiceProvider loads this file inside a group with
| config('zkteco.routes'):
|
|   prefix      'zkteco'           -> /zkteco, /zkteco/devices, ...
|   middleware  ['web', 'auth']    -> login required
|   name        'zkteco.'          -> zkteco.attendance.index, zkteco.devices.index, ...
|
| Each route can also require a permission (config 'routes.permissions'):
|   view   - attendance list, device list / info, live JSON
|   sync   - Sync buttons
|   manage - add / edit / delete / activate devices
*/

$view = Access::middleware('view');
$sync = Access::middleware('sync');
$manage = Access::middleware('manage');

Route::get('/', [AttendanceController::class, 'index'])->middleware($view)->name('attendance.index');
Route::post('sync', [AttendanceController::class, 'sync'])->middleware($sync)->name('attendance.sync');

Route::get('devices', [DeviceController::class, 'index'])->middleware($view)->name('devices.index');
Route::get('devices/create', [DeviceController::class, 'create'])->middleware($manage)->name('devices.create');
Route::post('devices', [DeviceController::class, 'store'])->middleware($manage)->name('devices.store');
Route::get('devices/{device}', [DeviceController::class, 'show'])->middleware($view)->name('devices.show');
Route::get('devices/{device}/edit', [DeviceController::class, 'edit'])->middleware($manage)->name('devices.edit');
Route::match(['put', 'patch'], 'devices/{device}', [DeviceController::class, 'update'])->middleware($manage)->name('devices.update');
Route::delete('devices/{device}', [DeviceController::class, 'destroy'])->middleware($manage)->name('devices.destroy');
Route::patch('devices/{device}/toggle', [DeviceController::class, 'toggle'])->middleware($manage)->name('devices.toggle');
Route::get('devices/{device}/attendance.json', [DeviceController::class, 'attendance'])->middleware($view)->name('devices.attendance');
