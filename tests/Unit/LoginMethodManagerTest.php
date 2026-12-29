<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Auth\Exceptions\DuplicateLoginMethodException;
use Biin2013\LaravelApi\Auth\Services\LoginMethodManager;
use Biin2013\LaravelApi\Auth\LoginMethods\PasswordLoginMethod;
use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Tests\TestCase;
use InvalidArgumentException;

class LoginMethodManagerTest extends TestCase
{
    public function test_builtin_password_method_is_registered_by_default(): void
    {
        $manager = $this->app->make(LoginMethodManager::class);

        $this->assertSame('password', $manager->default());
        $this->assertTrue($manager->has('password'));
        $this->assertInstanceOf(PasswordLoginMethod::class, $manager->get('password'));
        $this->assertSame(['password'], $manager->names());
    }

    public function test_register_and_normalize_method_names(): void
    {
        $manager = $this->app->make(LoginMethodManager::class);
        $method = new FakeLoginMethod('SMS_Code');

        $manager->register($method);

        $this->assertTrue($manager->has('sms_code'));
        $this->assertTrue($manager->has(' SMS_Code '));
        $this->assertSame($method, $manager->resolve('SMS_CODE'));
    }

    public function test_duplicate_registration_is_rejected_unless_overridden(): void
    {
        $manager = $this->app->make(LoginMethodManager::class);

        $this->expectException(DuplicateLoginMethodException::class);
        $manager->register(new FakeLoginMethod('password'));
    }

    public function test_replace_switches_an_existing_method(): void
    {
        $manager = $this->app->make(LoginMethodManager::class);
        $custom = new FakeLoginMethod('password');

        $manager->replace($custom);

        $this->assertSame($custom, $manager->get('password'));
    }

    public function test_invalid_class_and_name_are_rejected(): void
    {
        $manager = $this->app->make(LoginMethodManager::class);

        try {
            $manager->register(\stdClass::class);
            $this->fail('Expected InvalidArgumentException for non-login-method class.');
        } catch (InvalidArgumentException) {
            // expected
        }

        $this->expectException(InvalidArgumentException::class);
        $manager->register(new FakeLoginMethod('bad name!'));
    }

    public function test_unknown_method_raises_localized_400_api_exception(): void
    {
        $this->app->setLocale('zh_CN');
        $manager = $this->app->make(LoginMethodManager::class);

        try {
            $manager->get('wechat_qr');
            $this->fail('Expected ApiException.');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->errorCode());
            $this->assertSame('api::messages.unsupported_login_method', $e->messageDefinition());
            $this->assertSame(['method' => 'wechat_qr'], $e->payload());
        }
    }

    public function test_allow_list_restricts_selectable_methods(): void
    {
        $manager = $this->app->make(LoginMethodManager::class);
        $manager->register(new FakeLoginMethod('sms'));
        $manager->allow(['SMS']);

        $this->assertFalse($manager->has('password'));
        $this->assertTrue($manager->has('sms'));

        try {
            $manager->resolve(null);
            $this->fail('Expected ApiException for disallowed default method.');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->errorCode());
        }
    }

    public function test_set_default_and_resolve_empty_name(): void
    {
        $manager = $this->app->make(LoginMethodManager::class);
        $sms = new FakeLoginMethod('sms');
        $manager->register($sms);
        $manager->setDefault('SMS');

        $this->assertSame('sms', $manager->default());
        $this->assertSame($sms, $manager->resolve(null));
        $this->assertSame($sms, $manager->resolve('  '));
    }
}

class FakeLoginMethod extends \Biin2013\LaravelApi\Auth\LoginMethods\AbstractLoginMethod
{
    public function __construct(protected string $methodName)
    {
    }

    public function name(): string
    {
        return $this->methodName;
    }

    public function authenticate(\Illuminate\Http\Request $request): ?\Illuminate\Contracts\Auth\Authenticatable
    {
        return null;
    }
}
