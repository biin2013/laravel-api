<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Auth\Services\LoginMethodManager;
use Biin2013\LaravelApi\Contracts\LoginMethodProviderInterface;
use Biin2013\LaravelApi\Contracts\ModuleInterface;
use Biin2013\LaravelApi\Contracts\TokenServiceInterface;
use Biin2013\LaravelApi\Module\ModuleManager;
use Biin2013\LaravelApi\Tests\Fixtures\FakePasswordLoginMethod;
use Biin2013\LaravelApi\Tests\Fixtures\FakeSmsLoginMethod;
use Biin2013\LaravelApi\Tests\Fixtures\FakeWechatQrLoginMethod;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;

class MultiLoginTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('api.auth.enabled', true);
    }

    protected function stubTokenService(): void
    {
        $tokens = $this->createStub(TokenServiceInterface::class);
        $tokens->method('issue')->willReturn([
            'access_token' => 'issued-token',
            'token_type' => 'Bearer',
            'expires_in' => 120,
        ]);
        $this->app->instance(TokenServiceInterface::class, $tokens);
    }

    public function test_default_password_login_remains_backward_compatible(): void
    {
        $this->stubTokenService();
        $user = $this->createStub(Authenticatable::class);

        Auth::shouldReceive('attempt')->once()->with(['username' => 'alice', 'password' => 'secret'])->andReturn(true);
        Auth::shouldReceive('user')->andReturn($user);

        $this->postJson('/auth/token', ['username' => 'alice', 'password' => 'secret'])
            ->assertOk()
            ->assertJson([
                'code' => 0,
                'message' => 'token issued',
                'data' => ['access_token' => 'issued-token'],
            ]);
    }

    public function test_method_field_selects_a_registered_login_method(): void
    {
        $this->stubTokenService();
        $this->app->make(LoginMethodManager::class)->register(FakeSmsLoginMethod::class);

        $this->postJson('/auth/token', ['method' => 'sms', 'phone' => '13800138000', 'code' => '1234'])
            ->assertOk()
            ->assertJson(['code' => 0, 'data' => ['access_token' => 'issued-token']]);
    }

    public function test_route_parameter_selects_method_and_overrides_body_field(): void
    {
        $this->stubTokenService();
        $manager = $this->app->make(LoginMethodManager::class);
        $manager->register(FakeSmsLoginMethod::class);
        $manager->register(FakeWechatQrLoginMethod::class);

        $this->postJson('/auth/token/wechat_qr', [
            'method' => 'sms',
            'phone' => '13800138000',
            'code' => 'valid-qr-code',
        ])->assertOk()->assertJson(['code' => 0, 'data' => ['access_token' => 'issued-token']]);
    }

    public function test_method_validation_rules_are_applied(): void
    {
        $this->app->make(LoginMethodManager::class)->register(FakeSmsLoginMethod::class);

        $this->postJson('/auth/token', ['method' => 'sms', 'phone' => '13800138000', 'code' => '12'])
            ->assertOk()
            ->assertJsonPath('code', 422)
            ->assertJsonStructure(['data' => ['errors' => ['code']]]);
    }

    public function test_method_returning_null_produces_401_invalid_credentials(): void
    {
        $this->app->setLocale('zh_CN');
        $this->app->make(LoginMethodManager::class)->register(FakeSmsLoginMethod::class);

        $this->postJson('/auth/token', ['method' => 'sms', 'phone' => '13800138000', 'code' => '0000'])
            ->assertOk()
            ->assertJson(['code' => 401, 'message' => '凭证错误']);
    }

    public function test_method_can_raise_its_own_business_error(): void
    {
        $this->app->make(LoginMethodManager::class)->register(FakeSmsLoginMethod::class);

        $this->postJson('/auth/token', ['method' => 'sms', 'phone' => '13800138000', 'code' => '9999'])
            ->assertOk()
            ->assertJson(['code' => 10001, 'message' => '验证码已过期']);
    }

    public function test_unknown_method_returns_localized_400(): void
    {
        $this->postJson('/auth/token', ['method' => 'unknown'])
            ->assertOk()
            ->assertJson([
                'code' => 400,
                'message' => 'Unsupported login method',
                'data' => ['method' => 'unknown'],
            ]);

        $this->app->setLocale('zh_CN');
        $this->postJson('/auth/token/nonexistent')
            ->assertOk()
            ->assertJson(['code' => 400, 'message' => '不支持的登录方式']);

        $this->postJson('/auth/token', ['method' => 'bad name!'])
            ->assertOk()
            ->assertJsonPath('code', 400);
    }

    public function test_route_method_takes_precedence_over_body_method_field(): void
    {
        $this->stubTokenService();
        $manager = $this->app->make(LoginMethodManager::class);
        $manager->register(FakeSmsLoginMethod::class);
        $manager->register(FakeWechatQrLoginMethod::class);

        // The route selects sms (phone + 4-digit code) while the body claims
        // wechat_qr (code only). The 422 on phone proves the route value won
        // after the pipeline merged route parameters over request input.
        $this->postJson('/auth/token/sms', ['method' => 'wechat_qr', 'code' => '1234'])
            ->assertOk()
            ->assertJsonPath('code', 422)
            ->assertJsonStructure(['data' => ['errors' => ['phone']]]);
    }

    public function test_method_field_name_is_configurable(): void
    {
        $this->stubTokenService();
        $this->app['config']->set('api.auth.method_field', 'login_type');
        $this->app->make(LoginMethodManager::class)->register(FakeSmsLoginMethod::class);

        $this->postJson('/auth/token', ['login_type' => 'sms', 'phone' => '13800138000', 'code' => '1234'])
            ->assertOk()
            ->assertJson(['code' => 0, 'data' => ['access_token' => 'issued-token']]);
    }

    public function test_module_can_extend_and_switch_login_methods(): void
    {
        $this->stubTokenService();

        $this->app->make(ModuleManager::class)->register(new FakeAuthModule());

        $this->postJson('/auth/token', ['method' => 'sms', 'phone' => '13800138000', 'code' => '1234'])
            ->assertOk()
            ->assertJson(['code' => 0]);

        // The module replaced the built-in password method.
        $this->postJson('/auth/token/password', ['ticket' => 'custom'])
            ->assertOk()
            ->assertJson(['code' => 0]);

        $this->postJson('/auth/token/password', ['username' => 'alice', 'password' => 'secret'])
            ->assertOk()
            ->assertJsonPath('code', 401);
    }

    public function test_module_can_register_login_method_imperatively(): void
    {
        $this->stubTokenService();

        $this->app->make(ModuleManager::class)->register(new FakeImperativeAuthModule());

        $this->postJson('/auth/token', ['method' => 'wechat_qr', 'code' => 'valid-qr-code'])
            ->assertOk()
            ->assertJson(['code' => 0]);
    }
}

class FakeAuthModule implements ModuleInterface, LoginMethodProviderInterface
{
    public function name(): string
    {
        return 'auth_extra';
    }

    public function namespace(): string
    {
        return 'Acme\\AuthExtra';
    }

    public function codeRange(): array
    {
        return ['start' => 10000, 'end' => 10999];
    }

    public function register(ModuleManager $manager): void
    {
    }

    public function boot(ModuleManager $manager): void
    {
    }

    public function loginMethods(): array
    {
        return [
            'sms' => FakeSmsLoginMethod::class,
            'password' => FakePasswordLoginMethod::class,
        ];
    }
}

class FakeImperativeAuthModule implements ModuleInterface
{
    public function name(): string
    {
        return 'auth_imperative';
    }

    public function namespace(): string
    {
        return 'Acme\\AuthImperative';
    }

    public function codeRange(): array
    {
        return ['start' => 11000, 'end' => 11999];
    }

    public function register(ModuleManager $manager): void
    {
        $manager->registerLoginMethod(FakeWechatQrLoginMethod::class);
    }

    public function boot(ModuleManager $manager): void
    {
    }
}
