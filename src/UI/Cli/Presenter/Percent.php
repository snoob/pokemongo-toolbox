<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

final class Percent
{
    public static function format(float $percent): string
    {
        return \sprintf('%s %%', rtrim(rtrim(number_format(min(100.0, $percent), 1, '.', ''), '0'), '.'));
    }
}
