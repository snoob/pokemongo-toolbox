<?php

declare(strict_types=1);

namespace App\UI\Cli\Command;

use App\Application\Inventory\AddToInventory\AddToInventoryCommand;
use App\Application\Inventory\AddToInventory\AddToInventoryHandler;
use App\Application\Inventory\AddToInventory\AddToInventoryResult;
use App\Application\Inventory\AddToInventory\AlreadyKept;
use App\Application\Inventory\AddToInventory\NothingToUpgrade;
use App\Application\Inventory\FindEvolvable\FindEvolvableQuery;
use App\Domain\Inventory\Exception\DuplicateEntry;
use App\Domain\Inventory\Model\Account;
use App\Domain\Pokemon\Exception\AmbiguousSpecies;
use App\Domain\Pokemon\Exception\InvalidIv;
use App\Domain\Pokemon\Exception\SpeciesNotFound;
use App\Domain\Pokemon\Model\IvSpread;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pvp\Exception\EvolvesOverCap;
use App\Domain\Pvp\Exception\IvMismatch;
use App\Domain\Pvp\Exception\RankOutOfRange;
use App\Domain\Pvp\Model\Cp;
use App\Domain\Pvp\Model\League;
use App\Infrastructure\Json\JsonValue;
use App\Infrastructure\Naming\InputLocale;
use App\Infrastructure\Naming\SpeciesNameResolver;
use App\UI\Cli\Input\AccountOption;
use App\UI\Cli\Input\EvolvablePicker;
use App\UI\Cli\Input\LeagueOption;
use App\UI\Cli\Input\PokemonCompletion;
use App\UI\Cli\Input\SpreadOrRankArgument;
use App\UI\Cli\Presenter\InventoryAddTextPresenter;
use App\UI\Cli\Settings\AccountHint;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:inventory:add',
    aliases: ['inventory:add'],
    description: 'Keep a Pokémon for a league by its IVs or their rank, or upgrade the one you keep',
)]
final class InventoryAddCommand extends Command
{
    public function __construct(
        private readonly AddToInventoryHandler $handler,
        private readonly SpeciesNameResolver $names,
        private readonly InputLocale $inputLocale,
        private readonly InventoryAddTextPresenter $presenter,
        private readonly AccountHint $hint,
        private readonly PokemonCompletion $completion,
        private readonly EvolvablePicker $evolvable,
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
                'league',
                InputArgument::OPTIONAL,
                'League to keep it for: ' . implode(', ', LeagueOption::names()),
                suggestedValues: LeagueOption::names(),
            )
            ->addArgument(
                'ivs|rank',
                InputArgument::OPTIONAL,
                'IVs as attack/defense/stamina, e.g. 1/15/14, or a number alone: their rank as the form ranked'
                . ' in the league, e.g. 6. The CP shown in the game may follow after "@", e.g. 6@815: a Pokémon'
                . ' powered up past what the league allows is then refused',
            )
            ->addOption('shadow', 's', InputOption::VALUE_NONE, 'Shadow form')
            ->addOption(
                'upgrade',
                'u',
                InputOption::VALUE_NONE,
                'Replace what it beats of its line in the league, or evolve the one you keep; without IVs,'
                . ' pick the kept Pokémon to evolve',
            )
            ->addOption('locale', null, InputOption::VALUE_REQUIRED, 'Language of species names: fr or en')
            ->setHelp(<<<'HELP'
                Keeps the Pokémon in hand for a league. It is ranked as the form of its family
                that league ranks best — a Dratini kept for the Great League counts as a
                Dragonair — and compared with what you already keep there. To keep it for
                two leagues, add it twice.

                A league keeps one Pokémon per line. The same form, or a form one you keep can
                become, is refused; <info>-u</info> replaces the one kept when the newcomer is better,
                or is the same Pokémon evolved. Never by worse. A form below one you keep is
                added beside it. With <info>-u</info> and no IVs, the kept Pokémon that can evolve into
                the one named is evolved, its IVs unchanged.

                Give its three IVs, or a number alone: the rank of its IVs as that form, at
                level 50 — the rank <info>inventory:list</info> shows. With the CP after <info>@</info>, a
                Pokémon already powered up past what the league allows once evolved is refused.

                  <info>%command.full_name% gengar great 1/15/14</info>
                  <info>%command.full_name% minidraco great 6@815</info>
                  <info>%command.full_name% 94 mega-great 1/15/14 -a snoob2555</info>
                  <info>%command.full_name% draco great 2/15/15 -u</info>
                  <info>%command.full_name% draco -u</info>
                HELP);
        AccountOption::addTo($this);
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $identifier = JsonValue::asString($input->getArgument('pokemon')) ?? '';
        try {
            $result = $this->add($input, $io, $identifier);

            if (null === $result) {
                return Command::FAILURE;
            }
        } catch (InvalidIv|\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        } catch (RankOutOfRange|EvolvesOverCap $e) {
            $io->error($this->presenter->refusal($e, $this->locale($input, $identifier, $e->form)));

            return Command::FAILURE;
        } catch (DuplicateEntry $e) {
            $io->warning(\sprintf('Already kept for the %s; nothing added.', $e->existing->league->label()));

            return Command::FAILURE;
        } catch (AlreadyKept|NothingToUpgrade $e) {
            [$message, $entries] = $this->presenter->lineRefusal($e, $this->locale($input, $identifier, $e->species));
            $io->error($message);
            $io->listing($entries);

            return Command::FAILURE;
        } catch (SpeciesNotFound|IvMismatch $e) {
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

        $locale = $this->locale($input, $identifier, $result->species);

        $this->presenter->present($io, $result, $locale);
        $this->hint->show($input, $io);

        return Command::SUCCESS;
    }

