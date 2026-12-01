<?php

declare(strict_types=1);

namespace IBroStudio\DataObjects\Formatters;

use IBroStudio\DataObjects\Contracts\Formatter;
use Illuminate\Support\Str;

final class ByteFormatter implements Formatter
{
    public static function format(string $value): string
    {
        // byte-units formats with sprintf('%f'), which follows LC_NUMERIC and may emit a comma.
        $value = Str::of($value)->replace(',', '.')->value();
        $unit = Str::substr($value, -2);

        return Str::of($value)
            ->chopEnd($unit)
            ->rtrim('0')
            ->chopEnd('.')
            ->append($unit)
            ->value();
    }
}
