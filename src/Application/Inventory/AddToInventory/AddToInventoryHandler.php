<?php

declare(strict_types=1);

namespace App\Application\Inventory\AddToInventory;

use App\Application\Inventory\InventoryRanker;
use App\Application\Inventory\Kinship;
use App\Application\Inventory\RelatedEntries;
use App\Application\Inventory\RelatedEntry;
use App\Application\Inventory\Standing;
use App\Domain\Inventory\Exception\DuplicateEntry;
use App\Domain\Inventory\Port\InventoryRepository;
use App\Domain\Pokemon\Model\IvPattern;
use App\Domain\Pokemon\Model\IvSpread;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pokemon\Service\SpeciesResolver;
use App\Domain\Pvp\Exception\EvolvesOverCap;
use App\Domain\Pvp\Exception\IvMismatch;
use App\Domain\Pvp\Exception\RankOutOfRange;
use App\Domain\Pvp\Model\Cp;
use App\Domain\Pvp\Model\League;
use App\Domain\Pvp\Model\PokemonLevel;
use App\Domain\Pvp\Service\CpCalculator;
use App\Domain\Pvp\Service\IvDeducer;
use Psr\Clock\ClockInterface;

final readonly class AddToInventoryHandler
{
    public function __construct(
        private SpeciesResolver $resolver,
        private InventoryRepository $repository,
        private InventoryRanker $ranker,
        private ClockInterface $clock,
        private IvDeducer $deducer,
        private CpCalculator $cp,
        private RelatedEntries $related,
    ) {}

    /**
     * Nothing is written unless every check passes. A league keeps one Pokémon per line:
     * the same form, or one below it, is refused unless `upgrade` replaces it; a form
     * below one kept is added beside it.
     *
     * @throws DuplicateEntry when that Pokémon is already kept for the league
     * @throws AlreadyKept when the league keeps its line and `upgrade` cannot replace it
     * @throws NothingToUpgrade when `upgrade` finds nothing of its line in the league
     * @throws RankOutOfRange when the rank names no spread of the form the league ranks best
     * @throws IvMismatch when no level gives that CP with those IVs
     * @throws EvolvesOverCap when the Pokémon is powered up past what its league allows
     */
    public function __invoke(AddToInventoryCommand $command): AddToInventoryResult
    {
        $match = $command->shadow
            ? $this->resolver->resolveShadow($command->identifier)
            : $this->resolver->resolve($command->identifier);
        $species = $match->species;
        $league = $command->league;

        $iv = $command->ivs instanceof IvSpread
            ? $command->ivs
            : $this->ranker->spreadRanked($species, $league, $command->ivs);
        $standing = $this->ranker->standing($species, $iv, $league);

        if (null !== $command->cp) {
            $this->checkCp($species, $iv, $command->cp, $this->ranker->registering($species, $standing->form), $league);
        }

        return new AddToInventoryResult(
            $species,
            $this->keep($command, $species, $iv, $standing),
            $command->account,
            $match->guessed ? $command->identifier : null,
        );
    }

    /**
     * @throws DuplicateEntry
     * @throws AlreadyKept
     * @throws NothingToUpgrade
     */
    private function keep(
        AddToInventoryCommand $command,
        Species $species,
        IvSpread $iv,
        Standing $standing,
    ): AddedEntry {
        $league = $command->league;
        $inventory = $this->repository->load($command->account);
        $inventory->refuseDuplicate($species->id, $iv, $league);
        $related = $this->related->of($species, $iv, $league, $inventory);
        $replaced = $this->replaced($command, $species, $iv, $related);

        foreach ($replaced as $entry) {
            $inventory->remove($entry->entry->id);
        }

        $entry = $inventory->add($species->id, $iv, $league, $this->clock->now());
        $this->repository->save($command->account, $inventory);

        return new AddedEntry($entry, $standing, $replaced, $command->upgrade ? [] : $related);
    }

    /**
     * What the newcomer replaces: with `upgrade`, every entry of its line, each beaten or
     * the same Pokémon before it evolved; without, none, and the same form or one below it
     * refuses the newcomer. Forms above it stay beside it.
     *
     * @param list<RelatedEntry> $related
     *
     * @throws AlreadyKept
     * @throws NothingToUpgrade
     *
     * @return list<RelatedEntry>
     */
    private function replaced(AddToInventoryCommand $command, Species $species, IvSpread $iv, array $related): array
    {
        $league = $command->league;
        $notUpgraded = array_values(array_filter($related, static fn(RelatedEntry $r): bool => !$r->isUpgradedBy($iv)));

        if ([] !== $notUpgraded && ($command->upgrade || array_any($related, self::blocks(...)))) {
            throw new AlreadyKept($species, $league, $notUpgraded, false);
        }

        if ($command->upgrade) {
            return [] === $related ? throw new NothingToUpgrade($species, $league) : $related;
        }

        $blocking = array_values(array_filter($related, self::blocks(...)));

        // Every one would be upgraded: `--upgrade` is worth suggesting.
        return [] === $blocking ? [] : throw new AlreadyKept($species, $league, $blocking, true);
    }

    private static function blocks(RelatedEntry $related): bool
    {
        return Kinship::Above !== $related->kinship;
    }

    /**
     * Evolving keeps the level, so the CP in hand fixes the level the evolved form will
     * fight at. Of two levels sharing a low CP, the lower one: refuse only what cannot fit.
     * A mega registers as the form it Mega Evolves from, which is the one checked.
     *
     * @throws IvMismatch
     * @throws EvolvesOverCap
     */
    private function checkCp(Species $inHand, IvSpread $iv, Cp $cp, Species $form, League $league): void
    {
        $level = $this->deducer->deduce(
            $inHand->baseStats,
            IvPattern::fromString((string) $iv),
            $cp,
            PokemonLevel::bestBuddyCap(),
        )->levels[0];
        $cap = $league->cpCap();
        $formCp = $this->cp->cpAt($form->baseStats, $iv, $level);

        if (null !== $cap && $formCp->exceeds($cap)) {
            throw new EvolvesOverCap($cp, $level, $form, $formCp, $league);
        }
    }
}
