<?php

namespace Biin2013\LaravelApi\Http\Controllers;

use Biin2013\LaravelApi\Contracts\ApiLogReaderInterface;
use Biin2013\LaravelApi\Http\Controllers\ApiController;
use Biin2013\LaravelApi\Log\Queries\ApiLogQuery;
use Biin2013\LaravelApi\Response\ApiResponse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Single-action endpoint for browsing API logs (supports api/date filters).
 */
final class ApiLogsController extends ApiController
{
    public function handle(ApiLogQuery $query, ApiLogReaderInterface $reader): ApiResponse
    {
        $paginator = $reader->query($query);

        /** @var LengthAwarePaginator<int, \stdClass>&\Illuminate\Contracts\Support\Arrayable<int, mixed> $paginator */
        return $this->success($paginator->toArray());
    }
}
