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
        Schema::create('symbols', function (Blueprint $table) {
            $table->id();
            $table->foreignId('analysis_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_file_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('name');
            $table->string('namespace')->nullable();
            $table->string('fully_qualified_name');
            $table->string('visibility')->nullable();
            $table->foreignId('parent_symbol_id')->nullable()->constrained('symbols')->nullOnDelete();
            $table->string('extends')->nullable();
            $table->json('implements')->nullable();
            $table->json('uses_traits')->nullable();
            $table->timestamps();

            $table->index('analysis_run_id');
            $table->index('fully_qualified_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('symbols');
    }
};
