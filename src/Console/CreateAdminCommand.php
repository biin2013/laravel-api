<?php

namespace Biin2013\LaravelApi\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Creates (or verifies) the default system administrator from config.
 *
 * Credentials come from `api.admin.username` / `api.admin.password` (default
 * `admin` / `515028`), the user model is taken from
 * `auth.providers.users.model`. No administrator flag is stored: a user is an
 * administrator when its unique `username` matches `api.admin.username` (see
 * the UseAdmin trait), so the command only ensures the configured account
 * exists with the configured password.
 *
 * Existing usernames are treated carefully. Because administrator status is
 * derived from the username, silently skipping a mismatching account could
 * hand administrator rights to whoever registered that username first. When
 * the password does not match (or the account is soft-deleted), the command
 * fails unless `--force` is given, which resets the password (and restores a
 * soft-deleted account).
 */
class CreateAdminCommand extends Command
{
    /**
     * Default password shipped in config/api.php; used to warn when it is in use.
     */
    private const DEFAULT_PASSWORD = '515028';

    protected $signature = 'api:admin:create
                            {--force : Reset the password (and restore, if soft-deleted) when the username already exists}';

    protected $description = 'Create or verify the default system administrator from config';

    public function handle(): int
    {
        $username = trim((string) config('api.admin.username', ''));
        $password = (string) config('api.admin.password', '');

        if ($username === '') {
            $this->error('Admin username is not configured (api.admin.username).');

            return self::FAILURE;
        }

        if (trim($password) === '') {
            $this->error('Admin password is not configured (api.admin.password).');

            return self::FAILURE;
        }

        $modelClass = ltrim((string) config('auth.providers.users.model', ''), '\\');

        if ($modelClass === '' || !class_exists($modelClass) || !is_subclass_of($modelClass, Model::class)) {
            $this->error(sprintf(
                'User model [%s] is not configured or is not an Eloquent model (auth.providers.users.model).',
                $modelClass === '' ? 'null' : $modelClass
            ));

            return self::FAILURE;
        }

        /** @var class-string<Model> $modelClass */
        $force = (bool) $this->option('force');

        try {
            $query = $modelClass::query();

            if (in_array(SoftDeletes::class, class_uses_recursive($modelClass), true)) {
                $query->withoutGlobalScope(SoftDeletingScope::class);
            }

            /** @var Model|null $user */
            $user = $query->where('username', $username)->first();

            if ($user === null) {
                $this->createAdmin($modelClass, $username, $password);
                $this->warnIfDefaultPassword($password);

                return self::SUCCESS;
            }

            if ($this->isTrashed($user)) {
                if (!$force) {
                    $this->error(sprintf(
                        'User [%s] exists but is soft-deleted. Use --force to restore it and reset the password.',
                        $username
                    ));

                    return self::FAILURE;
                }

                if (method_exists($user, 'restore')) {
                    $user->restore();
                }

                $this->assignPassword($user, $password);
                $user->save();

                $this->info(sprintf('Administrator [%s] restored and password reset.', $username));
                $this->warnIfDefaultPassword($password);

                return self::SUCCESS;
            }

            if ($this->passwordMatches($user, $password)) {
                $this->info(sprintf(
                    'Administrator [%s] already exists and the configured password matches; nothing to do.',
                    $username
                ));

                return self::SUCCESS;
            }

            if (!$force) {
                $this->error(sprintf(
                    'User [%s] already exists but its password does not match api.admin.password. Use --force to reset the password.',
                    $username
                ));

                return self::FAILURE;
            }

            $this->assignPassword($user, $password);
            $user->save();

            $this->info(sprintf('Password reset for administrator [%s].', $username));
            $this->warnIfDefaultPassword($password);

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error(sprintf('Failed to create administrator [%s]: %s', $username, $e->getMessage()));

            return self::FAILURE;
        }
    }

    /**
     * @param class-string<Model> $modelClass
     */
    protected function createAdmin(string $modelClass, string $username, string $password): void
    {
        $name = trim((string) config('api.admin.name', ''));
        $email = trim((string) config('api.admin.email', ''));

        $user = new $modelClass();
        $this->assignPassword($user, $password);

        $user->forceFill([
            'username' => $username,
            'name' => $name === '' ? 'Administrator' : $name,
            'email' => $email,
        ])->save();

        $this->info(sprintf('Administrator [%s] created.', $username));
    }

    /**
     * Assign the password, letting a `hashed` cast hash it when present.
     */
    protected function assignPassword(Model $user, string $password): void
    {
        $user->forceFill([
            'password' => $user->hasCast('password', 'hashed') ? $password : Hash::make($password),
        ]);
    }

    protected function passwordMatches(Model $user, string $password): bool
    {
        $hashed = $user->getAttribute('password');

        return is_string($hashed) && $hashed !== '' && Hash::check($password, $hashed);
    }

    protected function isTrashed(Model $user): bool
    {
        return method_exists($user, 'trashed') && (bool) $user->trashed();
    }

    protected function warnIfDefaultPassword(string $password): void
    {
        if ($password === self::DEFAULT_PASSWORD) {
            $this->warn('The default admin password is in use. Set API_ADMIN_PASSWORD in .env, then re-run with --force.');
        }
    }
}
