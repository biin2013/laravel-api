<?php

namespace Biin2013\LaravelApi\Concerns;

use DateTimeInterface;

/**
 * Serializes model date attributes using the model's date format.
 *
 * Overrides Eloquent's {@see \Illuminate\Database\Eloquent\Concerns\HasAttributes::serializeDate()}
 * hook and delegates formatting to the model's
 * {@see \Illuminate\Database\Eloquent\Concerns\HasAttributes::getDateFormat()},
 * which defaults to `Y-m-d H:i:s` and honours a custom `$dateFormat` on the model.
 */
trait UseDataTimeFormatter
{
    /**
     * Format a date attribute for array/JSON serialization.
     */
    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format($this->getDateFormat());
    }
}
