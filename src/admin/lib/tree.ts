/**
 * Pure, immutable operations on the template node tree.
 */
import type { ElementDef, Registry, TemplateDoc, TemplateNode } from './types';

export type Position = 'before' | 'after' | 'inside';

export interface Located {
	node: TemplateNode;
	parent: TemplateNode | null;
	index: number;
	/** Ancestor chain from the section down to the parent. */
	ancestors: TemplateNode[];
}

let counter = 0;

/** A new node id that matches /^[A-Za-z0-9_-]{1,64}$/. */
export function newId( prefix = 'n' ): string {
	counter = ( counter + 1 ) % 1679616;
	const rand = Math.random().toString( 36 ).slice( 2, 7 );
	return `${ prefix }-${ Date.now()
		.toString( 36 )
		.slice( -4 ) }${ counter.toString( 36 ) }${ rand }`.slice( 0, 64 );
}

/** Depth-first walk over every node. Return false from the visitor to stop. */
export function walk(
	nodes: TemplateNode[],
	visit: (
		node: TemplateNode,
		parent: TemplateNode | null,
		ancestors: TemplateNode[]
	) => boolean | void,
	parent: TemplateNode | null = null,
	ancestors: TemplateNode[] = []
): boolean {
	for ( const node of nodes ) {
		if ( visit( node, parent, ancestors ) === false ) {
			return false;
		}
		if ( node.children?.length ) {
			if (
				! walk( node.children, visit, node, [ ...ancestors, node ] )
			) {
				return false;
			}
		}
	}
	return true;
}

export function find( sections: TemplateNode[], id: string ): Located | null {
	let found: Located | null = null;
	walk( sections, ( node, parent, ancestors ) => {
		if ( node.id === id ) {
			const list = parent ? parent.children ?? [] : sections;
			found = { node, parent, index: list.indexOf( node ), ancestors };
			return false;
		}
		return true;
	} );
	return found;
}

/** All ids, for collision checks. */
export function ids( sections: TemplateNode[] ): Set< string > {
	const out = new Set< string >();
	walk( sections, ( n ) => {
		out.add( n.id );
	} );
	return out;
}

/**
 * Map over a node list, replacing the node with the given id. Branches that
 * do not contain the id keep their identity (cheap memoised re-renders).
 */
function mapTree(
	nodes: TemplateNode[],
	id: string,
	fn: ( node: TemplateNode ) => TemplateNode | null
): TemplateNode[] {
	let changed = false;
	const out: TemplateNode[] = [];
	for ( const node of nodes ) {
		if ( node.id === id ) {
			changed = true;
			const next = fn( node );
			if ( next ) {
				out.push( next );
			}
			continue;
		}
		if ( node.children?.length ) {
			const children = mapTree( node.children, id, fn );
			if ( children !== node.children ) {
				changed = true;
				out.push( { ...node, children } );
				continue;
			}
		}
		out.push( node );
	}
	return changed ? out : nodes;
}

export function update(
	doc: TemplateDoc,
	id: string,
	fn: ( node: TemplateNode ) => TemplateNode
): TemplateDoc {
	return { ...doc, sections: mapTree( doc.sections, id, fn ) };
}

export function remove( doc: TemplateDoc, id: string ): TemplateDoc {
	return { ...doc, sections: mapTree( doc.sections, id, () => null ) };
}

/** Whether a node type may be placed inside a parent (null = top level). */
export function canContain(
	registry: Registry,
	parentType: string | null,
	childType: string
): boolean {
	if ( parentType === null ) {
		return childType === 'section';
	}
	const parent: ElementDef | undefined = registry.elements[ parentType ];
	if ( ! parent?.container ) {
		return false;
	}
	if ( childType === 'section' ) {
		return false;
	}
	return (
		parent.children === 'any' ||
		parent.children === 'any-except-section' ||
		! parent.children
	);
}

function insertInto(
	nodes: TemplateNode[],
	targetId: string,
	position: Position,
	node: TemplateNode
): { nodes: TemplateNode[]; done: boolean } {
	const out: TemplateNode[] = [];
	let done = false;
	for ( const n of nodes ) {
		if ( ! done && n.id === targetId ) {
			done = true;
			if ( position === 'before' ) {
				out.push( node, n );
			} else if ( position === 'after' ) {
				out.push( n, node );
			} else {
				out.push( {
					...n,
					children: [ ...( n.children ?? [] ), node ],
				} );
			}
			continue;
		}
		if ( ! done && n.children?.length ) {
			const r = insertInto( n.children, targetId, position, node );
			done = r.done;
			out.push( r.done ? { ...n, children: r.nodes } : n );
		} else {
			out.push( n );
		}
	}
	return { nodes: out, done };
}

/**
 * Insert a node relative to a target. Returns null if the placement is not
 * allowed (e.g. a section inside a container).
 */
