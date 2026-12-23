# Changelog

Release notes, newest first. Each section is the text of the release on Gitea and GitHub and the
entry in `#changes` on the landing page (`docs/index.html`).

## [1.2.0] — 2026-12-22

### English

Entries without an amount stand out, the sums can be downloaded, and the menu shows what is still open.

#### New
- Open entries with an amount of 0 carry a warning, and the message after billing names them:
  usually a rate is missing. They can be billed all the same. Only users who may see amounts get the
  warning.
- Each customer shows the date of the oldest open entry.
- "Download as CSV" saves the sums per project (customer, project, hours, amount, currency) with the
  filter and the rights of the page.
- The menu item shows the number of open entries.
- System admins see a notice when a newer version is out.
- `bin/console kimai:bundle:abrechnung:check-amounts` lists entries whose amount may have fallen to 0 with
  an older version. It only reads, and its output says what it cannot find. In Docker run it with
  `docker exec -u www-data`, otherwise Kimai may answer with error 500. Comparing with a backup (in
  German): https://github.com/shrippen/kimai-abrechnung-bundle/blob/main/docs/abrechnung.md

#### Fixed
- Billing never changes times or amounts. Kimai calculated them anew: an entry with an amount but
  without an hourly rate, for example an imported one, became 0 or another amount. Amounts already
  changed do not come back.
- Without JavaScript, the list keeps its sorting after billing, and a saved default filter no longer
  replaces the one in use.
- If another plugin fails while an entry is saved, the message and "Undo" follow what is really
  stored. Before, a billed entry could be called "not saved".

#### Note
- For the notice, the browser of users with the right `plugins` asks
  `https://shrippen.github.io/versions.json`, at most once a day. GitHub sees the IP address of the user and the address
  of this Kimai. Turn it off under "System › Settings › Billing".
- An "Undo" that is still open during the update can no longer be used. Reopening the entries under
  status "Billed" needs the right `edit_exported_timesheet`, which only admins have by default; so
  finish open ones before the update.

All changes: https://github.com/shrippen/kimai-abrechnung-bundle/compare/v1.1.1...v1.2.0

### Deutsch

Einträge ohne Betrag fallen auf, die Summen lassen sich herunterladen, und das Menü zeigt, was noch offen ist.

#### Neu
- Offene Einträge mit Betrag 0 tragen eine Warnung, und die Meldung nach dem Abrechnen nennt sie:
  Meist fehlt ein Stundensatz. Abrechnen lassen sie sich trotzdem. Die Warnung sieht nur, wer
  Beträge sehen darf.
- Jeder Kunde zeigt das Datum des ältesten offenen Eintrags.
- „Als CSV herunterladen“ speichert die Summen je Projekt (Kunde, Projekt, Stunden, Betrag, Währung)
  mit Filter und Rechten der Seite.
- Der Menüpunkt zeigt die Anzahl offener Einträge.
- System-Admins sehen einen Hinweis, wenn es eine neuere Version gibt.
- `bin/console kimai:bundle:abrechnung:check-amounts --locale=de` listet Einträge, deren Betrag mit einer
  älteren Version auf 0 gefallen sein kann. Der Befehl liest nur und sagt, was er nicht findet. In
  Docker mit `docker exec -u www-data` starten, sonst antwortet Kimai womöglich mit Fehler 500. Vergleich
  mit einer Sicherung: https://github.com/shrippen/kimai-abrechnung-bundle/blob/main/docs/abrechnung.md

#### Behoben
- Abrechnen ändert nie Zeiten oder Beträge. Kimai rechnete sie neu: Ein Eintrag mit Betrag, aber ohne
  Stundensatz, zum Beispiel ein importierter, wurde 0 oder ein anderer Betrag. Schon
  geänderte Beträge kommen nicht zurück.
- Ohne JavaScript behält die Liste nach dem Abrechnen ihre Sortierung, und ein gespeicherter
  Standardfilter ersetzt nicht mehr den benutzten.
- Scheitert ein anderes Plugin beim Speichern eines Eintrags, richten sich Meldung und „Rückgängig“
  nach dem, was wirklich gespeichert ist. Bisher konnte ein abgerechneter Eintrag als „nicht
  gespeichert“ gelten.

