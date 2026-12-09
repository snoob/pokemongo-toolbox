<?php

declare(strict_types=1);

namespace App\Application\Candy\CandyInfo;

use App\Domain\Candy\Model\LevelBand;
use App\Domain\Candy\Model\MegaBonus;
use App\Domain\Candy\Model\TradeDistance;
use App\Domain\Candy\Port\CatchCandyTable;
use App\Domain\Candy\Service\CatchCandyXl;
use App\Domain\Candy\Service\LevelCp;
use App\Domain\Candy\Service\MegaCandyXl;
use App\Domain\Candy\Service\TradeCandyXl;
use App\Domain\Candy\Service\TradeOrTransfer;
use App\Domain\Candy\Service\TransferCandyXl;
use App\Domain\Pokemon\Exception\AmbiguousSpecies;
use App\Domain\Pokemon\Exception\SpeciesNotFound;
use App\Domain\Pokemon\Model\BaseStats;
use App\Domain\Pokemon\Service\SpeciesResolver;
use App\Domain\Pvp\Exception\IvMismatch;
use App\Domain\Pvp\Model\PokemonLevel;
use App\Domain\Pvp\Service\IvDeducer;

final readonly class CandyInfoHandler
{
    public function __construct(
        private CatchCandyXl $catches,
        private MegaCandyXl $megas,
        private CatchCandyTable $guarantees,
        private TransferCandyXl $transfers,
        private TradeCandyXl $trades,
        private TradeOrTransfer $switch,
        private LevelCp $cp,
        private SpeciesResolver $resolver,
        private IvDeducer $deducer,
    ) {}

    /**
     * @throws SpeciesNotFound
     * @throws AmbiguousSpecies
     * @throws IvMismatch
     */
    public function __invoke(CandyInfoQuery $query): CandyInfoResult
    {
        $species = null === $query->pokemon ? null : $this->resolver->resolve($query->pokemon);
        $stats = $species?->species->baseStats;
        $guaranteed = null === $species ? 0 : $this->guarantees->guaranteedXlFor($species->species->dex);
        $bonuses = $this->megas->bonuses();
        $inHand = null === $species ? null : $this->inHand($query, $species->species->baseStats);

        return new CandyInfoResult(
            array_map(fn(LevelBand $band): CatchOutcome => $this->catch(
                $band,
                $bonuses,
                $stats,
            ), $this->catches->bands()),
            $bonuses,
            $guaranteed,
            array_map(
                fn(LevelBand $band): TransferOutcome => new TransferOutcome(
                    $band,
                    null === $stats ? null : $this->cp->range($stats, $band),
                ),
                $this->transfers->bands(),
            ),
            array_map(fn(TradeDistance $distance): TradeOutcome => $this->trade(
                $distance,
                $stats,
                $inHand,
            ), $this->trades->distances()),
            $species,
            $inHand,
        );
    }

    /**
     * @param list<MegaBonus> $bonuses
     */
    private function catch(LevelBand $band, array $bonuses, ?BaseStats $stats): CatchOutcome
    {
        return new CatchOutcome(
            $band,
            $this->catches->rollPercent($band),
            array_map(fn(MegaBonus $bonus): float => $this->catches->rollPercent($band, $bonus->percent), $bonuses),
            null === $stats ? null : $this->cp->range($stats, $band),
        );
    }

    private function trade(TradeDistance $distance, ?BaseStats $stats, ?InHand $inHand): TradeOutcome
    {
        $from = $this->switch->transferFrom($distance);

        return new TradeOutcome(
            $distance,
            $from,
            null === $stats || null === $from ? null : $this->cp->switchAt($stats, $from),
            null === $inHand ? null : $this->switch->better($distance, $inHand->transfer),
        );
    }

    /**
     * @throws IvMismatch
     */
    private function inHand(CandyInfoQuery $query, BaseStats $stats): ?InHand
    {
        if (null === $query->iv || null === $query->cp) {
            return null;
        }

        $deduction = $this->deducer->deduce($stats, $query->iv, $query->cp, PokemonLevel::bestBuddyCap());
        $level = $deduction->levels[0];

        return new InHand($deduction, $level, $this->transfers->bandAt($level));
    }
}
