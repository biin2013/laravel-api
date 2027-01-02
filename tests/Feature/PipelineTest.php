<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Error\ApiException;
use Biin2013\LaravelApi\Facades\Resp;
use Biin2013\LaravelApi\Support\HttpStatus;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Support\Facades\Route;

class PipelineTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        Route::get('ping', fn () => Resp::ok(['pong' => true]));
        Route::get('boom', fn () => throw ApiException::of(HttpStatus::INTERNAL_SERVER_ERROR, message: 'kaboom'));
    }

    public function test_success_route_returns_envelope(): void
    {
        $response = $this->getJson('/ping');

        $response->assertOk()->assertJson([
            'code' => 0,
            'message' => 'ok',
            'data' => ['pong' => true],
        ]);
    }

    public function test_exception_is_rendered_as_envelope(): void
    {
        $response = $this->getJson('/boom');

        $response->assertOk()->assertJson([
            'code' => HttpStatus::INTERNAL_SERVER_ERROR,
            'message' => 'kaboom',
            'data' => [],
        ]);
    }

    public function test_console_commands_are_registered(): void
    {
        $this->artisan('api:error-code-list')->assertSuccessful();
    }
}
