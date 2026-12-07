import * as f from '../../src/admin/lib/fields';
import { dropPosition } from '../../src/admin/lib/drop';
import { buildPrompt } from '../../src/admin/lib/aiPrompt';
import styles from '../../schema/styles.json';
import { registry, sample } from './helpers';

describe( 'fields', () => {
	test( 'slugId produces valid, unique placeholder ids', () => {
		const taken = new Set( [ 'main_title' ] );
		expect( f.slugId( 'Main Title', taken ) ).toBe( 'main_title_2' );
		expect( f.slugId( '2024 Results!', new Set() ) ).toBe(
			'field_2024_results'
		);
		expect( f.slugId( 'शीर्षक', new Set() ) ).toMatch(
			/^[a-z][a-z0-9_]*$/
		);
		expect( f.slugId( 'Café crème', new Set() ) ).toBe( 'cafe_creme' );
	} );

	test( 'bindOptions respects accepted types and repeater scope', () => {
		const d = sample();
		const heading = registry.elements.heading;
		const top = f
			.bindOptions( d, heading, 'text', null )
			.map( ( o ) => o.ref );
		expect( top ).toEqual( [ 'title', 'byline' ] );
		const scoped = f
			.bindOptions( d, heading, 'text', 'chapters' )
			.map( ( o ) => o.ref );
		expect( scoped ).toEqual( [ 'title', 'byline', 'chapters.heading' ] );
		expect( f.bindOptions( d, heading, 'level', null ) ).toEqual( [] );
		expect(
			f
				.bindOptions( d, registry.elements.image, 'image', 'chapters' )
				.map( ( o ) => o.ref )
		).toEqual( [ 'hero', 'chapters.photo' ] );
	} );

	test( 'emptyValue and isEmpty agree for every placeholder type', () => {
		for ( const type of Object.keys( registry.placeholderTypes ) ) {
			expect( f.isEmpty( f.emptyValue( type ) ) ).toBe( true );
		}
		expect( f.isEmpty( '<p> </p>' ) ).toBe( true );
		expect( f.isEmpty( '<p>x</p>' ) ).toBe( false );
		expect( f.isEmpty( { text: 'q', cite: '' } ) ).toBe( false );
		expect( f.isEmpty( { kind: 'bar', items: [ { label: 'a' } ] } ) ).toBe(
			false
		);
		expect( f.isEmpty( { url: 'https://x/y.jpg' } ) ).toBe( false );
		expect( f.isEmpty( 0 ) ).toBe( false );
	} );

	test( 'usedRefs collects bound placeholders and repeater sources', () => {
		const used = f.usedRefs( sample() );
		expect( [ ...used ].sort() ).toEqual( [ 'chapters' ] );
	} );

	test( 'repeaterFields', () => {
		const [ , , , chapters ] = sample().placeholders;
		expect( f.repeaterFields( chapters ) ).toHaveLength( 2 );
		expect( f.repeaterFields( sample().placeholders[ 0 ] ) ).toEqual( [] );
	} );
} );

describe( 'dropPosition', () => {
	test( 'middle of a container is inside, edges are before/after', () => {
		expect( dropPosition( true, 0.5 ) ).toBe( 'inside' );
		expect( dropPosition( true, 0.1 ) ).toBe( 'before' );
		expect( dropPosition( true, 0.9 ) ).toBe( 'after' );
		expect( dropPosition( false, 0.4 ) ).toBe( 'before' );
		expect( dropPosition( false, 0.6 ) ).toBe( 'after' );
	} );
} );

describe( 'buildPrompt', () => {
	test( 'includes the brief and the full element catalogue', () => {
		const prompt = buildPrompt(
			{ type: 'Election explainer', language: 'Hindi' },
			registry,
			styles
		);
		expect( prompt ).toContain( 'Election explainer' );
		expect( prompt ).toContain( 'Hindi' );
		for ( const type of Object.keys( registry.elements ) ) {
			expect( prompt ).toContain( `- ${ type }` );
		}
		expect( prompt ).toContain( 'advercio-template-package' );
		expect( prompt ).not.toMatch( /api[_ -]?key\s*[:=]/i );
	} );
} );

describe( 'reportText', () => {
	test( 'lists errors then warnings with paths', () => {
		const { reportText } = require( '../../src/admin/lib/report' );
		expect(
			reportText( {
				status: 'error',
				errors: [
					{ path: '$.id', message: 'Template id is required.' },
				],
				warnings: [ { path: '$.category', message: 'Unknown.' } ],
				passed: [ 'Schema version supported' ],
			} )
		).toBe(
			'Validation status: ERROR\nERROR $.id: Template id is required.\nWARNING $.category: Unknown.'
		);
		expect( reportText( null ) ).toBe( '' );
	} );
} );
