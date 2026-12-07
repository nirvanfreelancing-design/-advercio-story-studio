/**
 * WordPress media library picker (wp.media).
 */
import { useState } from '@wordpress/element';
import { Button, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/** Convert a wp.media attachment to an image value. */
export function attachmentToImage( a ) {
	const meta = a.meta || {};
	return {
		id: a.id,
		url: a.sizes?.large?.url || a.url,
		alt: a.alt || '',
		caption: a.caption || '',
		credit: meta._ass_credit || '',
		source: meta._ass_source || '',
		width: a.width,
		height: a.height,
	};
}

export function openMedia( {
	multiple = false,
	title,
	type = 'image',
	onSelect,
} ) {
	if ( ! window.wp?.media ) {
		// eslint-disable-next-line no-alert
		window.alert(
			__(
				'The media library is not available on this page.',
				'advercio-story-studio'
			)
		);
		return;
	}
	const frame = window.wp.media( {
		title: title || __( 'Choose media', 'advercio-story-studio' ),
		multiple: multiple ? 'add' : false,
		library: { type },
		button: { text: __( 'Use selected', 'advercio-story-studio' ) },
	} );
	frame.on( 'select', () => {
		const selection = frame.state().get( 'selection' ).toJSON();
		onSelect( multiple ? selection : selection[ 0 ] );
	} );
	frame.open();
}

export function MediaButton( {
	children,
	multiple,
	onSelect,
	type,
	...props
} ) {
	return (
		<Button
			variant="secondary"
			{ ...props }
			onClick={ () => openMedia( { multiple, type, onSelect } ) }
		>
			{ children ||
				__( 'Choose from Media Library', 'advercio-story-studio' ) }
		</Button>
	);
}

/**
 * Single image value editor: pick from the media library, then edit alt,
 * caption, credit, source and focal point (focal point is stored per story).
 */
export function ImageField( { label, value, onChange, details = true, help } ) {
	const img = value && typeof value === 'object' ? value : null;
	const set = ( k, v ) => onChange( { ...img, [ k ]: v } );
	const pickFocal = ( e ) => {
		const r = e.currentTarget.getBoundingClientRect();
		const x = Math.round( ( ( e.clientX - r.left ) / r.width ) * 100 );
		const y = Math.round( ( ( e.clientY - r.top ) / r.height ) * 100 );
		onChange( {
			...img,
			focalX: Math.max( 0, Math.min( 100, x ) ),
			focalY: Math.max( 0, Math.min( 100, y ) ),
		} );
	};
	return (
		<div className="ass-image-field">
			<span className="ass-field-label">{ label }</span>
			{ img?.url ? (
				<div className="ass-image-field__preview">
					{ /* eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-noninteractive-element-interactions */ }
					<img
						src={ img.url }
						alt={ img.alt || '' }
						onClick={ details ? pickFocal : undefined }
						title={
							details
								? __(
										'Click to set the focal point',
										'advercio-story-studio'
								  )
								: undefined
						}
					/>
					{ details && img.focalX !== undefined && (
						<span
							className="ass-focal"
							style={ {
								left: img.focalX + '%',
								top: img.focalY + '%',
							} }
						/>
					) }
				</div>
			) : (
				img?.asset && (
					<p className="ass-muted">
						{ __(
							'Bundled template image:',
							'advercio-story-studio'
						) }{ ' ' }
						<code>{ img.asset }</code>
					</p>
				)
			) }
			<div className="ass-button-row">
				<MediaButton
					onSelect={ ( a ) =>
						onChange( {
							...( img || {} ),
							...attachmentToImage( a ),
							asset: undefined,
						} )
					}
				>
					{ img
						? __( 'Replace', 'advercio-story-studio' )
						: __( 'Choose image', 'advercio-story-studio' ) }
				</MediaButton>
				{ img && (
					<Button
						variant="tertiary"
						isDestructive
						onClick={ () => onChange( null ) }
					>
						{ __( 'Remove', 'advercio-story-studio' ) }
					</Button>
				) }
			</div>
			{ details && img && (
				<div className="ass-image-field__meta">
					<TextControl
						__nextHasNoMarginBottom
						label={ __(
							'Alt text (describe the image)',
							'advercio-story-studio'
						) }
						value={ img.alt || '' }
						onChange={ ( v ) => set( 'alt', v ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Caption', 'advercio-story-studio' ) }
						value={ img.caption || '' }
						onChange={ ( v ) => set( 'caption', v ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Credit', 'advercio-story-studio' ) }
						value={ img.credit || '' }
						onChange={ ( v ) => set( 'credit', v ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Source', 'advercio-story-studio' ) }
						value={ img.source || '' }
						onChange={ ( v ) => set( 'source', v ) }
					/>
				</div>
			) }
			{ help && <p className="ass-help">{ help }</p> }
		</div>
	);
}

/** Ordered image list (gallery). */
export function GalleryField( { label, value, onChange } ) {
	const list = Array.isArray( value ) ? value : [];
	const [ open, setOpen ] = useState( null );
	return (
		<div className="ass-gallery-field">
			<span className="ass-field-label">{ label }</span>
			<div className="ass-gallery-field__grid">
				{ list.map( ( img, i ) => (
					<div
						key={ ( img.id || img.url || '' ) + i }
						className={
							'ass-gallery-field__item' +
							( open === i ? ' is-open' : '' )
						}
					>
						<button
							type="button"
							onClick={ () => setOpen( open === i ? null : i ) }
							aria-label={ __(
								'Edit image details',
								'advercio-story-studio'
							) }
						>
							<img src={ img.url } alt={ img.alt || '' } />
						</button>
						<div className="ass-gallery-field__tools">
							<Button
								icon="arrow-left-alt2"
								size="small"
								label={ __(
									'Move earlier',
									'advercio-story-studio'
								) }
								disabled={ i === 0 }
								onClick={ () => {
									const n = [ ...list ];
									[ n[ i - 1 ], n[ i ] ] = [
										n[ i ],
										n[ i - 1 ],
									];
									onChange( n );
								} }
							/>
							<Button
								icon="trash"
								size="small"
								label={ __(
									'Remove',
									'advercio-story-studio'
								) }
								onClick={ () =>
									onChange(
										list.filter( ( _, j ) => j !== i )
									)
								}
							/>
						</div>
					</div>
				) ) }
			</div>
			{ open !== null && list[ open ] && (
				<ImageField
					label={ __( 'Image details', 'advercio-story-studio' ) }
					value={ list[ open ] }
					onChange={ ( v ) =>
						v
							? onChange(
									list.map( ( x, j ) =>
										j === open ? v : x
									)
							  )
							: ( onChange(
									list.filter( ( _, j ) => j !== open )
							  ),
							  setOpen( null ) )
					}
				/>
			) }
			<MediaButton
				multiple
				onSelect={ ( items ) =>
					onChange( [ ...list, ...items.map( attachmentToImage ) ] )
				}
			>
				{ __( 'Add images', 'advercio-story-studio' ) }
			</MediaButton>
		</div>
	);
}
