<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Auth\LoginMethods\AbstractLoginMethod;
use Biin2013\LaravelApi\Auth\Services\LoginMethodManager;
use Biin2013\LaravelApi\Auth\Services\TokenIssueService;
use Biin2013\LaravelApi\Contracts\TokenServiceInterface;
use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class TokenIssueServiceTest extends TestCase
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

    public function test_issue_authenticates_and_returns_token(): void
    {
        $user = $this->createStub(Authenticatable::class);

        $method = new TokenIssueFakeLoginMethod('password', $user);

        $tokens = $this->createStub(TokenServiceInterface::class);
        $tokens->method('issue')->willReturn([
            'access_token' => 't',
            'token_type' => 'Bearer',
            'expires_in' => 120,
        ]);

        $manager = $this->app->make(LoginMethodManager::class);
        $manager->replace($method);

        $service = new TokenIssueService($manager, $tokens);

        $result = $service->issue(new Request(), 'password');

        $this->assertSame('t', $result['access_token']);
        $this->assertSame('Bearer', $result['token_type']);
    }

    public function test_issue_throws_401_when_authentication_returns_null(): void
    {
        $method = new TokenIssueFakeLoginMethod('password', null);

        $tokens = $this->createStub(TokenServiceInterface::class);

        $manager = $this->app->make(LoginMethodManager::class);
        $manager->replace($method);

        $service = new TokenIssueService($manager, $tokens);

        try {
            $service->issue(new Request(), 'password');
            $this->fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            $this->assertSame(401, $e->errorCode());
            $this->assertSame('api::messages.invalid_credentials', $e->messageDefinition());
        }
    }

    public function test_issue_throws_400_for_unsupported_method(): void
    {
        $tokens = $this->createStub(TokenServiceInterface::class);
        $manager = $this->app->make(LoginMethodManager::class);

        $service = new TokenIssueService($manager, $tokens);

        try {
            $service->issue(new Request(), 'unknown');
            $this->fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->errorCode());
        }
    }

    public function test_issue_updates_login_count_and_last_login_at_for_eloquent_user(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('email')->default('');
            $table->string('password');
            $table->unsignedInteger('login_count')->default(0);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        $user = TokenIssueFakeUser::query()->create([
            'name' => 'Admin',
            'username' => 'admin',
            'password' => 'x',
        ]);

        $method = new TokenIssueFakeLoginMethod('password', $user);

        $tokens = $this->createStub(TokenServiceInterface::class);
        $tokens->method('issue')->willReturn([
            'access_token' => 't',
            'token_type' => 'Bearer',
            'expires_in' => 120,
        ]);

        $manager = $this->app->make(LoginMethodManager::class);
        $manager->replace($method);

        $service = new TokenIssueService($manager, $tokens);
        $service->issue(new Request(), 'password');
        $service->issue(new Request(), 'password');

        $user->refresh();

        $this->assertSame(2, (int) $user->login_count);
        $this->assertNotNull($user->last_login_at);
    }

    public function test_failed_login_does_not_touch_login_tracking(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('email')->default('');
            $table->string('password');
            $table->unsignedInteger('login_count')->default(0);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        $user = TokenIssueFakeUser::query()->create([
            'name' => 'Admin',
            'username' => 'admin',
            'password' => 'x',
        ]);

        $method = new TokenIssueFakeLoginMethod('password', null);
        $tokens = $this->createStub(TokenServiceInterface::class);

        $manager = $this->app->make(LoginMethodManager::class);
        $manager->replace($method);

        $service = new TokenIssueService($manager, $tokens);

        try {
            $service->issue(new Request(), 'password');
            $this->fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            $this->assertSame(401, $e->errorCode());
        }

        $user->refresh();
        $this->assertSame(0, (int) $user->login_count);
        $this->assertNull($user->last_login_at);
    }
}

/**
 * @property int $login_count
 * @property \Illuminate\Support\Carbon|null $last_login_at
 */
class TokenIssueFakeUser extends User
{
    protected $table = 'users';
    protected $guarded = [];
}

class TokenIssueFakeLoginMethod extends AbstractLoginMethod
{
    public function __construct(
        protected string $methodName,
        protected ?Authenticatable $user,
    ) {
    }

    public function name(): string
    {
        return $this->methodName;
    }

    public function authenticate(Request $request): ?Authenticatable
    {
        return $this->user;
    }
}
