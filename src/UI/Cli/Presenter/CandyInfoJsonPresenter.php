<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Candy\CandyInfo\CandyInfoResult;
use App\Application\Candy\CandyInfo\CatchOutcome;
use App\Application\Candy\CandyInfo\TradeOutcome;
use App\Application\Candy\CandyInfo\TransferOutcome;
use App\Domain\Candy\Model\MegaBonus;
use App\Domain\Candy\Service\CatchCandyXl;
use App\Domain\Pokemon\Model\PokemonType;
use App\Infrastructure\Naming\SpeciesNameResolver;

final readonly class CandyInfoJsonPresenter
{
    public function __construct(
        private SpeciesNameResolver $names,
    ) {}

    public function present(CandyInfoResult $result, ?string $locale = null): string
    {
        $document = [
            'catch' => [
                'rolls' => CatchCandyXl::ROLLS,
                'guaranteed' => $result->guaranteed,
                'megaBonus' => array_map($this->megaBonus(...), $result->megaBonuses),
                'levels' => array_map($this->catch(...), $result->catches),
            ],
            'transfer' => array_map($this->transfer(...), $result->transfers),
            'trade' => array_map($this->trade(...), $result->trades),
        ];

        if (null !== $result->inHand) {
            $document['yours'] = [
                'iv' => (string) $result->inHand->deduction->iv,
                'cp' => $result->inHand->deduction->cp->value,
                'level' => $result->inHand->level->value,
                'transferPercent' => $this->percent($result->inHand->transfer->odds->percent()),
            ];
        }

        if (null !== $result->species) {
            $document['species'] = [
                'id' => $result->species->species->id->value,
                'name' => $this->names->name($result->species->species, $locale),
                'types' => array_map(
                    static fn(PokemonType $type): string => $type->value,
                    $result->species->species->types,
                ),
            ];
        }

        return json_encode(
            $document,
            \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return array{fromLevel: float, toLevel: float, percent: float, cp?: array{min: int, max: int}}
     */
    private function transfer(TransferOutcome $transfer): array
    {
        $entry = [
            'fromLevel' => $transfer->band->from->value,
            'toLevel' => $transfer->band->to->value,
            'percent' => $this->percent($transfer->band->odds->percent()),
        ];

        if (null !== $transfer->cp) {
            $entry['cp'] = ['min' => $transfer->cp->min, 'max' => $transfer->cp->max];
        }

        return $entry;
    }

    /**
     * @return array{fromKm: int, toKm: int|null, percent: float, transferFromLevel: float|null, forYours: string|null, cp?: array{tradeAtMost: int|null, transferAtLeast: int}|null}
     */
    private function trade(TradeOutcome $trade): array
    {
        $entry = [
            'fromKm' => $trade->distance->fromKm,
            'toKm' => $trade->distance->toKm,
            'percent' => $this->percent($trade->distance->odds->percent()),
            'transferFromLevel' => $trade->transferFrom?->value,
            'forYours' => $trade->forYours?->value,
        ];

        if (null !== $trade->cp) {
            $entry['cp'] = [
                'tradeAtMost' => $trade->cp->tradeAtMost,
                'transferAtLeast' => $trade->cp->transferAtLeast,
            ];
        }

        return $entry;
    }

    /**
     * @return array{fromLevel: float, toLevel: float, percent: float, percentWithMega: list<float>, cp?: array{min: int, max: int}}
     */
    private function catch(CatchOutcome $outcome): array
    {
        $entry = [
            'fromLevel' => $outcome->band->from->value,
            'toLevel' => $outcome->band->to->value,
            'percent' => $this->percent($outcome->withoutMega),
            'percentWithMega' => array_map($this->percent(...), $outcome->withMega),
        ];

        if (null !== $outcome->cp) {
            $entry['cp'] = ['min' => $outcome->cp->min, 'max' => $outcome->cp->max];
        }

        return $entry;
    }

    /**
     * @return array{megaLevel: int, percent: int}
     */
    private function megaBonus(MegaBonus $bonus): array
    {
        return ['megaLevel' => $bonus->level->value, 'percent' => $bonus->percent];
    }

    private function percent(float $percent): float
    {
        return round($percent, 2);
    }
}
