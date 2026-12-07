/**
 * Content fields (placeholders) editor. Fields are what story editors fill
 * in; elements are bound to them in the Inspector.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	SelectControl,
	TextControl,
	ToggleControl,
	Notice,
} from '@wordpress/components';
import { slugId, usedRefs } from '../lib/fields';

const ROLES = [
	'',
	'title',
	'subtitle',
	'intro',
	'author',
	'date',
	'hero_image',
	'chapters',
	'quote',
	'timeline',
	'sources',
	'conclusion',
	'gallery',
	'facts',
	'stats',
];

function FieldEditor( {
	field,
	types,
	onChange,
	onRemove,
	onMove,
	isFirst,
	isLast,
	used,
	inRepeater,
} ) {
	const [ open, setOpen ] = useState( false );
	const set = ( k, v ) => onChange( { ...field, [ k ]: v } );
	const setValidation = ( k, v ) => {
		const val = { ...( field.validation || {} ) };
		if ( v === '' || v === undefined ) {
			delete val[ k ];
		} else {
			val[ k ] = Number( v );
		}
		onChange( { ...field, validation: val } );
	};
	return (
		<li className="ass-field-item">
			<div className="ass-field-item__head">
				<button
					type="button"
					className="ass-field-item__toggle"
					onClick={ () => setOpen( ! open ) }
					aria-expanded={ open }
				>
					<strong>{ field.name }</strong> <code>{ field.id }</code>{ ' ' }
					<span className="ass-muted">
						{ types[ field.type ]?.label || field.type }
					</span>
					{ field.required && (
						<span className="ass-badge ass-badge--warning">
							{ __( 'required', 'advercio-story-studio' ) }
						</span>
					) }
					{ ! used && ! inRepeater && (
						<span
							className="ass-badge ass-badge--neutral"
							title={ __(
								'No element displays this field yet.',
								'advercio-story-studio'
							) }
						>
							{ __( 'unused', 'advercio-story-studio' ) }
						</span>
					) }
				</button>
				<Button
					icon="arrow-up-alt2"
					size="small"
					label={ __( 'Move up', 'advercio-story-studio' ) }
					disabled={ isFirst }
					onClick={ () => onMove( -1 ) }
				/>
				<Button
					icon="arrow-down-alt2"
					size="small"
					label={ __( 'Move down', 'advercio-story-studio' ) }
					disabled={ isLast }
					onClick={ () => onMove( 1 ) }
				/>
				<Button
					icon="trash"
					size="small"
					isDestructive
					label={ __( 'Remove field', 'advercio-story-studio' ) }
					onClick={ onRemove }
				/>
			</div>
			{ open && (
				<div className="ass-field-item__body">
					<TextControl
						__nextHasNoMarginBottom
						label={ __(
							'Label shown to editors',
							'advercio-story-studio'
						) }
						value={ field.name }
						onChange={ ( v ) => set( 'name', v ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Help text', 'advercio-story-studio' ) }
						value={ field.description || '' }
						onChange={ ( v ) => set( 'description', v ) }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Required before publishing',
							'advercio-story-studio'
						) }
						checked={ !! field.required }
						onChange={ ( v ) => set( 'required', v ) }
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __(
							'Role (helps automatic content mapping)',
							'advercio-story-studio'
						) }
						value={ field.role || '' }
						options={ ROLES.map( ( r ) => ( {
							value: r,
							label: r || '—',
						} ) ) }
						onChange={ ( v ) => set( 'role', v ) }
					/>
					{ [ 'text', 'richtext' ].includes( field.type ) && (
						<div className="ass-inline-fields">
							<TextControl
								__nextHasNoMarginBottom
								type="number"
								label={ __(
									'Min length',
									'advercio-story-studio'
								) }
								value={ field.validation?.minLength ?? '' }
								onChange={ ( v ) =>
									setValidation( 'minLength', v )
								}
							/>
							<TextControl
								__nextHasNoMarginBottom
								type="number"
								label={ __(
									'Max length',
									'advercio-story-studio'
								) }
								value={ field.validation?.maxLength ?? '' }
								onChange={ ( v ) =>
									setValidation( 'maxLength', v )
								}
							/>
						</div>
					) }
					{ [
						'gallery',
						'list',
						'facts',
						'timeline',
						'stats',
						'sources',
						'repeater',
					].includes( field.type ) && (
						<div className="ass-inline-fields">
							<TextControl
								__nextHasNoMarginBottom
								type="number"
								label={ __(
									'Min items',
									'advercio-story-studio'
								) }
								value={ field.validation?.minItems ?? '' }
								onChange={ ( v ) =>
									setValidation( 'minItems', v )
								}
							/>
							<TextControl
								__nextHasNoMarginBottom
								type="number"
								label={ __(
									'Max items',
									'advercio-story-studio'
								) }
								value={ field.validation?.maxItems ?? '' }
								onChange={ ( v ) =>
									setValidation( 'maxItems', v )
								}
							/>
						</div>
					) }
					{ field.type === 'repeater' && (
						<div className="ass-repeater-fields">
							<h4>
								{ __(
									'Fields inside each item',
									'advercio-story-studio'
								) }
							</h4>
							<FieldList
								fields={ field.fields || [] }
								types={ types }
								onChange={ ( fields ) =>
									set( 'fields', fields )
								}
								inRepeater
								used={ new Set() }
							/>
						</div>
					) }
				</div>
			) }
		</li>
	);
}

function FieldList( { fields, types, onChange, inRepeater, used } ) {
	const [ name, setName ] = useState( '' );
	const [ type, setType ] = useState( 'text' );
	const typeOptions = Object.entries( types )
		.filter( ( [ t ] ) => ! inRepeater || t !== 'repeater' )
		.map( ( [ value, t ] ) => ( { value, label: t.label } ) );
	const add = () => {
		const taken = new Set( fields.map( ( f ) => f.id ) );
		const field = {
			id: slugId( name, taken ),
			name: name.trim(),
			type,
			required: false,
		};
		if ( type === 'repeater' ) {
			field.fields = [
				{
					id: 'heading',
					name: __( 'Heading', 'advercio-story-studio' ),
					type: 'text',
					role: 'title',
				},
				{
					id: 'body',
					name: __( 'Text', 'advercio-story-studio' ),
					type: 'richtext',
				},
			];
			field.role = 'chapters';
		}
		onChange( [ ...fields, field ] );
		setName( '' );
	};
	return (
		<>
			<ul className="ass-field-list">
				{ fields.map( ( f, i ) => (
					<FieldEditor
						key={ f.id }
						field={ f }
						types={ types }
						inRepeater={ inRepeater }
						used={ used.has( f.id ) }
						isFirst={ i === 0 }
						isLast={ i === fields.length - 1 }
						onChange={ ( next ) =>
							onChange(
								fields.map( ( x ) =>
									x.id === f.id ? next : x
								)
							)
						}
						onRemove={ () =>
							onChange( fields.filter( ( x ) => x.id !== f.id ) )
						}
						onMove={ ( d ) => {
							const n = [ ...fields ];
							[ n[ i ], n[ i + d ] ] = [ n[ i + d ], n[ i ] ];
							onChange( n );
						} }
					/>
				) ) }
			</ul>
			<div className="ass-add-field">
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'New field label', 'advercio-story-studio' ) }
					value={ name }
					onChange={ setName }
					placeholder={ __(
						'e.g. Hero image',
						'advercio-story-studio'
					) }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Type', 'advercio-story-studio' ) }
					value={ type }
					options={ typeOptions }
					onChange={ setType }
				/>
				<Button
					variant="secondary"
					disabled={ ! name.trim() }
					onClick={ add }
				>
					{ __( 'Add field', 'advercio-story-studio' ) }
				</Button>
			</div>
		</>
	);
}

export default function Fields( { doc, registry, onChange } ) {
	const used = usedRefs( doc );
	const unused = ( doc.placeholders || [] ).filter(
		( p ) => ! used.has( p.id )
	);
	return (
		<div className="ass-fields">
			<p className="ass-help">
				{ __(
					'Fields are the content slots story editors fill in. Bind elements to fields in the Inspector (Content tab).',
					'advercio-story-studio'
				) }
			</p>
			{ unused.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %s list */ __(
							'Not displayed by any element yet: %s',
							'advercio-story-studio'
						),
						unused.map( ( p ) => p.name ).join( ', ' )
					) }
				</Notice>
			) }
			<FieldList
				fields={ doc.placeholders || [] }
				types={ registry.elements.placeholderTypes }
				used={ used }
				onChange={ ( placeholders ) =>
					onChange( { ...doc, placeholders } )
				}
			/>
		</div>
	);
}
