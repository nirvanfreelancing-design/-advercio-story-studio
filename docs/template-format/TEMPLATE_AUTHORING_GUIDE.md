# Template Authoring Guide

This guide is for designers who build templates, either visually in **Template Studio** or by hand as ATP JSON. For the exact format see [ATP_SPECIFICATION.md](ATP_SPECIFICATION.md).

## 1. Think in two layers

A template separates **design** from **content**:

- **Design** is sections, layout elements, styles, tokens and effects. Designers own it.
- **Content** is placeholders: named, typed slots such as *Headline*, *Hero image*, *Chapters*. Editors fill them in the Story Composer and never touch the design.

Every piece of text or media that changes from story to story should be a placeholder, bound to an element. Fixed text, such as a "Sources" label, can stay as a plain prop.

## 2. Building in Template Studio

| Area | What it does |
| --- | --- |
| **Elements** palette (left) | Drag an element or layout preset onto the canvas or into the Layers tree, or click to insert it after the selection. *Saved components* are your reusable snippets. |
| **Layers** (left) | The node tree. Drag to reorder or re-parent; lock, hide per device, duplicate, delete. |
| **Canvas** (centre) | Live preview rendered by the same PHP renderer as the front end. Click to select; drag elements here too. Switch Desktop / Tablet / Mobile at the top. |
| **Inspector** (right) | *Content* (props and bindings), *Style* (for the active device) and *Advanced* (name, visibility, lock, optional). |
| **Fields** tab | Create and edit placeholders and repeatable groups. |
| **Design** tab | Colour and font tokens, text styles, page settings (widths, language, display mode, Devanagari line height). |

Keyboard shortcuts:

| Shortcut | Action |
| --- | --- |
| Ctrl/⌘ + Z | Undo |
| Ctrl/⌘ + Shift + Z, Ctrl/⌘ + Y | Redo |
| Ctrl/⌘ + S | Save version |
| Ctrl/⌘ + D | Duplicate the selected element |
| Delete / Backspace | Delete the selected element (outside text fields) |
| Alt + ↑ / ↓ | Move the selected element up or down among its siblings |

**Saving** creates a new version (patch, minor or major) with an optional note. All versions stay in the Library, where any of them can be previewed or restored. Stories keep the version they were made with until an editor chooses to migrate.

## 3. Placeholders: rules of thumb

- Use clear editor-facing names: "Chapter photo", not "img2".
- Add a **description** when the editor must know something: "Landscape, at least 2000 px wide".
- Set **required** only for content without which the story makes no sense (headline, hero image). Publishing is blocked until required fields are filled.
- Set a **role** (`title`, `subtitle`, `author`, `date`, `hero_image`, `intro`, `body`, `quote`, `gallery`, `sources`, `chapters`). The content importer uses roles to place pasted or uploaded articles automatically.
- Use a **repeatable group** for anything that occurs a variable number of times: chapters, profiles, Q&A pairs, locations. Give it fields, then drop a *Repeatable group* element on the canvas and design one item. The design is reused for every item.
- Add **validation** where it protects the design: `maxLength` on a hero headline, `maxItems` on a stat row.

## 4. Bindings

Select an element, open *Content* in the Inspector, and pick a placeholder under the prop. Only compatible placeholder types are offered. For example, a heading's *text* accepts `text`, `author` and `date`, and an image's *image* accepts `image`. Inside a repeatable group, that group's fields are offered as well.

In story mode, an element whose main bound content is empty is not rendered. Mark a whole **section** or container as **optional** to drop it, labels and decoration included, when every placeholder bound inside it is empty. Use this for "Timeline", "Sources" and other sections that not every story will have.

## 5. Design tokens

Define colours and fonts once in **Design → Tokens** and reference them as `token:ink` or `token:heading` everywhere. Benefits:

- Editors can re-theme a story (if *Allow story style overrides* is on) by changing token colours, without breaking the design.
- Each font token carries a **Devanagari stack**, so Hindi text gets an appropriate typeface automatically (see §7).
- Text styles (`display`, `kicker`, `caption`, …) keep typography consistent and are responsive.

## 6. Responsive design

Design desktop first, then adjust **tablet** and **mobile** in the Style panel. Smaller devices inherit everything they don't override, and inherited values are shown as greyed placeholders. See [RESPONSIVE_DESIGN_GUIDE.md](RESPONSIVE_DESIGN_GUIDE.md).

## 7. Hindi and Devanagari

- Always give font tokens a `devanagari` stack, e.g. `"Mukta", "Noto Sans Devanagari", sans-serif` for body text and `"Tiro Devanagari Hindi", "Noto Serif Devanagari", serif` for headings.
- Devanagari needs more vertical room. The renderer applies `settings.devanagariLineHeight` (default 1.85) to Devanagari body text; keep heading line heights ≥ 1.25.
- Do not use `letterSpacing` or `textTransform: uppercase` on text that may be Hindi. Spacing breaks conjuncts, and uppercase has no effect.
- Drop caps are disabled for Devanagari automatically.
- Set `settings.lang` to `hi` for Hindi-first templates. Stories can still override the language per post.

## 8. Accessibility checklist

- Images: editors enter alt text in the Composer (it is copied from the Media Library when set there). Images without alt text are listed as warnings before publishing. Use the placeholder description to say what a good alt text should mention.
- Keep heading levels in order: one `h1` (hero), then `h2` for chapters.
- Check contrast between text and background tokens (WCAG AA: 4.5:1 for body text).
- Effects respect `prefers-reduced-motion`, but don't rely on motion to convey meaning.
- Charts render as HTML with text labels, which screen readers can read. Always give charts a title and unit.

## 9. Performance checklist

- Mark only the hero image as **priority** (it loads eagerly with high fetch priority); everything else is lazy-loaded.
- Prefer one or two web font families; each `webfonts` entry is a separate download, and fonts only load when the site enables Google Fonts.
- Use `parallax` once per story at most.

## 10. Reusable components

Select any element and choose **Save as reusable component** to store it, with its styles and children, in the site's component library (bindings are removed). Components can be inserted into any template from the palette. Templates can also ship components inside the package (`template.components`).

## 11. Hand-authoring JSON

1. Start from an example in [examples/](examples/) or export a template from the Library.
2. Validate locally against [TEMPLATE_JSON_SCHEMA.json](TEMPLATE_JSON_SCHEMA.json), for example with `npx ajv-cli validate --spec=draft2020 -s TEMPLATE_JSON_SCHEMA.json -d my.atp.json`. In this repository, `node bin/validate-templates.mjs my.atp.json` does the same with readable messages.
3. Import it through **Import Templates** to get the authoritative PASS / WARNING / ERROR report and live previews at three widths.
4. Keep node `id`s stable between versions, since story-level style overrides are keyed by node id.
