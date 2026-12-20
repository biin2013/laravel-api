<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = config('api.log.table', 'api_logs');

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $table) {
            $table->id();
            $table->string('trace_id', 64)->index();
            $table->string('api', 255)->nullable()->index();
            $table->string('method', 10);
            $table->string('path', 512);
            $table->string('ip', 45)->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->longText('request_body')->nullable();
            $table->integer('response_code')->nullable()->index();
            $table->unsignedSmallInteger('http_status')->index();
            $table->unsignedInteger('duration_ms');
            $table->text('exception')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('api.log.table', 'api_logs'));
    }
};
