<?php

namespace Biin2013\LaravelApi\Tests\Fixtures;

use Biin2013\LaravelApi\Contracts\WechatQrProviderInterface;

/**
 * Test provider that records QR creation and simulates scan state transitions.
 */
class FakeWechatQrProvider implements WechatQrProviderInterface
{
    /** @var array<string, array{url: string, expires_in: int}> */
    public array $created = [];

    /** @var array<string, string> Map of sceneId => status ('pending'|'scanned'|'confirmed') */
    public array $states = [];

    public function createQr(string $sceneId, int $expiresIn): array
    {
        $payload = ['url' => 'https://open.weixin.qq.com/connect/qrconnect?scene=' . $sceneId, 'expires_in' => $expiresIn];
        $this->created[$sceneId] = $payload;
        $this->states[$sceneId] = 'pending';

        return $payload;
    }

    public function resolve(string $sceneId): array
    {
        $status = $this->states[$sceneId] ?? 'pending';

        $result = ['status' => $status];
        if ($status === 'confirmed') {
            $result['openid'] = 'openid-' . $sceneId;
        }

        return $result;
    }

    public function markConfirmed(string $sceneId): void
    {
        $this->states[$sceneId] = 'confirmed';
    }

    public function markScanned(string $sceneId): void
    {
        $this->states[$sceneId] = 'scanned';
    }

    public function lastSceneId(): ?string
    {
        return array_key_last($this->created);
    }
}
