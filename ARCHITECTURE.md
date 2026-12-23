# Architecture

How this repository is meant to be built. Where the code differs today is listed under
"Known deviations". Change this file in the PR that changes the structure.

## What it does

A Kimai plugin with one page: the billable timesheet entries that are not yet exported,
grouped by customer and project, with their sums. From there the user marks entries as
exported ("bill"), takes that back within 15 minutes ("undo") or reopens them. The
plugin has no tables of its own; it reads and changes Kimai's entries.

## Building blocks

| Path | Its one task |
|---|---|
| `Controller/AbrechnungController.php` | The page, its actions (bill, undo, reopen) and its CSV download: reads the request, asks for the work, builds the answer as page, JSON or file. |
| `Service/` | The work, one class per task: `BillingService` sets the export state of entries with its permission check and result message; `AmountKeeper` stops Kimai from calculating times and amounts anew meanwhile; `AmountCheck` finds amounts that billing may have lost before that; `OpenItems` gives the page its entries and the menu their number; `ItemGrouper` groups entries by customer and project with sums; `CsvExport` writes these sums as CSV; `UpdateCheck` says whether the page may look for a newer version; `UndoStore` keeps the undo entries in the session. |
| `Command/` | Console commands: ask a service, print the answer. |
| `Repository/Query/AbrechnungQuery.php` | The filter of the page: customers, users, search term, state, period, sorting. The one place that knows which fields a filter has, their limits and defaults. |
| `Repository/OpenItemsRepository.php` | Every query for Kimai's entries: the list for a filter, entries by id, the number for the menu, amounts that may be lost, the stored state of an entry. |
| `Form/AbrechnungToolbarForm.php` | The filter as the toolbar form of the page. |
| `EventSubscriber/` | Hooks into Kimai: the menu entry, the page's actions (`Actions/`), the plugin's settings. |
| `Resources/views/abrechnung/` | The page template. `Resources/views/_kit/` is the vendored Kimai plugin kit, never edited here. |
| `Resources/translations/` | All texts, German and English, same keys in both. `kpu.*.xlf` are the kit's texts, vendored and never edited here. |
| `AbrechnungBundle.php`, `DependencyInjection/`, `Resources/config/` | Registration in Kimai: services and routes. |
| `dev/` | Checks: translations, and `ci.sh`, which installs the release zip into Kimai and starts `e2e/`: invented entries that are billed, undone and reopened over HTTP. |
| `demo/`, `docs/`, `scripts/`, `tools/` | Not part of the plugin zip: demo data, landing page, release and check scripts. |

## Layers

```
 entry points   Controller (with its Form)   EventSubscriber   Command
                     │  ask for the work, show the answer
                     ▼
 work           Service ─────────────► Kimai's services (saving an entry, permissions)
                     │
                     ▼
 storage        Repository (OpenItemsRepository) ──► Kimai's repositories
                     │
                     ▼
 model          AbrechnungQuery   Kimai's entities   (used by every layer above)
```

- Entry points use Kimai's building blocks for pages, forms, texts and the menu
  directly (page setup, data table, formatter, token and permission check).
- The controller holds no rule: who may change which entry, what undo requires, how
  entries are grouped and summed are services.
- Only `Repository/` loads entries. Nothing else uses Kimai's repositories.
- The filter describes itself: which fields it has, how it is read from an address and
  written into one, its limits and defaults. No other place lists the fields an
  address carries; the form and the query each use the fields they need.
- How the page's states (open, billed, all) map to Kimai's export states stands once,
  with the filter, in Kimai's named constants.
- An action exists once: bill, undo and reopen share one way to change the export state
  and one way to answer (page or JSON, success or error).
- The template writes a repeated control once and reuses it; what other plugins need
  too belongs in the kit in Kante.
- Nothing is public that only its own class uses.
- Rules have tests that run without Kimai where possible (period, grouping, old
  links); the end-to-end check calls every action.

## Where new things go

| Change | Touch |
|---|---|
| A new filter field | `Repository/Query/AbrechnungQuery.php`, `Form/AbrechnungToolbarForm.php`, the query in `Repository/OpenItemsRepository.php`, translations |
| A new column or sum on the page | The grouping service, `Resources/views/abrechnung/index.html.twig`, translations |
| A new action on entries | A route in the controller, the service that changes the export state, a button in the template, a test in `dev/e2e/billing.php`, translations |
| A new query | `Repository/OpenItemsRepository.php` |
| A new page | `Controller/`, a template, `EventSubscriber/MenuSubscriber.php`, `EventSubscriber/Actions/`, translations (routes come from the controller's attributes) |
| A new text | `Resources/translations/messages.*.xlf` or `flashmessages.*.xlf`, German and English, same key |
| A design element that is missing | Knust or the kit in Kante, then sync; never `_kit/` here |
| A release | The steps in `RELEASE.md` |

## Known deviations

- The export link picks its filter fields by hand (`AUDIT.md`, finding 2).
- The template writes the bill and reopen buttons six times (`AUDIT.md`, finding 6).
- No rule has a test that runs without Kimai; `dev/e2e/` checks them end to end
  (`AUDIT.md`, finding 7).
