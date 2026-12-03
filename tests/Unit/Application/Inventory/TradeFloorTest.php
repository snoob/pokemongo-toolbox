<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\FindUnbeaten\FindUnbeatenHandler;
use App\Application\Inventory\FindUnbeaten\FindUnbeatenQuery;
use App\Application\Inventory\FindUnbeaten\UnbeatenEntry;
use App\Application\Inventory\InventoryRanker;
use App\Application\Inventory\ListInventory\InventoryLine;
use App\Application\Inventory\ListInventory\ListInventoryHandler;
use App\Application\Inventory\ListInventory\ListInventoryQuery;
use App\Application\Inventory\ListInventory\ListInventoryResult;
use App\Application\Inventory\RelatedEntries;
use App\Domain\Inventory\Model\Account;
use App\Domain\Pokemon\Model\BaseStats;
use App\Domain\Pokemon\Model\DexNumber;
use App\Domain\Pokemon\Model\IvFloor;
use App\Domain\Pokemon\Model\IvSpread;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pokemon\Model\SpeciesId;
use App\Domain\Pokemon\Service\EvolutionTree;
use App\Domain\Pokemon\Service\SpeciesResolver;
use App\Domain\Pvp\Model\League;
use App\Domain\Pvp\Model\SpeciesRank;
use App\Domain\Pvp\Model\TradeOdds;
use App\Domain\Pvp\Service\CpCalculator;
use App\Domain\Pvp\Service\IvRankCalculator;
use App\Tests\Fake\InMemoryInventoryRepository;
use App\Tests\Fake\InMemoryPvpRankingCatalog;
use App\Tests\Fake\InMemorySpeciesCatalog;
use App\Tests\Fake\RealCpMultiplierTable;
use PHPUnit\Framework\TestCase;

/**
 * What the inventory keeps, weighed against the spreads a floor leaves possible: what
 * `pvp` shows from the inventory, and the trade column and `-u` of `inventory:list`.
 */
final class TradeFloorTest extends TestCase
{
    private InMemorySpeciesCatalog $catalog;
    private InMemoryInventoryRepository $repository;
    private InventoryRanker $ranker;

    #[\Override]
    protected function setUp(): void
    {
        // Real base stats, so the IV ranks are the game's.
        $this->catalog = new InMemorySpeciesCatalog([
            self::species('dratini', 147, new BaseStats(119, 91, 121), evolutions: ['dragonair']),
            self::species('dragonair', 148, new BaseStats(163, 135, 156), evolutions: ['dragonite']),
            self::species('dragonite', 149, new BaseStats(263, 198, 209)),
            self::species('gengar', 94, new BaseStats(261, 149, 155)),
            self::species('gengar_shadow', 94, new BaseStats(261, 149, 155), ['shadow']),
        ]);
        $this->repository = new InMemoryInventoryRepository();
        $multipliers = new RealCpMultiplierTable();
        $this->ranker = new InventoryRanker(
            new EvolutionTree($this->catalog),
            new InMemoryPvpRankingCatalog([
                League::Great->value => [
                    'dragonair' => new SpeciesRank(League::Great, 82, 1154, 80.0),
                    'dragonite' => new SpeciesRank(League::Great, 700, 1154, 60.0),
                    'gengar' => new SpeciesRank(League::Great, 634, 1154, 71.5),
                ],
                League::Ultra->value => [
                    'dragonair' => new SpeciesRank(League::Ultra, 600, 851, 60.0),
                    'dragonite' => new SpeciesRank(League::Ultra, 354, 851, 75.0),
                ],
            ]),
            new IvRankCalculator(new CpCalculator($multipliers), $multipliers),
        );
    }

    public function testAtFloorZeroOnlyARankOneIsAlreadyKept(): void
    {
        $this->keep('dragonair', $this->spreadAt('dragonair', 1), League::Great);
        $this->keep('dragonair', $this->spreadAt('dragonair', 2), League::Great);

        $unbeaten = $this->unbeaten('dratini', [League::Great], IvFloor::wild());
        $first = $unbeaten[0] ?? self::fail('the rank 1 is already kept');

        self::assertSame([1], self::entryIds($unbeaten), 'a rank 2 is beaten by the rank 1');
        self::assertSame('dragonair', $first->related->form->id->value, 'weighed as the form it can become');
        self::assertSame(1, $first->spread->position);
    }

    public function testUnderAFloorTheBestItCanRollIsAlreadyKept(): void
    {
        $floor = IvFloor::fromString('best');
        $this->keep('dragonair', $this->bestWithin('dragonair', $floor)->best->iv, League::Great);
        $this->keep('dragonair', new IvSpread(15, 15, 15), League::Great);

        self::assertSame([1], self::entryIds($this->unbeaten('dragonair', [League::Great], $floor)));
    }

    public function testAKeptFormBelowIsWeighedAsTheOneAsked(): void
    {
        $this->keep('dratini', $this->spreadAt('dragonite', 1, League::Ultra), League::Ultra);

        $unbeaten = $this->unbeaten('dragonite', [League::Ultra], IvFloor::wild());

        self::assertSame([1], self::entryIds($unbeaten));
        self::assertSame('dratini', ($unbeaten[0] ?? self::fail('kept'))->related->species->id->value);
    }

