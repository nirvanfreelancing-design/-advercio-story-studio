/**
 * Story content form generated from the template's placeholders.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, PanelBody } from '@wordpress/components';
import ValueField from '../components/ValueField';
import { Badge } from '../components/common';
import { emptyValue, isEmpty } from '../lib/fields';

function FieldLabel( { p, value } ) {
	const empty = isEmpty( value ?? p.default );
	return (
		<span className="ass-field-title">
			{ p.name }
			{ p.required && empty && (
				<Badge tone="error">
					{ __( 'required', 'advercio-story-studio' ) }
				</Badge>
			) }
			{ ! p.required && empty && (
				<Badge>{ __( 'optional', 'advercio-story-studio' ) }</Badge>
			) }
			{ ! empty && <Badge tone="success">✓</Badge> }
		</span>
	);
}

function RepeaterField( { p, value, onChange, lang } ) {
	const items = Array.isArray( value ) ? value : [];
	const [ open, setOpen ] = useState( 0 );
	const titleField =
		p.fields.find( ( f ) => f.role === 'title' ) ||
		p.fields.find( ( f ) => f.type === 'text' );
	const setItem = ( i, next ) =>
		onChange( items.map( ( it, j ) => ( j === i ? next : it ) ) );
	const move = ( i, d ) => {
		const n = [ ...items ];
		[ n[ i ], n[ i + d ] ] = [ n[ i + d ], n[ i ] ];
		onChange( n );
		setOpen( i + d );
	};
	const max = p.validation?.maxItems;
	return (
		<div className="ass-repeater-editor">
			{ items.map( ( item, i ) => (
				<div
					key={ i }
					className={
						'ass-repeater-editor__item' +
						( open === i ? ' is-open' : '' )
					}
				>
					<div className="ass-repeater-editor__head">
						<button
							type="button"
							onClick={ () => setOpen( open === i ? -1 : i ) }
							aria-expanded={ open === i }
						>
							<span className="ass-repeater-editor__num">
								{ i + 1 }
							</span>{ ' ' }
							{ ( titleField && item[ titleField.id ] ) ||
								sprintf(
									/* translators: %d number */ __(
										'Item %d',
										'advercio-story-studio'
									),
									i + 1
								) }
						</button>
						<Button
							icon="arrow-up-alt2"
							size="small"
							label={ __( 'Move up', 'advercio-story-studio' ) }
							disabled={ i === 0 }
							onClick={ () => move( i, -1 ) }
						/>
						<Button
							icon="arrow-down-alt2"
							size="small"
							label={ __( 'Move down', 'advercio-story-studio' ) }
							disabled={ i === items.length - 1 }
							onClick={ () => move( i, 1 ) }
						/>
						<Button
							icon="admin-page"
							size="small"
							label={ __( 'Duplicate', 'advercio-story-studio' ) }
							disabled={ max && items.length >= max }
							onClick={ () =>
								onChange( [
									...items.slice( 0, i + 1 ),
									JSON.parse( JSON.stringify( item ) ),
									...items.slice( i + 1 ),
								] )
							}
						/>
						<Button
							icon="trash"
							size="small"
							isDestructive
							label={ __( 'Remove', 'advercio-story-studio' ) }
							onClick={ () =>
								onChange( items.filter( ( _, j ) => j !== i ) )
							}
						/>
					</div>
					{ open === i && (
						<div className="ass-repeater-editor__body">
							{ p.fields.map( ( f ) => (
								<div key={ f.id } className="ass-story-field">
									<ValueField
										type={ f.type }
										label={ f.name }
										value={
											item[ f.id ] ?? emptyValue( f.type )
										}
										lang={ lang }
										help={ f.description }
										onChange={ ( v ) =>
											setItem( i, {
												...item,
												[ f.id ]: v,
											} )
										}
									/>
								</div>
							) ) }
						</div>
					) }
				</div>
			) ) }
			<Button
				variant="secondary"
				disabled={ !! max && items.length >= max }
				onClick={ () => {
					onChange( [
						...items,
						Object.fromEntries(
							p.fields.map( ( f ) => [
								f.id,
								emptyValue( f.type ),
							] )
						),
					] );
					setOpen( items.length );
				} }
			>
				{ sprintf(
					/* translators: %s group name */ __(
						'Add to %s',
						'advercio-story-studio'
					),
					p.name
				) }
			</Button>
		</div>
	);
}

export default function FieldsForm( {
	story,
	values,
	onChange,
	lang,
	unassigned,
} ) {
	const placeholders = story.snapshot.placeholders.filter(
		( p ) => p.editable !== false
	);
	const set = ( id, v ) =>
		onChange( { ...values, [ id ]: v }, 'value:' + id );
	return (
		<div className="ass-fields-form">
			{ placeholders.map( ( p ) => (
				<PanelBody
					key={ p.id }
					title={ <FieldLabel p={ p } value={ values[ p.id ] } /> }
					initialOpen={ p.required || ! isEmpty( values[ p.id ] ) }
				>
					{ p.description && (
						<p className="ass-help">{ p.description }</p>
					) }
					{ p.type === 'repeater' ? (
						<RepeaterField
							p={ p }
							value={ values[ p.id ] }
							lang={ lang }
							onChange={ ( v ) => set( p.id, v ) }
						/>
					) : (
						<ValueField
							type={ p.type }
							label={ p.name }
							value={
								values[ p.id ] ??
								p.default ??
								emptyValue( p.type )
							}
							lang={ lang }
							onChange={ ( v ) => set( p.id, v ) }
						/>
					) }
				</PanelBody>
			) ) }
			{ unassigned?.length > 0 && (
				<PanelBody
					title={ sprintf(
						/* translators: %d count */ __(
							'Unplaced content (%d)',
							'advercio-story-studio'
						),
						unassigned.length
					) }
					initialOpen={ false }
				>
					<p className="ass-help">
						{ __(
							'These parts of the imported text were not placed in a field. Copy what you need into the fields above.',
							'advercio-story-studio'
						) }
					</p>
					<ol className="ass-unplaced">
						{ unassigned.map( ( b, i ) => (
							<li key={ i }>
								<Badge>{ b.type }</Badge>{ ' ' }
								<span lang={ lang || undefined }>
									{ b.text ||
										( b.html || '' )
											.replace( /<[^>]+>/g, ' ' )
											.slice( 0, 400 ) }
								</span>
							</li>
						) ) }
					</ol>
				</PanelBody>
			) }
		</div>
	);
}
