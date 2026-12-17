<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Idempotent: production may already have the table from a prior failed migrate
        // that created the schema but never recorded the migration batch.
        if (Schema::hasTable('visitor_logs')) {
            return;
        }

        Schema::create('visitor_logs', function (Blueprint $table) {
            $table->id();
            // Soft reference only — some hosts reject FK formation against users (errno 150).
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->boolean('is_admin')->default(false)->index();
            $table->string('session_id', 100)->nullable()->index();
            $table->string('ip_address', 45)->nullable()->index();
            $table->string('path', 500);
            $table->string('route_name', 150)->nullable()->index();
            $table->string('console_short_name', 50)->nullable();
            $table->string('game_slug', 255)->nullable();
            $table->string('referer', 1000)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('browser', 50)->nullable();
            $table->string('device_type', 20)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_logs');
    }
};
