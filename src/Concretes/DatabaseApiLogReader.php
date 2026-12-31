<?php

namespace Biin2013\LaravelApi\Concretes;

use Biin2013\LaravelApi\Contracts\ApiLogReaderInterface;
use Biin2013\LaravelApi\Log\Queries\ApiLogQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class DatabaseApiLogReader implements ApiLogReaderInterface
{
    public function __construct(
        protected string $table = 'api_logs',
        protected ?string $connection = null,
    ) {
    }

    /**
     * @return LengthAwarePaginator<int, \stdClass>
     */
    public function query(ApiLogQuery $query): LengthAwarePaginator
    {
        $builder = $this->builder()
            ->select(['id', 'trace_id', 'api', 'method', 'path', 'ip', 'user_id',
                'response_code', 'http_status', 'duration_ms', 'exception', 'created_at'])
            ->orderByDesc('id');

        $this->applyFilters($builder, $query);

        return $builder->paginate(
            $query->perPage,
            ['*'],
            'page',
            $query->page
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByTrace(string $traceId): ?array
    {
        $record = $this->builder()->where('trace_id', $traceId)->first();

        return $record === null ? null : (array) $record;
    }

    protected function builder(): \Illuminate\Database\Query\Builder
    {
        return DB::connection($this->connection)->table($this->table);
    }

    protected function applyFilters(\Illuminate\Database\Query\Builder $builder, ApiLogQuery $query): void
    {
        if ($query->api !== null && $query->api !== '') {
            $builder->where('api', 'like', '%' . $query->api . '%');
        }

        if ($query->traceId !== null && $query->traceId !== '') {
            $builder->where('trace_id', $query->traceId);
        }

        if ($query->dateFrom !== null && $query->dateFrom !== '') {
            $builder->where('created_at', '>=', $query->dateFrom . ' 00:00:00');
        }

        if ($query->dateTo !== null && $query->dateTo !== '') {
            $builder->where('created_at', '<=', $query->dateTo . ' 23:59:59');
        }

        if ($query->code !== null) {
            $builder->where('response_code', $query->code);
        }
    }
}
