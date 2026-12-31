<?php

namespace Biin2013\LaravelApi\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Resolves the request locale and applies it via App::setLocale().
 *
 * Because every envelope message is translated through MessageTranslator,
 * which reads app()->getLocale(), setting the locale here makes all response
 * messages — success, business errors, authentication failures, 404s, etc. —
 * follow the language the client asked for, without any controller changes.
 *
 * Locale selection, in priority order (highest first):
 *
 *   1. an explicit request value: `?lang=` or the `X-Locale` header, when
 *      `api.localization.source` is `param` / `header` respectively, or a
 *      mixed mode that also consults them before the Accept-Language header;
 *   2. the `Accept-Language` header (Laravel already parses it into a q-value
 *      sorted list via Request::getLanguages());
 *   3. the configured `app.locale` (left untouched).
 *
 * Only locales listed in `api.localization.supported_locales` are accepted;
 * hyphen/underscore variants are normalised (`zh-CN` <-> `zh_CN`). An unknown
 * or unsupported locale is ignored silently — the default locale is kept and
 * no exception is thrown, so a bad client hint can never break the API.
 *
 * The locale is restored on terminate, so long-running workers (Swoole,
 * RoadRunner, Octane) never leak one request's client locale into the next.
 */
class SetLocale
{
    /**
     * The locale active before this middleware switched it, restored on
     * terminate. Only meaningful when `$switched` is true.
     */
    protected ?string $previousLocale = null;

    /**
     * Whether this request actually changed the locale. Reset on every handle
     * so a long-running worker never leaks state from a prior request.
     */
    protected bool $switched = false;

    public function handle(Request $request, Closure $next): mixed
    {
        // Reset per-request state first: a long-running worker reuses this
        // instance across requests, so stale flags must not leak through.
        $this->previousLocale = null;
        $this->switched = false;

        if (! config('api.localization.negotiate', true)) {
            return $next($request);
        }

        if ($locale = $this->resolve($request)) {
            $this->previousLocale = $this->app()->getLocale();
            $this->app()->setLocale($locale);
            $this->switched = true;
        }

        return $next($request);
    }

    /**
     * Restore the locale that was active before this request, so a
     * long-running worker (Swoole / RoadRunner / Octane) starts the next
     * request with the application default rather than a client-supplied one.
     */
    public function terminate(Request $request, mixed $response): void
    {
        if ($this->switched && $this->previousLocale !== null) {
            $this->app()->setLocale($this->previousLocale);
        }

        $this->previousLocale = null;
        $this->switched = false;
    }

    /**
     * Resolve the request locale, or null when none is supported.
     */
    protected function resolve(Request $request): ?string
    {
        $supported = $this->normalizeList(
            (array) config('api.localization.supported_locales', [])
        );

        if ($supported === []) {
            return null;
        }

        foreach ($this->candidates($request) as $candidate) {
            $locale = $this->match($candidate, $supported);
            if ($locale !== null) {
                return $locale;
            }
        }

        return null;
    }

    /**
     * The ordered list of locale hints carried by the request.
     *
     * @return list<string>
     */
    protected function candidates(Request $request): array
    {
        $source = (string) config('api.localization.source', 'accept');

        $explicit = $this->explicit($request, $source);

        // `accept` resolves the Accept-Language header only. `param` / `header`
        // resolve the explicit value only. `mixed` consults the explicit value
        // first, then falls back to the header.
        $useHeader = ! in_array($source, ['param', 'header'], true);

        $header = $useHeader ? $request->getLanguages() : [];

        if ($explicit !== null) {
            array_unshift($header, $explicit);
        }

        return $header;
    }

    /**
     * The explicitly requested locale, when the configured source names one.
     */
    protected function explicit(Request $request, string $source): ?string
    {
        $value = match ($source) {
            'param' => $request->query((string) config('api.localization.param', 'lang')),
            'header' => $request->header((string) config('api.localization.header', 'X-Locale')),
            // A mixed source reads both explicit channels: the query parameter
            // first, then the header, before Accept-Language.
            'mixed' => $request->query((string) config('api.localization.param', 'lang'))
                ?? $request->header((string) config('api.localization.header', 'X-Locale')),
            default => null,
        };

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Match a candidate hint against the supported set, normalising variants.
     *
     * @param array<string, string> $supported
     */
    protected function match(string $candidate, array $supported): ?string
    {
        $candidate = $this->normalize($candidate);
        if ($candidate === null) {
            return null;
        }

        // Accept-Language values may carry a region or be case-mixed; try the
        // full value first, then the bare language prefix (e.g. `zh` from
        // `zh-CN`), so `zh-CN,zh;q=0.9` resolves against a `zh_CN` entry.
        $keys = array_filter(array_unique([$candidate, $this->language($candidate)]));

        foreach ($keys as $key) {
            if (isset($supported[$key])) {
                return $supported[$key];
            }
        }

        return null;
    }

    /**
     * Normalise a locale string to a canonical underscore form, or null.
     */
    protected function normalize(string $locale): ?string
    {
        $locale = trim(str_replace('-', '_', $locale));
        if ($locale === '') {
            return null;
        }

        // Keep the language part lowercase and the region part uppercase, so
        // `zh_cn`, `ZH-CN` and `zh_CN` all map to `zh_CN`.
        if (str_contains($locale, '_')) {
            [$lang, $region] = explode('_', $locale, 2);
            return strtolower($lang) . '_' . strtoupper($region);
        }

        return strtolower($locale);
    }

    /**
     * The bare language prefix of a normalised locale (e.g. `zh` from `zh_CN`).
     */
    protected function language(string $normalized): string
    {
        return str_contains($normalized, '_')
            ? explode('_', $normalized, 2)[0]
            : $normalized;
    }

    /**
     * Build a lookup map keyed by the normalised form, preserving the value.
     *
     * @param  list<string>  $locales
     * @return array<string, string>
     */
    protected function normalizeList(array $locales): array
    {
        $map = [];
        foreach ($locales as $locale) {
            $key = $this->normalize($locale);
            if ($key !== null) {
                $map[$key] = $locale;
            }
        }

        return $map;
    }

    protected function app(): \Illuminate\Contracts\Foundation\Application
    {
        return app();
    }
}
