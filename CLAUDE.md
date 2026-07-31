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

That creates two databases: `metrikbound` (dev, used by `.env`) and `metrikbound_testing` (used by `.env.testing`). Adminer is on `http://localhost:8081` and **Mailpit on `http://localhost:8025`** — every mail the app sends lands there and none of it leaves the machine.

`MAIL_HOST` is `127.0.0.1`, not `mailpit`, for the same reason `DB_HOST` is: what connects is artisan, from the host, outside Docker's network. The container name only resolves between containers. Before this, `.env` named the container *and* the container did not exist, so "¿Olvidaste tu contraseña?" failed on connect — a broken recovery flow is invisible until somebody is locked out. `tests/Feature/CorreoDeDesarrolloTest.php` pins both halves. `docker compose down -v` deletes the data.

```bash
php artisan migrate
```

Tests — `phpunit.xml` still has the sqlite/`:memory:` lines commented out, so `RefreshDatabase` runs against MySQL. It is safe because `phpunit.xml` sets `APP_ENV=testing`, which makes Laravel load `.env.testing` and point at the separate `metrikbound_testing` database. Don't remove that file or the suite will start wiping the dev database again.

```bash
vendor/bin/phpunit
```

Frontend tests (Vitest + jsdom, `resources/js/**/__tests__/*.test.js`):

```bash
npm test
```

**The two suites share fixtures.** `tests/fixtures/block-styles.json` and `page-styles.json` hold the expected output of the twin resolvers; neither side generates them — `resources/js/builder/__tests__/parity.test.js` and `tests/Unit/ResolverParityTest.php` both assert against the file. When one resolver drifts, only its suite fails, which tells you which side moved. Changing the behaviour on purpose means updating the fixture, and that is exactly the moment to check both languages.

Note `npm install` needs `--legacy-peer-deps`: `laravel-vite-plugin` declares a peer of `vite@^5||^6` while the project runs `vite@8`. That predates the test setup.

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

### `builder_state` is the only thing the editor writes

`surveys.builder_state` — a JSON blob `{ v: 2, page: {...}, blocks: [...] }` — is canonical. The builder reads it on load, autosave writes it, and public rendering plus results analysis read it. **There is one write path: `autosaveDebounced()` POSTing the whole snapshot to `builder.autosave`.**

`survey_blocks` + `questions` + `question_options` are a **derived projection**, not a parallel source. `App\Support\SurveyProjection::rebuild()` regenerates them from `builder_state`, and it is called on publish only. Editing a survey never touches them. Don't reintroduce per-block endpoints — that was the old design and it doubled the write path for tables almost nothing reads.

`BuilderController::edit()` still reconstructs state from the projection when `builder_state.blocks` is empty, which only happens for surveys predating the JSON blob.

### Answers are keyed by the block's stable id

`answers.question_id` is always `null`. The public form names inputs `answers[<index into builder_state.blocks>]`, but on submit `PublicSurveyController` stores the block's **stable `id`** in `answers.block_id` alongside the index.

`ResultsController::groupAnswersByBlock()` resolves in three tiers: `block_id` first, then `block_index`, then ordinal position among question blocks. Only the first survives reordering — the other two are legacy fallbacks. **New code must write `block_id`.**

A backfill migration converted existing `block_index` values into `block_id`, so reordering a question no longer re-points historical answers.

### Builder frontend (`resources/js/builder/`)

Vanilla ES modules, no framework. The builder is its own Vite entry (`resources/js/builder.js`), loaded only by `layouts/builder.blade.php`; `app.js` is Alpine + bootstrap and is what public pages get. Don't import builder modules from `app.js` — that puts the whole editor on the respondent's page.

- `config.js` — `BLOCK_DEFAULTS` keyed by block *kind*, plus fonts, sizes, page presets, `DEFAULT_PAGE_STATE`. **Every block type starts here.**
- `blocks.js` — `createBlockModel(kind, x, y)` clones defaults into a runtime block. `id` is generated once and is what answers reference — never regenerate it for an existing block.
- `store.js` — plain mutable singleton `BuilderStore`, plus `migrateBuilderState()` (v1→v2) and `exportStateSnapshot()` used by autosave.
- `render.js` — DOM rendering per kind, canvas rendering, and the inspector/properties panel bindings.
- `main.js` — drag/drop, selection, resize, snapping + alignment guides, zoom, keyboard shortcuts, autosave. Exposes `window.builderAutosave`, `window.builderPersistBlock`, `window.renderCanvas` etc. because `edit.blade.php` inline scripts call them.
- `styles.js` — style resolver, twin of `App\Support\BlockStyles`.
- `align.js` — pure align/distribute maths. Takes blocks, returns only the ones that move, touches neither store nor DOM.
- `pages.js` — page helpers, twin of `App\Support\SurveyPages`. A block belongs to a page through `props.page` (int, default 0). This was chosen over restructuring `builder_state.blocks` into a tree: it is additive, needs no migration, and everything that depends on the flat list — answers by `block_id`, validation, CSV, conditions — keeps working unchanged. **Submission stays single**: pages are visual grouping, so there is no partial state to store.
- `conditions.js` — condition evaluator, twin of `App\Support\ConditionEvaluator`. A block's `props.condition` (`{blockId, operator, value}`) decides whether it shows. There are no sections in this product, so branching is show/hide, not jump-to-section.
- `resize.js` — pure 8-handle resize maths (`resizeBox(handle, start, dx, dy, opts)`). Same idea: the arithmetic is testable without a browser.
- `templates.js` — one local canvas template plus the server catalog, fetched lazily from `GET /builder/templates` when the Plantillas tab is opened.

