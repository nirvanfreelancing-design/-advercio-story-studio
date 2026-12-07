/**
 * Field controls shared by the Inspector, Design panel and Composer.
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	TextControl,
	SelectControl,
	ToggleControl,
	Dropdown,
	ColorPicker,
	Button,
	TextareaControl,
} from '@wordpress/components';

function toFieldValue( type, v ) {
	if ( type !== 'number' || v === '' ) {
		return v;
	}
	return Number( v );
}

export function ColorField( {
	label,
	value,
	onChange,
	tokens = {},
	allowTokens = true,
	help,
} ) {
	const resolved =
		typeof value === 'string' && value.startsWith( 'token:' )
			? tokens[ value.slice( 6 ) ]
			: value;
	return (
		<div className="ass-color-field">
			<span className="ass-field-label">{ label }</span>
			<div className="ass-color-field__row">
				<Dropdown
					popoverProps={ { placement: 'left-start' } }
					renderToggle={ ( { onToggle } ) => (
						<button
							type="button"
							className="ass-swatch"
							style={ { background: resolved || 'transparent' } }
							onClick={ onToggle }
							aria-label={ label }
						/>
					) }
					renderContent={ () => (
						<div className="ass-color-popover">
							{ allowTokens &&
								Object.keys( tokens ).length > 0 && (
									<div className="ass-token-swatches">
										{ Object.entries( tokens ).map(
											( [ name, c ] ) => (
												<button
													key={ name }
													type="button"
													title={ name }
													className={
														'ass-swatch' +
														( value ===
														'token:' + name
															? ' is-active'
															: '' )
													}
													style={ { background: c } }
													onClick={ () =>
														onChange(
															'token:' + name
														)
													}
												/>
											)
										) }
									</div>
								) }
							<ColorPicker
								color={
									resolved && /^#|^rgb/.test( resolved )
										? resolved
										: '#000000'
								}
								onChange={ onChange }
								enableAlpha
							/>
						</div>
					) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					value={ value || '' }
					onChange={ ( v ) => onChange( v ) }
					placeholder="#000000 / token:accent"
					aria-label={ label }
				/>
				{ value && (
					<Button
						icon="no-alt"
						size="small"
						label={ __( 'Clear', 'advercio-story-studio' ) }
						onClick={ () => onChange( '' ) }
					/>
				) }
			</div>
			{ help && <p className="ass-help">{ help }</p> }
		</div>
	);
}

export function TextField( {
	label,
	value,
	onChange,
	placeholder,
	help,
	multiline,
} ) {
	if ( multiline ) {
		return (
			<TextareaControl
				__nextHasNoMarginBottom
				label={ label }
				value={ value ?? '' }
				placeholder={ placeholder }
				help={ help }
				rows={ 3 }
				onChange={ onChange }
			/>
		);
	}
	return (
		<TextControl
			__nextHasNoMarginBottom
			label={ label }
			value={ value ?? '' }
			onChange={ onChange }
			placeholder={ placeholder }
			help={ help }
		/>
	);
}

export function NumberField( { label, value, onChange, min, max, step = 1 } ) {
	return (
		<TextControl
			__nextHasNoMarginBottom
			type="number"
			label={ label }
			value={ value ?? '' }
			min={ min }
			max={ max }
			step={ step }
			onChange={ ( v ) =>
				onChange( v === '' || v === undefined ? '' : Number( v ) )
			}
		/>
	);
}

export function EnumField( {
	label,
	value,
	options,
	onChange,
	allowEmpty = true,
} ) {
	return (
		<SelectControl
			__nextHasNoMarginBottom
			label={ label }
			value={ value ?? '' }
			options={ [
				...( allowEmpty ? [ { value: '', label: '—' } ] : [] ),
				...options.map( ( o ) =>
					typeof o === 'string' ? { value: o, label: o } : o
				),
			] }
			onChange={ onChange }
		/>
	);
}

export function BoolField( { label, value, onChange, help } ) {
	return (
		<ToggleControl
			__nextHasNoMarginBottom
			label={ label }
			checked={ !! value }
			onChange={ onChange }
			help={ help }
		/>
	);
}

/** Editable list of strings. */
export function StringListField( { label, value, onChange, placeholder } ) {
	const list = Array.isArray( value ) ? value : [];
	const [ draft, setDraft ] = useState( '' );
	return (
		<div className="ass-list-field">
			<span className="ass-field-label">{ label }</span>
			{ list.map( ( item, i ) => (
				<div key={ i } className="ass-list-field__row">
					<input
						type="text"
						value={ item }
						onChange={ ( e ) =>
							onChange(
								list.map( ( x, j ) =>
									j === i ? e.target.value : x
								)
							)
						}
					/>
					<Button
						icon="arrow-up-alt2"
						size="small"
						label={ __( 'Move up', 'advercio-story-studio' ) }
						disabled={ i === 0 }
						onClick={ () => {
							const n = [ ...list ];
							[ n[ i - 1 ], n[ i ] ] = [ n[ i ], n[ i - 1 ] ];
							onChange( n );
						} }
					/>
					<Button
						icon="trash"
						size="small"
						label={ __( 'Remove', 'advercio-story-studio' ) }
						onClick={ () =>
							onChange( list.filter( ( _, j ) => j !== i ) )
						}
					/>
				</div>
			) ) }
			<div className="ass-list-field__row">
				<input
					type="text"
					value={ draft }
					placeholder={
						placeholder ||
						__( 'Add item…', 'advercio-story-studio' )
					}
					onChange={ ( e ) => setDraft( e.target.value ) }
					onKeyDown={ ( e ) => {
						if ( e.key === 'Enter' && draft.trim() ) {
							e.preventDefault();
							onChange( [ ...list, draft ] );
							setDraft( '' );
						}
					} }
				/>
				<Button
					icon="plus"
					size="small"
					label={ __( 'Add', 'advercio-story-studio' ) }
					disabled={ ! draft.trim() }
					onClick={ () => {
						onChange( [ ...list, draft ] );
						setDraft( '' );
					} }
				/>
			</div>
		</div>
	);
}

