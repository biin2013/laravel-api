<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Concerns\UseAdmin;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class UserAdminCommandTest extends TestCase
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

        config(['auth.providers.users.model' => UserAdminCommandTestUser::class]);
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array{code: int, output: string, password: string}
     */
    private function runCommand(array $parameters = []): array
    {
        $code = Artisan::call('api:user-admin', $parameters);
        $output = Artisan::output();

        preg_match('/Password:\s*(\S+)/', $output, $matches);

        return [
            'code' => $code,
            'output' => $output,
            'password' => $matches[1] ?? '',
        ];
    }

    public function test_config_only_exposes_username_name_and_email(): void
    {
        $this->assertSame('admin', config('api.admin.username'));
        $this->assertSame('Administrator', config('api.admin.name'));
        $this->assertSame('', config('api.admin.email'));

        $adminConfig = config('api.admin');
        $this->assertIsArray($adminConfig);
        $this->assertArrayNotHasKey('password', $adminConfig);
    }

    public function test_creates_admin_with_generated_eight_character_password(): void
    {
        config([
            'api.admin.username' => 'root',
            'api.admin.name' => 'Root User',
            'api.admin.email' => 'root@example.com',
        ]);

        $result = $this->runCommand();

        $this->assertSame(0, $result['code']);
        $this->assertStringContainsString('Administrator [root] created.', $result['output']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{8}$/', $result['password']);

        $user = UserAdminCommandTestUser::query()->where('username', 'root')->first();
        $this->assertNotNull($user);
        $this->assertSame('Root User', $user->getAttribute('name'));
        $this->assertSame('root@example.com', $user->getAttribute('email'));
        $this->assertTrue(Hash::check($result['password'], (string) $user->getAttribute('password')));
        $this->assertTrue($user->isAdmin());
    }

    public function test_creates_default_admin_and_prints_password(): void
    {
        $result = $this->runCommand();

        $this->assertSame(0, $result['code']);
        $this->assertStringContainsString('Administrator [admin] created.', $result['output']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{8}$/', $result['password']);

        $user = UserAdminCommandTestUser::query()->where('username', 'admin')->first();
        $this->assertNotNull($user);
        $this->assertSame('Administrator', $user->getAttribute('name'));
        $this->assertTrue(Hash::check($result['password'], (string) $user->getAttribute('password')));
        $this->assertTrue($user->isAdmin());
    }

    public function test_existing_user_fails_without_update_option(): void
    {
        UserAdminCommandTestUser::query()->create([
            'username' => 'admin',
            'name' => 'Someone',
            'password' => Hash::make('old-password'),
        ]);

        $result = $this->runCommand();

        $this->assertSame(1, $result['code']);
        $this->assertStringContainsString('User [admin] already exists. Use -p to update its password.', $result['output']);
        $this->assertSame('', $result['password']);
        $this->assertStringNotContainsString('Password:', $result['output']);

        $user = UserAdminCommandTestUser::query()->where('username', 'admin')->firstOrFail();
        $this->assertTrue(Hash::check('old-password', (string) $user->getAttribute('password')));
    }

    public function test_soft_deleted_user_fails_without_update_option(): void
    {
        config(['auth.providers.users.model' => SoftDeletingUserAdminCommandTestUser::class]);

        $user = SoftDeletingUserAdminCommandTestUser::query()->create([
            'username' => 'admin',
            'name' => 'Someone',
            'password' => Hash::make('old-password'),
        ]);
        $user->delete();

        $result = $this->runCommand();

        $this->assertSame(1, $result['code']);
        $this->assertStringContainsString('User [admin] already exists but has been deleted.', $result['output']);
        $this->assertStringNotContainsString('Password:', $result['output']);
    }

    public function test_update_option_replaces_password_of_existing_user(): void
    {
        UserAdminCommandTestUser::query()->create([
            'username' => 'admin',
            'name' => 'Someone',
            'password' => Hash::make('old-password'),
        ]);

        $result = $this->runCommand(['-p' => true]);

        $this->assertSame(0, $result['code']);
        $this->assertStringContainsString('Password updated for administrator [admin].', $result['output']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{8}$/', $result['password']);

        $user = UserAdminCommandTestUser::query()->where('username', 'admin')->firstOrFail();
        $this->assertFalse(Hash::check('old-password', (string) $user->getAttribute('password')));
        $this->assertTrue(Hash::check($result['password'], (string) $user->getAttribute('password')));
        $this->assertSame('Someone', $user->getAttribute('name'));
    }

    public function test_update_option_on_soft_deleted_user_updates_password_and_warns(): void
    {
        config(['auth.providers.users.model' => SoftDeletingUserAdminCommandTestUser::class]);

        $user = SoftDeletingUserAdminCommandTestUser::query()->create([
            'username' => 'admin',
            'name' => 'Someone',
            'password' => Hash::make('old-password'),
        ]);
        $user->delete();

        $result = $this->runCommand(['-p' => true]);

        $this->assertSame(0, $result['code']);
        $this->assertStringContainsString(
            'Password updated successfully, but the user [admin] has been deleted.',
            $result['output']
        );
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{8}$/', $result['password']);

        $user = SoftDeletingUserAdminCommandTestUser::withTrashed()
            ->where('username', 'admin')
            ->firstOrFail();
        $this->assertTrue($user->trashed());
        $this->assertTrue(Hash::check($result['password'], (string) $user->getAttribute('password')));
    }

    public function test_update_option_fails_when_user_does_not_exist(): void
    {
        $result = $this->runCommand(['-p' => true]);

        $this->assertSame(1, $result['code']);
        $this->assertStringContainsString('User [admin] does not exist.', $result['output']);
        $this->assertStringNotContainsString('Password:', $result['output']);
        $this->assertSame(0, UserAdminCommandTestUser::query()->count());
    }

    public function test_hashed_cast_model_does_not_double_hash_the_password(): void
    {
        config(['auth.providers.users.model' => HashedCastUserAdminCommandTestUser::class]);

        $result = $this->runCommand();

        $this->assertSame(0, $result['code']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{8}$/', $result['password']);

        $user = HashedCastUserAdminCommandTestUser::query()->where('username', 'admin')->firstOrFail();
        $raw = (string) $user->getRawOriginal('password');
        $this->assertTrue(Hash::check($result['password'], $raw));
    }

    public function test_rejects_empty_username(): void
    {
        config(['api.admin.username' => '   ']);

        $this->artisan('api:user-admin')
            ->expectsOutputToContain('Admin username is not configured')
            ->assertFailed();
    }

    public function test_rejects_missing_user_model_config(): void
    {
        config(['auth.providers.users.model' => '']);

        $this->artisan('api:user-admin')
            ->expectsOutputToContain('is not configured or is not an Eloquent model')
            ->assertFailed();
    }

    public function test_rejects_user_model_that_is_not_an_eloquent_model(): void
    {
        config(['auth.providers.users.model' => \stdClass::class]);

        $this->artisan('api:user-admin')
            ->expectsOutputToContain('is not configured or is not an Eloquent model')
            ->assertFailed();
    }
}

class UserAdminCommandTestUser extends Model
{
    use UseAdmin;

    protected $table = 'users';

    protected $guarded = [];
}

class SoftDeletingUserAdminCommandTestUser extends Model
{
    use SoftDeletes;
    use UseAdmin;

    protected $table = 'users';

    protected $guarded = [];
}

class HashedCastUserAdminCommandTestUser extends Model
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
