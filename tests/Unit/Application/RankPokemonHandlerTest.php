<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\Pvp\RankPokemon\BestForms;
use App\Application\Pvp\RankPokemon\EvolutionRanker;
use App\Application\Pvp\RankPokemon\EvolutionRanking;
use App\Application\Pvp\RankPokemon\IvRankingCache;
use App\Application\Pvp\RankPokemon\IvReader;
use App\Application\Pvp\RankPokemon\LeagueOutcome;
use App\Application\Pvp\RankPokemon\RankPokemonHandler;
use App\Application\Pvp\RankPokemon\RankPokemonQuery;
use App\Application\Pvp\RankPokemon\RankPokemonResult;
use App\Application\Pvp\RankPokemon\RefusedSpread;
use App\Application\Pvp\RankPokemon\SpreadsRanker;
use App\Domain\Pokemon\Exception\InvalidIv;
use App\Domain\Pokemon\Model\BaseStats;
use App\Domain\Pokemon\Model\DexNumber;
use App\Domain\Pokemon\Model\IvFloor;
use App\Domain\Pokemon\Model\IvPattern;
use App\Domain\Pokemon\Model\IvSpread;
use App\Domain\Pokemon\Model\Move;
use App\Domain\Pokemon\Model\MoveId;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pokemon\Model\SpeciesId;
use App\Domain\Pokemon\Service\EvolutionTree;
use App\Domain\Pokemon\Service\SpeciesResolver;
use App\Domain\Pvp\Exception\IvMismatch;
use App\Domain\Pvp\Model\Cp;
use App\Domain\Pvp\Model\League;
use App\Domain\Pvp\Model\MegaLevel;
use App\Domain\Pvp\Model\Moveset;
use App\Domain\Pvp\Model\RankedSpread;
use App\Domain\Pvp\Model\SpeciesRank;
use App\Domain\Pvp\Service\CpCalculator;
use App\Domain\Pvp\Service\ExclusiveMoveFinder;
use App\Domain\Pvp\Service\IvDeducer;
use App\Domain\Pvp\Service\IvRankCalculator;
use App\Tests\Fake\FixedMegaLevelTable;
use App\Tests\Fake\InMemoryMoveCatalog;
use App\Tests\Fake\InMemoryPvpRankingCatalog;
use App\Tests\Fake\InMemorySpeciesCatalog;
use App\Tests\Fake\RealCpMultiplierTable;
use PHPUnit\Framework\TestCase;

final class RankPokemonHandlerTest extends TestCase
{
    public function testItResolvesAFrenchNameAndReportsEveryRequestedLeague(): void
    {
        $result = $this->handler()(new RankPokemonQuery('Ectoplasma', leagues: [League::Great, League::Ultra]));
        $gengar = $result->rankingOf('gengar');

        self::assertSame('gengar', $result->asked->id->value);
        self::assertNotNull($gengar);
        self::assertCount(2, $gengar->outcomes);
        self::assertSame(615, $gengar->outcomeFor(League::Great)?->speciesRank?->position);
        self::assertNull(
            $gengar->outcomeFor(League::Ultra)?->speciesRank,
            'an unranked league reports nothing rather than a zero',
        );
    }

    public function testATypoIsRankedAsTheNearestNameAndRemembered(): void
    {
        $result = $this->handler()(new RankPokemonQuery('Ectoplsama'));

        self::assertSame('gengar', $result->asked->id->value);
        self::assertSame('Ectoplsama', $result->guessedFrom);
    }

    public function testAnExactNameLeavesNothingToOwnUpTo(): void
    {
        self::assertNull($this->handler()(new RankPokemonQuery('Ectoplasma'))->guessedFrom);
    }

    public function testItResolvesADexNumberToTheDefaultForm(): void
    {
        self::assertSame('gengar', $this->handler()(new RankPokemonQuery('94'))->asked->id->value);
    }

