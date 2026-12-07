# Data Storage

Advercio Story Studio creates **no custom database tables**. Everything is stored with standard WordPress APIs (posts, post meta, options), so it is included in normal backups, `WP_Query`, WordPress export/import and multisite.

Schema version option: `advercio_story_studio_db_version` (currently `1`). `Plugin::maybe_upgrade()` runs on `init` when the stored version is older and performs idempotent upgrades.

## Post types

| Post type | Visibility | Purpose |
| --- | --- | --- |
| `ass_template` | private (no UI, no REST, not queryable) | One post per template. `post_title` = template name; `post_author` = creator; `post_status` = `publish`; `post_modified` = last change. |
| `ass_template_ver` | private | One post per saved template version. `post_parent` = the `ass_template` id, `post_title` = version (semver), `post_excerpt` = version note, `post_date_gmt` = creation time. |

Stories are **not** a custom post type: any post type returned by the `advercio_story_studio_post_types` filter (default `post`, `page`) becomes a visual story when it has `_ass_story` meta.

## Template meta (`ass_template`)

| Meta key | Type | Content |
| --- | --- | --- |
| `_ass_uid` | string | Template id from the document, e.g. `advercio.historical-documentary` (unique; used for import conflicts) |
| `_ass_doc` | JSON | Current validated template document |
| `_ass_version` | string | Current version (semver) |
| `_ass_category` | string | Category slug |
| `_ass_source` | string | `starter`, `custom`, `imported`, `duplicated` |
| `_ass_status` | string | `active` or `archived` |
| `_ass_favorite` | `'1'` / `''` | Favourite flag |
| `_ass_last_used` | string | ISO time a story last used it |
| `_ass_thumbnail` | string | Thumbnail URL (from a package preview image), optional |
| `_ass_assets` | JSON | Map of template asset id → `{id: attachment id, url}` |

## Template version meta (`ass_template_ver`)

| Meta key | Type | Content |
| --- | --- | --- |
| `_ass_doc` | JSON | Full template document at that version |

## Story meta (on posts/pages)

| Meta key | Type | Content |
| --- | --- | --- |
| `_ass_story` | JSON | The story record (below) |
| `_ass_template_id` | string (int) | `ass_template` post id, for "used by N stories" queries and delete protection |
| `_ass_template_uid` | string | Template uid, for lookups after a template is re-imported |
| `_ass_language` | string | Story language override (`hi`, `en`, …); registered for REST |
| `_ass_display_mode` | string | `inherit`, `canvas` or `content` |
| `_ass_seo_title` | string | SEO title. Output as the document title when no SEO plugin (Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework) is active; copied to Yoast/Rank Math meta when those are active and the field is filled |
| `_ass_seo_description` | string | Meta description (same rules as the SEO title; output as `<meta name="description">`) |

### `_ass_story` record

```json
{
  "schemaVersion": "1.0",
  "template": { "postId": 42, "id": "advercio.historical-documentary", "version": "1.2.0" },
  "snapshot":  { "…full validated template document at that version…": "" },
  "assets":    { "hero-texture": { "id": 311, "url": "https://…/texture.jpg" } },
  "values":    { "title": "गोमती के किनारे बसा इतिहास", "chapters": [ { "heading": "…", "body": "<p>…</p>" } ] },
  "overrides": {
    "nodes":  { "hd-hero-1": { "style": { "mobile": { "minHeight": "70svh" } }, "hidden": { "tablet": true } } },
    "tokens": { "colors": { "accent": "#b3261e" } }
  },
  "orphans":   { "old_field": "value kept from a migration" },
  "previous":  { "template": {}, "snapshot": {}, "values": {}, "overrides": {} },
  "source":    { "title": "…", "subtitle": "…", "author": "…", "date": "…", "blocks": [ { "type": "heading", "text": "…" } ] },
  "updatedAt": "2026-03-14T09:05:00+00:00"
}
```

- `snapshot` makes a story independent of later template edits or deletion.
- `previous` holds one rollback point (the state before the last template change or migration).
- `orphans` keeps values whose placeholder disappeared during a migration, so nothing typed by an editor is lost.
- `source` is the parsed article from the last content import (Markdown, text or DOCX), kept so content can be re-mapped after switching templates.
- `post_content` of a published story holds the plain fallback HTML (see [ARCHITECTURE.md](ARCHITECTURE.md)).

## Attachment meta

| Meta key | Content |
| --- | --- |
| `_ass_credit` | Photo credit (registered for REST, editable in Story Studio → Media) |
| `_ass_source` | Source / agency |
| `_ass_template_asset` | `'1'` on images installed from template packages |

## Options

| Option (none autoloaded) | Content |
| --- | --- |
| `advercio_story_studio_settings` | Site settings: `display_mode`, `web_fonts`, `default_post_type`, `default_language`, `enable_effects`, `update_checks`, `update_repository`, `delete_on_uninstall` |
| `advercio_story_studio_components` | Reusable components (max 200) |
| `advercio_story_studio_db_version` | Storage schema version |
| `advercio_story_studio_plugin_version` | Last installed plugin version (upgrade detection) |

## Files

| Location | Content | Lifetime |
| --- | --- | --- |
| `wp-content/uploads/advercio-story-studio/staging/` | Inspected import packages (`<token>.json`), protected by `.htaccess` (deny all) and `index.php` | 1 hour; removed by the hourly cron and on install |
| Media Library | Images installed from packages | Permanent (normal attachments) |

## Roles and capabilities

Created on activation: roles `ass_managing_editor`, `ass_reporter`, `ass_designer`; capabilities `ass_access_studio`, `ass_create_stories`, `ass_publish_stories`, `ass_design_templates`, `ass_manage_templates`, `ass_import_templates`, `ass_manage_settings` (granted per [SECURITY.md](SECURITY.md#roles-and-capabilities)).

## Lifecycle

| Event | Effect on data |
| --- | --- |
| Activation | Adds roles/capabilities, installs starter templates (only those whose uid is not present), schedules cron. |
| Deactivation | Clears the cron event. **No data is removed.** Stories remain readable through their fallback `post_content`. |
| Uninstall, default | Removes the plugin's roles and capabilities and the cron event. Users who had only a Story Studio role keep their account but have no role until one is assigned. **Templates, stories, settings and media are kept.** |
| Uninstall with *Delete data on uninstall* enabled | Additionally deletes `ass_template` and `ass_template_ver` posts, all story meta keys listed above, the four options and the staging folder. **Posts/pages themselves and Media Library images are never deleted**: stories become ordinary posts with their fallback content. |
