<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('automation_tasks', function (Blueprint $table): void {
            $table->text('details')->nullable();
        });
        Schema::table('automation_runs', function (Blueprint $table): void {
            $table->unsignedInteger('closed_tasks')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('automation_runs', function (Blueprint $table): void {
            $table->dropColumn('closed_tasks');
        });
        Schema::table('automation_tasks', function (Blueprint $table): void {
            $table->dropColumn('details');
        });
    }
};
