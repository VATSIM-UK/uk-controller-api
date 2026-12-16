<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acars_stations', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('airfield_id')->unique();
            $table->string('callsign')->unique();
            $table->boolean('active')->default(false)->index();
            $table->timestamp('next_poll_at')->nullable();
            $table->timestamps();

            $table->foreign('airfield_id')->references('id')->on('airfield')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acars_stations');
    }
};
