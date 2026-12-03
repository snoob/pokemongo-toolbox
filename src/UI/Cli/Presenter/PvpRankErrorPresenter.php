<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Domain\Pokemon\Exception\AmbiguousSpecies;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pvp\Exception\IvMismatch;
use App\Infrastructure\Naming\SpeciesNameResolver;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The `pvp` errors that list something: the forms a name matches, the spreads a CP fits.
 */
final readonly class PvpRankErrorPresenter
{
    private const int LISTED_CANDIDATES = 10;

    public function __construct(
        private SpeciesNameResolver $names,
        private IvDeductionFormatter $deductions,
    ) {}

    public function ambiguous(SymfonyStyle $io, AmbiguousSpecies $e, ?string $locale): void
    {
        $io->error(\sprintf('"%s" matches several forms.', $e->identifier));
        $io->listing(array_map(fn(Species $s): string => \sprintf(
            '%s (%s)',
            $this->names->name($s, $locale),
            $s->id->value,
        ), $e->candidates));
    }

    /**
     * Two unknown IVs can leave dozens of spreads: the first few say enough.
     */
    public function mismatch(SymfonyStyle $io, IvMismatch $e): void
    {
        $io->error($e->getMessage());

        if ([] === $e->candidates) {
            return;
        }

        $candidates = $e->candidates;
        $lines = array_map($this->deductions->candidate(...), \array_slice($candidates, 0, self::LISTED_CANDIDATES));

        if (\count($candidates) > self::LISTED_CANDIDATES) {
            $lines[] = \sprintf('… and %d more', \count($candidates) - self::LISTED_CANDIDATES);
        }

        $io->listing($lines);
    }
}
