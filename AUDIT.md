# Code-Audit Kimai Abrechnung, 23.12.2026, Stand main 20d4c76 mit #31 und #33

## Urteil
Das Repo ist wartbar und deutlich besser als beim letzten Audit. Die Steuerdatei (der Controller, der Anfragen des Browsers annimmt und die Antwort zusammenbaut) ist von 704 auf 418 Zeilen geschrumpft. Abrechnen, Rückgängig, Gruppieren und der CSV-Download liegen jetzt in eigenen Bausteinen, und die Liste der Funktionen über den Größengrenzen ist leer. Außerdem prüft jetzt ein automatischer Test in einem echten Kimai das Abrechnen, Rückgängigmachen und Wiederöffnen; damit sind weitere Umbauten viel weniger riskant. Offen sind vor allem eine doppelt geschriebene Berechtigungsregel, sechs fast gleiche Knöpfe und die Rechnung mit Monaten und Jahren, die noch in der Steuerdatei steckt.

## Kennzahlen
| | letztes Audit | jetzt |
|---|---|---|
| Quelldateien | 17 | 35 |
| Einträge in der Bestandsliste | 3 | 0 |
| größte Datei (Zeilen) | 704 | 535 |
| längste Funktion (Zeilen) | 135 | 67 |

Gezählt ist, was die Strukturprüfung erfasst; das mitgelieferte Oberflächen-Kit unter `Resources/views/_kit/` ist ausgenommen. Von den 35 Dateien gehören 22 zum Plugin selbst, der Rest sind Tests, Prüfskripte und Demo. Die größte Datei ist das Prüfskript `tools/structure-check.py`, eine Kopie aus dem Regel-Repo. Danach folgen der Test `dev/e2e/billing.php` (528) und die Steuerdatei (418). Zur Bestandsliste ist nichts zu tun: Sie enthält nur noch die Ausnahme für das Kit.

Die Tests wurden für dieses Audit gelesen, nicht ausgeführt.

## Funde

### 1. Wer einen Eintrag abrechnen oder wieder öffnen darf, steht an zwei Stellen
Beim Aufbau der Seite entscheidet der Baustein für die Gruppierung, ob ein Knopf erscheint. Beim Klick entscheidet der Baustein für das Abrechnen, ob die Änderung erlaubt ist. Beide schreiben dieselbe Regel getrennt auf: das Recht zum Abrechnen je Eintrag, beim Wiederöffnen zusätzlich das Recht für exportierte Einträge. Wer die Regel nur an einer Stelle ändert, zeigt Knöpfe, die dann abgelehnt werden, oder versteckt erlaubte. Dazu kommt: Die Frage „Fehlt diesem Eintrag der Betrag?“ liegt beim Abrechnen, obwohl auch die Liste sie braucht. Deshalb hängt das bloße Anzeigen der Liste am Baustein, der Einträge ändert.

Vorschlag: Ein kleiner eigener Baustein beantwortet beide Fragen je Eintrag, und Liste und Abrechnen fragen ihn. Die Ausnahme für „Rückgängig“ bleibt beim Abrechnen. Der neue Baustein kommt auch in `ARCHITECTURE.md`. Aufwand klein. Risiko gering: Tests prüfen die Knöpfe je Benutzer, das verweigerte Abrechnen und das verweigerte Wiederöffnen. Beleg: `Service/ItemGrouper.php:86`, `Service/ItemGrouper.php:90`, `Service/ItemGrouper.php:93`, `Service/BillingService.php:39`, `Service/BillingService.php:62`, `Service/BillingService.php:81`.

### 2. Die Seitenvorlage beschreibt die Knöpfe „Abrechnen“ und „Zurücknehmen“ sechsmal fast gleich
Dieser Fund ist aus dem letzten Audit offen (dort Nummer 6). Für Kunde, Projekt und einzelnen Eintrag steht je zweimal derselbe lange Eintrag; nur die Nummernliste ist anders. Ändert sich, wie ein Knopf sein Ziel oder seinen Schutzschlüssel gegen gefälschte Anfragen mitgibt, sind sechs Stellen gleich zu ändern.

Vorschlag: Ein kleiner Baustein in der Vorlage baut den Knopf aus „Aktion“ und „Nummern“. Aufwand klein. Risiko gering, anders als beim letzten Mal: Ein Test prüft jetzt für jeden Knopf, welche Einträge er trägt. Beleg: `Resources/views/abrechnung/index.html.twig:97`, `Resources/views/abrechnung/index.html.twig:100`, `Resources/views/abrechnung/index.html.twig:140`, `Resources/views/abrechnung/index.html.twig:143`, `Resources/views/abrechnung/index.html.twig:157`, `Resources/views/abrechnung/index.html.twig:160`.

