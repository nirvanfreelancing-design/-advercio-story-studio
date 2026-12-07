#!/usr/bin/env node
/**
 * Validates starter templates and example packages against
 * docs/template-format/TEMPLATE_JSON_SCHEMA.json using ajv.
 *
 * Usage: node bin/validate-templates.mjs [files...]
 */
import { readFileSync, readdirSync } from 'node:fs';
import { dirname, resolve, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import Ajv2020 from 'ajv/dist/2020.js';

const root = resolve( dirname( fileURLToPath( import.meta.url ) ), '..' );
const schema = JSON.parse(
	readFileSync(
		resolve( root, 'docs/template-format/TEMPLATE_JSON_SCHEMA.json' ),
		'utf8'
	)
);
const ajv = new Ajv2020( { allErrors: true, strict: false } );
ajv.addSchema( schema );
const validatePackage = ajv.getSchema( `${ schema.$id }#/$defs/package` );
const validateTemplate = ajv.getSchema( `${ schema.$id }#/$defs/template` );
const validateAny = ajv.getSchema( schema.$id );

const list = ( dir, suffix ) =>
	readdirSync( resolve( root, dir ) )
		.filter( ( f ) => f.endsWith( suffix ) )
		.map( ( f ) => resolve( root, dir, f ) );

const files =
	process.argv.length > 2
		? process.argv.slice( 2 ).map( ( f ) => resolve( f ) )
		: [
				...list( 'templates/starter', '.json' ),
				...list( 'docs/template-format/examples', '.json' ),
		  ];

let failed = 0;
for ( const file of files ) {
	const name = relative( root, file );
	let data;
	try {
		data = JSON.parse( readFileSync( file, 'utf8' ) );
	} catch ( e ) {
		console.log( `FAIL ${ name }: invalid JSON (${ e.message })` );
		failed++;
		continue;
	}
	// Report errors from the branch matching the document's shape.
	const isPackage = data && typeof data === 'object' && 'format' in data;
	const validate = isPackage ? validatePackage : validateTemplate;
	const ok = validate( data );
	if ( ok !== validateAny( data ) ) {
		throw new Error( 'Schema branches disagree for ' + name );
	}
	if ( ok ) {
		console.log( `PASS ${ name }` );
		continue;
	}
	failed++;
	const errors = ( validate.errors ?? [] ).filter(
		( e ) => e.keyword !== 'anyOf' && e.keyword !== 'if'
	);
	console.log( `FAIL ${ name }` );
	for ( const e of errors.slice( 0, 15 ) ) {
		console.log(
			`  ${ e.instancePath || '/' } ${ e.message }${
				e.params?.additionalProperty
					? ` (${ e.params.additionalProperty })`
					: ''
			}${ e.params?.propertyName ? ` (${ e.params.propertyName })` : '' }`
		);
	}
}
console.log( `\n${ files.length - failed }/${ files.length } valid` );
process.exit( failed ? 1 : 0 );
