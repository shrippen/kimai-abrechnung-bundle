# Kimai Abrechnung Bundle

Ein Kimai Plugin für die Abrechnungsübersicht. Zeigt alle abrechenbaren, noch nicht exportierten Zeiteinträge – gruppiert nach Kunde und Projekt.

## Features

- Übersicht aller offenen (abrechenbar + nicht exportiert + beendet) Zeiteinträge
- Gruppierung nach **Kunde → Projekt → Einträge** mit Summen (Dauer, Betrag) und Kennzahlen-Leiste
- Zeitraum **Monat | Jahr** (oder alle Zeiträume), Kimai-Filter für Kunden, Benutzer, Status (Offen/Abgerechnet/Alle) und Suche
- **Abrechnen** per Checkbox-Auswahl und Sammelleiste, pro Zeile/Projekt/Kunde über das „…“-Menü oder „Alle sichtbaren abrechnen“
- Abgerechnete Einträge verlassen die Liste, der Hinweis bietet **Rückgängig**
- Abrechnen, Rückgängig und Zurücknehmen lassen Zeiten und Beträge unverändert
- Einträge ohne Betrag sind markiert, je Kunde steht das Datum des ältesten offenen Eintrags
- **CSV-Download** der Summen je Projekt mit derselben Auswahl
- Link in Kimais Export mit derselben Auswahl
- Konsolenbefehl, der alte Abrechnungen auf verlorene Beträge prüft: [docs/abrechnung.md](docs/abrechnung.md#alte-beträge-prüfen)
- Menüpunkt unter „Rechnungen“ mit der Anzahl offener Einträge, Hilfe: [docs/abrechnung.md](docs/abrechnung.md)

## Oberfläche

Die Oberfläche folgt dem gemeinsamen UI-Leitfaden der Plugins
[kimai-plugin-ui](https://github.com/shrippen/Kante/tree/main/kimai/kit) (`GUIDELINES.md`, `CHECKLIST.md`). Das UI-Kit liegt in
`Resources/views/_kit/` und `Resources/translations/kpu.*.xlf` und wird nur per `kimai/kit/bin/sync.sh` aus dem Kante-Repo aktualisiert, nie von Hand.

## Voraussetzungen

- Kimai >= 2.65.0
- PHP >= 8.1

## Installation

### Manuell

1. Verzeichnis `AbrechnungBundle` (aus dem ZIP eines [Releases](https://github.com/shrippen/kimai-abrechnung-bundle/releases)) nach `var/plugins/` im Kimai-Verzeichnis kopieren
2. `bin/console kimai:reload -n` als Webserver-Benutzer ausführen (Docker: `docker exec -u www-data kimai_app /opt/kimai/bin/console kimai:reload -n`)
3. Fertig – der Menüpunkt "Abrechnung" erscheint unter "Rechnungen"

### Über Git

```bash
cd /opt/kimai/var/plugins/
git clone https://github.com/shrippen/kimai-abrechnung-bundle.git AbrechnungBundle
/opt/kimai/bin/console kimai:reload -n   # als Webserver-Benutzer
```

## Update-Hinweis

Gibt es eine neuere Version, steht oben auf der Seite ein Hinweis mit Link, nur für Benutzer mit dem Recht `plugins`.

- Abgerufen wird `https://shrippen.github.io/versions.json`, ohne Parameter, Cookies und Referrer.
- Der Abruf kommt aus dem Browser dieser Benutzer, nie vom Server: einmal am Tag. GitHub Pages sieht
  dabei die IP-Adresse und die Adresse der Kimai-Instanz (`Origin`).
- Abschalten: **System › Einstellungen › Abrechnung › Nach Updates suchen**.

## Berechtigungen

Das Plugin verwendet bestehende Kimai-Berechtigungen:

| Aktion | Berechtigung |
|--------|-------------|
| Seite anzeigen | `view_invoice` |
| Einträge abrechnen/abwählen | `edit_export_own_timesheet` / `edit_export_other_timesheet` |
| Abgerechnete (= exportierte) Einträge zurücknehmen | zusätzlich `edit_exported_timesheet` (Ausnahme: „Rückgängig“ der eigenen Aktion – gleicher Benutzer, gleiche Sitzung, höchstens 15 Minuten, nach [GUIDELINES 3.5](https://github.com/shrippen/Kante/blob/main/kimai/kit/GUIDELINES.md)) |
| Beträge sehen | `view_rate_own_timesheet` / `view_rate_other_timesheet` |

Sichtbar sind – wie auf Kimais Zeiterfassungs-Seiten – nur die eigenen Einträge und die der Teams, die man leitet (Admins sehen alle). Die Kunden- und Benutzer-Filter (Kimais `CustomerType`/`UserType`) enthalten ebenfalls nur sichtbare Kunden bzw. aktive Benutzer.

## Technik

- **Keine eigene Datenbank** – nutzt das bestehende `exported`-Flag der Timesheet-Entität
- **Abfrage**: `TimesheetRepository::getTimesheetsForQuery()` mit `TimesheetQuery` (inkl. Team-Berechtigungen, wie Kimais eigene Listen)
- **Filter**: `AbrechnungQuery` + `AbrechnungToolbarForm` (Kimai-Toolbar, `handleSearch()` inkl. Standardfilter); Zeitraum als `?period=YYYY-MM` bzw. `?period=YYYY`, ohne `period` alle Zeiträume. Alte Parameter `year`, `month`, `customer`, `user` werden umgeleitet
- **Endpunkt**: POST `/de/abrechnung/mark` mit `ids[]` (oder `timesheets[]`), `action=mark|unmark` (Formular oder Query) und CSRF-Token `_token` (ID `abrechnung.mark`). Der Endpunkt setzt den Status (kein Toggle) und ist damit idempotent. Mit `X-Requested-With: XMLHttpRequest` oder `Accept: application/json` antwortet er mit `{success, states: {id: bool}, changed: [id], skipped: [id], failed: [id], message, undo: {url, token, ids}}` (HTTP 422, wenn nichts geändert werden konnte), sonst mit Redirect und Ergebnis-Hinweis. `undo.url` zeigt auf POST `/de/abrechnung/undo/{id}` (`_token`, optional `ids[]` als Teilmenge): macht genau diese Aktion rückgängig, nur für denselben Benutzer in derselben Sitzung, höchstens 15 Minuten lang und nur für Einträge, die seitdem nicht geändert wurden (sonst HTTP 410/403/409 mit `message`)
- **Persistenz**: `TimesheetService::saveTimesheet()` pro Eintrag – gleicher Code-Pfad wie Kimais API-Endpunkt `PATCH /api/timesheets/{id}/export` (inkl. Timesheet-Events). Kimais Export-Button nutzt dagegen `TimesheetRepository::setExported()` (DQL-Bulk-Update ohne Events, kann nur markieren)
- **Rollback**: Plugin-Ordner löschen + Container-Neustart, keine DB-Migrationen nötig

## Entwickeln

Aufbau: [ARCHITECTURE.md](ARCHITECTURE.md). Prüfungen wie in der CI:

- `pipx run tools/structure-check.py`
- `php dev/check-translations.php`
- `dev/ci.sh <kimai-verzeichnis> <zip>`: installiert das Release-ZIP in Kimai und rechnet Testeinträge ab (braucht `DATABASE_URL`)

## Lizenz

GPL-3.0-or-later
