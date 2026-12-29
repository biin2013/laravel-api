<?php

namespace Biin2013\LaravelApi\Auth\Stores;

use Biin2013\LaravelApi\Auth\Models\WechatQrTicketModel;
use Biin2013\LaravelApi\Auth\ValueObjects\WechatQrTicket;
use Biin2013\LaravelApi\Contracts\WechatQrStoreInterface;

/**
 * Database-backed WeChat QR ticket store.
 *
 * Persists tickets through the WechatQrTicketModel Eloquent model (table
 * configured by api.auth.wechat_qr.table). Suitable when tickets must survive
 * cache clears or be shared across nodes without a shared cache.
 */
class DatabaseWechatQrStore implements WechatQrStoreInterface
{
    public function put(WechatQrTicket $ticket): void
    {
        WechatQrTicketModel::query()->create([
            'scene_id' => $ticket->sceneId,
            'status' => $ticket->status,
            'open_id' => $ticket->openId,
            'expires_at' => $ticket->expiresAt,
            'confirmed_at' => $ticket->confirmedAt,
        ]);
    }

    public function get(string $sceneId): ?WechatQrTicket
    {
        $model = WechatQrTicketModel::query()->where('scene_id', $sceneId)->first();

        return $model ? $this->toTicket($model) : null;
    }

    public function update(string $sceneId, string $status, ?string $openId = null): ?WechatQrTicket
    {
        $model = WechatQrTicketModel::query()->where('scene_id', $sceneId)->first();

        if ($model === null) {
            return null;
        }

        $model->status = $status;
        if ($openId !== null) {
            $model->open_id = $openId;
        }
        if ($status === WechatQrTicket::STATUS_CONFIRMED) {
            $model->confirmed_at = now();
        }
        $model->save();

        return $this->toTicket($model);
    }

    public function delete(string $sceneId): void
    {
        WechatQrTicketModel::query()->where('scene_id', $sceneId)->delete();
    }

    protected function toTicket(WechatQrTicketModel $model): WechatQrTicket
    {
        return new WechatQrTicket(
            sceneId: (string) $model->scene_id,
            status: (string) $model->status,
            openId: $model->open_id,
            expiresAt: $model->expires_at,
            confirmedAt: $model->confirmed_at,
            createdAt: $model->created_at,
        );
    }
}