    public function testItRanksTheGivenIvsWithinTheSpecies(): void
    {
        $outcome = $this->outcome(
            new RankPokemonQuery('gengar', new IvPattern(1, 15, 14), [League::Great]),
            'gengar',
            League::Great,
        );

        self::assertNotNull($outcome);
        self::assertSame(131, $outcome->spread?->position);
        self::assertFalse($outcome->ineligible);
    }

    public function testTheBestSpreadIsReportedEvenWithoutIvs(): void
    {
        $outcome = $this->outcome(new RankPokemonQuery('gengar', leagues: [League::Great]), 'gengar', League::Great);

        self::assertNull($outcome?->spread, 'no IVs given, so nothing to place');
        self::assertSame('0/13/13', (string) $outcome?->best?->iv, 'the spread worth hunting is still answered');
        self::assertSame(1, $outcome?->best?->position);
    }

    public function testAFloorPointsAtTheBestSpreadItLeavesPossible(): void
    {
        $outcome = $this->outcome(
            new RankPokemonQuery(
                'gengar',
                new IvPattern(5, 15, 14),
                [League::Great],
                floor: IvFloor::fromString('best'),
            ),
            'gengar',
            League::Great,
        );

        self::assertNotNull($outcome?->best);
        self::assertGreaterThan(1, $outcome->best->position, 'the overall best, 0/13/13, cannot come from a trade');
        self::assertSame(11 ** 3, $outcome->tradeOdds?->total);
        self::assertLessThan($outcome->spread?->position, $outcome->tradeOdds->position);
        self::assertSame('0/13/13', (string) $outcome->wildBest?->iv, 'the best of a wild catch stays in sight');
    }

    public function testWithoutAFloorTheBestIsAlreadyTheWildOne(): void
    {
        self::assertNull($this->outcome(
            new RankPokemonQuery('gengar', leagues: [League::Great]),
            'gengar',
            League::Great,
        )?->wildBest);
    }

    public function testTheResultRemembersTheFloorAndDefaultsToAWildCatch(): void
    {
        self::assertSame(0, $this->handler()(new RankPokemonQuery('gengar'))->floor->minimum);
        self::assertSame(
            12,
            $this->handler()(new RankPokemonQuery('gengar', floor: IvFloor::fromString('lucky')))->floor->minimum,
        );
    }

    public function testIvsUnderTheFloorAreRankedAllTheSame(): void
    {
        $outcome = $this->outcome(
            new RankPokemonQuery(
                'gengar',
                new IvPattern(0, 15, 15),
                [League::Great],
                floor: IvFloor::fromString('best'),
            ),
            'gengar',
            League::Great,
        );

        self::assertNotNull($outcome?->spread, 'a wild catch weighed against a floor set for trades');
        self::assertNull($outcome->tradeOdds?->position, 'no place among the spreads the floor allows');
        self::assertSame(5, $outcome->best?->iv->attack);
    }

    public function testAWildCatchBetterThanAnyTradeIsBeatenByNone(): void
    {
        $outcome = $this->outcome(
            new RankPokemonQuery(
                'gengar',
                new IvPattern(0, 13, 13),
                [League::Great],
                floor: IvFloor::fromString('best'),
            ),
            'gengar',
            League::Great,
        );

        self::assertSame(0, $outcome?->tradeOdds?->beatenBy, 'no Best Friend trade can do better: stop trading');
    }

    public function testASpreadUnderTheBestTradeCountsTheTradesThatBeatIt(): void
    {
        $outcome = $this->outcome(
            new RankPokemonQuery(
                'gengar',
                new IvPattern(5, 15, 14),
                [League::Great],
                floor: IvFloor::fromString('best'),
            ),
            'gengar',
            League::Great,
        );

        self::assertGreaterThan(0, $outcome?->tradeOdds?->beatenBy);
    }

    public function testWithoutIvsThereIsNoTradeToWeigh(): void
    {
        self::assertNull($this->outcome(
            new RankPokemonQuery('gengar', leagues: [League::Great], floor: IvFloor::fromString('best')),
            'gengar',
            League::Great,
        )?->tradeOdds);
    }

