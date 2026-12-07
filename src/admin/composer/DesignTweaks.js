/**
 * Story-specific design overrides: colour tokens and per-element styles.
 * Locked or non-customisable elements cannot be changed here.
 */
import { __ } from '@wordpress/i18n';
import {
	Button,
	Notice,
	PanelBody,
	ToggleControl,
} from '@wordpress/components';
import { ColorField } from '../studio/controls';
import StyleEditor from '../studio/StyleEditor';
import { find } from '../lib/tree';

export default function DesignTweaks( {
	story,
	overrides,
	onChange,
	registry,
	selectedId,
	device,
	onClearSelection,
} ) {
	const snapshot = story.snapshot;
	const allowStyles = snapshot.settings?.allowStoryStyleOverrides !== false;
	const colors = snapshot.tokens?.colors || {};
	const tokenOverrides = overrides.tokens?.colors || {};
	const setColor = ( name, v ) => {
		const c = { ...tokenOverrides };
		if ( v && v !== colors[ name ] ) {
			c[ name ] = v;
		} else {
			delete c[ name ];
		}
		onChange( { ...overrides, tokens: { colors: c } }, 'color:' + name );
	};
	const loc = selectedId ? find( snapshot.sections, selectedId ) : null;
	const node = loc?.node;
	const locked = node && ( node.locked || node.customizable === false );
	const nodeOverride = ( node && overrides.nodes?.[ node.id ] ) || {};
	const setNode = ( next ) => {
		const nodes = { ...( overrides.nodes || {} ) };
		if ( Object.keys( next ).length ) {
			nodes[ node.id ] = next;
		} else {
			delete nodes[ node.id ];
		}
		onChange( { ...overrides, nodes }, 'node:' + node.id );
	};
	const effective = { ...( node?.style || {} ) };
	Object.entries( nodeOverride.style || {} ).forEach( ( [ bp, s ] ) => {
		effective[ bp ] = { ...( effective[ bp ] || {} ), ...s };
	} );

	return (
		<div className="ass-design-tweaks">
			<PanelBody
				title={ __( 'Story colours', 'advercio-story-studio' ) }
				initialOpen
			>
				<p className="ass-help">
					{ __(
						'Change the template’s colours for this story only.',
						'advercio-story-studio'
					) }
				</p>
				{ Object.entries( colors ).map( ( [ name, base ] ) => (
					<ColorField
						key={ name }
						label={ name }
						value={ tokenOverrides[ name ] || base }
						allowTokens={ false }
						onChange={ ( v ) => setColor( name, v ) }
						help={
							tokenOverrides[ name ]
								? undefined
								: __(
										'Template default',
										'advercio-story-studio'
								  )
						}
					/>
				) ) }
				{ Object.keys( tokenOverrides ).length > 0 && (
					<Button
						variant="link"
						isDestructive
						onClick={ () =>
							onChange( { ...overrides, tokens: { colors: {} } } )
						}
					>
						{ __( 'Reset all colours', 'advercio-story-studio' ) }
					</Button>
				) }
			</PanelBody>
			<PanelBody
				title={ __( 'Selected element', 'advercio-story-studio' ) }
				initialOpen
			>
				{ ! node && (
					<p className="ass-muted">
						{ __(
							'Click an element in the preview to adjust it for this story.',
							'advercio-story-studio'
						) }
					</p>
				) }
				{ node && locked && (
					<Notice status="info" isDismissible={ false }>
						{ __(
							'The template designer locked this element.',
							'advercio-story-studio'
						) }
					</Notice>
				) }
				{ node && ! locked && (
					<>
						<p>
							<strong>
								{ node.name ||
									registry.elements.elements[ node.type ]
										?.label }
							</strong>{ ' ' }
							<Button variant="link" onClick={ onClearSelection }>
								{ __( 'Deselect', 'advercio-story-studio' ) }
							</Button>
						</p>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Hide on this device',
								'advercio-story-studio'
							) }
							checked={
								!! (
									nodeOverride.hidden?.[ device ] ??
									node.hidden?.[ device ]
								)
							}
							onChange={ ( v ) =>
								setNode( {
									...nodeOverride,
									hidden: {
										...( nodeOverride.hidden || {} ),
										[ device ]: v,
									},
								} )
							}
						/>
						{ allowStyles ? (
							<StyleEditor
								style={ effective }
								device={ device }
								styles={ registry.styles }
								tokens={ snapshot.tokens }
								openGroups={ [] }
								onChange={ ( s ) => {
									// Store only what differs from the template.
									const diff = {};
									Object.entries( s ).forEach(
										( [ bp, map ] ) => {
											const base =
												node.style?.[ bp ] || {};
											const d = Object.fromEntries(
												Object.entries( map ).filter(
													( [ k, v ] ) =>
														base[ k ] !== v
												)
											);
											if ( Object.keys( d ).length ) {
												diff[ bp ] = d;
											}
										}
									);
									const next = {
										...nodeOverride,
										style: diff,
									};
									if ( ! Object.keys( diff ).length ) {
										delete next.style;
									}
									setNode( next );
								} }
							/>
						) : (
							<Notice status="info" isDismissible={ false }>
								{ __(
									'This template does not allow story-specific styling.',
									'advercio-story-studio'
								) }
							</Notice>
						) }
						{ Object.keys( nodeOverride ).length > 0 && (
							<Button
								variant="link"
								isDestructive
								onClick={ () => setNode( {} ) }
							>
								{ __(
									'Reset this element to the template design',
									'advercio-story-studio'
								) }
							</Button>
						) }
					</>
				) }
			</PanelBody>
		</div>
	);
}
