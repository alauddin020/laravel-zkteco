<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPushColumnsToZktecoDevicesTable extends Migration
{
    public function up(): void
    {
        $table = config('zkteco.tables.devices', 'zkteco_devices');

        if (Schema::hasColumn($table, 'serial_number')) {
            return;
        }

        Schema::table($table, function (Blueprint $table) {
            // Push (ADMS) devices send their serial number (SN=...)
            $table->string('serial_number', 50)->nullable()->unique()->after('location');
            $table->timestamp('last_push_at')->nullable()->after('last_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table(config('zkteco.tables.devices', 'zkteco_devices'), function (Blueprint $table) {
            $table->dropUnique(['serial_number']);
            $table->dropColumn(['serial_number', 'last_push_at']);
        });
    }
}
