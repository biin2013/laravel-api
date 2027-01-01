<?php

namespace Biin2013\LaravelApi\Concerns;

/**
 * Derives administrator status from the configured admin username.
 *
 * No database column is required: because `username` is unique on the users
 * table, a user is an administrator exactly when its username matches
 * `config('api.admin.username')`. The comparison is exact (case-sensitive)
 * and only trims the configured value, so a case variant registered by
 * another user can never be treated as the administrator.
 *
 * Attach the trait to the host application's User model:
 *
 *     class User extends Authenticatable
 *     {
 *         use HasApiTokens, UseAdmin;
 *     }
 */
trait UseAdmin
{
    /**
     * Whether this user is the configured system administrator.
     */
    public function isAdmin(): bool
    {
        $admin = config('api.admin.username');
        $admin = is_string($admin) ? trim($admin) : '';

        return $admin !== '' && ($this->username ?? null) === $admin;
    }
}
