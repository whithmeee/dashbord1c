<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('automation_rules', function (Blueprint $table): void {
            $table->uuid('order_status_key')->nullable();
            $table->string('order_status_name')->nullable();
            $table->unsignedSmallInteger('waiting_days')->nullable();
            $table->json('order_assignees')->nullable();
        });

        Schema::table('automation_tasks', function (Blueprint $table): void {
            $table->foreignId('assigned_employee_id')->nullable()->constrained('employees')->nullOnDelete();
        });

        Schema::table('automation_runs', function (Blueprint $table): void {
            $table->unsignedInteger('waiting')->default(0);
        });

        Schema::create('automation_order_observations', function (Blueprint $table): void {
            $table->foreignId('automation_rule_id')->constrained()->cascadeOnDelete();
            $table->uuid('order_key');
            $table->timestamp('first_seen_at');
            $table->primary(['automation_rule_id', 'order_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_order_observations');
        Schema::table('automation_tasks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('assigned_employee_id');
        });

        Schema::table('automation_runs', function (Blueprint $table): void {
            $table->dropColumn('waiting');
        });
        Schema::table('automation_rules', function (Blueprint $table): void {
            $table->dropColumn(['order_status_key', 'order_status_name', 'waiting_days', 'order_assignees']);
        });
    }
};
