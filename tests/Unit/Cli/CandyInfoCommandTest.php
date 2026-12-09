<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cli;

use App\Application\Candy\CandyInfo\CandyInfoHandler;
use App\Domain\Candy\Service\CatchCandyXl;
use App\Domain\Candy\Service\LevelCp;
use App\Domain\Candy\Service\MegaCandyXl;
use App\Domain\Candy\Service\TradeCandyXl;
use App\Domain\Candy\Service\TradeOrTransfer;
use App\Domain\Candy\Service\TransferCandyXl;
use App\Domain\Pokemon\Model\BaseStats;
use App\Domain\Pokemon\Model\DexNumber;
use App\Domain\Pokemon\Model\PokemonType;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pokemon\Model\SpeciesId;
use App\Domain\Pokemon\Service\SpeciesResolver;
use App\Domain\Pvp\Service\CpCalculator;
use App\Domain\Pvp\Service\IvDeducer;
use App\Infrastructure\Catalog\NameNormalizer;
use App\Infrastructure\Catalog\TypoTolerance;
use App\Infrastructure\Naming\InputLocale;
use App\Infrastructure\Naming\SpeciesNameResolver;
use App\Tests\Fake\FixedMegaLevelTable;
use App\Tests\Fake\FixtureTranslator;
use App\Tests\Fake\InMemoryCatchCandyTable;
use App\Tests\Fake\InMemorySpeciesCatalog;
use App\Tests\Fake\RealCpMultiplierTable;
use App\UI\Cli\Command\CandyInfoCommand;
use App\UI\Cli\Input\PokemonCompletion;
use App\UI\Cli\Presenter\CandyCatchPresenter;
use App\UI\Cli\Presenter\CandyInfoJsonPresenter;
use App\UI\Cli\Presenter\CandyInfoTextPresenter;
use App\UI\Cli\Presenter\CandyTradePresenter;
use App\UI\Cli\Presenter\IvDeductionFormatter;
use App\UI\Cli\Presenter\PvpRankErrorPresenter;
use App\UI\Cli\Presenter\TradeCellFormatter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CandyInfoCommandTest extends TestCase
{
    public function testWithoutASpeciesOnlyTheOddsAreGiven(): void
    {
        $tester = $this->candy([]);
        $display = $tester->getDisplay();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertMatchesRegularExpression('/1 – 14\.5\s+2\.5 %\s*$/m', $display);
        self::assertMatchesRegularExpression('/under 10 km\s+10 %\s+below level 15\s*$/m', $display);
        self::assertMatchesRegularExpression('/100 km or more\s+100 %\s+always\s*$/m', $display);
        self::assertStringContainsString('Under 100 km each trainer rolls on their own', $display);
        self::assertStringNotContainsString('CP', $display);
    }

    public function testASpeciesAddsTheCpOfEachBandAndWhereToSwitch(): void
    {
        $display = $this->candy(['pokemon' => 'ectoplasma'])->getDisplay();

        self::assertStringContainsString('Candy XL — Ectoplasma', $display);
        self::assertMatchesRegularExpression('/15 – 19\.5\s+12\.5 %\s+1061 – 1603\s*$/m', $display);
        self::assertMatchesRegularExpression('/23 – 25\.5\s+37\.5 %\s+1627 – 2097\s*$/m', $display);
        self::assertStringContainsString('trade ≤ 1060 · transfer ≥ 1193', $display);
        self::assertStringContainsString('trade ≤ 1626 · transfer ≥ 1851', $display);
    }

    public function testTheCatchGivesEachRollByLevelWithAndWithoutAMega(): void
    {
        $display = $this->candy([])->getDisplay();

        self::assertMatchesRegularExpression(
            '/Each roll\s+With Mega Lv 2\s+With Mega Lv 3\s+With Mega Lv 4\s*$/m',
            $display,
        );
        self::assertMatchesRegularExpression('/31 – 35\s+30 %\s+40 %\s+55 %\s+60 %\s*$/m', $display);
        self::assertStringContainsString('name it to see how many', $display);
    }

    public function testASpeciesGivesItsGuaranteedCandyXlAndTheMegaTypesThatHelp(): void
    {
        $display = $this->candy(['pokemon' => 'gengar'])->getDisplay();

        self::assertMatchesRegularExpression('/1 – 14\.5\s+1 %\s+11 %\s+26 %\s+31 %\s+35 – 1192/', $display);
        self::assertStringContainsString(
            'Gengar also guarantees 2 Candy XL on every catch: from 2 to 5 in all.',
            $display,
        );
        self::assertStringContainsString('A Mega of type Ghost or Poison adds its bonus to a Gengar catch.', $display);
    }

    public function testIvsAndCpGiveTheLevelAndWhatToDoAtEachDistance(): void
    {
        $tester = $this->candy(['pokemon' => 'gengar', 'ivs' => '1/15/14@1478']);
        $display = $tester->getDisplay();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('CP 1478 checks out for 1/15/14 (level 19).', $display);
        self::assertStringNotContainsString('←', $display);
        self::assertMatchesRegularExpression('/Yours \(level 19\)\s*$/m', $display);
        self::assertMatchesRegularExpression('/under 10 km\s+10 %.*\s+transfer\s*$/m', $display);
        self::assertMatchesRegularExpression('/10 – 100 km\s+25 %.*\s+trade\s*$/m', $display);
    }

    public function testTheTransferBandInHandIsInBold(): void
    {
        $display = $this->candy(['pokemon' => 'gengar', 'ivs' => '1/15/14@1478'], decorated: true)->getDisplay();

        self::assertStringContainsString("\e[1m15 – 19.5\e[22m", $display);
        self::assertStringNotContainsString("\e[1m20 – 22.5", $display);
    }

    public function testIvsWithoutACpAreRefused(): void
    {
        $tester = $this->candy(['pokemon' => 'gengar', 'ivs' => '1/15/14']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertStringContainsString('Type the CP shown in the game after the IVs', $tester->getDisplay());
    }

    public function testACpNoLevelGivesIsRefused(): void
    {
        $tester = $this->candy(['pokemon' => 'gengar', 'ivs' => '1/15/14@23']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertStringContainsString('No level gives CP 23 with IVs 1/15/14', $tester->getDisplay());
    }

    public function testAMisspeltNameIsOwnedUpTo(): void
    {
        self::assertStringContainsString(
            'Interpreted "gengra" as Gengar.',
            $this->candy(['pokemon' => 'gengra'])->getDisplay(),
        );
    }

    public function testAnUnknownSpeciesFails(): void
    {
        self::assertSame(Command::FAILURE, $this->candy(['pokemon' => 'nothingmon'])->getStatusCode());
    }

    public function testTheJsonSaysWhatToDoWithTheOneInHand(): void
    {
        /** @var array{yours: array{level: float, transferPercent: float|null}, trade: list<array{forYours: string|null}>} $json */
        $json = json_decode(
            $this->candy(['pokemon' => 'gengar', 'ivs' => '1/15/14@1478', '--format' => 'json'])->getDisplay(),
            true,
            flags: \JSON_THROW_ON_ERROR,
        );

        self::assertSame(19, (int) $json['yours']['level']);
        self::assertSame(12.5, $json['yours']['transferPercent']);
        self::assertSame(['transfer', 'trade', 'trade'], array_column($json['trade'], 'forYours'));
    }

    public function testTheJsonCarriesTheSwitchAndTheSpecies(): void
    {
        /** @var array{trade: list<array{transferFromLevel: float|null, cp?: array{tradeAtMost: int|null, transferAtLeast: int}}>, species: array{id: string, types: list<string>}, catch: array{guaranteed: int, megaBonus: list<array{megaLevel: int, percent: int}>}} $json */
        $json = json_decode(
            $this->candy(['pokemon' => '94', '--format' => 'json'])->getDisplay(),
            true,
            flags: \JSON_THROW_ON_ERROR,
        );

        self::assertSame('gengar', $json['species']['id']);
        self::assertSame(['ghost', 'poison'], $json['species']['types']);
        self::assertSame(2, $json['catch']['guaranteed']);
        self::assertSame(['megaLevel' => 4, 'percent' => 30], $json['catch']['megaBonus'][3] ?? null);
        self::assertSame([15, 23, null], array_column($json['trade'], 'transferFromLevel'));
        self::assertSame(['tradeAtMost' => 1060, 'transferAtLeast' => 1193], $json['trade'][0]['cp'] ?? null);
        self::assertArrayNotHasKey('cp', $json['trade'][2]);
        self::assertArrayNotHasKey('yours', $json);
    }

    /**
     * @param array<string, string> $arguments
     */
    private function candy(array $arguments, bool $decorated = false): CommandTester
    {
        $catalog = new InMemorySpeciesCatalog([new Species(
            new SpeciesId('gengar'),
            new DexNumber(94),
            new BaseStats(261, 149, 155),
            true,
            types: [PokemonType::Ghost, PokemonType::Poison],
        )], ['gengar' => ['Gengar', 'Ectoplasma']]);
        $names = new SpeciesNameResolver(FixtureTranslator::create('en'));
        $transfers = new TransferCandyXl();
        $multipliers = new RealCpMultiplierTable();

        $tester = new CommandTester(
            new CandyInfoCommand(
                new CandyInfoHandler(
                    new CatchCandyXl(),
                    new MegaCandyXl(new FixedMegaLevelTable()),
                    new InMemoryCatchCandyTable([94 => 2]),
                    $transfers,
                    new TradeCandyXl(),
                    new TradeOrTransfer($transfers),
                    new LevelCp(new CpCalculator($multipliers)),
                    new SpeciesResolver($catalog),
                    new IvDeducer(new CpCalculator($multipliers), $multipliers),
                ),
                new CandyInfoTextPresenter(
                    $names,
                    new CandyCatchPresenter($names),
                    new CandyTradePresenter(new TradeCellFormatter()),
                    new IvDeductionFormatter(),
                ),
                new CandyInfoJsonPresenter($names),
                new PvpRankErrorPresenter($names, new IvDeductionFormatter()),
                new InputLocale($names, new NameNormalizer(), new TypoTolerance(), ['fr', 'en'], 'en'),
                new PokemonCompletion($catalog),
            ),
        );
        $tester->execute($arguments, ['decorated' => $decorated]);

        return $tester;
    }
}
