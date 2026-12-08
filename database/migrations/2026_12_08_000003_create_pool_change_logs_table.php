<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pool_change_logs', function (Blueprint $table) {
            $table->id();
            // No cascade: the audit trail must survive if a miner or user is deleted.
            $table->unsignedBigInteger('miner_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('old_pool_url', 255)->nullable();
            $table->string('new_pool_url', 255);
            $table->string('ip_address', 45);
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pool_change_logs');
    }
};
