<?php

namespace Biin2013\LaravelApi\Models;

use Biin2013\LaravelApi\Concerns\UseDataTimeFormatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Traits\Macroable;

/**
 * Base Eloquent model for API business models.
 *
 * Declares the package's baseline convention (mass assignment is open by
 * default) and supports runtime extension through Macroable: modules can add
 * methods to every ApiModel subclass without editing those classes or adding
 * a trait to each one:
 *
 *     ApiModel::macro('isPaid', function (): bool {
 *         return $this->paid_at !== null;
 *     });
 *
 * Eloquent's own dynamic calls (query forwarding, relations, scopes) are
 * preserved: ApiModel checks its macros first and only then falls through to
 * parent::__call() / parent::__callStatic().
 */
abstract class ApiModel extends Model
{
    use Macroable {
        __call as macroCall;
        __callStatic as staticMacroCall;
    }
    use UseDataTimeFormatter;

    /**
     * @var list<string>
     */
    protected $guarded = [];

    /**
     * Resolve instance macros before Eloquent's query/relation forwarding.
     *
     * @param  string  $method
     * @param  array<int, mixed>  $parameters
     * @return mixed
     */
    public function __call($method, $parameters)
    {
        if (static::hasMacro($method)) {
            return $this->macroCall($method, $parameters);
        }

        return parent::__call($method, $parameters);
    }

    /**
     * Resolve static macros before Eloquent's scope/instance forwarding.
     *
     * @param  string  $method
     * @param  array<int, mixed>  $parameters
     * @return mixed
     */
    public static function __callStatic($method, $parameters)
    {
        if (static::hasMacro($method)) {
            return static::staticMacroCall($method, $parameters);
        }

        return parent::__callStatic($method, $parameters);
    }
}
