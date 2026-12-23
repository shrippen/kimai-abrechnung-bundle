<?php

/**
 * CI: bills, undoes and reopens entries in a running Kimai and looks at the export flag in the database.
 *
 *   php dev/e2e/billing.php <base url> <admin password>      env: DATABASE_URL, KIMAI (directory)
 *
 * Every function test*() runs on fresh entries (World::reset()). dev/ci.sh starts this.
 */

require __DIR__ . '/Browser.php';
require __DIR__ . '/World.php';

/** Before any action exactly this entry is exported. */
const BEFORE = ['mia_billed'];
const UNDO_WINDOW = 900;

function same(mixed $expected, mixed $actual, string $what): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf("%s\n    expected %s\n    got      %s", $what, json_encode($expected), json_encode($actual)));
    }
}

/** Status of the answer and all exported entries at once: nothing else may have changed. */
function outcome(int $status, array $exported, array $answer, World $world): void
{
    same($status, $answer['status'], 'HTTP status');
    same($exported, $world->exported(), 'exported entries');
}

// ── The list ──

function testListShowsOnlyOpenEntries(World $world, Closure $as): void
{
    same($world->ids('ben_may', 'kim_may', 'mia_print', 'mia_april', 'mia_may'), $as('admin')->page()['ids'], 'open entries');
    same($world->ids('mia_billed'), $as('admin')->page('state=billed&performSearch=1')['ids'], 'billed entries');
}

function testPeriodKeepsItsBounds(World $world, Closure $as): void
{
    same($world->ids('ben_may', 'kim_may', 'mia_print', 'mia_may'), $as('admin')->page('period=2025-05&performSearch=1')['ids'], 'May');
    same($world->ids('mia_april'), $as('admin')->page('period=2025-04&performSearch=1')['ids'], 'April');
    same(5, count($as('admin')->page('period=2025&performSearch=1')['ids']), '2025');
    same([], $as('admin')->page('period=2024&performSearch=1')['ids'], '2024');
}

function testFilterNarrowsTheList(World $world, Closure $as): void
{
    $filters = [
        'customers[]=2' => ['ben_may', 'kim_may'],
        'users[]=' . $world->userId('mia') => ['mia_print', 'mia_april', 'mia_may'],
        'searchTerm=mia_may' => ['mia_may'],
        'order=DESC' => ['kim_may', 'ben_may', 'mia_print', 'mia_may', 'mia_april'],
        'orderBy=rate&order=DESC&customers[]=2' => ['ben_may', 'kim_may'],
        'orderBy=duration&customers[]=2' => ['kim_may', 'ben_may'],
        'orderBy=user&order=DESC&customers[]=2' => ['kim_may', 'ben_may'],
    ];
    foreach ($filters as $filter => $names) {
        same($world->ids(...$names), $as('admin')->page($filter . '&performSearch=1')['ids'], $filter);
    }
}

function testSumsMatchTheEntries(World $world, Closure $as): void
{
    $text = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($as('admin')->page()['body'])));

    // all: 11 h; Alpenblick: 4 + 1 h; Nordlicht: 1 + 2 + 3 h, of these "Webseite" 1 + 2 h
    foreach (['Alpenblick Test AG Oldest: 5/2/20255:00CHF 499.00', 'Nordlicht Test GmbH Oldest: 4/30/20256:00€480.50', 'Webseite 3:00€240.00', 'Broschüre 3:00€240.50', '11:00 in 5 entries', '€480.50 · CHF 499.00'] as $sum) {
        same(true, str_contains($text, $sum), "\"$sum\" on the page");
    }
}

function testOldestOpenEntryPerCustomer(World $world, Closure $as): void
{
    $oldest = function (string $filter) use ($as): array {
        preg_match_all('~Oldest: ([\d/]+)~', $as('admin')->page($filter . '&performSearch=1')['body'], $m);

        return $m[1];
    };

    // Alpenblick, Nordlicht; whatever the order of the list
    same(['5/2/2025', '4/30/2025'], $oldest('order=DESC'), 'all periods');
    same(['5/2/2025', '5/1/2025'], $oldest('period=2025-05'), 'May');

    // a billed entry is not open
    $as('admin')->set('mark', $world->ids('mia_april', 'mia_may'));
    same(['5/2/2025', '5/31/2025'], $oldest('state=all'), 'open and billed');
    same([], $oldest('state=billed'), 'billed');
}

