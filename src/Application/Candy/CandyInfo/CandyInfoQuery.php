<?php

declare(strict_types=1);

namespace App\Application\Candy\CandyInfo;

use App\Domain\Pokemon\Model\IvPattern;
use App\Domain\Pvp\Model\Cp;

final readonly class CandyInfoQuery
{
    public function __construct(
        public ?string $pokemon = null,
        public ?IvPattern $iv = null,
        public ?Cp $cp = null,
    ) {}
}
