<?php

namespace Alal\Zkteco\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One punch.
 *
 * @property int $id
 * @property string $device   Device name (Device::$name)
 * @property string $user_id  User ID / PIN on the device
 * @property \Illuminate\Support\Carbon $punch_at
 * @property int $state       Verify mode: 0 password, 1 fingerprint, 2 card, 15 face
 * @property int $type        Punch: 0 check in, 1 check out, 2 break out, 3 break in, 4 OT in, 5 OT out
 */
class AttendanceLog extends Model
{
    public const PUNCH_TYPES = [0 => 'Check In', 1 => 'Check Out', 2 => 'Break Out', 3 => 'Break In', 4 => 'OT In', 5 => 'OT Out'];

    public const VERIFY_MODES = [0 => 'Password', 1 => 'Fingerprint', 2 => 'Card', 15 => 'Face'];

    protected $fillable = ['device', 'user_id', 'punch_at', 'state', 'type'];

    public function getTable(): string
    {
        return config('zkteco.tables.attendance_logs', 'zkteco_attendance_logs');
    }

    protected $casts = [
        'punch_at' => 'datetime',
        'state'    => 'integer',
        'type'     => 'integer',
    ];

    public function deviceModel(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device', 'name');
    }

    public function punchLabel(): string
    {
        return self::PUNCH_TYPES[$this->type] ?? (string) $this->type;
    }

    public function verifyLabel(): string
    {
        return self::VERIFY_MODES[$this->state] ?? (string) $this->state;
    }

    /**
     * Insert raw rows (device, user_id, punch_at, state, type, ...) and skip
     * duplicates (unique device + user_id + punch_at). Returns new rows.
     */
    public static function insertNew(array $rows): int
    {
        $inserted = 0;
        $table = (new static)->getTable();

        foreach (array_chunk($rows, 500) as $chunk) {
            $inserted += static::query()->getConnection()->table($table)->insertOrIgnore($chunk);
        }

        return $inserted;
    }
}
