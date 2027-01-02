<?php

namespace Biin2013\LaravelApi\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/**
 * Creates the system administrator or updates its password.
 *
 * The username comes from `api.admin.username` (default `admin`) and the user
 * model from `auth.providers.users.model`. No administrator flag is stored: a
 * user is an administrator when its unique `username` matches
 * `api.admin.username` (see the UseAdmin trait).
 *
 * Without `-p`, the command creates the account when it does not exist and
 * fails when the username is already taken (including soft-deleted accounts).
 * With `-p`, it resets the password of an existing account; when the account
 * has been soft-deleted, the password is still updated and the command reports
 * that the user has been deleted.
 *
 * Every run generates a fresh random 8-character password (letters and digits)
 * and prints it to the console only when it is persisted.
 */
class UserAdminCommand extends Command
{
    protected $signature = 'api:user-admin
                            {--p|update-password : Update the password of an existing administrator}';

    protected $description = 'Create the system administrator or update its password from config';

    public function handle(): int
    {
        $username = trim((string) config('api.admin.username', ''));

        if ($username === '') {
            $this->error('Admin username is not configured (api.admin.username).');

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
        $password = Str::password(8, symbols: false);
        $updatePassword = (bool) $this->option('update-password');

        try {
            $user = $this->findUser($modelClass, $username);

            if ($updatePassword) {
                if ($user === null) {
                    $this->error(sprintf('User [%s] does not exist.', $username));

                    return self::FAILURE;
                }

                $this->assignPassword($user, $password);
                $user->save();

                if ($this->isTrashed($user)) {
                    $this->warn(sprintf(
                        'Password updated successfully, but the user [%s] has been deleted.',
                        $username
                    ));
                } else {
                    $this->info(sprintf('Password updated for administrator [%s].', $username));
                }
            } else {
                if ($user !== null) {
                    $this->error($this->isTrashed($user)
                        ? sprintf(
                            'User [%s] already exists but has been deleted. Use -p to update its password.',
                            $username
                        )
                        : sprintf(
                            'User [%s] already exists. Use -p to update its password.',
                            $username
                        ));

                    return self::FAILURE;
                }

                $this->createAdmin($modelClass, $username, $password);
                $this->info(sprintf('Administrator [%s] created.', $username));
            }
        } catch (Throwable $e) {
            $this->error(sprintf('Failed to process administrator [%s]: %s', $username, $e->getMessage()));

            return self::FAILURE;
        }

        // Print the plaintext password once; only the hash is persisted.
        $this->line(sprintf('Password: %s', $password));

        return self::SUCCESS;
    }

    /**
     * Look up the account by username, including soft-deleted records.
     *
     * @param class-string<Model> $modelClass
     */
    protected function findUser(string $modelClass, string $username): ?Model
    {
        $query = $modelClass::query();

        if (in_array(SoftDeletes::class, class_uses_recursive($modelClass), true)) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        /** @var Model|null $user */
        $user = $query->where('username', $username)->first();

        return $user;
    }

    protected function isTrashed(Model $user): bool
    {
        return method_exists($user, 'trashed') && (bool) $user->trashed();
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
}
