<?php

namespace Biin2013\LaravelApi\Support;

use Illuminate\Support\Str;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionClassConstant;

/**
 * Base class for value constants (statuses, types, ...) with localization.
 *
 * A subclass declares only its constants, nothing else:
 *
 * ```php
 * final class StatusEnum extends AbstractEnum
 * {
 *     final public const PENDING  = 1;
 *     final public const ACTIVE   = 2;
 *     final public const DISABLED = 3;
 * }
 * ```
 *
 * The translation group is derived automatically from the class name (the
 * `Enum` suffix is stripped and the remainder snake_cased, so `StatusEnum`
 * maps to `status`). Each constant's translation key is built as:
 *
 *      {group}/{prefix}.{constant_name_lowercased}
 *
 * where `{group}` comes from `config('api.enum.translation_group', 'enums')`.
 * The matching language file lives at `lang/{locale}/{group}/{prefix}.php` and
 * returns a flat `name => text` array, e.g. `lang/en/enums/status.php`:
 *
 * ```php
 * return ['pending' => 'Pending', 'active' => 'Active', 'disabled' => 'Disabled'];
 * ```
 *
 * Translations resolve through Laravel's translator using the current
 * application locale (set at runtime via App::setLocale(), e.g. by the
 * SetLocale middleware). Results are cached per subclass and locale.
 *
 * ## Value type
 *
 * Every constant in an enum shares one type. By default the values are integers
 * (`VALUE_TYPE = 'integer'`); a subclass may declare string values by
 * overriding the constant:
 *
 * ```php
 * final class CodeEnum extends AbstractEnum
 * {
 *     protected const VALUE_TYPE = 'string';
 *
 *     final public const ACTIVE   = 'active';
 *     final public const DISABLED = 'disabled';
 * }
 * ```
 *
 * Mixing types within one enum (e.g. an int and a string) is rejected at
 * runtime. Supported value types: `integer` and `string`.
 *
 * ## Translation namespace
 *
 * By default translations resolve through the `api` namespace (this package's
 * own language files). A module or extension package may register its own
 * namespace for every enum under its FQCN prefix, so subclasses still need no
 * per-class configuration:
 *
 * ```php
 * AbstractEnum::registerNamespace('order', 'Acme\\Order\\');
 * ```
 *
 * An enum class then resolves its namespace by exact FQCN prefix match (the
 * longest registered prefix wins), falling back to `api` when nothing matches.
 * The full translation key becomes `{namespace}::{group}/{prefix}.{lower_name}`.
 */
abstract class AbstractEnum
{
    /**
     * The default translation namespace used when no registered FQCN prefix
     * matches the enum subclass.
     */
    protected const DEFAULT_NAMESPACE = 'api';

    /**
     * The type every constant value must have. A subclass mixing in values of
     * another type (e.g. a string alongside ints) is rejected at runtime.
     *
     * Supported values are `integer` (default) and `string`. Subclasses that
     * hold string values override this constant.
     */
    protected const VALUE_TYPE = 'integer';

    /**
     * Registered translation-namespace mappings, ordered by FQCN prefix length
     * descending so the longest (most specific) prefix matches first.
     *
     * @var array<int, array{namespace: string, prefix: string}>
     */
    private static array $namespaceMap = [];

    /**
     * Per-class caches. Keyed by `{class}::{locale}` for locale-aware results
     * and `{class}` for locale-independent ones.
     *
     * @var array<string, mixed>
     */
    private static array $cache = [];

    /**
     * Every constant value, in declaration order.
     *
     * @return list<int|string>
     */
    public static function values(): array
    {
        return array_values(static::definitions());
    }

    /**
     * A `value => translation` map suitable for select/radio options.
     *
     * @return array<int|string, string>
     */
    public static function options(): array
    {
        $locale = app()->getLocale();
        $key = static::class . '::options::' . $locale;

        if (!array_key_exists($key, self::$cache)) {
            $options = [];

            foreach (static::definitions() as $name => $value) {
                $options[$value] = static::translate($name);
            }

            self::$cache[$key] = $options;
        }

        return self::$cache[$key];
    }

    /**
     * The translation for a single value, or null when the value is unknown.
     */
    public static function label(int|string $value): ?string
    {
        if (!static::has($value)) {
            return null;
        }

        $name = static::keyOf($value);

        return static::translate($name);
    }

    /**
     * The translation for a single value, throwing on unknown values.
     */
    public static function labelOrFail(int|string $value): string
    {
        $label = static::label($value);

        if ($label === null) {
            throw new InvalidArgumentException(
                sprintf('Unknown value [%s] for enum [%s].', $value, static::class)
            );
        }

        return $label;
    }

