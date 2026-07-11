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
        Schema::create('call_edges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('analysis_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('caller_symbol_id')->constrained('symbols')->cascadeOnDelete();
            $table->foreignId('callee_symbol_id')->nullable()->constrained('symbols')->nullOnDelete();
            $table->string('resolution');
            $table->string('call_site_path');
            $table->unsignedInteger('call_site_line');
            $table->timestamps();

            $table->index('analysis_run_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('call_edges');
    }
};
