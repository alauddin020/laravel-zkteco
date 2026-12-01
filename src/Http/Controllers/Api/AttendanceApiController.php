<?php

namespace Alal\Zkteco\Http\Controllers\Api;

use Alal\Zkteco\Http\Controllers\AttendanceController;
use Alal\Zkteco\Models\AttendanceLog;
use Alal\Zkteco\Services\AttendanceReport;
use Alal\Zkteco\Services\AttendanceSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * JSON API for punches.
 *
 *   GET  /api/zkteco/attendance        punches, newest first (paginated)
 *   GET  /api/zkteco/attendance/daily  one row per user per day (In / Out)
 *   POST /api/zkteco/sync              sync devices (device?, date?)
 *
 * Filters: device, user_id, date_from, date_to (default today), per_page (1-500).
 */
class AttendanceApiController extends Controller
{
    public function index(Request $request, AttendanceReport $report): JsonResponse
    {
        $f = $report->filters($request->validate($this->rules()));

        $page = $report->query($f)
            ->orderByDesc('punch_at')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $page->getCollection()->transform(fn (AttendanceLog $log) => static::punch($log));

        return response()->json(['filters' => $this->publicFilters($f)] + $page->toArray());
    }

    public function daily(Request $request, AttendanceReport $report): JsonResponse
    {
        $f = $report->filters($request->validate($this->rules()));

        $page = $report->daily($report->query($f), $this->perPage($request));

        $page->getCollection()->transform(fn ($row) => [
            'date'             => $row->day,
            'user_id'          => $row->user_id,
            'in'               => $row->first_punch->format('Y-m-d H:i:s'),
            'out'              => $row->punches > 1 ? $row->last_punch->format('Y-m-d H:i:s') : null,
            'duration_minutes' => $row->punches > 1 ? intdiv($row->last_punch->getTimestamp() - $row->first_punch->getTimestamp(), 60) : null,
            'punches'          => (int) $row->punches,
            'times'            => $row->times->map(fn (AttendanceLog $l) => [
                'time'   => $l->punch_at->format('H:i:s'),
                'type'   => $l->type,
                'punch'  => $l->punchLabel(),
                'verify' => $l->verifyLabel(),
                'device' => $l->device,
            ])->values(),
        ]);

        return response()->json(['filters' => $this->publicFilters($f)] + $page->toArray());
    }

    public function sync(Request $request, AttendanceSyncService $sync): JsonResponse
    {
        $results = AttendanceController::runSync($request, $sync);

        return response()->json([
            'ok'      => collect($results)->every(fn ($r) => $r['ok']),
            'results' => $results,
        ]);
    }

    public static function punch(AttendanceLog $log): array
    {
        return [
            'id'       => $log->id,
            'device'   => $log->device,
            'user_id'  => $log->user_id,
            'punch_at' => $log->punch_at->format('Y-m-d H:i:s'),
            'date'     => $log->punch_at->toDateString(),
            'time'     => $log->punch_at->format('H:i:s'),
            'type'     => $log->type,
            'punch'    => $log->punchLabel(),
            'state'    => $log->state,
            'verify'   => $log->verifyLabel(),
        ];
    }

    private function rules(): array
    {
        return AttendanceReport::rules() + ['per_page' => ['nullable', 'integer', 'between:1,500']];
    }

    private function perPage(Request $request): int
    {
        return (int) $request->input('per_page', 100);
    }

    private function publicFilters(array $f): array
    {
        return array_diff_key($f, array_flip(['from', 'to']));
    }
}
