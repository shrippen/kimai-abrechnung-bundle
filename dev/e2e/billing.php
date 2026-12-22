<?php

/**
 * CI: bills, undoes and reopens entries in a running Kimai and looks at the export flag in the database.
 *
 *   php dev/e2e/billing.php <base url> <admin password>      env: DATABASE_URL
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
    same([], $as('admin')->page('period=2024&performSearch=1')['ids'], '2024');
}

function testSumsMatchTheEntries(World $world, Closure $as): void
{
    $body = $as('admin')->page()['body'];
    foreach (['€480.50', 'CHF 499.00', '€240.00', '€240.50'] as $sum) {
        same(true, str_contains(str_replace("\u{a0}", ' ', html_entity_decode($body)), $sum), "sum $sum on the page");
    }
}

function testListKeepsToTheTeam(World $world, Closure $as): void
{
    same($world->ids('mia_print', 'mia_april', 'mia_may'), $as('lead')->page()['ids'], 'entries of the team');
}

// ── Bill ──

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