    /**
     * Whether the given value is a declared constant of this enum.
     */
    public static function has(int|string $value): bool
    {
        return in_array($value, static::values(), true);
    }

    /**
     * The constant name for a value (2 => 'ACTIVE'), or null when unknown.
     */
    public static function keyOf(int|string $value): ?string
    {
        $key = static::class . '::names';
        self::$cache[$key] ??= array_flip(static::definitions());

        return self::$cache[$key][$value] ?? null;
    }

    /**
     * The value for a constant name ('PENDING' => 1), or null when unknown.
     */
    public static function valueOf(string $name): int|string|null
    {
        return static::definitions()[$name] ?? null;
    }

    /**
     * A list of entries, in declaration order, suitable for front-end
     * select/radio components.
     *
     * Each entry is an associative array `[$valueKey => $value, $labelKey =>
     * $translation]`. The field names default to `value` / `label` and can be
     * overridden per call (e.g. `id`/`name`) or globally via the
     * `api.enum.select_options` config. Passing the same key for both fields is
     * rejected, since one would silently overwrite the other.
     *
     * @return list<array<string, int|string>>
     */
    public static function toSelectOptions(?string $valueKey = null, ?string $labelKey = null): array
    {
        $valueKey ??= (string) config('api.enum.select_options.value_key', 'value');
        $labelKey ??= (string) config('api.enum.select_options.label_key', 'label');

        if ($valueKey === $labelKey) {
            throw new InvalidArgumentException(sprintf(
                'Enum [%s] select-option keys must differ, [%s] given for both.',
                static::class,
                $valueKey,
            ));
        }

        return array_map(
            static fn (string $name, int|string $value): array => [
                $valueKey => $value,
                $labelKey => static::translate($name),
            ],
            array_keys(static::definitions()),
            array_values(static::definitions()),
        );
    }

    /**
     * The enum value whose translation matches the given label, or null when
     * no match is found. Useful for imports and reconciliation where only a
     * human-readable label is available.
     *
     * By default matching is exact and case-sensitive. Set `$strict` to false
     * for a lenient match that trims surrounding whitespace and ignores case
     * (handy for spreadsheet imports). An optional `$locale` restricts the
     * lookup to one language; when omitted the current application locale is
     * used.
     */
    public static function valueByLabel(string $label, ?string $locale = null, bool $strict = true): int|string|null
    {
        $needle = $strict ? $label : mb_strtolower(trim($label));

        foreach (static::definitions() as $name => $value) {
            $translation = static::translate($name, $locale);
            $haystack = $strict ? $translation : mb_strtolower(trim($translation));

            if ($haystack === $needle) {
                return $value;
            }
        }

        return null;
    }

    /**
     * The translation prefix derived from the subclass name.
     *
     * `StatusEnum` -> `status`, `OrderTypeEnum` -> `order_type`.
     */
    public static function prefix(): string
    {
        $key = static::class . '::prefix';
        self::$cache[$key] ??= self::derivePrefix();

        return self::$cache[$key];
    }

    /**
     * The translation group (language-file directory) from config.
     */
    public static function group(): string
    {
        return (string) config('api.enum.translation_group', 'enums');
    }

    /**
     * Register a translation namespace for every enum under an FQCN prefix.
     *
     * Modules and extension packages call this once in their ServiceProvider
     * (typically boot()), alongside `loadTranslationsFrom($path, $namespace)`.
     * Enum subclasses then need no per-class namespace declaration.
     *
     * Matching is an exact prefix on a namespace boundary: an enum class
     * matches when its FQCN equals the prefix or starts with `$prefix . '\\'`.
     * When several prefixes match, the longest one wins.
     */
    public static function registerNamespace(string $namespace, string $fqcnPrefix): void
    {
        $prefix = rtrim($fqcnPrefix, '\\');

        if ($namespace === '' || $prefix === '') {
            throw new InvalidArgumentException(
                'Translation namespace and FQCN prefix must not be empty.'
            );
        }

        self::$namespaceMap[] = [
            'namespace' => $namespace,
            'prefix' => $prefix,
        ];

        usort(
            self::$namespaceMap,
            static fn (array $a, array $b): int => strlen($b['prefix']) <=> strlen($a['prefix'])
        );
    }

    /**
     * Remove every registered translation-namespace mapping.
     *
     * Intended for tests and for rare cases where a module unregisters itself;
     * normal applications register once at boot and never clear.
     */
    public static function forgetNamespaceRegistrations(): void
    {
        self::$namespaceMap = [];
    }

