<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = config('api.log.table', 'api_logs');

        if (!Schema::hasTable($table) || Schema::hasColumn($table, 'api')) {
            return;
        }

        Schema::table($table, function (Blueprint $table) {
            $table->string('api', 255)->nullable()->index()->after('trace_id');
        });
    }

    public function down(): void
    {
        $tableName = config('api.log.table', 'api_logs');

        if (!Schema::hasTable($tableName) || !Schema::hasColumn($tableName, 'api')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) {
            // SQLite requires dropping the index before the column.
            $index = $table->getTable() . '_api_index';
            if (Schema::hasIndex($table->getTable(), $index)) {
                $table->dropIndex($index);
            }
            $table->dropColumn('api');
        });
    }
};
