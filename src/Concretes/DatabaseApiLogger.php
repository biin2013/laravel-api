<?php

namespace Biin2013\LaravelApi\Concretes;

use Biin2013\LaravelApi\Contracts\ApiLogWriterInterface;
use Illuminate\Support\Facades\DB;

class DatabaseApiLogger implements ApiLogWriterInterface
{
    public function __construct(
        protected string $table = 'api_logs',
        protected ?string $connection = null,
    ) {
    }

    /**
     * @param array<string, mixed> $record
     */
    public function write(array $record): void
    {
        $connection = DB::connection($this->connection);
        $connection->table($this->table)->insert($record);
    }
}
