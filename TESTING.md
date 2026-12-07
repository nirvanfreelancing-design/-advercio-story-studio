# Testing

This file lists every check the project has, how to run it, and what it covers. For the results of the latest run, see [DEVELOPMENT_STATUS.md](DEVELOPMENT_STATUS.md).

## Requirements

- PHP 8.2+ with `dom`, `zip`, `mbstring` and `json`
- Composer 2
- Node.js 20+ and npm
- Docker, for the WordPress smoke test only

```bash
composer install
```

```bash
npm ci
```

## Quick reference

| Check | Command | Covers |
|---|---|---|
| PHP syntax | `composer lint:php` | Every PHP file parses (`php -l`) |
| PHP unit tests | `composer test` | Validator, style sanitiser, renderer, package reader/importer, ZIP safety, content import (Markdown/text/DOCX), mapping, story service and migration, capabilities, components, fallback HTML |
| PHP coding standards | `composer phpcs` | WordPress Coding Standards (`phpcs.xml.dist`) |
| PHP static analysis | `composer phpstan` | PHPStan level 5 with WordPress stubs (`phpstan.neon.dist`) |
| JS unit tests | `npm test` | Tree operations, undo/redo history, field ids, drop positions, AI prompt builder, report text |
| JS lint | `npm run lint:js` | ESLint (WordPress config) over `src`, `tests/js` and `bin` |
| CSS lint | `npm run lint:css` | Stylelint (WordPress SCSS config) over the admin styles |
| TypeScript | `npm run typecheck` | Strict typecheck of `src/admin/lib/**/*.ts` |
| Build | `npm run build` | Compiles the React admin into `build/` |
| Schema and docs in sync | `npm run schema:check` | `TEMPLATE_JSON_SCHEMA.json`, `SUPPORTED_COMPONENTS.md`, the style table and the AI prompt match `schema/*.json` |
| Template files | `npm run validate:templates` | Starter templates and example packages validate against the JSON Schema |
| Versions | `npm run version:sync` | Plugin header, constant, `package.json`, readme Stable tag agree |
| WordPress smoke test | `bin/wp-smoke.sh` | Real WordPress + MariaDB in Docker, installing the release ZIP (see below) |
| Release package | `npm run package` | Builds `dist/advercio-story-studio-<version>.zip` and checks its contents |

## PHP unit tests

`tests/unit/` runs without WordPress. `tests/bootstrap.php` defines the small set of WordPress functions that the pure code needs (escaping, `wp_json_encode`, translation pass-throughs), and the storage-facing classes are exercised through in-memory stores (`MemoryStoryStore`, `MemoryAssetSink`).

```bash
vendor/bin/phpunit
```

```bash
vendor/bin/phpunit --filter RendererTest
```

Fixtures live in `tests/fixtures/` (packages, including hostile ones, and story content). The three example packages in `docs/template-format/examples/` go through the real importer in `PackageTest::test_documentation_examples_import`.

## WordPress smoke test

`bin/wp-smoke.sh` tests what unit tests cannot: activation, WordPress storage, REST permissions and the front end.

1. It starts MariaDB 11 and `wordpress:6.8-php8.2-apache` in Docker.
2. It mounts the unzipped **release ZIP**, not the working tree, so packaging mistakes are caught too.
3. It installs WordPress and activates the plugin.
4. It runs `tests/integration/smoke.php` with WP-CLI.
5. It fails if `debug.log` contains notices, warnings or errors from the plugin.

```bash
npm run package
```

```bash
bin/wp-smoke.sh
```

The script covers:

- activation, roles and capabilities;
- starter template installation;
- the template REST endpoints (list, read, create, save as a new version, delete with dependency check);
- package import (inspect, confirmation required, staging token bound to its user, install, conflict detection, install as a copy), with an unsafe package rejected;
- story create, Hindi Markdown parsing and mapping, save, preview, submit for review and publish, with fallback HTML in `post_content`;
- migration to a new template version and rollback;
- components and settings;
- a front-end request of the published story: designed markup, SEO title, meta description and `lang`;
- permission checks for administrator, managing editor, editor, reporter, designer and subscriber. For example, designers cannot publish and reporters cannot edit templates.

Duplicate, archive, favourites and the import "update" mode are covered by unit tests of the services underneath (`TemplateServiceTest`, `PackageTest`), not by the smoke test. **Scheduled publishing has no automated test.**

Useful variables:

- `KEEP=1 bin/wp-smoke.sh` leaves the site running on <http://127.0.0.1:8088> for manual or browser testing.
- `WP_IMAGE_TAG=6.7-php8.2-apache bin/wp-smoke.sh` tests another WordPress image.

Containers are named `ass-smoke-db` and `ass-smoke-web`, on the network `ass-smoke`. Each run starts from a fresh site.

## Admin UI in a browser

There is no committed end-to-end browser suite yet. During development, the admin was driven with Playwright against a `KEEP=1` smoke site:

- every Story Studio screen was opened as an administrator, checking for console errors, page errors and failing requests;
- the Template Studio and Composer previews were checked;
- the published story was checked at desktop and phone sizes.

To repeat this by hand, run `KEEP=1 bin/wp-smoke.sh`, set a password with WP-CLI, and log in.

## Manual checklist before a release

Check these by hand on a staging site, because they depend on the theme, the browser or other plugins:

- [ ] Drag and drop in the Template Studio (palette → canvas, layers reordering) with mouse and keyboard.
- [ ] Import a ZIP package with images; check the media library entries and alt text.
- [ ] Import a DOCX article with images and headings into the Composer.
- [ ] Schedule a story and confirm WordPress publishes it at the set time.
- [ ] Publish with your theme in both display modes (full-width canvas and theme content).
- [ ] Yoast SEO or Rank Math active: SEO fields are written to their meta and the plugin does not print its own tags.
- [ ] Update from a GitHub release (Settings → Updates) on a staging site.
- [ ] Deactivate and reactivate: content and settings are kept.
- [ ] Uninstall with "remove data" off and on.