    /**
     * Several spreads side by side answer each league with one form: the one that league
     * ranks best, as the inventory does — not the last evolution.
     */
    public function testEachLeagueIsAnsweredByTheFormItRanksBest(): void
    {
        $rankings = new InMemoryPvpRankingCatalog([
            League::Great->value => [
                'haunter' => new SpeciesRank(League::Great, 300, 1146, 70.0),
                'gengar' => new SpeciesRank(League::Great, 615, 1146, 60.0),
            ],
            League::Ultra->value => ['gengar' => new SpeciesRank(League::Ultra, 200, 900, 75.0)],
        ]);
        $result = $this->handler($rankings)(new RankPokemonQuery('gastly', leagues: [League::Great, League::Ultra]));

        $forms = BestForms::of($result);

        self::assertSame(['great', 'ultra'], array_keys($forms));
        self::assertSame('haunter', ($forms['great'] ?? null)?->species()->id->value);
        self::assertSame('gengar', ($forms['ultra'] ?? null)?->species()->id->value);
    }

    public function testALeagueRankingNoFormIsAnsweredByTheLastFormShown(): void
    {
        $result = $this->handler(new InMemoryPvpRankingCatalog())(
            new RankPokemonQuery('gengar', leagues: [League::Great]),
        );

        self::assertSame('gengar', BestForms::in($result, League::Great)->species()->id->value);
    }

    public function testAnUnknownIvIsDeducedFromTheCpAndRankedAsIfTyped(): void
    {
        // 1/15/14 Gengar at level 19 shows CP 1478.
        $result = $this->handler()(
            new RankPokemonQuery('gengar', new IvPattern(1, null, 14), [League::Great], cp: new Cp(1478)),
        );

        self::assertSame('1/15/14', (string) $result->iv);
        self::assertTrue($result->cpReading?->deduction->guessed);
        self::assertSame(131, $result->rankingOf('gengar')?->outcomeFor(League::Great)?->spread?->position);
    }

    /**
     * Evolving keeps the level: a Haunter at level 25 can still fight as itself in both
     * leagues, and as a Gengar in the Ultra League, but not as a Gengar in the Great
     * League, which asks it to stop at level 19. The league stays, marked.
     */
    public function testALeagueTheCpPutsThePokemonPastIsMarked(): void
    {
        $result = $this->haunterAt(1315, [League::Great, League::Ultra]);

        self::assertSame([], $this->outOfReach($result, 'haunter'));
        self::assertSame(['great', 'ultra'], $this->leagues($result->rankingOf('gengar')));
        self::assertSame(['great'], $this->outOfReach($result, 'gengar'));
    }

    public function testAFormWithNoLeagueLeftStaysRanked(): void
    {
        $result = $this->haunterAt(2081, [League::Great]);

        self::assertSame(['haunter', 'gengar'], $this->ids($result->evolutions));
        self::assertSame(['great'], $this->outOfReach($result, 'gengar'));
    }

    /**
     * A mega registers as the form it Mega Evolves from: past that form's level, the Mega
     * Edition is out of reach too.
     */
    public function testAMegaIsPastItsLeagueWhenTheFormItMegaEvolvesFromIs(): void
    {
        $result = $this->haunterAt(2081, [League::Great, League::MegaGreat]);

        self::assertSame(['great', 'mega-great'], $this->outOfReach($result, 'gengar'));
        self::assertSame(['mega-great'], $this->outOfReach($result, 'gengar_mega'));
    }

    public function testAPokemonExactlyAtTheLevelToStopAtKeepsTheLeague(): void
    {
        // 1/15/14 Gengar at level 19 shows CP 1478: the very level the Great League asks.
        $result = $this->handler()(
            new RankPokemonQuery('gengar', new IvPattern(1, 15, 14), [League::Great], cp: new Cp(1478)),
        );

        self::assertSame([], $this->outOfReach($result, 'gengar'));
    }

    public function testTypedIvsTheCpContradictsAreRefused(): void
    {
        $this->expectException(IvMismatch::class);

        $this->handler()(new RankPokemonQuery('gengar', new IvPattern(1, 14, 14), cp: new Cp(1478)));
    }

