/**
 * Placeholder and binding helpers shared by the Studio and the Composer.
 */
import type { ElementDef, Placeholder, TemplateDoc } from './types';

export function slugId( name: string, taken: Set< string > ): string {
	let base = name
		.toLowerCase()
		.normalize( 'NFKD' )
		.replace( /[\u0300-\u036f]/g, '' )
		.replace( /[^a-z0-9]+/g, '_' )
		.replace( /^_+|_+$/g, '' )
		.slice( 0, 40 );
	if ( ! /^[a-z]/.test( base ) ) {
		base = `field_${ base }`.replace( /_+$/, '' );
	}
	let id = base;
	let i = 2;
	while ( taken.has( id ) ) {
		id = `${ base }_${ i++ }`;
	}
	return id;
}

export interface BindOption {
	ref: string;
	label: string;
	type: string;
}

/**
 * Placeholders that may fill a prop: top-level ones, plus fields of the
 * repeater in scope ("chapters.heading").
 */
export function bindOptions(
	doc: TemplateDoc,
	def: ElementDef | undefined,
	prop: string,
	repeater: string | null
): BindOption[] {
	const accepts = def?.bindProps?.[ prop ];
	if ( ! accepts ) {
		return [];
	}
	const out: BindOption[] = [];
	for ( const p of doc.placeholders ?? [] ) {
		if ( p.type !== 'repeater' && accepts.includes( p.type ) ) {
			out.push( { ref: p.id, label: p.name, type: p.type } );
		}
		if ( p.type === 'repeater' && p.id === repeater ) {
			for ( const f of p.fields ?? [] ) {
				if ( accepts.includes( f.type ) ) {
					out.push( {
						ref: `${ p.id }.${ f.id }`,
						label: `${ p.name } → ${ f.name }`,
						type: f.type,
					} );
				}
			}
		}
	}
	return out;
}

/** Empty value for a placeholder type, for the Composer. */
export function emptyValue( type: string ): unknown {
	switch ( type ) {
		case 'gallery':
		case 'list':
		case 'facts':
		case 'timeline':
		case 'stats':
		case 'sources':
		case 'repeater':
			return [];
		case 'quote':
			return { text: '', cite: '' };
		case 'chart':
			return { kind: 'bar', unit: '', items: [] };
		case 'image':
			return null;
		case 'number':
			return null;
		default:
			return '';
	}
}

export function isEmpty( v: unknown ): boolean {
	if ( v === null || v === undefined ) {
		return true;
	}
	if ( typeof v === 'string' ) {
		return v.replace( /<[^>]*>/g, '' ).trim() === '';
	}
	if ( Array.isArray( v ) ) {
		return v.length === 0;
	}
	if ( typeof v === 'object' ) {
		const o = v as Record< string, unknown >;
		if ( 'items' in o ) {
			return isEmpty( o.items );
		}
		if ( 'text' in o ) {
			return isEmpty( o.text );
		}
		return ! ( o.id || o.url || o.asset );
	}
	return false;
}

/** Placeholder ids referenced anywhere in the tree (for "unused" warnings). */
export function usedRefs( doc: TemplateDoc ): Set< string > {
	const used = new Set< string >();
	const visit = ( nodes: TemplateDoc[ 'sections' ] ) => {
		for ( const n of nodes ) {
			for ( const ref of Object.values( n.bind ?? {} ) ) {
				used.add( ref.split( '.' )[ 0 ] );
			}
			if (
				( n.type === 'repeater' || n.type === 'chapter-nav' ) &&
				typeof n.props?.source === 'string'
			) {
				used.add( n.props.source );
			}
			visit( n.children ?? [] );
		}
	};
	visit( doc.sections ?? [] );
	return used;
}

/** Field list for a repeater item editor. */
export function repeaterFields( p: Placeholder ): Placeholder[] {
	return p.type === 'repeater' ? p.fields ?? [] : [];
}
