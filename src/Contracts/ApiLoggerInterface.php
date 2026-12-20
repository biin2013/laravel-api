<?php

namespace Biin2013\LaravelApi\Contracts;

interface ApiLoggerInterface
{
    /**
     * Persist a single API request/response log record.
     *
     * @param array $record Normalized record produced by ApiLogMiddleware.
     */
    public function log(array $record): void;
}
