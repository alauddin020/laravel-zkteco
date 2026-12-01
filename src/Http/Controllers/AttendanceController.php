<?php

namespace Alal\Zkteco\Http\Controllers;

use Alal\Zkteco\Models\AttendanceLog;
use Alal\Zkteco\Models\Device;
use Alal\Zkteco\Services\AttendanceReport;
use Alal\Zkteco\Services\AttendanceSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    /**
     * Attendance list, date-wise. Defaults to today.
     * ?view=daily shows one row per user per day (first In / last Out).
     */
    public function index(Request $request, AttendanceReport $report): View
    {
        $input = $request->validate(AttendanceReport::rules() + ['view' => ['nullable', 'in:logs,daily']]);

        $filters = $report->filters($input);
        $filters['view'] = $input['view'] ?? 'logs';
        $base = $report->query($filters);

        $logs = null;
        $daily = null;
        if ($filters['view'] === 'daily') {
            $daily = $report->daily($base);
        } else {
            $logs = (clone $base)->orderByDesc('punch_at')->paginate(100)->withQueryString();
        }

        $from = $filters['from'];
        $singleDay = $from->isSameDay($filters['to']);

        return view('zkteco::attendance.index', [
            'logs'         => $logs,
            'daily'        => $daily,
            'filters'      => $filters,
            'singleDay'    => $singleDay,
            'prevDay'      => $singleDay ? $from->copy()->subDay()->toDateString() : null,
            'nextDay'      => $singleDay ? $from->copy()->addDay()->toDateString() : null,
            'devices'      => Device::orderBy('name')->get(),
            'inRange'      => (clone $base)->count(),
            'usersInRange' => (clone $base)->distinct()->count('user_id'),
            'total'        => AttendanceLog::count(),
            'today'        => AttendanceLog::whereBetween('punch_at', [today(), today()->endOfDay()])->count(),
        ]);
    }

    /** "Sync today" / "Sync all" buttons. */
    public function sync(Request $request, AttendanceSyncService $sync): RedirectResponse
    {
        return back()->with('sync_results', static::runSync($request, $sync));
    }

    /** Shared by the dashboard and the API. */
    public static function runSync(Request $request, AttendanceSyncService $sync): array
    {
        $data = $request->validate([
            'device' => ['nullable', 'string', Rule::exists((new Device)->getTable(), 'name')],
            'date'   => ['nullable', 'date'],
        ]);

        $date = isset($data['date']) ? Carbon::parse($data['date'])->startOfDay() : null;

        $results = isset($data['device'])
            ? [$sync->syncDevice(Device::where('name', $data['device'])->firstOrFail(), $date)]
            : $sync->syncAll($date);

        return $results ?: [[
            'device'   => '-',
            'ok'       => false,
            'fetched'  => 0,
            'inserted' => 0,
            'message'  => 'No active devices (and BIOTIME_URL is not set). Add or activate a device first.',
        ]];
    }
}
