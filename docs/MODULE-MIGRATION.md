# SportsManagement module migration (Joomla 5/6)

This document tracks the Joomla 5/6 migration of the SportsManagement modules packaged by the component.

## Inventory

`sportsmanagement.xml` currently packages 29 modules: one administrator module (`mod_sportsmanagement_quickicon`) and 28 site modules. The module gate treats that inventory, every module manifest and the complete module PHP tree as an explicit migration boundary.

## Native module architecture

Migrated modules use the Joomla 5/6 module service architecture:

- a module namespace declared in the module XML manifest,
- `services/provider.php` as the module service entry point,
- a namespaced `src/Dispatcher/Dispatcher.php` based on `AbstractModuleDispatcher`,
- namespaced helpers where data preparation is required,
- passive templates that render prepared data rather than bootstrapping legacy SportsManagement MVC classes.

Legacy entry/helper/default-template files may remain in migrated module directories as compatibility and migration inventory. Where a migrated module needs a clean presentation boundary, its dispatcher forces the dedicated `native` layout so the old default template is not part of the active path.

## Native module waves

### Wave 1

#### `mod_sportsmanagement_act_season`

The active-season module uses a native provider, dispatcher and helper. Projects, leagues, rounds, countries and federations are resolved in a joined read query, replacing the former federation N+1 loop and removing the old `$db->disconnect()` calls from the active path.

#### `mod_sportsmanagement_count_rekord`

The count-record module uses a native provider/dispatcher/helper stack. Match counting is prepared before rendering and the template is passive.

#### Administrator `mod_sportsmanagement_quickicon`

The administrator quick-icon module uses a native module provider and dispatcher. Its active stack uses Joomla `ComponentHelper`, `Route` and `Uri` APIs and no longer contains `JVERSION`/`version_compare` or `JURI` compatibility branches.

### Wave 2

#### `mod_sportsmanagement_eventsranking`

The events-ranking module uses a native provider, dispatcher and read-only helper. The active path no longer loads the old static Project/EventsRanking model state. Project/event ranking rows, filters, names, images and routes are prepared before rendering; the template is passive.

#### `mod_sportsmanagement_sports_type_statistics`

The sports-type statistics module uses a native provider, dispatcher and helper instead of the legacy administrator SportsTypes model. Counters are produced by explicit database reads and the template receives only prepared values.

### Wave 3

#### `mod_sportsmanagement_randomplayer`

The random-player module is now a native read-only module. Its active helper no longer chains through the static legacy Project, Person and Player models and no longer disconnects the database connection.

The helper selects a valid published season-team/person relation server-side, chooses a random candidate in PHP, reloads the complete player/project/team context with bounded joins and prepares display name, image/flag URLs and Joomla routes. The dispatcher forces `layout=native`; the native template contains no legacy SportsManagement model, country or route helper calls.

#### `mod_sportsmanagement_ranking`

The ranking module now uses the shared native ranking service for its display calculation. The active display helper no longer references `JSMRanking` or `sportsmanagementModelProject`.

The shared service is split into four read-only responsibilities:

- `RankingEngine` is the small facade used by modules and future native site views,
- `RankingDataLoader` reads project metadata, ranking template configuration, project-team/division/final-table state and counted published matches,
- `RankingCalculator` performs match aggregation and ranking in memory without database or request access,
- `RankingRow` carries the ranking values and compatibility-style metric methods needed by presentation code.

The native calculator covers the generic legacy ranking contract including configurable points, regular/add-time/penalty result types, decisions, bonus points, goals/results, legs, matchpoints, sets, games, start/penalty/final values, division filtering, final-table ranking and head-to-head criteria. It also retains the generic Soccer, Faustball and small-bore-rifle branches that existed inside the old base ranking helper.

The old `site/helpers/ranking.php` remains installed because other legacy site views still depend on it. It is no longer part of the active `mod_sportsmanagement_ranking` display path and must not be removed until those remaining consumers are migrated.

The former `ishd_update` render-time writer remains separated from display. Inline-hockey refresh is an explicit `com_ajax` action exposed only when the current user can manage SportsManagement. The refresh action:

