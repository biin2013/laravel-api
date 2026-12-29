<?php

namespace Biin2013\LaravelApi\Tests\Fixtures;

use Biin2013\LaravelApi\Auth\LoginMethods\AbstractLoginMethod;
use Biin2013\LaravelApi\Error\ApiException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;

class FakeSmsLoginMethod extends AbstractLoginMethod
{
    public function name(): string
    {
        return 'sms';
    }

    public function rules(): array
    {
        return [
            'phone' => ['required'],
            'code' => ['required', 'digits:4'],
        ];
    }

    public function authenticate(Request $request): ?Authenticatable
    {
        if ($request->input('code') === '9999') {
            throw ApiException::of(10001, message: '验证码已过期');
        }

        return $request->input('code') === '1234' ? new User() : null;
    }
}
