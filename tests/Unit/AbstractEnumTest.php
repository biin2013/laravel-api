<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Support\AbstractEnum;
use Biin2013\LaravelApi\Tests\TestCase;
use InvalidArgumentException;

class AbstractEnumTest extends TestCase
{
    public function test_values_returns_declared_values_in_order(): void
    {
        $this->assertSame([1, 2, 3, 4], OrderStatusEnum::values());
    }

    public function test_has_checks_membership(): void
    {
        $this->assertTrue(OrderStatusEnum::has(2));
        $this->assertFalse(OrderStatusEnum::has(99));
    }

    public function test_key_of_maps_value_to_constant_name(): void
    {
        $this->assertSame('PAID', OrderStatusEnum::keyOf(2));
        $this->assertNull(OrderStatusEnum::keyOf(99));
    }

    public function test_value_of_maps_constant_name_to_value(): void
    {
        $this->assertSame(1, OrderStatusEnum::valueOf('PENDING'));
        $this->assertNull(OrderStatusEnum::valueOf('UNKNOWN'));
    }

    public function test_prefix_is_derived_from_class_name(): void
    {
        $this->assertSame('order_status_test', OrderStatusTestEnum::prefix());
        $this->assertSame('status_test', StatusTestEnum::prefix());
    }

    public function test_prefix_handles_consecutive_uppercase(): void
    {
        $this->assertSame('payment_status_test', PaymentStatusTestEnum::prefix());
    }

    public function test_options_returns_value_to_translation_map(): void
    {
        $this->app->setLocale('en');

        $this->assertSame([
            1 => 'Pending',
            2 => 'Paid',
            3 => 'Shipped',
            4 => 'Cancelled',
        ], OrderStatusEnum::options());
    }

    public function test_label_returns_translation_for_a_value(): void
    {
        $this->app->setLocale('en');

        $this->assertSame('Paid', OrderStatusEnum::label(2));
    }

    public function test_label_returns_null_for_unknown_value(): void
    {
        $this->assertNull(OrderStatusEnum::label(99));
    }

    public function test_label_or_fail_throws_for_unknown_value(): void
    {
        $this->expectException(InvalidArgumentException::class);

        OrderStatusEnum::labelOrFail(99);
    }

    public function test_label_or_fail_returns_translation_for_known_value(): void
    {
        $this->app->setLocale('en');

        $this->assertSame('Paid', OrderStatusEnum::labelOrFail(2));
    }

    public function test_translations_follow_the_current_locale(): void
    {
        $this->app->setLocale('en');
        $this->assertSame('Paid', OrderStatusEnum::label(2));

        $this->app->setLocale('zh_CN');
        $this->assertSame('已支付', OrderStatusEnum::label(2));
    }

    public function test_translation_key_uses_configured_group(): void
    {
        $this->assertSame('enums/order_status.paid', OrderStatusEnum::translationKey('PAID'));

        config(['api.enum.translation_group' => 'enums_custom']);

        $this->assertSame('enums_custom/order_status.paid', OrderStatusEnum::translationKey('PAID'));
    }

    public function test_group_defaults_to_enums(): void
    {
        $this->assertSame('enums', OrderStatusEnum::group());
    }

