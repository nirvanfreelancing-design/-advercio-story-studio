/**
 * Template-wide design: details, colour and font tokens, text styles and
 * page settings.
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	PanelBody,
	TextControl,
	TextareaControl,
	SelectControl,
	Button,
	ToggleControl,
} from '@wordpress/components';
import { ColorField } from './controls';
import StyleEditor from './StyleEditor';
import { CATEGORIES } from '../lib/categories';

const tokenName = ( s ) =>
	s
		.toLowerCase()
		.replace( /[^a-z0-9-]+/g, '-' )
		.replace( /^-+|-+$/g, '' )
		.replace( /^([^a-z])/, 't$1' )
		.slice( 0, 40 );

function AddRow( { placeholder, onAdd } ) {
	const [ name, setName ] = useState( '' );
	return (
		<div className="ass-add-row">
			<TextControl
				__nextHasNoMarginBottom
				value={ name }
				placeholder={ placeholder }
				onChange={ setName }
				aria-label={ placeholder }
			/>
			<Button
				variant="secondary"
				size="small"
				disabled={ ! tokenName( name ) }
				onClick={ () => {
					onAdd( tokenName( name ) );
					setName( '' );
				} }
			>
				{ __( 'Add', 'advercio-story-studio' ) }
			</Button>
		</div>
	);
}

export default function Design( { doc, registry, device, onChange } ) {
	const tokens = doc.tokens || {};
	const colors = tokens.colors || {};
	const fonts = tokens.fonts || {};
	const textStyles = tokens.textStyles || {};
	const settings = doc.settings || {};
	const [ styleOpen, setStyleOpen ] = useState(
		Object.keys( textStyles )[ 0 ] || ''
	);
	const setTokens = ( key, value ) =>
		onChange(
			{ ...doc, tokens: { ...tokens, [ key ]: value } },
			'tokens:' + key
		);
	const setSetting = ( key, value ) => {
		const next = { ...settings, [ key ]: value };
		if ( value === '' || value === undefined ) {
			delete next[ key ];
		}
		onChange( { ...doc, settings: next }, 'settings:' + key );
	};
	const set = ( key, value ) =>
		onChange( { ...doc, [ key ]: value }, 'meta:' + key );

	return (
		<div className="ass-design">
			<PanelBody
				title={ __( 'Template details', 'advercio-story-studio' ) }
				initialOpen
			>
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'Name', 'advercio-story-studio' ) }
					value={ doc.name }
					onChange={ ( v ) => set( 'name', v ) }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Description', 'advercio-story-studio' ) }
					value={ doc.description || '' }
					onChange={ ( v ) => set( 'description', v ) }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Category', 'advercio-story-studio' ) }
					value={ doc.category || 'general' }
					options={ CATEGORIES }
					onChange={ ( v ) => set( 'category', v ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					label={ __(
						'Tags (comma separated)',
						'advercio-story-studio'
					) }
					value={ ( doc.tags || [] ).join( ', ' ) }
					onChange={ ( v ) =>
						set(
							'tags',
							v
								.split( ',' )
								.map( ( t ) => t.trim() )
								.filter( Boolean )
						)
					}
				/>
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'Author', 'advercio-story-studio' ) }
					value={ doc.author || '' }
					onChange={ ( v ) => set( 'author', v ) }
				/>
				<p className="ass-muted ass-small">
					<code>{ doc.id }</code> · v{ doc.version }
				</p>
			</PanelBody>
			<PanelBody
				title={ __( 'Colours', 'advercio-story-studio' ) }
				initialOpen
			>
				<p className="ass-help">
					{ __(
						'Named colours used as token:name throughout the template. Story editors may override them per story.',
						'advercio-story-studio'
					) }
				</p>
				{ Object.entries( colors ).map( ( [ name, value ] ) => (
					<div key={ name } className="ass-token-row">
						<ColorField
							label={ name }
							value={ value }
							allowTokens={ false }
							onChange={ ( v ) =>
								setTokens( 'colors', {
									...colors,
									[ name ]: v,
								} )
							}
						/>
						<Button
							icon="trash"
							size="small"
							label={ __(
								'Remove colour',
								'advercio-story-studio'
							) }
							onClick={ () => {
								const c = { ...colors };
								delete c[ name ];
								setTokens( 'colors', c );
							} }
						/>
					</div>
				) ) }
				<AddRow
					placeholder={ __(
						'New colour name (e.g. accent)',
						'advercio-story-studio'
					) }
					onAdd={ ( n ) =>
						setTokens( 'colors', { ...colors, [ n ]: '#888888' } )
					}
				/>
			</PanelBody>
			<PanelBody
				title={ __( 'Fonts', 'advercio-story-studio' ) }
				initialOpen={ false }
			>
				<p className="ass-help">
					{ __(
						'Each font token has a Latin stack and a Devanagari stack used for Hindi, Marathi and Nepali text. Web fonts load from Google Fonts only if the site enables it in Settings.',
						'advercio-story-studio'
					) }
				</p>
				{ Object.entries( fonts ).map( ( [ name, f ] ) => (
					<fieldset key={ name } className="ass-font-token">
						<legend>
							{ name }{ ' ' }
							<Button
								icon="trash"
								size="small"
								label={ __(
									'Remove font',
									'advercio-story-studio'
								) }
								onClick={ () => {
									const n = { ...fonts };
									delete n[ name ];
									setTokens( 'fonts', n );
								} }
							/>
						</legend>
						<TextControl
							__nextHasNoMarginBottom
							label={ __(
								'Font stack',
								'advercio-story-studio'
							) }
							value={ f.family || '' }
							onChange={ ( v ) =>
								setTokens( 'fonts', {
									...fonts,
									[ name ]: { ...f, family: v },
								} )
							}
						/>
						<TextControl
							__nextHasNoMarginBottom
							label={ __(
								'Devanagari font stack',
								'advercio-story-studio'
							) }
							value={ f.devanagari || '' }
							onChange={ ( v ) =>
								setTokens( 'fonts', {
									...fonts,
									[ name ]: { ...f, devanagari: v },
								} )
							}
							placeholder={ '"Noto Serif Devanagari", serif' }
						/>
						<TextControl
							__nextHasNoMarginBottom
							label={ __(
								'Google Fonts (one per line style: Family:wght@400;700, comma separated)',
								'advercio-story-studio'
							) }
							value={ ( f.webfonts || [] ).join( ', ' ) }
							onChange={ ( v ) =>
								setTokens( 'fonts', {
									...fonts,
									[ name ]: {
										...f,
										webfonts: v
											.split( ',' )
											.map( ( s ) => s.trim() )
											.filter( Boolean ),
									},
								} )
							}
						/>
					</fieldset>
				) ) }
				<AddRow
					placeholder={ __(
						'New font token (e.g. display)',
						'advercio-story-studio'
					) }
					onAdd={ ( n ) =>
						setTokens( 'fonts', {
							...fonts,
							[ n ]: {
								family: 'Georgia, serif',
								devanagari: '"Noto Serif Devanagari", serif',
								webfonts: [],
							},
						} )
					}
				/>
			</PanelBody>
			<PanelBody
				title={ __( 'Text styles', 'advercio-story-studio' ) }
				initialOpen={ false }
			>
				<p className="ass-help">
					{ __(
						'Reusable typography presets. Text elements pick one in the Inspector.',
						'advercio-story-studio'
					) }
				</p>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Edit style', 'advercio-story-studio' ) }
					value={ styleOpen }
					options={ [
						{ value: '', label: '—' },
						...Object.keys( textStyles ).map( ( k ) => ( {
							value: k,
							label: k,
						} ) ),
					] }
					onChange={ setStyleOpen }
				/>
				{ styleOpen && textStyles[ styleOpen ] && (
					<>
						<StyleEditor
							style={ textStyles[ styleOpen ] }
							device={ device }
							styles={ registry.styles }
							tokens={ tokens }
							only={ registry.elements.textStyleKeys }
							openGroups={ [ 'typography' ] }
							onChange={ ( s ) =>
								setTokens( 'textStyles', {
									...textStyles,
									[ styleOpen ]: s,
								} )
							}
						/>
						<Button
							variant="link"
							isDestructive
							onClick={ () => {
								const n = { ...textStyles };
								delete n[ styleOpen ];
								setTokens( 'textStyles', n );
								setStyleOpen( '' );
							} }
						>
							{ __(
								'Delete this text style',
								'advercio-story-studio'
							) }
						</Button>
					</>
				) }
				<AddRow
					placeholder={ __(
						'New text style (e.g. kicker)',
						'advercio-story-studio'
					) }
					onAdd={ ( n ) => {
						setTokens( 'textStyles', {
							...textStyles,
							[ n ]: { desktop: { fontSize: '1rem' } },
						} );
						setStyleOpen( n );
					} }
				/>
			</PanelBody>
			<PanelBody
				title={ __( 'Page settings', 'advercio-story-studio' ) }
				initialOpen={ false }
			>
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'Content width', 'advercio-story-studio' ) }
					value={ settings.contentWidth || '' }
					placeholder="720px"
					onChange={ ( v ) => setSetting( 'contentWidth', v ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'Wide width', 'advercio-story-studio' ) }
					value={ settings.wideWidth || '' }
					placeholder="1200px"
					onChange={ ( v ) => setSetting( 'wideWidth', v ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'Base font size', 'advercio-story-studio' ) }
					value={ settings.baseFontSize || '' }
					placeholder="18px"
					onChange={ ( v ) => setSetting( 'baseFontSize', v ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					type="number"
					step="0.05"
					label={ __(
						'Devanagari line height',
						'advercio-story-studio'
					) }
					value={ settings.devanagariLineHeight ?? '' }
					placeholder="1.85"
					onChange={ ( v ) =>
						setSetting(
							'devanagariLineHeight',
							v === '' ? '' : Number( v )
						)
					}
				/>
				<ColorField
					label={ __( 'Page background', 'advercio-story-studio' ) }
					value={ settings.backgroundColor || '' }
					tokens={ colors }
					onChange={ ( v ) => setSetting( 'backgroundColor', v ) }
				/>
				<ColorField
					label={ __( 'Text colour', 'advercio-story-studio' ) }
					value={ settings.textColor || '' }
					tokens={ colors }
					onChange={ ( v ) => setSetting( 'textColor', v ) }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Default language', 'advercio-story-studio' ) }
					value={ settings.lang || '' }
					options={ [
						{ value: '', label: '—' },
						{ value: 'hi', label: 'हिन्दी (hi)' },
						{ value: 'en', label: 'English (en)' },
						{ value: 'mr', label: 'मराठी (mr)' },
						{ value: 'sa', label: 'संस्कृतम् (sa)' },
					] }
					onChange={ ( v ) => setSetting( 'lang', v ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Allow story-specific style overrides',
						'advercio-story-studio'
					) }
					checked={ settings.allowStoryStyleOverrides !== false }
					onChange={ ( v ) =>
						setSetting(
							'allowStoryStyleOverrides',
							v ? undefined : false
						)
					}
				/>
			</PanelBody>
		</div>
	);
}
