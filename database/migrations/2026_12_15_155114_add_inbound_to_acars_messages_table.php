<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acars_messages', function (Blueprint $table) {
            $table->boolean('inbound')->default(false)->after('successful');
        });
    }

    public function down(): void
    {
        Schema::table('acars_messages', function (Blueprint $table) {
            $table->dropColumn('inbound');
        });
    }
};