**Zoom**: the canvas is scaled with a CSS transform, so `getBoundingClientRect()` returns scaled values. Any new pointer maths must route deltas through `toPaperUnits()` — the model stores unscaled paper coordinates.

`resources/js/survey.js` runs conditions and paging **together**, not as separate features: a condition can empty a whole page, and that step must disappear from the flow instead of showing a blank sheet. `nonEmptyPages`/`nextNonEmpty`/`resolveCurrentPage` in `pages.js` hold that logic and are unit-tested.

**Conditional logic runs in three places and must agree**: `conditions.js` in the editor, `resources/js/survey.js` live on the public page, and `ConditionEvaluator` server-side. The server one is not decoration — it is what stops a hidden `required` question from blocking submission forever, and what keeps answers to hidden questions out of the database. `tests/fixtures/conditions.json` is asserted by both languages.

**Selection is a list.** `store.selectedIds` is the real selection; `selectedId` is the last one touched and exists because the inspector edits one block at a time. Anything acting on "the selection" must read `getSelectedBlocks()`, not `getSelectedBlock()`.

**Undo/redo**: history lives in `store.js`. Call `pushHistory(label)` *before* mutating; same-label pushes within 600ms coalesce into one step. For continuous gestures, push on first actual movement, not on mousedown, or a plain click adds a no-op step.

The Blade view `resources/views/builder/edit.blade.php` holds the builder chrome and inline scripts. **Its CSS lives in `resources/css/builder.css`** together with the layout's — one file, loaded after `app.css` because its tokens override Tailwind's. Don't put `<style>` back in the views. It bootstraps the JS via globals: `window.__BUILDER_STATE__`, `__AUTOSAVE_URL__`, `__BUILDER_TEMPLATES_URL__`, `__CSRF__`.

### Rendering happens three times

The same block kind must be implemented separately in:

1. `resources/js/builder/render.js` — editor canvas
2. `resources/views/surveys/public/show.blade.php` — public respondent view (a long `@if($kind === ...)` chain, sorted by y/x while keeping `originalIndex` for input names)

   Each block's position ships as CSS variables on `.s-block` (`--x/--y/--w/--h`), never as inline `position:absolute`. Below 860px a media query flips `.s-block` to static flow, which is why the variables matter — an inline style could not be overridden. Decorative `shape_*` blocks carry `.s-decor` and are hidden there.
3. `resources/views/results/show.blade.php` + `ResultsController::show()` — aggregation and charts

Plus the defaults in `config.js` and an entry in `catalog.js`. `NUEVOS_TIPOS_PREGUNTAS.md` documents this checklist as it was applied for `q_yesno` / `q_stars` / `q_numeric`.

### The builder guides instead of assuming

An empty page shows a **hint card on the paper itself** ("La hoja está vacía…"), drawn by `actualizarGuiaVacia()` in `render.js` on every canvas render and removed the moment a block exists. It is editor chrome, never part of `builder_state`. A fresh survey used to be a blank A4 with no visible first action.

The palette has a **search box** (`#paletteSearch`, bound in `main.js`) that filters the active tab by card text and hides group headers left without visible cards. It matches the whole card — label *and* thumbnail text — so "nota" also finds blocks whose example content mentions notes, which is the useful behaviour.

The inspector's ~40 flat fields are chunked by `.propDivider` headings — *Texto*, *Aspecto*, *Examen y lógica*, *Ajustes del bloque*. Inserted markup only: no field moved, no id changed, so `render.js`'s show/hide toggles are untouched.

Inspector sections are **native `<details class="propGroup">`**, and which ones you collapse is remembered per browser in `localStorage` (`builder_grupos_cerrados`, same convention as `builder_theme`). The stored key is each section's `data-grupo`, not its visible title, so renaming a heading cannot lose the preference; the list stores *closed* sections, so a newly added section starts open. The three text-styling fields (B/I/U, interlineado, espaciado) were moved up into *Texto* where they belong; everything else kept its position and every id survived, so `render.js`'s show/hide logic needed no change.

Block **example texts** are sample content, not control names: a freshly dropped block used to publish "Checkbox múltiple" or "Combo box" as its question if nobody edited it. The defaults live in `config.js` **and again as fallbacks in `render.js`** — both publish text when the author doesn't type, so `test_block_example_texts_guide_instead_of_confusing` scans both files. Widening that guard to whole files (not just `html:` strings) is what caught the last stray "del callout" fallback.

