<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Candy\CandyInfo\CandyInfoResult;
use App\Application\Candy\CandyInfo\InHand;
use App\Application\Candy\CandyInfo\TradeOutcome;
use App\Application\Candy\CandyInfo\TransferOutcome;
use Symfony\Component\Console\Style\SymfonyStyle;

final readonly class CandyTradePresenter
{
    public function __construct(
        private TradeCellFormatter $cells,
    ) {}

    public function transfers(SymfonyStyle $io, CandyInfoResult $result): void
    {
        $io->section('Transfer');

        $headers = ['Level', 'Chance'];

        if (null !== $result->species) {
            $headers[] = 'CP';
        }

        $rows = [];

        foreach ($result->transfers as $transfer) {
            $rows[] = $this->transfer($transfer, $result->inHand);
        }

        $io->table($headers, $rows);
    }

    public function trades(SymfonyStyle $io, CandyInfoResult $result): void
    {
        $io->section('Trade');

        $inHand = $result->inHand;
        $headers = ['Distance', 'Chance', 'Better than a transfer'];

        if (null !== $result->species) {
            $headers[] = 'CP';
        }

        if (null !== $inHand) {
            $headers[] = \sprintf('Yours (level %s)', $inHand->level);
        }

        $rows = [];

        foreach ($result->trades as $trade) {
            $rows[] = $this->trade($trade, $result);
        }

        $io->table($headers, $rows);
        $io->text($this->notes($result));
    }

    /**
     * @return list<string>
     */
    private function transfer(TransferOutcome $transfer, ?InHand $inHand): array
    {
        $row = [
            \sprintf('%s – %s', $transfer->band->from, $transfer->band->to),
            Percent::format($transfer->band->odds->percent()),
        ];

        if (null !== $transfer->cp) {
            $row[] = \sprintf('%d – %d', $transfer->cp->min, $transfer->cp->max);
        }

        if ($transfer->band->from->value !== $inHand?->transfer->from->value) {
            return $row;
        }

        return array_map(static fn(string $cell): string => \sprintf('<options=bold>%s</>', $cell), $row);
    }

    /**
     * @return list<string>
     */
    private function trade(TradeOutcome $trade, CandyInfoResult $result): array
    {
        $row = [
            $this->cells->distance($trade->distance),
            $this->cells->odds($trade->distance),
            $this->cells->switch($trade),
        ];

        if (null !== $result->species) {
            $row[] = $this->cells->cp($trade);
        }

        if (null !== $result->inHand) {
            $row[] = $trade->forYours->value ?? '—';
        }

        return $row;
    }

    /**
     * @return list<string>
     */
    private function notes(CandyInfoResult $result): array
    {
        $notes = [
            '<comment>Under 100 km each trainer rolls on their own: one can get a Candy XL and the other not.</comment>',
        ];

        if (null !== $result->species && null === $result->inHand) {
            $notes[] = '<comment>Between the two CPs, the level depends on the IVs: give them with the CP, e.g. 1/15/14@1478.</comment>';
        }

        return $notes;
    }
}