    public function testAmongSeveralSpreadsACpRefusesOnlyItsOwn(): void
    {
        $spreads = (new SpreadsRanker($this->handler()))([
            new RankPokemonQuery('gengar', new IvPattern(1, 14, 14), [League::Great], cp: new Cp(1478)),
            new RankPokemonQuery('gengar', new IvPattern(1, 15, 14), [League::Great], cp: new Cp(1478)),
        ]);

        $refused = $spreads->refused();
        self::assertCount(1, $refused);
        self::assertSame('1/14/14@1478', ($refused[0] ?? self::fail('one spread is refused'))->typed());
        self::assertSame('1/15/14', (string) ($spreads->results()[0] ?? self::fail('the other spread is ranked'))->iv);
        self::assertInstanceOf(RefusedSpread::class, $spreads->rows[0], 'refused where it was typed');
    }

    public function testASpreadAloneIsRefusedOutright(): void
    {
        $this->expectException(IvMismatch::class);

        (new SpreadsRanker($this->handler()))([
            new RankPokemonQuery('gengar', new IvPattern(1, 14, 14), [League::Great], cp: new Cp(1478)),
        ]);
    }

    public function testTypedIvsTheCpConfirmsAreNotCalledAGuess(): void
    {
        $result = $this->handler()(new RankPokemonQuery('gengar', new IvPattern(1, 15, 14), cp: new Cp(1478)));

        self::assertFalse($result->cpReading?->deduction->guessed);
    }

    public function testAnUnknownIvWithoutACpIsRefused(): void
    {
        $this->expectException(InvalidIv::class);

        new RankPokemonQuery('gengar', new IvPattern(1, null, 14));
    }

    public function testTheFloorDoesNotNarrowTheDeduction(): void
    {
        $result = $this->handler()(
            new RankPokemonQuery(
                'gengar',
                new IvPattern(1, null, 14),
                [League::Great],
                floor: IvFloor::fromString('best'),
                cp: new Cp(1478),
            ),
        );

        self::assertSame('1/15/14', (string) $result->iv, 'a wild catch, deduced under a floor set for trades');
    }

    /**
     * Evolving keeps the IVs and the level, so the form in hand is ranked as everything
     * it can become, each evolution followed by its mega.
     */
    public function testABaseFormIsRankedAsEveryFormItCanBecome(): void
    {
        $rankings = new InMemoryPvpRankingCatalog([
            League::Great->value => [
                'gastly' => new SpeciesRank(League::Great, 1100, 1146, 30.0),
                'haunter' => new SpeciesRank(League::Great, 900, 1146, 50.0),
            ],
        ]);

        self::assertSame(
            ['gastly', 'haunter', 'gengar', 'gengar_mega'],
            $this->ids($this->handler($rankings)(new RankPokemonQuery('gastly'))->evolutions),
        );
    }

    /**
     * A form that still evolves and that no league ranks would only fill a table with
     * "unranked" — the form in hand included: the power-up column of the next tables
     * already answers for it.
     */
    public function testAnUnrankedFormThatStillEvolvesIsLeftOut(): void
    {
        self::assertSame(
            ['gengar', 'gengar_mega'],
            $this->ids($this->handler()(new RankPokemonQuery('gastly'))->evolutions),
        );
    }

    public function testTheFormInHandStaysWhenALeagueRanksIt(): void
    {
        $rankings = new InMemoryPvpRankingCatalog([
            League::Great->value => ['gastly' => new SpeciesRank(League::Great, 1100, 1146, 30.0)],
        ]);

        self::assertSame(
            ['gastly', 'gengar', 'gengar_mega'],
            $this->ids($this->handler($rankings)(new RankPokemonQuery('gastly'))->evolutions),
        );
    }

    /**
     * A final form is the answer itself; leaving it out would hide that it ranks nowhere.
     */
    public function testAnUnrankedFinalFormStays(): void
    {
        self::assertSame(
            ['gengar', 'gengar_mega'],
            $this->ids($this->handler(new InMemoryPvpRankingCatalog())(new RankPokemonQuery('gengar'))->evolutions),
        );
    }

