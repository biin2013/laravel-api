<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Auth\LoginMethods\AbstractLoginMethod;
use Biin2013\LaravelApi\Auth\Services\LoginMethodManager;
use Biin2013\LaravelApi\Auth\Services\TokenIssueService;
use Biin2013\LaravelApi\Contracts\TokenServiceInterface;
use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

class TokenIssueServiceTest extends TestCase
{
    public function test_issue_authenticates_and_returns_token(): void
    {
        $user = $this->createStub(Authenticatable::class);

        $method = new TokenIssueFakeLoginMethod('password', $user);

        $tokens = $this->createStub(TokenServiceInterface::class);
        $tokens->method('issue')->willReturn([
            'access_token' => 't',
            'token_type' => 'Bearer',
            'expires_in' => 120,
        ]);

        $manager = $this->app->make(LoginMethodManager::class);
        $manager->replace($method);

        $service = new TokenIssueService($manager, $tokens);

        $result = $service->issue(new Request(), 'password');

        $this->assertSame('t', $result['access_token']);
        $this->assertSame('Bearer', $result['token_type']);
    }

    public function test_issue_throws_401_when_authentication_returns_null(): void
    {
        $method = new TokenIssueFakeLoginMethod('password', null);

        $tokens = $this->createStub(TokenServiceInterface::class);

        $manager = $this->app->make(LoginMethodManager::class);
        $manager->replace($method);

        $service = new TokenIssueService($manager, $tokens);

        try {
            $service->issue(new Request(), 'password');
            $this->fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            $this->assertSame(401, $e->errorCode());
            $this->assertSame('api::messages.invalid_credentials', $e->messageDefinition());
        }
    }

    public function test_issue_throws_400_for_unsupported_method(): void
    {
        $tokens = $this->createStub(TokenServiceInterface::class);
        $manager = $this->app->make(LoginMethodManager::class);

        $service = new TokenIssueService($manager, $tokens);

        try {
            $service->issue(new Request(), 'unknown');
            $this->fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->errorCode());
        }
    }

    public function test_rules_for_returns_the_selected_methods_rules(): void
    {
        $method = new TokenIssueFakeLoginMethod('sms', null, ['phone' => ['required']]);

        $tokens = $this->createStub(TokenServiceInterface::class);

        $manager = $this->app->make(LoginMethodManager::class);
        $manager->replace($method);

        $service = new TokenIssueService($manager, $tokens);

        $this->assertSame(['phone' => ['required']], $service->rulesFor(new Request(), 'sms'));
    }
}

class TokenIssueFakeLoginMethod extends AbstractLoginMethod
{
    /**
     * @param array<string, mixed> $rules
     */
    public function __construct(
        protected string $methodName,
        protected ?Authenticatable $user,
        protected array $rules = [],
    ) {
    }

    public function name(): string
    {
        return $this->methodName;
    }

    public function rules(): array
    {
        return $this->rules;
    }

    public function authenticate(Request $request): ?Authenticatable
    {
        return $this->user;
    }
}
