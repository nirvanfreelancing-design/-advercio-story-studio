# Responsive Design Guide

## Breakpoints

| Device | Key | Media query | Studio preview width |
| --- | --- | --- | --- |
| Desktop | `desktop` | base styles, no query | 1280 px |
| Tablet | `tablet` | `@media (max-width: 1024px)` | 820 px |
| Mobile | `mobile` | `@media (max-width: 640px)` | 390 px |

Breakpoints are defined once in `schema/elements.json` and shared by the renderer, the Studio and the validator.

## Inheritance

Styles cascade **desktop → tablet → mobile**. Set the full design on desktop, then override only what must change:

```json
"style": {
  "desktop": { "gridTemplateColumns": "2fr 1fr", "gap": "48px", "padding": "96px 48px" },
  "tablet":  { "gap": "32px", "padding": "72px 32px" },
  "mobile":  { "gridTemplateColumns": "1fr", "padding": "48px 20px" }
}
```

On mobile this element gets `gridTemplateColumns: 1fr`, `gap: 32px` (from tablet) and `padding: 48px 20px`.

In Template Studio, switch the device at the top of the canvas. The Style panel then edits that device. Values inherited from a larger device are shown as grey placeholders, and a **reset** icon removes an override.

All CSS is scoped to the story (`#ass-s-<id> .ass-n-<node>`), so templates never affect the theme and the theme's CSS has minimal effect on the story: base styles use zero-specificity `:where()` selectors.

## Hiding per device

`"hidden": { "mobile": true }` hides a node at that breakpoint with CSS, so the content stays in the HTML. In the Studio, use **Advanced → Show on**. Typical uses: a sticky chapter navigation that is hidden on mobile, or a mobile-only simplified chart caption.

## Patterns that work

| Goal | Desktop | Mobile |
| --- | --- | --- |
| Two columns → stacked | `gridTemplateColumns: "1fr 1fr"` | `"1fr"` |
| Image left/text right → image on top | `columns` with image first | stays first when stacked |
| Text first on mobile even though the image is first on desktop | image `order: 0` | image `order: 1` |
| Hero headline scales smoothly | `fontSize: "clamp(2.5rem, 6vw, 5.5rem)"` | optionally fix to `"2.4rem"` |
| Full-screen hero | `minHeight: "100vh"` | `minHeight: "85svh"` (avoids mobile browser-bar jumps) |
| Generous desktop padding | `padding: "120px 48px"` | `padding: "56px 20px"` |
| Card wall | `grid` `repeat(3, 1fr)` | tablet `repeat(2, 1fr)`, mobile `1fr` |

## Typography on small screens

- Body text: at least `16px` (1rem) on mobile; 17–19px is comfortable for long reads.
- Reading width: keep text columns to about 60–75 characters (`contentWidth` 680–760px).
- Devanagari text needs about 10–15 % more line height than Latin text. The template's `devanagariLineHeight` (default 1.85) is applied to Devanagari body text automatically.
- Avoid `letterSpacing` on Hindi text at every size.

## Images

- The renderer outputs `srcset`/`sizes` for Media Library images, so mobile devices download smaller files.
- Use the **focal point** in the Composer so `objectFit: cover` crops keep the subject in frame on narrow screens. It is stored as `focalX`/`focalY` percentages (0–100) and output as `object-position`.
- Full-bleed images (`fullBleed: true`) span the viewport on every device. Use ratio `16/9` or `21/9` on desktop and consider `4/3` on mobile via a separate image node hidden per device, if the crop matters.

## Testing checklist

1. Preview each device in the Studio and in the Import preview.
2. Test real devices or browser responsive mode at 360 px, 768 px and 1440 px.
3. Check the story with **reduced motion** enabled: content must appear without effects.
4. Check landscape phones (short viewport): avoid `minHeight: 100vh` on content-heavy sections.
5. Print preview: the story stylesheet includes print rules (effects off, backgrounds simplified).
