# Architecture

Advercio Story Studio is a WordPress plugin (PHP 8.2+, WordPress 6.6+) with a React admin application. This document describes how the parts fit together.

## Guiding decisions

1. **Declarative templates, server rendering.** A template is JSON data validated against a shared registry. HTML is produced only by the PHP `Renderer`, and the admin previews use the same renderer through REST. A template can never inject code.
2. **One registry, two languages.** `schema/elements.json` (35 element types, placeholder types, breakpoints, presets, effects) and `schema/styles.json` (58 style properties, shadow presets, patterns) are read by both PHP and JS. The JSON Schema and the component/style reference docs are generated from them (`bin/build-schema.mjs`, `bin/build-docs.mjs`).
3. **Stories snapshot their template.** A story stores the exact template version it was built with. Template edits never silently alter published stories. Migration to a newer version is explicit, previewed, and reversible.
4. **WordPress-native storage.** Stories are ordinary posts or pages with post meta. Templates are private custom post types. No custom tables: backups, exports, revisions, capabilities and multisite work as usual.
5. **Graceful degradation.** Every published story also writes plain semantic HTML to `post_content`, so content stays readable in feeds, search, SEO plugins, and if the plugin is deactivated.
6. **Pure core, thin WordPress layer.** Validation, rendering, packages, mapping and the template/story services are plain PHP with injected stores (`MemoryTemplateStore`/`WpTemplateStore`, `MemoryStoryStore`/`WpStoryStore`, `MemoryAssetSink`/`WpAssetSink`). This keeps them unit-testable without WordPress.

## Directory layout

```
advercio-story-studio.php   Bootstrap: constants, PHP version guard, autoloader, Plugin::boot()
uninstall.php               Opt-in data removal (see DATABASE_SCHEMA.md)
schema/                     Shared registry (elements.json, styles.json)
templates/starter/          Six starter templates (installed on activation)
includes/
  Plugin.php                Hooks, post type/meta registration, activation, upgrades, cron
  Capabilities.php          Capability matrix and custom roles
  Settings.php              Site settings (one option, sanitised)
  Schema/                   Registry, TemplateValidator, StyleSanitizer, Values, ValidationReport
  Render/                   Renderer (HTML), CssBuilder (scoped CSS), Embeds (provider allow-list), Frontend (WP output)
  Templates/                TemplateService (CRUD, versions, archive, favourites, usage), stores, TemplateDiff, StarterTemplates
  Stories/                  StoryService (create/save/migrate/rollback), StoryData (values, overrides, completeness),
                            ContentImporter + Mapper (Markdown/text/HTML → placeholders), Fallback, Publisher, stores
  Packages/                 PackageReader (ZIP/JSON safety + parsing), PackageImporter (inspect/install/conflicts),
                            PackageWriter (export), asset sinks
  Components/               ComponentLibrary (reusable snippets in an option)
  Rest/Routes.php           REST API (namespace advercio-story-studio/v1)
  Admin/                    Admin menu + asset loading, export download handler
  Updates/UpdateChecker.php GitHub Releases updates (Plugin Update Checker v5)
  Support/                  Ids, Json, Semver, Staging (protected temp storage for imports)
frontend/canvas.php         Full-screen "canvas" page template for stories
assets/css/story.css        Front-end base styles (zero-specificity :where() rules), Devanagari, effects, print
assets/js/story.js          Front-end progressive enhancement (reveal effects, parallax, compare slider, chapter nav)
src/admin/                  React admin SPA (built to build/ by @wordpress/scripts)
docs/template-format/       ATP specification, JSON Schema, guides, example packages
bin/                        Build helpers: schema/docs generation, template validation, packaging, version sync
tests/unit/                 PHPUnit tests (no WordPress needed)
tests/js/                   Jest tests for the admin's pure logic
tests/fixtures/             Story sources (Hindi, English, mixed, …) and package fixtures (valid ZIP, unsafe JSON)
```

## Request flows

### Template Studio editing

