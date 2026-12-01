<?php

namespace Alal\Zkteco\Console;

use Alal\Zkteco\Models\Device;
use Alal\Zkteco\Services\AttendanceSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SyncCommand extends Command
{
    protected $signature = 'zkteco:sync
        {device? : Only this device name (default: every active device)}
        {--today : Only store today\'s punches}
        {--date= : Only store punches of this date (YYYY-MM-DD, "yesterday", ...)}';

    protected $description = 'Bring attendance punches from ZKTeco devices (SDK, push and ZKBio Time) into the database';

    public function __construct()
    {
        parent::__construct();

        // Old command name keeps working (setAliases works on every Laravel version)
        $this->setAliases(['attendance:sync']);
    }

    public function handle(AttendanceSyncService $sync): int
    {
        $date = match (true) {
            (bool) $this->option('today') => today(),
            filled($this->option('date')) => Carbon::parse($this->option('date'))->startOfDay(),
            default                       => null,
        };

        if ($name = $this->argument('device')) {
            $device = Device::where('name', $name)->first();
            if (! $device) {
                $this->error("Device [$name] not found.");

                return self::FAILURE;
            }
            $results = [$sync->syncDevice($device, $date)];
        } else {
            $results = $sync->syncAll($date);
            if ($results === []) {
                $this->warn('No active devices. Add one on the dashboard (/' . trim((string) config('zkteco.routes.prefix'), '/') . '/devices).');
            }
        }

        $failed = false;
        foreach ($results as $r) {
            if ($r['ok']) {
                $this->info("[{$r['device']}] {$r['message']}");
            } else {
                $failed = true;
                $this->error("[{$r['device']}] {$r['message']}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
