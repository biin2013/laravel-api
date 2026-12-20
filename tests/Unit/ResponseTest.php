<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Facades\Resp;
use Biin2013\LaravelApi\Concretes\JsonResponse;
use Biin2013\LaravelApi\Concretes\XmlResponse;
use Biin2013\LaravelApi\Support\HttpStatus;
use Biin2013\LaravelApi\Tests\TestCase;

class ResponseTest extends TestCase
{
    public function test_success_envelope_has_zero_code_and_empty_data(): void
    {
        $envelope = Resp::success();

        $this->assertSame(0, $envelope->code);
        $this->assertSame([], $envelope->data);
        $this->assertTrue($envelope->isSuccess());
        $this->assertSame(200, $envelope->httpStatus);
    }

    public function test_fail_envelope_resolves_message_from_registry(): void
    {
        $envelope = Resp::fail(HttpStatus::FORBIDDEN);

        $this->assertSame(HttpStatus::FORBIDDEN, $envelope->code);
        $this->assertSame('Forbidden', $envelope->message);
        $this->assertFalse($envelope->isSuccess());
    }

    public function test_custom_message_overrides_default(): void
    {
        $envelope = Resp::fail(HttpStatus::FORBIDDEN, 'No access');

        $this->assertSame('No access', $envelope->message);
    }

    public function test_json_renderer_outputs_envelope_fields(): void
    {
        $response = Resp::ok(['id' => 1]);

        $this->assertSame('application/json', $response->headers->get('Content-Type'));
        $body = json_decode($response->getContent(), true);
        $this->assertSame(0, $body['code']);
        $this->assertSame(['id' => 1], $body['data']);
    }

    public function test_xml_renderer_is_selectable(): void
    {
        $this->app['config']->set('api.format', 'xml');
        $response = Resp::ok(['id' => 1]);

        $this->assertSame('application/xml', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('<code>0</code>', $response->getContent());
        $this->assertStringContainsString('<id>1</id>', $response->getContent());
    }

    public function test_http_status_is_fixed_200_for_success_and_failure(): void
    {
        $this->assertSame(200, Resp::success()->httpStatus);
        $this->assertSame(200, Resp::fail(HttpStatus::INTERNAL_SERVER_ERROR)->httpStatus);
        $this->assertSame(200, Resp::fail(HttpStatus::UNAUTHORIZED)->httpStatus);
    }

    public function test_http_status_follows_standard_code_when_fixed_is_null(): void
    {
        $this->app['config']->set('api.http_status.fixed', null);

        // Framework codes are standard HTTP statuses and map to themselves.
        $this->assertSame(HttpStatus::UNAUTHORIZED, Resp::fail(HttpStatus::UNAUTHORIZED)->httpStatus);
        $this->assertSame(HttpStatus::INTERNAL_SERVER_ERROR, Resp::fail(HttpStatus::INTERNAL_SERVER_ERROR)->httpStatus);
        // Non-HTTP codes (including business codes, owned by modules) use default.
        $this->assertSame(HttpStatus::BAD_REQUEST, Resp::fail(10001)->httpStatus);
    }
}
