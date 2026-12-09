<?php

declare(strict_types=1);

namespace App\UI\Cli\Command;

use App\Application\Candy\CandyInfo\CandyInfoHandler;
use App\Application\Candy\CandyInfo\CandyInfoQuery;
use App\Domain\Pokemon\Exception\AmbiguousSpecies;
use App\Domain\Pokemon\Exception\InvalidIv;
use App\Domain\Pokemon\Exception\SpeciesNotFound;
use App\Domain\Pokemon\Model\IvPattern;
use App\Domain\Pvp\Exception\IvMismatch;
use App\Infrastructure\Json\JsonValue;
use App\Infrastructure\Naming\InputLocale;
use App\UI\Cli\Input\CpSuffix;
use App\UI\Cli\Input\PokemonCompletion;
use App\UI\Cli\Presenter\CandyInfoJsonPresenter;
use App\UI\Cli\Presenter\CandyInfoTextPresenter;
use App\UI\Cli\Presenter\PvpRankErrorPresenter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:candy:info',
    aliases: ['candy'],
    description: 'Odds of a Candy XL from a transfer or a trade, and the CP where one beats the other',
)]
final class CandyInfoCommand extends Command
{
    public function __construct(
        private readonly CandyInfoHandler $handler,
        private readonly CandyInfoTextPresenter $text,
        private readonly CandyInfoJsonPresenter $json,
        private readonly PvpRankErrorPresenter $errors,
        private readonly InputLocale $inputLocale,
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
                InputArgument::OPTIONAL,
                'French name, English name or Pokédex number: adds the CP of each level band and where to switch',
                suggestedValues: $this->completion->suggest(...),
            )
            ->addArgument(
                'ivs',
                InputArgument::OPTIONAL,
                'IVs and the CP shown in the game after "@", e.g. 1/15/14@1478 ("x" for an IV to deduce):'
                . ' gives its level, and whether to trade or transfer it',
            )
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: text or json', 'text')
            ->addOption(
                'locale',
                null,
                InputOption::VALUE_REQUIRED,
                'Language of the Pokémon name: fr or en (defaults to the language you typed)',
            )
            ->setHelp(<<<'HELP'
                The chance of a Candy XL, without any season bonus:

                  transfer  by the Pokémon's level, from 1/40 under level 15 to 3/4 from 31
                  trade     by the distance between where both Pokémon were caught,
                            and the level from which a transfer pays better

                Examples:

                  <info>%command.full_name%</info>
                  <info>%command.full_name% ectoplasma</info>      the CP of each band, and where to switch
                  <info>%command.full_name% gengar 1/15/14@1478</info>  its level, and trade or transfer at each distance
                  <info>%command.full_name% 94 --format=json</info>
                HELP);
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $pokemon = JsonValue::asString($input->getArgument('pokemon'));
        $locale = JsonValue::asString($input->getOption('locale'));

        try {
            $result = ($this->handler)($this->query($pokemon, JsonValue::asString($input->getArgument('ivs'))));
        } catch (IvMismatch $e) {
            $this->errors->mismatch($io, $e);

            return Command::INVALID;
        } catch (InvalidIv|\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        } catch (SpeciesNotFound $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        } catch (AmbiguousSpecies $e) {
            $this->errors->ambiguous($io, $e, $locale);

            return Command::FAILURE;
        }

        if (null === $locale && null !== $pokemon && null !== $result->species) {
            $locale = $this->inputLocale->detect($pokemon, $result->species->species);
        }

        'json' === $input->getOption('format')
            ? $output->writeln($this->json->present($result, $locale))
            : $this->text->present($io, $result, $pokemon, $locale);

        return Command::SUCCESS;
    }

    private function query(?string $pokemon, ?string $typed): CandyInfoQuery
    {
        if (null === $typed) {
            return new CandyInfoQuery($pokemon);
        }

        [$ivs, $cp] = CpSuffix::split($typed);

        if (null === $cp) {
            throw new \InvalidArgumentException(\sprintf(
                'Type the CP shown in the game after the IVs, e.g. %s@1478: it gives the level.',
                $ivs,
            ));
        }

        return new CandyInfoQuery($pokemon, IvPattern::fromString($ivs), $cp);
    }
}
