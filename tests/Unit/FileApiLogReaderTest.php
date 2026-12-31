<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Concretes\DatabaseApiLogReader;
use Biin2013\LaravelApi\Concretes\FileApiLogReader;
use Biin2013\LaravelApi\Concretes\FileApiLogger;
use Biin2013\LaravelApi\Contracts\ApiLogReaderInterface;
use Biin2013\LaravelApi\Log\Queries\ApiLogQuery;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Support\Carbon;

class FileApiLogReaderTest extends TestCase
{
    public function test_database_is_the_default_reader(): void
    {
        $this->assertInstanceOf(
            DatabaseApiLogReader::class,
            $this->app->make(ApiLogReaderInterface::class)
        );
    }

    public function test_file_driver_binds_file_reader(): void
    {
        config()->set('api.log.driver', 'file');

        $this->assertInstanceOf(
            FileApiLogReader::class,
            $this->app->make(ApiLogReaderInterface::class)
        );
    }

    public function test_query_and_find_by_trace_read_file_log_records(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'api-reader-');
        $channel = 'api-reader-' . uniqid();

        config()->set("logging.channels.{$channel}", [
            'driver' => 'single',
            'path' => $path,
            'level' => 'debug',
        ]);

        try {
            $logger = new FileApiLogger($channel, 'info');
            $logger->write($this->record('trace-1', 'goods.show', 'GET', 'goods/1', 0, '2026-12-18 10:00:00'));
            $logger->write($this->record('trace-2', 'goods.list', 'GET', 'goods', 0, '2026-12-18 11:00:00'));
            $logger->write($this->record('trace-3', 'goods.buy', 'POST', 'goods/2/buy', 10001, '2026-12-19 10:00:00'));

            // Non-API log lines must be ignored.
            file_put_contents($path, "[2026-12-19 12:00:00] local.INFO: unrelated entry\n", FILE_APPEND);

            $reader = new FileApiLogReader($channel);

            $result = $reader->query(new ApiLogQuery(
                api: 'goods',
                dateFrom: '2026-12-18',
                dateTo: '2026-12-18',
                perPage: 10,
            ));

            $this->assertSame(2, $result->total());
            $items = $result->items();
            $this->assertInstanceOf(\stdClass::class, $items[0]);
            $this->assertSame('goods.list', $items[0]->api);
            $this->assertSame('goods.show', $items[1]->api);
            $this->assertSame(13, $items[0]->duration_ms);
            $this->assertSame(42, $items[0]->user_id);

            $failed = $reader->query(new ApiLogQuery(code: 10001));
            $this->assertSame(1, $failed->total());
            $this->assertSame('goods.buy', $failed->items()[0]->api);

            $paged = $reader->query(new ApiLogQuery(perPage: 1, page: 2));
            $this->assertSame(3, $paged->total());
            $this->assertSame(2, $paged->currentPage());
            $this->assertSame(3, $paged->lastPage());
            $this->assertCount(1, $paged->items());
            $this->assertSame('goods.list', $paged->items()[0]->api);

            $this->assertSame('goods.show', $reader->findByTrace('trace-1')['api']);
            $this->assertNull($reader->findByTrace('missing'));
        } finally {
            @unlink($path);
        }
    }

    public function test_daily_channel_reads_rotated_log_files(): void
    {
        $dir = sys_get_temp_dir() . '/api-reader-' . uniqid();
        mkdir($dir, 0777, true);

        try {
            $dayOne = $dir . '/api-2026-12-18.log';
            $dayTwo = $dir . '/api-2026-12-19.log';

            $channelOne = 'api-reader-day1-' . uniqid();
            config()->set("logging.channels.{$channelOne}", [
                'driver' => 'single',
                'path' => $dayOne,
                'level' => 'debug',
            ]);
            (new FileApiLogger($channelOne, 'info'))
                ->write($this->record('trace-a', 'order.show', 'GET', 'orders/1', 0, '2026-12-18 10:00:00'));

            $channelTwo = 'api-reader-day2-' . uniqid();
            config()->set("logging.channels.{$channelTwo}", [
                'driver' => 'single',
                'path' => $dayTwo,
                'level' => 'debug',
            ]);
            (new FileApiLogger($channelTwo, 'info'))
                ->write($this->record('trace-b', 'order.list', 'GET', 'orders', 0, '2026-12-19 10:00:00'));

            $dailyChannel = 'api-reader-daily-' . uniqid();
            config()->set("logging.channels.{$dailyChannel}", [
                'driver' => 'daily',
                'path' => $dir . '/api.log',
                'days' => 7,
                'level' => 'debug',
            ]);

            $reader = new FileApiLogReader($dailyChannel);

            $this->assertSame(2, $reader->query(new ApiLogQuery())->total());

            $result = $reader->query(new ApiLogQuery(
                dateFrom: '2026-12-19',
                dateTo: '2026-12-19',
            ));
            $this->assertSame(1, $result->total());
            $this->assertSame('order.list', $result->items()[0]->api);
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function record(
        string $traceId,
        string $api,
        string $method,
        string $path,
        int $code,
        string $createdAt,
    ): array {
        $time = Carbon::parse($createdAt);

        return [
            'trace_id' => $traceId,
            'api' => $api,
            'method' => $method,
            'path' => $path,
            'ip' => '127.0.0.1',
            'user_id' => 42,
            'request_body' => '{"q":"keyboard"}',
            'response_code' => $code,
            'http_status' => 200,
            'duration_ms' => 13,
            'exception' => null,
            'created_at' => $time,
            'updated_at' => $time,
        ];
    }
}
