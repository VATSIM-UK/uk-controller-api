<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pdc_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('acars_station_id')->constrained()->cascadeOnDelete();
            $table->string('callsign');
            $table->string('status')->index();
            $table->text('request_text');
            $table->text('clearance')->nullable();
            $table->unsignedInteger('clearance_message_id')->nullable();
            $table->unsignedInteger('user_id')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('user')->nullOnDelete();
            $table->index(['acars_station_id', 'callsign']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pdc_requests');
    }
};
