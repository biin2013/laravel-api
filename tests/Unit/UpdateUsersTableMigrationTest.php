<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UpdateUsersTableMigrationTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
    }

    private function migration(): object
    {
        return require __DIR__ . '/../../database/migrations/2026_12_31_000000_update_users_table.php';
    }

    public function test_updates_users_table_schema(): void
    {
        $this->migration()->up();

        $this->assertTrue(Schema::hasColumn('users', 'username'));
        $this->assertTrue(Schema::hasColumn('users', 'deleted_at'));
        $this->assertTrue(Schema::hasColumns('users', ['username', 'email', 'deleted_at']));
        $this->assertTrue(Schema::hasColumns('users', ['login_count', 'last_login_at']));
    }

    public function test_login_columns_default_to_zero_and_null(): void
    {
        $this->migration()->up();

        DB::table('users')->insert(['username' => 'alice', 'name' => 'Alice', 'password' => 'x']);
        $user = DB::table('users')->where('username', 'alice')->first();

        $this->assertSame(0, (int) $user->login_count);
        $this->assertNull($user->last_login_at);
    }

    public function test_email_defaults_to_empty_string_and_is_not_unique(): void
    {
        $this->migration()->up();

        DB::table('users')->insert([
            ['username' => 'alice', 'name' => 'Alice', 'password' => 'x'],
            ['username' => 'bob', 'name' => 'Bob', 'password' => 'x'],
        ]);

        $this->assertSame(['', ''], DB::table('users')->pluck('email')->all());
    }

    public function test_username_is_unique(): void
    {
        $this->migration()->up();

        DB::table('users')->insert(['username' => 'alice', 'name' => 'Alice', 'password' => 'x']);

        $this->expectException(QueryException::class);
        DB::table('users')->insert(['username' => 'alice', 'name' => 'Alice 2', 'password' => 'x']);
    }

    public function test_down_reverts_users_table_changes(): void
    {
        $migration = $this->migration();
        $migration->up();
        $migration->down();

        $this->assertFalse(Schema::hasColumn('users', 'username'));
        $this->assertFalse(Schema::hasColumn('users', 'deleted_at'));
        $this->assertFalse(Schema::hasColumn('users', 'login_count'));
        $this->assertFalse(Schema::hasColumn('users', 'last_login_at'));

        DB::table('users')->insert(['name' => 'Alice', 'email' => 'a@example.com', 'password' => 'x']);

        $this->expectException(QueryException::class);
        DB::table('users')->insert(['name' => 'Bob', 'email' => 'a@example.com', 'password' => 'x']);
    }

    public function test_skips_when_users_table_is_missing(): void
    {
        Schema::drop('users');

        $migration = $this->migration();
        $migration->up();
        $migration->down();

        $this->assertFalse(Schema::hasTable('users'));
    }
}
