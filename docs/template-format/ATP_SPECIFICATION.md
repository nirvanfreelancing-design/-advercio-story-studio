# Advercio Template Package (ATP) — Specification 1.0

An **ATP** is a portable, declarative description of a visual story template. It contains data only: element types, properties, styles, design tokens and placeholder definitions. **It never contains executable code.** The plugin validates every package, sanitises every value and renders all HTML itself.

| | |
| --- | --- |
| Package format | `advercio-template-package` |
| Package format version | `1.0` (any `1.x` is read) |
| Template `schemaVersion` | `1.0` |
| Machine-readable schema | [TEMPLATE_JSON_SCHEMA.json](TEMPLATE_JSON_SCHEMA.json) (JSON Schema 2020-12, generated from the registry) |
| Element reference | [SUPPORTED_COMPONENTS.md](SUPPORTED_COMPONENTS.md) |
| Style reference | [SUPPORTED_LAYOUTS.md](SUPPORTED_LAYOUTS.md), [RESPONSIVE_DESIGN_GUIDE.md](RESPONSIVE_DESIGN_GUIDE.md) |

The JSON Schema is an authoring aid. The plugin validator is **authoritative** and does more: it checks style values, binding compatibility, references, asset paths and HTML safety.

---

## 1. Containers

A package can be delivered in three ways. All three end up in the same validator.

### 1.1 Single JSON file (`*.atp.json`, or pasted text)

```json
{
  "format": "advercio-template-package",
  "formatVersion": "1.0",
  "manifest": { … },
  "template": { … }
}
```

