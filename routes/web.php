<?php

use Alal\Zkteco\Http\Controllers\AttendanceController;
use Alal\Zkteco\Http\Controllers\DeviceController;
use Illuminate\Support\Facades\Route;

/*
| Dashboard routes. Loaded by ZktecoServiceProvider with the prefix,
| middleware and name prefix from config('zkteco.routes'), so the names
| below become zkteco.attendance.index, zkteco.devices.index, ...
*/

Route::get('/', [AttendanceController::class, 'index'])->name('attendance.index');
Route::post('sync', [AttendanceController::class, 'sync'])->name('attendance.sync');

Route::resource('devices', DeviceController::class);
Route::patch('devices/{device}/toggle', [DeviceController::class, 'toggle'])->name('devices.toggle');
Route::get('devices/{device}/attendance.json', [DeviceController::class, 'attendance'])->name('devices.attendance');
