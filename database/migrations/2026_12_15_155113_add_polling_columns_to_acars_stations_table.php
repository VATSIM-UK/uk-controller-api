<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acars_stations', function (Blueprint $table) {
            $table->timestamp('lock_error_at')->nullable()->after('next_poll_at');
            $table->unsignedInteger('last_message_id')->default(0)->after('lock_error_at');
        });
    }

    public function down(): void
    {
        Schema::table('acars_stations', function (Blueprint $table) {
            $table->dropColumn(['lock_error_at', 'last_message_id']);
        });
    }
};