function testListKeepsToTheTeam(World $world, Closure $as): void
{
    same($world->ids('mia_print', 'mia_april', 'mia_may'), $as('lead')->page()['ids'], 'entries of the team');
}

function testExportLinkShowsTheSameEntries(World $world, Closure $as): void
{
    foreach (['open', 'billed', 'all'] as $state) {
        $page = $as('admin')->page('period=2025-05&state=' . $state . '&performSearch=1');
        preg_match('~href="(/en/export/\?[^"]+)"~', $page['body'], $m);
        $export = $as('admin')->get(html_entity_decode($m[1] ?? 'no link'));

        preg_match_all('/data-timesheet="(\d+)"/', $export['body'], $rows);
        $ids = array_values(array_unique(array_map('intval', $rows[1])));
        sort($ids);
        sort($page['ids']);
        same($page['ids'], $ids, "Kimai's export for \"$state\"");
    }
}

function testMenuCountsOpenEntries(World $world, Closure $as): void
{
    // the entries of the unfiltered list, on every page
    same(['5', '5', '3', '1'], [$as('admin')->menuCount(), $as('admin')->menuCount('/en/timesheet/'), $as('lead')->menuCount(), $as('kim')->menuCount()], 'count');
    same('no menu item', $as('mia')->menuCount('/en/timesheet/'), 'without view_invoice');

    $as('kim')->set('mark', $world->ids('kim_may'));
    same('', $as('kim')->menuCount(), 'nothing open');
}

function testUpdateHintCanBeTurnedOff(World $world, Closure $as): void
{
    $version = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true)['version'];
    $hint = 'data-kpu-update="kimai-abrechnung" data-kpu-version="' . $version . '"';
    $shown = fn (string $user) => str_contains($as($user)->page()['body'], $hint);

    same([true, false], [$shown('admin'), $shown('lead')], 'on, only for the right "plugins"');

    same(302, $as('admin')->saveSetting('abrechnung.update_check', null)['status'], 'saved');
    same(false, $shown('admin'), 'turned off');

    $as('admin')->saveSetting('abrechnung.update_check', '1');
    same(true, $shown('admin'), 'turned on again');
}

function testCsvHoldsTheSumsOfTheList(World $world, Closure $as): void
{
    $head = "\u{FEFF}Customer,Project,Hours,Amount,Currency";
    $stand = '"Alpenblick Test AG",Messestand,5.00,499.00,CHF';
    $print = '"Nordlicht Test GmbH",Broschüre,3.00,240.50,EUR';

    same([$head, $stand, $print, '"Nordlicht Test GmbH",Webseite,3.00,240.00,EUR'], $as('admin')->csv(), 'all open');
    same([$head, $stand, $print, '"Nordlicht Test GmbH",Webseite,2.00,160.00,EUR'], $as('admin')->csv('period=2025-05&performSearch=1'), 'May');
    same([$head, $stand], $as('admin')->csv('customers[]=2&order=DESC&performSearch=1'), 'one customer');
    same([$head, '"Nordlicht Test GmbH",Webseite,1.00,80.00,EUR'], $as('admin')->csv('state=billed&performSearch=1'), 'billed');
}

function testCsvShowsNoMoreThanTheList(World $world, Closure $as): void
{
    same(3, count($as('lead')->csv()), 'lines of the team');
    same('"Alpenblick Test AG",Messestand,1.00,,CHF', $as('kim')->csv()[1], 'without view_rate');
    same(403, $as('mia')->get('/en/abrechnung/csv?performSearch=1')['status'], 'without view_invoice');
}

function testCsvNumberFormat(World $world, Closure $as): void
{
    $lines = [];
    foreach (['de', 'ar'] as $locale) {
        $world->setLocale('admin', $locale);
        $lines[] = $as('admin')->csv('customers[]=2&performSearch=1')[1];
    }
    $world->setLocale('admin', 'en');

    // Excel splits columns by ";" where the comma is the decimal separator; an Arabic "٫" is no number to it
    same(['"Alpenblick Test AG";Messestand;5,00;499,00;CHF', '"Alpenblick Test AG",Messestand,5.00,499.00,CHF'], $lines, 'lines');
}