### 3. Das Rechnen mit Monaten und Jahren ist über die Steuerdatei verteilt und nur in einem vollen Kimai prüfbar
Der Zeitraum ist ein Text wie „2025-05“ oder „2025“. Der Filter prüft ihn, aber die Steuerdatei rechnet damit: erster und letzter Tag, Vor und Zurück, „Heute“, Wechsel zwischen Monat und Jahr, Umbau alter Links. Die Unterscheidung „Monat oder Jahr“ wird dabei in drei Funktionen immer wieder neu getroffen. Eine neue Einheit, etwa das Quartal, müsste an all diesen Stellen ergänzt werden. Laut `ARCHITECTURE.md` soll die Steuerdatei keine Regel enthalten, und Regeln wie der Zeitraum sollen Tests haben, die ohne Kimai laufen. Solche Tests gibt es nicht (Rest von Fund 7 des letzten Audits). Außerdem lesen Seite und CSV-Download den Filter und den Zeitraum mit denselben Schritten zweimal ein.

Vorschlag: Ein eigener Baustein „Zeitraum“ kennt Einheit, Grenzen, Vorgänger und Nachfolger und bekommt schnelle Tests ohne Kimai; Seite und CSV holen ihre Daten über einen gemeinsamen Schritt. Aufwand mittel. Risiko mittel: Monatsgrenzen und alte Links sind im großen Test abgedeckt, die Links für Vor, Zurück und „Heute“ nicht. Diese Tests kommen zuerst. Beleg: `Controller/AbrechnungController.php:62`, `Controller/AbrechnungController.php:73`, `Controller/AbrechnungController.php:127`, `Controller/AbrechnungController.php:294`, `Controller/AbrechnungController.php:318`, `Controller/AbrechnungController.php:404`, `Repository/Query/AbrechnungQuery.php:110`, `Repository/Query/AbrechnungQuery.php:143`.

### 4. Dieselben Regeln sind in mehreren Textdateien beschrieben, und einige Angaben stimmen nicht mehr
Rechte, Rückgängig-Fenster und technische Antwort des Servers stehen ausführlich in `README.md` und `design.md`, die Rechte zusätzlich in der Hilfe. Jede Änderung am Verhalten braucht deshalb mehrere Textänderungen, und das gelingt schon jetzt nicht:
- `design.md` nennt ein eigenes Skript in der Seite, das es nicht mehr gibt, und kennt bei den Seitenaktionen den CSV-Download nicht.
- Dort heißt es auch, die Liste zeige nur nicht exportierte Einträge, obwohl es den Filter „Abgerechnet“ gibt.
- Die Demo-Anleitung verweist auf eine Datei `demo/seed.php`, die fehlt.
- `UI-TODO.md` ist vollständig abgehakt, wird aber in der README noch als „Stand der Umstellung“ verlinkt.
- `ARCHITECTURE.md` verweist auf Fundnummern des alten Audits. Mit diesem Bericht zeigen sie auf andere Funde.

Vorschlag: `design.md` behält nur Entscheidungen mit ihrem Grund, die technischen Abschnitte entfallen, `UI-TODO.md` wird gelöscht, und die Verweise werden berichtigt. Aufwand klein. Risiko keines, weil sich nur Texte ändern. Beleg: `design.md:32`, `design.md:77`, `design.md:85`, `design.md:97`, `README.md:23`, `README.md:55`, `README.md:73`, `docs/abrechnung.md:88`, `demo/README.md:7`, `ARCHITECTURE.md:78`.

### 5. Die gruppierte Liste wandert als loser Datensatz ohne feste Beschreibung durch vier Bausteine
Die Gruppierung liefert Kunden, Projekte und Summen als verschachtelte Sammlung mit Feldnamen als Text, zum Beispiel „rate_hidden“ (Betrag verborgen). Steuerdatei, CSV-Download und Seitenvorlage müssen diese Namen genau kennen. Wer ein Feld umbenennt oder ergänzt, muss alle Leser selbst suchen; ein Tippfehler fällt erst beim Aufruf auf. Für das Ergebnis des Abrechnens und für Rückgängig hat das Repo es besser gelöst: Dort gibt es eigene, fest beschriebene Typen.

Vorschlag: Gruppe und Gesamtergebnis bekommen ebenfalls je einen festen Typ. Aufwand mittel. Risiko gering: Tests prüfen Summen, CSV und verborgene Beträge. Beleg: `Service/ItemGrouper.php:15`, `Service/ItemGrouper.php:34`, `Service/OpenItems.php:21`, `Service/CsvExport.php:42`, `Controller/AbrechnungController.php:99`, `Resources/views/abrechnung/index.html.twig:86`; Vorbild `Service/BillingResult.php:8`.

