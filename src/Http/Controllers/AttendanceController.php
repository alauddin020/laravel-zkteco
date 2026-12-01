<?php

namespace Alal\Zkteco\Http\Controllers;

use Illuminate\Routing\Controller;
use Alal\Zkteco\Models\AttendanceLog;
use Alal\Zkteco\Models\Device;
use Alal\Zkteco\Services\AttendanceSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    /**
     * Attendance list, date-wise. Defaults to today.
     * ?view=daily shows one row per user per day (first In / last Out).
     */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'device' => ['nullable', 'string', 'max:50'],
            'user_id' => ['nullable', 'string', 'max:50'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'view' => ['nullable', 'in:logs,daily'],
        ]);

        // No date given: today
        if (empty($filters['date_from']) && empty($filters['date_to'])) {
            $filters['date_from'] = $filters['date_to'] = today()->toDateString();
        }
        $filters['date_from'] ??= $filters['date_to'];
        $filters['date_to'] ??= $filters['date_from'];
        $filters['view'] ??= 'logs';

        $from = Carbon::parse($filters['date_from'])->startOfDay();
        $to = Carbon::parse($filters['date_to'])->endOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            $filters['date_from'] = $from->toDateString();
            $filters['date_to'] = $to->toDateString();
        }

        $base = AttendanceLog::query()
            ->when($filters['device'] ?? null, fn ($q, $v) => $q->where('device', $v))
            ->when($filters['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->whereBetween('punch_at', [$from, $to]);

        if ($filters['view'] === 'daily') {
            $rows = $this->dailySummary(clone $base);
            $logs = null;
        } else {
            $logs = (clone $base)
                ->orderByDesc('punch_at')
                ->paginate(100)
                ->withQueryString();
            $rows = null;
        }

        $singleDay = $from->isSameDay($to);

        return view('zkteco::attendance.index', [
            'logs' => $logs,
            'daily' => $rows,
            'filters' => $filters,
            'singleDay' => $singleDay,
            'prevDay' => $singleDay ? $from->copy()->subDay()->toDateString() : null,
            'nextDay' => $singleDay ? $from->copy()->addDay()->toDateString() : null,
            'devices' => Device::orderBy('name')->get(),
            'inRange' => (clone $base)->count(),
            'usersInRange' => (clone $base)->distinct()->count('user_id'),
            'total' => AttendanceLog::count(),
            'today' => AttendanceLog::whereBetween('punch_at', [today(), today()->endOfDay()])->count(),
        ]);
    }

    /** Grouped by date + user: first punch (In), last punch (Out) and every punch time. */
    private function dailySummary($query)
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
            ->paginate(100)
            ->withQueryString();

        if ($page->isEmpty()) {
            return $page;
        }

        // Load all punches of this page's users in one query, then split by date + user
        $min = collect($page->items())->min('first_punch');
        $max = collect($page->items())->max('last_punch');

        $all = (clone $query)
            ->whereIn('user_id', collect($page->items())->pluck('user_id')->unique())
            ->whereBetween('punch_at', [$min, $max])
            ->orderBy('punch_at')
            ->get(['user_id', 'punch_at', 'type', 'device'])
            ->groupBy(fn ($l) => $l->punch_at->toDateString().'|'.$l->user_id);

        $page->getCollection()->transform(function ($row) use ($all) {
            $row->first_punch = Carbon::parse($row->first_punch);
            $row->last_punch = Carbon::parse($row->last_punch);
            $row->times = $all->get(Carbon::parse($row->day)->toDateString().'|'.$row->user_id, collect());
            $row->worked = $row->punches > 1 ? $row->first_punch->diff($row->last_punch) : null;

            return $row;
        });

        return $page;
    }

    /** "Sync today" / "Sync all" buttons. */
    public function sync(Request $request, AttendanceSyncService $sync): RedirectResponse
    {
        $data = $request->validate([
            'device' => ['nullable', 'string', Rule::exists((new Device)->getTable(), 'name')],
            'date' => ['nullable', 'date'],
        ]);

        $date = isset($data['date']) ? Carbon::parse($data['date'])->startOfDay() : null;

        $results = isset($data['device'])
            ? [$sync->syncDevice(Device::where('name', $data['device'])->firstOrFail(), $date)]
            : $sync->syncAll($date);

        if ($results === []) {
            $results = [['device' => '-', 'ok' => false, 'message' => 'No active devices (and BIOTIME_URL is not set). Add or activate a device on the Devices page.']];
        }

        return back()->with('sync_results', $results);
    }
}