function testCsvDefusesFormulas(World $world, Closure $as): void
{
    $world->renameProject('ben_may', '=HYPERLINK("http://example.test")');
    $line = $as('admin')->csv('customers[]=2&performSearch=1')[1];
    $world->renameProject('ben_may', 'Messestand');

    same('"Alpenblick Test AG","\' =HYPERLINK(""http://example.test"")",5.00,499.00,CHF', $line, 'line');
}

function testOldLinksStillWork(World $world, Closure $as): void
{
    $links = [
        'year=2025&month=5&customer=1&user=2' => 'performSearch=1&period=2025-05&customers%5B0%5D=1&users%5B0%5D=2',
        'year=2025' => 'performSearch=1&period=2025',
        'year=2025&month=05' => 'performSearch=1&period=2025-05',
        'year=2025&month=13' => 'performSearch=1&period=2025',
        'year=1969&month=5' => 'performSearch=1',
        'month=5' => 'performSearch=1',
    ];
    foreach ($links as $old => $new) {
        same('/en/abrechnung?' . $new, strstr($as('admin')->page($old)['location'], '/en/'), $old);
    }
}

function testWarnsOfEntriesWithoutAmount(World $world, Closure $as): void
{
    $warnings = fn (string $user, string $filter = '') => substr_count($as($user)->page($filter . '&performSearch=1')['body'], 'data-kpu-status="warning"');

    // mia_free costs nothing on purpose (not billable), so there is nothing to warn of yet
    same(0, $warnings('admin', 'state=all'), 'warnings');

    $world->dropRate('mia_may', 'mia_billed', 'kim_may');
    same([2, 2, 0, 1], [$warnings('admin'), $warnings('admin', 'state=all'), $warnings('admin', 'state=billed'), $warnings('lead')], 'warnings');
    same(0, $warnings('kim'), 'warning without view_rate');
    foreach (['en' => '2 open entries without an amount', 'de' => '2 offene Einträge ohne Betrag'] as $locale => $hint) {
        same(true, str_contains($as('admin')->get("/$locale/abrechnung?performSearch=1")['body'], $hint), $hint);
    }

    // billed all the same, the answer says so
    $answer = $as('admin')->set('mark', $world->ids('mia_april', 'mia_may'));
    outcome(200, ['mia_april', 'mia_may', 'mia_billed'], $answer, $world);
    same('2 entries marked as billed · 1 of them without an amount', $answer['json']['message'], 'message');
    same('1 entry marked as billed', $as('kim')->set('mark', $world->ids('kim_may'))['json']['message'], 'message without view_rate');
}

// ── Bill ──

function testButtonsCarryTheirOwnEntries(World $world, Closure $as): void
{
    $sets = [
        ['ben_may', 'kim_may'], ['ben_may', 'kim_may'], ['ben_may'], ['kim_may'],       // Alpenblick, Messestand
        ['mia_april', 'mia_may', 'mia_print'],                                          // Nordlicht
        ['mia_print'], ['mia_print'],                                                   // Broschüre
        ['mia_april', 'mia_may'], ['mia_april'], ['mia_may'],                           // Webseite
    ];
    $expected = array_map(fn (array $names) => $world->ids(...$names), $sets);

    $buttons = $as('admin')->buttons('mark', 'state=all&performSearch=1');
    // the page action comes twice: icon and phone menu
    foreach (array_splice($buttons, 0, 2) as $everything) {
        sort($everything);
        same($world->ids('mia_april', 'mia_may', 'mia_print', 'ben_may', 'kim_may'), $everything, 'bill all visible');
    }
    same($expected, $buttons, 'bill buttons');

    same(array_fill(0, 3, $world->ids('mia_billed')), $as('admin')->buttons('unmark', 'state=all&performSearch=1'), 'reopen buttons');
    same([], $as('lead')->buttons('unmark', 'state=all&performSearch=1'), 'reopen buttons without the right');
}

function testBillOneEntry(World $world, Closure $as): void
{
    $answer = $as('admin')->set('mark', $world->ids('mia_may'));

    outcome(200, ['mia_may', 'mia_billed'], $answer, $world);
    same($world->ids('mia_may'), $answer['json']['changed'], 'changed');
    same($world->ids('ben_may', 'kim_may', 'mia_print', 'mia_april'), $as('admin')->page()['ids'], 'list afterwards');
}

