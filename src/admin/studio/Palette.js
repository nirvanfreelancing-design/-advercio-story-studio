/**
 * Element palette: elements, layout presets and reusable components.
 * Drag onto the canvas or the Layers panel, or click to insert next to the
 * selected element.
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { SearchControl, Button } from '@wordpress/components';

const GROUP_LABELS = {
	layout: __( 'Layout', 'advercio-story-studio' ),
	text: __( 'Text', 'advercio-story-studio' ),
	media: __( 'Media', 'advercio-story-studio' ),
	data: __( 'Data & information', 'advercio-story-studio' ),
	navigation: __( 'Navigation', 'advercio-story-studio' ),
	decoration: __( 'Decoration', 'advercio-story-studio' ),
};

const ICONS = {
	section: 'align-wide',
	container: 'screenoptions',
	columns: 'columns',
	grid: 'grid-view',
	stack: 'menu',
	spacer: 'image-flip-vertical',
	repeater: 'controls-repeat',
	'color-panel': 'art',
	heading: 'heading',
	paragraph: 'editor-paragraph',
	richtext: 'text',
	subtitle: 'editor-textcolor',
	pullquote: 'format-quote',
	caption: 'editor-help',
	'source-note': 'info-outline',
	author: 'admin-users',
	'numbered-heading': 'editor-ol',
	eyebrow: 'tag',
	image: 'format-image',
	gallery: 'format-gallery',
	'image-compare': 'image-flip-horizontal',
	video: 'video-alt3',
	audio: 'format-audio',
	map: 'location-alt',
	timeline: 'backup',
	'fact-card': 'index-card',
	'stat-card': 'chart-area',
	chart: 'chart-bar',
	'key-takeaways': 'list-view',
	'related-stories': 'excerpt-view',
	'chapter-nav': 'menu-alt',
	divider: 'minus',
	sources: 'book',
	shape: 'marker',
	'decorative-line': 'editor-insertmore',
};

export function setDrag( payload ) {
	window.advercioStoryStudioDrag = payload;
}

function Item( { icon, label, payload, onInsert, description } ) {
	return (
		<button
			type="button"
			className="ass-palette__item"
			draggable
			title={ description || label }
			onDragStart={ ( e ) => {
				setDrag( payload );
				e.dataTransfer.effectAllowed = 'copy';
				e.dataTransfer.setData( 'text/plain', label );
			} }
			onDragEnd={ () => setDrag( null ) }
			onClick={ () => onInsert( payload ) }
		>
			<span
				className={ `dashicons dashicons-${ icon || 'admin-generic' }` }
				aria-hidden="true"
			/>
			<span>{ label }</span>
		</button>
	);
}

export default function Palette( {
	registry,
	doc,
	library,
	onInsert,
	onDeleteComponent,
} ) {
	const [ q, setQ ] = useState( '' );
	const match = ( s ) => ! q || s.toLowerCase().includes( q.toLowerCase() );
	const groups = {};
	Object.entries( registry.elements.elements ).forEach( ( [ type, def ] ) => {
		if ( match( def.label + ' ' + type ) ) {
			( groups[ def.group ] = groups[ def.group ] || [] ).push( [
				type,
				def,
			] );
		}
	} );
	const presets = ( registry.elements.presets || [] ).filter( ( p ) =>
		match( p.label )
	);
	const templateComponents = ( doc.components || [] ).filter( ( c ) =>
		match( c.name )
	);
	const siteComponents = ( library || [] ).filter( ( c ) => match( c.name ) );
	return (
		<div className="ass-palette">
			<SearchControl
				__nextHasNoMarginBottom
				value={ q }
				onChange={ setQ }
				placeholder={ __( 'Find an element', 'advercio-story-studio' ) }
			/>
			<p className="ass-help">
				{ __(
					'Drag onto the canvas or Layers, or click to insert after the selected element.',
					'advercio-story-studio'
				) }
			</p>
			{ Object.entries( groups ).map( ( [ group, items ] ) => (
				<div key={ group } className="ass-palette__group">
					<h3>{ GROUP_LABELS[ group ] || group }</h3>
					<div className="ass-palette__grid">
						{ items.map( ( [ type, def ] ) => (
							<Item
								key={ type }
								icon={ ICONS[ type ] }
								label={ def.label }
								description={ def.description }
								payload={ { kind: 'new', type } }
								onInsert={ onInsert }
							/>
						) ) }
					</div>
				</div>
			) ) }
			{ presets.length > 0 && (
				<div className="ass-palette__group">
					<h3>{ __( 'Layout presets', 'advercio-story-studio' ) }</h3>
					<div className="ass-palette__grid">
						{ presets.map( ( p ) => (
							<Item
								key={ p.id }
								icon="layout"
								label={ p.label }
								payload={ { kind: 'preset', node: p.node } }
								onInsert={ onInsert }
							/>
						) ) }
					</div>
				</div>
			) }
			{ templateComponents.length > 0 && (
				<div className="ass-palette__group">
					<h3>
						{ __(
							'This template’s components',
							'advercio-story-studio'
						) }
					</h3>
					<div className="ass-palette__grid">
						{ templateComponents.map( ( c ) => (
							<Item
								key={ c.id }
								icon="screenoptions"
								label={ c.name }
								description={ c.description }
								payload={ { kind: 'component', node: c.node } }
								onInsert={ onInsert }
							/>
						) ) }
					</div>
				</div>
			) }
			<div className="ass-palette__group">
				<h3>{ __( 'Component library', 'advercio-story-studio' ) }</h3>
				{ siteComponents.length === 0 && (
					<p className="ass-muted ass-small">
						{ __(
							'Select an element and use “Save as reusable component” to add it here.',
							'advercio-story-studio'
						) }
					</p>
				) }
				<div className="ass-palette__grid">
					{ siteComponents.map( ( c ) => (
						<div key={ c.id } className="ass-palette__component">
							<Item
								icon="screenoptions"
								label={ c.name }
								description={ c.description }
								payload={ { kind: 'component', node: c.node } }
								onInsert={ onInsert }
							/>
							{ onDeleteComponent && (
								<Button
									icon="no-alt"
									size="small"
									label={ __(
										'Remove from library',
										'advercio-story-studio'
									) }
									onClick={ () => onDeleteComponent( c ) }
								/>
							) }
						</div>
					) ) }
				</div>
			</div>
		</div>
	);
}