Palette labels are Spanish; `test_palette_labels_are_spanish` bans anglicisms (`Callout` was the only one among 52 — now "Recuadro con título") with whole-word matching, because `Text` must not fire on "Texto".

**The palette is generated, not hand-written.** `resources/js/builder/catalog.js` is the single list of palette entries (`kind`, `label`, `group`, optional `preset` props, `span`); `renderPalette()` in `main.js` builds each card and draws its thumbnail with the real `renderBlockElement`, so a preview can never drift from the block. Adding a palette entry is one line — do not add tool markup to `edit.blade.php`.

**Style properties are the exception** — they go through twin resolvers that both renderers call: `resources/js/builder/styles.js` and `app/Support/BlockStyles.php`. These two must stay in lockstep; a parity check comparing their output across edge cases is the way to verify that. Adding a style property means: the resolver pair, a row in `STYLE_CONTROLS` (render.js), and a control in the inspector markup.

Fonts follow the same idea: `config/builder.php` is the single catalog, read by `App\Support\BuilderFonts` (Google Fonts URL + CSS stack) and by `config.js` through `window.__BUILDER_FONTS__`.

### The visual system is enforced, not documented

`resources/css/app.css` declares the system (`.card`, `.card-flush`, `.badge-*`, `.btn-*`, `.label-eyebrow`, `.icon-chip`, `.delta-*`, `.nav-link-*`) and `tailwind.config.js` holds the scales. For a long time those classes existed and **nothing used them**: 26 hand-rolled copies of the card markup, the status badge drawn three different ways, the same uppercase label written with three weights and three tracking values, and five sizes of page `<h1>`. Drift like that is invisible per-file and obvious once the pages sit side by side.

`tests/Unit/DesignSystemTest.php` is what keeps it from coming back. It does the WCAG contrast arithmetic on the scales in `tailwind.config.js` (that is how `slate-500` was caught at 3.63:1 against the sunken surface — the colour of every label in the product), and it fails the build when a view re-copies a system pattern, uses `font-bold`, hardcodes the body background over `--surface-muted`, or names a class that `app.css` does not declare. **Changing a component means changing `app.css`, not the views.**

`tests/Feature/VistaSnapshotTest.php` is a bench, not a regression test: it is skipped unless `VISTAS_OUT` points somewhere, and then it renders every authenticated screen to HTML so the design can actually be looked at without logging in.

```bash
VISTAS_OUT=public/_vistas vendor/bin/phpunit --filter VistaSnapshotTest
```

Point `VISTAS_OUT` at `public/_vistas` (gitignored) and the dev server serves the dump, so the assets resolve and the builder's JS actually runs. It also writes an `index.html` with every template rendered twice — once in the editor and once as a respondent sees it — plus a bar per A4 sheet showing how full it is, which is how the balancing was checked by eye.

Two heading roles cover the product: `.page-title` inside the app, `.display-title` on the portada and the auth screens. The second half of a title goes in `.page-title-soft`. Pages no longer carry a `.page-kicker` that repeats the heading right above it.

`config/app.php` sets `locale` to `es`. It was `en`, so every `diffForHumans()` rendered "1 day ago" in the middle of Spanish copy; `tests/Unit/FechasEnEspanolTest.php` asserts it. `lang/es/` translates the framework's surface — `auth`, `passwords`, `validation`, `pagination` — plus `lang/es.json` for Breeze's `__('…')` strings and the reset email. Before it existed, a wrong password answered "These credentials do not match our records" in the middle of a Spanish screen and the paginators said *Previous / Next*. `validation.php` ends with an **`attributes` map** (email → correo, ends_at → fecha de cierre…) so errors read like sentences instead of naming form fields. `tests/Feature/MensajesEnEspanolTest.php` checks through the real routes, not by reading the files. `fallback_locale` stays `en` for anything still untranslated.

### The block box is a minimum, not a lid

`.s-block` in the public view and the canvas block in `render.js` both size from the model's `h` with **`min-height`**. With a fixed `height` a question whose content did not fit kept painting outside its box and landed on top of the next one — a four-option radio declared at 120px needs about 300 — and `overflow: visible` meant this happened on the respondent's page too, not only in the editor. Shapes and bands (`fixedHeightKinds` in `render.js`, `.s-decor` in the public view) keep an exact height: there the height *is* the figure.

Palette thumbnails scale with `transform`, which does not affect layout, so **the stage box is sized in unscaled units**. Setting it to `w * scale` shrank it once and then the transform shrank it again, so text spilled out of its own box and `overflow: hidden` cut it ("Subtítulo" rendered as "Subtítu"). The width always fits; only the height crops, from the bottom, with the `.isCropped` fade saying there is more.