#### Hinweis
- Für den Hinweis fragt der Browser von Benutzern mit dem Recht `plugins` höchstens einmal am Tag
  `https://shrippen.github.io/versions.json` ab. GitHub sieht dabei die IP-Adresse des Benutzers und
  die Adresse dieses Kimai. Abschalten unter „System › Einstellungen › Abrechnung“.
- Ein beim Update noch offenes „Rückgängig“ geht danach nicht mehr. Zurücknehmen unter Status
  „Abgerechnet“ braucht das Recht `edit_exported_timesheet`, das im Standard nur Admins haben;
  offene also vor dem Update erledigen.

Alle Änderungen: https://github.com/shrippen/kimai-abrechnung-bundle/compare/v1.1.1...v1.2.0

## [1.1.1] — 2026-10-29

### English

A fix for billing in Firefox: after billing, no entries stay selected.

#### Fixed
- After "Mark as billed", Firefox ticked the next open entries, because it restores checkboxes by
  their position when the page reloads and the billed rows were gone. The selection now starts empty
  after every load.

#### Improved
- Buttons, notices and status labels follow the current Kimai plugin kit (0.9.1).

All changes: https://github.com/shrippen/kimai-abrechnung-bundle/compare/v1.1.0...v1.1.1

### Deutsch

Eine Korrektur fürs Abrechnen in Firefox: Nach dem Abrechnen bleibt kein Eintrag markiert.

#### Behoben
- Nach „Abrechnen“ markierte Firefox die nächsten offenen Einträge, weil er Checkboxen beim Neuladen
  nach ihrer Position wiederherstellt und die abgerechneten Zeilen fehlten. Die Auswahl ist jetzt nach
  jedem Laden leer.

#### Verbessert
- Buttons, Hinweise und Statusanzeigen folgen dem aktuellen Kimai-Plugin-Kit (0.9.1).

Alle Änderungen: https://github.com/shrippen/kimai-abrechnung-bundle/compare/v1.1.0...v1.1.1

## [1.1.0] — 2026-09-02

### English

Each entry row now names its activity.

#### New
- New column "Activity" in the entry list, between description and user.

All changes: https://github.com/shrippen/kimai-abrechnung-bundle/compare/v1.0.0...v1.1.0

### Deutsch

Jede Eintragszeile nennt jetzt ihre Tätigkeit.

#### Neu
- Neue Spalte „Tätigkeit“ in der Eintragsliste, zwischen Beschreibung und Mitarbeiter.

Alle Änderungen: https://github.com/shrippen/kimai-abrechnung-bundle/compare/v1.0.0...v1.1.0

## [1.0.0] — 2026-09-01

### English

The first release: one page with every billable entry that is not exported yet, grouped by customer
and project.

#### New
- Customer → project → entries, with sums of duration and amount.
- Bill a single entry, a project, a customer or everything at once, without reloading; billed entries
  are struck through and can be undone.
- Filter by month, year, customer and user.
- Menu item "Billing" under Invoices.

#### Note
- No own database tables and no migration: the plugin only sets Kimai's `exported` flag. Remove it by
  deleting the folder.
- Needs the permissions `view_invoice` and `edit_export_*_timesheet`; Kimai 2.65 or newer, PHP 8.1 or
  newer.

### Deutsch

Die erste Version: eine Seite mit allen abrechenbaren, noch nicht exportierten Einträgen, gruppiert
nach Kunde und Projekt.

#### Neu
- Kunde → Projekt → Einträge, mit Summen für Dauer und Betrag.
- Einen Eintrag, ein Projekt, einen Kunden oder alles auf einmal abrechnen, ohne Neuladen; abgerechnete
  Einträge werden durchgestrichen und lassen sich zurücknehmen.
- Filter nach Monat, Jahr, Kunde und Mitarbeiter.
- Menüpunkt „Abrechnung“ unter Rechnungen.

#### Hinweis
- Keine eigenen Datenbanktabellen und keine Migration: Das Plugin setzt nur Kimais Flag `exported`.
  Entfernen durch Löschen des Ordners.
- Braucht die Rechte `view_invoice` und `edit_export_*_timesheet`; Kimai 2.65 oder neuer, PHP 8.1 oder
  neuer.
