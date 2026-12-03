<?php

declare(strict_types=1);

namespace App\UI\Cli\Command;

use App\Application\Inventory\ListInventory\ListInventoryHandler;
use App\Application\Inventory\ListInventory\ListInventoryQuery;
use App\Domain\Pokemon\Exception\InvalidIv;
use App\Infrastructure\Json\JsonValue;
use App\UI\Cli\Input\AccountOption;
use App\UI\Cli\Input\FloorOption;
use App\UI\Cli\Input\LeagueOption;
use App\UI\Cli\Presenter\InventoryJsonPresenter;
use App\UI\Cli\Presenter\InventoryOrder;
use App\UI\Cli\Presenter\InventoryTextPresenter;
use App\UI\Cli\Settings\AccountHint;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:inventory:list',
    aliases: ['inventory', 'inventory:list'],
    description: 'The Pokémon you keep, league by league, best first',
)]
final class InventoryListCommand extends Command
{
    public function __construct(
        private readonly ListInventoryHandler $handler,
        private readonly InventoryTextPresenter $text,
        private readonly InventoryJsonPresenter $json,
        private readonly AccountHint $hint,
        private readonly InventoryOrder $order,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption(
                'league',
                'l',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Only these leagues (repeatable): great, ultra, master, mega-great, mega-ultra, mega-master',
            )
            ->addOption('upgradable', 'u', InputOption::VALUE_NONE, 'Only what a trade at the floor can still beat')
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: text or json', 'text')
            ->addOption('locale', null, InputOption::VALUE_REQUIRED, 'Language of species names: fr or en')
            ->setHelp(<<<'HELP'
                Under a floor, each kept Pokémon is weighed, as the form its league ranks best,
                against every spread a trade at that floor can roll: each is as likely, so the
                share that beats it is the chance one trade does better, "1/3" for one in three.
                A tick means no trade can; yellow, that one rarely would (rarer than 1/10).

                The floor and the leagues default to the "pvp.floor" and "pvp.league" settings
                the wizard asks for.

                  <info>%command.full_name%</info>
                  <info>%command.full_name% -u</info>                  only what a trade can still improve
                  <info>%command.full_name% -l great --floor=lucky</info>
                HELP);
        FloorOption::addTo($this);
        AccountOption::addTo($this);
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $locale = JsonValue::asString($input->getOption('locale'));

        try {
            $result = $this->order->sorted(
                ($this->handler)(
                    new ListInventoryQuery(
                        LeagueOption::parse($input->getOption('league')),
                        AccountOption::parse($input),
                        floor: FloorOption::parse($input),
                        upgradable: true === $input->getOption('upgradable'),
                    ),
                ),
                $locale,
            );
        } catch (InvalidIv|\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        if ('json' === $input->getOption('format')) {
            $output->writeln($this->json->present($result, $locale));

            return Command::SUCCESS;
        }

        $this->text->present($io, $result, $locale);
        $this->hint->show($input, $io);

        return Command::SUCCESS;
    }
}
