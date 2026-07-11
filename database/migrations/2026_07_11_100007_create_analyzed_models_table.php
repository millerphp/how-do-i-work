<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The domain "Model" entity (an Eloquent-style data model discovered in the
     * Repository) is persisted here as `analyzed_models` to avoid shadowing
     * Eloquent's own Model concept.
     */
    public function up(): void
    {
        Schema::create('analyzed_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('analysis_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('symbol_id')->constrained('symbols')->cascadeOnDelete();
            $table->json('attributes')->nullable();
            $table->json('relationships')->nullable();
            $table->timestamps();

            $table->index('analysis_run_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analyzed_models');
    }
};