    /**
     * Null, the reason shown, when `-u` without IVs finds no kept Pokémon to evolve.
     */
    private function add(InputInterface $input, SymfonyStyle $io, string $identifier): ?AddToInventoryResult
    {
        $account = AccountOption::parse($input);
        $target = $this->target($input, $io, $identifier, $account);

        if (null === $target) {
            return null;
        }

        [$ivs, $cp, $league] = $target;

        return ($this->handler)(
            new AddToInventoryCommand(
                $identifier,
                $ivs,
                $league,
                $cp,
                true === $input->getOption('shadow'),
                $account,
                true === $input->getOption('upgrade'),
            ),
        );
    }

    /**
     * The IVs or rank to add, their CP, and the league: as typed, or, with `-u` and no
     * IVs, those of the kept Pokémon picked to evolve — null when there is none to take.
     *
     * @return array{IvSpread|positive-int, ?Cp, League}|null
     */
    private function target(InputInterface $input, SymfonyStyle $io, string $identifier, Account $account): ?array
    {
        $league = JsonValue::asString($input->getArgument('league'));
        $typed = JsonValue::asString($input->getArgument('ivs|rank'));

        if (null !== $typed) {
            return [
                ...SpreadOrRankArgument::withCp($typed),
                LeagueOption::one($league ?? throw new \InvalidArgumentException('Give the league before the IVs.')),
            ];
        }

        if (true !== $input->getOption('upgrade')) {
            throw new \InvalidArgumentException(
                'Give the league and the IVs or their rank; -u alone evolves a Pokémon you keep.',
            );
        }

        $line = $this->evolvable->pick(
            $input,
            $io,
            new FindEvolvableQuery(
                $identifier,
                null === $league ? null : LeagueOption::one($league),
                true === $input->getOption('shadow'),
                $account,
            ),
        );

        return null === $line ? null : [$line->entry->iv, null, $line->entry->league];
    }

    private function locale(InputInterface $input, string $identifier, Species $species): string
    {
        return JsonValue::asString($input->getOption('locale')) ?? $this->inputLocale->detect($identifier, $species);
    }
}
