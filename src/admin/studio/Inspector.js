/**
 * Inspector for the selected element: content & binding, style, advanced.
 */
import { __, sprintf } from '@wordpress/i18n';
import {
	TabPanel,
	SelectControl,
	Button,
	ToggleControl,
	TextControl,
	Notice,
	PanelBody,
} from '@wordpress/components';
import ValueField from '../components/ValueField';
import StyleEditor from './StyleEditor';
import { EnumField } from './controls';
import { bindOptions } from '../lib/fields';
import { find, repeaterScope } from '../lib/tree';

const HIDDEN_PROPS_WHEN_BOUND = true;

function PropsPanel( { node, def, doc, registry, onChange } ) {
	const repeater = repeaterScope( doc.sections, node.id );
	const props = node.props || {};
	const bind = node.bind || {};
	const setProp = ( key, v ) =>
		onChange( { ...node, props: { ...props, [ key ]: v } } );
	const setBind = ( key, ref ) => {
		const next = { ...bind };
		if ( ref ) {
			next[ key ] = ref;
		} else {
			delete next[ key ];
		}
		const out = { ...node, bind: next };
		if ( ! Object.keys( next ).length ) {
			delete out.bind;
		}
		onChange( out );
	};
	const entries = Object.entries( def.props || {} ).filter(
		( [ , p ] ) => p.type !== 'style'
	);
	if ( ! entries.length ) {
		return (
			<p className="ass-muted">
				{ __(
					'This element has no content settings.',
					'advercio-story-studio'
				) }
			</p>
		);
	}
	return (
		<div className="ass-props">
			{ entries.map( ( [ key, p ] ) => {
				const label = key
					.replace( /([A-Z])/g, ' $1' )
					.replace( /^./, ( c ) => c.toUpperCase() );
				const options = bindOptions( doc, def, key, repeater );
				const bound = bind[ key ];
				if ( p.type === 'placeholderRef' ) {
					const choices = ( doc.placeholders || [] ).filter(
						( ph ) =>
							ph.type === ( p.placeholderType || 'repeater' )
					);
					return (
						<SelectControl
							__nextHasNoMarginBottom
							key={ key }
							label={ label }
							value={ props[ key ] || '' }
							help={
								choices.length
									? undefined
									: __(
											'Add a "Repeatable group" field in the Fields tab first.',
											'advercio-story-studio'
									  )
							}
							options={ [
								{ value: '', label: '—' },
								...choices.map( ( c ) => ( {
									value: c.id,
									label: c.name,
								} ) ),
							] }
							onChange={ ( v ) => setProp( key, v ) }
						/>
					);
				}
				if ( p.type === 'textStyleRef' ) {
					return (
						<EnumField
							key={ key }
							label={ __(
								'Text style',
								'advercio-story-studio'
							) }
							value={ props[ key ] || '' }
							options={ Object.keys(
								doc.tokens?.textStyles || {}
							) }
							onChange={ ( v ) => setProp( key, v ) }
						/>
					);
				}
				return (
					<div
						key={ key }
						className={ 'ass-prop' + ( bound ? ' is-bound' : '' ) }
					>
						{ options.length > 0 && (
							<SelectControl
								__nextHasNoMarginBottom
								className="ass-bind-select"
								label={ sprintf(
									/* translators: %s prop */ __(
										'%s comes from',
										'advercio-story-studio'
									),
									label
								) }
								value={ bound || '' }
								options={ [
									{
										value: '',
										label: __(
											'Fixed design content',
											'advercio-story-studio'
										),
									},
									...options.map( ( o ) => ( {
										value: o.ref,
										label: `${ o.label } (${ o.type })`,
									} ) ),
								] }
								onChange={ ( v ) => setBind( key, v ) }
							/>
						) }
						{ bound && HIDDEN_PROPS_WHEN_BOUND ? (
							<p className="ass-help">
								{ __(
									'Filled from story content. The value below is only used as a design placeholder.',
									'advercio-story-studio'
								) }
							</p>
						) : null }
						<ValueField
							type={ p.type }
							label={
								bound
									? __(
											'Placeholder preview',
											'advercio-story-studio'
									  )
									: label
							}
							value={ props[ key ] }
							def={ p }
							tokens={ doc.tokens?.colors }
							onChange={ ( v ) => setProp( key, v ) }
						/>
					</div>
				);
			} ) }
			{ node.type === 'repeater' && (
				<PanelBody
					title={ __(
						'Alternating item styles',
						'advercio-story-studio'
					) }
					initialOpen={ false }
				>
					<p className="ass-help">
						{ __(
							'Optional styles for odd and even items, e.g. alternate image sides or background colours.',
							'advercio-story-studio'
						) }
					</p>
					{ [ 'oddStyle', 'evenStyle' ].map( ( k ) => (
						<div key={ k }>
							<h4>
								{ k === 'oddStyle'
									? __(
											'Odd items (1, 3, 5…)',
											'advercio-story-studio'
									  )
									: __(
											'Even items (2, 4, 6…)',
											'advercio-story-studio'
									  ) }
							</h4>
							<StyleEditor
								style={ props[ k ] || {} }
								device="desktop"
								styles={ registry.styles }
								tokens={ doc.tokens }
								openGroups={ [] }
								onChange={ ( v ) => setProp( k, v ) }
							/>
						</div>
					) ) }
				</PanelBody>
			) }
		</div>
	);
}