A **bare template document** (the `template` object on its own) is also accepted. A WARNING is reported and a manifest is generated. Pasted JSON wrapped in a Markdown code fence (```` ```json ````) is unwrapped automatically, so you can paste an AI answer as it is.

### 1.2 ZIP archive

```
my-template.zip
├── template.json          (required, ≤ 2 MB)
├── manifest.json          (recommended)
├── documentation.md       (optional; .txt also accepted)
├── thumbnail.jpg          (optional; also preview-desktop / preview-tablet / preview-mobile)
└── assets/
    └── images/hero.jpg    (only files declared in template.assets are installed)
```

ZIP limits (each breach is an ERROR):

| Limit | Value |
| --- | --- |
| Archive size | 20 MB |
| Total expanded size | 50 MB |
| Single file | 10 MB (JSON files: 2 MB) |
| Entries | 200 |
| Compression ratio | ≤ 100:1 (zip-bomb guard) |
| Image dimensions | ≤ 10 000 px per side |

Paths must be relative, must not contain `..` or backslashes, and must not be symbolic links. Images must be real JPEG/PNG/WebP/GIF/AVIF files: the MIME type is sniffed from the bytes and must match the extension. Any other file is skipped with a WARNING and is never extracted to a public location. **SVG is not accepted.**

### 1.3 Template Studio export

The Library's *Export* action produces the ZIP layout above, including the assets the template uses.

---

## 2. Manifest

| Key | Type | Notes |
| --- | --- | --- |
| `packageId` | string | Optional; same pattern as a template id. |
| `templateId` | string | If present it **must equal** `template.id` (ERROR otherwise). |
| `name`, `description`, `author` | string | Default to the template's values. |
| `version` | semver | The template's `version` wins; a mismatch gives a WARNING. |
| `schemaVersion` | `"1.0"` | |
| `category` | enum | See §3. |
| `minPluginVersion` | semver | The template's value wins. |
| `generator` | string | Free text, e.g. "Template Studio 0.1.0" or an AI model name. |
| `createdAt` | string | ISO 8601. |
| `requires.elements` | string[] | Checked against the registry: unsupported elements give a WARNING. |
| `license` | string | Informational. |

---

## 3. Template document

| Key | Required | Type | Rules |
| --- | --- | --- | --- |
| `schemaVersion` | ✔ | `"1.0"` | Other values give an ERROR. |
| `id` | ✔ | string | `^[a-z0-9][a-z0-9._-]{2,99}$`, e.g. `newsroom.election-explainer`. This is the template's identity for updates and conflicts. |
| `name` | ✔ | string ≤ 200 | |
| `description`, `author` | | string | |
| `version` | | semver | Missing or invalid: WARNING, and `1.0.0` is used. |
| `category` | | enum | `documentary`, `historical`, `investigative`, `photo-essay`, `biography`, `visual-explainer`, `special-report`, `general`. Unknown values give a WARNING and become `general`. |
| `minPluginVersion` | | semver | Newer than the installed plugin: ERROR. |
| `tags` | | string[] ≤ 20 | |
| `tokens` | | object | §4 |
| `settings` | | object | §5 |
| `assets` | | array | §6 |
| `placeholders` | | array | §7 |
| `effects` | | string[] | `fade-in`, `slide-up`, `zoom-in`, `parallax`, `none`. Unknown values give a WARNING. |
| `components` | | array | Reusable snippets `{id, name, description, node}` shipped with the template. |
| `sections` | ✔ | node[] | §8. A top-level non-section node is wrapped in a section with a WARNING. |

Unknown top-level keys are ignored by the plugin but rejected by the JSON Schema. Remove them.

---

## 4. Design tokens

```json
"tokens": {
  "colors": { "ink": "#111111", "paper": "#faf7f0", "accent": "#b3261e" },
  "fonts": {
    "heading": {
      "family": "\"Playfair Display\", Georgia, serif",
      "devanagari": "\"Tiro Devanagari Hindi\", \"Noto Serif Devanagari\", serif",
      "webfonts": ["Playfair Display:wght@400;700", "Tiro Devanagari Hindi"]
    },
    "body": "\"Inter\", system-ui, sans-serif"
  },
  "textStyles": {
    "display": {
      "desktop": { "fontFamily": "token:heading", "fontSize": "clamp(2.5rem, 6vw, 5rem)", "lineHeight": 1.05 },
      "mobile":  { "fontSize": "2.4rem" }
    }
  }
}
```

- Token names follow `^[a-z][a-z0-9-]{0,40}$`.
- Wherever a style accepts a colour or a font, use `"token:<name>"` to reference a token. Stories can re-theme the colour tokens if the template allows overrides.
- A font token is a font stack string, or an object with `family`, an optional `devanagari` stack (used for Devanagari text, i.e. `:lang(hi)`, `:lang(mr)`, `:lang(ne)`, `:lang(sa)`) and optional `webfonts`.
- `webfonts` are Google Fonts family specs. They are loaded **only** if the site setting *Web fonts* is set to *Google*. Otherwise the fallback stack is used. No other remote font source is possible.
- `textStyles` are reusable typography presets, referenced by text elements through `props.preset`. They accept only these keys: `fontFamily`, `fontSize`, `fontWeight`, `fontStyle`, `lineHeight`, `letterSpacing`, `textTransform`, `color`, `textAlign`, `margin`, `maxWidth`.

## 5. Settings

| Key | Type | Default |
| --- | --- | --- |
| `lang` | BCP-47 short tag, e.g. `hi`, `en`, `hi-IN` | site/story language |
| `contentWidth` | length | `760px` |
| `wideWidth` | length | `1200px` |
| `baseFontSize` | length | `18px` |
| `backgroundColor`, `textColor` | colour or `token:` | — |
| `devanagariLineHeight` | number 1–3 | `1.85` |
| `allowStoryStyleOverrides` | boolean | `true` |
| `displayMode` | `inherit` · `content` · `canvas` | `inherit` (site setting) |

`canvas` renders the story full-screen without the theme's header and sidebar. `content` renders it inside the theme's post content.

## 6. Assets

```json
"assets": [
  { "id": "hero-texture", "path": "assets/images/texture.jpg", "alt": "Paper texture" }
]
```

- `id`: `^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$`.
- `path` must be `assets/…/<file>.(jpg|jpeg|png|webp|gif|avif)` with at most 3 sub-folders.
- An image prop references an asset with `{ "asset": "hero-texture" }`. When the template is installed, each asset becomes a Media Library attachment.
- Referencing an undeclared asset gives a WARNING. External image URLs in templates are allowed (`http`/`https` only), but packaged assets are preferred.

## 7. Placeholders

Placeholders are the **content slots** that editors fill in the Story Composer.

```json
{
  "id": "title",
  "name": "Headline",
  "type": "text",
  "required": true,
  "editable": true,
  "role": "title",
  "description": "Shown in the hero.",
  "default": "",
  "validation": { "maxLength": 120 }
}
```

| Key | Notes |
| --- | --- |
| `id` | `^[a-z][a-z0-9_]{0,63}$`, unique. Duplicates give an ERROR. |
| `type` | One of the [placeholder types](SUPPORTED_COMPONENTS.md#placeholder-types). |
| `required` | Publishing is blocked while a required placeholder is empty. |
| `editable` | `false` uses the default value and hides the field. |
| `role` | Hint for content import and auto-mapping: `title`, `subtitle`, `author`, `date`, `hero_image`, `intro`, `body`, `quote`, `gallery`, `sources`, `chapters`, … |
| `default` | Must match the value shape of the type. |
| `validation` | `minLength`, `maxLength` (text), `minItems`, `maxItems` (lists). |
| `formats` | Image types only: a subset of `jpg jpeg png webp gif avif`. |

### Repeatable groups (chapters)

```json
{
  "id": "chapters", "name": "Chapters", "type": "repeater", "role": "chapters",
  "min": 1, "max": 20,
  "fields": [
    { "id": "heading", "name": "Chapter heading", "type": "text", "required": true },
    { "id": "body",    "name": "Chapter text",    "type": "richtext" },
    { "id": "photo",   "name": "Chapter photo",   "type": "image" }
  ]
}
```

`fields` are placeholders, but they cannot themselves be repeaters. `max` is capped at 200. A `repeater` **element** whose `props.source` is `"chapters"` renders its children once per item. Inside it, bind to fields with `"chapters.heading"`.

### Value shapes (stored by stories)

| Type | Value |
| --- | --- |
| `text`, `date`, `author` | string |
| `richtext` | sanitised HTML string |
| `image` | `{id?, url?, asset?, alt, caption, credit, source, focalX 0–100, focalY 0–100 (percent; default 50), width?, height?}` |
| `gallery` | image[] |
| `quote` | `{text, cite}` |
| `list`, `facts` | string[] |
| `timeline` | `[{date, title, text}]` |
| `stats` | `[{value, label, note}]` |
| `sources` | `[{text, url}]` |
| `chart` | `{kind: "bar"｜"column", unit, items: [{label, value}]}` |
| `video`, `audio`, `map`, `url` | URL string (see allowed embed providers in [SUPPORTED_COMPONENTS.md](SUPPORTED_COMPONENTS.md)) |
| `number` | number |
| `repeater` | `[{fieldId: value, …}]` |

## 8. Nodes

```json
{
  "id": "hero-title",
  "type": "heading",
  "name": "Hero headline",
  "props": { "level": 1, "preset": "display" },
  "style": {
    "desktop": { "color": "token:paper", "textAlign": "center" },
    "mobile":  { "textAlign": "left" }
  },
  "bind": { "text": "title" },
  "hidden": { "mobile": false },
  "locked": false,
  "customizable": true,
  "optional": false,
  "children": []
}
```

| Key | Notes |
| --- | --- |
| `id` | `^[A-Za-z0-9_-]{1,64}$`, unique in the template. Missing, invalid or duplicate ids are replaced with a WARNING. Story overrides refer to node ids, so keep them stable across versions. |
| `type` | One of the [supported elements](SUPPORTED_COMPONENTS.md). Unknown types give an **ERROR**. |
| `props` | Element-specific. Unknown props are dropped with a WARNING. |
| `style` | Responsive style (§9). |
| `bind` | `{prop: placeholderRef}`. The string shorthand `"bind": "title"` binds the element's primary prop (its first bindable prop if it has no primary prop). The placeholder type must be accepted by the prop. |
| `hidden` | `{desktop?, tablet?, mobile?}`: hide the node at a breakpoint. |
| `locked` | Prevents editing in Template Studio until it is unlocked, and prevents story style overrides. |
| `customizable` | `false` stops stories from overriding this node's style. |
| `optional` | In stories, the node and its subtree are omitted when every placeholder bound inside it is empty. A node with no bindings inside it is always kept. (Independently, a leaf element whose primary bound content is empty is never rendered in stories.) |
| `children` | Only for container elements. Children on a leaf element are dropped with a WARNING. |

Structural limits: at most **3 000 nodes** and **24 levels** of nesting (ERROR). Sections cannot nest (a nested section becomes a container, with a WARNING). Repeaters cannot nest (ERROR).

## 9. Styles

`style` is `{desktop?, tablet?, mobile?}`. Each breakpoint is an object of the [style properties](SUPPORTED_LAYOUTS.md#style-properties). Inheritance is **desktop → tablet → mobile**: a smaller breakpoint inherits every value it does not set.

| Breakpoint | Applies at | Studio preview width |
| --- | --- | --- |
| `desktop` | all widths (base) | 1280 px |
| `tablet` | ≤ 1024 px | 820 px |
| `mobile` | ≤ 640 px | 390 px |

Every value is parsed against its property's type. Raw CSS strings, `url()`, `expression()`, `@import`, `javascript:`, comments and `<`/`>` are never accepted. A value that looks like an injection attempt gives an **ERROR**; an otherwise invalid value is dropped with a WARNING.

## 10. Validation results

The importer returns a report of `PASS`, `WARNING` and `ERROR` entries, each with a JSON path such as `$.sections[2].children[0].props.level`.

- **ERROR**: the package cannot be installed.
- **WARNING**: the package installs, and the offending part is dropped or normalised as described.
- **PASS**: a check group succeeded (schema version, identity, tokens, sections, …).

## 11. Versioning and compatibility

- Templates use semantic versioning. Saving in Template Studio creates a version snapshot (patch, minor or major bump, with a note).
- Every story stores a **snapshot** of the template version it was built with, so later template edits never change a published story by surprise. The Composer offers an explicit **migration**, with a diff and rollback.
- Importing a template whose `id` already exists triggers conflict handling: **install as a copy** (new id), or **update** (a new version of the existing template).
- Readers must accept any `formatVersion` 1.x and ignore unknown manifest keys. A future 2.0 format will be rejected by 1.x plugins with a clear ERROR.

## 12. Security model (summary)

- No scripts, event handlers, iframes, `style` attributes, CSS strings or SVG are accepted in packages.
- Rich text passes through an allow-list sanitiser (`wp_kses` in WordPress).
- Embeds are rebuilt from recognised provider URLs. Arbitrary iframe HTML is never used.
- Packages are staged in a protected uploads folder (deny-all `.htaccess` and `index.php`) and deleted after one hour.
- Installing requires the *Import templates* capability, a valid nonce and an explicit confirmation step after the validation report.

See [SECURITY.md](../../SECURITY.md) for the full threat model.
