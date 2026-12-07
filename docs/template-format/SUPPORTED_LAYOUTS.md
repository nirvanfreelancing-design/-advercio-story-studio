# Supported Layouts and Style Properties

Layouts in ATP are built from a small set of layout **elements** plus **style properties**. Raw CSS is never accepted: every value is parsed against the property's type (see [ATP_SPECIFICATION.md §9](ATP_SPECIFICATION.md#9-styles)).

## Layout elements

| Element | Default layout | Typical use |
| --- | --- | --- |
| `section` | Full-bleed band; content centred in an inner box (`props.innerWidth`, default `1200px`) | Hero, chapter bands, interludes, footer. Supports `bgImage` (bindable), `overlayColor` + `overlayOpacity`, `anchor`. |
| `container` | Block | Grouping, cards, caption boxes, padded panels. |
| `columns` | Grid `1fr 1fr`, gap 32px → mobile `1fr` | Side-by-side text and image, split screens. |
| `grid` | Grid `repeat(3, 1fr)` → tablet 2 → mobile 1 | Card walls, mosaics, stat rows. |
| `stack` | Flex column, gap 12px | Vertical rhythm; set `flexDirection: row` for inline groups. |
| `spacer` | Empty block | Vertical breathing room (`height`). |
| `repeater` | One `itemTag` (default `article`) per item | Repeating chapters; each item gets `id="chapter-N"` (prefix: `anchorPrefix`). |
| `color-panel` | Padded coloured block | Callouts, "what we know" boxes, interludes with `backgroundPattern`. |

Each child of a `columns` or `grid` element is one cell. Use `gridColumn` on a child to make it span tracks: `"span 2"` … `"span 12"`, `"1 / -1"` (full row) or `"auto"`.

## Palette presets

Palette shortcuts insert a pre-styled subtree. They are ordinary nodes once inserted.

| Preset | Inserts |
| --- | --- |
| Two-column layout | `columns` `1fr 1fr` → mobile `1fr`, two containers |
| Three-column layout | `columns` `1fr 1fr 1fr` → tablet 2 → mobile 1 |
| Split-screen layout | `columns` with no gap, `minHeight: 80vh`, stretched cells → stacked on mobile |
| Full-bleed section | `section` with `innerWidth: 100%`, no padding |
| Background image section | `section` with dark overlay (45 %), `minHeight: 70vh`, white text |
| Full-width image | `image` with `fullBleed`, ratio 21/9 |
| Image with caption | `image` showing caption and credit |
| Portrait | `image` 3/4 with rounded mask, `maxWidth: 360px` |

## Recipes

**Hero with full-screen background photo**

```json
{ "type": "section", "props": { "fullBleed": true, "overlayColor": "#000000", "overlayOpacity": 0.5, "effect": "parallax" },
  "bind": { "bgImage": "hero_image" },
  "style": { "desktop": { "minHeight": "100vh", "display": "flex", "flexDirection": "column", "justifyContent": "flex-end", "padding": "0px 48px 96px", "color": "#ffffff" },
             "mobile":  { "minHeight": "85svh", "padding": "0px 20px 48px" } },
  "children": [ { "type": "heading", "props": { "level": 1, "preset": "display" }, "bind": { "text": "title" } } ] }
```

**Text column with an image that breaks out**

Use a `section` with `innerWidth: "760px"` for reading width, and give the image `fullBleed: true` so it spans the viewport while the text stays narrow.

**Alternating chapters**

Put a `columns` element inside a `repeater`, and use the repeater's `oddStyle`/`evenStyle` props to swap order or background (e.g. `evenStyle.desktop.flexDirection` or `order` on a child). Stack everything on mobile.

**Sticky chapter navigation**

`chapter-nav` with `source: "chapters"` and `sticky: true`, placed in a narrow `columns` track beside the repeater on desktop. Hide it on mobile with `hidden.mobile`, or let it collapse into a horizontal list.

**Absolutely positioned decoration**

Only `shape` and `decorative-line` accept `position: absolute`. Position them inside a parent with `position: relative`, and use `top/right/bottom/left`, `rotate`, `zIndex`, `opacity` and `mixBlendMode`.

## Value formats

| Type | Accepted values |
| --- | --- |
| length | number + unit `px rem em % vh vw svh dvh ch fr`, `0`, plus `auto` or negative values or `clamp(a, b, c)` where the property allows them |
| box (padding, margin, borderRadius, …) | 1–4 lengths, e.g. `"24px 48px"` |
| color | `#rgb`, `#rgba`, `#rrggbb`, `#rrggbbaa`, `rgb()`, `rgba()`, `hsl()`, `hsla()`, `transparent`, `currentColor`, `inherit`, `token:<name>` |
| fontFamily | a font stack (letters, digits, spaces, quotes, commas, hyphens) or `token:<name>` |
| shadow | preset `none`, `sm`, `md`, `lg`, `xl`, or `"[inset] Xpx Ypx [blur] [spread] <color>"` |
| gradient | `linear-gradient(…)`, `radial-gradient(…)` (also `repeating-`), colour functions only, ≤ 400 chars |
| gridTemplate | up to 12 tracks (`1fr`, `2fr`, `240px`, `minmax(200px, 1fr)`, `auto`) or `repeat(n｜auto-fit｜auto-fill, track)` |
| gridSpan | `span N` (1–12), `1 / -1`, `auto` |
| ratio | `16/9`, `4/3`, `1/1`, … or `auto` |
| lineHeight | unitless number (preferred) or length |
| enum | exactly one of the listed options |

