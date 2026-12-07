# Security

## Reporting a vulnerability

Please report security issues privately through **GitHub → Security → Report a vulnerability** on this repository (private advisory). Do not open a public issue. Include the plugin version, WordPress and PHP versions, and steps to reproduce. We aim to acknowledge reports within 5 working days.

Supported versions: the latest release only (pre-1.0).

## Threat model

| Asset | Threat | Main controls |
| --- | --- | --- |
| Site visitors | Stored XSS via templates, story content or imports | Declarative templates; server-side HTML generation with escaping; style values parsed by type; rich text through `wp_kses` allow-list; embeds rebuilt from allow-listed providers |
| Server | Malicious uploads (zip-slip, zip bombs, polyglots, PHP files) | ZIP path, size, count and ratio limits; MIME sniffing plus decoding of images; only allow-listed files used; staging folder denies web access; nothing extracted to a public path |
| Site integrity | Privilege escalation (designers publishing, reporters editing templates) | Custom capabilities per action, checked in every REST permission callback and again for post-level rights (`edit_post`, `publish_posts`) |
| Site integrity | CSRF | REST nonce (`wp_rest`) through `api-fetch`; `check_admin_referer` on the export download; two-step import with server-side token and explicit `confirm: true` |
| Server | XXE / SSRF from DOCX import | DOCX XML parsed with `LIBXML_NONET` and no entity substitution; no remote fetching of URLs found in content |
| Credentials | Leaking update tokens | GitHub token only via the `ADVERCIO_SS_GITHUB_TOKEN` constant in `wp-config.php`; never stored in options or shipped |
| Data | Loss on deactivation/uninstall | Deactivation removes nothing; uninstall removes content data only if an administrator opted in |

## Imported templates never execute code

ATP packages are data. The validator rejects or strips the following:

- **Unknown element types** (ERROR) and unknown props (WARNING, dropped).
- **Style values** that do not parse as their declared type. Values containing `url(`, `expression(`, `javascript:`, `@import`, `<style`/`<script`, `{`, `}`, `;`, `\`, `behavior:` or `-moz-binding` are treated as injection attempts and block the whole package with an ERROR; other invalid values are dropped with a WARNING.
- **Raw HTML** in props: only `richtext`/`html` props accept HTML, and it is sanitised with `wp_kses` and a small editorial allow-list (paragraphs, headings, emphasis, links, lists, quotes, line breaks; `http`, `https` and `mailto` links only). Outside WordPress, as in the unit tests, an equivalent DOM-based sanitiser is used. `<script>`, `<iframe>`, `<style>`, `<object>`, event-handler attributes, `style` attributes and `javascript:`/`data:` URLs are removed.
- **URLs**: only `http`/`https` (and site-relative) URLs are kept. Video, audio and map embeds are reconstructed from recognised provider URLs (YouTube via `youtube-nocookie.com`, Vimeo with `dnt=1`, SoundCloud, Google Maps embed, OpenStreetMap embed, and direct media files). An embed URL from any other host is not embedded.
- **Fonts**: only Google Fonts family names (letters, digits, spaces and axis specs), loaded only when the site enables Google Fonts.
- **SVG** is not accepted anywhere in packages.

The rendered CSS is built from sanitised key/value pairs, scoped to the story element, and checked so that it cannot contain `</style`.

## ZIP handling

`PackageReader` opens archives with `ZipArchive` but **never extracts them to disk**. Each entry is read into memory after these checks:

- archive ≤ 20 MB, ≤ 200 entries, expanded total ≤ 50 MB, single file ≤ 10 MB (JSON ≤ 2 MB);
- compression ratio ≤ 100:1;
- no absolute paths, `..`, backslashes, NUL bytes or symbolic links;
- only `manifest.json`, `template.json`, `documentation.(md|txt)`, thumbnail/preview images and `assets/**/*.{jpg,jpeg,png,webp,gif,avif}` are used; everything else is skipped with a warning;
- images: the MIME type is sniffed from the bytes (`finfo`) and must match the extension, the image must decode (`getimagesizefromstring`), and its dimensions must be ≤ 10 000 px.

Inspected packages are stored as JSON in `uploads/advercio-story-studio/staging/`. That folder contains a deny-all `.htaccess`, a `web.config` for IIS and an `index.php`. Files are named by a random 32-character token, can only be installed by the user who uploaded them, and expire after one hour (hourly cron cleanup). Images reach the Media Library only on confirmed install, through `wp_upload_bits` and the standard attachment functions, with sanitised file names.

> **Nginx and other non-Apache servers** ignore `.htaccess`. The staging files are JSON with unguessable names and expire after one hour, but you can also deny `/wp-content/uploads/advercio-story-studio/staging/` in the server configuration.

## Roles and capabilities

| Capability | Allows | Administrator | Managing Editor | Editor | Author | Reporter | Designer |
| --- | --- | :-: | :-: | :-: | :-: | :-: | :-: |
| `ass_access_studio` | Open Story Studio, view templates | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| `ass_create_stories` | Create and edit visual stories (also needs `edit_post` on the post) | ✔ | ✔ | ✔ | ✔ | ✔ | |
| `ass_publish_stories` | Publish/schedule (also needs the post type's `publish_posts`) | ✔ | ✔ | ✔ | | | |
| `ass_design_templates` | Template Studio, create/save/duplicate/restore templates, save components | ✔ | ✔ | | | | ✔ |
| `ass_manage_templates` | Archive and delete templates, delete components | ✔ | ✔ | | | | |
| `ass_import_templates` | Import packages | ✔ | ✔ | | | | ✔ |
| `ass_manage_settings` | Plugin settings (incl. update source and uninstall behaviour) | ✔ | | | | | |

- **Designers cannot publish.** They have neither `ass_publish_stories` nor core `publish_posts`.
- Reporters and authors can save drafts and **submit for review** (`pending`).
- Template deletion is refused while any story uses the template (HTTP 409); archive it instead.
- Capabilities can be adjusted with any role editor plugin. The plugin re-adds its defaults only on activation.

## REST API

Every route under `advercio-story-studio/v1` has a `permission_callback`; none uses `__return_true`. Route ids are validated by route arguments; request bodies are validated and sanitised inside the services (the same code paths the unit tests exercise). Errors return `WP_Error` objects with HTTP status codes, and validation errors include a structured report. Responses never contain file-system paths or stack traces.

## Front end

- Story CSS/JS is enqueued only on singular stories, and `story.js` only when the story uses effects, a comparison slider or sticky navigation.
- Password-protected posts are not rendered until unlocked.
- Embeds use `loading="lazy"`, `referrerpolicy="strict-origin-when-cross-origin"` and privacy-enhanced providers.
- No third-party requests are made unless the story contains embeds or Google Fonts are enabled in Settings.

## Updates

Updates come from GitHub Releases through Plugin Update Checker 5, using the packaged release ZIP asset. The repository URL is restricted to `https://github.com/<owner>/<repo>`. For a private repository, define the token in `wp-config.php`:

```php
define( 'ADVERCIO_SS_GITHUB_TOKEN', 'github_pat_…' ); // read-only, this repository only
```

Use a fine-grained token with read-only *Contents* access to this repository only.

## Development practices

- PHPCS with WordPress Coding Standards (security sniffs enabled: escaping, nonce verification, prepared SQL).
- No direct SQL queries; all storage goes through the WordPress APIs.
- Unit tests cover dangerous package content (`tests/fixtures/packages/invalid-unsafe.atp.json`), zip-slip, symlinks, MIME mismatches, CSS injection, XXE in DOCX, HTML sanitisation and capability rules.