`tests/Unit/BuilderLayoutTest.php` guards these, plus two things that made the editor unusable: children of `.row2` need `min-width: 0` or CSS Grid's `min-width: auto` pushes the colour field out of the inspector and gives the whole page a horizontal scrollbar, and **`.rightPanel` may never be `display: none`** — it used to vanish below 1360px, so on a 1366px laptop you could select a block and had no way to edit it. It is a slide-in drawer there now, driven by the `editandoBloque` class that `render.js` toggles with the selection.

### Absolutely positioned inputs escape the inspector

`.styleToggle input` is a hidden radio at `position:absolute`. Without `position:relative` on its label it resolves against the initial containing block, landing far down the page and stretching the document ~240px past the viewport — a blank strip under the editor. It only became visible once `.rightPanel` stopped being `display:none` below 1360px.

Inspector controls are styled **by element** (`.rightPanel input[type=...]`, `select`, `textarea`), not by class: 21 inputs and 5 selects carried no class at all and rendered as browser defaults beside styled ones. By element, a new control cannot be forgotten.

### Sharing a draft hands out a link that only works for you

`?mode=anon|registered` bypasses the published check **for the owner only**. The builder's share panel therefore gave the owner a link they could open themselves while everyone else got a 404 — tested, shared, and only then discovered. The panel now says so and offers to publish; `tests/Feature/CompartirBorradorTest.php` pins both halves. A survey with no blocks renders an explicit empty state instead of a blank sheet with a submit button under it (`tests/Feature/EncuestaVaciaTest.php`), which is what made "Vista previa" look broken on a freshly created survey.

### A kind the public view doesn't know about disappears silently

The `@if($kind === ...)` chain in `surveys/public/show.blade.php` has **no default branch**, so a block type it doesn't handle does not error — it renders nothing. Twelve palette kinds were in that state (`badge`, `callout`, `number_heading`, `footer_band`, `highlight_*`, `quote`, `list_numbered`, `field_line`, `field_date_line`, `field_signature`, `document_note`): the author saw them on the canvas, published, and respondents got a page missing its section headings, its instructions and its numbering. `tests/Feature/BloquesLleganAlPublicoTest.php` walks the whole of `catalog.js` and asserts each kind leaves something inside its `.s-block` wrapper. `spacer` and `img` are the documented exceptions — blank space and an image with no image are *supposed* to draw nothing.

Grepping for `$kind === '...'` undercounts: some branches use `str_starts_with` or share a condition. The test is the reliable list.

`divider` had two `@elseif($kind === 'divider')` branches; the first hardcoded the colour and the second — the one that honours `dividerColor`/`dividerThickness`/variant — was unreachable behind it.

### Templates are laid out in A4 pages, not on one long roll

`SurveyTemplates::blocks()` reserves vertical space through a closure that opens a new page (`props.page`) when the next block would cross `ALTO_UTIL`. A question and its `number_heading` are reserved together so the heading never ends up at the foot of one sheet with its options on the next, and `footer_band` is placed on the last page that already has content rather than opening one of its own.

Short question types (`PREGUNTAS_ESTRECHAS` — yes/no, stars, scale, numeric, date, single-line text) are **paired into two columns**. A yes/no was taking the full 654px to draw two buttons and cost as much vertical room as a five-option radio, which is what produced roughly one question per sheet. Pairing took the ten templates from 30 pages at 67% fill to 22 pages at 76%, with no sheet left without questions.

The closing (divider + "Gracias") is reserved **together with the last question**, so it can never open a sheet of its own for a single line of thanks.

Pages are **balanced, not filled top-down**. `limiteEquilibrado()` first asks how many sheets are needed at full height, then binary-searches the *lowest* per-page height that still fits in that same number of sheets — lowering the ceiling without being allowed to add pages is what forces every sheet to carry a similar amount. Greedy filling left the first sheet at 89% and the last at 39%, which reads as a survey that ran out halfway. The worst spread across the ten templates went from 50 points to 26; most are under 15. Page count and average fill are unchanged (22 sheets, 76%) — the same content, spread evenly.

`test_the_pages_carry_similar_amounts` measures the **spread** between the fullest and emptiest sheet, not a minimum: with balanced pages, every sheet at 55% is a correct outcome and a floor would reject it. It does not go below 30 points because rows are chunky — a five-option question is about 350px and cannot be split finer.

`altoEncabezado($enunciado, $ancho)` computes the numbered heading's height instead of assuming 76px. That constant was measured at full width; in half a column the label wraps and the heading grows to 90, so the question — placed 76px below — landed on top of its own title. The model is calibrated to **never under-reserve**: checked in a browser across labels from 30 to 99 characters at both widths, it errs high by up to 26px, and over-reserving costs a little whitespace while under-reserving costs an overlap.

`SurveyTemplates::estimatedHeight()` is the single height table, and its numbers come from **measuring the rendered blocks in a browser**, not from estimating. The previous values were short by 32–62px each because none of them counted the 16px of padding `.block` puts above and below — which is why the numbered heading used to overlap its own question. `tests/Unit/PlantillasEncajanTest.php` asserts nothing falls off a sheet, nothing overlaps within a page, and the sheet stays A4; it calls the production function rather than keeping a second copy of the table.

