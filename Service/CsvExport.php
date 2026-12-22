<?php

namespace KimaiPlugin\AbrechnungBundle\Service;

use App\Utils\Duration;
use App\Utils\StringHelper;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The sums of the page as CSV, one line per project:
 *
 *   Customer,Project,Hours,Amount,Currency
 *   Nordlicht Test GmbH,Webseite,3.00,240.00,EUR
 */
final class CsvExport
{
    /** Excel reads umlauts only with it. */
    private const BYTE_ORDER_MARK = "\u{FEFF}";
    private const COLUMNS = ['abrechnung.csv.customer', 'abrechnung.csv.project', 'abrechnung.csv.hours', 'abrechnung.amount', 'abrechnung.csv.currency'];
    private const DECIMALS = 2;

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /**
     * @param array<int, array<string, mixed>> $groups from ItemGrouper::group()
     * @param string $locale number format of the user: with a decimal comma the columns are split by ";"
     */
    public function build(array $groups, string $locale): string
    {
        $symbol = (new \NumberFormatter($locale, \NumberFormatter::DECIMAL))->getSymbol(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);
        [$decimal, $delimiter] = $symbol === ',' ? [',', ';'] : ['.', ','];
        $number = fn (float $value) => number_format($value, self::DECIMALS, $decimal, '');
        $duration = new Duration();

        $file = fopen('php://memory', 'w+');
        fwrite($file, self::BYTE_ORDER_MARK);
        $write = fn (array $cells) => fputcsv($file, $cells, $delimiter, '"', '');

        $write(array_map(fn (string $key) => $this->translator->trans($key), self::COLUMNS));
        foreach ($groups as $group) {
            foreach ($group['projects'] as $project) {
                $write([
                    // names may start like a formula, e.g. "=1+1"
                    StringHelper::sanitizeDDE((string) $group['customer']->getName()),
                    StringHelper::sanitizeDDE((string) $project['project']->getName()),
                    $number($duration->formatDecimal($project['duration'])),
                    $project['rate_hidden'] ? '' : $number($project['amount']),
                    $group['currency'],
                ]);
            }
        }

        rewind($file);

        return (string) stream_get_contents($file);
    }
}
