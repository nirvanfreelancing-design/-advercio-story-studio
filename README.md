# Advercio Story Studio

A WordPress plugin for visual editorial storytelling. Designers build reusable story templates. Reporters and editors fill them with content and publish documentary- and magazine-style stories as ordinary WordPress posts or pages. Hindi and other Devanagari-script stories are a first-class case.

> **Status: 0.1.0 pre-release, not yet published.** Automated tests pass, and the release ZIP has been installed and exercised in a real WordPress 6.8 site. It has not been used on a production site yet. See [DEVELOPMENT_STATUS.md](DEVELOPMENT_STATUS.md) for what has and has not been verified.

## What it does

| Module | Purpose |
|---|---|
| **Dashboard** | Counts, recent stories and recently used templates |
| **Stories** | Every story post with status, template and author filters |
| **Story Composer** | Choose a template, import an article (Markdown, plain text or DOCX), check the automatic mapping, fill the fields, adjust the design within the limits the designer set, preview on desktop, tablet and phone, then publish |
| **Template Studio** | Drag-and-drop designer: layers, 35 elements, responsive styles per device, design tokens, text styles, placeholders, repeatable chapters, undo/redo and versioned saves |
| **Template Library** | Search, filters, favourites, duplicate, archive, version history and restore, export, and deletion blocked while stories use a template |
| **Template Import Studio** | Import `.zip` or `.json` packages, or paste JSON. Shows a PASS/WARNING/ERROR report and a sandboxed preview, handles conflicts and needs explicit confirmation. Includes an AI prompt generator that needs no API key |
| **Components** | Reusable element groups saved from the Studio |
| **Media** | Alt text, captions, credits and sources for images used in stories |
| **Publishing** | Draft, review, publish and schedule. Categories, tags, featured image, SEO title and description (Yoast SEO and Rank Math aware), display mode and language |
| **Settings and Documentation** | Display defaults, fonts, effects, updates and uninstall behaviour, plus in-app help |

Six starter templates are included: Historical Documentary, Investigative Feature, Personality Biography, Photo Essay, Visual Explainer and Special Report.

### Roles

| Role | Can |
|---|---|
| Administrator | Everything, including Settings |
| Managing Editor | Write and publish stories; design, import and manage templates (including deletion) |
| Editor (WordPress) | Write, edit and publish stories with existing templates |
| Reporter, Author (WordPress) | Write stories and submit them for review |
| Designer | Design and import templates and components; **cannot publish** |

### Templates are data, never code

Templates use the declarative **Advercio Template Package (ATP)** format. Imported packages cannot run code:

- unknown elements are rejected;
- every style value is parsed by type;
- HTML is filtered through an allow-list;
- embeds are rebuilt from recognised providers;
- ZIP files are checked for path traversal, symbolic links, size and compression bombs.

See [SECURITY.md](SECURITY.md).

## Requirements

- WordPress 6.6 or later. Only 6.8 has been tested so far.
- PHP 8.2 or later, with the `dom` and `zip` extensions.

## Installation

1. Download `advercio-story-studio-<version>.zip` from a GitHub release. Do **not** use GitHub's "Source code" archive, which has no compiled admin or vendor files.
2. In WordPress, go to **Plugins → Add New → Upload Plugin** and upload the ZIP.
3. Activate it. The starter templates and roles are created on activation.
4. Open **Story Studio** in the admin menu.

Updates are offered from GitHub Releases through Plugin Update Checker. Configure the repository under **Story Studio → Settings → Updates**.

Deactivating the plugin keeps all stories, templates and settings. Data is only removed on uninstall, and only if you enabled that in Settings.

## Documentation

| Document | For |
|---|---|
| [ARCHITECTURE.md](ARCHITECTURE.md) | How the code is organised |
| [DATABASE_SCHEMA.md](DATABASE_SCHEMA.md) | Post types, meta keys, options and files |
| [SECURITY.md](SECURITY.md) | Threat model and protections |
| [TESTING.md](TESTING.md) | Every check and how to run it |
| [DEVELOPMENT_STATUS.md](DEVELOPMENT_STATUS.md) | What is done, what was verified, known gaps |
| [CHANGELOG.md](CHANGELOG.md) | Release history |
| [docs/template-format/](docs/template-format/) | The ATP format: specification, JSON Schema, authoring guide, components, layouts, responsive design, AI prompt, import/export |

Three example packages are in [docs/template-format/examples/](docs/template-format/examples/).

## Development

```bash
composer install
```

```bash
npm ci
```

```bash
npm run start
```

`npm run start` rebuilds the React admin on change. Symlink or mount the repository into `wp-content/plugins/advercio-story-studio` of a development site.

The element and style registry lives in `schema/elements.json` and `schema/styles.json`, and both PHP and JavaScript read it. After changing it, regenerate the JSON Schema and the reference docs:

```bash
npm run schema:build
```

To build the installable ZIP into `dist/`:

```bash
npm run package
```

To set a new version everywhere it appears:

```bash
npm run version:sync -- 0.2.0
```

See [TESTING.md](TESTING.md) for the test commands, including the Docker-based WordPress smoke test.

### Layout

```
advercio-story-studio.php   Plugin bootstrap
includes/                   PHP (namespace Advercio\StoryStudio)
src/admin/                  React admin (built to build/)
assets/                     Front-end story CSS and JS
frontend/                   Full-width canvas page template
schema/                     Element and style registry (single source of truth)
templates/starter/          Starter templates
docs/template-format/       ATP format documentation and examples
bin/                        Build, packaging and test scripts
tests/                      PHPUnit, Jest and WordPress smoke tests
```

## Licence

GPL-2.0-or-later. See [LICENSE](LICENSE).
