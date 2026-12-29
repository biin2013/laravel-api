<?php

namespace Biin2013\LaravelApi\Tests\Fixtures;

use Biin2013\LaravelApi\Auth\LoginMethods\AbstractLoginMethod;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;

class FakeWechatQrLoginMethod extends AbstractLoginMethod
{
    public function name(): string
    {
        return 'wechat_qr';
    }

    public function rules(): array
    {
        return ['code' => ['required']];
    }

    public function authenticate(Request $request): ?Authenticatable
    {
        return $request->input('code') === 'valid-qr-code' ? new User() : null;
    }
}
