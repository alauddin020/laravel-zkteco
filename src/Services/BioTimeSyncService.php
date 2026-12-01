<?php

namespace Alal\Zkteco\Services;

use Alal\Zkteco\Models\AttendanceLog;
use Alal\Zkteco\Models\Device;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Imports punches from the ZKBio Time (BioTime 8.x web) REST API.
 *
 * Useful when ZKBio Time already receives the device's punches over ADMS
 * and the SDK returns none (new secure firmware).
 *
 *   POST /api-token-auth/              {username, password} -> {token}
 *   GET  /iclock/api/terminals/        sn, alias, ip_address
 *   GET  /iclock/api/transactions/     emp_code, punch_time, punch_state, verify_type, terminal_sn
 */
class BioTimeSyncService
{
    public function enabled(): bool
    {
        return filled(config('zkteco.biotime.url'));
    }

    /**
     * @return array{device:string, ok:bool, fetched:int, inserted:int, message:string}
     */
    public function sync(?CarbonInterface $date = null, ?CarbonInterface $to = null): array
    {
        try {
            $devices = $this->terminalDevices();

            $query = ['page_size' => config('zkteco.biotime.page_size', 500)];
            if ($date) {
                $query['start_time'] = $date->copy()->startOfDay()->format('Y-m-d H:i:s');
                $query['end_time'] = ($to ?? $date)->copy()->endOfDay()->format('Y-m-d H:i:s');
            }

            $now = now();
            $fetched = 0;
            $inserted = 0;
            $perDevice = [];

            foreach ($this->pages('/iclock/api/transactions/', $query) as $items) {
                $rows = [];
                foreach ($items as $t) {
                    $row = $this->row($t, $devices, $now);
                    if ($row) {
                        $rows[] = $row;
                        $perDevice[$row['device']] = ($perDevice[$row['device']] ?? 0) + 1;
                    }
                }
                $fetched += count($rows);
                $inserted += AttendanceLog::insertNew($rows);
            }

            Device::whereIn('name', array_keys($perDevice))->update(['last_synced_at' => $now]);

            $range = $date ? ' on ' . $date->toDateString() . ($to && ! $to->isSameDay($date) ? ' → ' . $to->toDateString() : '') : '';

            return [
                'device'   => 'ZKBio Time',
                'ok'       => true,
                'fetched'  => $fetched,
                'inserted' => $inserted,
                'message'  => "$fetched punches$range, $inserted new"
                    . ($perDevice ? ' (' . collect($perDevice)->map(fn ($n, $d) => "$d: $n")->implode(', ') . ')' : ''),
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'device'   => 'ZKBio Time',
                'ok'       => false,
                'fetched'  => 0,
                'inserted' => 0,
                'message'  => $e->getMessage(),
            ];
        }
    }

    /** One ZKBio Time transaction -> attendance_logs row */
    private function row(array $t, array $devices, $now): ?array
    {
        $user = trim((string) ($t['emp_code'] ?? ''));
        $time = $t['punch_time'] ?? null;
        if ($user === '' || ! $time) {
            return null;
        }

        $sn = (string) ($t['terminal_sn'] ?? '');
        $device = $devices[$sn] ?? ($sn !== ''
            ? Device::resolveBySerial($sn, null, ['location' => $t['terminal_alias'] ?? null])->name
            : 'biotime');

        $state = $t['punch_state'] ?? 0;

        return [
            'device'     => $device,
            'user_id'    => mb_substr($user, 0, 50),
            'punch_at'   => Carbon::parse($time)->format('Y-m-d H:i:s'),
            'type'       => is_numeric($state) ? min(255, (int) $state) : 0,
            'state'      => min(255, (int) ($t['verify_type'] ?? 0)),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * ZKBio Time terminals -> our device names (matched by serial, then IP).
     *
     * @return array<string, string>
     */
    private function terminalDevices(): array
    {
        $map = [];

        try {
            foreach ($this->pages('/iclock/api/terminals/', ['page_size' => 200]) as $items) {
                foreach ($items as $term) {
                    $sn = (string) ($term['sn'] ?? '');
                    if ($sn === '') {
                        continue;
                    }
                    $map[$sn] = Device::resolveBySerial($sn, $term['ip_address'] ?? null, [
                        'location' => $term['alias'] ?? null,
                    ])->name;
                }
            }
        } catch (Throwable $e) {
            // Without the terminal list, transactions are matched by terminal_sn
            report($e);
        }

        return $map;
    }

    /** Paginated GET; yields each page's data array. */
    private function pages(string $path, array $query): \Generator
    {
        $page = 1;

        do {
            $res = $this->request()->get($path, $query + ['page' => $page]);

            if ($res->status() === 401 || $res->status() === 403) {
                Cache::forget($this->tokenKey());
                $res = $this->request()->get($path, $query + ['page' => $page]);
            }
            if ($res->status() === 404 && $page > 1) {
                return; // past the last page
            }
            if (! $res->successful()) {
                throw new RuntimeException("ZKBio Time $path HTTP {$res->status()}: " . mb_substr($res->body(), 0, 200));
            }

            $json = $res->json();
            $items = $json['data'] ?? $json['results'] ?? [];
            if (! is_array($items) || $items === []) {
                return;
            }

            yield $items;

            $page++;
        } while (! empty($json['next']) && $page < 10000);
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('zkteco.biotime.url'), '/'))
            ->timeout(config('zkteco.biotime.timeout', 20))
            ->acceptJson()
            ->withHeaders(['Authorization' => $this->authHeader()]);
    }

    /** Token auth: /api-token-auth/ (Token), falling back to /jwt-api-token-auth/ (JWT). */
    private function authHeader(): string
    {
        return Cache::remember($this->tokenKey(), now()->addHours(6), function () {
            $base = rtrim((string) config('zkteco.biotime.url'), '/');
            $creds = [
                'username' => config('zkteco.biotime.username'),
                'password' => config('zkteco.biotime.password'),
            ];

            $errors = [];
            foreach (['/api-token-auth/' => 'Token', '/jwt-api-token-auth/' => 'JWT'] as $path => $scheme) {
                $res = Http::timeout(config('zkteco.biotime.timeout', 20))->acceptJson()->post($base . $path, $creds);
                if ($res->successful() && filled($res->json('token'))) {
                    return $scheme . ' ' . $res->json('token');
                }
                $errors[] = "$path HTTP {$res->status()}";
            }

            throw new RuntimeException('ZKBio Time login failed (' . implode(', ', $errors) . '). Check BIOTIME_USERNAME / BIOTIME_PASSWORD.');
        });
    }

    private function tokenKey(): string
    {
        return 'zkteco:biotime-token:' . md5(config('zkteco.biotime.url') . '|' . config('zkteco.biotime.username'));
    }
}