export function insert(
	doc: TemplateDoc,
	registry: Registry,
	node: TemplateNode,
	targetId: string | null,
	position: Position
): TemplateDoc | null {
	if ( targetId === null ) {
		if ( ! canContain( registry, null, node.type ) ) {
			return null;
		}
		return { ...doc, sections: [ ...doc.sections, node ] };
	}
	const target = find( doc.sections, targetId );
	if ( ! target ) {
		return null;
	}
	const parentType =
		position === 'inside' ? target.node.type : target.parent?.type ?? null;
	if ( ! canContain( registry, parentType, node.type ) ) {
		return null;
	}
	const r = insertInto( doc.sections, targetId, position, node );
	return r.done ? { ...doc, sections: r.nodes } : null;
}

/** Move a node. Refuses to move a node into its own subtree. */
export function move(
	doc: TemplateDoc,
	registry: Registry,
	id: string,
	targetId: string,
	position: Position
): TemplateDoc | null {
	if ( id === targetId ) {
		return null;
	}
	const source = find( doc.sections, id );
	if ( ! source ) {
		return null;
	}
	let inside = false;
	walk( source.node.children ?? [], ( n ) => {
		if ( n.id === targetId ) {
			inside = true;
			return false;
		}
		return true;
	} );
	if ( inside ) {
		return null;
	}
	return insert(
		remove( doc, id ),
		registry,
		source.node,
		targetId,
		position
	);
}

/** Move a node one step up or down among its siblings. */
export function nudge(
	doc: TemplateDoc,
	id: string,
	delta: -1 | 1
): TemplateDoc {
	const loc = find( doc.sections, id );
	if ( ! loc ) {
		return doc;
	}
	const list = loc.parent
		? [ ...( loc.parent.children ?? [] ) ]
		: [ ...doc.sections ];
	const to = loc.index + delta;
	if ( to < 0 || to >= list.length ) {
		return doc;
	}
	[ list[ loc.index ], list[ to ] ] = [ list[ to ], list[ loc.index ] ];
	if ( ! loc.parent ) {
		return { ...doc, sections: list };
	}
	return update( doc, loc.parent.id, ( p ) => ( { ...p, children: list } ) );
}

/** Deep copy with fresh ids (for duplicate / paste / component insert). */
export function cloneWithNewIds(
	node: TemplateNode,
	taken: Set< string > = new Set()
): TemplateNode {
	let id = newId( node.type.slice( 0, 3 ) );
	while ( taken.has( id ) ) {
		id = newId( node.type.slice( 0, 3 ) );
	}
	taken.add( id );
	const copy: TemplateNode = JSON.parse( JSON.stringify( node ) );
	copy.id = id;
	copy.children = ( node.children ?? [] ).map( ( c ) =>
		cloneWithNewIds( c, taken )
	);
	if ( ! copy.children.length ) {
		delete copy.children;
	}
	return copy;
}

export function duplicate(
	doc: TemplateDoc,
	registry: Registry,
	id: string
): { doc: TemplateDoc; id: string } | null {
	const loc = find( doc.sections, id );
	if ( ! loc ) {
		return null;
	}
	const copy = cloneWithNewIds( loc.node, ids( doc.sections ) );
	if ( copy.name ) {
		copy.name = `${ copy.name } copy`;
	}
	const next = insert( doc, registry, copy, id, 'after' );
	return next ? { doc: next, id: copy.id } : null;
}

/** A new node of a type with registry defaults (only non-empty defaults are stored). */
export function create(
	registry: Registry,
	type: string,
	partial: Partial< TemplateNode > = {}
): TemplateNode {
	const def = registry.elements[ type ];
	const props: Record< string, unknown > = {};
	for ( const [ key, p ] of Object.entries( def?.props ?? {} ) ) {
		if (
			p.default !== undefined &&
			p.default !== null &&
			p.default !== ''
		) {
			props[ key ] = p.default;
		}
	}
	const node: TemplateNode = {
		id: newId( type.slice( 0, 3 ) ),
		type,
		props: { ...props, ...( partial.props ?? {} ) },
	};
	if ( partial.style ) {
		node.style = JSON.parse( JSON.stringify( partial.style ) );
	}
	if ( partial.name ) {
		node.name = partial.name;
	}
	if ( partial.children ) {
		node.children = partial.children.map( ( c ) =>
			create( registry, c.type, c )
		);
	}
	return node;
}

/** The repeater source in scope for a node (nearest repeater ancestor or itself). */
export function repeaterScope(
	sections: TemplateNode[],
	id: string
): string | null {
	const loc = find( sections, id );
	if ( ! loc ) {
		return null;
	}
	const chain = [ ...loc.ancestors ].reverse();
	for ( const a of chain ) {
		if (
			a.type === 'repeater' &&
			typeof a.props?.source === 'string' &&
			a.props.source
		) {
			return a.props.source as string;
		}
	}
	return null;
}

/** Human label for a node. */
export function label( registry: Registry, node: TemplateNode ): string {
	if ( node.name ) {
		return node.name;
	}
	const base = registry.elements[ node.type ]?.label ?? node.type;
	const text = node.props?.text;
	if ( typeof text === 'string' && text.trim() ) {
		return `${ base }: ${ text.trim().slice( 0, 28 ) }`;
	}
	return base;
}
