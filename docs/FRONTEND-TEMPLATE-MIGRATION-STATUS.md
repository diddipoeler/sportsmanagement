# Frontend template migration (Joomla 5/6)

Baseline: `aa34f60ac26aa13afbc0be6ab382b46c41c74232`.

- 450 legacy files under `site/views/*/tmpl`; 111 lacked a same-name native counterpart before this batch.
- This batch adds 15 directory index files to existing native template directories and three passive Close compatibility layouts. Close still uses its native web asset action and does not render a template.
- Ranking, Results and Matrix already have native views and main layouts. Their missing legacy partials are not automatically equivalent to missing features. Compare layout contracts and settings before porting them.
- Matchreport, Rankingmatrix and Rankingplayerbillard still lack native HTML views and native main layouts. Port the model/view/template contract together; do not activate unreviewed legacy templates.
- Predictionuser has a native edit layout, while its historical default public profile layout is not yet ported. Do not silently substitute the edit layout for the public view.
- Eleven additional layout files exist under `site/src/View/*/tmpl`; all have native counterparts, but seven differ. Do not delete until explicit paths, overrides and tests are reviewed.
- The installation manifest still includes legacy views. Retain them until all runtime and menu dependencies are resolved.

Before removing any legacy view: inspect explicit path references, validate menu XML, run PHP lint and exercise Joomla 5 and 6 with compatibility plugins disabled. Preserve template overrides and database behavior.

## Follow-up: template path transition

The complete existing template sets for Matchreport, Rankingmatrix and Rankingplayerbillard are copied byte-for-byte to `site/tmpl`. The MVC factory selects these paths only for their bridged site HTML classes, with the old path as a fallback if the new default layout is absent. Native namespaced view classes remain outstanding; existing legacy presentation dependencies remain required. Results also receives its hidden form layout metadata. No legacy files removed. Runtime and override precedence need Joomla integration testing.

## Native layout consolidation

Ranking explanation, round navigation and project information are extracted from the native main layout to independently overridable partials, preserving existing conditions and output. Historical Results `form_bootstrap` requests are normalized to the permission-checked native `form` layout. Matrix receives a native hint partial. Legacy cross-view partials and Flash metadata are not copied blindly. PHP and Joomla runtime validation remain outstanding.

Matrix's native main layout now delegates its configured help output to the new hint partial.

## Ranking and matrix partials

Native ranking compatibility partials now delegate to the native table, navigation, legend and RSS renderers. The table variants preserve the previous active table state. The native main layout restores the configured ranking help text. The matrix table body is extracted to a native partial with a division entry point; Russian matrix behavior is not yet ported. Legacy files remain for cross-view callers. Runtime validation is still required.

## Results pagination and compatibility entry point

The native Results renderer delegates its existing Joomla pagination controls to `default_pagination.php`, replacing the historical global-function implementation for native callers. `default_results.php` delegates to the existing native match renderer. Legacy files remain for compatibility. The inventory before this batch contained 376 legacy PHP/XML layouts, 33 without same-name native counterparts; this batch adds two counterparts. Public prediction profiles and Russian matrix rendering still need separate implementation and testing.

## Native ranking and results editor partials

Extracted the existing native ranking headings, rows and tabs, plus the results editor match-row loop, into four same-name native partials. These are scoped PHP includes to retain the established local rendering variables and permission checks; they are not standalone legacy-layout replacements. No legacy files removed. Runtime and PHP lint verification remain outstanding.

## Russian matrix and results matchday navigation

Restored mirrored score presentation for the Russian matrix using the bounded native score helper, retaining standard division matrix behavior. This is a reduced native version; historical icons, colors and individual match links are not yet restored. Results now renders the existing matchday navigation helper when show_pagnav is enabled. Added mirrored score regression assertions and repaired the matrix test fixture's missing template loader. Two additional same-name layouts; legacy files retained. Tests not executed in this session.

## Shared results variants and prediction registration information

Added native compatibility entry points for the three historical results display styles and two editor row variants, plus the old Joomla ranking entry point. The normal results page now uses style0, and the DFC-day editor uses its scoped row include. These entry points reuse the common native renderer, not the original distinct style presentation; the historical style3 was a placeholder. The prediction entry info partial delegates to the existing guest and registration layouts without changing access conditions. Seven additional same-name files; no legacy files deleted. Ranking club names and project images still require data preparation. PHP lint and runtime tests not executed in this session.

## Prediction member public profile and tournament metadata

Added a minimal native read-only prediction member profile with separate edit authorization and a strict show_profile check. Only configured name, registration date and slogan are displayed; statistics, avatar, favourites and competitive predictions are not yet ported. Legacy edit_modus=1 selects the protected editor. Copied the existing empty tournament metadata without advertising a new menu layout. Four additional same-name files; no legacy files removed. Runtime and PHP lint verification remain outstanding.

## Prediction profile charts

Moved the existing native points and per-round ranking chart queries into the shared prediction read model and enabled their use in the single-member profile only after its privacy check. Both chart layouts use the existing server-rendered progress bars and no remote Chart.js or Flash dependency. Two additional same-name files. Ranking reflects the existing native per-round points ordering, not necessarily every historical ranking criterion. Tests and PHP lint remain outstanding.

