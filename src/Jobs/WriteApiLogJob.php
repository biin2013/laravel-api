<?php

namespace Biin2013\LaravelApi\Jobs;

use Biin2013\LaravelApi\Contracts\ApiLogWriterInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class WriteApiLogJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /**
     * @param array<string, mixed> $record
     */
    public function __construct(
        public array $record,
    ) {
    }

    public function handle(ApiLogWriterInterface $writer): void
    {
        $writer->write($this->record);
    }
}
