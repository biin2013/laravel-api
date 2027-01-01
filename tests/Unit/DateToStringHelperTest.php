<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Models\ApiModel;
use Biin2013\LaravelApi\Tests\TestCase;
use InvalidArgumentException;

class DateToStringHelperTest extends TestCase
{
    public function test_serializes_date_attributes_with_the_model_format(): void
    {
        $model = new DateHelperModel();
        $model->setRawAttributes([
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-01-03 04:05:06',
        ]);

        $this->assertSame('2026-01-02 03:04:05', api_date_to_string($model, 'created_at'));
        $this->assertSame('2026-01-03 04:05:06', api_date_to_string($model, 'updated_at'));
    }

    public function test_returns_null_for_null_date_attribute(): void
    {
        $model = new DateHelperModel();
        $model->setRawAttributes(['created_at' => null, 'updated_at' => null]);

        $this->assertNull(api_date_to_string($model, 'created_at'));
        $this->assertNull(api_date_to_string($model, 'updated_at'));
    }

    public function test_honours_custom_date_format_on_the_model(): void
    {
        $model = new CustomDateFormatModel();
        $model->setRawAttributes(['created_at' => '2026-01-02 03:04:05']);

        $this->assertSame('2026/01/02', api_date_to_string($model, 'created_at'));
    }

    public function test_serializes_datetime_cast_attribute(): void
    {
        $model = new DateHelperModel();
        $model->setRawAttributes(['published_at' => '2026-01-02 03:04:05']);

        $this->assertSame('2026-01-02 03:04:05', api_date_to_string($model, 'published_at'));
    }

    public function test_throws_for_non_date_attribute(): void
    {
        $model = new DateHelperModel();
        $model->setRawAttributes(['status' => 1]);

        $this->expectException(InvalidArgumentException::class);

        api_date_to_string($model, 'status');
    }
}

class DateHelperModel extends ApiModel
{
    protected $table = 'date_helper_models';

    protected function casts(): array
    {
        return ['status' => 'integer', 'published_at' => 'datetime'];
    }
}

class CustomDateFormatModel extends ApiModel
{
    protected $table = 'custom_date_format_models';

    protected $dateFormat = 'Y/m/d';
}