## Ranking club abbreviation glossary and retired menu inventory

Restored the optional club abbreviation glossary using published entries from the existing club_names table, restricted to countries represented in the project. The six remaining XML-only legacy views (flash, map, overall, predictionflash, predictionoverall, tree) have no legacy or native default PHP renderer at this revision; do not copy their menu definitions into native tmpl or claim their functionality is migrated. The historical rankingalltime genkml3 layout emits a hard-coded demonstration location and is not a production export. No legacy files removed. Runtime and PHP lint verification remain outstanding.

## All-time ranking map and KML

Added opt-in native Leaflet map using distinct club coordinates from selected projects (up to 2000 rows), with actual KML download as a data URI. Historical Google map entry point delegates to the native map. Removed the explicit legacy rankingalltime template fallback. Map disabled by default; no club logos in this map. Three additional same-name files. No old files removed. Runtime, browser download and PHP lint verification remain outstanding.

## Project gallery and match picture compatibility

Added a local project gallery for images/com_sportsmanagement/database/projectimages/<project-id>, bounded to 200 raster images, without following file or project-directory symlinks. External database galleries remain disabled to prevent mixing local and remote project IDs. The historic Results match-picture partial delegates only when invoked in the native imagehandler context; it is not a standalone match editor. Extracted the native image listing into its own partial, retaining POST/CSRF handling. Six unsupported XML-only views remain intentionally unmigrated. Runtime and PHP lint verification remain outstanding.

## Dependency audit and native dispatch

Inventory at db5297f: all 370 historical PHP/XML layouts other than six XML-only menu descriptors have same-name native counterparts. All historical PHP layout names are covered, but not every old feature is equivalent. Of 34 legacy view-format class files, eight lack corresponding native classes: globalviews/html, ical/html, jsonfeed/html, matchreport/html, ranking/pdf, rankingmatrix/html, rankingplayerbillard/html, scoresheet/html. The MVC factory still loads legacy classes from views; the manifest must retain views for now. Dispatcher now accepts results/form_bootstrap as native and routes predictionuser default edit_modus=1 to the authorized native editor, preserving the richer predictionusers public alias otherwise. Six historical XML-only menus remain unchanged pending retirement checks on installed menu records. No legacy files removed. Runtime and PHP lint verification remain outstanding.

## Native rankingmatrix class

Added a namespaced model and view reusing the existing project-scoped combined data implementation. The native main layout renders only ranking and matrix sections, with menu order preserved. This compact renderer does not reproduce historical PDF/Excel/MediaWiki export, map, all-ranking or tab options; legacy source remains installed. PHP lint and runtime tests not executed. Six XML-only historical descriptors remain outstanding.

## Native calendar HTML entry points

Added native HTML-format JSON feed and fixture iCalendar view classes. JSON reuses the authorized native raw feed and sends only JSON. Fixture iCalendar uses project-scoped published matches, real team names, UTC timestamps, escaped and folded calendar text, and a download response. Only explicit match venues are exported; historic team/club venue fallbacks are not restored. Calendar subscriptions and output headers need Joomla integration testing. A standalone fixture calendar regression test was added, not executed here. Six XML-only historical descriptors remain outstanding. No legacy files removed.

## Frontend and administrator path inventory

Inventory at `701f8dc449519e2bf8775fe1c22a3d6516b559ae`: site has 450 legacy template files, 437 same-path counterparts and 13 unmatched files (six XML-only menus, five index files and two text files). Administrator has 377 legacy template files, 205 same-path counterparts and 172 unmatched files. These counts include non-PHP files and do not measure feature parity. The five site legacy format classes without a case-insensitive corresponding native path are globalviews/html, matchreport/html, ranking/pdf, rankingplayerbillard/html and scoresheet/html. The scoresheet HTML legacy route generates a filled PDF and must not be replaced with a passive HTML renderer. The native match edit layout already consolidates multiple historical partials; do not copy all missing administrator files blindly. Keep legacy paths until caller and runtime checks are complete.


## Frontend PHP layout single-source consolidation (20 December 2026)

- The remaining 57 historical frontend PHP layout entry points now contain only a Joomla guard and direct delegation to their native counterpart. All 314 historical `site/views/*/tmpl/*.php` files use a single native implementation in `site/tmpl/`, including shared layouts, predictions, teamplan, tournament and exports. The existing names remain available for compatibility; no files or menu descriptors were deleted.
- Both historical Teamplan display styles now use the native view's validated team, season and database context, prepared match events/substitutions, shared logo and optional comments helpers, and the existing delegated accessible event toggle instead of legacy global model calls. Shared map and section headers use the site application context; the tips and warnings no longer branch for pre-Joomla-4 icon styles.
- The new PHP 8.3/8.4/8.5 workflow verifies every historical PHP entry point, lints the native and compatibility layouts, and guards those presentation contracts. This is path and source consolidation, not a feature-parity assertion: some native prediction, map, extended-data and tournament layouts are more compact than their historical implementations. Custom overrides, external maps, comments integrations and all display configurations still require runtime verification. Six XML-only historic menus remain a separate compatibility decision.
