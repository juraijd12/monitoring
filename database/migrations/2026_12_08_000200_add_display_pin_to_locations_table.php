<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The PIN a TV enters once to show this location's board. Null means TV
     * access is off. Changing or clearing it disconnects paired TVs.
     */
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('display_pin', 6)->nullable()->unique()->after('sort_order');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropUnique(['display_pin']);
            $table->dropColumn('display_pin');
        });
    }
};
