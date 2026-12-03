<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presenter;

use App\Application\Inventory\FindUnbeaten\UnbeatenEntry;
use App\Application\Inventory\Kinship;
use App\Application\Inventory\RelatedEntry;
use App\Application\Inventory\Standing;
use App\Application\Pvp\RankPokemon\CpReading;
use App\Application\Pvp\RankPokemon\EvolutionRanking;
use App\Application\Pvp\RankPokemon\LeagueOutcome;
use App\Application\Pvp\RankPokemon\RankPokemonResult;
use App\Application\Pvp\RankPokemon\RefusedSpread;
use App\Domain\Inventory\Model\InventoryEntry;
use App\Domain\Pokemon\Model\BaseStats;
use App\Domain\Pokemon\Model\DexNumber;
use App\Domain\Pokemon\Model\EvolutionPath;
use App\Domain\Pokemon\Model\IvFloor;
use App\Domain\Pokemon\Model\IvPattern;
use App\Domain\Pokemon\Model\IvSpread;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pokemon\Model\SpeciesId;
use App\Domain\Pvp\Exception\IvMismatch;
use App\Domain\Pvp\Model\Cp;
use App\Domain\Pvp\Model\IvDeduction;
use App\Domain\Pvp\Model\League;
use App\Domain\Pvp\Model\PokemonLevel;
use App\Domain\Pvp\Model\RankedSpread;
use App\Domain\Pvp\Model\SpeciesRank;
use App\Domain\Pvp\Model\TradeOdds;
use App\Infrastructure\Naming\SpeciesNameResolver;
use App\Tests\Fake\FixtureTranslator;
use App\UI\Cli\Presenter\AlreadyKeptFormatter;
use App\UI\Cli\Presenter\GridColumn;
use App\UI\Cli\Presenter\PvpRankGridPresenter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

final class PvpRankGridPresenterTest extends TestCase
{
    public function testEachSpreadIsARowAndEachLeagueAColumnTitledWithTheFormItRanksBest(): void
    {
        $output = $this->present([
            $this->haunterResult(new IvSpread(1, 15, 14), positions: [131, 40]),
            $this->haunterResult(new IvSpread(0, 15, 15), positions: [12, 900]),
        ]);

        self::assertStringContainsString('Haunter #300', $output, 'Haunter answers for the Great League');
        self::assertStringContainsString('Gengar #200', $output, 'Gengar answers for the Ultra League');
        self::assertStringNotContainsString('Gengar #615', $output, 'the worse form of a league stays out');
        self::assertStringContainsString('#131', $this->line($output, '1/15/14'));
        self::assertStringContainsString('#900', $this->line($output, '0/15/15'));
    }

    public function testAKeptPokemonNothingBeatsGetsARowUnderTheSpreads(): void
    {
        $haunter = $this->species('haunter', 93);
        $spread = $this->spread(new IvSpread(0, 13, 13), 1);
        $kept = new UnbeatenEntry(
            new RelatedEntry(
                new InventoryEntry(1, $haunter->id, $spread->iv, League::Great, new \DateTimeImmutable('2026-12-02')),
                $haunter,
                new Standing($haunter, null, $spread),
                Kinship::Same,
                $haunter,
                $spread,
                null,
            ),
            $spread,
            new TradeOdds(0, IvSpread::COMBINATIONS, $spread),
        );

        $output = $this->present([
            $this->haunterResult(new IvSpread(1, 15, 14)),
            $this->haunterResult(new IvSpread(0, 15, 15)),
        ], unbeaten: [$kept]);

        self::assertStringContainsString('Haunter 0/13/13 #1', $this->line($output, 'inventory'));
        self::assertStringContainsString('Inventory = kept for the league, and nothing beats it.', $output);
    }

    public function testTheRankDropsTheNumberOfSpreads(): void
    {
        $output = $this->present([
            $this->haunterResult(new IvSpread(1, 15, 14)),
            $this->haunterResult(new IvSpread(0, 15, 15)),
        ]);

        self::assertStringContainsString('#131', $this->line($output, '1/15/14'));
        self::assertStringNotContainsString('%', $output, 'no percent of the best: the rank says it');
        self::assertStringNotContainsString('/ 4096', $output, 'every species has 4096 spreads');
    }

