# Generating Templates with AI

Advercio Story Studio can turn a template written by any AI assistant (Claude, ChatGPT, Gemini, a local model, …) into a working template. **No API key is used, and nothing is sent anywhere by the plugin.** You copy a prompt, paste it into the assistant of your choice, and paste the answer back into the importer, which validates it like any other package.

## Workflow

1. Open **Story Studio → Import Templates** and choose the **Generate with AI** tab.
2. Fill in the brief: story type, category, language, mood, colours, sections and notes.
3. Click **Copy prompt** and paste it into your AI assistant.
4. Copy the assistant's JSON answer. A wrapping ```` ```json ```` fence is fine.
5. In the **Paste JSON** tab, paste it and click **Validate and preview**.
6. Read the report. ERRORs block installation; WARNINGs tell you what was dropped or normalised. Check the desktop, tablet and mobile previews.
7. Tick the confirmation box and click **Install template**. If a template with the same id exists, choose **Install as a separate copy** or **Update the installed template** (which creates a new version; existing stories are not changed until you migrate them).
8. Refine it in **Template Studio**. AI output is a starting point, not a finished design.

## Tips for better results

- Name a concrete visual reference in *Mood*, e.g. "dark museum exhibit, gold accents, large serif numerals".
- List the sections in reading order: "full-screen hero, standfirst, 5–10 chapters alternating image left/right, timeline, pull quote, key facts, sources".
- Ask for Hindi-first typography explicitly if the stories are in Hindi. The prompt already requires Devanagari font stacks and generous line heights.
- If validation fails, paste the **Copy report** text back to the assistant: "Fix these validation errors and return the full JSON again."
- Keep `id` stable when you ask for revisions, so the import is offered as an **update** rather than a copy.

## What the AI cannot do (by design)

- Add scripts, event handlers, iframes, raw CSS, SVG or remote images. Anything like that is rejected or stripped.
- Invent element types: only the [supported components](SUPPORTED_COMPONENTS.md) are accepted.
- Use CSS functions other than `clamp()` (for `fontSize`) and colour/gradient functions.

## The prompt

This is the exact prompt the generator produces with an empty brief (defaults shown). It is generated from the same registry the validator uses, so it always lists the currently supported elements and style properties.

<!-- generated:prompt:start -->

````text
You are a senior editorial designer. Create ONE visual story template for the WordPress plugin "Advercio Story Studio".

Reply with ONLY one JSON object (no prose, no markdown fences). The plugin validates it strictly and never executes code, so do not include HTML <script>, CSS strings, JavaScript, event handlers, iframes or external fonts other than Google Fonts names in "webfonts".

## Brief
- Story type: documentary
- Category (one of documentary, historical, investigative, photo-essay, biography, visual-explainer, special-report, general): documentary
- Primary language: Hindi (Devanagari) with English support
- Mood / visual direction: serious, cinematic, high contrast
- Colour ideas: designer's choice
- Sections wanted: hero, introduction, repeatable chapters, timeline, quote, sources
- Extra notes: none

## Required package shape
{
  "format": "advercio-template-package",
  "formatVersion": "1.0",
  "manifest": { "name": "...", "version": "1.0.0", "author": "...", "description": "...", "category": "...", "minPluginVersion": "0.1.0", "license": "GPL-2.0-or-later" },
  "template": {
    "schemaVersion": "1.0",
    "id": "vendor.slug-name",
    "name": "...", "description": "...", "author": "...", "version": "1.0.0", "category": "...", "tags": ["..."],
    "tokens": {
      "colors": { "ink": "#111111", "paper": "#ffffff", "accent": "#c0392b" },
      "fonts": { "heading": { "family": "\"Playfair Display\", Georgia, serif", "devanagari": "\"Tiro Devanagari Hindi\", serif", "webfonts": ["Playfair Display:wght@400;700", "Tiro Devanagari Hindi"] },
                 "body": { "family": "Georgia, serif", "devanagari": "\"Noto Serif Devanagari\", serif", "webfonts": ["Noto Serif Devanagari:wght@400;600"] } },
      "textStyles": { "display": { "desktop": { "fontFamily": "token:heading", "fontSize": "4rem", "lineHeight": 1.1 }, "mobile": { "fontSize": "2.4rem" } } }
    },
    "settings": { "contentWidth": "760px", "wideWidth": "1180px", "baseFontSize": "18px", "devanagariLineHeight": 1.9, "backgroundColor": "token:paper", "textColor": "token:ink", "lang": "hi" },
    "placeholders": [ { "id": "title", "name": "Title", "type": "text", "required": true, "role": "title" },
                      { "id": "chapters", "name": "Chapters", "type": "repeater", "fields": [ { "id": "heading", "name": "Heading", "type": "text", "role": "title" }, { "id": "body", "name": "Body", "type": "richtext" } ] } ],
    "sections": [ { "id": "hero", "type": "section", "props": { "fullBleed": true }, "style": { "desktop": { "minHeight": "90vh" } }, "children": [ { "id": "hero-title", "type": "heading", "props": { "level": 1, "preset": "display" }, "bind": "title" } ] } ]
  }
}

