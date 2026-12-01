<?php

namespace Alal\Zkteco\Http\Controllers;

use Alal\Zkteco\Models\AttendanceLog;
use Alal\Zkteco\Models\Device;
use Alal\Zkteco\Support\Packet;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * ZKTeco ADMS ("Cloud Server" / push) receiver.
 *
 * Set the device's COMM > Cloud Server Setting to this app's IP:port and the
 * device sends every punch over HTTP. Push 2.x and 3.x are supported:
 *
 *   GET  /iclock/cdata?SN=..&options=all    handshake, server options
 *   POST /iclock/registry?SN=..             3.x registration -> RegistryCode
 *   GET  /iclock/push?SN=..                 3.x server config
 *   POST /iclock/cdata?SN=..&table=ATTLOG   2.x punches  "PIN\tTIME\tSTATUS\tVERIFY..."
 *   POST /iclock/cdata?SN=..&table=rtlog    3.x punches  "time=..\tpin=..\tverifytype=.."
 *   GET  /iclock/getrequest?SN=..           poll for queued commands
 *   POST /iclock/querydata?SN=..            answer to DATA QUERY (3.x)
 *   POST /iclock/devicecmd?SN=..            command result
 *
 * With config('zkteco.iclock.forward_url') every request is also relayed
 * unchanged to another ADMS server (e.g. ZKBio Time) and that server's reply
 * is returned to the device, so both systems receive the punches.
 */
class IclockController extends Controller
{
    public function handle(Request $request, string $path = ''): Response
    {
        $path = trim($path, '/');
        $sn = $this->serial($request);

        $this->logRequest($request, $path, $sn);

        if ($request->isMethod('post') && $sn !== '' && $this->carriesPunches($request, $path)) {
            $this->storePunches($request, $sn);
        } elseif ($sn !== '') {
            Device::where('serial_number', $sn)->update(['last_push_at' => now()]);
        }

        if ($upstream = $this->upstream()) {
            return $this->forward($request, $upstream, $path);
        }

        return match (true) {
            $path === 'cdata' && $request->isMethod('get') => $this->handshake($request, $sn),
            $path === 'cdata'                               => $this->text($this->cdataReply($request)),
            $path === 'registry' && $sn !== ''              => $this->registry($request, $sn),
            $path === 'push' && $sn !== ''                  => $this->pushConfig($sn),
            $path === 'getrequest' && $sn !== ''            => $this->commands($sn),
            $path === 'devicecmd'                           => $this->commandResult($request, $sn),
            default                                         => $this->text('OK'),
        };
    }

