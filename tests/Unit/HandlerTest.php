<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Error\Handler;
use Biin2013\LaravelApi\Support\HttpStatus;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;

class HandlerTest extends TestCase
{
    public function test_api_exception_renders_registered_message(): void
    {
        $handler = $this->app->make(Handler::class);

        $response = $handler->render(Request::create('/api/x'), ApiException::of(HttpStatus::FORBIDDEN));

        $body = json_decode($response->getContent(), true);
        $this->assertSame(HttpStatus::FORBIDDEN, $body['code']);
        $this->assertSame('Forbidden', $body['message']);
        $this->assertSame([], $body['data']);
    }

    public function test_api_exception_carries_payload(): void
    {
        $handler = $this->app->make(Handler::class);

        $response = $handler->render(Request::create('/api/x'), ApiException::of(HttpStatus::INTERNAL_SERVER_ERROR, ['retry' => true]));

        $body = json_decode($response->getContent(), true);
        $this->assertSame(['retry' => true], $body['data']);
    }

    public function test_api_exception_accepts_data_before_message(): void
    {
        $handler = $this->app->make(Handler::class);

        $response = $handler->render(
            Request::create('/api/x'),
            ApiException::of(HttpStatus::FORBIDDEN, ['retry' => true], 'Custom forbidden')
        );

        $body = json_decode($response->getContent(), true);
        $this->assertSame(HttpStatus::FORBIDDEN, $body['code']);
        $this->assertSame('Custom forbidden', $body['message']);
        $this->assertSame(['retry' => true], $body['data']);
    }

    public function test_validation_exception_maps_to_code_422_with_errors(): void
    {
        $handler = $this->app->make(Handler::class);

        $validator = Validator::make(['x' => ''], ['x' => 'required']);
        $exception = new ValidationException($validator);

        $response = $handler->render(Request::create('/api/x'), $exception);

        $body = json_decode($response->getContent(), true);
        $this->assertSame(HttpStatus::UNPROCESSABLE_ENTITY, $body['code']);
        $this->assertArrayHasKey('errors', $body['data']);
    }

    public function test_unknown_exception_maps_to_internal_error(): void
    {
        $handler = $this->app->make(Handler::class);

        $response = $handler->render(Request::create('/api/x'), new \RuntimeException('boom'));

        $body = json_decode($response->getContent(), true);
        $this->assertSame(HttpStatus::INTERNAL_SERVER_ERROR, $body['code']);
    }
}
