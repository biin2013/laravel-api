<?php

namespace Biin2013\LaravelApi\Concretes;

use Biin2013\LaravelApi\Contracts\ApiLogWriterInterface;
use DateTimeInterface;
use Illuminate\Support\Facades\Log;

/**
 * Persists API log records through Laravel's logging system.
 *
 * With Laravel's default configuration the record lands in
 * storage/logs/laravel.log. Any configured channel (single, daily, stderr,
 * ...) may be selected with api.log.channel, and the severity with
 * api.log.level. Each record is written as a one-line summary followed by the
 * full normalized record as structured context.
 */
class FileApiLogger implements ApiLogWriterInterface
{
    public function __construct(
        protected ?string $channel = null,
        protected string $level = 'info',
    ) {
    }

    /**
     * @param array<string, mixed> $record
     */
    public function write(array $record): void
    {
        Log::channel($this->channel)->log(
            $this->level,
            $this->summary($record),
            $this->context($record),
        );
    }

    /**
     * A compact one-line message that stays greppable in flat log files.
     *
     * @param array<string, mixed> $record
     */
    protected function summary(array $record): string
    {
        return sprintf(
            'api %s %s code=%s http=%s %sms trace=%s',
            $record['method'] ?? '-',
            $record['path'] ?? '-',
            $record['response_code'] ?? '-',
            $record['http_status'] ?? '-',
            $record['duration_ms'] ?? '-',
            $record['trace_id'] ?? '-',
        );
    }

    /**
     * Normalize non-scalar values (e.g. Carbon timestamps) so the context
     * stays readable and JSON-safe in every log channel.
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    protected function context(array $record): array
    {
        return array_map(
            fn (mixed $value): mixed => $value instanceof DateTimeInterface
                ? $value->format('Y-m-d H:i:s')
                : $value,
            $record,
        );
    }
}
