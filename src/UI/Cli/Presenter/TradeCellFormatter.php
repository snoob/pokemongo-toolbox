<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Candy\CandyInfo\TradeOutcome;
use App\Domain\Candy\Model\TradeDistance;

final readonly class TradeCellFormatter
{
    public function distance(TradeDistance $distance): string
    {
        if (null === $distance->toKm) {
            return \sprintf('%d km or more', $distance->fromKm);
        }

        return 0 === $distance->fromKm
            ? \sprintf('under %d km', $distance->toKm)
            : \sprintf('%d – %d km', $distance->fromKm, $distance->toKm);
    }

    public function odds(TradeDistance $distance): string
    {
        return Percent::format($distance->odds->percent());
    }

    public function switch(TradeOutcome $trade): string
    {
        return null === $trade->transferFrom ? 'always' : \sprintf('below level %s', $trade->transferFrom);
    }

    public function cp(TradeOutcome $trade): string
    {
        if (null === $trade->cp) {
            return 'any';
        }

        return \sprintf(
            'trade ≤ %s · transfer ≥ %d',
            null === $trade->cp->tradeAtMost ? '—' : (string) $trade->cp->tradeAtMost,
            $trade->cp->transferAtLeast,
        );
    }
}
