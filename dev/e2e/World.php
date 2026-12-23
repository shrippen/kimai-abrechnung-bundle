<?php

/**
 * Invented test data in an empty Kimai, and a direct look at what is stored.
 *
 *   admin  super admin, sees and may do everything
 *   lead   leads team "Studio" (mia); may bill, may not reopen
 *   mia    in the team, no access to billing
 *   ben    in another team
 *   kim    in no team; may bill own entries only, sees no amounts
 */
final class World
{
    private const PEOPLE = ['lead' => 'ROLE_TEAMLEAD', 'mia' => 'ROLE_USER', 'ben' => 'ROLE_USER', 'kim' => 'ROLE_OWNONLY'];
    /** team => members; lead leads */
    private const TEAMS = ['Studio' => ['lead', 'mia'], 'Messebau' => ['ben']];
    private const CUSTOMERS = [1 => ['Nordlicht Test GmbH', 'EUR'], 2 => ['Alpenblick Test AG', 'CHF']];
    private const PROJECTS = [1 => [1, 'Webseite'], 2 => [1, 'Broschüre'], 3 => [2, 'Messestand']];

    // name => [user, project, begin (UTC), hours, rate, exported, billable]; hours null = still running
    private const ENTRIES = [
        'mia_april' => ['mia', 1, '2025-04-30 08:00', 1, 80.0, 0, 1],
        'mia_may' => ['mia', 1, '2025-05-01 08:00', 2, 160.0, 0, 1],
        'mia_print' => ['mia', 2, '2025-05-31 20:00', 3, 240.5, 0, 1],
        'mia_billed' => ['mia', 1, '2025-05-10 08:00', 1, 80.0, 1, 1],
        'mia_free' => ['mia', 1, '2025-05-11 08:00', 1, 0.0, 0, 0],
        'mia_running' => ['mia', 1, '2025-05-12 08:00', null, 0.0, 0, 1],
        'ben_may' => ['ben', 3, '2025-05-02 08:00', 4, 400.0, 0, 1],
        'kim_may' => ['kim', 3, '2025-05-03 08:00', 1, 99.0, 0, 1],
    ];

    private PDO $pdo;
    /** @var array<string, int> */
    private array $ids = [];

