<?php

namespace Biin2013\LaravelApi\Contracts;

use Biin2013\LaravelApi\Log\Queries\ApiLogQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ApiLogReaderInterface
{
    /**
     * Query stored API logs with filters and pagination.
     *
     * @return LengthAwarePaginator<int, \stdClass>
     */
    public function query(ApiLogQuery $query): LengthAwarePaginator;

    /**
     * Retrieve a single log record by trace id, or null when not found.
     *
     * @return array<string, mixed>|null
     */
    public function findByTrace(string $traceId): ?array;
}
