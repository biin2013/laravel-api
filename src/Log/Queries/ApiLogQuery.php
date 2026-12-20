<?php

namespace Biin2013\LaravelApi\Log\Queries;

use Illuminate\Http\Request;

/**
 * Filters for API log reads. Built from a Request or constructed directly.
 */
final class ApiLogQuery
{
    public function __construct(
        public ?string $api = null,
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
        public ?int $code = null,
        public ?string $traceId = null,
        public int $perPage = 20,
        public int $page = 1,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $perPage = (int) config('api.log_read.per_page', 20);
        $maxPerPage = (int) config('api.log_read.max_per_page', 100);
        $requested = (int) $request->query('per_page', $perPage);

        return new self(
            api: $request->query('api'),
            dateFrom: $request->query('date_from'),
            dateTo: $request->query('date_to'),
            code: $request->query('code') !== null ? (int) $request->query('code') : null,
            traceId: $request->query('trace_id'),
            perPage: min(max($requested, 1), $maxPerPage),
            page: max((int) $request->query('page', 1), 1),
        );
    }
}
