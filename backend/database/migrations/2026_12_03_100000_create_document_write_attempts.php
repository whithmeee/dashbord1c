<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_write_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_draft_id')->constrained()->cascadeOnDelete();
            $table->string('operation', 20);
            $table->string('status', 12);
            $table->char('base_fingerprint', 64);
            $table->string('entity')->nullable();
            $table->boolean('in_flight')->default(false);
            $table->unsignedInteger('confirmed_count')->default(0);
            $table->string('message', 255)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->string('reviewer_type', 30)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_write_attempts');
    }
};