- accepts POST only through Joomla's CSRF token check,
- requires `core.manage` for `com_sportsmanagement`,
- accepts only a module ID from the request and reloads project/update settings from the published module record,
- verifies that `ishd_update` is enabled in that stored module configuration,
- refuses the compatibility importer for an alternate SportsManagement database because the legacy inline-hockey importer writes through Joomla's own database connection,
- checks for stale matches server-side before invoking the compatibility importer.

No inline-hockey import or other write/network action is executed merely because the ranking module is rendered.

### Wave 4

#### `mod_sportsmanagement_new_project`

The New Project module now has a native provider, dispatcher, helper and dedicated `native` layout. Its display path is read-only: it loads today's published new/updated projects, league/current-round context and country flags, then prepares links and image fallbacks before rendering.

The legacy helper used to create Joomla articles while the module was merely rendered, directly inserting into `#__content` and `#__content_frontpage`, hard-coding `created_by = 62` and manually triggering an AutoTweet-related content event. None of those write paths is present in the active render path.

Article creation is now an explicit `com_ajax` action. The browser submits only the module ID and Joomla CSRF token. The writer reloads the published module and its `new_project_article`/category settings server-side, validates the configured published `com_content` category, requires both `core.manage` for SportsManagement and `core.create` for that content category, reloads the eligible projects server-side and deduplicates them by `xreference`.

Articles are created through Joomla's administrator `com_content` Article MVC model rather than direct table inserts. The current authenticated Joomla identity becomes the author, and Joomla's content model owns its normal save/event/featured handling. Legacy numeric project references are recognised for duplicate detection while new records use `sportsmanagement-project:<id>` as an explicit reference namespace.

## Modules requiring special handling

### Calendar, maps and external integrations

Calendar/Google-calendar, project-map and related modules require an asset/API review. Their migration must remove obsolete Joomla asset/bootstrap assumptions without introducing render-time external network work.

### AJAX/navigation/live modules

AJAX navigation, live ticker and similar modules need their endpoint, token and asset-loading contracts reviewed together with their module entry points.

### Training/data-coupled modules

Training and other data-coupled modules require explicit read/write classification before migration so writes are not hidden in render helpers.

## Validation

`.github/workflows/joomla5-6-modules.yml` remains the broad module migration gate. It inventories the 29 packaged modules, validates every module manifest and lints PHP across the module tree.

`.github/workflows/joomla5-6-ranking-engine.yml` specifically gates the shared native ranking engine. It:

- lints the four ranking services plus the active Ranking module stack,
- rejects `JSMRanking`, `sportsmanagementModelProject`, legacy MVC/bootstrap, request-global and database-write markers from the native ranking services,
- requires the active module helper to use `RankingEngine`,
- keeps the display section free of importer/write/network work,
- requires the explicit inline-hockey refresh to retain CSRF, authorization, server-side module configuration and database-boundary checks,
- executes semantic ranking tests for normal win/draw aggregation, three-point scoring, overtime counters and head-to-head ordering.

`.github/workflows/joomla5-6-module-new-project.yml` gates the New Project display/writer split. It requires the native namespace/services/src contract, keeps the render section free of write/legacy-MVC markers and requires the article writer to use POST CSRF, server-side module configuration, SportsManagement and content-category ACLs plus the Joomla `com_content` Article model. Direct content/frontpage inserts, manual content-event triggering and the historical hard-coded author ID are rejected.

Static gates are not a substitute for installing and rendering the modules on real Joomla 5.4 and Joomla 6.1 environments.

## Next module priorities

1. Migrate calendar/map/external-integration modules with explicit WebAssetManager/API boundaries.
2. Migrate AJAX/navigation/live modules together with their request/token endpoints.
3. Classify and migrate training/data-coupled modules without allowing render-time writes.
4. Reuse the shared `RankingEngine` in remaining legacy site ranking consumers before removing `site/helpers/ranking.php`.
5. Finish the remaining `projectteams` / `teamplayers` special relation actions on the native relation service.
6. Remove retained legacy module entry/helper/default-template files only after no installed/update path requires them.
7. Add Joomla 5.4 and Joomla 6.1 module install/render smoke tests.

## Safe rendering of database quotations

The native `mod_sportsmanagement_rquotes` layouts now share `QuoteText::render()` for database-backed quotes. The output retains line breaks and encoded text while treating all other stored HTML markup as plain text, preventing imported quote tags and attributes from executing in Joomla 5/6 pages. The `joomla56_rquotes_output_encoding.php` regression test covers entity encoding, newline preservation and script/attribute injection on PHP 8.3/8.4. Existing quote records are not modified.