## Rules
1. Every node: "id" (unique, [A-Za-z0-9_-]), "type", optional "name", "props", "style" {desktop,tablet,mobile}, "bind", "hidden" {desktop|tablet|mobile: true}, "locked", "customizable", "optional", "children".
2. Top-level "sections" must be "section" nodes. Sections cannot be nested.
3. Bind content with "bind": "placeholderId" (fills the element's main prop) or { "prop": "placeholderId" }. Inside a "repeater" node (props.source = a repeater placeholder id) bind to "repeaterId.fieldId".
4. Placeholder types: text, richtext, image, gallery, date, author, quote, list, timeline, stats, facts, sources, chart, video, audio, map, url, number, repeater. Placeholder roles help automatic mapping: title, subtitle, intro, author, date, hero_image, chapters, quote, timeline, sources, conclusion, gallery.
5. Colours: hex, rgb(a), hsl(a), transparent or "token:name". Fonts in styles: "token:heading" / "token:body". Lengths: a number with px, rem, em, %, vw, vh, svh, dvh, ch or fr (e.g. "24px", "1.5rem"); "auto" where sensible. clamp(min, preferred, max) is allowed for fontSize only. Never use min(), max(), calc(), var() or url(). Template ids are lowercase letters, digits, dots, dashes or underscores (3–100 chars), e.g. "newsroom.monsoon-explainer".
6. Allowed style properties: display (block|flex|grid|inline-block), flexDirection (row|column|row-reverse|column-reverse), flexWrap (nowrap|wrap), flex (none|1|1 1 0|0 0 auto|2), alignItems (stretch|start|center|end|baseline|flex-start|flex-end), justifyContent (start|center|end|space-between|space-around|space-evenly|flex-start|flex-end), alignSelf (auto|stretch|start|center|end), justifySelf (auto|stretch|start|center|end), gridTemplateColumns (gridTemplate), gridColumn (gridSpan), order (integer), gap (length), rowGap (length), columnGap (length), width (length), minWidth (length), maxWidth (length), height (length), minHeight (length), maxHeight (length), padding (box), margin (box), textAlign (left|center|right|justify|start|end), fontFamily (fontFamily), fontSize (length), fontWeight (100|200|300|400|500|600|700|800|900|normal|bold), fontStyle (normal|italic), lineHeight (lineHeight), letterSpacing (length), textTransform (none|uppercase|lowercase|capitalize), textDecoration (none|underline|line-through), color (color), backgroundColor (color), backgroundGradient (gradient), backgroundPattern (none|dots|grid|lines|diagonal|noise), backgroundSize (cover|contain|auto), backgroundPosition (position), borderWidth (box), borderStyle (none|solid|dashed|dotted|double), borderColor (color), borderRadius (box), boxShadow (shadow), opacity (number), aspectRatio (ratio), objectFit (cover|contain|fill|none), objectPosition (position), overflow (visible|hidden|auto|clip), position (static|relative|sticky|absolute), top (length), right (length), bottom (length), left (length), zIndex (integer), rotate (number), mixBlendMode (normal|multiply|screen|overlay|luminosity), grayscale (number), sepia (number), columnCount (integer).
7. Design mobile-first readability: override fontSize, padding and gridTemplateColumns for "mobile". Keep body text ≥ 16px on mobile.
8. Hindi/Devanagari: never use letterSpacing on Devanagari text, use line heights ≥ 1.7 for body, and provide a "devanagari" font stack for each font token.
9. Use "effect" props (fade-in, slide-up, zoom-in, parallax) sparingly; they respect reduced-motion automatically.
10. Images in a template are placeholders; do not invent image URLs.

## Elements
- section (container): tag: section|header|footer|aside|div; fullBleed: boolean; innerWidth: length; anchor: slug; label: string; bgImage: image; overlayColor: color; overlayOpacity: number; effect: none|fade-in|slide-up|zoom-in|parallax — bindable: bgImage←image
- container (container): tag: div|article|figure|aside|blockquote; bgImage: image; overlayColor: color; overlayOpacity: number; effect: none|fade-in|slide-up|zoom-in|parallax — bindable: bgImage←image
- columns (container): effect: none|fade-in|slide-up|zoom-in|parallax
- grid (container): no props
- stack (container): no props
- spacer: no props
- repeater (container): source: placeholderRef; itemTag: div|article|section|figure; anchorPrefix: slug; oddStyle: style; evenStyle: style
- color-panel (container): no props
- heading: text: string; level: integer; preset: textStyleRef; effect: none|fade-in|slide-up|zoom-in — bindable: text←text/author/date
- paragraph: text: string; preset: textStyleRef; dropCap: boolean — bindable: text←text/richtext
- richtext: html: html; preset: textStyleRef; dropCap: boolean — bindable: html←richtext/text
- subtitle: text: string; preset: textStyleRef — bindable: text←text
- pullquote: text: string; cite: string; variant: classic|bordered|large-mark|centered; preset: textStyleRef; effect: none|fade-in|slide-up|zoom-in — bindable: text←quote/text, cite←text/author
- caption: text: string; preset: textStyleRef — bindable: text←text
- source-note: text: string; preset: textStyleRef — bindable: text←text
- author: name: string; role: string; date: string; prefix: string; preset: textStyleRef — bindable: name←author/text, role←text, date←date/text
- numbered-heading: number: string; autoNumber: boolean; text: string; level: integer; preset: textStyleRef — bindable: text←text, number←text/number
- eyebrow: text: string; preset: textStyleRef — bindable: text←text/date
- image: image: image; ratio: auto|16/9|4/3|3/2|1/1|3/4|2/3|21/9; fit: cover|contain; mask: none|rounded|circle|arch|diamond; showCaption: boolean; showCredit: boolean; fullBleed: boolean; priority: boolean; effect: none|fade-in|slide-up|zoom-in|parallax — bindable: image←image
- gallery: images: imageList; layout: grid|strip|mosaic; columns: integer; ratio: auto|16/9|4/3|3/2|1/1|3/4; showCaptions: boolean — bindable: images←gallery
- image-compare: before: image; after: image; beforeLabel: string; afterLabel: string; ratio: 16/9|4/3|3/2|1/1 — bindable: before←image, after←image
- video: url: url; title: string; caption: string; ratio: 16/9|4/3|1/1|9/16|21/9 — bindable: url←video/url, caption←text
- audio: url: url; title: string; caption: string — bindable: url←audio/url, caption←text
- map: url: url; title: string; caption: string; ratio: 16/9|4/3|1/1|21/9 — bindable: url←map/url, caption←text
- timeline: title: string; items: timeline; layout: vertical|alternating|horizontal — bindable: items←timeline, title←text
- fact-card: title: string; items: stringList — bindable: items←facts/list, title←text
- stat-card: title: string; items: stats; columns: integer — bindable: items←stats, title←text
- chart: title: string; chart: chart; source: string; barColor: color — bindable: chart←chart, title←text, source←text
- key-takeaways: title: string; items: stringList; ordered: boolean — bindable: items←list/facts, title←text
- related-stories: title: string; count: integer; mode: category|tag|latest; storiesOnly: boolean
- chapter-nav: title: string; source: placeholderRef; titleField: string; anchorPrefix: slug; sticky: boolean
- divider: variant: line|dots|ornament|thick
- sources: title: string; items: sources — bindable: items←sources, title←text
- shape: shape: rectangle|circle|pill|diamond|triangle
- decorative-line: orientation: horizontal|vertical

Return the JSON object now.
````

<!-- generated:prompt:end -->
