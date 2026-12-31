<?php

namespace Biin2013\LaravelApi\Concretes;

use Biin2013\LaravelApi\Contracts\ApiLoggerInterface;
use Biin2013\LaravelApi\Contracts\ApiLogWriterInterface;

/**
 * Entry-point logger that writes inline through the configured storage writer.
 */
class SyncApiLogger implements ApiLoggerInterface
{
    public function __construct(
        protected ApiLogWriterInterface $writer,
    ) {
    }

    /**
     * @param array<string, mixed> $record
     */
    public function log(array $record): void
    {
        $this->writer->write($record);
    }
}
