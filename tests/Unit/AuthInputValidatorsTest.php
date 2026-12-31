<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Auth\Services\LoginMethodManager;
use Biin2013\LaravelApi\Auth\Validators\IssueTokenValidator;
use Biin2013\LaravelApi\Auth\Validators\SendSmsCodeValidator;
use Biin2013\LaravelApi\Auth\Validators\WechatQrStatusValidator;
use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Tests\Fixtures\FakeSmsLoginMethod;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Validation\ValidationException;

class AuthInputValidatorsTest extends TestCase
{
    public function test_sms_code_validator_normalises_purpose_and_whitelists(): void
    {
        $validator = new SendSmsCodeValidator();

        $this->assertSame(
            ['phone' => '13800138000', 'purpose' => null],
            $validator->validate(['phone' => '13800138000', 'purpose' => '   ', 'extra' => 'x'])
        );

        $this->assertSame(
            ['phone' => '13800138000', 'purpose' => 'login'],
            $validator->validate(['phone' => '13800138000', 'purpose' => ' login '])
        );

        $this->assertSame(
            ['phone' => '13800138000'],
            $validator->validate(['phone' => '13800138000'])
        );
    }

    public function test_sms_code_validator_requires_phone(): void
    {
        $validator = new SendSmsCodeValidator();

        try {
            $validator->validate(['purpose' => 'login']);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }
    }

    public function test_wechat_qr_status_validator_requires_scene_id_and_whitelists(): void
    {
        $validator = new WechatQrStatusValidator();

        $this->assertSame(
            ['scene_id' => 'scene-1'],
            $validator->validate(['scene_id' => 'scene-1', 'extra' => 'x'])
        );

        try {
            $validator->validate([]);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('scene_id', $e->errors());
        }
    }

    public function test_issue_token_validator_uses_method_field_rules_and_exposes_method(): void
    {
        $manager = $this->app->make(LoginMethodManager::class);
        $manager->register(FakeSmsLoginMethod::class);

        $validator = new IssueTokenValidator($manager);

        $validated = $validator->validate([
            'method' => 'sms',
            'phone' => '13800138000',
            'code' => '1234',
            'extra' => 'x',
        ]);

        $this->assertSame(
            ['method' => 'sms', 'phone' => '13800138000', 'code' => '1234'],
            $validated
        );
    }

    public function test_issue_token_validator_applies_selected_method_rules(): void
    {
        $manager = $this->app->make(LoginMethodManager::class);
        $manager->register(FakeSmsLoginMethod::class);

        $validator = new IssueTokenValidator($manager);

        try {
            $validator->validate(['method' => 'sms', 'phone' => '13800138000', 'code' => '12']);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('code', $e->errors());
            $this->assertArrayNotHasKey('phone', $e->errors());
        }
    }

    public function test_issue_token_validator_falls_back_to_default_method(): void
    {
        $manager = $this->app->make(LoginMethodManager::class);
        $validator = new IssueTokenValidator($manager);

        $this->assertSame(['method' => 'password'], $validator->validate(['username' => 'alice']));
    }

    public function test_issue_token_validator_rejects_unknown_method_with_400(): void
    {
        $validator = new IssueTokenValidator($this->app->make(LoginMethodManager::class));

        try {
            $validator->validate(['method' => 'nope']);
            $this->fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->errorCode());
        }
    }

    public function test_issue_token_validator_rejects_non_string_method_with_400(): void
    {
        $validator = new IssueTokenValidator($this->app->make(LoginMethodManager::class));

        try {
            $validator->validate(['method' => ['sms']]);
            $this->fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->errorCode());
        }
    }
}
