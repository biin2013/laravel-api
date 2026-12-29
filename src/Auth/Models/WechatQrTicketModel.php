<?php

namespace Biin2013\LaravelApi\Auth\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model backing the `database` WeChat QR ticket store.
 *
 * Tickets are looked up by the public `scene_id` returned to the client. Only
 * the WeChat openid (a non-secret platform identifier) is stored alongside the
 * scan status; no credentials are persisted.
 *
 * @property int $id
 * @property string $scene_id
 * @property string $status
 * @property string|null $open_id
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $confirmed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class WechatQrTicketModel extends Model
{
    protected $guarded = [];

    public $incrementing = true;

    protected $keyType = 'int';

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable((string) config('api.auth.wechat_qr.table', 'wechat_qr_tickets'));
    }
}
