<?php

namespace KimaiPlugin\AbrechnungBundle\Command;

use KimaiPlugin\AbrechnungBundle\Service\AmountCheck;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Lists entries whose amount version 1.1.1 or older may have set to 0. Only reads.
 *
 *   bin/console kimai:bundle:abrechnung:check-amounts --locale=de
 */
#[AsCommand(name: 'kimai:bundle:abrechnung:check-amounts', description: 'Lists entries whose amount may have been lost by billing (only reads)')]
final class CheckAmountsCommand extends Command
{
    private const COLUMNS = ['id', 'customer', 'project', 'date', 'duration', 'amount', 'state', 'reason', 'modified'];

    public function __construct(
        private readonly AmountCheck $check,
        private readonly TranslatorInterface $translator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('locale', null, InputOption::VALUE_REQUIRED, 'Language of the output: de or en', 'en');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $trans = fn (string $key, array $values = []) => $this->translator->trans('abrechnung.check.' . $key, $values, 'messages', $input->getOption('locale'));

        $entries = $this->check->findZeroAmounts();
        $io->section($trans('found', ['%count%' => \count($entries)]));
        if ($entries !== []) {
            $io->text($trans('reason'));
            $io->table(array_map(fn (string $column) => $trans('column.' . $column), self::COLUMNS), array_map(fn (array $entry) => $this->row($entry, $trans), $entries));
            $io->text($trans('ids', ['%ids%' => implode(',', array_column($entries, 'id'))]));
        }

        $io->section($trans('limits'));
        $io->text($trans('undetectable'));
        $io->text($trans('without_rate', ['%count%' => $this->check->countWithoutRate()]));

        return Command::SUCCESS;
    }

    /**
     * @param array<string, mixed> $entry see AmountCheck::findZeroAmounts()
     * @param callable(string): string $trans
     * @return string[] in the order of COLUMNS
     */
    private function row(array $entry, callable $trans): array
    {
        $minutes = intdiv((int) $entry['duration'], 60);

        return [
            (string) $entry['id'],
            $entry['customer'],
            $entry['project'],
            $entry['date']->format('Y-m-d'),
            sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60),
            sprintf('%.2f %s', $entry['rate'], $entry['currency']),
            $trans($entry['exported'] ? 'billed' : 'open'),
            $trans('reason.' . $entry['reason']),
            $entry['modified']?->format('Y-m-d H:i') ?? '–',
        ];
    }
}
