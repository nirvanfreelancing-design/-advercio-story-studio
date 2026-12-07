/**
 * Media Manager: browse the image library and edit alt text, captions and
 * the Story Studio credit/source fields used in story captions.
 */
import { useEffect, useState, useCallback } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import {
	CheckboxControl,
	Button,
	SearchControl,
	TextControl,
	Notice,
	Modal,
} from '@wordpress/components';
import { Page, Loading, ErrorNotice, Empty } from '../components/common';
import { errorMessage } from '../api';

const PER_PAGE = 40;

function Editor( { item, onClose, onSaved } ) {
	const [ alt, setAlt ] = useState( item.alt_text || '' );
	const [ caption, setCaption ] = useState(
		( item.caption?.raw ?? item.caption?.rendered ?? '' )
			.replace( /<[^>]+>/g, '' )
			.trim()
	);
	const [ credit, setCredit ] = useState( item.meta?._ass_credit || '' );
	const [ source, setSource ] = useState( item.meta?._ass_source || '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	return (
		<Modal
			title={
				item.title?.rendered || __( 'Image', 'advercio-story-studio' )
			}
			onRequestClose={ onClose }
		>
			<div className="ass-media-editor">
				<img
					src={
						item.media_details?.sizes?.medium_large?.source_url ||
						item.source_url
					}
					alt={ alt }
				/>
				<div>
					<ErrorNotice error={ error } />
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Alt text', 'advercio-story-studio' ) }
						help={ __(
							'Describe the image for people using screen readers.',
							'advercio-story-studio'
						) }
						value={ alt }
						onChange={ setAlt }
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Caption', 'advercio-story-studio' ) }
						value={ caption }
						onChange={ setCaption }
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __(
							'Credit (photographer / agency)',
							'advercio-story-studio'
						) }
						value={ credit }
						onChange={ setCredit }
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __(
							'Source (archive, collection)',
							'advercio-story-studio'
						) }
						value={ source }
						onChange={ setSource }
					/>
					<div className="ass-modal-actions">
						<Button variant="tertiary" onClick={ onClose }>
							{ __( 'Cancel', 'advercio-story-studio' ) }
						</Button>
						<Button
							variant="primary"
							isBusy={ busy }
							disabled={ busy }
							onClick={ async () => {
								setBusy( true );
								try {
									const r = await apiFetch( {
										path: `/wp/v2/media/${ item.id }`,
										method: 'POST',
										data: {
											alt_text: alt,
											caption,
											meta: {
												_ass_credit: credit,
												_ass_source: source,
											},
										},
									} );
									onSaved( r );
								} catch ( e ) {
									setError( errorMessage( e ) );
									setBusy( false );
								}
							} }
						>
							{ __( 'Save', 'advercio-story-studio' ) }
						</Button>
					</div>
				</div>
			</div>
		</Modal>
	);
}

export default function Media() {
	const [ search, setSearch ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ items, setItems ] = useState( null );
	const [ total, setTotal ] = useState( 0 );
	const [ error, setError ] = useState( null );
	const [ editing, setEditing ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ missingOnly, setMissingOnly ] = useState( false );

	const load = useCallback( () => {
		setError( null );
		const q = new URLSearchParams( {
			media_type: 'image',
			per_page: PER_PAGE,
			page,
			context: 'edit',
			_fields: 'id,source_url,alt_text,caption,title,meta,media_details',
		} );
		if ( search ) {
			q.set( 'search', search );
		}
		apiFetch( { path: `/wp/v2/media?${ q }`, parse: false } )
			.then( async ( res ) => {
				setTotal( Number( res.headers.get( 'X-WP-Total' ) ) || 0 );
				setItems( await res.json() );
			} )
			.catch( setError );
	}, [ search, page ] );

	useEffect( () => {
		const t = window.setTimeout( load, search ? 300 : 0 );
		return () => window.clearTimeout( t );
	}, [ load, search ] );

	const shown = ( items || [] ).filter(
		( i ) => ! missingOnly || ! i.alt_text
	);
	const pages = Math.max( 1, Math.ceil( total / PER_PAGE ) );

	return (
		<Page
			title={ __( 'Media', 'advercio-story-studio' ) }
			subtitle={ __(
				'Keep alt text, captions and credits complete. Credits and sources appear in story captions.',
				'advercio-story-studio'
			) }
		>
			<div className="ass-toolbar">
				<SearchControl
					__nextHasNoMarginBottom
					value={ search }
					onChange={ ( v ) => {
						setSearch( v );
						setPage( 1 );
					} }
					placeholder={ __(
						'Search images',
						'advercio-story-studio'
					) }
				/>
				<CheckboxControl
					__nextHasNoMarginBottom
					checked={ missingOnly }
					onChange={ setMissingOnly }
					label={ __(
						'Only images without alt text',
						'advercio-story-studio'
					) }
				/>
			</div>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }
			<ErrorNotice
				error={ error && errorMessage( error ) }
				onRetry={ load }
			/>
			{ ! items && ! error && <Loading /> }
			{ items && shown.length === 0 && (
				<Empty
					title={ __( 'No images found', 'advercio-story-studio' ) }
				/>
			) }
			<div className="ass-media-grid">
				{ shown.map( ( i ) => (
					<button
						type="button"
						key={ i.id }
						className="ass-media-item"
						onClick={ () => setEditing( i ) }
					>
						<img
							src={
								i.media_details?.sizes?.medium?.source_url ||
								i.source_url
							}
							alt={ i.alt_text || '' }
							loading="lazy"
						/>
						<span className="ass-media-item__meta">
							{ ! i.alt_text && (
								<span className="ass-badge ass-badge--warning">
									{ __( 'no alt', 'advercio-story-studio' ) }
								</span>
							) }
							{ i.meta?._ass_credit && (
								<span className="ass-small">
									© { i.meta._ass_credit }
								</span>
							) }
						</span>
					</button>
				) ) }
			</div>
			{ pages > 1 && (
				<div className="ass-pager">
					<Button
						variant="secondary"
						disabled={ page <= 1 }
						onClick={ () => setPage( page - 1 ) }
					>
						{ __( 'Previous', 'advercio-story-studio' ) }
					</Button>
					<span>
						{ sprintf(
							/* translators: 1 page, 2 pages */ __(
								'Page %1$d of %2$d',
								'advercio-story-studio'
							),
							page,
							pages
						) }
					</span>
					<Button
						variant="secondary"
						disabled={ page >= pages }
						onClick={ () => setPage( page + 1 ) }
					>
						{ __( 'Next', 'advercio-story-studio' ) }
					</Button>
				</div>
			) }
			{ editing && (
				<Editor
					item={ editing }
					onClose={ () => setEditing( null ) }
					onSaved={ ( r ) => {
						setEditing( null );
						setItems( ( list ) =>
							list.map( ( x ) =>
								x.id === r.id ? { ...x, ...r } : x
							)
						);
						setNotice( {
							status: 'success',
							message: __(
								'Image details saved.',
								'advercio-story-studio'
							),
						} );
					} }
				/>
			) }
		</Page>
	);
}