## Style properties

The table below is generated from `schema/styles.json`.

<!-- generated:styles:start -->

| Property | CSS | Accepts |
| --- | --- | --- |
| `display` | `display` | `block` · `flex` · `grid` · `inline-block` |
| `flexDirection` | `flex-direction` | `row` · `column` · `row-reverse` · `column-reverse` |
| `flexWrap` | `flex-wrap` | `nowrap` · `wrap` |
| `flex` | `flex` | `none` · `1` · `1 1 0` · `0 0 auto` · `2` |
| `alignItems` | `align-items` | `stretch` · `start` · `center` · `end` · `baseline` · `flex-start` · `flex-end` |
| `justifyContent` | `justify-content` | `start` · `center` · `end` · `space-between` · `space-around` · `space-evenly` · `flex-start` · `flex-end` |
| `alignSelf` | `align-self` | `auto` · `stretch` · `start` · `center` · `end` |
| `justifySelf` | `justify-self` | `auto` · `stretch` · `start` · `center` · `end` |
| `gridTemplateColumns` | `grid-template-columns` | gridTemplate |
| `gridColumn` | `grid-column` | gridSpan |
| `order` | `order` | integer (-20–20) |
| `gap` | `gap` | length |
| `rowGap` | `row-gap` | length |
| `columnGap` | `column-gap` | length |
| `width` | `width` | length |
| `minWidth` | `min-width` | length |
| `maxWidth` | `max-width` | length |
| `height` | `height` | length |
| `minHeight` | `min-height` | length |
| `maxHeight` | `max-height` | length |
| `padding` | `padding` | box |
| `margin` | `margin` | box (auto, negative) |
| `textAlign` | `text-align` | `left` · `center` · `right` · `justify` · `start` · `end` |
| `fontFamily` | `font-family` | fontFamily |
| `fontSize` | `font-size` | length (clamp()) |
| `fontWeight` | `font-weight` | `100` · `200` · `300` · `400` · `500` · `600` · `700` · `800` · `900` · `normal` · `bold` |
| `fontStyle` | `font-style` | `normal` · `italic` |
| `lineHeight` | `line-height` | lineHeight |
| `letterSpacing` | `letter-spacing` | length (negative) |
| `textTransform` | `text-transform` | `none` · `uppercase` · `lowercase` · `capitalize` |
| `textDecoration` | `text-decoration` | `none` · `underline` · `line-through` |
| `color` | `color` | color |
| `backgroundColor` | `background-color` | color |
| `backgroundGradient` | `background-image` | gradient |
| `backgroundPattern` | — | `none` · `dots` · `grid` · `lines` · `diagonal` · `noise` |
| `backgroundSize` | `background-size` | `cover` · `contain` · `auto` |
| `backgroundPosition` | `background-position` | position |
| `borderWidth` | `border-width` | box |
| `borderStyle` | `border-style` | `none` · `solid` · `dashed` · `dotted` · `double` |
| `borderColor` | `border-color` | color |
| `borderRadius` | `border-radius` | box |
| `boxShadow` | `box-shadow` | shadow |
| `opacity` | `opacity` | number (0–1) |
| `aspectRatio` | `aspect-ratio` | ratio |
| `objectFit` | `object-fit` | `cover` · `contain` · `fill` · `none` |
| `objectPosition` | `object-position` | position |
| `overflow` | `overflow` | `visible` · `hidden` · `auto` · `clip` |
| `position` | `position` | `static` · `relative` · `sticky` · `absolute` |
| `top` | `top` | length (auto, negative) |
| `right` | `right` | length (auto, negative) |
| `bottom` | `bottom` | length (auto, negative) |
| `left` | `left` | length (auto, negative) |
| `zIndex` | `z-index` | integer (-10–100) |
| `rotate` | `rotate` | number (-360–360) |
| `mixBlendMode` | `mix-blend-mode` | `normal` · `multiply` · `screen` · `overlay` · `luminosity` |
| `grayscale` | — | number (0–100) |
| `sepia` | — | number (0–100) |
| `columnCount` | `column-count` | integer (1–4) |

<!-- generated:styles:end -->

`backgroundPattern` draws a built-in, CSS-only texture (`dots`, `grid`, `lines`, `diagonal`, `noise`). It is drawn in neutral grey at low opacity, so it works on light and dark backgrounds.