## Shared native/legacy quote picture validation

Retained template overrides can still call `modRquotesHelper::renderRquote()`. That compatibility path now uses `RquotesHelper::pictureServer()` and `pictureUrl()`, the same validated remote-server and picture-path resolution as the active native module. Existing prepared image URLs are checked again; invalid credentials, schemes, traversal paths or unsafe external media settings are rejected. `joomla56_rquotes_media_urls.php` exercises those rules in PHP 8.3 and 8.4.

## Packaged quote text directory (8 November 2026)

The native quote text reader now looks first in `modules/mod_sportsmanagement_rquotes/mod_sportsmanagement_rquotes/`, matching the shipped `rquotes.txt` file and the module XML filelist path. A guarded fallback to the module root preserves already configured custom text files from older installations. The backend text-file picker uses the packaged directory; its basename filter remains aligned with the frontend reader. Both locations reject symlinked TXT files, invalid filenames and oversized files. The standalone `joomla56_rquotes_text_file_paths.php` regression test validates folder precedence, the default package asset, legacy fallback and malicious names.

## Joomla 5/6 native GCalendar query failure isolation (8 November 2026)

`GcalendarHelper::getCalendars()` now returns an empty calendar list when the Joomla database cannot prepare or execute a calendar read. Driver exception details are kept in Joomla's component error log and are not exposed in module output. Existing access-level conditions, malformed-ID refusal and the 50-calendar bound remain intact. The `joomla56_gcalendar_options_rows.php` test adds both query-setup and execution failure cases, using the existing PHP 8.3/8.4 calendar-selection workflow.

## Locale-safe Google Calendar weekday headings (8 November 2026)

The native GCalendar module no longer assumes that the optional PHP mbstring extension is available. `GcalendarHelper::shortWeekdayLabel()` uses `mb_substr()` where present and a Unicode-aware PCRE fallback elsewhere, avoiding split multibyte characters in German, French, Japanese and Chinese weekday labels. The helper has detailed PHPDoc and `joomla56_gcalendar_weekday_utf8.php` runs within the existing calendar-selection PHP 8.3/8.4 regression matrix.

## Navigation menu database selector safety (8 November 2026)

The native Navigation Menu module now validates `cfg_which_database` before selecting the SportsManagement database. Only integer 0/1 and zero-padded decimal equivalents are accepted; malformed arrays, booleans, negative values and partial numeric strings cannot silently redirect the module to a different configured connection. The native dispatcher skips rendering when the helper returns no safe navigation payload, and a PHP 8.3/8.4 test guards both the selector and dispatch contract.

## Regression CI maintenance after native navigation selector migration

The general site/admin/modules batch-264 contract now permits Joomla 5/6's supported `Factory::getContainer()->get(DatabaseInterface::class)` lookup in existing module dispatchers, while still rejecting removed `Factory::getDbo()` APIs and protected application container access. The New Project article-reference test also had a double namespace separator before `ReflectionMethod`, which is now valid PHP syntax. Both corrections address failures revealed by the broader branch CI run; no production business logic was changed in those two files.

## Project Map HTML output (14 November 2026)

Federation names from the database are now translated and escaped before being placed into map region labels, matching the existing country and league popup encoding. The project-map regression verifies the escaped HTML and safely encoded JavaScript configuration. Bundled module file headers and descriptive method PHPDoc remain mandatory.

## Ranking multi-instance CSS registration and updated CI contracts (14 November 2026)

The Ranking dispatcher now activates the same WebAssetManager stylesheet across multiple module instances without registering the asset twice. Two older Ranking CI workflows still expected pre-migration local Joomla application/container variables and a removed SiteApplication type check; their contracts now verify the current typed service resolver, site-client check and repeatable CSS regression. No ranking calculation or query behavior was changed in those CI-only corrections.

## Reusable Joomla WebAssets in Matches and Matches Slider modules (14 November 2026)

