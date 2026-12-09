<?php

declare(strict_types=1);

namespace App\Application\Candy\CandyInfo;

use App\Domain\Candy\Model\MegaBonus;
use App\Domain\Pokemon\Model\SpeciesMatch;

final readonly class CandyInfoResult
{
    /**
     * @param non-empty-list<CatchOutcome>    $catches
     * @param non-empty-list<MegaBonus>       $megaBonuses
     * @param non-empty-list<TransferOutcome> $transfers
     * @param non-empty-list<TradeOutcome>    $trades
     */
    public function __construct(
        public array $catches,
        public array $megaBonuses,
        public int $guaranteed,
        public array $transfers,
        public array $trades,
        public ?SpeciesMatch $species = null,
        public ?InHand $inHand = null,
    ) {}
}
