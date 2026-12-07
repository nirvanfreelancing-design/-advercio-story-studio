import * as tree from '../../src/admin/lib/tree';
import { registry, sample, doc } from './helpers';

const order = ( d ) => {
	const out = [];
	tree.walk( d.sections, ( n ) => {
		out.push( n.id );
	} );
	return out;
};

describe( 'tree', () => {
	test( 'newId matches the node id pattern and is unique', () => {
		const seen = new Set();
		for ( let i = 0; i < 500; i++ ) {
			const id = tree.newId( 'hea' );
			expect( id ).toMatch( /^[A-Za-z0-9_-]{1,64}$/ );
			seen.add( id );
		}
		expect( seen.size ).toBe( 500 );
	} );

	test( 'find locates nodes with parent, index and ancestors', () => {
		const loc = tree.find( sample().sections, 'p2' );
		expect( loc.parent.id ).toBe( 'c1' );
		expect( loc.index ).toBe( 1 );
		expect( loc.ancestors.map( ( a ) => a.id ) ).toEqual( [ 's1', 'c1' ] );
		expect( tree.find( sample().sections, 'nope' ) ).toBeNull();
	} );

	test( 'update is immutable and keeps untouched branches', () => {
		const before = sample();
		const after = tree.update( before, 'p1', ( n ) => ( {
			...n,
			props: { text: 'x' },
		} ) );
		expect(
			before.sections[ 0 ].children[ 1 ].children[ 0 ].props
		).toEqual( {} );
		expect(
			after.sections[ 0 ].children[ 1 ].children[ 0 ].props.text
		).toBe( 'x' );
		// Untouched section keeps identity.
		expect( after.sections[ 1 ] ).toBe( before.sections[ 1 ] );
	} );

	test( 'remove deletes a subtree', () => {
		const after = tree.remove( sample(), 'c1' );
		expect( order( after ) ).toEqual( [ 's1', 'h1', 's2', 'rep', 'h2' ] );
	} );

	test( 'canContain enforces section and container rules', () => {
		expect( tree.canContain( registry, null, 'section' ) ).toBe( true );
		expect( tree.canContain( registry, null, 'heading' ) ).toBe( false );
		expect( tree.canContain( registry, 'section', 'heading' ) ).toBe(
			true
		);
		expect( tree.canContain( registry, 'section', 'section' ) ).toBe(
			false
		);
		expect( tree.canContain( registry, 'heading', 'paragraph' ) ).toBe(
			false
		);
	} );

	test( 'insert before / after / inside and top level', () => {
		const node = { id: 'x', type: 'paragraph', props: {} };
		expect(
			order( tree.insert( sample(), registry, node, 'p1', 'before' ) )
		).toContain( 'x' );
		const inside = tree.insert( sample(), registry, node, 'c1', 'inside' );
		expect( tree.find( inside.sections, 'x' ).parent.id ).toBe( 'c1' );
		expect( tree.find( inside.sections, 'x' ).index ).toBe( 2 );
		const after = tree.insert( sample(), registry, node, 'h1', 'after' );
		expect( tree.find( after.sections, 'x' ).index ).toBe( 1 );
		// Not allowed: paragraph at top level or inside a heading.
		expect( tree.insert( sample(), registry, node, null, 'after' ) ).toBe(
			null
		);
		expect( tree.insert( sample(), registry, node, 'h1', 'inside' ) ).toBe(
			null
		);
		// Section only at top level.
		const sec = { id: 's3', type: 'section', props: {} };
		expect(
			tree.insert( sample(), registry, sec, null, 'after' ).sections
		).toHaveLength( 3 );
		expect( tree.insert( sample(), registry, sec, 'p1', 'after' ) ).toBe(
			null
		);
		expect(
			order(
				tree.insert( sample(), registry, sec, 's1', 'after' )
			).slice( 0, 7 )
		).toEqual( [ 's1', 'h1', 'c1', 'p1', 'p2', 's3', 's2' ] );
	} );

	test( 'move relocates and refuses cycles', () => {
		const moved = tree.move( sample(), registry, 'h1', 'p2', 'after' );
		expect( tree.find( moved.sections, 'h1' ).parent.id ).toBe( 'c1' );
		expect( order( moved ).filter( ( i ) => i === 'h1' ) ).toHaveLength(
			1
		);
		expect( tree.move( sample(), registry, 'c1', 'p1', 'inside' ) ).toBe(
			null
		);
		expect( tree.move( sample(), registry, 'c1', 'c1', 'after' ) ).toBe(
			null
		);
		expect(
			tree.move( sample(), registry, 'missing', 'p1', 'after' )
		).toBe( null );
	} );

	test( 'nudge swaps siblings and clamps at edges', () => {
		const d = tree.nudge( sample(), 'p2', -1 );
		expect(
			d.sections[ 0 ].children[ 1 ].children.map( ( n ) => n.id )
		).toEqual( [ 'p2', 'p1' ] );
		expect( tree.nudge( sample(), 'p1', -1 ) ).toEqual( sample() );
		const top = tree.nudge( sample(), 's2', -1 );
		expect( top.sections.map( ( s ) => s.id ) ).toEqual( [ 's2', 's1' ] );
	} );

	test( 'duplicate deep-copies with fresh unique ids', () => {
		const before = sample();
		const r = tree.duplicate( before, registry, 'c1' );
		const all = order( r.doc );
		expect( new Set( all ).size ).toBe( all.length );
		const copy = tree.find( r.doc.sections, r.id );
		expect( copy.index ).toBe( 2 );
		expect( copy.node.children ).toHaveLength( 2 );
		expect( copy.node.children[ 0 ].id ).not.toBe( 'p1' );
		expect( tree.duplicate( before, registry, 'nope' ) ).toBeNull();
	} );

	test( 'create applies non-empty registry defaults', () => {
		const n = tree.create( registry, 'heading', { props: { text: 'Hi' } } );
		expect( n.type ).toBe( 'heading' );
		expect( n.props.text ).toBe( 'Hi' );
		expect( n.props.level ).toBe(
			registry.elements.heading.props.level.default
		);
		expect( 'preset' in n.props ).toBe( false );
		const withKids = tree.create( registry, 'section', {
			children: [ { type: 'paragraph' } ],
		} );
		expect( withKids.children[ 0 ].type ).toBe( 'paragraph' );
		expect( withKids.children[ 0 ].id ).toMatch( /^par-/ );
	} );

	test( 'repeaterScope finds the nearest repeater source', () => {
		expect( tree.repeaterScope( sample().sections, 'h2' ) ).toBe(
			'chapters'
		);
		expect( tree.repeaterScope( sample().sections, 'p1' ) ).toBeNull();
	} );

	test( 'label prefers name, then text preview, then element label', () => {
		expect(
			tree.label( registry, { type: 'heading', name: 'Hero' } )
		).toBe( 'Hero' );
		expect(
			tree.label( registry, { type: 'heading', props: { text: ' Hi ' } } )
		).toBe( 'Heading: Hi' );
		expect( tree.label( registry, { type: 'divider', props: {} } ) ).toBe(
			registry.elements.divider.label
		);
		expect( tree.label( registry, { type: 'unknown-x' } ) ).toBe(
			'unknown-x'
		);
	} );

	test( 'every element type can be created and placed in a section', () => {
		for ( const type of Object.keys( registry.elements ) ) {
			if ( type === 'section' ) {
				continue;
			}
			const d = tree.insert(
				doc( [ { id: 's', type: 'section', props: {} } ] ),
				registry,
				tree.create( registry, type ),
				's',
				'inside'
			);
			expect( d ).not.toBeNull();
		}
	} );
} );
