/**
 * Responsive style editor. Values cascade desktop → tablet → mobile (the
 * smaller breakpoints are max-width media queries), so an empty field on a
 * smaller device shows the inherited value as its placeholder.
 */
import { __, sprintf } from '@wordpress/i18n';
import {
	PanelBody,
	SelectControl,
	TextControl,
	Button,
} from '@wordpress/components';
import { ColorField } from './controls';

export const STYLE_GROUPS = [
	{
		id: 'typography',
		label: __( 'Typography', 'advercio-story-studio' ),
		props: [
			'fontFamily',
			'fontSize',
			'fontWeight',
			'fontStyle',
			'lineHeight',
			'letterSpacing',
			'textTransform',
			'textDecoration',
			'textAlign',
			'color',
		],
	},
	{
		id: 'spacing',
		label: __( 'Spacing', 'advercio-story-studio' ),
		props: [ 'padding', 'margin' ],
	},
	{
		id: 'size',
		label: __( 'Size', 'advercio-story-studio' ),
		props: [
			'width',
			'minWidth',
			'maxWidth',
			'height',
			'minHeight',
			'maxHeight',
			'aspectRatio',
			'objectFit',
			'objectPosition',
		],
	},
	{
		id: 'layout',
		label: __( 'Layout', 'advercio-story-studio' ),
		props: [
			'display',
			'flexDirection',
			'flexWrap',
			'alignItems',
			'justifyContent',
			'gap',
			'rowGap',
			'columnGap',
			'gridTemplateColumns',
			'gridColumn',
			'alignSelf',
			'justifySelf',
			'order',
			'flex',
			'columnCount',
		],
	},
	{
		id: 'background',
		label: __( 'Background', 'advercio-story-studio' ),
		props: [
			'backgroundColor',
			'backgroundGradient',
			'backgroundPattern',
			'backgroundSize',
			'backgroundPosition',
		],
	},
	{
		id: 'border',
		label: __( 'Border & shadow', 'advercio-story-studio' ),
		props: [
			'borderWidth',
			'borderStyle',
			'borderColor',
			'borderRadius',
			'boxShadow',
		],
	},
	{
		id: 'effects',
		label: __( 'Filters & blending', 'advercio-story-studio' ),
		props: [
			'opacity',
			'rotate',
			'mixBlendMode',
			'grayscale',
			'sepia',
			'overflow',
		],
	},
	{
		id: 'position',
		label: __( 'Position', 'advercio-story-studio' ),
		props: [ 'position', 'top', 'right', 'bottom', 'left', 'zIndex' ],
	},
];

const HINTS = {
	length: '24px · 1.5rem · 50% · clamp(1rem, 3vw, 2rem)',
	box: '16px · 16px 24px · 8px 16px 8px 16px',
	lineHeight: '1.6',
	gridTemplate: '1fr 1fr · repeat(3, 1fr) · 2fr 1fr',
	gridSpan: 'span 2 · 1 / -1',
	gradient: 'linear-gradient(180deg, #000 0%, transparent 100%)',
	position: 'center · 50% 30% · top left',
	ratio: '16/9',
	number: '0.8',
};

function humanize( key ) {
	return key
		.replace( /([A-Z])/g, ' $1' )
		.replace( /^./, ( c ) => c.toUpperCase() );
}

/** Value that a breakpoint inherits from larger breakpoints. */
export function inherited( style, bp, key ) {
	const order = [ 'desktop', 'tablet', 'mobile' ];
	for ( let i = order.indexOf( bp ) - 1; i >= 0; i-- ) {
		const v = style?.[ order[ i ] ]?.[ key ];
		if ( v !== undefined && v !== '' ) {
			return v;
		}
	}
	return undefined;
}

