<?php

namespace Alal\Zkteco\Services;

use Alal\Zkteco\Models\AttendanceLog;
use Alal\Zkteco\Models\Device;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Brings punches from devices into the attendance_logs table.
 *
 *  - SDK devices: connect to ip:4370 and read the attendance buffer.
 *  - Push (ADMS) devices: queue a "DATA QUERY" command; the device uploads
 *    the logs to /iclock within seconds.
 *  - ZKBio Time: when configured, its transactions are imported too.
 */
class AttendanceSyncService
{
    public function __construct(private BioTimeSyncService $bioTime) {}

    /**
     * Sync one device. With $date only punches of that day are stored.
     *
     * @return array{device:string, ok:bool, fetched:int, inserted:int, message:string}
     */
    public function syncDevice(Device $device, ?CarbonInterface $date = null): array
    {
        if ($device->isPushDevice()) {
            return $this->requestFromPushDevice($device, $date);
        }

        try {
            $logs = $device->client()->run(fn ($zk) => $zk->getAttendance());
            $onDevice = count($logs);

            if ($date) {
                $day = $date->toDateString();
                $logs = array_values(array_filter($logs, fn ($l) => str_starts_with((string) $l['timestamp'], $day)));
            }

            $now = now();
            $inserted = AttendanceLog::insertNew(array_map(fn ($l) => [
                'device'     => $device->name,
                'user_id'    => $l['user_id'],
                'punch_at'   => $l['timestamp'],
                'state'      => $l['state'],
                'type'       => $l['type'],
                'created_at' => $now,
                'updated_at' => $now,
            ], $logs));

            $device->forceFill(['last_synced_at' => $now])->save();

            return [
                'device'   => $device->name,
                'ok'       => true,
                'fetched'  => count($logs),
                'inserted' => $inserted,
                'message'  => $date
                    ? "$onDevice on device, " . count($logs) . " on {$date->toDateString()}, $inserted new"
                    : "$onDevice fetched, $inserted new",
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'device'   => $device->name,
                'ok'       => false,
                'fetched'  => 0,
                'inserted' => 0,
                'message'  => $e->getMessage(),
            ];
        }
    }

    /** All active devices, plus ZKBio Time when configured. */
    public function syncAll(?CarbonInterface $date = null): array
    {
        $results = Device::active()
            ->orderBy('name')
            ->get()
            ->map(fn (Device $d) => $this->syncDevice($d, $date))
            ->all();

        if ($this->bioTime->enabled()) {
            $results[] = $this->bioTime->sync($date);
        }

        return $results;
    }

    private function requestFromPushDevice(Device $device, ?CarbonInterface $date): array
    {
        $from = $date ? $date->copy()->startOfDay() : Carbon::parse('2000-01-01');
        $to = $date ? $date->copy()->endOfDay() : now()->endOfDay();
        $device->requestAttlog($from, $to);

        $what = $date ? $date->toDateString() : 'all';

        return [
            'device'   => $device->name,
            'ok'       => $device->isPushing(),
            'fetched'  => 0,
            'inserted' => 0,
            'message'  => "Asked the device to upload $what logs over push; refresh in a few seconds."
                . ($device->isPushing() ? '' : ' The device has not contacted /iclock for 10 minutes - check its Cloud Server setting.'),
        ];
    }
}
