/**
 * Layers tree with selection, drag-to-reorder, visibility and lock toggles.
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import { label as nodeLabel, canContain } from '../lib/tree';
import { setDrag } from './Palette';
import { dropPosition } from '../lib/drop';

function Row( { node, depth, ctx } ) {
	const {
		registry,
		selectedId,
		onSelect,
		device,
		onToggleHidden,
		onToggleLock,
		collapsed,
		setCollapsed,
		onDropOn,
		dropState,
		setDropState,
	} = ctx;
	const def = registry.elements[ node.type ];
	const hasChildren = !! node.children?.length;
	const isCollapsed = collapsed.has( node.id );
	const hidden = !! node.hidden?.[ device ];
	const indicator = dropState?.id === node.id ? dropState.position : null;
	return (
		<li className="ass-layers__node">
			<div
				className={
					'ass-layers__row' +
					( selectedId === node.id ? ' is-selected' : '' ) +
					( hidden ? ' is-hidden' : '' ) +
					( indicator ? ` is-drop-${ indicator }` : '' )
				}
				style={ { paddingInlineStart: 6 + depth * 14 } }
				draggable={ ! node.locked }
				onDragStart={ ( e ) => {
					e.stopPropagation();
					setDrag( { kind: 'move', id: node.id } );
					e.dataTransfer.effectAllowed = 'move';
					e.dataTransfer.setData( 'text/plain', node.id );
				} }
				onDragEnd={ () => {
					setDrag( null );
					setDropState( null );
				} }
				onDragOver={ ( e ) => {
					if ( ! window.advercioStoryStudioDrag ) {
						return;
					}
					e.preventDefault();
					e.stopPropagation();
					const r = e.currentTarget.getBoundingClientRect();
					const y = ( e.clientY - r.top ) / r.height;
					const position = dropPosition( !! def?.container, y );
					if (
						dropState?.id !== node.id ||
						dropState?.position !== position
					) {
						setDropState( { id: node.id, position } );
					}
				} }
				onDrop={ ( e ) => {
					e.preventDefault();
					e.stopPropagation();
					if ( dropState ) {
						onDropOn( dropState.id, dropState.position );
					}
					setDropState( null );
				} }
			>
				{ hasChildren ? (
					<button
						type="button"
						className="ass-layers__twisty"
						aria-expanded={ ! isCollapsed }
						aria-label={
							isCollapsed
								? __( 'Expand', 'advercio-story-studio' )
								: __( 'Collapse', 'advercio-story-studio' )
						}
						onClick={ () => {
							const next = new Set( collapsed );
							if ( isCollapsed ) {
								next.delete( node.id );
							} else {
								next.add( node.id );
							}
							setCollapsed( next );
						} }
					>
						{ isCollapsed ? '▸' : '▾' }
					</button>
				) : (
					<span className="ass-layers__twisty" />
				) }
				<button
					type="button"
					className="ass-layers__label"
					onClick={ () => onSelect( node.id ) }
				>
					{ nodeLabel( registry, node ) }
					{ node.bind && (
						<span
							className="ass-layers__bound"
							title={ __(
								'Bound to story content',
								'advercio-story-studio'
							) }
						>
							⛓
						</span>
					) }
				</button>
				<Button
					size="small"
					icon={ hidden ? 'hidden' : 'visibility' }
					label={
						hidden
							? __(
									'Show on this device',
									'advercio-story-studio'
							  )
							: __(
									'Hide on this device',
									'advercio-story-studio'
							  )
					}
					onClick={ () => onToggleHidden( node.id ) }
				/>
				<Button
					size="small"
					icon={ node.locked ? 'lock' : 'unlock' }
					label={
						node.locked
							? __( 'Unlock', 'advercio-story-studio' )
							: __( 'Lock', 'advercio-story-studio' )
					}
					onClick={ () => onToggleLock( node.id ) }
				/>
			</div>
			{ hasChildren && ! isCollapsed && (
				<ul>
					{ node.children.map( ( c ) => (
						<Row
							key={ c.id }
							node={ c }
							depth={ depth + 1 }
							ctx={ ctx }
						/>
					) ) }
				</ul>
			) }
		</li>
	);
}

export default function Layers( props ) {
	const [ collapsed, setCollapsed ] = useState( new Set() );
	const [ dropState, setDropState ] = useState( null );
	const ctx = { ...props, collapsed, setCollapsed, dropState, setDropState };
	const { doc, registry, onDropOn } = props;
	return (
		<div className="ass-layers">
			{ doc.sections.length === 0 && (
				<p className="ass-muted">
					{ __(
						'No sections yet. Add a Section from the Elements tab.',
						'advercio-story-studio'
					) }
				</p>
			) }
			<ul className="ass-layers__tree">
				{ doc.sections.map( ( s ) => (
					<Row key={ s.id } node={ s } depth={ 0 } ctx={ ctx } />
				) ) }
			</ul>
			<div
				className={
					'ass-layers__end' +
					( dropState?.id === null ? ' is-active' : '' )
				}
				onDragOver={ ( e ) => {
					const d = window.advercioStoryStudioDrag;
					if (
						d &&
						( d.kind !== 'new' ||
							canContain( registry, null, d.type ) )
					) {
						e.preventDefault();
						setDropState( { id: null, position: 'after' } );
					}
				} }
				onDrop={ ( e ) => {
					e.preventDefault();
					onDropOn( null, 'after' );
					setDropState( null );
				} }
			>
				{ __(
					'Drop a section here to add it at the end',
					'advercio-story-studio'
				) }
			</div>
		</div>
	);
}
