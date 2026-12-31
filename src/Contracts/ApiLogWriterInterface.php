<?php

namespace Biin2013\LaravelApi\Contracts;

interface ApiLogWriterInterface
{
    /**
     * Persist a normalized API log record to the underlying storage.
     *
     * @param array<string, mixed> $record Normalized record produced by ApiLogMiddleware.
     */
    public function write(array $record): void;
}