### 6. „Offene Einträge“ heißen auch die Bausteine, die abgerechnete Einträge liefern
Zwei Bausteine tragen „OpenItems“ (offene Einträge) im Namen. Sie liefern aber je nach Filter auch abgerechnete oder alle Einträge. Einer davon enthält sogar jede Datenbankabfrage des Plugins, auch die Suche nach verlorenen Beträgen. Wer eine Abfrage für abgerechnete Einträge sucht oder ergänzt, vermutet sie dort nicht und baut sie womöglich ein zweites Mal.

Vorschlag: Beide nach dem benennen, was sie liefern, etwa „BillableItems“ (abrechenbare Einträge); `ARCHITECTURE.md` zieht mit. Aufwand klein. Risiko gering, weil die Tests alle Wege durch beide Bausteine benutzen. Beleg: `Service/OpenItems.php:12`, `Repository/OpenItemsRepository.php:17`, `Repository/OpenItemsRepository.php:108`, `Repository/Query/AbrechnungQuery.php:165`.

### 7. Der Link in Kimais Export wählt seine Filterfelder von Hand aus
Dies ist der Rest von Fund 2 des letzten Audits und in `ARCHITECTURE.md` als bekannte Abweichung vermerkt. Der Filter der Seite kennt seine Felder selbst, nur der Export-Link führt in der Steuerdatei eine eigene Liste mit drei Feldern. Kommt ein Filterfeld dazu, etwa „Projekt“, fehlt es im Export-Link, und Kimai zeigt dort mehr Einträge als die Seite.

Vorschlag: Der Filter gibt auch die Felder für Kimais Export selbst aus. Aufwand klein. Risiko gering: Ein Test vergleicht Seite und Export bereits nach Zustand und Zeitraum; Kunde, Benutzer und Suchwort kommen vorher dazu. Beleg: `Controller/AbrechnungController.php:355`, `Repository/Query/AbrechnungQuery.php:179`, `dev/e2e/billing.php:97`.

### 8. Einige Reste benutzt niemand mehr
Wer solche Reste sieht, muss erst klären, ob noch etwas daran hängt. Gefunden wurden:
- Zwei Texte (Kunde, Projekt) in beiden Sprachen, die keine Stelle anzeigt.
- Ein Wert „darf wieder öffnen“, den die Steuerdatei an die Seite gibt und die Seite nicht liest.
- Ein zweiter Name („timesheets“) für die Liste der Einträge beim Abrechnen, den im Repo nichts verschickt.
- Eine von Hand geschriebene Anzeige von Stunden und Minuten im Prüfbefehl, obwohl Kimai dafür eine Funktion hat.

Vorschlag: Entfernen und Kimais Funktion nutzen. Der zweite Name steht in der README und ist seit Version 1.0.0 veröffentlicht; fällt er weg, gehört das in die Versionshinweise. Aufwand klein. Risiko gering, außer für fremde Skripte, die den zweiten Namen benutzen. Beleg: `Resources/translations/messages.de.xlf` und `Resources/translations/messages.en.xlf` (`abrechnung.customer`, `abrechnung.project`), `Controller/AbrechnungController.php:113`, `Controller/AbrechnungController.php:165`, `README.md:73`, `Command/CheckAmountsCommand.php:63`, `Command/CheckAmountsCommand.php:70`.

## Seit dem letzten Audit
Die Nummern sind die des Audits vom 14.11.2026.

**Behoben**
- 1: Die Zuordnung „offen / abgerechnet / alle“ steht nur noch beim Filter, mit Kimais benannten Werten.
- 3: Abrechnen, Wiederöffnen und Rückgängig nutzen einen gemeinsamen Ablauf und eine gemeinsame Antwort.
- 4: Rückgängig-Speicher, Gruppierung und Zustandsänderung sind eigene Bausteine; die Bestandsliste ist leer. Übrig ist das Rechnen mit dem Zeitraum (jetzt Fund 3).
- 5: Einträge lädt nur noch die eigene Abfrageklasse.
- 8: Jahresgrenzen und Standardsortierung sind benannte Werte an einer Stelle.
- 9: Die drei Werte der Steuerdatei sind nicht mehr von außen sichtbar.

**Teilweise behoben**
- 2: Adressen beim Blättern und nach dem Abrechnen kommen aus dem Filter; der Export-Link noch nicht (jetzt Fund 7).
- 7: Ein Test ruft Abrechnen, Rückgängig und Wiederöffnen in einem echten Kimai auf. Schnelle Tests ohne Kimai fehlen (jetzt Teil von Fund 3).

**Offen**
- 6: Die sechs fast gleichen Knöpfe in der Vorlage (jetzt Fund 2).

**Abgelehnt**
- Im Bericht vom 14.11.2026 ist keine Ablehnung vermerkt.
