<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Idempotent: production may already have the table from a prior failed migrate.
        if (Schema::hasTable('game_play_sessions')) {
            return;
        }

        Schema::create('game_play_sessions', function (Blueprint $table) {
            $table->id();

            // Soft references only — some hosts reject FK formation (errno 150).
            $table->char('play_token', 36)->unique();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->boolean('is_admin')->default(false);
            $table->string('guest_token', 64)->nullable();
            $table->string('session_id', 100)->nullable();

            $table->unsignedBigInteger('game_id')->index();
            $table->unsignedBigInteger('console_id')->index();
            $table->string('console_short_name', 50);
            $table->string('game_slug', 255);
            $table->string('game_title', 255);
            $table->string('emulator', 20);

            $table->unsignedInteger('active_seconds')->default(0);
            $table->unsignedInteger('input_events')->default(0);
            $table->string('input_sources', 100)->nullable();

            $table->string('ip_address', 45)->nullable();
            $table->string('location', 255)->nullable();
            $table->string('browser', 50)->nullable();
            $table->string('device_type', 20)->nullable();

            $table->timestamp('started_at');
            $table->timestamp('qualified_at')->nullable();
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['is_admin', 'qualified_at']);
            $table->index(['game_id', 'is_admin', 'qualified_at']);
            $table->index(['console_id', 'is_admin', 'qualified_at']);
            $table->index(['user_id', 'qualified_at']);
            $table->index(['guest_token', 'qualified_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_play_sessions');
    }
};
