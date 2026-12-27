<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = config('api.auth.wechat_qr.table', 'wechat_qr_tickets');

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $table) {
            $table->id();
            $table->string('scene_id', 64)->unique();
            $table->string('status', 16)->default('pending')->index();
            $table->string('open_id', 64)->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('api.auth.wechat_qr.table', 'wechat_qr_tickets'));
    }
};
