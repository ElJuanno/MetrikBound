# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

MetrikBound is a Laravel 10 (PHP 8.1+) survey platform with a **Canva-style visual builder**: survey blocks are freely positioned on an A4 "paper" canvas (absolute x/y/w/h/z), not a linear form. UI text, comments, and commit messages are in Spanish — match that.

## Commands

```bash
composer install && npm install
```

```bash
npm run dev
```

```bash
php artisan serve
```

Build assets for production (required before the builder works without the Vite dev server):

```bash
npm run build
```

Database — MySQL 8 runs in Docker (`docker-compose.yml`); PHP, artisan and vite stay on the host:

```bash
docker compose up -d
```

That creates two databases: `metrikbound` (dev, used by `.env`) and `metrikbound_testing` (used by `.env.testing`). Adminer is on `http://localhost:8081`. `docker compose down -v` deletes the data.

```bash
php artisan migrate
```

Tests — `phpunit.xml` still has the sqlite/`:memory:` lines commented out, so `RefreshDatabase` runs against MySQL. It is safe because `phpunit.xml` sets `APP_ENV=testing`, which makes Laravel load `.env.testing` and point at the separate `metrikbound_testing` database. Don't remove that file or the suite will start wiping the dev database again.

```bash
vendor/bin/phpunit
```

Single test / filter:

```bash
vendor/bin/phpunit --filter test_all_available_templates_create_builder_ready_surveys
```

Formatting (Laravel Pint, StyleCI `laravel` preset with `no_unused_imports` disabled):

```bash
vendor/bin/pint
```

Custom artisan command: `php artisan surveys:generate-tokens` backfills `share_token` on surveys missing one.

## Architecture

### Dual persistence: `builder_state` is the source of truth

Every survey stores its content **twice**, and this is the single most important thing to understand:

1. `surveys.builder_state` — a JSON blob `{ v: 2, page: {...}, blocks: [...] }`. This is what the builder reads on load, what autosave writes, and what **public rendering and results analysis read**. It is canonical.
2. `survey_blocks` + `questions` + `question_options` — a normalized mirror written by per-block create/update/delete endpoints. `BuilderController::edit()` only falls back to reconstructing state from these tables when `builder_state.blocks` is empty.

`resources/js/builder/main.js` writes to both on every edit: `createBlockInDatabase` / `updateBlockInDatabase` (debounced ~500ms) hit the normalized tables, then trigger `autosaveDebounced()` which POSTs the whole snapshot to `builder.autosave`. Changing block behaviour usually means touching both paths, and `BuilderController::mapBuilderType()` / `mapDbTypeToBuilderKind()` must round-trip the kind.

Note the mapping tables in `BuilderController` are incomplete relative to `BLOCK_DEFAULTS`: newer kinds (`q_yesno`, `q_stars`, `q_numeric`, shapes, bands, highlight/callout/badge blocks) fall through to `paragraph`/`text`. They survive because `builder_state` is what actually gets read back.

### Answers are keyed by block index, not question ID

`answers.question_id` is written as `null`. The public form names inputs `answers[<index into builder_state.blocks>]` (`surveys/public/show.blade.php`) and `PublicSurveyController::submit()` inserts one `Answer` row per answered question block, storing that index in `answers.block_index`.

`ResultsController::groupAnswersByBlock()` maps answers back to blocks by `block_index`, falling back to **ordinal position among question blocks** for legacy rows written before that column existed. The ordinal fallback is only approximate: it drifts as soon as a respondent skipped an optional question, since skipped questions produce no row. New code must always write `block_index`.

Reordering or deleting a question block in an already-answered survey still re-points historical answers, because the index is positional. Preserve block order when editing these code paths.

### Builder frontend (`resources/js/builder/`)

Vanilla ES modules, no framework. The builder is its own Vite entry (`resources/js/builder.js`), loaded only by `layouts/builder.blade.php`; `app.js` is Alpine + bootstrap and is what public pages get. Don't import builder modules from `app.js` — that puts the whole editor on the respondent's page.

- `config.js` — `BLOCK_DEFAULTS` keyed by block *kind*, plus fonts, sizes, page presets, `DEFAULT_PAGE_STATE`. **Every block type starts here.**
- `blocks.js` — `createBlockModel(kind, x, y)` clones defaults into a runtime block (`id` local, `dbId`/`questionId`/`optionIds` filled after the server round-trip).
- `store.js` — plain mutable singleton `BuilderStore`, plus `migrateBuilderState()` (v1→v2) and `exportStateSnapshot()` used by autosave.
- `render.js` — DOM rendering per kind, canvas rendering, and the inspector/properties panel bindings.
- `main.js` — drag/drop, selection, resize, snapping + alignment guides, zoom, keyboard shortcuts, persistence. Exposes `window.builderAutosave`, `window.builderPersistBlock`, `window.renderCanvas` etc. because `edit.blade.php` inline scripts call them.
- `styles.js` — style resolver, twin of `App\Support\BlockStyles`.
- `templates.js` — one local canvas template plus the server catalog, fetched lazily from `GET /builder/templates` when the Plantillas tab is opened.