function AdvancedPanel( { node, onChange, registry } ) {
	const hidden = node.hidden || {};
	const setFlag = ( key, v ) => {
		const next = { ...node, [ key ]: v };
		if ( ! v ) {
			delete next[ key ];
		}
		onChange( next );
	};
	return (
		<div className="ass-advanced">
			<TextControl
				__nextHasNoMarginBottom
				label={ __( 'Layer name', 'advercio-story-studio' ) }
				value={ node.name || '' }
				onChange={ ( v ) => setFlag( 'name', v ) }
			/>
			<p className="ass-muted ass-small">
				{ __( 'Element ID:', 'advercio-story-studio' ) }{ ' ' }
				<code>{ node.id }</code>
			</p>
			<h4>{ __( 'Show on', 'advercio-story-studio' ) }</h4>
			{ Object.entries(
				registry.elements.breakpoints || {
					desktop: {},
					tablet: {},
					mobile: {},
				}
			).map( ( [ bp ] ) => (
				<ToggleControl
					__nextHasNoMarginBottom
					key={ bp }
					label={ bp }
					checked={ ! hidden[ bp ] }
					onChange={ ( show ) => {
						const h = { ...hidden, [ bp ]: ! show };
						Object.keys( h ).forEach(
							( k ) => ! h[ k ] && delete h[ k ]
						);
						const next = { ...node, hidden: h };
						if ( ! Object.keys( h ).length ) {
							delete next.hidden;
						}
						onChange( next );
					} }
				/>
			) ) }
			<h4>{ __( 'Story editing', 'advercio-story-studio' ) }</h4>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __(
					'Locked (cannot be moved or deleted in the Studio)',
					'advercio-story-studio'
				) }
				checked={ !! node.locked }
				onChange={ ( v ) => setFlag( 'locked', v ) }
			/>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __(
					'Story editors may adjust its style',
					'advercio-story-studio'
				) }
				checked={ node.customizable !== false }
				onChange={ ( v ) =>
					onChange(
						v
							? ( ( { customizable, ...rest } ) => rest )( node )
							: { ...node, customizable: false }
					)
				}
			/>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __(
					'Optional (hidden when its content is empty)',
					'advercio-story-studio'
				) }
				checked={ !! node.optional }
				onChange={ ( v ) => setFlag( 'optional', v ) }
			/>
		</div>
	);
}

export default function Inspector( {
	doc,
	registry,
	selectedId,
	device,
	onChangeNode,
	onDuplicate,
	onDelete,
	onSaveComponent,
} ) {
	const loc = selectedId ? find( doc.sections, selectedId ) : null;
	if ( ! loc ) {
		return (
			<div className="ass-inspector ass-inspector--empty">
				<p>
					{ __(
						'Select an element on the canvas or in Layers to edit it.',
						'advercio-story-studio'
					) }
				</p>
				<p className="ass-muted ass-small">
					{ __(
						'Shortcuts: Ctrl/⌘+Z undo · Ctrl/⌘+Shift+Z redo · Ctrl/⌘+D duplicate · Delete removes · Ctrl/⌘+S saves.',
						'advercio-story-studio'
					) }
				</p>
			</div>
		);
	}
	const node = loc.node;
	const def = registry.elements.elements[ node.type ];
	if ( ! def ) {
		return (
			<Notice status="warning" isDismissible={ false }>
				{ __( 'Unknown element type.', 'advercio-story-studio' ) }
			</Notice>
		);
	}
	const change = ( next, key ) => onChangeNode( node.id, next, key );
	return (
		<div className="ass-inspector">
			<div className="ass-inspector__head">
				<strong>{ node.name || def.label }</strong>
				<span className="ass-muted">{ def.label }</span>
				<div className="ass-inspector__actions">
					<Button
						icon="admin-page"
						size="small"
						label={ __( 'Duplicate', 'advercio-story-studio' ) }
						onClick={ () => onDuplicate( node.id ) }
						disabled={ node.locked }
					/>
					<Button
						icon="screenoptions"
						size="small"
						label={ __(
							'Save as reusable component',
							'advercio-story-studio'
						) }
						onClick={ () => onSaveComponent( node ) }
						disabled={ node.type === 'section' }
					/>
					<Button
						icon="trash"
						size="small"
						isDestructive
						label={ __( 'Delete', 'advercio-story-studio' ) }
						onClick={ () => onDelete( node.id ) }
						disabled={ node.locked }
					/>
				</div>
			</div>
			<TabPanel
				className="ass-inspector__tabs"
				tabs={ [
					{
						name: 'content',
						title: __( 'Content', 'advercio-story-studio' ),
					},
					{
						name: 'style',
						title: __( 'Style', 'advercio-story-studio' ),
					},
					{
						name: 'advanced',
						title: __( 'Advanced', 'advercio-story-studio' ),
					},
				] }
			>
				{ ( tab ) => (
					<div className="ass-inspector__body">
						{ tab.name === 'content' && (
							<PropsPanel
								node={ node }
								def={ def }
								doc={ doc }
								registry={ registry }
								onChange={ ( n ) =>
									change( n, 'props:' + node.id )
								}
							/>
						) }
						{ tab.name === 'style' && (
							<StyleEditor
								style={ node.style || {} }
								device={ device }
								styles={ registry.styles }
								tokens={ doc.tokens }
								onChange={ ( s ) => {
									const next = { ...node, style: s };
									if ( ! Object.keys( s ).length ) {
										delete next.style;
									}
									change( next, 'style:' + node.id );
								} }
							/>
						) }
						{ tab.name === 'advanced' && (
							<AdvancedPanel
								node={ node }
								registry={ registry }
								onChange={ ( n ) =>
									change( n, 'adv:' + node.id )
								}
							/>
						) }
					</div>
				) }
			</TabPanel>
		</div>
	);
}
