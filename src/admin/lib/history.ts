/**
 * Undo/redo history. Consecutive edits with the same coalesce key (e.g.
 * typing in one field) within a short window merge into one step.
 */
export interface History< T > {
	past: T[];
	present: T;
	future: T[];
	lastKey: string | null;
	lastAt: number;
}

export const LIMIT = 100;
export const COALESCE_MS = 800;

export function init< T >( present: T ): History< T > {
	return { past: [], present, future: [], lastKey: null, lastAt: 0 };
}

export function push< T >(
	h: History< T >,
	next: T,
	key: string | null = null,
	now = Date.now()
): History< T > {
	if ( next === h.present ) {
		return h;
	}
	const merge =
		key !== null && key === h.lastKey && now - h.lastAt < COALESCE_MS;
	const past = merge ? h.past : [ ...h.past, h.present ].slice( -LIMIT );
	return { past, present: next, future: [], lastKey: key, lastAt: now };
}

/** Replace the present without creating a history step (e.g. after server save). */
export function replace< T >( h: History< T >, next: T ): History< T > {
	return { ...h, present: next };
}

export function undo< T >( h: History< T > ): History< T > {
	if ( ! h.past.length ) {
		return h;
	}
	const previous = h.past[ h.past.length - 1 ];
	return {
		past: h.past.slice( 0, -1 ),
		present: previous,
		future: [ h.present, ...h.future ],
		lastKey: null,
		lastAt: 0,
	};
}

export function redo< T >( h: History< T > ): History< T > {
	if ( ! h.future.length ) {
		return h;
	}
	const [ next, ...rest ] = h.future;
	return {
		past: [ ...h.past, h.present ],
		present: next,
		future: rest,
		lastKey: null,
		lastAt: 0,
	};
}
