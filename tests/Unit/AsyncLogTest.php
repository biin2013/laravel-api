<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Contracts\ApiLogWriterInterface;
use Biin2013\LaravelApi\Contracts\ApiLoggerInterface;
use Biin2013\LaravelApi\Concretes\QueuedApiLogger;
use Biin2013\LaravelApi\Concretes\SyncApiLogger;
use Biin2013\LaravelApi\Jobs\WriteApiLogJob;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Support\Facades\Queue;

class AsyncLogTest extends TestCase
{
    public function test_async_is_the_default_entry_logger_binding(): void
    {
        $this->assertInstanceOf(
            QueuedApiLogger::class,
            $this->app->make(ApiLoggerInterface::class)
        );
    }

    public function test_async_false_binds_sync_logger(): void
    {
        config()->set('api.log.async', false);

        $this->assertInstanceOf(
            SyncApiLogger::class,
            $this->app->make(ApiLoggerInterface::class)
        );
    }

    public function test_log_dispatches_write_job_to_configured_queue(): void
    {
        Queue::fake();
        config()->set('api.log.queue.connection', 'redis');
        config()->set('api.log.queue.name', 'logs');

        $logger = $this->app->make(ApiLoggerInterface::class);
        $logger->log(['trace_id' => 'abc', 'method' => 'GET']);

        Queue::assertPushed(WriteApiLogJob::class, function (WriteApiLogJob $job): bool {
            return $job->record['trace_id'] === 'abc'
                && $job->connection === 'redis'
                && $job->queue === 'logs';
        });
    }

    public function test_write_job_delegates_record_to_writer(): void
    {
        $writer = $this->createMock(ApiLogWriterInterface::class);
        $writer->expects($this->once())
            ->method('write')
            ->with($this->identicalTo(['trace_id' => 'xyz']));

        (new WriteApiLogJob(['trace_id' => 'xyz']))->handle($writer);
    }

    public function test_sync_logger_writes_inline_through_writer(): void
    {
        $writer = $this->createMock(ApiLogWriterInterface::class);
        $writer->expects($this->once())->method('write');

        (new SyncApiLogger($writer))->log(['trace_id' => 'inline']);
    }
}
