<?php

namespace Biin2013\LaravelApi\Contracts;

/**
 * Optional interface for modules that contribute login methods.
 *
 * ModuleManager automatically registers every declared method when the module
 * is registered, so a business module can add new login methods or switch an
 * existing one without touching the core package.
 */
interface LoginMethodProviderInterface
{
    /**
     * Login methods keyed by method name; values may be instances or class
     * names implementing LoginMethodInterface.
     *
     * @return array<string, LoginMethodInterface|class-string<LoginMethodInterface>>
     */
    public function loginMethods(): array;
}
