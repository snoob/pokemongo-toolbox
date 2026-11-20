<?php

declare(strict_types=1);

namespace App\UI\Cli\Command;

use App\Application\Pvp\RankPokemon\RankedSpreads;
use App\Application\Pvp\RankPokemon\RankPokemonResult;
use App\Application\Pvp\RankPokemon\SpreadsRanker;
use App\Domain\Pokemon\Exception\AmbiguousSpecies;
use App\Domain\Pokemon\Exception\InvalidIv;
use App\Domain\Pokemon\Exception\SpeciesNotFound;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pvp\Exception\IvMismatch;
use App\Domain\Pvp\Model\IvDeduction;
use App\Infrastructure\Json\JsonValue;
use App\Infrastructure\Naming\InputLocale;
use App\Infrastructure\Naming\SpeciesNameResolver;
use App\UI\Cli\Input\FloorOption;
use App\UI\Cli\Input\PokemonCompletion;
use App\UI\Cli\Input\RankPokemonQueryFactory;
use App\UI\Cli\Presenter\IvDeductionFormatter;
use App\UI\Cli\Presenter\PvpRankGridPresenter;
use App\UI\Cli\Presenter\PvpRankJsonPresenter;
use App\UI\Cli\Presenter\PvpRankTextPresenter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:pvp:rank',
    aliases: ['pvp'],
    description: 'PvP ranking of a Pokémon and everything it evolves into, and where its IVs place',
)]
final class PvpRankCommand extends Command
{
    private const int LISTED_CANDIDATES = 10;

    public function __construct(
        private readonly SpreadsRanker $ranker,
        private readonly PvpRankTextPresenter $text,
        private readonly PvpRankJsonPresenter $json,
        private readonly PvpRankGridPresenter $grid,
        private readonly SpeciesNameResolver $names,
        private readonly InputLocale $inputLocale,
        private readonly RankPokemonQueryFactory $queries,
        private readonly IvDeductionFormatter $deductions,
        private readonly PokemonCompletion $completion,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addArgument(
                'pokemon',
                InputArgument::REQUIRED,
                'French name, English name or Pokédex number',
                suggestedValues: $this->completion->suggest(...),
            )
            ->addArgument(
                'ivs',
                InputArgument::OPTIONAL | InputArgument::IS_ARRAY,
                'IVs as attack/defense/stamina, e.g. 1/15/14, and the CP shown in the game after "@",'
                . ' e.g. 1/x/14@1478: it checks the IVs, settles those typed "x" and greys the leagues'
                . ' already passed. Several spreads are weighed side by side',
            )
            ->addOption(
                'league',
                'l',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'League: great, ultra, master, mega-great, mega-ultra, mega-master'
                . ' (defaults to the three matching the species)',
            )
            ->addOption('shadow', null, InputOption::VALUE_NONE, 'Use the shadow form')
            ->addOption('mega1', null, InputOption::VALUE_NONE, 'Rank the megas at Mega Level 1')
            ->addOption('mega2', null, InputOption::VALUE_NONE, 'Rank the megas at Mega Level 2')
            ->addOption('mega3', null, InputOption::VALUE_NONE, 'Rank the megas at Mega Level 3 (default)')
            ->addOption(
                'mega4',
                null,
                InputOption::VALUE_NONE,
                'Rank the megas at Mega Level 4 (Super Mega: +2 levels)',
            );
        FloorOption::addTo($this);
        $this
            ->addOption('best-buddy', 'b', InputOption::VALUE_NONE, 'Allow level 51 (Best Buddy)')
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: text or json', 'text')
            ->addOption(
                'locale',
                null,
                InputOption::VALUE_REQUIRED,
                'Language of Pokémon and move names: fr or en (defaults to the language you typed)',
            )
            ->setHelp(<<<'HELP'
                Examples:

                  <info>%command.full_name% ectoplasma</info>            Gengar, then Mega Gengar in the Mega Editions
                  <info>%command.full_name% 94 1/15/14</info>            + where those IVs place among the 4096
                  <info>%command.full_name% ralts 1/15/14</info>         Ralts and all it becomes, with the CP to stop at
                  <info>%command.full_name% gengar --league=great</info> a single league, megas left out
                  <info>%command.full_name% azurill --floor=best</info>  the best a Best Friend trade can give
                  <info>%command.full_name% 94 1/x/14@1478</info>        the defense deduced from the CP after "@"
                  <info>%command.full_name% marill 0/15/15 2/14/15 4/13/14</info>  several spreads side by side
                  <info>%command.full_name% marill 0/15/15@187 5/15/14@410</info>  each checked by its own CP

                --floor takes a number from 0 to 15, or the source the Pokémon comes from:

                  wild 0 · good 1 · great 2 · ultra 3 (friend trades) · weather 4 (boosted catch)
                  best 5 (Best Friend trade) · shadow, giovanni 6 · raid, egg, research 10 · lucky 12
                HELP);
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $queries = $this->queries->all($input);
            $spreads = ($this->ranker)($queries);
        } catch (IvMismatch $e) {
            $io->error($e->getMessage());

            if ([] !== $e->candidates) {
                $io->listing($this->candidates($e->candidates));
            }

            return Command::INVALID;
        } catch (InvalidIv|\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        } catch (SpeciesNotFound $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        } catch (AmbiguousSpecies $e) {
            $io->error(\sprintf('"%s" matches several forms.', $e->identifier));
            $locale = JsonValue::asString($input->getOption('locale'));

            $io->listing(array_map(fn(Species $s): string => \sprintf(
                '%s (%s)',
                $this->names->name($s, $locale),
                $s->id->value,
            ), $e->candidates));

            return Command::FAILURE;
        }