    public function testOtherLeaguesAndTheShadowAreNotLookedAt(): void
    {
        $this->keep('dragonair', $this->spreadAt('dragonair', 1), League::Great);
        $this->keep('gengar_shadow', $this->spreadAt('gengar', 1), League::Great);

        self::assertSame([], $this->unbeaten('dratini', [League::Ultra], IvFloor::wild()));
        self::assertSame([], $this->unbeaten('gengar', [League::Great], IvFloor::wild()));
    }

    public function testTheListWeighsEachEntryAgainstTheFloor(): void
    {
        $floor = IvFloor::fromString('best');
        $this->keep('dratini', $this->bestWithin('dragonair', $floor)->best->iv, League::Great);
        $this->keep('dratini', new IvSpread(15, 15, 15), League::Great);

        $result = $this->list($floor);
        $odds = array_map(static fn(InventoryLine $l): ?int => $l->odds?->beatenBy, $result->lines);

        self::assertSame($floor, $result->floor);
        self::assertSame(0, $odds[0] ?? null, 'nothing beats the best of the floor');
        self::assertSame(
            $this->bestWithin('dragonair', $floor, new IvSpread(15, 15, 15))->beatenBy,
            $odds[1] ?? null,
            'weighed as Dragonair',
        );
    }

    public function testWithoutAFloorTheListWeighsNothing(): void
    {
        $this->keep('dratini', new IvSpread(15, 15, 15), League::Great);

        $result = $this->list(IvFloor::wild());

        self::assertNull($result->floor);
        self::assertNull(($result->lines[0] ?? self::fail('listed'))->odds);
    }

    public function testUpgradableKeepsOnlyWhatATradeCanStillBeat(): void
    {
        $floor = IvFloor::fromString('best');
        $this->keep('dratini', $this->bestWithin('dragonair', $floor)->best->iv, League::Great);
        $this->keep('dratini', new IvSpread(15, 15, 15), League::Great);

        $result = $this->list($floor, upgradable: true);

        self::assertSame(
            ['15/15/15'],
            array_map(static fn(InventoryLine $l): string => (string) $l->entry->iv, $result->lines),
        );
        self::assertTrue($result->upgradable);
    }

    public function testUpgradableWithoutAFloorIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->list(IvFloor::wild(), upgradable: true);
    }

    public function testAFormTheGameDataNoLongerKnowsIsNotWeighed(): void
    {
        $this->keep('missingno', new IvSpread(1, 2, 3), League::Great);

        self::assertNull(($this->list(IvFloor::fromString('best'))->lines[0] ?? self::fail('listed'))->odds);
    }

    private function bestWithin(string $id, IvFloor $floor, IvSpread $iv = new IvSpread(15, 15, 15)): TradeOdds
    {
        return (
            $this->ranker->rankingAs($this->find($id), League::Great)?->tradeOdds($iv, $floor) ?? self::fail(
                'a floor leaving spreads',
            )
        );
    }

    private function spreadAt(string $id, int $rank, League $league = League::Great): IvSpread
    {
        return ($this->ranker->rankingAs($this->find($id), $league)?->at($rank) ?? self::fail('ranked'))->iv;
    }

    private function keep(string $id, IvSpread $iv, League $league): void
    {
        $inventory = $this->repository->load(Account::default());
        $inventory->add(new SpeciesId($id), $iv, $league, new \DateTimeImmutable('2026-12-02 12:00:00'));
        $this->repository->save(Account::default(), $inventory);
    }

    /**
     * @param list<League> $leagues
     *
     * @return list<UnbeatenEntry>
     */
    private function unbeaten(string $id, array $leagues, IvFloor $floor): array
    {
        return (new FindUnbeatenHandler(
            $this->repository,
            $this->ranker,
            new RelatedEntries($this->catalog, $this->ranker),
        ))(new FindUnbeatenQuery($this->find($id), $leagues, $floor));
    }

    private function list(IvFloor $floor, bool $upgradable = false): ListInventoryResult
    {
        return (new ListInventoryHandler(
            $this->repository,
            $this->catalog,
            $this->ranker,
            new SpeciesResolver($this->catalog),
        ))(new ListInventoryQuery(floor: $floor, upgradable: $upgradable));
    }

    private function find(string $id): Species
    {
        return $this->catalog->find(new SpeciesId($id)) ?? self::fail(\sprintf('%s is in the catalog', $id));
    }

    /**
     * @param list<UnbeatenEntry> $unbeaten
     *
     * @return list<int>
     */
    private static function entryIds(array $unbeaten): array
    {
        return array_map(static fn(UnbeatenEntry $u): int => $u->related->entry->id, $unbeaten);
    }

    /**
     * @param list<string> $forms
     * @param list<string> $evolutions
     */
    private static function species(
        string $id,
        int $dex,
        BaseStats $stats,
        array $forms = [],
        array $evolutions = [],
    ): Species {
        return new Species(
            new SpeciesId($id),
            new DexNumber($dex),
            $stats,
            shadowEligible: true,
            forms: $forms,
            evolutions: array_map(static fn(string $to): SpeciesId => new SpeciesId($to), $evolutions),
        );
    }
}
