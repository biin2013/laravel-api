<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Auth\Models\SmsCode;
use Biin2013\LaravelApi\Auth\ValueObjects\SmsCodeRecord;
use Biin2013\LaravelApi\Contracts\SmsSenderInterface;
use Biin2013\LaravelApi\Contracts\TokenServiceInterface;
use Biin2013\LaravelApi\Tests\Fixtures\FakeSmsSender;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class SmsLoginTest extends TestCase
{
    protected FakeSmsSender $sender;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('api.auth.enabled', true);
        $app['config']->set('api.auth.routes.sms_code', true);
        $app['config']->set('api.auth.sms.enabled', true);
        $app['config']->set('api.auth.sms.cooldown', 0);
        $app['config']->set('api.auth.sms.driver', 'database');

        // Bind the fake sender before the provider boots so the auto-registered
        // SmsLoginMethod resolves it during boot-time instantiation.
        $this->sender = new FakeSmsSender();
        $app->instance(SmsSenderInterface::class, $this->sender);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('sms_codes');
        Schema::create('sms_codes', function (Blueprint $table) {
            $table->id();
            $table->string('serial', 64)->unique();
            $table->string('phone', 32)->index();
            $table->string('code_hash', 64);
            $table->string('purpose', 32)->nullable()->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('sms_codes');
        parent::tearDown();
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

    /** @return array{serial: string, code: string} */
    protected function sendCode(string $phone = '13800138000'): array
    {
        $response = $this->postJson('/auth/sms/code', ['phone' => $phone]);
        $response->assertOk()->assertJson(['code' => 0, 'message' => 'verification code sent']);

        return [
            'serial' => $response->json('data.serial'),
            'code' => $this->sender->lastCode(),
        ];
    }

    public function test_sending_code_returns_serial_and_hashes_code(): void
    {
        $this->postJson('/auth/sms/code', ['phone' => '13800138000'])
            ->assertOk()
            ->assertJson(['code' => 0, 'message' => 'verification code sent']);

        $code = $this->sender->lastCode();
        $this->assertNotNull($code);
        $this->assertSame(6, strlen($code));

        // The plaintext code must never be persisted; only its hash and a serial.
        $row = SmsCode::query()->where('phone', '13800138000')->first();
        $this->assertNotNull($row);
        $this->assertSame(SmsCodeRecord::hash($code), $row->code_hash);
        $this->assertNotEmpty($row->serial);
    }

    public function test_sms_login_with_valid_code_returns_token(): void
    {
        $this->stubTokenService();
        $user = new User();

        Auth::shouldReceive('getProvider')->andReturn($this->makeProvider($user));

        ['serial' => $serial, 'code' => $code] = $this->sendCode();

        $this->postJson('/auth/token/sms', ['phone' => '13800138000', 'serial' => $serial, 'code' => $code])
            ->assertOk()
            ->assertJson(['code' => 0, 'data' => ['access_token' => 'issued-token']]);

        // Single-use: consumed after login.
        $row = SmsCode::query()->where('serial', $serial)->first();
        $this->assertNotNull($row?->consumed_at);
    }

    public function test_sms_login_with_invalid_code_returns_422(): void
    {
        ['serial' => $serial] = $this->sendCode();

        $this->postJson('/auth/token/sms', ['phone' => '13800138000', 'serial' => $serial, 'code' => '000000'])
            ->assertOk()
            ->assertJson(['code' => 422, 'message' => 'invalid verification code']);
    }

    public function test_sms_login_with_unknown_serial_returns_422(): void
    {
        $this->postJson('/auth/token/sms', ['phone' => '13800138000', 'serial' => 'missing', 'code' => '000000'])
            ->assertOk()
            ->assertJson(['code' => 422, 'message' => 'invalid verification code']);
    }

    public function test_sms_login_with_mismatched_phone_returns_422(): void
    {
        ['serial' => $serial, 'code' => $code] = $this->sendCode('13800138000');

        $this->postJson('/auth/token/sms', ['phone' => '13900139000', 'serial' => $serial, 'code' => $code])
            ->assertOk()
            ->assertJson(['code' => 422, 'message' => 'invalid verification code']);
    }

    public function test_sms_login_with_expired_code_returns_422(): void
    {
        ['serial' => $serial, 'code' => $code] = $this->sendCode();

        SmsCode::query()->where('serial', $serial)->update(['expires_at' => now()->subMinute()]);

        $this->postJson('/auth/token/sms', ['phone' => '13800138000', 'serial' => $serial, 'code' => $code])
            ->assertOk()
            ->assertJson(['code' => 422, 'message' => 'verification code expired']);
    }

    public function test_resend_within_cooldown_returns_429(): void
    {
        config()->set('api.auth.sms.cooldown', 60);

        $this->postJson('/auth/sms/code', ['phone' => '13800138000'])->assertOk();

        $this->postJson('/auth/sms/code', ['phone' => '13800138000'])
            ->assertOk()
            ->assertJson(['code' => 429, 'message' => 'please wait before requesting another code']);
    }

    public function test_sending_code_requires_phone(): void
    {
        $this->postJson('/auth/sms/code', [])
            ->assertOk()
            ->assertJsonPath('code', 422)
            ->assertJsonStructure(['data' => ['errors' => ['phone']]]);
    }

    public function test_purpose_is_trimmed_and_blank_falls_back_to_service_default(): void
    {
        $this->postJson('/auth/sms/code', ['phone' => '13800138000', 'purpose' => '   '])
            ->assertOk()
            ->assertJson(['code' => 0]);

        $row = SmsCode::query()->where('phone', '13800138000')->first();
        $this->assertNotNull($row);
        $this->assertSame('login', $row->purpose);

        $this->postJson('/auth/sms/code', ['phone' => '13900139000', 'purpose' => ' reset '])
            ->assertOk()
            ->assertJson(['code' => 0]);

        $custom = SmsCode::query()->where('phone', '13900139000')->first();
        $this->assertNotNull($custom);
        $this->assertSame('reset', $custom->purpose);
    }

    protected function makeProvider(Authenticatable $user): \Illuminate\Contracts\Auth\UserProvider
    {
        $provider = $this->createStub(\Illuminate\Contracts\Auth\UserProvider::class);
        $provider->method('retrieveByCredentials')->willReturn($user);

        return $provider;
    }
}
