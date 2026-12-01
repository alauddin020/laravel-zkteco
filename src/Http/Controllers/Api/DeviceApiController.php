<?php

namespace Alal\Zkteco\Http\Controllers\Api;

use Alal\Zkteco\Http\Controllers\DeviceController;
use Alal\Zkteco\Http\Requests\DeviceRequest;
use Alal\Zkteco\Models\Device;
use Alal\Zkteco\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Throwable;

/**
 * JSON API for devices.
 *
 *   GET    /api/zkteco/devices                     list
 *   POST   /api/zkteco/devices                     create
 *   GET    /api/zkteco/devices/{name}              one device
 *   PUT    /api/zkteco/devices/{name}              update
 *   DELETE /api/zkteco/devices/{name}              delete (logs are kept)
 *   PATCH  /api/zkteco/devices/{name}/toggle       active <-> inactive
 *   GET    /api/zkteco/devices/{name}/live         live SDK info + users
 *   GET    /api/zkteco/devices/{name}/attendance   live SDK attendance (?debug=1)
 */
class DeviceApiController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Device::withCount('logs')->orderBy('name')->get()->map(fn (Device $d) => static::device($d))->values(),
        ]);
    }

    public function store(DeviceRequest $request): JsonResponse
    {
        $device = Device::create($request->deviceData());

        return response()->json(['data' => static::device($device->loadCount('logs'))], 201);
    }

    public function show(Device $device): JsonResponse
    {
        return response()->json(['data' => static::device($device->loadCount('logs'))]);
    }

    public function update(DeviceRequest $request, Device $device): JsonResponse
    {
        $device->update($request->deviceData());

        return response()->json(['data' => static::device($device->loadCount('logs'))]);
    }

    public function destroy(Device $device): JsonResponse
    {
        $device->delete();

        return response()->json(['message' => "Device [{$device->name}] deleted."]);
    }

    public function toggle(Device $device): JsonResponse
    {
        $device->update(['status' => ! $device->status]);

        return response()->json(['data' => static::device($device->loadCount('logs'))]);
    }

    public function live(Device $device): JsonResponse
    {
        $live = DeviceController::liveInfo($device);

        return response()->json(['device' => $device->name] + $live, $live['error'] ? 502 : 200);
    }

    public function attendance(Request $request, Device $device): JsonResponse
    {
        try {
            if ($request->boolean('debug')) {
                return response()->json([
                    'device' => $device->name,
                    'debug'  => $device->client()->run(fn ($zk) => $zk->attendanceDebug()),
                ]);
            }

            $logs = $device->client()->run(fn ($zk) => $zk->getAttendance());

            return response()->json(['device' => $device->name, 'count' => count($logs), 'data' => $logs]);
        } catch (Throwable $e) {
            return response()->json(['device' => $device->name, 'error' => $e->getMessage()], 502);
        }
    }

    public static function device(Device $d): array
    {
        $data = [
            'id'             => $d->id,
            'name'           => $d->name,
            'model'          => $d->model,
            'location'       => $d->location,
            'serial_number'  => $d->serial_number,
            'ip'             => $d->ip,
            'protocol'       => $d->protocol,
            'port'           => $d->port,
            'timeout'        => $d->timeout,
            'status'         => (bool) $d->status,
            'push'           => $d->isPushDevice(),
            'pushing'        => (bool) $d->isPushing(),
            'logs_count'     => $d->logs_count,
            'last_synced_at' => optional($d->last_synced_at)->toIso8601String(),
            'last_push_at'   => optional($d->last_push_at)->toIso8601String(),
        ];

        // The comm key is a device password: only for users who may manage devices
        if (Access::allows('manage')) {
            $data['comm_key'] = $d->comm_key;
        }

        return $data;
    }
}
