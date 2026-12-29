<?php

namespace Biin2013\LaravelApi\Auth\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model backing the `database` SMS code store.
 *
 * Only a one-way hash of the code is persisted (`code_hash`); the plaintext
 * never touches the database. Records are looked up by the public `serial`
 * returned to the client.
 *
 * @property int $id
 * @property string $serial
 * @property string $phone
 * @property string $code_hash
 * @property string|null $purpose
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $consumed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class SmsCode extends Model
{
    protected $guarded = [];

    public $incrementing = true;

    protected $keyType = 'int';

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable((string) config('api.auth.sms.table', 'sms_codes'));
    }

    public function isConsumed(): bool
    {
        return $this->consumed_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
