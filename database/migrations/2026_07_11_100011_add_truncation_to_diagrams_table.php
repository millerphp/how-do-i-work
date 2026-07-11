<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Record when a Diagram omitted nodes to stay legible (diagram-format.md):
     * `truncated` flags the omission and `omitted_note` explains what and why,
     * so a capped graph is never a silent truncation (ADR-0003).
     */
    public function up(): void
    {
        Schema::table('diagrams', function (Blueprint $table) {
            $table->boolean('truncated')->default(false)->after('source');
            $table->string('omitted_note')->nullable()->after('truncated');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('diagrams', function (Blueprint $table) {
            $table->dropColumn(['truncated', 'omitted_note']);
        });
    }
};