- The native Matches dispatcher now registers the module-wide native CSS only once per shared HTML document. Optional template CSS is still activated only when the validated selected template has a packaged file and is registered under a distinct name for each template. Repeated renders do not redeclare either asset.
- The native Matches Slider dispatcher now registers its slider CSS and deferred JavaScript once per document and activates both on every render, preserving the original `version=auto` and `defer` attributes. Both dispatchers skip non-HTML documents as before.
- An isolated PHP regression uses one Joomla-like WebAssetManager for both modules and verifies two repeat renders, separate layout CSS files, missing optional CSS and duplicate-asset rejection. It is wired into both module-specific workflows and the all-PHP-metadata audit; updated slider CI assertions check native register/use semantics rather than the removed `registerAndUse` calls. New helper methods have descriptive PHPDoc and file headers retain all four required metadata tags.

### Matches modules: historical regression fixtures (14 November 2026)

The existing Matches media regression now composes NativeQueryTrait, NativeFormatTrait and NativeLinkTrait together like the production helper, so the static bounding methods used by team/status formatting exist during isolated PHP tests. The Matches Slider media regression now expects invalid configured external image hosts (embedded credentials, query strings, fragments, malformed schemes) to produce an empty picture base, consistent with the production privacy guard; such images must not silently fall back to local Joomla image paths. No asset behavior or production media restrictions were relaxed. The modified test stubs include descriptive PHPDoc.

### Matches query fixture now matches the production trait composition

The isolated `joomla56_matches_create_query.php` regression now loads `NativeQueryTrait` alongside `NativeFormatTrait` and `NativeLinkTrait`, exactly as the native MatchesHelper does. Referee and neighboring-match lookups can therefore invoke the shared, bounded ID validators without PHP undefined-method errors. This is a test harness correction; production query or formatting APIs are unchanged.

The Joomla-native query-factory fixture was also extended with fluent `whereIn()` and typed `bind()` methods and `ParameterType::INTEGER`, because referee and adjacent-match queries use those supported methods on Joomla 5/6. Previously these missing test doubles caused false failures before the actual `createQuery()` assertions could execute.

### Matches selector decimal validation without ext-ctype

`NativeQueryTrait::ids()` uses an ASCII decimal regular expression with a 256-byte token limit rather than `ctype_digit()`, retaining its positive-ID, deduplication and overflow checks while avoiding a dependency on PHP's optional ctype extension. This resolves the module's `php -n` database-selector regression without modifying SQL selector semantics.

### Events Ranking and Project Map: repeatable Joomla HTML web assets (14 November 2026)

The Events Ranking dispatcher now registers its versioned CSS only when the shared Joomla HTML WebAssetManager does not already own that stylesheet, while enabling it on every module render. The Project Map dispatcher now registers the initializer and world map script only once, activates them every render, and preserves the explicit dependency chain from Joomla `core` to `projectmap-init.js` to `worldmap.js`. Existing map script options and the HTML-only document guard remain unchanged. Both new dispatcher methods include detailed PHPDoc, and all four required file header tags are retained. A shared standalone PHP test asserts repeat rendering, distinct document registries, asset registration paths and dependency order. It is wired into the event ranking, project map and all-PHP-metadata workflows; the older Events Ranking workflow contract was updated to require native assetExists/register/use semantics.

### Four Joomla module dispatchers with reusable WebAssetManager entries (14 November 2026)

The AJAX Top Navigation Menu, native Navigation Menu, TeamPlayers and Playground Plan dispatchers now register fixed CSS and JavaScript asset names only once per shared HTML document. Every module instance still enables its assets. The AJAX module retains Bootstrap tabs, two versioned styles, its deferred core-dependent script and per-instance client options. TeamPlayers loads carousel JavaScript only for template C, while Playground Plan loads ticker JavaScript only for the existing zero/zero-padded ticker mode. Non-HTML responses still skip assets. Each new method has descriptive PHPDoc and the original file-level metadata tags remain. The isolated `joomla56_navigation_roster_plan_asset_reuse.php` regression checks repeated calls, independent HTML documents, asset URLs/attributes/dependencies and optional-mode guards; it runs in each modified module gate and the all-PHP metadata audit.

### CI contracts aligned with native Joomla view and dispatcher classes (14 November 2026)