    public function test_mixing_value_types_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MixedTypeTestEnum::values();
    }

    public function test_duplicate_values_throw(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DuplicateValueTestEnum::values();
    }

    public function test_class_without_enum_suffix_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        NoSuffixTest::prefix();
    }

    public function test_string_enum_values_are_supported(): void
    {
        $this->assertSame('string', CodeEnum::valueType());
        $this->assertSame(['active', 'disabled'], CodeEnum::values());
    }

    public function test_string_enum_options_and_label(): void
    {
        $this->app->setLocale('en');

        $this->assertSame([
            'active' => 'Active',
            'disabled' => 'Disabled',
        ], CodeEnum::options());

        $this->assertSame('Active', CodeEnum::label('active'));
        $this->assertNull(CodeEnum::label('unknown'));
    }

    public function test_string_enum_rejects_wrong_typed_value(): void
    {
        $this->assertFalse(CodeEnum::has(1));
        $this->assertNull(CodeEnum::label(1));
        $this->assertNull(CodeEnum::keyOf(1));
    }

    public function test_string_enum_key_and_value_lookup(): void
    {
        $this->assertSame('ACTIVE', CodeEnum::keyOf('active'));
        $this->assertSame('active', CodeEnum::valueOf('ACTIVE'));
    }

    public function test_int_enum_rejects_string_value(): void
    {
        $this->assertFalse(OrderStatusEnum::has('1'));
        $this->assertNull(OrderStatusEnum::label('1'));
    }

    public function test_to_select_options_returns_value_label_entries(): void
    {
        $this->app->setLocale('en');

        $this->assertSame([
            ['value' => 1, 'label' => 'Pending'],
            ['value' => 2, 'label' => 'Paid'],
            ['value' => 3, 'label' => 'Shipped'],
            ['value' => 4, 'label' => 'Cancelled'],
        ], OrderStatusEnum::toSelectOptions());
    }

    public function test_to_select_options_supports_string_enums(): void
    {
        $this->app->setLocale('en');

        $this->assertSame([
            ['value' => 'active', 'label' => 'Active'],
            ['value' => 'disabled', 'label' => 'Disabled'],
        ], CodeEnum::toSelectOptions());
    }

    public function test_to_select_options_accepts_custom_field_names(): void
    {
        $this->app->setLocale('en');

        $this->assertSame([
            ['id' => 1, 'name' => 'Pending'],
            ['id' => 2, 'name' => 'Paid'],
            ['id' => 3, 'name' => 'Shipped'],
            ['id' => 4, 'name' => 'Cancelled'],
        ], OrderStatusEnum::toSelectOptions('id', 'name'));
    }

    public function test_to_select_options_falls_back_to_config(): void
    {
        $this->app->setLocale('en');

        config(['api.enum.select_options.value_key' => 'key']);
        config(['api.enum.select_options.label_key' => 'title']);

        $this->assertSame([
            ['key' => 1, 'title' => 'Pending'],
            ['key' => 2, 'title' => 'Paid'],
            ['key' => 3, 'title' => 'Shipped'],
            ['key' => 4, 'title' => 'Cancelled'],
        ], OrderStatusEnum::toSelectOptions());
    }

    public function test_to_select_options_call_argument_overrides_config(): void
    {
        $this->app->setLocale('en');

        config(['api.enum.select_options.value_key' => 'key']);
        config(['api.enum.select_options.label_key' => 'title']);

        $this->assertSame([
            ['value' => 1, 'label' => 'Pending'],
            ['value' => 2, 'label' => 'Paid'],
            ['value' => 3, 'label' => 'Shipped'],
            ['value' => 4, 'label' => 'Cancelled'],
        ], OrderStatusEnum::toSelectOptions('value', 'label'));
    }

    public function test_to_select_options_rejects_identical_keys(): void
    {
        $this->expectException(InvalidArgumentException::class);

        OrderStatusEnum::toSelectOptions('same', 'same');
    }

    public function test_value_by_label_resolves_value_from_translation(): void
    {
        $this->app->setLocale('en');

        $this->assertSame(2, OrderStatusEnum::valueByLabel('Paid'));
        $this->assertSame('active', CodeEnum::valueByLabel('Active'));
    }

    public function test_value_by_label_returns_null_for_unknown_label(): void
    {
        $this->app->setLocale('en');

        $this->assertNull(OrderStatusEnum::valueByLabel('Nonexistent'));
    }

    public function test_value_by_label_respects_explicit_locale(): void
    {
        $this->app->setLocale('en');

        // `已支付` only exists in zh_CN, so it resolves when the locale is
        // passed explicitly even though the app locale is `en`.
        $this->assertSame(2, OrderStatusEnum::valueByLabel('已支付', 'zh_CN'));
        $this->assertNull(OrderStatusEnum::valueByLabel('已支付', 'en'));
    }

    public function test_value_by_label_lenient_matching_ignores_case(): void
    {
        $this->app->setLocale('en');

        $this->assertSame(2, OrderStatusEnum::valueByLabel('paid', null, false));
        $this->assertSame(2, OrderStatusEnum::valueByLabel('PAID', null, false));
    }

    public function test_value_by_label_lenient_matching_trims_whitespace(): void
    {
        $this->app->setLocale('en');

        $this->assertSame(2, OrderStatusEnum::valueByLabel('  Paid  ', null, false));
        $this->assertSame(2, OrderStatusEnum::valueByLabel("Paid\n", null, false));
    }

    public function test_value_by_label_strict_matching_is_case_sensitive(): void
    {
        $this->app->setLocale('en');

        $this->assertNull(OrderStatusEnum::valueByLabel('paid'));
        $this->assertNull(OrderStatusEnum::valueByLabel(' Paid '));
    }
}

final class OrderStatusEnum extends AbstractEnum
{
    final public const PENDING = 1;
    final public const PAID = 2;
    final public const SHIPPED = 3;
    final public const CANCELLED = 4;
}

final class CodeEnum extends AbstractEnum
{
    protected const VALUE_TYPE = 'string';

    final public const ACTIVE = 'active';
    final public const DISABLED = 'disabled';
}

final class OrderStatusTestEnum extends AbstractEnum
{
    final public const PENDING = 1;
    final public const PAID = 2;
}

final class StatusTestEnum extends AbstractEnum
{
    final public const ACTIVE = 1;
}

final class PaymentStatusTestEnum extends AbstractEnum
{
    final public const PAID = 1;
}

final class MixedTypeTestEnum extends AbstractEnum
{
    final public const INT_VALUE = 1;
    final public const STRING_VALUE = 'two';
}

final class DuplicateValueTestEnum extends AbstractEnum
{
    final public const FIRST = 1;
    final public const SECOND = 1;
}

class NoSuffixTest extends AbstractEnum
{
    public const VALUE = 1;
}