    public function testAFinalFormIsRankedWithItsMega(): void
    {
        self::assertSame(
            ['gengar', 'gengar_mega'],
            $this->ids($this->handler()(new RankPokemonQuery('gengar'))->evolutions),
        );
    }

    public function testAMegaIsRankedInTheMegaEditionsAndTheRestInTheStandardLeagues(): void
    {
        $result = $this->handler()(new RankPokemonQuery('gengar'));

        self::assertSame(['great', 'ultra', 'master'], $this->leagues($result->rankingOf('gengar')));
        self::assertSame(
            ['mega-great', 'mega-ultra', 'mega-master'],
            $this->leagues($result->rankingOf('gengar_mega')),
            'a mega cannot enter a standard league, so ranking it there would answer nothing',
        );
    }

    /**
     * Naming a standard league leaves the megas out rather than ranking them where they
     * may not enter.
     */
    public function testANamedStandardLeagueLeavesTheMegasOut(): void
    {
        $result = $this->handler()(new RankPokemonQuery('gengar', leagues: [League::Great]));

        self::assertSame(['gengar'], $this->ids($result->evolutions));
    }

    /**
     * A Mega Edition allows one mega per team, the rest being ordinary Pokémon: both are
     * ranked there.
     */
    public function testANamedMegaEditionKeepsTheWholeFamily(): void
    {
        $result = $this->handler()(new RankPokemonQuery('gengar', leagues: [League::MegaGreat]));

        self::assertSame(['gengar', 'gengar_mega'], $this->ids($result->evolutions));
        self::assertSame(['mega-great'], $this->leagues($result->rankingOf('gengar')));
    }

    public function testAMegaAskedByItsIdStillAnswersInAStandardLeague(): void
    {
        $result = $this->handler()(new RankPokemonQuery('gengar_mega', leagues: [League::Great]));

        self::assertSame(['gengar_mega'], $this->ids($result->evolutions));
        self::assertSame(['great'], $this->leagues($result->evolutions[0]));
    }

    /**
     * A league caps the CP of the form that fights. The figure the game shows while
     * powering up is the one of the form in hand, at the same level.
     */
    public function testAnEvolutionReportsTheCpOfTheFormInHandToPowerUpTo(): void
    {
        $outcome = $this->outcome(
            new RankPokemonQuery('gastly', new IvPattern(0, 15, 15), [League::Great]),
            'gengar',
            League::Great,
        );

        self::assertNotNull($outcome?->spread);
        self::assertNotNull($outcome->powerUpTo);
        self::assertSame($outcome->spread->level->value, $outcome->powerUpTo->level->value, 'evolving keeps the level');
        self::assertLessThan($outcome->spread->cp->value, $outcome->powerUpTo->cp->value);
    }

    public function testTheFormInHandHasNothingToPowerUpTowards(): void
    {
        $outcome = $this->outcome(
            new RankPokemonQuery('gengar', new IvPattern(0, 15, 15), [League::Great]),
            'gengar',
            League::Great,
        );

        self::assertNull($outcome?->powerUpTo);
        self::assertNull($outcome?->bestPowerUpTo);
    }

    /**
     * A mega registers as the form it Mega Evolves from, and is only scaled down to the
     * cap once evolved in battle: the CP to stop at is the one of the standard league.
     */
    public function testAMegaStopsWhereTheFormItMegaEvolvesFromDoes(): void
    {
        foreach (['gengar', 'gastly'] as $inHand) {
            $result = $this->handler()(
                new RankPokemonQuery($inHand, new IvPattern(0, 15, 15), [League::Great, League::MegaGreat]),
            );
            $standard = $result->rankingOf('gengar')?->outcomeFor(League::Great);
            $mega = $result->rankingOf('gengar_mega')?->outcomeFor(League::MegaGreat);

            self::assertNotNull($mega?->powerUpTo, $inHand);
            self::assertSame(
                $standard?->powerUpTo->cp->value ?? $standard?->spread?->cp->value,
                $mega->powerUpTo->cp->value,
                $inHand,
            );
            self::assertSame(
                $standard?->powerUpTo->level->value ?? $standard?->spread?->level->value,
                $mega->powerUpTo->level->value,
                $inHand,
            );
        }
    }