Three older workflows had assertions against obsolete implementation text rather than the behavior they were meant to protect. Playground Plan batch 136 now requires the public application `isClient('site')` guard and forbids a concrete `SiteApplication` import. Compatibility batch 642 uses a class-indented method signature regex to confirm `joomlaDatabase()` rather than demanding an undocumented method appear immediately after `getLayoutData()`. Sportsmanagement/TeamPlayers batch 127 now expects the legacy site view to alias its native HtmlView and checks the public form `$item` on the native administrator HtmlView instead of the compatibility bridge. Existing PHP headers and all native runtime checks stay intact.

### Native module compatibility classes and plugin database injection (23 December 2026)

- GCalendar, Google Calendar and Rquotes now keep their historical APIs in PSR-4 compatibility classes under `src/Helper`. The top-level `helper.php` files only load required dependencies and register the original global class names, including both Google Calendar aliases. Existing parameters, by-reference/static method signatures, database/application guards and output handling are retained.
- The AJAX Top Navigation module now has one checked historical entry point, `helper.php`; its redundant `src/Helper/LegacyNavigationDataHelper.php` was removed. Joomla's native dispatcher continues to use the namespaced helper, and existing overrides using the public top-level compatibility file remain supported. An override directly including the removed internal duplicate should use the top-level file instead.
- The configured sport/quote/association plugin gets its database from the native service provider. Its three installers share one resolver, retaining the validated container fallback only for callers constructing the old plugin alias without provider injection.
- Existing runtime and security assertions were preserved, including numeric boundaries, private error handling and database/application access checks. Historical CI source assertions now inspect the new class files and the current shared MVC alias registries. The new alias fixture checks both load orders and repeated historical includes.
- Local verification covered the changed YAML, embedded Python and shell syntax, unchanged compatibility method bodies and the affected static workflow checks. Actual PHP lint, PHP smoke tests, installation/upgrade and Joomla runtime results require GitHub Actions; they are not certified by the local static checks.

### Further PSR-4 module helpers and native plugin entry points (23 December 2026)

- Moved ten historical module helper implementations into their own namespaced `src/Helper/*CompatibilityHelper.php` classes: Club Icons, Count Rekord, New Project, Random Player, Trainingsdata, Team Statistics Counter, Club Birthday, Events Ranking, Playground Ticker and UEFA Wertung. The old top-level `helper.php` paths now provide checked dependency loading and aliases only. Existing public methods, parameter defaults, reference semantics and the Playground Ticker aliases remain available.
- Removed six redundant plugin PHP entry points and their manifest entries: JSM Bootstrap, ISH Update, JComments, Register Component, SIS Cron and User Profile. Their native `services/provider.php` files already construct the corresponding namespaced extensions. Integrations should boot the installed plugin through Joomla instead of directly including the removed PHP file or constructing the former global class. No bulk deletion of historical files on upgraded sites is attempted here; the clean installation gate checks the new package layout.
- The module alias fixture covers the thirteen recently migrated modules in both load orders and checks public static method signatures. Existing historical source gates inspect the compatibility implementation as well as the entry point; older MVC assertions follow the shared native alias loaders. No functionality is intentionally removed from the module helper API.
- Search and Sportbootstrap plugin bridges remain because they have compatibility consumers. Historical aliases that still support external template overrides or installer paths must be verified before removal. A successful PHP/installation/upgrade test on Joomla 5 and 6 is required before describing the migration as complete.

### Remaining historical module classes in PSR-4 (24 December 2026)

- Moved the remaining ten global helper class implementations from nine site modules (Active Season, Birthday including the instance data facade, First League Overview, Playground Plan, Project Map, Ranking, Sports Type Statistics, TeamPlayers and Team Stats Ranking) to their corresponding `src/Helper/*CompatibilityHelper.php` classes. Historical `helper.php` paths now provide dependency checks, aliases and, for Birthday, its historical sorting-function adapter. Existing public class names, methods, static/instance signatures, default and by-reference parameters, ranking inheritance and dependency guards are retained.
- The alias inventory covers all 22 modules with dedicated compatibility classes and tests both loading orders, repeated includes and the public method shapes. Modules whose aliases already point directly to the primary native helper are unchanged. Historical CI source assertions check the relocated implementations and loaders; the first-league stylesheet contract now matches the existing register/activate behavior.
- Static source checks were reviewed without a local PHP runtime. The PHP 8.3–8.5 alias and lint matrix and real Joomla installation/upgrade tests remain the runtime verification gates; no production deployment is implied.

### Reduced Joomla 5/6 native-only extension package trial (24 December 2026)

