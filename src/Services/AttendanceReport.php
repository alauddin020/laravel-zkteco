<?php

namespace Alal\Zkteco\Services;

use Alal\Zkteco\Models\AttendanceLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Attendance queries shared by the dashboard and the JSON API:
 * date-wise punch list and the daily In / Out summary.
 */
class AttendanceReport
{
    /** Validation rules for the filters. */
    public static function rules(): array
    {
        return [
            'device'    => ['nullable', 'string', 'max:50'],
            'user_id'   => ['nullable', 'string', 'max:50'],
            'date_from' => ['nullable', 'date'],
            'date_to'   => ['nullable', 'date'],
        ];
    }

    /**
     * Normalise filters: no date = today, one date = that day, swapped
     * range fixed. Adds Carbon 'from' / 'to'.
     */
    public function filters(array $input): array
    {
        $f = array_intersect_key($input, array_flip(['device', 'user_id', 'date_from', 'date_to']));

        if (empty($f['date_from']) && empty($f['date_to'])) {
            $f['date_from'] = $f['date_to'] = today()->toDateString();
        }
        $f['date_from'] = $f['date_from'] ?? $f['date_to'];
        $f['date_to'] = $f['date_to'] ?? $f['date_from'];

        $from = Carbon::parse($f['date_from'])->startOfDay();
        $to = Carbon::parse($f['date_to'])->endOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $f['date_from'] = $from->toDateString();
        $f['date_to'] = $to->toDateString();
        $f['from'] = $from;
        $f['to'] = $to;

        return $f;
    }

    /** Punches matching the (normalised) filters. */
    public function query(array $f): Builder
    {
        return AttendanceLog::query()
            ->when($f['device'] ?? null, fn ($q, $v) => $q->where('device', $v))
            ->when($f['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->whereBetween('punch_at', [$f['from'], $f['to']]);
    }

    /**
     * One row per date + user: first punch (In), last punch (Out), count,
     * duration and every punch of that day.
     */
    public function daily(Builder $query, int $perPage = 100): LengthAwarePaginator
    {
        $page = (clone $query)
            ->select([
                DB::raw('DATE(punch_at) as day'),
                'user_id',
                DB::raw('MIN(punch_at) as first_punch'),
                DB::raw('MAX(punch_at) as last_punch'),
                DB::raw('COUNT(*) as punches'),
            ])
            ->groupBy(DB::raw('DATE(punch_at)'), 'user_id')
            ->orderByDesc('day')
            ->orderBy('user_id')
            ->paginate($perPage)
            ->withQueryString();

        if ($page->isEmpty()) {
            return $page;
        }

        // All punches of this page's users in one query, split by date + user
        $items = collect($page->items());
        $all = (clone $query)
            ->whereIn('user_id', $items->pluck('user_id')->unique())
            ->whereBetween('punch_at', [$items->min('first_punch'), $items->max('last_punch')])
            ->orderBy('punch_at')
            ->get(['user_id', 'punch_at', 'type', 'state', 'device'])
            ->groupBy(fn ($l) => $l->punch_at->toDateString() . '|' . $l->user_id);

        $page->getCollection()->transform(function ($row) use ($all) {
            $row->day = Carbon::parse($row->day)->toDateString();
            $row->first_punch = Carbon::parse($row->first_punch);
            $row->last_punch = Carbon::parse($row->last_punch);
            $row->times = $all->get($row->day . '|' . $row->user_id, collect());
            $row->worked = $row->punches > 1 ? $row->first_punch->diff($row->last_punch) : null;

            return $row;
        });

        return $page;
    }
}