function testBillSeveralEntriesTwice(World $world, Closure $as): void
{
    $ids = $world->ids('mia_april', 'mia_may', 'ben_may');
    $exported = ['mia_april', 'mia_may', 'mia_billed', 'ben_may'];

    outcome(200, $exported, $as('admin')->set('mark', $ids), $world);

    // a second click changes nothing and offers no undo
    $again = $as('admin')->set('mark', $ids);
    outcome(200, $exported, $again, $world);
    same([[], null], [$again['json']['changed'], $again['json']['undo']], 'second click');
}

function testBillKeepsAmounts(World $world, Closure $as): void
{
    // Kimai calculates times and amounts anew whenever an entry is saved
    $world->forgetHourlyRate('mia_may');
    $world->setOddTimes('mia_print');
    $before = $world->amounts();
    $answer = $as('admin')->set('mark', $world->ids('mia_april', 'mia_may', 'mia_print', 'ben_may', 'kim_may'));
    same($before, $world->amounts(), 'amounts after billing');

    $as('admin')->undo($answer['json']['undo']);
    same($before, $world->amounts(), 'amounts after undo');
}

function testBillSkipsForeignEntries(World $world, Closure $as): void
{
    $answer = $as('lead')->set('mark', $world->ids('mia_may', 'ben_may'));

    outcome(200, ['mia_may', 'mia_billed'], $answer, $world);
    same(false, $answer['json']['success'], 'success');
    same($world->ids('ben_may'), $answer['json']['skipped'], 'skipped');

    outcome(422, ['mia_may', 'mia_billed'], $as('lead')->set('mark', $world->ids('ben_may')), $world);
}

function testBillNeedsPermission(World $world, Closure $as): void
{
    // mia may not even open the page
    same(403, $as('mia')->page()['status'], 'page without view_invoice');
    outcome(403, BEFORE, $as('mia')->set('mark', $world->ids('mia_may'), 'x'), $world);

    // kim may bill own entries, not those of others, and sees no amount
    $page = $as('kim')->page();
    same($world->ids('kim_may'), $page['ids'], 'own entries');
    same(false, str_contains($page['body'], '99.00'), 'amount visible without view_rate');
    outcome(200, ['mia_billed', 'kim_may'], $as('kim')->set('mark', $world->ids('kim_may', 'mia_may')), $world);
}

function testBillRefusesBadRequests(World $world, Closure $as): void
{
    $admin = $as('admin');
    $ids = $world->ids('mia_may');

    outcome(400, BEFORE, $admin->set('mark', $ids, 'wrong'), $world);
    outcome(400, BEFORE, $admin->set('toggle', $ids), $world);
    outcome(400, BEFORE, $admin->set('mark', []), $world);
    outcome(405, BEFORE, $admin->get('/en/abrechnung/mark?action=mark&ids[]=' . $ids[0]), $world);
}

function testBillWithoutJavaScript(World $world, Closure $as): void
{
    $filter = 'customers%5B0%5D=1&users%5B0%5D=2&searchTerm=abc&state=all&orderBy=duration&order=DESC&period=2025-05';
    $answer = $as('admin')->submitForm('action=mark&' . $filter, $world->ids('mia_may', 'mia_print'));

    outcome(302, ['mia_may', 'mia_print', 'mia_billed'], $answer, $world);
    same('/en/abrechnung?' . $filter . '&performSearch=1', strstr($answer['location'], '/en/'), 'redirect');

    // performSearch also without a filter: otherwise Kimai loads the saved default filter
    $answer = $as('admin')->submitForm('action=mark', $world->ids('mia_may'));
    same('/en/abrechnung?performSearch=1', strstr($answer['location'], '/en/'), 'redirect without a filter');
}

function testResultWithoutJavaScript(World $world, Closure $as): void
{
    $as('admin')->submitForm('action=mark', $world->ids('mia_may', 'mia_print'));
    same(true, str_contains($as('admin')->page()['body'], '2 entries marked as billed'), 'result on the page');
}

function testBillReportsWhatIsSaved(World $world, Closure $as): void
{
    // another plugin throws: for mia_april before Kimai saves the entry, for mia_may after it
    $world->failOnSave('mia_april', 'before');
    $world->failOnSave('mia_may', 'after');
    $answer = $as('admin')->set('mark', $world->ids('mia_april', 'mia_may', 'ben_may'));

    same(['mia_may', 'mia_billed', 'ben_may'], $world->exported(), 'exported entries');
    same($world->ids('mia_may', 'ben_may'), $answer['json']['changed'], 'changed');
    same($world->ids('mia_april'), $answer['json']['failed'], 'failed');

    // undo covers mia_may too, although the other plugin throws again
    $undone = $as('admin')->undo($answer['json']['undo']);
    same(BEFORE, $world->exported(), 'exported entries after undo');
    same([], $undone['json']['failed'], 'failed undo');
}

