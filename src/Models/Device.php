<?php

namespace Alal\Zkteco\Models;

use Alal\Zkteco\Facades\Zkteco;
use Alal\Zkteco\ZKClient;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * A ZKTeco device.
 *
 * Pull (SDK):  the app connects to ip:port (4370) with comm_key / protocol.
 * Push (ADMS): the device calls /iclock/... and is matched by serial_number.
 *
 * @property int $id
 * @property string $name
 * @property string|null $model
 * @property string|null $location
 * @property string|null $serial_number
 * @property string $ip
 * @property string $protocol
 * @property int $port
 * @property string $comm_key
 * @property int $timeout
 * @property bool $status
 * @property \Illuminate\Support\Carbon|null $last_synced_at
 * @property \Illuminate\Support\Carbon|null $last_push_at
 */
class Device extends Model
{
    public const PROTOCOLS = ['udp', 'tcp', 'auto'];

    protected $fillable = [
        'name', 'model', 'location', 'serial_number', 'ip', 'protocol', 'port',
        'comm_key', 'timeout', 'status', 'last_synced_at', 'last_push_at',
    ];

    protected $attributes = [
        'protocol' => 'udp',
        'port'     => 4370,
        'comm_key' => '0',
        'timeout'  => 5,
        'status'   => true,
    ];

    public function getTable(): string
    {
        return config('zkteco.tables.devices', 'zkteco_devices');
    }

    // $casts property (not casts()) so it works on every Laravel version
    protected $casts = [
        'port'           => 'integer',
        'timeout'        => 'integer',
        'status'         => 'boolean',
        'last_synced_at' => 'datetime',
        'last_push_at'   => 'datetime',
    ];

    protected static function booted(): void
    {
        // Renaming a device moves its attendance logs to the new name.
        static::updated(function (Device $device) {
            if ($device->wasChanged('name')) {
                AttendanceLog::where('device', $device->getOriginal('name'))
                    ->update(['device' => $device->name]);
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'name';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(AttendanceLog::class, 'device', 'name');
    }

    /** SDK client built from this device's settings. */
    public function client(): ZKClient
    {
        return Zkteco::make(
            $this->ip,
            $this->port ?: 4370,
            $this->comm_key ?? 0,
            $this->protocol ?: 'udp',
            $this->timeout ?: 5,
        );
    }

    /**
     * Find a device by serial number. If none, give the serial to a device
     * with the same IP that has no serial yet; otherwise create an inactive
     * (push-only) device named "sn-<serial>".
     */
    public static function resolveBySerial(string $sn, ?string $ip = null, array $extra = []): self
    {
        $device = static::where('serial_number', $sn)->first();
        if ($device) {
            return $device;
        }

        if ($ip) {
            $device = static::where('ip', $ip)->whereNull('serial_number')->first();
            if ($device) {
                $device->forceFill(['serial_number' => $sn])->save();

                return $device;
            }
        }

        return static::create(array_merge([
            'name'          => 'sn-' . strtolower(preg_replace('/[^A-Za-z0-9_-]/', '', $sn)),
            'serial_number' => $sn,
            'ip'            => $ip ?: '0.0.0.0',
            'protocol'      => 'tcp',
            'status'        => false,
        ], array_filter($extra)));
    }

    /** Push device: talked to /iclock in the last 10 minutes. */
    public function isPushing(): bool
    {
        return $this->serial_number && $this->last_push_at && $this->last_push_at->gt(now()->subMinutes(10));
    }

    /** Uses push (ADMS) instead of the SDK. */
    public function isPushDevice(): bool
    {
        return (bool) ($this->serial_number && $this->last_push_at);
    }

    /** Device registered with ADMS Push 3.x (/iclock/registry). */
    public function usesPushV3(): bool
    {
        return (bool) Cache::get('zkteco:iclock:v3:' . $this->serial_number);
    }

    /**
     * Queue an ADMS command. The device fetches it on its next
     * /iclock/getrequest poll (every few seconds).
     */
    public function queueCommand(string $command): int
    {
        $id = (int) Cache::increment('zkteco:iclock:cmd-id');
        $key = 'zkteco:iclock:cmds:' . $this->serial_number;

        static::withCacheLock($key, function () use ($key, $id, $command) {
            $cmds = Cache::get($key, []);
            $cmds[] = "C:$id:$command";
            Cache::put($key, $cmds, now()->addDay());
        });

        return $id;
    }

    /** Ask a push device to upload its attendance logs for a time range. */
    public function requestAttlog(CarbonInterface $from, CarbonInterface $to): int
    {
        // Push 3.x: time filters are not supported by every firmware, so ask
        // for the whole transaction table; duplicates are ignored on insert.
        if ($this->usesPushV3()) {
            return $this->queueCommand('DATA QUERY tablename=transaction,fielddesc=*,filter=*');
        }

        return $this->queueCommand(
            'DATA QUERY ATTLOG StartTime=' . $from->format('Y-m-d H:i:s') . "\tEndTime=" . $to->format('Y-m-d H:i:s')
        );
    }

    /** Take (and clear) the queued commands for a serial number. */
    public static function pullCommands(string $sn): array
    {
        $key = 'zkteco:iclock:cmds:' . $sn;

        return static::withCacheLock($key, function () use ($key) {
            $cmds = Cache::get($key, []);
            Cache::forget($key);

            return $cmds;
        });
    }

    /** Run under a cache lock when the cache store supports locks. */
    private static function withCacheLock(string $key, callable $callback)
    {
        if (Cache::getStore() instanceof LockProvider) {
            return Cache::lock($key . ':lock', 5)->block(5, $callback);
        }

        return $callback();
    }
}
