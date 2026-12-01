<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statement_writes', function (Blueprint $table): void {
            $table->foreignId('integration_id')->constrained()->cascadeOnDelete();
            $table->char('fingerprint', 64);
            $table->string('status', 12);
            $table->primary(['integration_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_writes');
    }
};
