#!/usr/bin/env node
/**
 * Generates docs/template-format/TEMPLATE_JSON_SCHEMA.json from the shared
 * registry (schema/elements.json + schema/styles.json) so the published
 * schema never drifts from what the plugin accepts.
 *
 * The JSON Schema is an authoring aid. The plugin's PHP validator remains
 * authoritative: it additionally checks style values, binding types,
 * placeholder references, asset paths and HTML safety.
 *
 * Usage: node bin/build-schema.mjs [--check]
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve( dirname( fileURLToPath( import.meta.url ) ), '..' );
const read = ( p ) => JSON.parse( readFileSync( resolve( root, p ), 'utf8' ) );
const registry = read( 'schema/elements.json' );
const styles = read( 'schema/styles.json' );
const out = resolve( root, 'docs/template-format/TEMPLATE_JSON_SCHEMA.json' );

const CATEGORIES = [
	'documentary',
	'historical',
	'investigative',
	'photo-essay',
	'biography',
	'visual-explainer',
	'special-report',
	'general',
];
const SEMVER =
	'^(0|[1-9]\\d*)\\.(0|[1-9]\\d*)\\.(0|[1-9]\\d*)(?:-[0-9A-Za-z.-]+)?$';
const TOKEN_NAME = '^[a-z][a-z0-9-]{0,40}$';
const breakpoints = Object.keys( registry.breakpoints );
const styleKeys = Object.keys( styles.properties );

/** JSON Schema for one element prop, from its registry definition. */
function propSchema( def ) {
	switch ( def.type ) {
		case 'string':
			return def.maxLength
				? { type: 'string', maxLength: def.maxLength }
				: { type: 'string' };
		case 'html':
			return {
				type: 'string',
				description: 'Sanitised HTML (allow-list).',
			};
		case 'integer':
		case 'number': {
			const s = { type: def.type };
			if ( def.min !== undefined ) {
				s.minimum = def.min;
			}
			if ( def.max !== undefined ) {
				s.maximum = def.max;
			}
			return s;
		}
		case 'boolean':
			return { type: 'boolean' };
		case 'enum':
			return { enum: def.options };
		case 'slug':
			return { type: 'string', pattern: '^[a-z0-9-]{0,64}$' };
		case 'url':
			return { type: 'string', description: 'http(s) URL or empty.' };
		case 'color':
		case 'length':
			return { type: 'string' };
		case 'placeholderRef':
			return {
				type: 'string',
				description: `Id of a "${ def.placeholderType }" placeholder.`,
			};
		case 'textStyleRef':
			return {
				type: 'string',
				description: 'Name of a text style in tokens.textStyles.',
			};
		case 'style':
			return {
				anyOf: [
					{ $ref: '#/$defs/responsiveStyle' },
					{ type: 'null' },
				],
			};
		case 'image':
			return {
				anyOf: [ { $ref: '#/$defs/imageValue' }, { type: 'null' } ],
			};
		case 'imageList':
			return { type: 'array', items: { $ref: '#/$defs/imageValue' } };
		case 'stringList':
			return { type: 'array', items: { type: 'string' } };
		case 'timeline':
		case 'stats':
		case 'sources':
			return { type: 'array', items: { type: 'object' } };
		case 'chart':
			return { type: 'object' };
		default:
			return {};
	}
}

function elementRule( type, def ) {
	const props = {};
	for ( const [ key, p ] of Object.entries( def.props ?? {} ) ) {
		props[ key ] = propSchema( p );
	}
	const then = {
		properties: {
			props: {
				type: 'object',
				properties: props,
				additionalProperties: false,
			},
		},
	};
	if ( ! def.container ) {
		then.properties.children = {
			type: 'array',
			maxItems: 0,
			description: `"${ type }" cannot contain other elements.`,
		};
	}
	if ( ! def.bindProps ) {
		then.properties.bind = {
			not: {},
			description: `"${ type }" cannot be bound to content.`,
		};
	} else {
		then.properties.bind = {
			anyOf: [
				{ $ref: '#/$defs/placeholderRef' },
				{
					type: 'object',
					propertyNames: { enum: Object.keys( def.bindProps ) },
					additionalProperties: { $ref: '#/$defs/placeholderRef' },
				},
			],
		};
	}
	return {
		if: { properties: { type: { const: type } }, required: [ 'type' ] },
		then,
	};
}

const styleValue = {
	anyOf: [ { type: 'string', maxLength: 300 }, { type: 'number' } ],
};
const breakpointStyle = {
	type: 'object',
	propertyNames: { enum: styleKeys },
	additionalProperties: styleValue,
};

