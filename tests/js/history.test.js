import * as h from '../../src/admin/lib/history';

describe( 'history', () => {
	test( 'push, undo, redo', () => {
		let s = h.init( 1 );
		s = h.push( s, 2, null, 0 );
		s = h.push( s, 3, null, 10 );
		expect( s.past ).toEqual( [ 1, 2 ] );
		s = h.undo( s );
		expect( s.present ).toBe( 2 );
		expect( s.future ).toEqual( [ 3 ] );
		s = h.redo( s );
		expect( s.present ).toBe( 3 );
		expect( h.redo( s ) ).toBe( s );
		expect( h.undo( h.init( 1 ) ).present ).toBe( 1 );
	} );

	test( 'a new edit clears the redo stack', () => {
		let s = h.push( h.push( h.init( 1 ), 2, null, 0 ), 3, null, 0 );
		s = h.undo( s );
		s = h.push( s, 9, null, 0 );
		expect( s.future ).toEqual( [] );
		expect( s.past ).toEqual( [ 1, 2 ] );
	} );

	test( 'same key within the window coalesces into one step', () => {
		let s = h.init( 'a' );
		s = h.push( s, 'ab', 'field', 1000 );
		s = h.push( s, 'abc', 'field', 1000 + h.COALESCE_MS - 1 );
		expect( s.past ).toEqual( [ 'a' ] );
		s = h.push( s, 'abcd', 'field', 1000 + 3 * h.COALESCE_MS );
		expect( s.past ).toEqual( [ 'a', 'abc' ] );
		s = h.push( s, 'x', 'other', 1000 + 3 * h.COALESCE_MS );
		expect( s.past ).toHaveLength( 3 );
		// Undo breaks coalescing.
		s = h.undo( s );
		s = h.push( s, 'y', 'other', 1000 + 3 * h.COALESCE_MS );
		expect( s.past ).toHaveLength( 3 );
	} );

	test( 'identical present is a no-op; replace makes no step', () => {
		const s = h.init( 5 );
		expect( h.push( s, 5 ) ).toBe( s );
		const r = h.replace( h.push( s, 6, null, 0 ), 7 );
		expect( r.present ).toBe( 7 );
		expect( r.past ).toEqual( [ 5 ] );
	} );

	test( 'history is capped at LIMIT steps', () => {
		let s = h.init( 0 );
		for ( let i = 1; i <= h.LIMIT + 25; i++ ) {
			s = h.push( s, i, null, i );
		}
		expect( s.past ).toHaveLength( h.LIMIT );
		expect( s.past[ 0 ] ).toBe( 25 );
	} );
} );
