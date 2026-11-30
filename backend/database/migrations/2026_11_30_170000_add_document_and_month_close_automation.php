<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('automation_rules', function (Blueprint $table): void {
            $table->unsignedTinyInteger('closing_day')->nullable();
        });
        Schema::table('automation_tasks', function (Blueprint $table): void {
            $table->json('related_links')->nullable();
        });
        Schema::table('document_drafts', function (Blueprint $table): void {
            $table->timestamp('review_started_at')->nullable();
            $table->timestamp('write_failed_at')->nullable();
            $table->index(['integration_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('document_drafts', function (Blueprint $table): void {
            $table->dropIndex(['integration_id', 'status']);
            $table->dropColumn(['review_started_at', 'write_failed_at']);
        });
        Schema::table('automation_tasks', function (Blueprint $table): void {
            $table->dropColumn('related_links');
        });
        Schema::table('automation_rules', function (Blueprint $table): void {
            $table->dropColumn('closing_day');
        });
    }
};
