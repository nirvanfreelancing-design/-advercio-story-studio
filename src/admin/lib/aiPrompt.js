/**
 * Builds a self-contained prompt that asks any AI assistant to write an ATP
 * template package. No API key is used; the user copies the prompt.
 */

function elementCatalogue( registry ) {
	return Object.entries( registry.elements )
		.map( ( [ type, def ] ) => {
			const props = Object.entries( def.props || {} )
				.map( ( [ k, p ] ) =>
					p.options
						? `${ k }: ${ p.options.join( '|' ) }`
						: `${ k }: ${ p.type }`
				)
				.join( '; ' );
			const binds = def.bindProps
				? ' — bindable: ' +
				  Object.entries( def.bindProps )
						.map( ( [ k, v ] ) => `${ k }←${ v.join( '/' ) }` )
						.join( ', ' )
				: '';
			return `- ${ type }${ def.container ? ' (container)' : '' }: ${
				props || 'no props'
			}${ binds }`;
		} )
		.join( '\n' );
}

export function buildPrompt( brief, registry, styles ) {
	const placeholderTypes = Object.keys( registry.placeholderTypes ).join(
		', '
	);
	const styleProps = Object.entries( styles.properties )
		.map( ( [ k, p ] ) =>
			p.options
				? `${ k } (${ p.options.join( '|' ) })`
				: `${ k } (${ p.type })`
		)
		.join( ', ' );
	return `You are a senior editorial designer. Create ONE visual story template for the WordPress plugin "Advercio Story Studio".

Reply with ONLY one JSON object (no prose, no markdown fences). The plugin validates it strictly and never executes code, so do not include HTML <script>, CSS strings, JavaScript, event handlers, iframes or external fonts other than Google Fonts names in "webfonts".

## Brief
- Story type: ${ brief.type || 'documentary' }
- Category (one of documentary, historical, investigative, photo-essay, biography, visual-explainer, special-report, general): ${
		brief.category || 'documentary'
	}
- Primary language: ${
		brief.language || 'Hindi (Devanagari) with English support'
	}
- Mood / visual direction: ${
		brief.mood || 'serious, cinematic, high contrast'
	}
- Colour ideas: ${ brief.colors || "designer's choice" }
- Sections wanted: ${
		brief.sections ||
		'hero, introduction, repeatable chapters, timeline, quote, sources'
	}
- Extra notes: ${ brief.notes || 'none' }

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
      "fonts": { "heading": { "family": "\\"Playfair Display\\", Georgia, serif", "devanagari": "\\"Tiro Devanagari Hindi\\", serif", "webfonts": ["Playfair Display:wght@400;700", "Tiro Devanagari Hindi"] },
                 "body": { "family": "Georgia, serif", "devanagari": "\\"Noto Serif Devanagari\\", serif", "webfonts": ["Noto Serif Devanagari:wght@400;600"] } },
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
4. Placeholder types: ${ placeholderTypes }. Placeholder roles help automatic mapping: title, subtitle, intro, author, date, hero_image, chapters, quote, timeline, sources, conclusion, gallery.
5. Colours: hex, rgb(a), hsl(a), transparent or "token:name". Fonts in styles: "token:heading" / "token:body". Lengths: a number with px, rem, em, %, vw, vh, svh, dvh, ch or fr (e.g. "24px", "1.5rem"); "auto" where sensible. clamp(min, preferred, max) is allowed for fontSize only. Never use min(), max(), calc(), var() or url(). Template ids are lowercase letters, digits, dots, dashes or underscores (3–100 chars), e.g. "newsroom.monsoon-explainer".
6. Allowed style properties: ${ styleProps }.
7. Design mobile-first readability: override fontSize, padding and gridTemplateColumns for "mobile". Keep body text ≥ 16px on mobile.
8. Hindi/Devanagari: never use letterSpacing on Devanagari text, use line heights ≥ 1.7 for body, and provide a "devanagari" font stack for each font token.
9. Use "effect" props (fade-in, slide-up, zoom-in, parallax) sparingly; they respect reduced-motion automatically.
10. Images in a template are placeholders; do not invent image URLs.

## Elements
${ elementCatalogue( registry ) }

Return the JSON object now.`;
}
