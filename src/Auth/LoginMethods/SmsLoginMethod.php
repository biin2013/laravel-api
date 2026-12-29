<?php

namespace Biin2013\LaravelApi\Auth\LoginMethods;

use Biin2013\LaravelApi\Auth\Services\SmsCodeService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * SMS verification-code login method.
 *
 * Validates the submitted code via SmsCodeService, then resolves the user by
 * phone through the default guard's user provider (retrieveByCredentials),
 * mirroring how PasswordLoginMethod delegates to Auth::attempt().
 *
 * The phone field name and code purpose are configurable via api.auth.sms.
 */
class SmsLoginMethod extends AbstractLoginMethod
{
    public function __construct(
        protected SmsCodeService $codes,
    ) {
    }

    public function name(): string
    {
        return 'sms';
    }

    public function rules(): array
    {
        return [
            'phone' => ['required', 'string'],
            'serial' => ['required', 'string'],
            'code' => ['required', 'string'],
        ];
    }

    public function authenticate(Request $request): ?Authenticatable
    {
        $phone = (string) $request->input($this->phoneField());
        $serial = (string) $request->input('serial');
        $code = (string) $request->input('code');

        $this->codes->verify($serial, $code, $phone);

        $credentials = [$this->phoneField() => $phone];

        return Auth::getProvider()->retrieveByCredentials($credentials);
    }

    protected function phoneField(): string
    {
        return (string) config('api.auth.sms.phone_field', 'phone');
    }
}
