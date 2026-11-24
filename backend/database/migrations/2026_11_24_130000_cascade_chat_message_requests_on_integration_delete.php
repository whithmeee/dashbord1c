<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_message_requests', function (Blueprint $table) {
            $table->dropForeign(['integration_id']);
            $table->foreign('integration_id')->references('id')->on('integrations')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('chat_message_requests', function (Blueprint $table) {
            $table->dropForeign(['integration_id']);
            $table->foreign('integration_id')->references('id')->on('integrations')->restrictOnDelete();
        });
    }
};
