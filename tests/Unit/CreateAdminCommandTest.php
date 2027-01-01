<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Concerns\UseAdmin;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class CreateAdminCommandTest extends TestCase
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
            $table->string('username')->unique();
            $table->string('email')->default('');
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        config(['auth.providers.users.model' => AdminCommandTestUser::class]);
    }

    public function test_config_defaults_to_admin_and_515028(): void
    {
        $this->assertSame('admin', config('api.admin.username'));
        $this->assertSame('515028', config('api.admin.password'));
        $this->assertSame('Administrator', config('api.admin.name'));
        $this->assertSame('', config('api.admin.email'));
    }

    public function test_creates_admin_from_config(): void
    {
        config([
            'api.admin.username' => 'root',
            'api.admin.password' => 'S3cret!Pass',
            'api.admin.name' => 'Root User',
            'api.admin.email' => 'root@example.com',
        ]);

        $this->artisan('api:admin:create')
            ->expectsOutputToContain('Administrator [root] created.')
            ->assertSuccessful();

        $user = AdminCommandTestUser::query()->where('username', 'root')->first();
        $this->assertNotNull($user);
        $this->assertSame('Root User', $user->getAttribute('name'));
        $this->assertSame('root@example.com', $user->getAttribute('email'));
        $this->assertTrue(Hash::check('S3cret!Pass', (string) $user->getAttribute('password')));
        $this->assertTrue($user->isAdmin());
    }

    public function test_creates_default_admin_and_warns_about_default_password(): void
    {
        $this->artisan('api:admin:create')
            ->expectsOutputToContain('Administrator [admin] created.')
            ->expectsOutputToContain('default admin password is in use')
            ->assertSuccessful();

        $user = AdminCommandTestUser::query()->where('username', 'admin')->first();
        $this->assertNotNull($user);
        $this->assertSame('Administrator', $user->getAttribute('name'));
        $this->assertTrue(Hash::check('515028', (string) $user->getAttribute('password')));
        $this->assertTrue($user->isAdmin());
    }

    public function test_existing_admin_with_matching_password_is_idempotent(): void
    {
        $this->artisan('api:admin:create')->assertSuccessful();

        $this->artisan('api:admin:create')
            ->expectsOutputToContain('nothing to do')
            ->assertSuccessful();

        $this->assertSame(1, AdminCommandTestUser::query()->where('username', 'admin')->count());
    }

    public function test_existing_user_with_mismatching_password_fails_without_force(): void
    {
        AdminCommandTestUser::query()->create([
            'username' => 'admin',
            'name' => 'Someone',
            'password' => Hash::make('other-password'),
        ]);

        $this->artisan('api:admin:create')
            ->expectsOutputToContain('does not match api.admin.password')
            ->assertFailed();

        $user = AdminCommandTestUser::query()->where('username', 'admin')->firstOrFail();
        $this->assertTrue(Hash::check('other-password', (string) $user->getAttribute('password')));
        $this->assertFalse(Hash::check('515028', (string) $user->getAttribute('password')));
    }

    public function test_force_resets_password_for_existing_user(): void
    {
        AdminCommandTestUser::query()->create([
            'username' => 'admin',
            'name' => 'Someone',
            'password' => Hash::make('other-password'),
        ]);

        $this->artisan('api:admin:create', ['--force' => true])
            ->expectsOutputToContain('Password reset for administrator [admin].')
            ->assertSuccessful();

        $user = AdminCommandTestUser::query()->where('username', 'admin')->firstOrFail();
        $this->assertTrue(Hash::check('515028', (string) $user->getAttribute('password')));
        $this->assertSame('Someone', $user->getAttribute('name'));
    }

    public function test_soft_deleted_admin_requires_force_and_is_restored(): void
    {
        config(['auth.providers.users.model' => SoftDeletingAdminCommandTestUser::class]);

        $user = SoftDeletingAdminCommandTestUser::query()->create([
            'username' => 'admin',
            'name' => 'Administrator',
            'password' => Hash::make('old-password'),
        ]);
        $user->delete();

        $this->artisan('api:admin:create')
            ->expectsOutputToContain('soft-deleted')
            ->assertFailed();

        $this->artisan('api:admin:create', ['--force' => true])
            ->expectsOutputToContain('restored and password reset')
            ->assertSuccessful();

        $restored = SoftDeletingAdminCommandTestUser::query()->where('username', 'admin')->first();
        $this->assertNotNull($restored);
        $this->assertFalse($restored->trashed());
        $this->assertTrue(Hash::check('515028', (string) $restored->getAttribute('password')));
    }

    public function test_hashed_cast_model_does_not_double_hash_the_password(): void
    {
        config(['auth.providers.users.model' => HashedCastAdminCommandTestUser::class]);

        $this->artisan('api:admin:create')->assertSuccessful();

        $user = HashedCastAdminCommandTestUser::query()->where('username', 'admin')->firstOrFail();
        $raw = (string) $user->getRawOriginal('password');
        $this->assertTrue(Hash::check('515028', $raw));
    }

    public function test_rejects_empty_username(): void
    {
        config(['api.admin.username' => '   ']);

        $this->artisan('api:admin:create')
            ->expectsOutputToContain('Admin username is not configured')
            ->assertFailed();
    }

    public function test_rejects_empty_password(): void
    {
        config(['api.admin.password' => '']);

        $this->artisan('api:admin:create')
            ->expectsOutputToContain('Admin password is not configured')
            ->assertFailed();
    }

    public function test_rejects_missing_user_model_config(): void
    {
        config(['auth.providers.users.model' => '']);

        $this->artisan('api:admin:create')
            ->expectsOutputToContain('is not configured or is not an Eloquent model')
            ->assertFailed();
    }

    public function test_rejects_user_model_that_is_not_an_eloquent_model(): void
    {
        config(['auth.providers.users.model' => \stdClass::class]);

        $this->artisan('api:admin:create')
            ->expectsOutputToContain('is not configured or is not an Eloquent model')
            ->assertFailed();
    }
}

class AdminCommandTestUser extends Model
{
    use UseAdmin;

    protected $table = 'users';

    protected $guarded = [];
}

class HashedCastAdminCommandTestUser extends Model
{
    use UseAdmin;

    protected $table = 'users';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}

class SoftDeletingAdminCommandTestUser extends Model
{
    use SoftDeletes;
    use UseAdmin;

    protected $table = 'users';

    protected $guarded = [];
}