function testBillLeavesAFailedEntryAlone(World $world, Closure $as): void
{
    // the save of mia_may fails halfway; the save of ben_may must not write it along
    $world->forgetHourlyRate('mia_may');
    $world->failOnSave('mia_may', 'during');
    $before = $world->amounts();
    $answer = $as('admin')->set('mark', $world->ids('mia_may', 'ben_may'));

    same($world->ids('mia_may'), $answer['json']['failed'], 'failed');
    same(['mia_billed', 'ben_may'], $world->exported(), 'exported entries');
    same($before, $world->amounts(), 'amounts');
}

// ── Undo ──

function testUndoRestoresTheEntries(World $world, Closure $as): void
{
    // lead may not reopen, but undo what lead has just billed
    $undo = $as('lead')->set('mark', $world->ids('mia_april', 'mia_may'))['json']['undo'];

    outcome(200, BEFORE, $as('lead')->undo($undo), $world);
    outcome(410, BEFORE, $as('lead')->undo($undo), $world);
}

function testUndoOfReopening(World $world, Closure $as): void
{
    $undo = $as('admin')->set('unmark', $world->ids('mia_billed'))['json']['undo'];
    same([], $world->exported(), 'reopened');

    outcome(200, BEFORE, $as('admin')->undo($undo), $world);
}

function testUndoOnlyItsOwnEntries(World $world, Closure $as): void
{
    $undo = $as('admin')->set('mark', $world->ids('mia_april', 'mia_may'))['json']['undo'];
    $billed = ['mia_april', 'mia_may', 'mia_billed'];

    outcome(403, $billed, $as('admin')->undo($undo, $world->ids('mia_may', 'mia_billed')), $world);
    outcome(403, $billed, $as('admin')->undo($undo, [0]), $world);
    outcome(400, $billed, $as('admin')->undo($undo, [], 'wrong'), $world);
    outcome(200, ['mia_april', 'mia_billed'], $as('admin')->undo($undo, $world->ids('mia_may')), $world);
}

function testUndoOnlyForTheSameUser(World $world, Closure $as): void
{
    $undo = $as('admin')->set('mark', $world->ids('mia_may'))['json']['undo'];

    // another session does not know the action
    $foreign = ['token' => $as('lead')->token()] + $undo;
    outcome(410, ['mia_may', 'mia_billed'], $as('lead')->undo($foreign), $world);

    // same session, but the user changed
    $world->giveUndoAway();
    outcome(403, ['mia_may', 'mia_billed'], $as('admin')->undo($undo), $world);
}

function testUndoOnlyWithinTheWindow(World $world, Closure $as): void
{
    $undo = $as('admin')->set('mark', $world->ids('mia_may'))['json']['undo'];
    $world->ageUndo(UNDO_WINDOW - 60);
    outcome(200, BEFORE, $as('admin')->undo($undo), $world);

    $undo = $as('admin')->set('mark', $world->ids('mia_may'))['json']['undo'];
    $world->ageUndo(UNDO_WINDOW + 1);
    outcome(410, ['mia_may', 'mia_billed'], $as('admin')->undo($undo), $world);
}

function testUndoLeavesChangedEntries(World $world, Closure $as): void
{
    $undo = $as('admin')->set('mark', $world->ids('mia_april', 'mia_may'))['json']['undo'];
    $world->touch('mia_may');

    $answer = $as('admin')->undo($undo);
    outcome(200, ['mia_may', 'mia_billed'], $answer, $world);
    same($world->ids('mia_may'), $answer['json']['skipped'], 'skipped');

    $undo = $as('admin')->set('mark', $world->ids('mia_print'))['json']['undo'];
    $world->touch('mia_print');
    outcome(409, ['mia_may', 'mia_print', 'mia_billed'], $as('admin')->undo($undo), $world);

    $undo = $as('admin')->set('mark', $world->ids('ben_may'))['json']['undo'];
    $world->reopen('ben_may');
    outcome(409, ['mia_may', 'mia_print', 'mia_billed'], $as('admin')->undo($undo), $world);
}

