<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who published, and the version that was on screen before, so a
     * publish can be undone. Only one step back is kept.
     */
    public function up(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            $table->foreignId('published_by')->nullable()->after('published_at')->constrained('users')->nullOnDelete();
            // Not 'previous': Eloquent models already use a $previous property.
            $table->json('previous_content')->nullable()->after('published_by');
            $table->timestamp('previous_published_at')->nullable()->after('previous_content');
            $table->foreignId('previous_published_by')->nullable()->after('previous_published_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('previous_published_by');
            $table->dropColumn(['previous_content', 'previous_published_at']);
            $table->dropConstrainedForeignId('published_by');
        });
    }
};