**Zoom**: the canvas is scaled with a CSS transform, so `getBoundingClientRect()` returns scaled values. Any new pointer maths must route deltas through `toPaperUnits()` — the model stores unscaled paper coordinates.

**Undo/redo**: history lives in `store.js`. Call `pushHistory(label)` *before* mutating; same-label pushes within 600ms coalesce into one step. For continuous gestures, push on first actual movement, not on mousedown, or a plain click adds a no-op step.

The Blade view `resources/views/builder/edit.blade.php` (~2400 lines) holds the whole builder chrome, the tool palette (`.tool[data-type=...]`), and inline styles/scripts. It bootstraps the JS via globals: `window.__BUILDER_STATE__`, `__AUTOSAVE_URL__`, `__BLOCK_CREATE_URL__`, `__BLOCK_UPDATE_URL_TEMPLATE__` / `__BLOCK_DELETE_URL_TEMPLATE__` (with a `__BLOCK_ID__` placeholder), `__CSRF__`.

`resources/views/builder/builder.js` is a dead pre-refactor prototype — not loaded by Vite.

### Rendering happens three times

The same block kind must be implemented separately in:

1. `resources/js/builder/render.js` — editor canvas
2. `resources/views/surveys/public/show.blade.php` — public respondent view (a long `@if($kind === ...)` chain, absolutely positioned, sorted by y/x while keeping `originalIndex` for input names)
3. `resources/views/results/show.blade.php` + `ResultsController::show()` — aggregation and charts

Plus the defaults in `config.js` and an entry in `catalog.js`. `NUEVOS_TIPOS_PREGUNTAS.md` documents this checklist as it was applied for `q_yesno` / `q_stars` / `q_numeric`.

**The palette is generated, not hand-written.** `resources/js/builder/catalog.js` is the single list of palette entries (`kind`, `label`, `group`, optional `preset` props, `span`); `renderPalette()` in `main.js` builds each card and draws its thumbnail with the real `renderBlockElement`, so a preview can never drift from the block. Adding a palette entry is one line — do not add tool markup to `edit.blade.php`.

**Style properties are the exception** — they go through twin resolvers that both renderers call: `resources/js/builder/styles.js` and `app/Support/BlockStyles.php`. These two must stay in lockstep; a parity check comparing their output across edge cases is the way to verify that. Adding a style property means: the resolver pair, a row in `STYLE_CONTROLS` (render.js), and a control in the inspector markup.

Fonts follow the same idea: `config/builder.php` is the single catalog, read by `App\Support\BuilderFonts` (Google Fonts URL + CSS stack) and by `config.js` through `window.__BUILDER_FONTS__`.

### Two unrelated "template" systems

- `SurveyController::templateCatalog()` (PHP) — 10 server-side survey templates; `POST /surveys/from-template` builds a full `builder_state` from them. Covered by `tests/Feature/TemplateCreationTest.php`, which asserts every catalog entry produces a builder-ready survey.
- `resources/js/builder/templates.js` (JS) — canvas layout templates inserted from inside the builder.

They do not share code. Adding a survey template to one does not add it to the other.

### Sharing and access

`surveys.share_token` (UUID, auto-generated on create and on builder open) drives the public routes `/s/{token}` and `/s/{token}/submit`. The survey must be `status = 'published'`; the query params `?mode=anon|anonymous|registered` bypass that check **only for the survey owner** (`PublicSurveyController::resolveSurvey()`). `response_mode = 'registered'` renders `surveys/public/registered.blade.php` (a blurred preview + login prompt) instead of redirecting. Duplicate-submission guards use `user_id` when authenticated, otherwise a SHA-256 hash of the IP.

Every `BuilderController` action calls `authorizeSurvey()` / `authorizeBlock()` — survey ownership is not enforced by middleware, so any new builder endpoint must call them explicitly. `tests/Feature/SurveyAuthorizationTest.php` covers this.

Auth is Laravel Breeze (Blade) plus Socialite Google OAuth (`/auth/google`).

### Known remaining issues

- `BuilderController::mapBuilderType()` does not cover the newer kinds; `survey_blocks.type` for those rows is wrong. Harmless only while `builder_state` stays canonical.
- `survey_access`, `survey_views`, `survey_collaborators`, `survey_drafts` tables exist in migrations but have no models or code references.
- The FK migrations declare each foreign key twice (named + unnamed), producing duplicate indexes.
- The builder has no undo: `Delete`/`Backspace` on a selected block deletes it immediately, server-side included.
