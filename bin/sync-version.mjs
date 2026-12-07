#!/usr/bin/env node
/**
 * Keeps the plugin version identical everywhere it appears.
 *
 *   node bin/sync-version.mjs            check that all versions agree
 *   node bin/sync-version.mjs 0.2.0      set the version everywhere
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve( dirname( fileURLToPath( import.meta.url ) ), '..' );
const SEMVER = /^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/;

/** [file, pattern with one capture group for the version]. */
const LOCATIONS = [
	[ 'advercio-story-studio.php', /^( \* Version:\s+)(\S+)$/m ],
	[
		'advercio-story-studio.php',
		/(define\( 'ADVERCIO_SS_VERSION', ')([^']+)(' \);)/,
	],
	[ 'package.json', /^(\s*"version": ")([^"]+)(",)$/m ],
	[ 'readme.txt', /^(Stable tag:\s+)(\S+)$/m ],
	[
		'tests/phpstan-bootstrap.php',
		/(define\( 'ADVERCIO_SS_VERSION', ')([^']+)(' \);)/,
	],
];

const read = ( f ) => readFileSync( resolve( root, f ), 'utf8' );
const found = LOCATIONS.map( ( [ file, re ] ) => {
	const m = read( file ).match( re );
	if ( ! m ) {
		console.error( `Version not found in ${ file } (${ re })` );
		process.exit( 1 );
	}
	return { file, version: m[ 2 ] };
} );

const target = process.argv[ 2 ];
if ( ! target ) {
	const versions = new Set( found.map( ( f ) => f.version ) );
	for ( const f of found ) {
		console.log( `${ f.version.padEnd( 12 ) } ${ f.file }` );
	}
	if ( versions.size !== 1 ) {
		console.error(
			'Versions differ. Run: node bin/sync-version.mjs <version>'
		);
		process.exit( 1 );
	}
	console.log( 'All versions agree.' );
	process.exit( 0 );
}

if ( ! SEMVER.test( target ) ) {
	console.error(
		`"${ target }" is not a semantic version (MAJOR.MINOR.PATCH).`
	);
	process.exit( 1 );
}
for ( const [ file, re ] of LOCATIONS ) {
	const text = read( file );
	writeFileSync(
		resolve( root, file ),
		text.replace( re, ( _m, a, _v, b = '' ) => `${ a }${ target }${ b }` )
	);
}
console.log(
	`Version set to ${ target }. Add a CHANGELOG.md entry before releasing.`
);
