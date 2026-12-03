<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cli;

use App\Application\Inventory\AddToInventory\AddToInventoryHandler;
use App\Application\Inventory\FindEvolvable\FindEvolvableHandler;
use App\Application\Inventory\InventoryRanker;
use App\Application\Inventory\RelatedEntries;
use App\Domain\Inventory\Model\Account;
use App\Domain\Inventory\Model\InventoryEntry;
use App\Domain\Pokemon\Model\BaseStats;
use App\Domain\Pokemon\Model\DexNumber;
use App\Domain\Pokemon\Model\IvSpread;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pokemon\Model\SpeciesId;
use App\Domain\Pokemon\Service\EvolutionTree;
use App\Domain\Pokemon\Service\SpeciesResolver;
use App\Domain\Pvp\Model\League;
use App\Domain\Pvp\Model\SpeciesRank;
use App\Domain\Pvp\Service\CpCalculator;
use App\Domain\Pvp\Service\IvDeducer;
use App\Domain\Pvp\Service\IvRankCalculator;
use App\Infrastructure\Catalog\NameNormalizer;
use App\Infrastructure\Catalog\TypoTolerance;
use App\Infrastructure\Naming\InputLocale;
use App\Infrastructure\Naming\SpeciesNameResolver;
use App\Infrastructure\Settings\SettingsFile;
use App\Tests\Fake\FixtureTranslator;
use App\Tests\Fake\InMemoryInventoryRepository;
use App\Tests\Fake\InMemoryPvpRankingCatalog;
use App\Tests\Fake\InMemorySpeciesCatalog;
use App\Tests\Fake\RealCpMultiplierTable;
use App\UI\Cli\Command\InventoryAddCommand;
use App\UI\Cli\Input\EvolvablePicker;
use App\UI\Cli\Input\PokemonCompletion;
use App\UI\Cli\Presenter\InventoryAddTextPresenter;
use App\UI\Cli\Presenter\InventoryOrder;
use App\UI\Cli\Presenter\KeptPokemonLabel;
use App\UI\Cli\Presenter\StandingFormatter;
use App\UI\Cli\Settings\AccountHint;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class InventoryAddCommandTest extends TestCase
{
    private InMemoryInventoryRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        $this->repository = new InMemoryInventoryRepository();
    }

    public function testTheSameFormBetterIsRefusedWithUpgradeSuggested(): void
    {
        $this->keep('dragonair', '2/14/15', League::Great);

        $tester = $this->add(['pokemon' => 'dragonair', 'league' => 'great', 'ivs|rank' => '0/15/15']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Add it again with -u to replace it', self::flat($tester));
        self::assertStringContainsString('Dragonair 2/14/15, IVs #', self::flat($tester));
    }

    public function testAWorseOneIsRefusedWithoutSuggestion(): void
    {
        $this->keep('dragonair', '0/15/15', League::Great);

        $tester = $this->add([
            'pokemon' => 'dragonair',
            'league' => 'great',
            'ivs|rank' => '2/14/15',
            '--upgrade' => true,
        ]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('as good or better', self::flat($tester));
        self::assertStringNotContainsString('-u', self::flat($tester));
    }

    public function testUpgradeSaysWhatItReplaced(): void
    {
        $this->keep('dratini', '0/15/15', League::Great);

        $tester = $this->add(['pokemon' => 'dragonair', 'league' => 'great', 'ivs|rank' => '0/15/15', '-u' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Upgraded Dratini 0/15/15 → Dragonair 0/15/15', self::flat($tester));
        self::assertStringContainsString('Was Dratini 0/15/15 — IVs #6 as Dragonair', self::flat($tester));
    }

    public function testAFormBelowIsAddedWithAWarning(): void
    {
        $this->keep('dragonair', '0/15/15', League::Great);

        $tester = $this->add(['pokemon' => 'dratini', 'league' => 'great', 'ivs|rank' => '2/14/15']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('You already keep better: Dragonair 0/15/15, IVs #6', self::flat($tester));
    }

    public function testUpgradeWithoutIvsEvolvesTheOnlyOneBelow(): void
    {
        $this->keep('dratini', '0/15/15', League::Great);
        $this->keep('dratini', '0/15/15', League::Ultra);

        $tester = $this->add(['pokemon' => 'dragonair', 'league' => 'great', '-u' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(['dratini', 'dragonair'], $this->kept());
    }

    public function testUpgradeWithoutIvsPicksAmongSeveral(): void
    {
        $this->keep('dratini', '0/15/15', League::Great);
        $this->keep('dratini', '1/15/15', League::Ultra);

        $tester = $this->add(['pokemon' => 'dragonite', '-u' => true], inputs: ['1']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(['dratini', 'dragonite'], $this->kept(), 'the second, in the order of the list');
    }

    public function testUpgradeWithoutIvsListsSeveralOutsideATerminal(): void
    {
        $this->keep('dratini', '0/15/15', League::Great);
        $this->keep('dratini', '1/15/15', League::Ultra);

        $tester = $this->add(['pokemon' => 'dragonite', '-u' => true], interactive: false);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('2 kept Pokémon can evolve into it', self::flat($tester));
        self::assertSame(['dratini', 'dratini'], $this->kept());
    }

    public function testUpgradeWithoutIvsAndNothingBelowFails(): void
    {
        $tester = $this->add(['pokemon' => 'dragonair', '-u' => true]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('No Pokémon you keep can evolve into Dragonair', self::flat($tester));
    }

    public function testWithoutUpgradeTheLeagueAndIvsAreNeeded(): void
    {
        self::assertSame(Command::INVALID, $this->add(['pokemon' => 'dragonair'])->getStatusCode());
        self::assertSame(
            Command::INVALID,
            $this->add(['pokemon' => 'dragonair', 'league' => 'great'])->getStatusCode(),
        );
    }

    private static function flat(CommandTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }

    private function keep(string $species, string $ivs, League $league): void
    {
        $inventory = $this->repository->load(Account::default());
        $inventory->add(
            new SpeciesId($species),
            IvSpread::fromString($ivs),
            $league,
            new \DateTimeImmutable('2026-11-10'),
        );
        $this->repository->save(Account::default(), $inventory);
    }

    /**
     * @return list<string>
     */
    private function kept(): array
    {
        return array_map(
            static fn(InventoryEntry $e): string => $e->species->value,
            $this->repository->load(Account::default())->entries(),
        );
    }

    /**
     * @param array<string, string|bool> $arguments
     * @param list<string> $inputs
     */
    private function add(array $arguments, bool $interactive = true, array $inputs = []): CommandTester
    {
        $catalog = new InMemorySpeciesCatalog([
            self::species('dratini', 147, new BaseStats(119, 91, 121), 'dragonair'),
            self::species('dragonair', 148, new BaseStats(163, 135, 156), 'dragonite'),
            self::species('dragonite', 149, new BaseStats(263, 198, 209)),
        ], [
            'dratini' => ['Dratini', 'Minidraco'],
            'dragonair' => ['Dragonair', 'Draco'],
            'dragonite' => ['Dragonite', 'Dracolosse'],
        ]);
        $multipliers = new RealCpMultiplierTable();
        $cp = new CpCalculator($multipliers);
        $ranker = new InventoryRanker(
            new EvolutionTree($catalog),
            new InMemoryPvpRankingCatalog([
                League::Great->value => ['dragonair' => new SpeciesRank(League::Great, 82, 1154, 80.0)],
                League::Ultra->value => ['dragonite' => new SpeciesRank(League::Ultra, 354, 851, 75.0)],
            ]),
            new IvRankCalculator($cp, $multipliers),
        );
        $resolver = new SpeciesResolver($catalog);
        $names = new SpeciesNameResolver(FixtureTranslator::create('en'));
        $standings = new StandingFormatter($names);
        $labels = new KeptPokemonLabel($names, $standings);
        $order = new InventoryOrder($names, new NameNormalizer());

        $tester = new CommandTester(
            new InventoryAddCommand(
                new AddToInventoryHandler(
                    $resolver,
                    $this->repository,
                    $ranker,
                    new MockClock('2026-11-20 12:00:00'),
                    new IvDeducer($cp, $multipliers),
                    $cp,
                    new RelatedEntries($catalog, $ranker),
                ),
                $names,
                new InputLocale($names, new NameNormalizer(), new TypoTolerance(), ['fr', 'en'], 'en'),
                new InventoryAddTextPresenter($names, $standings),
                new AccountHint(
                    new SettingsFile(sys_get_temp_dir() . '/pogo-add-test-' . bin2hex(random_bytes(4)) . '.json'),
                ),
                new PokemonCompletion($catalog),
                new EvolvablePicker(
                    new FindEvolvableHandler($this->repository, $catalog, $ranker, $resolver),
                    $order,
                    $labels,
                    $names,
                ),
            ),
        );
        $tester->setInputs($inputs);
        $tester->execute([...$arguments, '--locale' => 'en'], ['interactive' => $interactive]);

        return $tester;
    }

    private static function species(string $id, int $dex, BaseStats $stats, ?string $evolution = null): Species
    {
        return new Species(
            new SpeciesId($id),
            new DexNumber($dex),
            $stats,
            true,
            evolutions: null === $evolution ? [] : [new SpeciesId($evolution)],
        );
    }
}