    /**
     * The translation namespace for this subclass, resolved by exact FQCN
     * prefix match against registered mappings, falling back to the default.
     *
     * Not cached: the mapping may be extended at runtime (e.g. another module
     * registering after this enum first resolved), and the lookup is a trivial
     * scan of a small array.
     */
    public static function namespace(): string
    {
        return self::resolveNamespace();
    }

    /**
     * The resolved translation key for a constant name.
     *
     * The group (directory) and prefix (file) are separated by a slash, while
     * the constant name follows a dot, e.g. `enums/order_status.paid`. Laravel
     * maps the slash to the directory and the dot to the group's array key, so
     * the file lives at `lang/{locale}/enums/order_status.php`.
     */
    public static function translationKey(string $name): string
    {
        return static::group() . '/' . static::prefix() . '.' . strtolower($name);
    }

    /**
     * The namespaced translation key including the resolved namespace, e.g.
     * `order::enums/order_status.paid`.
     */
    public static function fullTranslationKey(string $name): string
    {
        return static::namespace() . '::' . static::translationKey($name);
    }

    /**
     * The `constant_name => value` map for this subclass, in declaration order.
     *
     * Only constants declared by the subclass itself are collected; inherited
     * ones (e.g. VALUE_TYPE) are excluded. Every value must share the type
     * returned by {@see valueType()}.
     *
     * @return array<string, int|string>
     */
    protected static function definitions(): array
    {
        $key = static::class . '::definitions';

        if (!array_key_exists($key, self::$cache)) {
            $reflection = new ReflectionClass(static::class);
            $definitions = [];

            foreach ($reflection->getReflectionConstants() as $constant) {
                if (!$constant->isPublic()) {
                    continue;
                }

                if (!self::declaredBySubclass($constant, $reflection)) {
                    continue;
                }

                $value = $constant->getValue();
                $type = gettype($value);

                if ($type !== static::valueType()) {
                    throw new InvalidArgumentException(sprintf(
                        'Enum constant [%s::%s] must be of type [%s], [%s] given.',
                        static::class,
                        $constant->getName(),
                        static::valueType(),
                        $type,
                    ));
                }

                if (in_array($value, $definitions, true)) {
                    throw new InvalidArgumentException(sprintf(
                        'Enum [%s] declares duplicate value [%s] for constant [%s].',
                        static::class,
                        $value,
                        $constant->getName(),
                    ));
                }

                $definitions[$constant->getName()] = $value;
            }

            self::$cache[$key] = $definitions;
        }

        return self::$cache[$key];
    }

    /**
     * The value type shared by every constant in this enum: `integer` or
     * `string`, as returned by PHP's gettype().
     */
    public static function valueType(): string
    {
        return static::VALUE_TYPE;
    }

    /**
     * Resolve the translated text for a constant name via the translator.
     *
     * When `$locale` is null the current application locale is used; otherwise
     * the given locale (and its hyphen/underscore variants) is resolved against
     * Laravel's translator.
     */
    protected static function translate(string $name, ?string $locale = null): string
    {
        $key = static::fullTranslationKey($name);

        if ($locale === null) {
            return (string) __($key);
        }

        $translator = app('translator');

        foreach ([$locale, str_replace('_', '-', $locale), str_replace('-', '_', $locale)] as $candidate) {
            if ($translator->hasForLocale($key, $candidate)) {
                return (string) $translator->get($key, [], $candidate, false);
            }
        }

        return (string) $translator->get($key, [], $locale);
    }

    /**
     * Resolve the translation namespace by exact FQCN prefix match.
     */
    private static function resolveNamespace(): string
    {
        foreach (self::$namespaceMap as $mapping) {
            $prefix = $mapping['prefix'];

            if (static::class === $prefix || str_starts_with(static::class, $prefix . '\\')) {
                return $mapping['namespace'];
            }
        }

        return static::DEFAULT_NAMESPACE;
    }

    /**
     * Whether a constant is declared by the concrete subclass (not inherited).
     */
    private static function declaredBySubclass(
        ReflectionClassConstant $constant,
        ReflectionClass $reflection,
    ): bool {
        return $constant->getDeclaringClass()->getName() === $reflection->getName();
    }

    /**
     * Derive the translation prefix from the subclass short name.
     */
    private static function derivePrefix(): string
    {
        $shortName = (new ReflectionClass(static::class))->getShortName();

        if (!str_ends_with($shortName, 'Enum')) {
            throw new InvalidArgumentException(sprintf(
                'Enum class [%s] must be named with an "Enum" suffix.',
                static::class,
            ));
        }

        $stem = substr($shortName, 0, -strlen('Enum'));

        return Str::snake($stem);
    }
}