/** Editable list of records with the given text fields. */
export function RecordListField( {
	label,
	value,
	onChange,
	fields,
	addLabel,
} ) {
	const list = Array.isArray( value ) ? value : [];
	const set = ( i, key, v ) =>
		onChange(
			list.map( ( r, j ) => ( j === i ? { ...r, [ key ]: v } : r ) )
		);
	return (
		<div className="ass-record-field">
			<span className="ass-field-label">{ label }</span>
			{ list.map( ( r, i ) => (
				<div key={ i } className="ass-record-field__item">
					{ fields.map( ( f ) =>
						f.multiline ? (
							<TextareaControl
								__nextHasNoMarginBottom
								key={ f.key }
								label={ f.label }
								rows={ 2 }
								value={ r[ f.key ] ?? '' }
								onChange={ ( v ) => set( i, f.key, v ) }
							/>
						) : (
							<TextControl
								__nextHasNoMarginBottom
								key={ f.key }
								label={ f.label }
								type={ f.type || 'text' }
								value={ r[ f.key ] ?? '' }
								onChange={ ( v ) =>
									set( i, f.key, toFieldValue( f.type, v ) )
								}
							/>
						)
					) }
					<div className="ass-record-field__actions">
						<Button
							icon="arrow-up-alt2"
							size="small"
							label={ __( 'Move up', 'advercio-story-studio' ) }
							disabled={ i === 0 }
							onClick={ () => {
								const n = [ ...list ];
								[ n[ i - 1 ], n[ i ] ] = [ n[ i ], n[ i - 1 ] ];
								onChange( n );
							} }
						/>
						<Button
							icon="arrow-down-alt2"
							size="small"
							label={ __( 'Move down', 'advercio-story-studio' ) }
							disabled={ i === list.length - 1 }
							onClick={ () => {
								const n = [ ...list ];
								[ n[ i + 1 ], n[ i ] ] = [ n[ i ], n[ i + 1 ] ];
								onChange( n );
							} }
						/>
						<Button
							icon="trash"
							size="small"
							isDestructive
							label={ __( 'Remove', 'advercio-story-studio' ) }
							onClick={ () =>
								onChange( list.filter( ( _, j ) => j !== i ) )
							}
						/>
					</div>
				</div>
			) ) }
			<Button
				variant="secondary"
				size="small"
				onClick={ () =>
					onChange( [
						...list,
						Object.fromEntries(
							fields.map( ( f ) => [ f.key, '' ] )
						),
					] )
				}
			>
				{ addLabel || __( 'Add item', 'advercio-story-studio' ) }
			</Button>
		</div>
	);
}