    /**
     * The CP boost of the last Mega Level never reaches a battle: the IV rank of the
     * mega is the same at every level.
     */
    public function testTheMegaLevelLeavesTheMegasRankUntouched(): void
    {
        $atThree = $this->megaSpread(MegaLevel::default());
        $atFour = $this->megaSpread(new MegaLevel(4));

        self::assertNotNull($atThree);
        self::assertSame($atThree->position, $atFour?->position);
        self::assertSame($atThree->level->value, $atFour->level->value);
    }

    public function testTheResultCarriesWhatTheChosenLevelGrants(): void
    {
        $result = $this->handler()(
            new RankPokemonQuery('gengar', leagues: [League::MegaGreat], megaLevel: new MegaLevel(4)),
        );

        self::assertNotNull($result->megaLevelEffects);
        self::assertSame(4, $result->megaLevel?->value);
        self::assertSame(1, $result->megaLevelEffects->cooldownDays, 'the last level recharges daily');
    }

    public function testWithoutAMegaInTheFamilyNoMegaLevelIsReported(): void
    {
        $result = $this->handler()(new RankPokemonQuery('gengar', leagues: [League::Great]));

        self::assertNull($result->megaLevel);
        self::assertNull($result->megaLevelEffects);
    }

    /**
     * The extra Charged Attack is recognised by the game's own flag, not by the "+" its
     * name happens to end with — and it belongs to the mega, not to the whole family.
     */
    public function testTheExclusiveMoveIsPickedOutOfTheMegasMoveset(): void
    {
        $moves = new InMemoryMoveCatalog(
            new Move(new MoveId('FOUL_PLAY'), 70, 45),
            new Move(new MoveId('PSYBEAM_PLUS'), 60, 45, megaExclusive: true),
        );

        $rankings = new InMemoryPvpRankingCatalog([
            League::MegaGreat->value => [
                'gengar_mega' => new SpeciesRank(League::MegaGreat, 27, 1200, 90.2, new Moveset(new MoveId('PSYWAVE'), [
                    new MoveId('FOUL_PLAY'),
                    new MoveId('PSYBEAM_PLUS'),
                ])),
            ],
        ]);

        $result = $this->handler($rankings, $moves)(
            new RankPokemonQuery('gengar', leagues: [League::Great, League::MegaGreat]),
        );

        self::assertNull($result->rankingOf('gengar')?->exclusiveMove);
        self::assertSame('PSYBEAM_PLUS', $result->rankingOf('gengar_mega')?->exclusiveMove?->id->value);
        self::assertSame(60, $result->rankingOf('gengar_mega')?->exclusiveMove?->power);
    }

    /**
     * A shadow keeps its shadow when it evolves, and has to be purified — rerolling its
     * IVs — before it may Mega Evolve.
     */
    public function testAShadowIsRankedAsTheShadowsItBecomesWithoutTheMega(): void
    {
        $result = $this->handler()(new RankPokemonQuery('haunter', leagues: [League::Great], shadow: true));

        self::assertSame('haunter_shadow', $result->asked->id->value);
        // The unranked shadow Haunter in hand is left out; what it becomes is still a shadow.
        self::assertSame(['gengar_shadow'], $this->ids($result->evolutions));
    }

    private function megaSpread(MegaLevel $level, ?IvSpread $iv = null): ?RankedSpread
    {
        return $this->outcome(
            new RankPokemonQuery(
                'gengar',
                IvPattern::fromString((string) ($iv ?? new IvSpread(0, 15, 15))),
                [League::MegaGreat],
                megaLevel: $level,
            ),
            'gengar_mega',
            League::MegaGreat,
        )?->spread;
    }

