<?php

namespace Biin2013\LaravelApi\Concretes;

use Biin2013\LaravelApi\Contracts\ResponseInterface;
use Biin2013\LaravelApi\Response\ApiResponse;
use Illuminate\Http\Response;

class JsonResponse implements ResponseInterface
{
    public function render(ApiResponse $response): Response
    {
        return new Response(
            json_encode($response->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $response->httpStatus,
            array_merge(['Content-Type' => $this->contentType()], $response->headers)
        );
    }

    public function contentType(): string
    {
        return 'application/json';
    }
}