export const RECORD_FIELDS = {
	timeline: [
		{ key: 'date', label: __( 'Date', 'advercio-story-studio' ) },
		{ key: 'title', label: __( 'Title', 'advercio-story-studio' ) },
		{
			key: 'text',
			label: __( 'Text', 'advercio-story-studio' ),
			multiline: true,
		},
	],
	stats: [
		{ key: 'value', label: __( 'Value', 'advercio-story-studio' ) },
		{ key: 'label', label: __( 'Label', 'advercio-story-studio' ) },
		{ key: 'note', label: __( 'Note', 'advercio-story-studio' ) },
	],
	sources: [
		{ key: 'text', label: __( 'Source', 'advercio-story-studio' ) },
		{
			key: 'url',
			label: __( 'URL', 'advercio-story-studio' ),
			type: 'url',
		},
	],
	chartItems: [
		{ key: 'label', label: __( 'Label', 'advercio-story-studio' ) },
		{
			key: 'value',
			label: __( 'Value', 'advercio-story-studio' ),
			type: 'number',
		},
	],
};

export function ChartField( { label, value, onChange } ) {
	const v =
		value && typeof value === 'object'
			? value
			: { kind: 'bar', unit: '', items: [] };
	return (
		<div className="ass-chart-field">
			<span className="ass-field-label">{ label }</span>
			<EnumField
				label={ __( 'Chart type', 'advercio-story-studio' ) }
				value={ v.kind }
				allowEmpty={ false }
				options={ [
					{
						value: 'bar',
						label: __( 'Horizontal bars', 'advercio-story-studio' ),
					},
					{
						value: 'column',
						label: __( 'Columns', 'advercio-story-studio' ),
					},
				] }
				onChange={ ( kind ) => onChange( { ...v, kind } ) }
			/>
			<TextField
				label={ __( 'Unit (e.g. %, ₹ cr)', 'advercio-story-studio' ) }
				value={ v.unit }
				onChange={ ( unit ) => onChange( { ...v, unit } ) }
			/>
			<RecordListField
				label={ __( 'Data', 'advercio-story-studio' ) }
				value={ v.items }
				fields={ RECORD_FIELDS.chartItems }
				onChange={ ( items ) => onChange( { ...v, items } ) }
				addLabel={ __( 'Add data point', 'advercio-story-studio' ) }
			/>
		</div>
	);
}

export function QuoteField( { label, value, onChange } ) {
	const v =
		value && typeof value === 'object'
			? value
			: { text: typeof value === 'string' ? value : '', cite: '' };
	return (
		<div className="ass-quote-field">
			<TextField
				label={ label }
				value={ v.text }
				multiline
				onChange={ ( text ) => onChange( { ...v, text } ) }
			/>
			<TextField
				label={ __( 'Attribution', 'advercio-story-studio' ) }
				value={ v.cite }
				onChange={ ( cite ) => onChange( { ...v, cite } ) }
			/>
		</div>
	);
}
