<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->string('email')->default('')->change();
            $table->string('username')->unique()->after('name');
            $table->unsignedInteger('login_count')->default(0)->after('password');
            $table->timestamp('last_login_at')->nullable()->after('login_count');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'login_count', 'last_login_at']);
            $table->dropSoftDeletes();
            $table->string('email')->change();
            $table->unique('email');
        });
    }
};