        $results = $spreads->results();

        // Every CP refused: no grid is left to show, only what each said.
        if ([] === $results) {
            foreach ($spreads->refused() as $refused) {
                $io->error(\sprintf('%s: %s', $refused->typed(), $refused->reason->getMessage()));
            }

            return Command::INVALID;
        }

        // No explicit choice: let the language of the question decide the language of
        // the answer.
        $locale = JsonValue::asString($input->getOption('locale')) ?? $this->inputLocale->detect(
            $queries[0]->identifier,
            $results[0]->asked,
        );

        $this->render($input, $output, $io, $spreads, $results, $locale);

        // A refused spread still fails the run, so a script sees it.
        return [] === $spreads->refused() ? Command::SUCCESS : Command::INVALID;
    }

    /**
     * @param non-empty-list<RankPokemonResult> $results the spreads that were ranked
     */
    private function render(
        InputInterface $input,
        OutputInterface $output,
        SymfonyStyle $io,
        RankedSpreads $spreads,
        array $results,
        ?string $locale,
    ): void {
        $single = 1 === \count($spreads->rows);

        if ('json' === $input->getOption('format')) {
            $output->writeln(
                $single ? $this->json->present($results[0], $locale) : $this->json->presentAll($spreads->rows, $locale),
            );

            return;
        }

        // Several spreads only compare side by side: the full tables would repeat once
        // per spread.
        $single
            ? $this->text->present($io, $results[0], $locale)
            : $this->grid->present($io, $spreads->rows, $results, $locale);
    }

    /**
     * Two unknown IVs can leave dozens of spreads: the first few say enough.
     *
     * @param list<IvDeduction> $candidates
     *
     * @return list<string>
     */
    private function candidates(array $candidates): array
    {
        $lines = array_map($this->deductions->candidate(...), \array_slice($candidates, 0, self::LISTED_CANDIDATES));

        if (\count($candidates) > self::LISTED_CANDIDATES) {
            $lines[] = \sprintf('… and %d more', \count($candidates) - self::LISTED_CANDIDATES);
        }

        return $lines;
    }
}
