# Abrechnung – Hilfe

Die Seite **Rechnungen › Abrechnung** zeigt alle abrechenbaren, beendeten Zeiteinträge, die noch nicht abgerechnet
(in Kimai: „exportiert“) sind – gruppiert nach Kunde und Projekt. Die Zahl am Menüpunkt nennt, wie viele das ohne Filter sind.

## Zeitraum und Filter

- **Monat | Jahr** wählt die Einheit, **‹ ›** blättert, **Heute** springt in den aktuellen Zeitraum.
- Ohne Zeitraum („Alle Zeiträume“) zeigt die Seite alle offenen Einträge. Dorthin kommt man über das orange
  **×** („Filter entfernen“) neben der Suche.
- Das Filter-Symbol öffnet Kimais Filter: Kunde(n), Benutzer, Status (**Offen**, **Abgerechnet**, **Alle**) und Sortierung.
  Mit dem Lesezeichen wird die Auswahl als Standard gespeichert.
- Die Kennzahlen oben zeigen Dauer, Betrag (nur mit Berechtigung, Beträge zu sehen), Anzahl Einträge und Kunden
  der aktuellen Auswahl.
- **Ältester** im Kopf eines Kunden ist das Datum des ältesten offenen Eintrags der aktuellen Auswahl.
- **Warnung** steht an offenen Einträgen, deren Betrag 0 ist, obwohl sie abrechenbar sind: Meist fehlt ein Stundensatz.
  Sie erscheint nur mit Berechtigung, Beträge zu sehen. Abrechnen lassen sie sich trotzdem.

## Abrechnen

- Einträge per Checkbox auswählen (die Checkbox im Tabellenkopf wählt alle Einträge des Kunden, die im Projektkopf alle
  des Projekts), dann unten in der
  Leiste **Abrechnen**.
- Einzelne Einträge, ganze Projekte oder Kunden auch über das **…**-Menü der Zeile bzw. Gruppe.
- **Alle sichtbaren abrechnen** oben rechts rechnet alle Einträge der aktuellen Auswahl ab.
- Abrechnen, Rückgängig und Zurücknehmen lassen Zeiten und Beträge, wie sie sind.
- Abgerechnete Einträge verschwinden aus der Liste. Der Hinweis oben bietet **Rückgängig** an: 15 Minuten lang, im selben
  Browser, nur für die eigene Aktion und nur, solange die Einträge seitdem nicht geändert wurden.
- Unter Status **Abgerechnet** lassen sich Einträge mit **Zurücknehmen** wieder öffnen
  (Berechtigung „Exportierte Einträge bearbeiten“; „Rückgängig“ im Hinweis geht auch ohne).

## Alte Beträge prüfen

Bis Version 1.1.1 konnte das Abrechnen den Betrag eines Eintrags ändern. Diese Prüfung liest nur und listet
abrechenbare Einträge mit Betrag 0, auch wieder geöffnete. Darunter sind auch Einträge, die nie einen Betrag hatten. Auf dem Server, im Docker-Container `kimai_app`:

```bash
docker exec -u www-data kimai_app /opt/kimai/bin/console kimai:bundle:abrechnung:check-amounts --locale=de
```

Immer mit `-u www-data`, sonst gehört der Cache danach root und Kimai antwortet mit Fehler 500.

Nicht finden kann der Befehl Beträge, die auf einen anderen Wert als 0 gesprungen sind: Sie sehen aus wie jeder andere
Eintrag. Dafür braucht es eine Sicherung.

- **Mit der Rechnung vergleichen:** Kunde, Projekt, Datum und Dauer des Treffers in der Rechnung suchen. Steht dort ein
  Betrag, ist nur der Wert in Kimai falsch. Steht dort 0 oder nichts, wurde die Leistung womöglich nicht berechnet.
- **Mit einer Sicherung vergleichen:** Eine Datenbanksicherung von vor dem Abrechnen in eine zweite Datenbank einspielen,
  hier `kimai_alt`, nie in die laufende. „Zuletzt geändert“ hilft beim Aussuchen: Die Sicherung muss älter sein. Diese Abfrage liest nur und zeigt jeden Eintrag,
  dessen Betrag heute anders ist als in der Sicherung, auch die, die der Befehl nicht finden kann:

```sql
SELECT neu.id, neu.start_time, alt.rate AS betrag_vorher, neu.rate AS betrag_jetzt,
       alt.exported AS abgerechnet_vorher, neu.exported AS abgerechnet_jetzt, neu.modified_at
FROM kimai_alt.kimai2_timesheet alt
JOIN kimai.kimai2_timesheet neu ON neu.id = alt.id
WHERE ABS(neu.rate - alt.rate) > 0.004;
```

Sie zeigt auch Beträge, die jemand seit der Sicherung absichtlich geändert hat. Was vor der Sicherung geändert wurde und
was darin noch fehlte, zeigt sie nicht.

## Als CSV herunterladen

**Als CSV herunterladen** oben rechts speichert die Summen der aktuellen Auswahl, eine Zeile je Projekt: Kunde, Projekt,
Stunden, Betrag, Währung. Es gelten Filter und Rechte der Liste; wer Beträge nicht sehen darf, bekommt die Spalte leer.
Mit deutschem Zahlenformat trennt `;` die Spalten, sonst `,`. Beginnt ein Name wie eine Formel (z. B. mit `=`)
oder enthält er „dde“ (Kimais Schutz vor Excel-Befehlen), steht `'` davor.

## Kimais Export

„Abgerechnet“ ist Kimais Kennzeichen „exportiert“. **Im Kimai-Export öffnen** öffnet Kimais Export mit derselben Auswahl.

## Neue Versionen

Wer das Recht `plugins` hat, sieht oben auf der Seite einen Hinweis, wenn es eine neuere Version des Plugins gibt. Was dafür
abgerufen wird, steht in der [README](../README.md#update-hinweis); abschalten unter **System › Einstellungen › Abrechnung**.

## Berechtigungen

| Aktion | Berechtigung |
|---|---|
| Seite anzeigen | `view_invoice` |
| Abrechnen | `edit_export_own_timesheet` / `edit_export_other_timesheet` |
| Zurücknehmen | zusätzlich `edit_exported_timesheet` |
| Beträge sehen | `view_rate_own_timesheet` / `view_rate_other_timesheet` |

Sichtbar sind nur die eigenen Einträge und die der Teams, die man leitet (Admins sehen alle).
