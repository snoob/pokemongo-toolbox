<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Inventory\ListInventory\InventoryLine;
use App\Application\Inventory\ListInventory\ListInventoryResult;
use App\Domain\Pvp\Model\TradeOdds;
use App\Infrastructure\Naming\SpeciesNameResolver;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One table per league, best first. The form column names what the league ranks the
 * Pokémon as, which is not always its last evolution.
 */
final readonly class InventoryTextPresenter
{
    private const string UNBEATEN = '✓';

    public function __construct(
        private SpeciesNameResolver $names,
        private StandingFormatter $standings,
    ) {}

    public function present(SymfonyStyle $io, ListInventoryResult $result, ?string $locale = null): void
    {
        $io->text(\sprintf('Account <options=bold>%s</>', $result->account));

        if ([] === $result->lines) {
            $io->text(
                $result->upgradable
                    ? \sprintf('<fg=green>No trade at floor %s can improve anything kept here.</>', $result->floor)
                    : 'Nothing kept here; "inventory:add" keeps a Pokémon for a league.',
            );

            return;
        }

        $byLeague = [];

        foreach ($result->lines as $line) {
            $byLeague[$line->entry->league->label()][] = $line;
        }

        $floor = $result->floor;
        $headers = ['Pokémon', 'IVs', 'Ranked as', 'League rank', 'IV rank'];

        // Without a floor the column would only repeat the IV rank.
        if (null !== $floor) {
            $headers[] = \sprintf('Floor %s', $floor);
        }

        foreach ($byLeague as $label => $lines) {
            $io->section($label);
            $io->table($headers, array_map(
                /** @return list<string> */
                fn(InventoryLine $line): array => (
                    null === $floor ? $this->row($line, $locale) : [...$this->row($line, $locale), self::trade($line)]
                ),
                $lines,
            ));
        }

        if (null !== $floor) {
            $io->text(\sprintf(
                '<comment>%s = no trade at floor %s beats it; otherwise 1/x = one trade in x does, and how many of the spreads it can roll would — in yellow rarer than 1/%d.</comment>',
                self::UNBEATEN,
                $floor,
                TradeOdds::LONG_SHOT,
            ));
        }
    }

    /**
     * A tick when no spread of the floor beats it, else the chance one trade does better
     * and how many spreads would: "1/121 · 11 better", yellow when a long shot; empty when
     * it cannot be weighed.
     */
    private static function trade(InventoryLine $line): string
    {
        $odds = $line->odds;

        return match (true) {
            null === $odds => '',
            !$odds->canBeBeaten() => \sprintf('<fg=green>%s</>', self::UNBEATEN),
            default => \sprintf(
                $odds->isLongShot() ? '<fg=yellow>1/%d · %d better</>' : '1/%d · %d better',
                $odds->oneIn(),
                $odds->beatenBy,
            ),
        };
    }

    /**
     * @return list<string>
     */
    private function row(InventoryLine $line, ?string $locale): array
    {
        $entry = $line->entry;

        if (null === $line->species || null === $line->standing) {
            return [
                \sprintf('<comment>%s — unknown to the game data</comment>', $entry->species),
                (string) $entry->iv,
                '',
                '',
                '',
            ];
        }

        $name = $this->names->name($line->species, $locale);
        $form = $this->standings->form($line->standing, $locale);

        return [
            $name,
            (string) $entry->iv,
            $form === $name ? '<fg=gray>itself</>' : $form,
            $this->standings->speciesRank($line->standing->speciesRank),
            $this->standings->spread($line->standing->spread),
        ];
    }
}