    private function outcome(RankPokemonQuery $query, string $speciesId, League $league): ?LeagueOutcome
    {
        return $this->handler()($query)->rankingOf($speciesId)?->outcomeFor($league);
    }

    /**
     * @param list<EvolutionRanking> $rankings
     *
     * @return list<string>
     */
    private function ids(array $rankings): array
    {
        return array_map(static fn(EvolutionRanking $r): string => $r->species()->id->value, $rankings);
    }

    /**
     * @return list<string>
     */
    private function leagues(?EvolutionRanking $ranking): array
    {
        return array_map(static fn(LeagueOutcome $o): string => $o->league->value, $ranking->outcomes ?? []);
    }

    /**
     * The leagues of that form the CP puts the Pokémon past.
     *
     * @return list<string>
     */
    private function outOfReach(RankPokemonResult $result, string $speciesId): array
    {
        $leagues = [];

        $ranking = $result->rankingOf($speciesId) ?? self::fail("no {$speciesId} ranked");

        foreach ($ranking->outcomes as $outcome) {
            if (true !== $result->cpReading?->isOutOfReach($outcome)) {
                continue;
            }

            $leagues[] = $outcome->league->value;
        }

        return $leagues;
    }

    /**
     * 1/15/14 Haunter: CP 1315 at level 25, 2081 at level 50.
     *
     * @param non-empty-list<League> $leagues
     */
    private function haunterAt(int $cp, array $leagues): RankPokemonResult
    {
        $rankings = new InMemoryPvpRankingCatalog([
            League::Great->value => [
                'haunter' => new SpeciesRank(League::Great, 548, 1146, 73.5),
                'gengar' => new SpeciesRank(League::Great, 615, 1146, 73.0),
            ],
        ]);

        return $this->handler($rankings)(
            new RankPokemonQuery('haunter', new IvPattern(1, 15, 14), $leagues, cp: new Cp($cp)),
        );
    }

    private function handler(
        ?InMemoryPvpRankingCatalog $rankings = null,
        ?InMemoryMoveCatalog $moves = null,
    ): RankPokemonHandler {
        // Real base stats, so the CP targets are the game's.
        $catalog = new InMemorySpeciesCatalog([
            $this->species('gastly', 92, new BaseStats(186, 67, 102), evolutions: ['haunter']),
            $this->species('haunter', 93, new BaseStats(223, 107, 128), evolutions: ['gengar']),
            $this->species('haunter_shadow', 93, new BaseStats(223, 107, 128), ['shadow']),
            $this->species('gengar', 94, new BaseStats(261, 149, 155)),
            $this->species('gengar_shadow', 94, new BaseStats(261, 149, 155), ['shadow']),
            $this->species('gengar_mega', 94, new BaseStats(349, 199, 155), ['mega']),
        ], [
            'gengar' => ['Gengar', 'Ectoplasma'],
            'gengar_shadow' => ['Gengar (Shadow)', 'Ectoplasma (Obscur)'],
            'gengar_mega' => ['Gengar (Mega)', 'Ectoplasma (Méga)'],
        ]);

        $multipliers = new RealCpMultiplierTable();

        return new RankPokemonHandler(
            new SpeciesResolver($catalog),
            new EvolutionTree($catalog),
            new EvolutionRanker(
                $rankings ?? new InMemoryPvpRankingCatalog([
                    League::Great->value => ['gengar' => new SpeciesRank(League::Great, 615, 1146, 73.0)],
                ]),
                new IvRankingCache(new IvRankCalculator(new CpCalculator($multipliers), $multipliers)),
                new CpCalculator($multipliers),
                new ExclusiveMoveFinder($moves ?? new InMemoryMoveCatalog()),
            ),
            new FixedMegaLevelTable(),
            new IvReader(new IvDeducer(new CpCalculator($multipliers), $multipliers)),
        );
    }

    /**
     * @param list<string> $forms
     * @param list<string> $evolutions
     */
    private function species(string $id, int $dex, BaseStats $stats, array $forms = [], array $evolutions = []): Species
    {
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
