<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Inventory\AddToInventory\AddedEntry;
use App\Application\Inventory\AddToInventory\AddToInventoryResult;
use App\Application\Inventory\AddToInventory\AlreadyKept;
use App\Application\Inventory\AddToInventory\NothingToUpgrade;
use App\Application\Inventory\RelatedEntry;
use App\Domain\Pvp\Exception\EvolvesOverCap;
use App\Domain\Pvp\Exception\RankOutOfRange;
use App\Domain\Pvp\Model\RankedSpread;
use App\Infrastructure\Naming\SpeciesNameResolver;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * What `inventory:add` kept or replaced, or why it refused a Pokémon its league cannot
 * take or already keeps.
 */
final readonly class InventoryAddTextPresenter
{
    public function __construct(
        private SpeciesNameResolver $names,
        private StandingFormatter $standings,
    ) {}

    public function refusal(RankOutOfRange|EvolvesOverCap $e, ?string $locale): string
    {
        $form = $this->names->name($e->form, $locale);

        if ($e instanceof EvolvesOverCap) {
            return \sprintf(
                'At CP %d it is level %s: as %s it would show %d CP, over the %s cap of %d. Nothing added.',
                $e->cp->value,
                $e->level,
                $form,
                $e->formCp->value,
                $e->league->label(),
                $e->league->cpCap() ?? 0,
            );
        }

        return null === $e->total
            ? \sprintf('%s cannot get under the %s CP cap: no rank to read.', $form, $e->league->label())
            : \sprintf(
                'Rank %d does not exist as %s in the %s: it ranks %d spreads.',
                $e->rank,
                $form,
                $e->league->label(),
                $e->total,
            );
    }

    public function present(SymfonyStyle $io, AddToInventoryResult $result, string $locale): void
    {
        $name = $this->names->name($result->species, $locale);

        if (null !== $result->guessedFrom) {
            $io->text(\sprintf('<comment>Interpreted "%s" as %s.</comment>', $result->guessedFrom, $name));
        }

        $io->newLine();
        $io->text($this->lines($result->added, $name, (string) $result->account, $locale));
        $io->newLine();
    }

    /**
     * The refusal of a line the league already keeps, or `-u` finding none, and each
     * entry it names.
     *
     * @return array{string, list<string>}
     */
    public function lineRefusal(AlreadyKept|NothingToUpgrade $e, ?string $locale): array
    {
        $league = $e->league->label();

        if ($e instanceof NothingToUpgrade) {
            return [\sprintf('Nothing of its line is kept for the %s: -u has nothing to upgrade.', $league), []];
        }

        if (!$e->upgradable) {
            return [
                \sprintf('You already keep as good or better for the %s; nothing added:', $league),
                array_map(fn(RelatedEntry $r): string => $this->related($r, $locale), $e->entries),
            ];
        }

        $evolves = array_all($e->entries, static fn(RelatedEntry $r): bool => !$r->isBeaten());

        return [
            \sprintf(
                'Already kept for the %s; nothing added. Add it again with -u to %s:',
                $league,
                $evolves ? 'evolve it' : 'replace it',
            ),
            array_map(fn(RelatedEntry $r): string => $this->related($r, $locale), $e->entries),
        ];
    }

    /**
     * @return list<string>
     */
    private function lines(AddedEntry $added, string $name, string $account, string $locale): array
    {
        $standing = $added->standing;
        $kept = \sprintf(
            '%s %s for the <options=bold>%s</> <fg=gray>(%s)</>.',
            $name,
            $added->entry->iv,
            $added->entry->league->label(),
            $account,
        );
        $lines = [
            [] === $added->replaced
                ? '<info>Kept</info> ' . $kept
                : \sprintf(
                    '<info>Upgraded</info> %s → %s',
                    implode(', ', array_map(fn(RelatedEntry $r): string => \sprintf(
                        '%s %s',
                        $this->names->name($r->species, $locale),
                        $r->entry->iv,
                    ), $added->replaced)),
                    $kept,
                ),
            \sprintf(
                '  As %s: %s in the league — IVs %s',
                $this->standings->form($standing, $locale),
                $this->standings->speciesRank($standing->speciesRank),
                $this->standings->spread($standing->spread),
            ),
        ];

        foreach ($added->replaced as $replaced) {
            $lines[] = \sprintf(
                '  <fg=gray>Was %s %s — IVs %s as %s.</>',
                $this->names->name($replaced->species, $locale),
                $replaced->entry->iv,
                self::position($replaced->standing->spread),
                $this->standings->form($replaced->standing, $locale),
            );
        }

        foreach ($added->beside as $beside) {
            $lines[] = \sprintf(
                $beside->isBeaten()
                    ? '  <comment>Better than your %s: add it with -u to replace it.</comment>'
                    : '  <comment>You already keep better: %s.</comment>',
                $this->related($beside, $locale),
            );
        }

        if (
            null !== $standing->spread
            && !array_any($added->beside, static fn(RelatedEntry $r): bool => !$r->isBeaten())
        ) {
            $lines[] = '  <fg=green>Your best for that form in this league.</>';
        }

        return $lines;
    }

    /**
     * "Dragonite 1/2/3, IVs #25 as Dragonite (this one: #40)": a kept Pokémon of the
     * line, and the newcomer, as the form they are compared on.
     */
    private function related(RelatedEntry $related, ?string $locale): string
    {
        $form = $this->names->name($related->form, $locale);

        return \sprintf(
            '%s %s, IVs %s as %s (this one: %s)',
            $this->names->name($related->species, $locale),
            $related->entry->iv,
            self::position($related->kept),
            $form,
            self::position($related->added),
        );
    }

    private static function position(?RankedSpread $spread): string
    {
        return null === $spread ? 'over the cap' : '#' . $spread->position;
    }
}