```
React Studio ──(debounced doc)──► POST /preview ──► TemplateValidator ──► Renderer(mode=template)
     ▲                                                                        │
     └──────────── {html, css, report} ◄──────────────────────────────────────┘
PreviewFrame patches the iframe's <style>/<body> in place (no reload), maps clicks to data-ass-node ids.
Save ──► PUT /templates/{id} {doc, bump, note} ──► validate ──► new version snapshot (ass_template_ver)
```

Editing state lives in a pure reducer: `lib/tree.ts` for immutable tree operations, and `lib/history.ts` for undo/redo with coalescing (800 ms window, 100 steps).

### Import

```
Upload/paste ──► POST /import/inspect ──► PackageReader (limits, paths, MIME sniffing, JSON parse)
                                        ──► TemplateValidator ──► TemplateDiff (if id exists)
                                        ──► Staging::put (1 h token) ──► report + sandboxed preview
Confirm ──► POST /import/install {token, mode: new|copy|update, confirm: true}
        ──► Staging::get ──► PackageImporter::install ──► assets → Media Library ──► TemplateService
```

### Story composition and publishing

```
Composer ──► POST /stories {postId|new, templateId} ──► snapshot template version into _ass_story
         ──► POST /content/parse (Markdown/HTML/text) ──► ContentImporter ──► Mapper (roles/types → placeholders)
         ──► PUT /stories/{id} {values, overrides}  (autosave every 3 s while dirty)
         ──► POST /stories/{id}/render ──► Renderer(mode=story, annotate) for the live preview
         ──► POST /stories/{id}/publish ──► completeness check ──► Publisher: post status/date/terms/SEO meta,
                                             post_content = Fallback::html(story)
Front end: the_content (main loop, singular) ──► Frontend::render (cached per request)
           ──► scoped <style> + designed HTML; story.css/story.js enqueued only on stories
```

### Migration

`GET /stories/{id}/migration` compares the story's snapshot with the template's current version (`TemplateDiff`) and lists value mapping problems. `POST /migrate` re-snapshots, carries values over by placeholder id, moves values whose placeholder disappeared into `orphans`, and keeps the previous state for `POST /rollback`.

## Rendering

- `Renderer` walks the node tree. Each element type has an `el_*` method producing escaped HTML; there is no generic attribute passthrough.
- `CssBuilder` turns sanitised styles into rules scoped to `#ass-s-<key> .ass-n-<node id>`, with `@media (max-width: 1024px)` and `(max-width: 640px)` blocks. Tokens become CSS custom properties (`--ass-c-*`, `--ass-f-*`). Devanagari font stacks apply via `:lang(hi|mr|ne|sa)`.
- In story mode, empty bound content hides its element, and `optional` subtrees disappear when all their bound content is empty. In template mode, placeholders render as labelled design stand-ins.
- Embeds are rebuilt from recognised URLs: YouTube (privacy-enhanced `youtube-nocookie.com`), Vimeo (`dnt=1`), SoundCloud, Google Maps embed, OpenStreetMap embed, and direct video/audio files.
- `story.js` is enqueued only if the render reports that it needs scripts (effects, compare slider, sticky navigation).

## Admin application

- A single React app mounted in `#ass-admin-root`; the WordPress admin page decides the view (`data-view`). Views are code-split (`React.lazy`) into `build/chunks/`.
- It uses WordPress-provided packages only (`@wordpress/element`, `components`, `api-fetch`, `i18n`), so no React copy is bundled.
- Config is localised as `window.advercioStoryStudio` (REST namespace, capabilities, breakpoints, settings, locale).
- REST calls use `@wordpress/api-fetch` with the core REST nonce middleware.

## Extension points

| Hook | Type | Purpose |
| --- | --- | --- |
| `advercio_story_studio_post_types` | filter | Post types that can hold visual stories (default `post`, `page`). |
| `advercio_story_studio_render` | filter | Final `{html, css, script, …}` render result for a post. |
| `advercio_story_studio_cleanup` | action (cron, hourly) | Deletes expired staged imports. |

## Updates

`UpdateChecker` wires Plugin Update Checker v5 to the GitHub repository in Settings, using **release assets** (the packaged ZIP attached to a GitHub Release), not the source archive. A private repository can be used by defining `ADVERCIO_SS_GITHUB_TOKEN` in `wp-config.php`. The token is never stored in the database or distributed with the plugin.