### Inter was declared but never served

`tailwind.config.js` has named Inter as the product typeface from the start, but only `layouts/builder.blade.php` loaded any webfont — every other page rendered in the system stack. `document.fonts` was empty and Inter measured identical to the fallback, which is how it went unnoticed: nothing looks broken, it just looks less considered. The negative tracking on the headings was calibrated for Inter, so even the spacing was wrong.

`BuilderFonts::interfazUrl()` serves it from the same catalog the editor uses, and asks for the **variable axis** (`opsz,wght@14..32,400..700`) rather than static instances — without `opsz` there is nothing for `font-optical-sizing` to adjust and a 36px heading is drawn with the same shapes as 12px body text. Verified in a browser: the same string measures 333.45px at `opsz 14` and 312.36px at `opsz 32`.

The public survey page listed `'Inter'` third in its stack, behind `-apple-system` and `BlinkMacSystemFont`, so it could never have won even once loaded. `tests/Unit/TipografiaTest.php` asserts every view with its own `<head>` loads the font, that Inter is first in every stack that names it, and that the URL keeps the `opsz` axis.

Body copy carries `letter-spacing: -0.011em` (Inter's own recommendation at reading sizes) and `font-feature-settings: 'cv05' 1, 'ss03' 1` — a tailed lowercase *l* so it cannot be read as a capital *I*, and rounded commas and quotes. The single-storey *a* (`cv11`) is deliberately left off: that is a style decision, not a refinement.

### Visible copy is spell-checked by a test

`tests/Unit/OrtografiaTest.php` bans exact misspelled forms in visible text ("Contrasena", "Satisfaccion", "Todavia"…), checks the template catalog's strings, and requires every question ending in `?` to open with `¿`. There were **84 unaccented strings** across the template catalog, the auth screens and the listings, plus stray voseo ("Creá", "Volvé", "a vos") in a product that otherwise uses tú — none of it breaks anything, which is why it accumulated. The banned list holds exact wrong forms, not words: telling apart "practica" (verb) from "práctica" (noun) needs context a test does not have.

The guard caught a leftover (`'Operacion'` in a second option list) on its very first run.

The builder is covered too — its own sweep came back almost clean (its labels were accented from the start), but the rail said **"Text" and "Media"** next to "Preguntas". They are now "Texto" and "Elementos" ("Elementos" because that tab holds image, shapes, bands and form fields, not just media); the `data-tab` keys stay untouched. The banned list includes chrome anglicisms (`Text`, `Upload`, `Delete`, `Settings`, `Preview`, `Submit`) so English labels cannot slip back into a Spanish interface.

### The brand lives in one component

`resources/views/components/logo.blade.php` holds both lockups as **inline SVG**, not `<img>`, so the four selection handles can animate — the mark is a block selected on a canvas, and making the handles pulse in turn says what the product does. It is the only thing in the interface that moves on its own, and it stops under `prefers-reduced-motion` along with `.entra` and `.alza`.

`<x-logo />` sizes by height (`h-7`), `<x-logo nombre />` by width (`w-40`); each leaves the other axis free.

Before this, `images/Logo.png` and `images/logo.png` were referenced by the favicon of **every page** plus the auth screens, the closed-survey page and the builder — and neither file was ever in the repository. A broken favicon breaks nothing visible, so it had been 404ing from the start. `tests/Unit/AssetsExistenTest.php` walks every `asset('…')` in the views and fails when the file is not on disk.

The PNG icons are **generated**, not exported: `tools/generar-favicons.py` rasterises the same geometry as the SVG and writes the PNG itself (zlib is in the stdlib; there is no ImageMagick or GD here). Copying base64 out of the browser by hand was tried first and one mangled character left the `IDAT` chunk with a bad CRC — a file of plausible size that simply did not render. `AssetsExistenTest` now walks every chunk and checks its CRC, so a truncated or corrupted icon fails the suite instead of silently disappearing.

iOS ignores SVG for `apple-touch-icon`, which is why the 180px PNG exists at all.

```bash
python tools/generar-favicons.py
```

`.page-shell` widens to 1520px at `2xl`. Capped at `max-w-6xl` it left about 240px of dead air per side on a 1920px screen; it is now around 50.

**There is no desktop top bar.** It used to repeat `@yield('title')` — the same words as the page's own `<h1>` — under a marketing subtitle, and carried the user chip. Removing it returns about 70px of height and takes the noise off the top; the header now only renders below `lg`, where it holds the logo and the logout button. The user block and *Cuenta* live at the foot of the sidebar (`mt-auto`), which also fills the empty half it used to have.

The sidebar exists only on desktop, so anything that lives *only* in it becomes unreachable on a phone. `$links` feeds both navigations and `$linksPie` only the sidebar, so the mobile pill nav renders `array_merge($links, $linksPie)`. `tests/Feature/NavegacionAlcanzableTest.php` asserts every section appears in **both** navigations — moving *Cuenta* to the sidebar footer silently removed it from mobile until that test existed.

### Two unrelated "template" systems

- `SurveyController::templateCatalog()` (PHP) — 10 server-side survey templates; `POST /surveys/from-template` builds a full `builder_state` from them. Covered by `tests/Feature/TemplateCreationTest.php`, which asserts every catalog entry produces a builder-ready survey.
- `resources/js/builder/templates.js` (JS) — canvas layout templates inserted from inside the builder.

They do not share code. Adding a survey template to one does not add it to the other.

### Collaborators read, they never write

`survey_collaborators` grants **read-only** access to a survey's results. `Survey::isReadableBy()` covers the owner plus collaborators and gates results, CSV export and file downloads; `isOwnedBy()` gates everything that writes — builder, autosave, publish, duplicate, delete, and managing the collaborator list itself. A collaborator cannot invite others: otherwise the owner would lose track of who sees the responses.

The table's `role` enum still has an `editor` value, but **nothing in the code grants it**. Its column default was `editor` and is now `viewer`, so a careless insert grants the smaller permission rather than the larger one.

### The response window is a second gate, next to `status`

`surveys.starts_at` / `ends_at` existed in the first migration and `PublicSurveyController` already checked them, but they were missing from `$fillable` and uncast, so nothing could ever set them. `Survey::isAcceptingResponses()` is now the single predicate — `status === 'published'` **and** inside the window — and both `show()` and `submit()` go through it. A survey outside its window is still published; it just takes nothing.

Out-of-window requests render `surveys/public/closed.blade.php` with a 403 rather than `abort(403, 'texto')`: someone who got the link late needs to see which survey it was and when it opened or closed, not a bare error page. The listings say `Cerrada` / `Programada` instead of `Publicada` for the same reason — otherwise you hand out a link that silently accepts nobody.

Validation rejects `ends_at` before `starts_at`; that combination would leave a survey permanently shut with no visible cause.

### Quiz mode grades on the server only

A survey becomes an exam when **any question carries `points > 0` and a `correct` answer** — `QuizGrader::isQuiz()` derives it from `builder_state`. It used to read `settings_json.quiz.enabled`, which **nothing ever wrote**: the inspector saved points and answer keys perfectly, `QuizGrader` was unit-tested, and no submission was ever graded. `tests/Feature/FlujoExamenTest.php` walks the whole path through the real routes — create, autosave, publish, submit — because that is the only way that kind of gap shows up. An explicit `settings_json.quiz.enabled` still wins if present, so it can be forced off.

`cuentaParaLaNota()` is the single predicate for "this question is graded", shared by `grade()`, `hasScoredQuestions()` and `totalPoints()`. If they disagreed, the survey would be marked out of a different total than the one shown while building it.

The builder shows a live `Examen · N preguntas · X pts` chip whenever a question is scored. Without it you typed an answer key and nothing confirmed the survey had become an exam.

`q_check` answer keys are a **multi-select**. The control was single-choice while `esCorrecta()` compares the whole set, so a select-all-that-apply question with points could not be answered correctly at all.

The old sentence: a survey becomes an exam through `settings_json.quiz.enabled`. Each question carries `points`, `correct` and `feedback` in its props, and `App\Support\QuizGrader` scores the submission. **The answer key never reaches the browser** — sending it so the client could grade would publish it in the HTML. `settings_json.quiz` holds two separate decisions — `showScore` and `showAnswers` — written by `SurveyQuizSettingsController` from a panel on the results page, next to the response window. Neither was reachable before: `QuizGrader` read them and nothing wrote them, so the corrected detail never appeared and the per-question `feedback` the author writes was never seen by anyone.

They are separate on purpose. The score is usually meant to be shown; the answer key almost never is, because **whoever submits once walks away with it** and can pass it on. The panel says so, since that is a decision to take before handing out the link rather than after.

Each row of the corrected detail carries its question text. Without it the respondent got a list of ✓ and ✕ with no way to tell which question each one referred to.

`answers.awarded_points` holds what each single answer earned. The automatic pass writes it on submit, so **grading by hand is just editing that number** and the person's score is always its sum — there is never a second source of truth to reconcile. `GradingController` recomputes `responses.score` from the column and checks both that the caller owns the survey *and* that the answer belongs to it, the same pair of checks as the file download.

Manual grading exists because exact-match comparison cannot work on free text: "Nilo", "el Nilo" and "río Nilo" are the same correct answer and only the first one scored. The control appears on `q_text`/`q_textarea` questions that carry points, and accepts half marks — grading is not always pass or fail.

The respondents table shows **each person's score**, not just the group average. Without it the results page said 68% overall and gave no way to find out who got what.

The score is stored on `responses.score`/`max_score` rather than recomputed on demand: the key lives in `builder_state` and can change later, and recomputing would then show a different mark than the one the person saw when they submitted.

### The author's HTML is sanitised before the respondent sees it

The editor stores `props.html` as typed and the public view renders it unescaped, because formatting has to show. Without a filter any author could put a `<script>` in a text block and run it in the browser of everyone who opened the link — and a survey link is shared with people who don't know its author. `App\Support\SafeHtml::clean()` is a **whitelist**: `b/strong/i/em/u/s/br/span/p` survive, every attribute is dropped (that is where `onclick` and `style: url()` live), `script/style/iframe/object/embed/svg` are removed with their contents, and any other tag is *unwrapped* so its text stays.

`tests/Feature/SeguridadHtmlTest.php` proves both directions: scripts, handlers and iframes never reach the page, formatting does, and `test_every_raw_render_comes_from_the_sanitiser` fails if an eleventh unescaped render appears that does not come from `$html`.

The same pass found the page rendering two ways at once — six kinds showed formatting and eighteen escaped it, so bold typed in the editor came out as literal `<b>` in most blocks. Now sanitising happens once, at the single place `$html` is defined, and every branch renders it the same way.

### Accessibility of the respondent form

The survey title is drawn as a design block, so the page had **no `<h1>`** — a screen reader never announced which survey it was. There is one now, visually hidden (`.visualmente-oculto`) because the title is already drawn on the paper.

Radio and checkbox groups carry `role="radiogroup"`/`role="group"` + `aria-labelledby` pointing at the question label: without it the options are read loose, with no way to tell which question they belong to. The required `*` is `aria-hidden` with a real "(obligatoria)" beside it, because "required" cannot depend on seeing a colour.

### Error pages speak Spanish and offer a way out

`resources/views/errors/` replaces the framework's white "Not Found" page: branded, in Spanish, explaining what happened and always with a link home. A 403 says *who to ask* for access rather than slamming the door.

### Uploaded files never touch `public/`

`q_file` answers are stored on the **private** disk via `App\Support\AnswerFiles`, with a random filename — the name the respondent sent is kept only as data. The single way to reach a file is `results.file`, which checks both that the caller owns the survey *and* that the answer belongs to that survey. Putting these under `public/` would let an uploaded `.html` or `.svg` run scripts on our own domain.

Allowed extensions are a **whitelist** in `config/builder.php`; enumerating what to forbid always misses something. Files are written only after validation passes, so a rejected submission leaves nothing behind, and `SurveyController::destroy()` clears the survey's directory.

### Sharing and access

`surveys.share_token` (UUID, auto-generated on create and on builder open) drives the public routes `/s/{token}` and `/s/{token}/submit`. The survey must be `status = 'published'`; the query params `?mode=anon|anonymous|registered` bypass that check **only for the survey owner** (`PublicSurveyController::resolveSurvey()`). `response_mode = 'registered'` renders `surveys/public/registered.blade.php` (a blurred preview + login prompt) instead of redirecting. Duplicate-submission guards use `user_id` when authenticated, otherwise a SHA-256 hash of the IP.

Every `BuilderController` action calls `authorizeSurvey()` / `authorizeBlock()` — survey ownership is not enforced by middleware, so any new builder endpoint must call them explicitly. `tests/Feature/SurveyAuthorizationTest.php` covers this.

Auth is Laravel Breeze (Blade) plus Socialite Google OAuth (`/auth/google`).

### `props.bg` was painting two surfaces

In a `badge`, `bg` is the pill's colour; in a `callout`, the card's. But the box resolver also put it on the block's own box, so one property coloured two things. The template sets the badge's `bg` to white so the pill reads against the green header band — and that produced a **white 150×63 rectangle around an 88×29 pill**, floating on the band. On the editor canvas it was worse: the pill is white on a white box, so all you saw was the slab.

`BlockStyles::box()` / `resolveBoxStyle()` now take the block's `kind` and skip the box background for `FONDO_LO_PINTA_EL_CONTENIDO` (`badge`, `badge_solid`, `callout`, `callout_tip`). Everything else about the box — radius, padding, shadow — still applies; only the background is withheld. `kind` defaults to null, so every existing call behaves exactly as before.

Three call sites had to pass it: the public view's `boxString`, and `render.js` (four `applyBoxStyle` calls plus two places that set `el.style.background` from `block.props.bg` directly). The direct ones are why fixing only the resolver would have left the canvas broken.

`tests/fixtures/block-styles.json` carries an optional `kind` per case and both parity suites read it, so the two resolvers stay pinned to the same rule. `tests/Unit/FondoDeLaCajaTest.php` covers the PHP side including the gradient path, which reaches the background through a different branch.

### The question's text lives in the numbered heading, and the public view didn't know

Templates put the enunciado in the `number_heading` and ship the question block with `props.html = ''`. The public view read it as `$props['html'] ?? $props['label'] ?? 'Pregunta'` — and **`??` only catches `null`**, so an empty string rendered an empty `<label>`; where the value really was `null`, respondents were shown the literal placeholder word **"Pregunta"**.

The worse half was invisible: the option group's `aria-labelledby` pointed at that empty label, so the accessible name of every `radiogroup` was the empty string — the attribute existed precisely to stop the options being read loose. Measured on the customer-satisfaction template: 6 empty labels, 2 unnamed groups.

`$textoCrudo`/`$tieneTexto` now treat blank as absent: no label element is drawn, and the group is named from `$__ultimoEncabezado`, the last `number_heading` seen while looping the page. A question that does carry its own text still labels itself by `id` as before.

`--h` had the same shape of bug: `$node['h'] ?? 120` invented a height for every block the template left null. On desktop it changed nothing (blocks are absolutely positioned by `--y`), but the flow layout below 860px overrides `height` and **not** `min-height`, so a 29px badge sat in a 120px box. Across the first ten blocks that was ~400px of dead air, and every element carried identical vertical weight — the page read as flat and unfinished. Flow mode now sets `min-height: 0`, except `.s-flush` bands and images where the box *is* the design.

Star ratings hid their radio with `display: none`, which removes it from the tab order **and** the accessibility tree: the control could not be operated without a mouse. They use `.visualmente-oculto` with an `aria-label` now, plus a `:focus-within` ring, since the input itself is invisible.

`tests/Feature/PreguntaSinTextoPropioTest.php` pins all of it. None of these had a test because every existing fixture gave its questions explicit text — which is exactly why it shipped.

### There were two pass marks, and the author chose neither

The respondent's card said *Aprobado* from 50% up; `ResultsController`'s SQL counted `aprobados` from `score / max_score >= 0.6`; the results page printed a hardcoded "Con 60% o más". At 55% the same submission was **passed for the person who took it and failed for the person grading it**, and no author had picked either number.

`QuizGrader::passMark()` / `aprueba()` are now the single predicate, reading `settings_json.quiz.passMark` with 60 as the default, clamped to 1–100 — at 0 a blank sheet passes and above 100 nobody does, and both make the exam meaningless. The SQL binds the value instead of interpolating it, the public card asks the same function, and the respondent is **told the threshold** (`se aprueba con N%`): without it a 65 doesn't say whether you passed.

`test_no_view_hardcodes_a_pass_threshold` is the guard against the number coming back; putting `0.6` back into the SQL fails two tests, not just that one.

### Counting who opened the link, not only who answered

`survey_views` was in the first migration and **nothing ever wrote to it** — the fourth case in this codebase of a table built and never wired. Results could only count responses, and "0 respuestas" does not distinguish *nobody received the link* from *they opened it and left*; the two ask for opposite fixes (spread it wider vs. shorten the survey).

`PublicSurveyController::registrarApertura()` writes one row per person: it hashes the IP (same as `responses` — enough to avoid counting a reload twice, and it stores nothing about who), and **skips the owner**, who opens their own survey every time they preview it and would otherwise own the whole statistic.

The counter starts the day it was added, so a survey that already had responses has zero openings. Showing `0` next to `12 respuestas` reads as a broken number rather than as missing data, so `$tasa['sinDatos']` renders `—` / *se cuentan desde hoy* instead. A survey with nothing yet still shows a real `0` — there it is true.

The four stat cells stayed four: *Preguntas* and *Con datos* were spending two cells on one subject (the second already said "de N"), so they merged and freed the slot. `tests/Feature/TasaDeRespuestaTest.php` pins the dedupe, the owner exclusion, that the raw IP is never stored, and the "sin datos" case.

### The closing message is the author's, not ours

`'Gracias por responder la encuesta.'` was hardcoded in `PublicSurveyController::submit()` — identical for a satisfaction survey and a course enrolment. It is the one screen read with guaranteed attention (the person just spent their time and wants to know what happens now), and it was spent on a generic thank-you.

`SurveyCierreController` writes `settings_json.gracias` from a panel on the results page. Empty **unsets** the key rather than storing an empty string, so it falls back to the default instead of leaving a blank screen. The text is author-written and read by strangers, so it goes through `SafeHtml::clean()` — at write time *and* again at render, so no future write path can bypass the whitelist.

That second render-time clean is why `test_every_raw_render_comes_from_the_sanitiser` now allows two variables (`$html`, `$gracias`) and asserts **each one is assigned from `SafeHtml::clean`**. Checking only that the string `SafeHtml::clean(` appears somewhere was sufficient with one variable; with two, `$html`'s call would have covered for a `$gracias` coming from anywhere.

### Known remaining issues

- `survey_access` and `survey_drafts` tables exist in migrations but have no models or code references.
- The FK migrations declare each foreign key twice (named + unnamed), producing duplicate indexes.
Three entries were removed from this list because they had stopped being true: `survey_views` and `survey_collaborators` now have models and code, **the builder does have undo/redo** (`pushHistory`/`undo`/`redo` in `store.js`, documented above), and the pass mark is now configurable. A stale known-issues list is worse than none — it sends you to re-solve what is already solved.
