<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('network_aircraft', function (Blueprint $table) {
            $table->boolean('on_ground')
                ->nullable()
                ->after('groundspeed')
                ->comment('Whether the aircraft is on the ground, as reported by the pilot client');
        });
    }

    public function down(): void
    {
        Schema::table('network_aircraft', function (Blueprint $table) {
            $table->dropColumn('on_ground');
        });
    }
};
