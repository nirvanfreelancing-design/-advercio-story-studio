#!/usr/bin/env node
/**
 * Builds the installable release ZIP: dist/advercio-story-studio-<version>.zip
 *
 * The ZIP contains one top-level folder "advercio-story-studio/" with the
 * runtime files only: compiled admin assets, production Composer dependencies
 * (Plugin Update Checker) and no sources, tests or development tooling.
 *
 *   node bin/package.mjs [--skip-build]
 *
 * Nothing is uploaded or published; the ZIP is written locally.
 */
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import {
	cpSync,
	existsSync,
	mkdirSync,
	readFileSync,
	rmSync,
	writeFileSync,
} from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve( dirname( fileURLToPath( import.meta.url ) ), '..' );
const slug = 'advercio-story-studio';
const dist = join( root, 'dist' );
const stage = join( dist, slug );
const run = ( cmd, args, cwd = root ) =>
	execFileSync( cmd, args, { cwd, stdio: 'inherit' } );

// 1. Versions must agree.
run( 'node', [ 'bin/sync-version.mjs' ] );
const version = readFileSync( join( root, `${ slug }.php` ), 'utf8' ).match(
	/^ \* Version:\s+(\S+)$/m
)[ 1 ];

// 2. Generated files must be current, and the admin must be built.
run( 'node', [ 'bin/build-schema.mjs', '--check' ] );
run( 'node', [ 'bin/build-docs.mjs', '--check' ] );
if ( ! process.argv.includes( '--skip-build' ) ) {
	run( 'npx', [ 'wp-scripts', 'build' ] );
}
if ( ! existsSync( join( root, 'build/admin.js' ) ) ) {
	console.error( 'build/admin.js is missing. Run npm run build.' );
	process.exit( 1 );
}

// 3. Stage runtime files.
rmSync( stage, { recursive: true, force: true } );
mkdirSync( stage, { recursive: true } );
const INCLUDE = [
	`${ slug }.php`,
	'uninstall.php',
	'readme.txt',
	'LICENSE',
	'CHANGELOG.md',
	'includes',
	'schema',
	'templates',
	'frontend',
	'assets',
	'build',
	'languages',
	'docs/template-format',
	'composer.json',
	'composer.lock',
];
for ( const item of INCLUDE ) {
	const from = join( root, item );
	if ( existsSync( from ) ) {
		cpSync( from, join( stage, item ), { recursive: true } );
	} else if ( ! [ 'languages', 'LICENSE' ].includes( item ) ) {
		console.error( `Missing ${ item }` );
		process.exit( 1 );
	}
}

// 4. Production dependencies only: copy the non-dev packages listed in
//    vendor/composer/installed.json (without VCS metadata), then regenerate
//    the autoloader without dev packages. No download is needed.
const installed = JSON.parse(
	readFileSync( join( root, 'vendor/composer/installed.json' ), 'utf8' )
);
const devNames = new Set( installed[ 'dev-package-names' ] ?? [] );
const lockedProd = JSON.parse(
	readFileSync( join( root, 'composer.lock' ), 'utf8' )
).packages;
for ( const pkg of lockedProd ) {
	const local = installed.packages.find( ( p ) => p.name === pkg.name );
	if ( ! local || devNames.has( pkg.name ) ) {
		console.error(
			`${ pkg.name } is not installed in vendor/. Run composer install.`
		);
		process.exit( 1 );
	}
	if ( local.version !== pkg.version ) {
		console.error(
			`${ pkg.name } ${ local.version } is installed but ${ pkg.version } is locked. Run composer install.`
		);
		process.exit( 1 );
	}
	cpSync(
		join( root, 'vendor', pkg.name ),
		join( stage, 'vendor', pkg.name ),
		{
			recursive: true,
			filter: ( src ) =>
				! /(^|[\\/])\.git(hub|attributes|ignore|modules)?([\\/]|$)/.test(
					src.slice( root.length )
				),
		}
	);
}
run(
	'composer',
	[
		'dump-autoload',
		'--no-dev',
		'--classmap-authoritative',
		'--no-interaction',
		'--no-scripts',
	],
	stage
);
rmSync( join( stage, 'composer.json' ) );
rmSync( join( stage, 'composer.lock' ) );

// 5. Safety checks on the staged tree.
const listing = execFileSync( 'find', [ '.', '-type', 'f' ], {
	cwd: stage,
	encoding: 'utf8',
} );
const FORBIDDEN = [
	/(^|\/)node_modules\//,
	/^\.\/src\//,
	/^\.\/tests\//,
	/^\.\/vendor\/(phpunit|squizlabs|phpstan|wp-coding-standards|dealerdirect|szepeviktor)\//,
	/(^|\/)\.env/,
	/(^|\/)auth\.json$/,
	/(^|\/)\.git\//,
	/\.map$/,
];
const bad = listing
	.split( '\n' )
	.filter( ( f ) => FORBIDDEN.some( ( re ) => re.test( f ) ) );
if ( bad.length ) {
	console.error(
		'Refusing to package development or secret files:\n' + bad.join( '\n' )
	);
	process.exit( 1 );
}
for ( const required of [
	`./${ slug }.php`,
	'./vendor/autoload.php',
	'./vendor/yahnis-elsts/plugin-update-checker/plugin-update-checker.php',
	'./build/admin.js',
	'./build/admin.asset.php',
] ) {
	if ( ! listing.includes( required + '\n' ) ) {
		console.error( `Package is missing ${ required }` );
		process.exit( 1 );
	}
}

// 6. Zip (the name matches the update checker's release-asset pattern).
const zipName = `${ slug }-${ version }.zip`;
const zipPath = join( dist, zipName );
rmSync( zipPath, { force: true } );
run( 'zip', [ '-rqX', zipName, slug ], dist );
const sha = createHash( 'sha256' )
	.update( readFileSync( zipPath ) )
	.digest( 'hex' );
writeFileSync( `${ zipPath }.sha256`, `${ sha }  ${ zipName }\n` );
rmSync( stage, { recursive: true, force: true } );

const files = listing.trim().split( '\n' ).length;
console.log(
	`\nCreated dist/${ zipName } (${ files } files)\nSHA-256 ${ sha }`
);
