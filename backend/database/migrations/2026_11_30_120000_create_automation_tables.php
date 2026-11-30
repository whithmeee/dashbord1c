<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('integration_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind');
            $table->decimal('minimum_amount', 14, 2);
            $table->unsignedTinyInteger('age');
            $table->string('time', 5);
            $table->string('timezone', 64);
            $table->boolean('weekdays');
            $table->timestamp('previewed_at')->nullable();
            $table->timestamp('next_run_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('automation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('automation_rule_id')->constrained()->cascadeOnDelete();
            $table->timestamp('scheduled_at');
            $table->string('status');
            $table->unsignedInteger('matches')->default(0);
            $table->unsignedInteger('created_tasks')->default(0);
            $table->boolean('complete')->nullable();
            $table->string('message')->nullable();
            $table->timestamps();
            $table->unique(['automation_rule_id', 'scheduled_at']);
        });

        Schema::create('automation_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('automation_rule_id')->constrained()->cascadeOnDelete();
            $table->string('counterparty_key');
            $table->string('counterparty');
            $table->decimal('amount', 14, 2);
            $table->unsignedTinyInteger('age');
            $table->text('open_url')->nullable();
            $table->boolean('completed')->default(false);
            $table->boolean('matching')->default(true);
            $table->timestamps();
            $table->unique(['automation_rule_id', 'counterparty_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_tasks');
        Schema::dropIfExists('automation_runs');
        Schema::dropIfExists('automation_rules');
    }
};
