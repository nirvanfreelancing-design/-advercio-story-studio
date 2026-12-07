# Development status

**Version:** 0.1.0, a pre-release that has not been published.
**Last updated:** 2026-12-07

This file records what is built, which checks actually ran and passed, and what has not been verified. Nothing marked "not run" or "not verified" should be read as working.

## Summary

All required modules are implemented. The release ZIP was installed in a fresh WordPress 6.8 / PHP 8.2 site in Docker:

- 46 scripted checks passed;
- no PHP notices were logged;
- every admin screen was opened in a real browser.

GitHub Actions CI also passes ([run 47814889988](https://github.com/nirvanfreelancing-design/-advercio-story-studio/actions/runs/47814889988)): PHP 8.2, 8.3 and 8.4, PHPStan level 5, all JavaScript checks, and the WordPress smoke test.

The main gaps:

- no automated browser (end-to-end) suite has been committed;
- several features (drag and drop, scheduling, DOCX images, updates from a real GitHub release, SEO-plugin interplay) have only been tested at the unit level or not at all;
- it has not been used on a real site or with real editorial content.

## Modules

| Module | State |
|---|---|
| Template format (ATP 1.0), registry, validator, JSON Schema | Done |
| Renderer (HTML, responsive CSS, tokens, Devanagari, effects, embeds, charts) | Done |
| Template Studio | Done |
| Template Library | Done |
| Template Import Studio (ZIP, JSON, paste, report, preview, conflicts, AI prompt) | Done |
| Story Composer (content import, mapping, fields, design overrides, preview) | Done |
| Publishing (status, schedule, taxonomy, SEO, display modes, fallback HTML) | Done |
| Template version migration and rollback | Done |
| Reusable components | Done |
| Media, Settings, Dashboard, Stories list, in-app Documentation | Done |
| Roles and capabilities | Done |
| GitHub Releases updates (Plugin Update Checker 5) | Done, not tested against a real release |
| Six starter templates, three example packages | Done |
| Translation template (`languages/advercio-story-studio.pot`, 587 strings) | Generated; there are no translations yet, including no Hindi admin translation |

## Checks run for this version

All of these ran locally in the development container on 2026-12-07.

| Check | Result |
|---|---|
| `composer lint:php` (`php -l`, PHP 8.3) | Pass |
| PHPUnit 11 (PHP 8.3) | **Pass: 86 tests, 394 assertions** |
| PHPCS, WordPress Coding Standards | Pass, no errors or warnings |
| PHPStan level 5 | **Pass in CI** (PHP 8.2 job), after fixing its 4 findings from the first CI run. It could not be installed in the development container |
| Jest | **Pass: 26 tests** |
| ESLint | Pass |
| Stylelint | Pass (one rule, `no-descending-specificity`, is disabled; the reason is in `.stylelintrc.js`) |
| TypeScript (strict) | Pass |
| `npm run build` | Pass |
| Schema and generated docs in sync | Pass |
| JSON Schema validation of 6 starter templates and 3 example packages | Pass, 9/9 |
| Example packages through the real importer (`PackageTest`) | Pass, 3/3 |
| Version consistency | Pass |
| `npm run package`: ZIP builds, contents checked, all classes autoload | Pass |
| `bin/wp-smoke.sh`: WordPress 6.8, PHP 8.2, MariaDB 11, release ZIP | **Pass: 46 of 46 checks, no plugin entries in debug.log** |
| Admin UI in Chromium (Playwright, by hand, not committed) | Pass. Every screen loaded as an administrator with no plugin console errors, page errors or failing requests; Studio and Composer previews, and the published story at desktop and phone sizes, were reviewed in screenshots |

Locally, the PHP unit tests ran on PHP 8.3 and the WordPress smoke test on PHP 8.2. In CI, the unit tests pass on PHP 8.2, 8.3 and 8.4, and the smoke test passes too.

### Bugs found by the WordPress and browser testing, now fixed

- The preview iframe grew without limit (to about 400,000 px), because it sized itself to content that uses viewport units. It is now a screen-sized frame that scrolls inside.
- Pull-quote attributions appeared at full quote size: the markup uses `figcaption`, but only `cite` was styled.
- The Dashboard and Stories list showed raw status slugs (`publish`) instead of labels.
- SEO title and description were saved but never output when no SEO plugin was active.
- Empty SEO fields overwrote existing Yoast SEO values.
- PHP translations bundled in `languages/` were never loaded.

## Not verified

These need testing on a staging site before production use. The checklist is in [TESTING.md](TESTING.md#manual-checklist-before-a-release).

- **Drag and drop** in the Template Studio with a real mouse, and keyboard-only operation. The tree operations underneath are unit-tested.
- **Scheduled publishing.** No automated test covers it.
- **DOCX import with embedded images**, and very large documents. Text DOCX import is unit-tested.
- **ZIP packages with images** installed through the admin into the real Media Library. This is unit-tested with an in-memory asset store.
- **Updates from a GitHub release.** Plugin Update Checker is configured to use the release-asset ZIP, but no release exists yet.
- **Yoast SEO, Rank Math and other SEO plugins** being active at the same time.
- **Themes.** Only the default Twenty Twenty-Five theme was used. Display mode "theme content" depends on the theme.
- **WordPress 6.6 and 6.7.** The minimum is declared as 6.6, but only 6.8 was tested.
- **Web fonts.** Google Fonts were blocked in the test environment, so the screenshots show fallback fonts. Devanagari shaping was correct with system fonts.
- **Browsers** other than Chromium, and real phones.
- **Performance** with many stories or templates.
- **Accessibility** audit with a screen reader.
- **Multisite.**

## Known limitations

- The AI prompt generator writes a prompt for the user to paste into an AI tool of their choice. The plugin never calls an AI service.
- SVG uploads are refused in template packages by design.
- Embeds are limited to the recognised providers listed in `SUPPORTED_COMPONENTS.md`.

## Release readiness

Before tagging 0.1.0:

1. Work through the manual checklist on a staging site.
2. Publish a GitHub release by hand. The release workflow builds the ZIP, smoke-tests it and attaches it.
