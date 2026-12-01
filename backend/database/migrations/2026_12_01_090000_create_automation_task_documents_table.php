<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_task_documents', function (Blueprint $table): void {
            $table->foreignId('automation_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_draft_id')->constrained()->cascadeOnDelete();
            $table->primary(['automation_task_id', 'document_draft_id']);
            $table->index('document_draft_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_task_documents');
    }
};