    public function testTheBestOfTheSpreadsGivenIsStarredInEachLeague(): void
    {
        $output = $this->present([
            $this->haunterResult(new IvSpread(1, 15, 14), positions: [131, 40]),
            $this->haunterResult(new IvSpread(0, 15, 15), positions: [12, 900]),
        ]);

        self::assertStringContainsString('★ #12', $this->line($output, '0/15/15'));
        self::assertStringContainsString('★ #40', $this->line($output, '1/15/14'));
        self::assertStringNotContainsString('★ #131', $output);
        self::assertStringNotContainsString('★ #900', $output);
    }

    public function testUnderAFloorASpreadNoTradeBeatsIsGreen(): void
    {
        $floor = IvFloor::fromString('best');
        $output = $this->present([
            $this->haunterResult(new IvSpread(0, 15, 15), $floor, positions: [12, 900], beaten: [0, 40]),
            $this->haunterResult(new IvSpread(5, 15, 14), $floor, positions: [131, 40], beaten: [7, 0]),
        ], decorated: true);

        self::assertStringContainsString("\033[32m★ #12", $output);
        self::assertStringContainsString("\033[32m★ #40", $output);
        self::assertStringNotContainsString("\033[32m  #131", $output, 'seven trades beat it');
        self::assertStringContainsString('Green = no trade at floor best (5) beats it.', $output);
    }

    public function testWithoutAFloorNothingIsGreen(): void
    {
        $output = $this->present([
            $this->haunterResult(new IvSpread(0, 15, 15), positions: [1, 900], beaten: [0, 40]),
            $this->haunterResult(new IvSpread(5, 15, 14), positions: [131, 40], beaten: [7, 0]),
        ], decorated: true);

        self::assertStringNotContainsString("\033[32m★ #1", $output, 'no trade to weigh: every spread is possible');
        self::assertStringNotContainsString('Green', $output);
    }

    public function testASpreadTypedWithItsCpShowsTheCpAndTheLevelItGives(): void
    {
        $iv = new IvSpread(1, 15, 14);
        $output = $this->present([
            $this->haunterResult($iv, cp: $this->readAt($iv, 15.0)),
            $this->haunterResult(new IvSpread(0, 15, 15)),
        ]);

        self::assertStringContainsString('1/15/14  CP 1315 lvl 15', $output, 'what to hold against the game');
        self::assertStringNotContainsString('deduced', $output, 'IVs typed in full were checked, not deduced');
    }

    public function testDeducedIvsAreMarked(): void
    {
        $iv = new IvSpread(1, 15, 14);
        $output = $this->present([
            $this->haunterResult($iv, cp: $this->readAt($iv, 15.0, guessed: true)),
            $this->haunterResult(new IvSpread(0, 15, 15)),
        ]);

        self::assertStringContainsString('1/15/14*  CP 1315', $output);
        self::assertStringContainsString('* = IVs deduced from the CP.', $output);
    }

    public function testALeagueTheCpPutThePokemonPastIsGrayedAndCannotBeTheBest(): void
    {
        $iv = new IvSpread(1, 15, 14);
        $output = $this->present([
            $this->haunterResult($iv, positions: [1, 40], cp: $this->readAt($iv, 25.0)),
            $this->haunterResult(new IvSpread(0, 15, 15), positions: [12, 900]),
        ]);

        $past = $this->line($output, '1/15/14');
        self::assertStringContainsString(GridColumn::PAST, $past, 'level 25 is past the Great League');
        self::assertStringContainsString('#40', $past, 'the Ultra League, at 40, is still in reach');
        self::assertStringContainsString('★ #12', $this->line($output, '0/15/15'), 'the best left in reach');
        self::assertStringContainsString('Powered up past = the CP says', $output);
    }

    public function testWithoutAPastLeagueTheGrayNeedsNoWord(): void
    {
        $output = $this->present([
            $this->haunterResult(new IvSpread(1, 15, 14)),
            $this->haunterResult(new IvSpread(0, 15, 15)),
        ]);

        self::assertStringNotContainsString('Powered up past', $output);
    }

