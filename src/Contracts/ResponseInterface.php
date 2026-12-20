<?php

namespace Biin2013\LaravelApi\Contracts;

use Biin2013\LaravelApi\Response\ApiResponse;
use Illuminate\Http\Response;

interface ResponseInterface
{
    /**
     * Render the envelope into an HTTP response.
     */
    public function render(ApiResponse $response): Response;

    /**
     * The Content-Type header value produced by this renderer.
     */
    public function contentType(): string;
}