    public function __construct(string $databaseUrl)
    {
        $url = parse_url($databaseUrl);
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $url['host'], $url['port'] ?? 3306, ltrim($url['path'], '/'));
        $this->pdo = new PDO($dsn, urldecode($url['user']), urldecode($url['pass'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** Needs the user "admin"; everyone gets the admin's password. */
    public function seed(): void
    {
        $this->seedPeople();

        foreach (self::CUSTOMERS as $id => [$name, $currency]) {
            $this->run('INSERT INTO kimai2_customers (id, name, visible, country, currency, timezone) VALUES (?, ?, 1, "DE", ?, "UTC")', [$id, $name, $currency]);
        }
        foreach (self::PROJECTS as $id => [$customer, $name]) {
            $this->run('INSERT INTO kimai2_projects (id, customer_id, name, visible) VALUES (?, ?, ?, 1)', [$id, $customer, $name]);
        }
        $this->run('INSERT INTO kimai2_activities (id, name, visible) VALUES (1, "Gestaltung", 1)');

        $this->reset();
    }

    /** Puts the entries back to how ENTRIES says, with new ids. */
    public function reset(): void
    {
        $this->run('DELETE FROM kimai2_timesheet');
        foreach (self::ENTRIES as $name => [$user, $project, $begin, $hours, $rate, $exported, $billable]) {
            $seconds = $hours === null ? null : $hours * 3600;
            $end = $seconds === null ? null : date('Y-m-d H:i:s', strtotime($begin . ' UTC') + $seconds);
            $this->run(
                'INSERT INTO kimai2_timesheet (user, activity_id, project_id, start_time, end_time, duration, rate, hourly_rate, exported, billable, timezone, date_tz, description, modified_at)
                 SELECT id, 1, ?, ?, ?, ?, ?, ?, ?, ?, "UTC", DATE(?), ?, "2025-06-01" FROM kimai2_users WHERE username = ?',
                [$project, $begin, $end, $seconds, $rate, $hours === null ? null : $rate / $hours, $exported, $billable, $begin, 'Entry ' . $name, $user]
            );
            $this->ids[$name] = (int) $this->pdo->lastInsertId();
        }
    }

    public function id(string $name): int
    {
        return $this->ids[$name];
    }

    /**
     * @return int[]
     */
    public function ids(string ...$names): array
    {
        return array_map($this->id(...), $names);
    }

    /**
     * Names of all entries that are exported in the database now, in the order of ENTRIES.
     *
     * @return string[]
     */
    public function exported(): array
    {
        $ids = $this->run('SELECT id FROM kimai2_timesheet WHERE exported = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

        return array_map(fn (mixed $id) => (string) array_search((int) $id, $this->ids, true), $ids);
    }

    /**
     * @return array<int, array<string, mixed>> times and amounts of every entry
     */
    public function amounts(): array
    {
        return $this->run('SELECT id, start_time, end_time, duration, rate, internal_rate, hourly_rate, fixed_rate, billable FROM kimai2_timesheet ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * What billing with version 1.1.1 left of entries that had an amount.
     *
     * @param array<string, int|null> $values column => value
     */
    public function loseAmount(string $name, array $values): void
    {
        foreach ($values + ['rate' => 0, 'exported' => 1] as $column => $value) {
            $this->run('UPDATE kimai2_timesheet SET ' . $column . ' = ? WHERE id = ?', [$value, $this->id($name)]);
        }
    }

    /**
     * @return array<string, string|null> table => checksum of its content, for every table
     */
    public function checksums(): array
    {
        $tables = $this->run('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

        return $this->run('CHECKSUM TABLE ' . implode(', ', $tables))->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** Another plugin throws "before", "during" (once) or "after" Kimai saves the entry, see FailingBundle. */
    public function failOnSave(string $name, string $moment): void
    {
        $this->run('UPDATE kimai2_timesheet SET description = ? WHERE id = ?', ['fail ' . $moment, $this->id($name)]);
    }

    /** Somebody else changes the entry later on. */
    public function touch(string $name): void
    {
        $this->run('UPDATE kimai2_timesheet SET description = "changed", modified_at = modified_at + INTERVAL 5 SECOND WHERE id = ?', [$this->id($name)]);
    }

    /** Somebody reopens the entry within the same second, so modified_at does not show it. */
    public function reopen(string $name): void
    {
        $this->run('UPDATE kimai2_timesheet SET exported = 0 WHERE id = ?', [$this->id($name)]);
    }

    /** Hands the entry to another user, without a trace in modified_at. */
    public function giveTo(string $name, string $user): void
    {
        $this->run('UPDATE kimai2_timesheet SET user = (SELECT id FROM kimai2_users WHERE username = ?) WHERE id = ?', [$user, $this->id($name)]);
    }

    /** Nobody has set an hourly rate. */
    public function dropRate(string ...$names): void
    {
        foreach ($names as $name) {
            $this->run('UPDATE kimai2_timesheet SET rate = 0, hourly_rate = 0 WHERE id = ?', [$this->id($name)]);
        }
    }

    /** Like an import: an amount without the hourly rate it came from. */
    public function forgetHourlyRate(string $name): void
    {
        $this->run('UPDATE kimai2_timesheet SET hourly_rate = NULL WHERE id = ?', [$this->id($name)]);
    }

    /** Like an import: seconds in the times, and a duration that is not end minus begin. */
    public function setOddTimes(string $name): void
    {
        $this->run('UPDATE kimai2_timesheet SET start_time = start_time + INTERVAL 7 SECOND, end_time = end_time + INTERVAL 42 SECOND, duration = 5400 WHERE id = ?', [$this->id($name)]);
    }

    public function renameProject(string $entry, string $name): void
    {
        $this->run('UPDATE kimai2_projects SET name = ? WHERE id = ?', [$name, self::ENTRIES[$entry][1]]);
    }

    /** Language and formats of the user's pages. */
    public function setLocale(string $user, string $locale): void
    {
        $this->run('REPLACE INTO kimai2_user_preferences (user_id, name, value) VALUES (?, "locale", ?)', [$this->userId($user), $locale]);
    }

    public function userId(string $user): int
    {
        return (int) $this->run('SELECT id FROM kimai2_users WHERE username = ?', [$user])->fetchColumn();
    }

    /** Lets every undo entry of every session look $seconds older. */
    public function ageUndo(int $seconds): void
    {
        $this->patchUndo('/(s:2:"at";i:)(\d+)/', fn (array $m) => $m[1] . ((int) $m[2] - $seconds));
    }

    /** Makes every undo entry belong to another user. */
    public function giveUndoAway(): void
    {
        $this->patchUndo('/(s:4:"user";i:)(\d+)/', fn (array $m) => $m[1] . ((int) $m[2] + 1));
    }

    /**
     * Sessions live in the database, PHP-serialized; integers carry no length, so they can be replaced in place.
     */
    private function patchUndo(string $pattern, callable $replace): void
    {
        $patched = 0;
        foreach ($this->run('SELECT id, data FROM kimai2_sessions WHERE data LIKE "%abrechnung.undo.%"')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $data = preg_replace_callback($pattern, $replace, $row['data'], -1, $count);
            $this->run('UPDATE kimai2_sessions SET data = ? WHERE id = ?', [$data, $row['id']]);
            $patched += $count;
        }
        if ($patched === 0) {
            throw new RuntimeException('no undo entry in any session');
        }
    }

    private function seedPeople(): void
    {
        foreach (self::PEOPLE as $name => $role) {
            $this->run(
                'INSERT INTO kimai2_users (username, email, password, enabled, roles, registration_date) SELECT ?, ?, password, 1, ?, NOW() FROM kimai2_users WHERE username = "admin"',
                [$name, $name . '@example.test', serialize([$role])]
            );
        }

        // The tour done and UTC for everyone: otherwise every page redirects to /wizard/intro
        $this->run('INSERT INTO kimai2_user_preferences (user_id, name, value) SELECT id, "__wizards__", "intro,profile" FROM kimai2_users');
        $this->run('REPLACE INTO kimai2_user_preferences (user_id, name, value) SELECT id, "timezone", "UTC" FROM kimai2_users');

        $this->run('INSERT INTO kimai2_roles (id, name) VALUES (1, "ROLE_OWNONLY")');
        foreach (['view_invoice', 'edit_export_own_timesheet'] as $permission) {
            $this->run('INSERT INTO kimai2_roles_permissions (role_id, permission, allowed) VALUES (1, ?, 1)', [$permission]);
        }

        foreach (self::TEAMS as $team => $members) {
            $this->run('INSERT INTO kimai2_teams (name) VALUES (?)', [$team]);
            $id = $this->pdo->lastInsertId();
            foreach ($members as $name) {
                $this->run('INSERT INTO kimai2_users_teams (user_id, team_id, teamlead) SELECT id, ?, username = "lead" FROM kimai2_users WHERE username = ?', [$id, $name]);
            }
        }
    }

    /**
     * @param array<int, mixed> $values
     */
    private function run(string $sql, array $values = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);

        return $statement;
    }
}
