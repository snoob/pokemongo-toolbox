<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cli;

use App\Application\Pvp\RankPokemon\RankPokemonQuery;
use App\Domain\Pokemon\Model\IvPattern;
use App\UI\Cli\Input\FloorOption;
use App\UI\Cli\Input\RankPokemonQueryFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

final class RankPokemonQueryFactoryTest extends TestCase
{
    public function testSeveralSpreadsMakeOneQueryEachInTheOrderTyped(): void
    {
        $queries = $this->queries(['ivs' => ['0/15/15', '5/15/14'], '--floor' => 'best']);

        self::assertCount(2, $queries);
        self::assertEquals(new IvPattern(0, 15, 15), $queries[0]->iv);
        self::assertEquals(new IvPattern(5, 15, 14), ($queries[1] ?? null)?->iv);
        self::assertSame(5, ($queries[1] ?? null)?->floor?->minimum, 'every spread shares the other options');
    }

    public function testWithoutIvsThereIsOneQuery(): void
    {
        $queries = $this->queries([]);

        self::assertCount(1, $queries);
        self::assertNull($queries[0]->iv);
    }

    public function testEachSpreadCarriesTheCpTypedAfterIt(): void
    {
        $queries = $this->queries(['ivs' => ['0/15/15@342', '5/x/14@410', '15/15/15']]);

        self::assertSame(342, $queries[0]->cp?->value);
        self::assertEquals(new IvPattern(5, null, 14), ($queries[1] ?? null)?->iv);
        self::assertSame(410, ($queries[1] ?? null)?->cp?->value);
        self::assertNull(($queries[2] ?? null)?->cp, 'a spread without "@" has no CP');
    }

    public function testACpWithoutIvsIsRefused(): void
    {
        try {
            $this->queries(['ivs' => ['@1478']]);
            self::fail('it must be refused');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('type them before it', $e->getMessage());
        }
    }

    public function testACpThatIsNoNumberIsRefused(): void
    {
        try {
            $this->queries(['ivs' => ['1/15/14@abc']]);
            self::fail('it must be refused');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('Cannot read a CP from "abc"', $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return non-empty-list<RankPokemonQuery>
     */
    private function queries(array $parameters): array
    {
        $command = new Command('pvp');
        $command
            ->addArgument('pokemon', InputArgument::REQUIRED)
            ->addArgument('ivs', InputArgument::OPTIONAL | InputArgument::IS_ARRAY)
            ->addOption('league', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY)
            ->addOption('shadow', null, InputOption::VALUE_NONE)
            ->addOption('best-buddy', null, InputOption::VALUE_NONE);

        for ($level = 1; $level <= 4; ++$level) {
            $command->addOption('mega' . $level, null, InputOption::VALUE_NONE);
        }

        FloorOption::addTo($command);

        return new RankPokemonQueryFactory()->all(new ArrayInput([
            'pokemon' => 'marill',
            ...$parameters,
        ], $command->getDefinition()));
    }
}