    /**
     * Parse punch lines into attendance_logs rows. Formats:
     *
     *   2.x ATTLOG:  "393\t2026-12-01 09:38:00\t0\t15\t0..."  (PIN, time, status, verify)
     *   3.x rtlog:   "time=2026-12-01 09:38:00\tpin=393\t...\tinoutstatus=0\tverifytype=15"
     *   querydata:   "transaction pin=393\tverified=15\tinoutstate=0\ttime_second=812345678"
     *
     * status / inoutstatus -> type (0 in, 1 out, ...); verify -> state (1 finger, 15 face, ...).
     */
    public function parseAttlog(string $body, string $deviceName): array
    {
        $now = now();
        $rows = [];

        foreach (preg_split('/\r\n|\n|\r/', $body) as $line) {
            $p = $this->parsePunchLine(trim($line));
            if (! $p) {
                continue;
            }

            $rows[] = [
                'device'     => $deviceName,
                'user_id'    => Str::limit($p['pin'], 50, ''),
                'punch_at'   => $p['time'],
                'type'       => min(255, max(0, $p['type'])),
                'state'      => min(255, max(0, $p['state'])),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        return $rows;
    }

    /* ------------------------------------------------------------------ */
    /*  Protocol replies                                                   */
    /* ------------------------------------------------------------------ */

    /** GET /iclock/cdata: first contact; ATTLOGStamp=None uploads all stored logs. */
    private function handshake(Request $request, string $sn): Response
    {
        if ($sn === '') {
            return $this->text('OK');
        }

        $this->resolveDevice($request, $sn);

        return $this->text(implode("\n", [
            "GET OPTION FROM: $sn",
            'ATTLOGStamp=None',
            'OPERLOGStamp=9999',
            'ATTPHOTOStamp=None',
            'ErrorDelay=30',
            'Delay=10',
            'TransTimes=00:00;14:05',
            'TransInterval=1',
            'TransFlag=TransData AttLog',
            'TimeZone=' . $this->timezoneHours(),
            'Realtime=1',
            'Encrypt=None',
        ]) . "\n");
    }

    /** POST /iclock/registry (Push 3.x): register the device. */
    private function registry(Request $request, string $sn): Response
    {
        $this->resolveDevice($request, $sn);
        Cache::put('zkteco:iclock:v3:' . $sn, true, now()->addYear());

        return $this->text('RegistryCode=' . $this->registryCode($sn));
    }

    /** GET /iclock/push (Push 3.x): server config after registration. */
    private function pushConfig(string $sn): Response
    {
        Cache::put('zkteco:iclock:v3:' . $sn, true, now()->addYear());

        return $this->text(implode("\n", [
            'ServerVersion=3.1.1',
            'ServerName=ADMS',
            'PushVersion=3.1.1',
            'ErrorDelay=30',
            'RequestDelay=3',
            "TransTimes=00:00\t14:00",
            'TransInterval=1',
            "TransTables=User\tTransaction",
            'Realtime=1',
            'SessionID=' . $this->registryCode($sn),
            'TimeoutSec=10',
            'TimeZone=' . $this->timezoneHours(),
        ]) . "\n");
    }

    /** GET /iclock/getrequest: hand queued commands (e.g. DATA QUERY) to the device. */
    private function commands(string $sn): Response
    {
        $cmds = Device::pullCommands($sn);

        if ($cmds !== []) {
            Log::info("zkteco iclock [$sn] commands sent: " . implode(' | ', $cmds));
        }

        return $this->text($cmds === [] ? 'OK' : implode("\n", $cmds) . "\n");
    }

    /** POST /iclock/devicecmd: result of a command (ID=..&Return=..&CMD=..). */
    private function commandResult(Request $request, string $sn): Response
    {
        Log::info("zkteco iclock [$sn] command result: " . trim($request->getContent()));

        return $this->text('OK');
    }

    private function cdataReply(Request $request): string
    {
        if (! in_array($this->table($request), ['attlog', 'rtlog', 'transaction'], true)) {
            return 'OK';
        }

        return 'OK: ' . count($this->parseAttlog($request->getContent(), ''));
    }

    /* ------------------------------------------------------------------ */
    /*  Punches                                                            */
    /* ------------------------------------------------------------------ */

    /** POSTs that carry punches: cdata ATTLOG / rtlog / transaction and querydata. */
    private function carriesPunches(Request $request, string $path): bool
    {
        $table = $this->table($request);

        if ($path === 'cdata') {
            return in_array($table, ['attlog', 'rtlog', 'transaction'], true);
        }

        if ($path === 'querydata') {
            return in_array($table, ['', 'transaction', 'attlog'], true)
                && strtolower((string) $request->query('type', 'tabledata')) === 'tabledata';
        }

        return false;
    }

    private function storePunches(Request $request, string $sn): void
    {
        $device = $this->resolveDevice($request, $sn);
        $rows = $this->parseAttlog($request->getContent(), $device->name);
        $inserted = AttendanceLog::insertNew($rows);

        $device->forceFill(['last_push_at' => now()])->save();

        Log::info("zkteco iclock [$sn -> {$device->name}] " . count($rows) . " punches received, $inserted new");
    }

    /** @return array{pin:string,time:string,type:int,state:int}|null */
    private function parsePunchLine(string $line): ?array
    {
        if ($line === '') {
            return null;
        }

        if (str_contains($line, '=')) {
            // "transaction pin=..": drop the leading table name
            $line = preg_replace('/^[A-Za-z_]+ (?=[A-Za-z_]+=)/', '', $line);

            $kv = [];
            foreach (preg_split('/\t+/', $line) as $pair) {
                [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
                $kv[strtolower(trim($k))] = trim($v);
            }

            $pin = $kv['pin'] ?? $kv['userid'] ?? $kv['user_id'] ?? '';
            $time = $kv['time'] ?? $kv['checktime'] ?? $kv['datetime'] ?? '';
            if ($time === '' && isset($kv['time_second']) && is_numeric($kv['time_second'])) {
                $time = Packet::decodeTime(pack('V', (int) $kv['time_second']));
            }
            $type = $kv['inoutstatus'] ?? $kv['inoutstate'] ?? $kv['status'] ?? $kv['state'] ?? 0;
            $state = $kv['verifytype'] ?? $kv['verified'] ?? $kv['verify'] ?? 0;
        } else {
            $f = explode("\t", $line);
            $pin = trim($f[0] ?? '');
            $time = trim($f[1] ?? '');
            $type = $f[2] ?? 0;
            $state = $f[3] ?? 0;
        }

        // PIN 0 / empty = no user (unknown face, door events, ...)
        if ($pin === '' || $pin === '0' || ! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $time)) {
            return null;
        }

        return ['pin' => $pin, 'time' => $time, 'type' => (int) $type, 'state' => (int) $state];
    }

    /* ------------------------------------------------------------------ */
    /*  Forwarding                                                         */
    /* ------------------------------------------------------------------ */

    /** Relay the request unchanged to the upstream ADMS server and return its reply. */
    private function forward(Request $request, string $upstream, string $path): Response
    {
        // The device's exact query string (Request::getQueryString() re-sorts it)
        $qs = (string) $request->server('QUERY_STRING', '');
        if ($qs === '') {
            $qs = (string) parse_url((string) $request->server('REQUEST_URI', ''), PHP_URL_QUERY);
        }
        $url = $upstream . '/iclock/' . $path . ($qs !== '' ? '?' . $qs : '');

        try {
            $res = Http::timeout((int) config('zkteco.iclock.forward_timeout', 15))
                ->withHeaders(array_filter([
                    'User-Agent'      => $request->userAgent(),
                    'X-Forwarded-For' => $request->ip(),
                ]))
                ->withBody($request->getContent(), $request->header('Content-Type', 'text/plain'))
                ->send($request->method(), $url);

            return response($res->body(), $res->status(), [
                'Content-Type' => $res->header('Content-Type') ?: 'text/plain',
            ]);
        } catch (Throwable $e) {
            // Upstream down: fail so the device retries later. The punches are
            // already stored here and duplicates are ignored.
            Log::warning("zkteco iclock forward to $url failed: " . $e->getMessage());

            return response('Upstream unavailable', 503, ['Content-Type' => 'text/plain']);
        }
    }

    private function upstream(): ?string
    {
        $url = rtrim((string) config('zkteco.iclock.forward_url'), '/');

        return $url !== '' ? $url : null;
    }

    /* ------------------------------------------------------------------ */
    /*  Helpers                                                            */
    /* ------------------------------------------------------------------ */

    private function logRequest(Request $request, string $path, string $sn): void
    {
        // getrequest / ping arrive every few seconds
        if (! config('zkteco.iclock.log_requests', true) || in_array($path, ['getrequest', 'ping'], true)) {
            return;
        }

        $body = $request->getContent();
        Log::info("zkteco iclock [$sn] {$request->method()} /iclock/$path?" . $request->server('QUERY_STRING', '')
            . ($body !== '' ? ' body: ' . Str::limit($body, 300) : ''));
    }

    private function table(Request $request): string
    {
        return strtolower((string) $request->query('table', $request->query('tablename', '')));
    }

    private function serial(Request $request): string
    {
        return trim((string) $request->query('SN', $request->query('sn', '')));
    }

    private function resolveDevice(Request $request, string $sn): Device
    {
        return Device::resolveBySerial($sn, $request->ip());
    }

    private function registryCode(string $sn): string
    {
        return substr(hash('sha256', $sn . '|' . config('app.key')), 0, 10);
    }

    private function timezoneHours(): int
    {
        return (int) round(now()->utcOffset() / 60);
    }

    private function text(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'text/plain']);
    }
}