const schema = {
	$schema: 'https://json-schema.org/draft/2020-12/schema',
	$id: 'https://github.com/nirvanfreelancing-design/-advercio-story-studio/docs/template-format/TEMPLATE_JSON_SCHEMA.json',
	title: 'Advercio Template Package (ATP) 1.0',
	description:
		'Generated from schema/elements.json and schema/styles.json by bin/build-schema.mjs — do not edit by hand. Accepts either a package wrapper {format, formatVersion, manifest, template} or a bare template document. The plugin validator is authoritative and performs further checks (style values, bindings, HTML safety).',
	'x-registryVersion': registry.registryVersion,
	anyOf: [ { $ref: '#/$defs/package' }, { $ref: '#/$defs/template' } ],
	$defs: {
		package: {
			type: 'object',
			required: [ 'format', 'template' ],
			properties: {
				format: { const: 'advercio-template-package' },
				formatVersion: { type: 'string', pattern: '^1\\.\\d+$' },
				manifest: { $ref: '#/$defs/manifest' },
				template: { $ref: '#/$defs/template' },
				documentation: { type: 'string' },
			},
			additionalProperties: false,
		},
		manifest: {
			type: 'object',
			properties: {
				packageId: { $ref: '#/$defs/templateId' },
				templateId: { $ref: '#/$defs/templateId' },
				name: { type: 'string', maxLength: 200 },
				description: { type: 'string', maxLength: 2000 },
				author: { type: 'string', maxLength: 200 },
				version: { type: 'string', pattern: SEMVER },
				schemaVersion: { const: '1.0' },
				category: { enum: CATEGORIES },
				minPluginVersion: { type: 'string', pattern: SEMVER },
				generator: { type: 'string', maxLength: 120 },
				createdAt: { type: 'string', maxLength: 40 },
				requires: {},
				license: { type: 'string' },
			},
		},
		templateId: { type: 'string', pattern: '^[a-z0-9][a-z0-9._-]{2,99}$' },
		nodeId: { type: 'string', pattern: '^[A-Za-z0-9_-]{1,64}$' },
		placeholderId: { type: 'string', pattern: '^[a-z][a-z0-9_]{0,63}$' },
		placeholderRef: {
			type: 'string',
			pattern: '^[a-z][a-z0-9_]{0,63}(\\.[a-z][a-z0-9_]{0,63})?$',
			description:
				'A placeholder id, or "repeaterId.fieldId" inside a repeatable group.',
		},
		template: {
			type: 'object',
			required: [ 'schemaVersion', 'id', 'name', 'sections' ],
			properties: {
				schemaVersion: { const: '1.0' },
				id: { $ref: '#/$defs/templateId' },
				name: { type: 'string', minLength: 1, maxLength: 200 },
				description: { type: 'string', maxLength: 2000 },
				author: { type: 'string', maxLength: 200 },
				version: { type: 'string', pattern: SEMVER },
				category: { enum: CATEGORIES },
				minPluginVersion: { type: 'string', pattern: SEMVER },
				tags: {
					type: 'array',
					maxItems: 20,
					items: { type: 'string', maxLength: 60 },
				},
				tokens: { $ref: '#/$defs/tokens' },
				settings: { $ref: '#/$defs/settings' },
				assets: { type: 'array', items: { $ref: '#/$defs/asset' } },
				placeholders: {
					type: 'array',
					items: { $ref: '#/$defs/placeholder' },
				},
				effects: {
					type: 'array',
					items: { enum: registry.effects },
					uniqueItems: true,
				},
				components: {
					type: 'array',
					items: { $ref: '#/$defs/component' },
				},
				sections: {
					type: 'array',
					items: {
						allOf: [
							{ $ref: '#/$defs/node' },
							{ properties: { type: { const: 'section' } } },
						],
					},
				},
			},
			additionalProperties: false,
		},
		tokens: {
			type: 'object',
			properties: {
				colors: {
					type: 'object',
					propertyNames: { pattern: TOKEN_NAME },
					additionalProperties: { type: 'string', maxLength: 64 },
				},
				fonts: {
					type: 'object',
					propertyNames: { pattern: TOKEN_NAME },
					additionalProperties: {
						anyOf: [
							{ type: 'string' },
							{
								type: 'object',
								required: [ 'family' ],
								properties: {
									family: { type: 'string', maxLength: 300 },
									devanagari: {
										type: 'string',
										maxLength: 300,
									},
									webfonts: {
										type: 'array',
										maxItems: 6,
										items: {
											type: 'string',
											pattern:
												'^[A-Za-z0-9 ]{2,60}(?::[0-9;,.ital@wght]{1,60})?$',
										},
									},
								},
								additionalProperties: false,
							},
						],
					},
				},
				textStyles: {
					type: 'object',
					propertyNames: { pattern: TOKEN_NAME },
					additionalProperties: {
						type: 'object',
						propertyNames: { enum: breakpoints },
						additionalProperties: {
							type: 'object',
							propertyNames: { enum: registry.textStyleKeys },
							additionalProperties: styleValue,
						},
					},
				},
			},
			additionalProperties: false,
		},
		settings: {
			type: 'object',
			properties: {
				lang: {
					type: 'string',
					pattern: '^(?:[a-z]{2,3}(?:-[A-Za-z]{2,4})?)?$',
				},
				contentWidth: { type: 'string' },
				wideWidth: { type: 'string' },
				baseFontSize: { type: 'string' },
				backgroundColor: { type: 'string' },
				textColor: { type: 'string' },
				devanagariLineHeight: {
					type: 'number',
					minimum: 1,
					maximum: 3,
				},
				allowStoryStyleOverrides: { type: 'boolean' },
				displayMode: { enum: [ 'inherit', 'content', 'canvas' ] },
			},
			additionalProperties: false,
		},
		asset: {
			type: 'object',
			required: [ 'id', 'path' ],
			properties: {
				id: {
					type: 'string',
					pattern: '^[a-zA-Z0-9][a-zA-Z0-9_-]{0,63}$',
				},
				path: {
					type: 'string',
					pattern:
						'^assets/(?:[a-zA-Z0-9_-]+/){0,3}[a-zA-Z0-9][a-zA-Z0-9._-]{0,120}\\.(?:[jJ][pP][eE]?[gG]|[pP][nN][gG]|[wW][eE][bB][pP]|[gG][iI][fF]|[aA][vV][iI][fF])$',
				},
				alt: { type: 'string', maxLength: 500 },
				attachmentId: { type: 'integer' },
				url: { type: 'string' },
			},
		},
		imageValue: {
			type: 'object',
			properties: {
				id: { type: 'integer' },
				url: { type: 'string' },
				asset: { type: 'string' },
				alt: { type: 'string' },
				caption: { type: 'string' },
				credit: { type: 'string' },
				source: { type: 'string' },
				focalX: { type: 'number', minimum: 0, maximum: 100 },
				focalY: { type: 'number', minimum: 0, maximum: 100 },
				width: { type: 'integer' },
				height: { type: 'integer' },
			},
		},
		placeholder: {
			type: 'object',
			required: [ 'id', 'type' ],
			properties: {
				id: { $ref: '#/$defs/placeholderId' },
				name: { type: 'string', maxLength: 120 },
				type: { enum: Object.keys( registry.placeholderTypes ) },
				required: { type: 'boolean' },
				editable: { type: 'boolean' },
				description: { type: 'string', maxLength: 500 },
				role: { type: 'string', pattern: '^[a-z][a-z0-9_]{0,40}$' },
				default: {},
				validation: {
					type: 'object',
					properties: {
						minLength: { type: 'integer', minimum: 0 },
						maxLength: { type: 'integer', minimum: 0 },
						minItems: { type: 'integer', minimum: 0 },
						maxItems: { type: 'integer', minimum: 0 },
					},
					additionalProperties: false,
				},
				formats: { type: 'array', items: { type: 'string' } },
				min: { type: 'integer', minimum: 0 },
				max: { type: 'integer', minimum: 0, maximum: 200 },
				fields: {
					type: 'array',
					items: {
						allOf: [
							{ $ref: '#/$defs/placeholder' },
							{
								properties: {
									type: { not: { const: 'repeater' } },
								},
							},
						],
					},
				},
			},
			additionalProperties: false,
		},
		component: {
			type: 'object',
			required: [ 'node' ],
			properties: {
				id: { $ref: '#/$defs/nodeId' },
				name: { type: 'string', maxLength: 120 },
				description: { type: 'string', maxLength: 500 },
				node: { $ref: '#/$defs/node' },
			},
			additionalProperties: false,
		},
		responsiveStyle: {
			type: 'object',
			propertyNames: { enum: breakpoints },
			additionalProperties: breakpointStyle,
		},
		node: {
			type: 'object',
			required: [ 'type' ],
			properties: {
				id: { $ref: '#/$defs/nodeId' },
				type: { enum: Object.keys( registry.elements ) },
				name: { type: 'string', maxLength: 120 },
				props: { type: 'object' },
				style: { $ref: '#/$defs/responsiveStyle' },
				bind: {},
				hidden: {
					type: 'object',
					propertyNames: { enum: breakpoints },
					additionalProperties: { type: 'boolean' },
				},
				locked: { type: 'boolean' },
				customizable: { type: 'boolean' },
				optional: { type: 'boolean' },
				children: { type: 'array', items: { $ref: '#/$defs/node' } },
			},
			additionalProperties: false,
			allOf: Object.entries( registry.elements ).map( ( [ type, def ] ) =>
				elementRule( type, def )
			),
		},
	},
};

const json = JSON.stringify( schema, null, '\t' ) + '\n';
if ( process.argv.includes( '--check' ) ) {
	const current = readFileSync( out, 'utf8' );
	if ( current !== json ) {
		console.error(
			'TEMPLATE_JSON_SCHEMA.json is out of date. Run: node bin/build-schema.mjs'
		);
		process.exit( 1 );
	}
	console.log( 'Schema is up to date.' );
} else {
	writeFileSync( out, json );
	console.log( `Wrote ${ out }` );
}
