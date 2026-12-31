<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Auth\Models\WechatQrTicketModel;
use Biin2013\LaravelApi\Contracts\TokenServiceInterface;
use Biin2013\LaravelApi\Contracts\WechatQrProviderInterface;
use Biin2013\LaravelApi\Tests\Fixtures\FakeWechatQrProvider;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class WechatQrLoginTest extends TestCase
{
    protected FakeWechatQrProvider $provider;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('api.auth.enabled', true);
        $app['config']->set('api.auth.routes.wechat_qr', true);
        $app['config']->set('api.auth.wechat_qr.enabled', true);
        $app['config']->set('api.auth.wechat_qr.driver', 'database');

        // Bind the fake provider before the provider boots so the
        // auto-registered WechatQrLoginMethod resolves it during boot.
        $this->provider = new FakeWechatQrProvider();
        $app->instance(WechatQrProviderInterface::class, $this->provider);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('wechat_qr_tickets');
        Schema::create('wechat_qr_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('scene_id', 64)->unique();
            $table->string('status', 16)->default('pending')->index();
            $table->string('open_id', 64)->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('wechat_qr_tickets');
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

    protected function createQr(): string
    {
        $response = $this->postJson('/auth/wechat/qr');
        $response->assertOk()->assertJson(['code' => 0, 'message' => 'QR code created']);

        return (string) $response->json('data.scene_id');
    }

    public function test_creating_qr_returns_scene_id_and_persists_ticket(): void
    {
        $this->postJson('/auth/wechat/qr')
            ->assertOk()
            ->assertJson(['code' => 0, 'message' => 'QR code created']);

        $sceneId = $this->provider->lastSceneId();
        $this->assertNotNull($sceneId);

        $row = WechatQrTicketModel::query()->where('scene_id', $sceneId)->first();
        $this->assertNotNull($row);
        $this->assertSame('pending', $row->status);
    }

    public function test_status_is_pending_before_scan(): void
    {
        $sceneId = $this->createQr();

        $this->postJson('/auth/wechat/qr/status', ['scene_id' => $sceneId])
            ->assertOk()
            ->assertJson(['code' => 0, 'data' => ['scene_id' => $sceneId, 'status' => 'pending']]);
    }

    public function test_status_requires_scene_id(): void
    {
        $this->postJson('/auth/wechat/qr/status', [])
            ->assertOk()
            ->assertJsonPath('code', 422)
            ->assertJsonStructure(['data' => ['errors' => ['scene_id']]]);
    }

    public function test_status_reports_confirmed_after_scan(): void
    {
        $sceneId = $this->createQr();
        $this->provider->markConfirmed($sceneId);

        $this->postJson('/auth/wechat/qr/status', ['scene_id' => $sceneId])
            ->assertOk()
            ->assertJson([
                'code' => 0,
                'data' => ['scene_id' => $sceneId, 'status' => 'confirmed', 'openid' => 'openid-' . $sceneId],
            ]);
    }

    public function test_login_with_confirmed_ticket_returns_token(): void
    {
        $this->stubTokenService();
        $user = new User();

        Auth::shouldReceive('getProvider')->andReturn($this->makeProvider($user));

        $sceneId = $this->createQr();
        $this->provider->markConfirmed($sceneId);

        $this->postJson('/auth/token/wechat_qr', ['scene_id' => $sceneId])
            ->assertOk()
            ->assertJson(['code' => 0, 'data' => ['access_token' => 'issued-token']]);
    }

    public function test_login_with_unconfirmed_ticket_returns_422(): void
    {
        $sceneId = $this->createQr();

        $this->postJson('/auth/token/wechat_qr', ['scene_id' => $sceneId])
            ->assertOk()
            ->assertJson(['code' => 422, 'message' => 'QR login not yet confirmed']);
    }

    public function test_login_with_unknown_scene_id_returns_422(): void
    {
        $this->postJson('/auth/token/wechat_qr', ['scene_id' => 'missing'])
            ->assertOk()
            ->assertJson(['code' => 422, 'message' => 'invalid QR login ticket']);
    }

    public function test_expired_ticket_returns_422(): void
    {
        $sceneId = $this->createQr();
        $this->provider->markConfirmed($sceneId);

        WechatQrTicketModel::query()->where('scene_id', $sceneId)->update(['expires_at' => now()->subSecond()]);

        $this->postJson('/auth/token/wechat_qr', ['scene_id' => $sceneId])
            ->assertOk()
            ->assertJson(['code' => 422, 'message' => 'QR login ticket expired']);
    }

    protected function makeProvider(Authenticatable $user): \Illuminate\Contracts\Auth\UserProvider
    {
        $provider = $this->createStub(\Illuminate\Contracts\Auth\UserProvider::class);
        $provider->method('retrieveByCredentials')->willReturn($user);

        return $provider;
    }
}
