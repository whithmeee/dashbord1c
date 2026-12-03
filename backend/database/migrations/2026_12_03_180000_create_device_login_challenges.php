<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_login_challenges', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('account_guard', 16);
            $table->unsignedBigInteger('account_id');
            $table->char('credential_stamp', 64);
            $table->char('code_hash', 64);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_login_challenges');
    }
};
