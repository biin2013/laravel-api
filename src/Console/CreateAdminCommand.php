<?php

namespace Biin2013\LaravelApi\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/**
 * Creates the system administrator or resets its password.
 *
 * The username comes from `api.admin.username` (default `admin`) and the user
 * model from `auth.providers.users.model`. No administrator flag is stored: a
 * user is an administrator when its unique `username` matches
 * `api.admin.username` (see the UseAdmin trait).
 *
 * Every run generates a fresh random 8-character password (letters and digits)
 * and prints it to the console. If the configured username already exists, its
 * password is updated directly; otherwise the account is created.
 */
class CreateAdminCommand extends Command
{
    protected $signature = 'api:admin:create';

    protected $description = 'Create the default system administrator or reset its password from config';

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

        try {
            /** @var Model|null $user */
            $user = $modelClass::query()->where('username', $username)->first();

            if ($user === null) {
                $this->createAdmin($modelClass, $username, $password);
                $this->info(sprintf('Administrator [%s] created.', $username));
            } else {
                $this->assignPassword($user, $password);
                $user->save();

                $this->info(sprintf('Password updated for administrator [%s].', $username));
            }
        } catch (Throwable $e) {
            $this->error(sprintf('Failed to create administrator [%s]: %s', $username, $e->getMessage()));

            return self::FAILURE;
        }

        // Print the plaintext password once; only the hash is persisted.
        $this->line(sprintf('Password: %s', $password));

        return self::SUCCESS;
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
