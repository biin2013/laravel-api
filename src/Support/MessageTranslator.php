<?php

namespace Biin2013\LaravelApi\Support;

use Illuminate\Translation\Translator;

/**
 * Resolves API message definitions through Laravel's translator.
 *
 * A definition may be:
 *  - a translation key (e.g. `api::errors.403`), resolved with the current
 *    application locale and Laravel's fallback locale;
 *  - an array of locale => message pairs, resolved with the same locales;
 *  - a plain string, returned as-is (keeps existing configuration working).
 */
class MessageTranslator
{
    public function __construct(
        protected Translator $translator,
    ) {
    }

    /**
     * @param string|array<string, mixed>|null $message
     */
    public function translate(string|array|null $message, ?string $locale = null): string
    {
        if ($message === null) {
            return '';
        }

        if (is_array($message)) {
            return $this->fromLocales($message, $locale);
        }

        return $this->fromKey($message, $locale);
    }

    /**
     * Whether a translation key resolves to a real line in any supported locale.
     */
    public function has(string $key, ?string $locale = null): bool
    {
        if (!config('api.localization.enabled', true)) {
            return false;
        }

        foreach ($this->localeCandidates($locale, false) as $candidate) {
            if ($this->translator->hasForLocale($key, $candidate)) {
                return true;
            }
        }

        $current = $locale ?? app()->getLocale();

        return $this->translator->has($key, $current);
    }

    /**
     * @param  array<string, mixed>  $messages
     */
    protected function fromLocales(array $messages, ?string $locale): string
    {
        foreach ($this->localeCandidates($locale) as $candidate) {
            if (isset($messages[$candidate]) && is_scalar($messages[$candidate])) {
                return (string) $messages[$candidate];
            }
        }

        if (isset($messages['default']) && is_scalar($messages['default'])) {
            return (string) $messages['default'];
        }

        foreach ($messages as $value) {
            if (is_scalar($value)) {
                return (string) $value;
            }
        }

        return '';
    }

    protected function fromKey(string $key, ?string $locale): string
    {
        if (!config('api.localization.enabled', true)) {
            return $key;
        }

        // Prefer an exact locale (including `zh-CN` / `zh_CN` variants) over
        // Laravel's fallback, so a package translation wins over `en`.
        foreach ($this->localeCandidates($locale, false) as $candidate) {
            if ($this->translator->hasForLocale($key, $candidate)) {
                return (string) $this->translator->get($key, [], $candidate, false);
            }
        }

        $current = $locale ?? app()->getLocale();
        if ($this->translator->has($key, $current)) {
            return (string) $this->translator->get($key, [], $current);
        }

        // An ordinary message (not a registered translation key) is returned
        // verbatim, so plain-string configurations keep their old behaviour.
        return $key;
    }

    /**
     * @return list<string>
     */
    protected function localeCandidates(?string $locale, bool $includeFallback = true): array
    {
        $locale ??= app()->getLocale();
        $locales = [$locale];

        if ($includeFallback) {
            $locales[] = app()->getFallbackLocale();
        }

        $candidates = [];
        foreach ($locales as $item) {
            $candidates[] = $item;
            if (str_contains($item, '-')) {
                $candidates[] = str_replace('-', '_', $item);
            }
            if (str_contains($item, '_')) {
                $candidates[] = str_replace('_', '-', $item);
            }
        }

        return array_values(array_unique(array_filter($candidates)));
    }
}
