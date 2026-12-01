<?php

namespace Alal\Zkteco\Console;

use Alal\Zkteco\ZktecoManager;
use Illuminate\Console\Command;
use Throwable;

class TestConnectionCommand extends Command
{
    protected $signature = 'zkteco:test
        {device? : Device name (database or config/zkteco.php)}
        {--ip= : Connect to this IP instead of a stored device}
        {--port=4370}
        {--key=0 : Comm key, e.g. 000000}
        {--protocol=auto : udp | tcp | auto}
        {--timeout=5}';

    protected $description = 'Connect to a ZKTeco device over the SDK and show its info';

    public function handle(ZktecoManager $manager): int
    {
        try {
            $zk = $this->option('ip')
                ? $manager->make(
                    $this->option('ip'),
                    (int) $this->option('port'),
                    $this->option('key'),
                    $this->option('protocol'),
                    (int) $this->option('timeout')
                )
                : $manager->device($this->argument('device'));

            $zk->connect();
            $sizes = $zk->sizes();

            $this->info('Connected via ' . strtoupper($zk->protocol()) . ($zk->isSecure() ? ' (secure encrypted session)' : ''));
            $this->table(['Field', 'Value'], [
                ['Firmware', $zk->version()],
                ['Serial', $zk->serialNumber()],
                ['Device name', $zk->deviceName()],
                ['Platform', $zk->platform()],
                ['Device time', $zk->getTime()],
                ['Users', $sizes['users']],
                ['Fingerprints', $sizes['fingers']],
                ['Attendance records', $sizes['records']],
            ]);

            if ($sizes['records'] === 0) {
                $this->warn('0 attendance records over the SDK. Some firmware only gives logs over push (ADMS); see the README.');
            }

            $zk->disconnect();

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
