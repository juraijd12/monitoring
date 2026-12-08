<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One whiteboard per location. The editor saves to "draft"; "Publish"
     * copies it to "published", which is what the location's TVs show.
     */
    public function up(): void
    {
        Schema::create('boards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('draft');
            $table->json('published')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        // Layouts an administrator saved for reuse; built-in ones live in code.
        Schema::create('board_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->json('content');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('board_templates');
        Schema::dropIfExists('boards');
    }
};
