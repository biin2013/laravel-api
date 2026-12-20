<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Contracts\ApiLogWriterInterface;
use Biin2013\LaravelApi\Concretes\DatabaseApiLogger;
use Biin2013\LaravelApi\Concretes\FileApiLogger;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

class FileApiLoggerTest extends TestCase
{
    public function test_database_is_the_default_writer(): void
    {
        $this->assertInstanceOf(
            DatabaseApiLogger::class,
            $this->app->make(ApiLogWriterInterface::class)
        );
    }

    public function test_file_writer_is_bound_from_configuration(): void
    {
        config()->set('api.log.driver', 'file');

        $this->assertInstanceOf(
            FileApiLogger::class,
            $this->app->make(ApiLogWriterInterface::class)
        );
    }

    public function test_write_writes_summary_and_full_record_to_file_channel(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'api-log-');
        $channel = 'api-file-' . uniqid();
        config()->set("logging.channels.{$channel}", [
            'driver' => 'single',
            'path' => $path,
            'level' => 'debug',
        ]);

        try {
            (new FileApiLogger($channel, 'info'))->write($this->record());

            $content = (string) file_get_contents($path);
            $this->assertStringContainsString(
                'api GET goods/1 code=0 http=200 13ms trace=trace-abc',
                $content
            );
            $this->assertStringContainsString('"trace_id":"trace-abc"', $content);
            $this->assertStringContainsString('"user_id":42', $content);
            $this->assertStringContainsString('2026-12-19 22:00:00', $content);
        } finally {
            @unlink($path);
        }
    }

    public function test_write_forwards_channel_and_level_to_laravel_logger(): void
    {
        $psr = $this->createMock(LoggerInterface::class);
        $psr->expects($this->once())
            ->method('log')
            ->with(
                'warning',
                $this->stringContains('code=0'),
                $this->callback(fn (array $context): bool => $context['trace_id'] === 'trace-abc'
                    && $context['created_at'] === '2026-12-19 22:00:00')
            );

        Log::shouldReceive('channel')->once()->with('custom')->andReturn($psr);

        (new FileApiLogger('custom', 'warning'))->write($this->record());
    }

    /**
     * @return array<string, mixed>
     */
    private function record(): array
    {
        $now = Carbon::create(2026, 12, 19, 22, 0, 0);

        return [
            'trace_id' => 'trace-abc',
            'method' => 'GET',
            'path' => 'goods/1',
            'ip' => '127.0.0.1',
            'user_id' => 42,
            'request_body' => '{"q":"keyboard"}',
            'response_code' => 0,
            'http_status' => 200,
            'duration_ms' => 13,
            'exception' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
