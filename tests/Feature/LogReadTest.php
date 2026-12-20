<?php

namespace Biin2013\LaravelApi\Tests\Feature;

use Biin2013\LaravelApi\Contracts\ApiLogReaderInterface;
use Biin2013\LaravelApi\Http\Controllers\ApiLogsController;
use Biin2013\LaravelApi\Log\Queries\ApiLogQuery;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class LogReadTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('api.log.enabled', true);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('api.log_read.middleware', []);

        Schema::dropIfExists('api_logs');
        Schema::create('api_logs', function (Blueprint $table) {
            $table->id();
            $table->string('trace_id', 64)->index();
            $table->string('api', 255)->nullable()->index();
            $table->string('method', 10);
            $table->string('path', 512);
            $table->string('ip', 45)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->longText('request_body')->nullable();
            $table->integer('response_code')->nullable();
            $table->unsignedSmallInteger('http_status');
            $table->unsignedInteger('duration_ms');
            $table->text('exception')->nullable();
            $table->timestamps();
        });

        $this->seedLogs();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('api_logs');
        parent::tearDown();
    }

    public function test_query_filters_by_api_name_and_date_range(): void
    {
        $reader = $this->app->make(ApiLogReaderInterface::class);

        $result = $reader->query(new ApiLogQuery(
            api: 'goods',
            dateFrom: '2026-12-18',
            dateTo: '2026-12-18',
            perPage: 10,
        ));

        $this->assertSame(2, $result->total());
        $apis = collect($result->items())->pluck('api')->all();
        $this->assertEqualsCanonicalizing(['goods.show', 'goods.list'], $apis);
    }

    public function test_query_filters_by_code_and_paginates(): void
    {
        $reader = $this->app->make(ApiLogReaderInterface::class);

        $result = $reader->query(new ApiLogQuery(api: 'goods', perPage: 1, page: 2));

        $this->assertSame(3, $result->total());
        $this->assertCount(1, $result->items());
        $this->assertSame(2, $result->currentPage());
        $this->assertSame(3, $result->lastPage());

        $failed = $reader->query(new ApiLogQuery(code: 10001));
        $this->assertSame(1, $failed->total());
        $this->assertSame('goods.buy', $failed->items()[0]->api);
    }

    public function test_find_by_trace_returns_record(): void
    {
        $reader = $this->app->make(ApiLogReaderInterface::class);

        $record = $reader->findByTrace('trace-1');

        $this->assertNotNull($record);
        $this->assertSame('goods.show', $record['api']);
        $this->assertNull($reader->findByTrace('missing'));
    }

    public function test_query_dto_builds_from_request(): void
    {
        $request = Request::create('/api_logs?api=order&date_from=2026-01-01&date_to=2026-01-31&code=403&per_page=500&page=3');

        $query = ApiLogQuery::fromRequest($request);

        $this->assertSame('order', $query->api);
        $this->assertSame('2026-01-01', $query->dateFrom);
        $this->assertSame('2026-01-31', $query->dateTo);
        $this->assertSame(403, $query->code);
        $this->assertSame(100, $query->perPage);   // clamped to max_per_page
        $this->assertSame(3, $query->page);
    }

    public function test_log_read_route_is_registered_with_auth_middleware(): void
    {
        /** @var \Illuminate\Routing\Route|null $route */
        $route = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($route) => $route->uri() === 'api_logs');

        $this->assertNotNull($route);
        $this->assertContains('auth:sanctum', $route->gatherMiddleware());
    }

    public function test_read_endpoint_returns_unified_envelope(): void
    {
        Route::get('/read-test', ApiLogsController::class);

        $this->getJson('/read-test?api=goods&per_page=10')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.total', 3)
            ->assertJsonStructure(['code', 'message', 'data' => ['data', 'total', 'per_page', 'current_page']]);
    }

    private function seedLogs(): void
    {
        $now = now();
        DB::table('api_logs')->insert([
            [
                'trace_id' => 'trace-1', 'api' => 'goods.show', 'method' => 'GET',
                'path' => 'goods/1', 'ip' => '127.0.0.1', 'user_id' => null,
                'request_body' => null, 'response_code' => 0, 'http_status' => 200,
                'duration_ms' => 12, 'exception' => null,
                'created_at' => '2026-12-18 10:00:00', 'updated_at' => $now,
            ],
            [
                'trace_id' => 'trace-2', 'api' => 'goods.list', 'method' => 'GET',
                'path' => 'goods', 'ip' => '127.0.0.1', 'user_id' => null,
                'request_body' => null, 'response_code' => 0, 'http_status' => 200,
                'duration_ms' => 8, 'exception' => null,
                'created_at' => '2026-12-18 11:00:00', 'updated_at' => $now,
            ],
            [
                'trace_id' => 'trace-3', 'api' => 'goods.buy', 'method' => 'POST',
                'path' => 'goods/2/buy', 'ip' => '127.0.0.1', 'user_id' => null,
                'request_body' => null, 'response_code' => 10001, 'http_status' => 200,
                'duration_ms' => 20, 'exception' => null,
                'created_at' => '2026-12-19 10:00:00', 'updated_at' => $now,
            ],
        ]);
    }
}
