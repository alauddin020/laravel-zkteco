<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateZktecoAttendanceLogsTable extends Migration
{
    public function up(): void
    {
        $table = config('zkteco.tables.attendance_logs', 'zkteco_attendance_logs');

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $table) {
            $table->id();
            $table->string('device', 50);              // Device name
            $table->string('user_id', 50);             // User ID / PIN on the device
            $table->dateTime('punch_at');
            $table->unsignedTinyInteger('state')->default(0); // verify mode
            $table->unsignedTinyInteger('type')->default(0);  // punch type
            $table->timestamps();

            $table->unique(['device', 'user_id', 'punch_at']);
            $table->index('punch_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('zkteco.tables.attendance_logs', 'zkteco_attendance_logs'));
    }
}