function testUndoStillNeedsPermission(World $world, Closure $as): void
{
    // meanwhile the entry belongs to ben, whom lead does not lead
    $undo = $as('lead')->set('mark', $world->ids('mia_may'))['json']['undo'];
    $world->giveTo('mia_may', 'ben');

    outcome(409, ['mia_may', 'mia_billed'], $as('lead')->undo($undo), $world);
}

// ── Reopen ──

function testReopenBilledEntry(World $world, Closure $as): void
{
    outcome(200, [], $as('admin')->set('unmark', $world->ids('mia_billed', 'mia_may')), $world);
}

function testReopenNeedsPermission(World $world, Closure $as): void
{
    // lead may bill, but not reopen what was billed before
    $answer = $as('lead')->set('unmark', $world->ids('mia_billed'));

    outcome(422, BEFORE, $answer, $world);
    same($world->ids('mia_billed'), $answer['json']['skipped'], 'skipped');
}

// ── Check of old amounts ──

/** Output of the console command, without line breaks. */
function checkAmounts(string $locale): string
{
    exec(sprintf('php -d memory_limit=-1 %s/bin/console -n kimai:bundle:abrechnung:check-amounts --locale=%s 2>&1', escapeshellarg((string) getenv('KIMAI')), $locale), $lines, $status);
    same(0, $status, 'exit code, ' . implode("\n", $lines));

    return preg_replace('/\s+/', ' ', implode(' ', $lines));
}

function testCheckListsLostAmounts(World $world, Closure $as): void
{
    same(true, str_contains(checkAmounts('en'), '0 entries with an amount of 0'), 'nothing to find');

    // no rate at all, a fixed rate of 0 at the project, end = begin, reopened after billing
    $world->loseAmount('mia_may', ['hourly_rate' => 0]);
    $world->loseAmount('mia_print', ['hourly_rate' => null, 'fixed_rate' => 0, 'duration' => 0]);
    $world->loseAmount('ben_may', ['duration' => 0]);
    $world->loseAmount('kim_may', ['hourly_rate' => 0, 'exported' => 0]);
    // not from Kimai's calculation: 1 h at 80 €
    $world->loseAmount('mia_billed', []);
    $world->forgetHourlyRate('mia_april');
    $text = checkAmounts('de');

    $rows = [
        $world->id('ben_may') . ' Alpenblick Test AG Messestand 2025-05-02 0:00 0.00 CHF abgerechnet Dauer 0',
        $world->id('kim_may') . ' Alpenblick Test AG Messestand 2025-05-03 1:00 0.00 CHF offen Stundensatz 0',
        $world->id('mia_print') . ' Nordlicht Test GmbH Broschüre 2025-05-31 0:00 0.00 EUR abgerechnet Festpreis 0',
        $world->id('mia_may') . ' Nordlicht Test GmbH Webseite 2025-05-01 2:00 0.00 EUR abgerechnet Stundensatz 0',
        $world->id('mia_billed') . ' Nordlicht Test GmbH Webseite 2025-05-10 1:00 0.00 EUR abgerechnet unklar, Satz vorhanden',
    ];
    foreach (['5 Einträge', ...$rows, 'Einträge mit Betrag, aber ohne gespeicherten Satz: 1'] as $part) {
        same(true, str_contains($text, $part), "\"$part\" in: $text");
    }
}

function testCheckOnlyReads(World $world, Closure $as): void
{
    $world->loseAmount('mia_may', ['hourly_rate' => 0]);
    $before = $world->checksums();

    checkAmounts('en');
    same($before, $world->checksums(), 'checksums of all tables');
}

// ── Run ──

[, $base, $password] = $argv;
$world = new World((string) getenv('DATABASE_URL'));
$world->seed();

$browsers = [];
$as = function (string $user) use (&$browsers, $base, $password): Browser {
    return $browsers[$user] ??= new Browser($base, $user, $password);
};

$failed = 0;
foreach (get_defined_functions()['user'] as $function) {
    $test = (new ReflectionFunction($function))->getName();
    if (!str_starts_with($test, 'test')) {
        continue;
    }

    $world->reset();
    try {
        $test($world, $as);
        echo "ok $test\n";
    } catch (Throwable $problem) {
        $failed++;
        echo "FAIL $test: {$problem->getMessage()}\n";
    }
}

exit($failed === 0 ? 0 : 1);
