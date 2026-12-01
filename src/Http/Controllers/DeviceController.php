<?php

namespace Alal\Zkteco\Http\Controllers;

use Alal\Zkteco\Http\Requests\DeviceRequest;
use Alal\Zkteco\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Throwable;

/**
 * Device CRUD, live device info (SDK) and live attendance JSON.
 */
class DeviceController extends Controller
{
    public function index(): View
    {
        return view('zkteco::devices.index', [
            'devices' => Device::withCount('logs')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('zkteco::devices.form', ['device' => new Device]);
    }

    public function store(DeviceRequest $request): RedirectResponse
    {
        $device = Device::create($request->deviceData());

        return redirect()->route('zkteco.devices.index')->with('status', "Device [{$device->name}] added.");
    }

    /** Live device info and user list over the SDK. */
    public function show(Device $device): View
    {
        ['info' => $info, 'users' => $users, 'error' => $error] = static::liveInfo($device);

        return view('zkteco::devices.show', compact('device', 'info', 'users', 'error'));
    }

    /** Live SDK info + users (shared by the dashboard and the API). */
    public static function liveInfo(Device $device): array
    {
        try {
            [$info, $users] = $device->client()->run(fn ($zk) => [[
                'protocol' => strtoupper($zk->protocol()),
                'firmware' => $zk->version(),
                'serial'   => $zk->serialNumber(),
                'name'     => $zk->deviceName(),
                'platform' => $zk->platform(),
                'time'     => $zk->getTime(),
                'sizes'    => $zk->sizes(),
            ], $zk->getUsers()]);

            return ['info' => $info, 'users' => $users, 'error' => null];
        } catch (Throwable $e) {
            return ['info' => null, 'users' => [], 'error' => $e->getMessage()];
        }
    }

    public function edit(Device $device): View
    {
        return view('zkteco::devices.form', compact('device'));
    }

    public function update(DeviceRequest $request, Device $device): RedirectResponse
    {
        $device->update($request->deviceData());

        return redirect()->route('zkteco.devices.index')->with('status', "Device [{$device->name}] updated.");
    }

    /** Deletes the device only; its attendance logs are kept. */
    public function destroy(Device $device): RedirectResponse
    {
        $device->delete();

        return redirect()->route('zkteco.devices.index')->with('status', "Device [{$device->name}] deleted.");
    }

    public function toggle(Device $device): RedirectResponse
    {
        $device->update(['status' => ! $device->status]);

        return back()->with('status', "Device [{$device->name}] is now " . ($device->status ? 'active' : 'inactive') . '.');
    }

    /**
     * Live attendance read over the SDK (nothing is saved).
     * ?debug=1 shows what the device answers (sizes, buffer reply codes, raw hex).
     */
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
            $body = ['device' => $device->name, 'count' => count($logs), 'data' => $logs];

            if ($logs === []) {
                $body['note'] = 'Some firmware (e.g. ZMM510 Ver2.x) does not return attendance over the SDK even '
                    . 'when logs show on the device screen. Use push instead: set the device Cloud Server (ADMS) '
                    . 'to this server\'s IP:port. '
                    . ($device->isPushing() ? 'This device is connected over push.' : 'This device has not connected over push yet.');
            }

            return response()->json($body);
        } catch (Throwable $e) {
            return response()->json(['device' => $device->name, 'error' => $e->getMessage()], 502);
        }
    }
}
