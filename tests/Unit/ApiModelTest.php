<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Models\ApiModel;
use Biin2013\LaravelApi\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;

class ApiModelTest extends TestCase
{
    protected function tearDown(): void
    {
        ApiModel::flushMacros();

        parent::tearDown();
    }

    public function test_model_accepts_mass_assignment_by_default(): void
    {
        $model = new TestModel();

        $this->assertSame([], $model->getGuarded());
    }

    public function test_model_keeps_eloquent_casts(): void
    {
        $model = new TestModel();

        $this->assertSame('integer', $model->getCasts()['status']);
    }

    public function test_instance_macro_can_access_model_state(): void
    {
        ApiModelMacros::registerInstanceMacros();

        $model = new TestModel(['status' => 1]);

        $this->assertTrue($model->isActive());
    }

    public function test_static_macro_is_resolved_before_eloquent_forwarding(): void
    {
        ApiModelMacros::registerStaticMacros();

        $this->assertSame('foo:test_models', TestModel::labeled('foo'));
    }

    public function test_eloquent_dynamic_calls_still_work_when_macros_exist(): void
    {
        ApiModel::macro('isActive', fn (): bool => true);

        $model = new TestModel();

        $this->assertInstanceOf(Builder::class, TestModel::where('status', 1));
        $this->assertInstanceOf(Builder::class, $model->where('status', 1));
        $this->assertSame('test_models', TestModel::where('status', 1)->getModel()->getTable());
    }

    public function test_date_attributes_serialize_as_datetime_string(): void
    {
        $model = new TestModel();
        $model->setRawAttributes(['published_at' => '2026-01-02 03:04:05']);

        $this->assertSame('2026-01-02 03:04:05', $model->toArray()['published_at']);
    }
}

/**
 * @method bool isActive()
 * @method static string labeled(string $name)
 */
class TestModel extends ApiModel
{
    protected $table = 'test_models';

    protected function casts(): array
    {
        return ['status' => 'integer', 'published_at' => 'datetime'];
    }
}

/**
 * Hosts macro definitions inside an ApiModel subclass so the closures are
 * analysed against the model context they are bound to at runtime.
 */
class ApiModelMacros extends ApiModel
{
    public static function registerInstanceMacros(): void
    {
        ApiModel::macro('isActive', function (): bool {
            return $this->getAttribute('status') === 1;
        });
    }

    public static function registerStaticMacros(): void
    {
        ApiModel::macro('labeled', function (string $name): string {
            return $name . ':' . static::query()->getModel()->getTable();
        });
    }
}
