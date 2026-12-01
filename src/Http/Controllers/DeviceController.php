<?php

namespace Alal\Zkteco\Http\Controllers;

use Alal\Zkteco\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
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

    public function store(Request $request): RedirectResponse
    {
        $device = Device::create($this->validated($request));

        return redirect()->route('zkteco.devices.index')->with('status', "Device [{$device->name}] added.");
    }

    /** Live device info and user list over the SDK. */
    public function show(Device $device): View
    {
        $info = null;
        $users = [];
        $error = null;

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
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        return view('zkteco::devices.show', compact('device', 'info', 'users', 'error'));
    }

    public function edit(Device $device): View
    {
        return view('zkteco::devices.form', compact('device'));
    }

    public function update(Request $request, Device $device): RedirectResponse
    {
        $device->update($this->validated($request, $device));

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

    private function validated(Request $request, ?Device $device = null): array
    {
        $data = $request->validate([
            'name'          => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique((new Device)->getTable(), 'name')->ignore($device)],
            'model'         => ['nullable', 'string', 'max:100'],
            'location'      => ['nullable', 'string', 'max:150'],
            'serial_number' => ['nullable', 'string', 'max:50', Rule::unique((new Device)->getTable(), 'serial_number')->ignore($device)],
            'ip'            => ['required', 'ip'],
            'protocol'      => ['required', Rule::in(Device::PROTOCOLS)],
            'port'          => ['required', 'integer', 'between:1,65535'],
            'comm_key'      => ['nullable', 'string', 'max:20', 'regex:/^\d*$/'],
            'timeout'       => ['required', 'integer', 'between:1,60'],
            'status'        => ['nullable', 'boolean'],
        ], [
            'name.regex'     => 'The name may only contain letters, numbers, dashes and underscores.',
            'comm_key.regex' => 'The comm key must be numeric.',
        ]);

        $data['comm_key'] = ($data['comm_key'] ?? '') === '' ? '0' : $data['comm_key'];
        $data['serial_number'] = ($data['serial_number'] ?? '') === '' ? null : $data['serial_number'];
        $data['status'] = $request->boolean('status');

        return $data;
    }
}