function StyleProp( {
	name,
	def,
	value,
	inheritedValue,
	onChange,
	tokens,
	fonts,
	shadows,
} ) {
	const label = humanize( name );
	const placeholder =
		inheritedValue !== undefined
			? String( inheritedValue )
			: HINTS[ def.type ] || '';
	if ( def.type === 'color' ) {
		return (
			<ColorField
				label={ label }
				value={ value ?? '' }
				onChange={ onChange }
				tokens={ tokens }
				help={
					inheritedValue !== undefined && value === undefined
						? sprintf(
								/* translators: %s value */ __(
									'Inherited: %s',
									'advercio-story-studio'
								),
								inheritedValue
						  )
						: undefined
				}
			/>
		);
	}
	if (
		def.type === 'enum' ||
		def.type === 'fontFamily' ||
		def.type === 'shadow'
	) {
		let options = def.options || [];
		if ( def.type === 'fontFamily' ) {
			options = Object.keys( fonts || {} ).map( ( f ) => ( {
				value: 'token:' + f,
				label: sprintf(
					/* translators: %s font token */ __(
						'Font: %s',
						'advercio-story-studio'
					),
					f
				),
			} ) );
			options.push( { value: 'inherit', label: 'inherit' } );
		}
		if ( def.type === 'shadow' ) {
			options = Object.keys( shadows || {} );
		}
		return (
			<SelectControl
				__nextHasNoMarginBottom
				label={ label }
				value={ value ?? '' }
				options={ [
					{
						value: '',
						label:
							inheritedValue !== undefined
								? sprintf(
										/* translators: %s value */ __(
											'— inherit (%s) —',
											'advercio-story-studio'
										),
										inheritedValue
								  )
								: '—',
					},
					...options.map( ( o ) =>
						typeof o === 'string' ? { value: o, label: o } : o
					),
				] }
				onChange={ onChange }
			/>
		);
	}
	return (
		<TextControl
			__nextHasNoMarginBottom
			label={ label }
			value={ value ?? '' }
			placeholder={ placeholder }
			onChange={ ( v ) =>
				onChange(
					( def.type === 'integer' || def.type === 'number' ) &&
						v !== '' &&
						! Number.isNaN( Number( v ) )
						? Number( v )
						: v
				)
			}
		/>
	);
}

/**
 * @param {Object}   props
 * @param {Object}   props.style        Responsive style {desktop, tablet, mobile}.
 * @param {string}   props.device       Active breakpoint.
 * @param {Function} props.onChange     Receives the new responsive style.
 * @param {string[]} [props.only]       Restrict to these property keys.
 * @param {Object}   props.styles       Style registry (styles.json).
 * @param {Object}   props.tokens       Template tokens (colours, fonts).
 * @param {string[]} [props.openGroups] Groups expanded initially.
 */
export default function StyleEditor( {
	style,
	device,
	onChange,
	styles,
	tokens,
	only,
	openGroups = [ 'typography', 'spacing' ],
} ) {
	const current = style?.[ device ] || {};
	const set = ( key, v ) => {
		const nextBp = { ...current };
		if ( v === '' || v === undefined || v === null ) {
			delete nextBp[ key ];
		} else {
			nextBp[ key ] = v;
		}
		const next = { ...( style || {} ), [ device ]: nextBp };
		if ( ! Object.keys( nextBp ).length ) {
			delete next[ device ];
		}
		onChange( next );
	};
	const count = Object.keys( current ).length;
	return (
		<div className="ass-style-editor">
			<p className="ass-style-editor__device">
				{ sprintf(
					/* translators: 1: device, 2: count */ __(
						'Editing %1$s styles (%2$d set).',
						'advercio-story-studio'
					),
					device,
					count
				) }{ ' ' }
				{ device !== 'desktop' &&
					__(
						'Empty fields inherit from larger screens.',
						'advercio-story-studio'
					) }
				{ count > 0 && (
					<Button
						variant="link"
						isDestructive
						onClick={ () => {
							const next = { ...style };
							delete next[ device ];
							onChange( next );
						} }
					>
						{ __( 'Reset this device', 'advercio-story-studio' ) }
					</Button>
				) }
			</p>
			{ STYLE_GROUPS.map( ( g ) => {
				const props = g.props.filter(
					( p ) =>
						styles.properties[ p ] &&
						( ! only || only.includes( p ) )
				);
				if ( ! props.length ) {
					return null;
				}
				const setInGroup = props.filter(
					( p ) => current[ p ] !== undefined
				).length;
				return (
					<PanelBody
						key={ g.id }
						title={
							g.label + ( setInGroup ? ` (${ setInGroup })` : '' )
						}
						initialOpen={
							openGroups.includes( g.id ) || setInGroup > 0
						}
					>
						{ props.map( ( p ) => (
							<StyleProp
								key={ p }
								name={ p }
								def={ styles.properties[ p ] }
								value={ current[ p ] }
								inheritedValue={ inherited( style, device, p ) }
								onChange={ ( v ) => set( p, v ) }
								tokens={ tokens?.colors }
								fonts={ tokens?.fonts }
								shadows={ styles.shadowPresets }
							/>
						) ) }
					</PanelBody>
				);
			} ) }
		</div>
	);
}