- All 28 site module entry files that contain only the Joomla access guard are candidates for the reduced installer; the executable EventsRanking entry remains untouched. The Active Season and AJAX Top Navigation manifests now also identify their service folder as the module entry, consistently with the other modules. The two remaining historical Finder and Sportbootstrap plugin bridges are also tested as native-only extensions, but only if their reviewed SHA-256 contents and their native provider/extension paths match. The installer copies otherwise unchanged manifests with only the obsolete filename declaration removed. Standard packages retain these entry points and source files until installation and upgrade checks confirm that omission is safe.
- The reduced installation matrix checks that every omitted entry is absent on a clean site and that the native provider remains. Upgrade does not force deletion of existing customized files. The archive builder refuses the native-entry trial in a normal release build. Package tests confirm the candidate count, manifest preservation, Finder installer script and retention of a customized module entry.
- Removed the old Joomla installation helper and empty SEPA helper placeholder from the repository after their earlier hash-guarded exclusion passed real reduced installations. Existing installed copies are not automatically deleted, and the historical XML parser is retained for its regression fixture. 

### Administrator QuickIcon and native-entry package verification (24 December 2026)

- Extended the reduced-package entry-point trial to the administrator QuickIcon module. Its historical PHP file contains only the Joomla access guard; the manifest already identifies its native service provider. The same guard, provider/dispatcher existence and manifest identity checks now verify the administrator client explicitly. This brings the trial to 29 module entry files and two plugin bridges; the executable EventsRanking entry remains untouched.
- The ordinary package CI now builds the actual native-entry reduced variant (previously only the real-installation job applied that flag), checks all 31 omissions and permits only the reviewed manifest rewrites. The native-entry files remain in the standard package and out of the automatic legacy cleanup inventory. A separate nested-archive check verifies both plugin bridges and all module entry omissions in the split component/modules installers. The real Joomla test checks the installed manifest and provider lint for the administrator module as well as the site modules and plugins.
- Local targeted Python regressions against the current source manifests and candidate files passed; the previous native-entry reduced run 51535268759 was cancelled. A new successful Joomla 5/6 installation and upgrade result is required before promotion. Local PHP and full installer execution were unavailable; no production deployment or removal of customised installed files is implied.

- Cleaned 42 unused Joomla imports from nine historical module helper entry points after their method bodies moved into PSR-4 classes. Alias registration, direct include behavior, dependency checks and compatibility class implementations are unmodified.

### Reviewed native entry points in all Joomla 5/6 installers (24 December 2026)

- The previous package and module compatibility alias checks passed; the four real Joomla 5/6 reduced installation jobs (run [51558807930](https://github.com/diddipoeler/sportsmanagement/actions/runs/51558807930)) also completed successfully. Promote all 31 reviewed entry-point omissions (28 frontend modules, administrator QuickIcon, Finder and Sportbootstrap plugin bridges) to the standard, compact and independent component/modules installers. The executable EventsRanking entry remains installed, as do the historical module helper alias files.
- All candidate files now have exact SHA-256 allowlist entries. A new or modified source file, including a changed guard literal or comment, remains packaged rather than being inferred to be an unused file. Replacement manifest XML is limited to removing the exact obsolete file declaration; namespaces, native providers, identities, version and installer scripts remain. The historical prune flag remains accepted as a no-op; source entry files remain available for source-level compatibility regression and are not added to the component's hash-based upgrade cleanup inventory. Joomla's own extension installer manages installed manifest changes; preservation of locally modified installed extension entry files is not certified.
- Package CI checks the omissions and manifest bytes in every variant and in ordinary nested split archives; real full/split Joomla installation CI now checks the same 31 omissions on clean sites. A new installed-provider probe resolves the 30 native module dispatcher classes and module services and registers the eight native plugin providers without running plugin event handlers or invoking business operations. This is a structure/registration test, not proof of every module's output or plugin event behaviour.
- Removed 38 unused imports from 21 namespaced module compatibility classes without changing any method bodies or alias APIs. Targeted local Python tests exercised all 31 reviewed candidates, the administrator client guard, modified PHP entries and isolated full/compact archive creation. Local full-package execution and PHP lint were unavailable; new standard installer, full/split migration and provider probe results require fresh GitHub Actions. No production deployment is implied.
