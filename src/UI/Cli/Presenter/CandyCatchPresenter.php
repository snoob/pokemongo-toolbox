<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Candy\CandyInfo\CandyInfoResult;
use App\Application\Candy\CandyInfo\CatchOutcome;
use App\Domain\Candy\Model\MegaBonus;
use App\Domain\Candy\Service\CatchCandyXl;
use App\Domain\Pokemon\Model\PokemonType;
use App\Domain\Pokemon\Model\Species;
use App\Infrastructure\Naming\SpeciesNameResolver;
use Symfony\Component\Console\Style\SymfonyStyle;

final readonly class CandyCatchPresenter
{
    public function __construct(
        private SpeciesNameResolver $names,
    ) {}

    public function present(SymfonyStyle $io, CandyInfoResult $result, ?string $locale): void
    {
        $io->section('Catch');

        $species = $result->species?->species;
        $headers = ['Level', 'Each roll'];

        foreach ($result->megaBonuses as $bonus) {
            if (0 === $bonus->percent) {
                continue;
            }

            $headers[] = \sprintf('With Mega Lv %d', $bonus->level->value);
        }

        if (null !== $species) {
            $headers[] = 'CP';
        }

        $rows = [];

        foreach ($result->catches as $outcome) {
            $rows[] = $this->row($outcome, $result->megaBonuses);
        }

        $io->table($headers, $rows);
        $io->text($this->notes($result, $species, $locale));
    }

    /**
     * @param list<MegaBonus> $bonuses
     *
     * @return list<string>
     */
    private function row(CatchOutcome $outcome, array $bonuses): array
    {
        $row = [
            \sprintf('%s – %s', $outcome->band->from, $outcome->band->to),
            Percent::format($outcome->withoutMega),
        ];

        foreach ($bonuses as $index => $bonus) {
            if (0 === $bonus->percent) {
                continue;
            }

            $row[] = Percent::format($outcome->withMega[$index] ?? $outcome->withoutMega);
        }

        if (null !== $outcome->cp) {
            $row[] = \sprintf('%d – %d', $outcome->cp->min, $outcome->cp->max);
        }

        return $row;
    }

    /**
     * @return list<string>
     */
    private function notes(CandyInfoResult $result, ?Species $species, ?string $locale): array
    {
        $notes = [\sprintf(
            '<comment>A catch rolls %d times for a Candy XL; an active Mega of a shared type raises each roll.</comment>',
            CatchCandyXl::ROLLS,
        )];

        if (null === $species) {
            $notes[] = '<comment>An evolved, Legendary or Mythical species also guarantees 1 to 3 Candy XL on every catch: name it to see how many.</comment>';

            return $notes;
        }

        $name = $this->names->name($species, $locale);
        $notes[] = \sprintf(
            '<comment>%s also guarantees %d Candy XL on every catch: from %d to %d in all.</comment>',
            $name,
            $result->guaranteed,
            $result->guaranteed,
            $result->guaranteed + CatchCandyXl::ROLLS,
        );

        if ([] !== $species->types) {
            $notes[] = \sprintf(
                '<comment>A Mega of type %s adds its bonus to a %s catch.</comment>',
                implode(' or ', array_map(static fn(PokemonType $type): string => $type->label(), $species->types)),
                $name,
            );
        }

        return $notes;
    }
}
