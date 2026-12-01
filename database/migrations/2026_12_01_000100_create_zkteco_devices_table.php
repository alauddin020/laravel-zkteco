<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateZktecoDevicesTable extends Migration
{
    public function up(): void
    {
        $table = config('zkteco.tables.devices', 'zkteco_devices');

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();          // attendance_logs.device holds this name
            $table->string('model', 100)->nullable();      // e.g. ZMM510-NF24VB Ver2.2.1
            $table->string('location', 150)->nullable();
            $table->string('ip', 45);
            $table->string('protocol', 10)->default('udp'); // udp / tcp / auto
            $table->unsignedInteger('port')->default(4370);
            $table->string('comm_key', 20)->default('0');
            $table->unsignedTinyInteger('timeout')->default(5);
            $table->boolean('status')->default(true);       // active devices are synced
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        // Copy the devices from config('zkteco.devices') into the table.
        $now = now();
        $legacySync = (array) config('zkteco.sync_devices', []);

        foreach ((array) config('zkteco.devices', []) as $name => $cfg) {
            if (empty($cfg['ip'])) {
                continue;
            }

            DB::table($table)->insert([
                'name'       => $name,
                'model'      => $cfg['model'] ?? null,
                'location'   => $cfg['location'] ?? null,
                'ip'         => $cfg['ip'],
                'protocol'   => $cfg['protocol'] ?? 'udp',
                'port'       => (int) ($cfg['port'] ?? 4370),
                'comm_key'   => (string) ($cfg['comm_key'] ?? '0'),
                'timeout'    => (int) ($cfg['timeout'] ?? 5),
                'status'     => (bool) ($cfg['status'] ?? ($legacySync === [] || in_array($name, $legacySync, true))),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(config('zkteco.tables.devices', 'zkteco_devices'));
    }
}