    public function testASpreadItsCpRefusedKeepsItsRowWithTheReason(): void
    {
        $output = $this->present([
            new RefusedSpread(
                new IvPattern(1, 14, 14),
                new Cp(1478),
                IvMismatch::none(new IvPattern(1, 14, 14), new Cp(1478)),
            ),
            $this->haunterResult(new IvSpread(0, 15, 15)),
        ]);

        self::assertStringContainsString('No level gives CP 1478', $this->line($output, '1/14/14@1478'));
        self::assertStringContainsString('#131', $this->line($output, '0/15/15'), 'the others are still weighed');
    }

    /**
     * Haunter in hand: it answers itself for the Great League, Gengar for the Ultra.
     *
     * @param array{int, int}   $positions the IV rank in Great, then Ultra
     * @param array{?int, ?int} $beaten    the trades beating it in Great, then Ultra
     */
    private function haunterResult(
        IvSpread $iv,
        ?IvFloor $floor = null,
        array $positions = [131, 131],
        array $beaten = [null, null],
        ?CpReading $cp = null,
    ): RankPokemonResult {
        $haunter = $this->species('haunter', 93);
        $asItself = new EvolutionPath([$haunter]);
        $toGengar = new EvolutionPath([$haunter, $this->species('gengar', 94)]);

        return new RankPokemonResult(
            $haunter,
            $iv,
            $floor ?? IvFloor::wild(),
            PokemonLevel::regularCap(),
            [
                new EvolutionRanking($asItself, [
                    $this->outcome(League::Great, 300, $iv, $positions[0], $beaten[0]),
                ]),
                new EvolutionRanking($toGengar, [
                    $this->outcome(League::Great, 615, $iv, $positions[0], $beaten[0]),
                    $this->outcome(League::Ultra, 200, $iv, $positions[1], $beaten[1]),
                ]),
            ],
            cpReading: $cp,
        );
    }

    /**
     * A CP read at that level: past 19.5, where every Great League spread stops, and
     * short of 40, where the Ultra ones do.
     */
    private function readAt(IvSpread $iv, float $level, bool $guessed = false): CpReading
    {
        return new CpReading(new IvDeduction($iv, new Cp(1315), [new PokemonLevel($level)], $guessed));
    }

    private function outcome(League $league, int $speciesRank, IvSpread $iv, int $position, ?int $beaten): LeagueOutcome
    {
        $best = $this->spread(new IvSpread(0, 13, 13), 1);

        return new LeagueOutcome(
            $league,
            new SpeciesRank($league, $speciesRank, 1146, 70.0),
            $this->spread($iv, $position, League::Great === $league ? 19.5 : 40.0),
            $best,
            tradeOdds: null === $beaten ? null : new TradeOdds($beaten, 1331, $best),
        );
    }

    private function spread(IvSpread $iv, int $position, float $level = 19.5): RankedSpread
    {
        return new RankedSpread(
            iv: $iv,
            position: $position,
            total: IvSpread::COMBINATIONS,
            statProduct: 1_456_564.0,
            cp: new Cp(1498),
            level: new PokemonLevel($level),
        );
    }

    private function species(string $id, int $dex): Species
    {
        return new Species(new SpeciesId($id), new DexNumber($dex), new BaseStats(200, 100, 100), shadowEligible: true);
    }

    /**
     * @param non-empty-list<RankPokemonResult|RefusedSpread> $rows
     * @param list<UnbeatenEntry>                            $unbeaten
     */
    private function present(array $rows, bool $decorated = false, array $unbeaten = []): string
    {
        $output = new BufferedOutput();
        $output->setDecorated($decorated);
        $presenter = new PvpRankGridPresenter(
            new SpeciesNameResolver(FixtureTranslator::create()),
            new AlreadyKeptFormatter(new SpeciesNameResolver(FixtureTranslator::create())),
        );
        $results = array_values(array_filter(
            $rows,
            static fn(RankPokemonResult|RefusedSpread $row): bool => $row instanceof RankPokemonResult,
        ));

        $presenter->present(
            new SymfonyStyle(new ArrayInput([]), $output),
            $rows,
            $results === [] ? self::fail('a grid needs a ranked spread') : $results,
            'en',
            $unbeaten,
        );

        return $output->fetch();
    }

    private function line(string $output, string $needle): string
    {
        foreach (explode("\n", $output) as $line) {
            if (str_contains($line, $needle)) {
                return $line;
            }
        }

        self::fail(\sprintf('No line holds "%s".', $needle));
    }
}
