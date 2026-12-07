# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.0] — first pre-release (not yet published)

### Added

- **Template system:** declarative Advercio Template Package (ATP) format 1.0, with a shared registry of 35 elements and 58 style properties (`schema/`), a strict validator with PASS/WARNING/ERROR reports and JSON paths, and a JSON Schema generated from the registry.
- **Renderer:** server-side HTML and scoped responsive CSS (desktop/tablet ≤ 1024 px/mobile ≤ 640 px), design tokens as CSS custom properties, Devanagari font stacks and line heights, effects with reduced-motion support, provider allow-listed embeds, accessible HTML charts.
- **Template Studio:** drag-and-drop canvas and layers tree, element palette and layout presets, per-device style editor with inheritance hints, content bindings, placeholders and repeatable groups, design tokens and text styles, undo/redo, keyboard shortcuts, versioned saves with notes, reusable components.
- **Template Library:** search and filters, favourites, archive/restore, duplicate, rename, version history with preview and restore, ZIP/JSON export, deletion blocked while stories use a template.
- **Template Import Studio:** ZIP and JSON upload or pasted JSON, safety checks (paths, symbolic links, sizes, compression ratio, MIME sniffing), validation report, sandboxed three-device preview, conflict handling (copy or new version) with a template diff, explicit confirmation, AI prompt generator (no API key).
- **Story Composer:** template picker, content import from Markdown, plain text and DOCX with automatic mapping to placeholders (headings → chapters, quotes, images, sources, byline/date), field editor for every placeholder type, image focal points and credits, per-story design tweaks (colours, per-element style and visibility within designer-set limits), live preview, autosave, completeness checks (required fields, limits, alt text).
- **Publishing:** draft, submit for review, publish and schedule; categories, tags, featured image, SEO title/description (Yoast SEO and Rank Math supported), display mode (canvas or theme content), story language; fallback HTML in `post_content`.
- **Migration:** stories snapshot their template version; diff-based migration to newer versions, orphaned-value preservation, and rollback.
- **Six starter templates:** Historical Documentary, Investigative Feature, Personality Biography, Photo Essay, Visual Explainer, Special Report. Three example packages are in `docs/template-format/examples/`.
- **Roles and capabilities:** Managing Editor, Reporter and Designer roles plus seven capabilities; designers cannot publish.
- **Media screen** for alt text, captions, credits and sources; **Settings** for display mode, web fonts, default post type and language, effects, updates and uninstall behaviour; in-app **Documentation**.
- **Updates** from GitHub Releases (Plugin Update Checker 5, release-asset ZIP).
- **Translations:** translation template `languages/advercio-story-studio.pot` (PHP and admin JavaScript strings).
- **Tooling:** PHPUnit suite, Docker-based WordPress smoke test of the release ZIP, Jest tests, ESLint, Stylelint, TypeScript typecheck, PHPCS (WordPress Coding Standards), PHPStan configuration, template schema validation, generated reference docs, release packaging and version sync scripts, GitHub Actions workflows.

### Security

- Imported templates cannot execute code: unknown elements are rejected; styles are parsed by type, with injection patterns blocking installation; HTML is filtered by an allow-list; SVG is refused; embeds are rebuilt from recognised providers.
- DOCX parsing blocks external entities and network access.
- Staged imports live in a web-protected folder, are bound to the uploading user, and expire after one hour.

[Unreleased]: https://github.com/nirvanfreelancing-design/-advercio-story-studio/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/nirvanfreelancing-design/-advercio-story-studio/releases/tag/v0.1.0
