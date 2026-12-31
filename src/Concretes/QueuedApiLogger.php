<?php

namespace Biin2013\LaravelApi\Concretes;

use Biin2013\LaravelApi\Contracts\ApiLoggerInterface;
use Biin2013\LaravelApi\Jobs\WriteApiLogJob;
use Illuminate\Contracts\Bus\Dispatcher;

/**
 * Entry-point logger that offloads persistence to the queue.
 *
 * The middleware keeps depending on ApiLoggerInterface; whether writes are
 * inline or queued is decided by the container binding in ApiServiceProvider.
 */
class QueuedApiLogger implements ApiLoggerInterface
{
    public function __construct(
        protected Dispatcher $bus,
        protected ?string $connection = null,
        protected ?string $queue = null,
    ) {
    }

    /**
     * @param array<string, mixed> $record
     */
    public function log(array $record): void
    {
        $job = new WriteApiLogJob($record);

        if ($this->connection !== null) {
            $job->onConnection($this->connection);
        }

        if ($this->queue !== null) {
            $job->onQueue($this->queue);
        }

        $this->bus->dispatch($job);
    }
}
