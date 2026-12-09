<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Candy\CandyInfo\CandyInfoResult;
use App\Infrastructure\Naming\SpeciesNameResolver;
use Symfony\Component\Console\Style\SymfonyStyle;

final readonly class CandyInfoTextPresenter
{
    public function __construct(
        private SpeciesNameResolver $names,
        private CandyCatchPresenter $catches,
        private CandyTradePresenter $trades,
        private IvDeductionFormatter $deductions,
    ) {}

    public function present(
        SymfonyStyle $io,
        CandyInfoResult $result,
        ?string $typed = null,
        ?string $locale = null,
    ): void {
        $species = $result->species;
        $io->title(
            null === $species ? 'Candy XL' : \sprintf('Candy XL — %s', $this->names->name($species->species, $locale)),
        );

        if (null !== $species && $species->guessed) {
            $io->text(\sprintf(
                '<comment>Interpreted "%s" as %s.</comment>',
                $typed,
                $this->names->name($species->species, $locale),
            ));
        }

        if (null !== $result->inHand) {
            $io->text(\sprintf('<comment>%s</comment>', $this->deductions->summary($result->inHand->deduction)));
        }

        $this->catches->present($io, $result, $locale);
        $this->trades->transfers($io, $result);
        $this->trades->trades($io, $result);
        $io->text([
            '<comment>Candy XL drops only for a trainer at level 31 or more.</comment>',
            '<comment>No season bonus guarantees a Candy XL on a trade: the odds above are the bare ones.</comment>',
        ]);
    }
}
