<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How the location's board looks on its TVs: "light" (a white
     * whiteboard, the default) or "dark".
     */
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('board_theme', 5)->default('light')->after('display_pin');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropColumn('board_theme');
        });
    }
};
