<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_drafts', function (Blueprint $table): void {
            $table->string('processing_status')->default('completed');
            $table->uuid('processing_run')->nullable();
            $table->string('upload_path')->nullable();
            $table->json('extracted_data')->nullable();
            $table->string('processing_error')->nullable();
            $table->index(['processing_status', 'updated_at']);
        });

        Schema::create('document_processing_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_draft_id')->constrained()->cascadeOnDelete();
            $table->uuid('run_id');
            $table->unsignedSmallInteger('number');
            $table->string('stage');
            $table->string('outcome')->nullable();
            $table->string('error_type')->nullable();
            $table->unsignedSmallInteger('error_code')->nullable();
            $table->unsignedSmallInteger('transport_code')->nullable();
            $table->string('odata_entity')->nullable();
            $table->string('odata_lookup')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('retry_at')->nullable();
            $table->unique(['document_draft_id', 'run_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_processing_attempts');
        Schema::table('document_drafts', function (Blueprint $table): void {
            $table->dropIndex(['processing_status', 'updated_at']);
            $table->dropColumn(['processing_status', 'processing_run', 'upload_path', 'extracted_data', 'processing_error']);
        });
    }
};
