<?php

declare(strict_types=1);

namespace App\Domain\Candy\Model;

enum Better: string
{
    case Trade = 'trade';
    case Transfer = 'transfer';
    case Either = 'either';
}
