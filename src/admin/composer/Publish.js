/**
 * Post settings, readiness checklist, template updates and publishing.
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	PanelBody,
	TextControl,
	TextareaControl,
	SelectControl,
	CheckboxControl,
	Notice,
	FormTokenField,
} from '@wordpress/components';
import { get, post, errorMessage } from '../api';
import { ErrorNotice, Badge, ConfirmButton } from '../components/common';
import { MediaButton } from '../components/media';

function Migration( { postId, data, onMigrated } ) {
	const [ preview, setPreview ] = useState( null );
	const [ error, setError ] = useState( null );
	const story = data.story;
	const outdated =
		data.latestVersion && story.template.version !== data.latestVersion;
	useEffect( () => {
		if ( outdated ) {
			get( `/stories/${ postId }/migration` ).then(
				setPreview,
				setError
			);
		}
	}, [ postId, outdated ] );
	return (
		<PanelBody
			title={ __( 'Template version', 'advercio-story-studio' ) }
			initialOpen={ !! outdated }
		>
			<p>
				{ sprintf(
					/* translators: 1 template, 2 version */
					__(
						'This story uses %1$s v%2$s.',
						'advercio-story-studio'
					),
					data.templateName || story.snapshot.name,
					story.template.version
				) }{ ' ' }
				{ ! data.latestVersion && (
					<Badge tone="warning">
						{ __(
							'The template has been deleted; the story keeps its own copy.',
							'advercio-story-studio'
						) }
					</Badge>
				) }
			</p>
			{ outdated && (
				<>
					<Notice status="info" isDismissible={ false }>
						{ sprintf(
							/* translators: %s version */ __(
								'Version %s of the template is available. Your story will not change unless you update it.',
								'advercio-story-studio'
							),
							data.latestVersion
						) }
					</Notice>
					<ErrorNotice error={ error && errorMessage( error ) } />
					{ preview?.ok && (
						<ul className="ass-diff">
							<li>
								{ __(
									'Content kept:',
									'advercio-story-studio'
								) }{ ' ' }
								{ preview.valuesKept.length }
							</li>
							{ preview.valuesOrphaned.length > 0 && (
								<li>
									<strong>
										{ __(
											'Content without a place in the new version (kept aside, restorable):',
											'advercio-story-studio'
										) }
									</strong>{ ' ' }
									{ preview.valuesOrphaned.join( ', ' ) }
								</li>
							) }
							{ preview.placeholders.added.length > 0 && (
								<li>
									{ __(
										'New fields:',
										'advercio-story-studio'
									) }{ ' ' }
									{ preview.placeholders.added.join( ', ' ) }
								</li>
							) }
							{ preview.overridesLost.length > 0 && (
								<li>
									{ __(
										'Design tweaks that no longer apply:',
										'advercio-story-studio'
									) }{ ' ' }
									{ preview.overridesLost.length }
								</li>
							) }
						</ul>
					) }
					<ConfirmButton
						variant="secondary"
						title={ __(
							'Update to the latest template version',
							'advercio-story-studio'
						) }
						message={ __(
							'The story will use the new design. You can roll back to the previous version afterwards.',
							'advercio-story-studio'
						) }
						confirmLabel={ __( 'Update', 'advercio-story-studio' ) }
						onConfirm={ () =>
							post( `/stories/${ postId }/migrate`, {} ).then(
								onMigrated,
								( e ) => setError( e )
							)
						}
					>
						{ __( 'Update template…', 'advercio-story-studio' ) }
					</ConfirmButton>
				</>
			) }
			{ story.previous && (
				<ConfirmButton
					variant="tertiary"
					title={ __( 'Roll back', 'advercio-story-studio' ) }
					message={ sprintf(
						/* translators: %s version */ __(
							'Return this story to template version %s with the content it had before the last update?',
							'advercio-story-studio'
						),
						story.previous.template?.version || ''
					) }
					confirmLabel={ __( 'Roll back', 'advercio-story-studio' ) }
					onConfirm={ () =>
						post( `/stories/${ postId }/rollback`, {} ).then(
							onMigrated,
							( e ) => setError( e )
						)
					}
				>
					{ __(
						'Roll back last template update…',
						'advercio-story-studio'
					) }
				</ConfirmButton>
			) }
		</PanelBody>
	);
}

export default function Publish( {
	postId,
	data,
	fields,
	setFields,
	status,
	onPublished,
	onReload,
	saveNow,
} ) {
	const p = data.post;
	const [ categories, setCategories ] = useState( [] );
	const [ force, setForce ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ featuredUrl, setFeaturedUrl ] = useState( '' );
	useEffect( () => {
		if ( p.type === 'post' ) {
			apiFetch( {
				path: '/wp/v2/categories?per_page=100&_fields=id,name',
			} ).then( setCategories, () => {} );
		}
	}, [ p.type ] );
	useEffect( () => {
		if ( fields.featuredImage ) {
			apiFetch( {
				path: `/wp/v2/media/${ fields.featuredImage }?_fields=source_url`,
			} ).then(
				( m ) => setFeaturedUrl( m.source_url ),
				() => {}
			);
		}
	}, [ fields.featuredImage ] );
	const set = ( k ) => ( v ) => setFields( { ...fields, [ k ]: v } );
	const missing = status?.missingRequired || [];

	const publish = async ( newStatus ) => {
		setBusy( true );
		setError( null );
		try {
			await saveNow();
			const r = await post( `/stories/${ postId }/publish`, {
				status: newStatus,
				post: fields,
				force,
			} );
			onPublished( r );
		} catch ( e ) {
			setError(
				e.data?.missing
					? errorMessage( e ) +
							' ' +
							e.data.missing.map( ( m ) => m.name ).join( ', ' )
					: errorMessage( e )
			);
		} finally {
			setBusy( false );
		}
	};
	const scheduled = fields.date && new Date( fields.date ) > new Date();
	let publishLabel = __( 'Publish', 'advercio-story-studio' );
	if ( p.status === 'publish' ) {
		publishLabel = __( 'Update published story', 'advercio-story-studio' );
	} else if ( scheduled ) {
		publishLabel = __( 'Schedule', 'advercio-story-studio' );
	}

	return (
		<div className="ass-publish">
			<PanelBody
				title={ __( 'Readiness', 'advercio-story-studio' ) }
				initialOpen
			>
				{ missing.length === 0 ? (
					<Notice status="success" isDismissible={ false }>
						{ __(
							'All required fields are filled in.',
							'advercio-story-studio'
						) }
					</Notice>
				) : (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'Required fields still empty:',
							'advercio-story-studio'
						) }{ ' ' }
						{ missing.map( ( m ) => m.name ).join( ', ' ) }
					</Notice>
				) }
				{ status?.emptyOptional?.length > 0 && (
					<p className="ass-muted ass-small">
						{ __(
							'Optional and empty (hidden on the page):',
							'advercio-story-studio'
						) }{ ' ' }
						{ status.emptyOptional
							.map( ( m ) => m.name )
							.join( ', ' ) }
					</p>
				) }
				{ status?.problems?.map( ( pr, i ) => (
					<Notice key={ i } status="warning" isDismissible={ false }>
						{ pr }
					</Notice>
				) ) }
			</PanelBody>
			<PanelBody
				title={ __( 'Post', 'advercio-story-studio' ) }
				initialOpen
			>
				<TextControl
					__nextHasNoMarginBottom
					label={ __(
						'Post title (defaults to the story title)',
						'advercio-story-studio'
					) }
					value={ fields.title ?? '' }
					onChange={ set( 'title' ) }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __(
						'Excerpt (defaults to the subtitle)',
						'advercio-story-studio'
					) }
					value={ fields.excerpt ?? '' }
					onChange={ set( 'excerpt' ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'URL slug', 'advercio-story-studio' ) }
					value={ fields.slug ?? '' }
					onChange={ set( 'slug' ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					type="datetime-local"
					label={ __(
						'Publish date (future date schedules)',
						'advercio-story-studio'
					) }
					value={ ( fields.date || '' ).slice( 0, 16 ) }
					onChange={ set( 'date' ) }
				/>
				{ p.type === 'post' && categories.length > 0 && (
					<fieldset className="ass-checklist">
						<legend>
							{ __( 'Categories', 'advercio-story-studio' ) }
						</legend>
						{ categories.map( ( c ) => (
							<CheckboxControl
								__nextHasNoMarginBottom
								key={ c.id }
								label={ c.name }
								checked={ ( fields.categories || [] ).includes(
									c.id
								) }
								onChange={ ( on ) =>
									set( 'categories' )(
										on
											? [
													...( fields.categories ||
														[] ),
													c.id,
											  ]
											: (
													fields.categories || []
											  ).filter( ( x ) => x !== c.id )
									)
								}
							/>
						) ) }
					</fieldset>
				) }
				{ p.type === 'post' && (
					<FormTokenField
						__nextHasNoMarginBottom
						label={ __( 'Tags', 'advercio-story-studio' ) }
						value={ fields.tags || [] }
						onChange={ set( 'tags' ) }
					/>
				) }
				<div className="ass-featured">
					<span className="ass-field-label">
						{ __(
							'Featured image (defaults to the hero image)',
							'advercio-story-studio'
						) }
					</span>
					{ featuredUrl && fields.featuredImage ? (
						<img src={ featuredUrl } alt="" />
					) : null }
					<MediaButton
						onSelect={ ( a ) => {
							set( 'featuredImage' )( a.id );
							setFeaturedUrl( a.url );
						} }
					>
						{ __(
							'Choose featured image',
							'advercio-story-studio'
						) }
					</MediaButton>
					{ !! fields.featuredImage && (
						<Button
							variant="link"
							isDestructive
							onClick={ () => set( 'featuredImage' )( 0 ) }
						>
							{ __( 'Remove', 'advercio-story-studio' ) }
						</Button>
					) }
				</div>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Display', 'advercio-story-studio' ) }
					value={ fields.displayMode ?? '' }
					options={ [
						{
							value: '',
							label: __(
								'Site default',
								'advercio-story-studio'
							),
						},
						{
							value: 'canvas',
							label: __(
								'Full-width canvas (theme header and footer kept)',
								'advercio-story-studio'
							),
						},
						{
							value: 'content',
							label: __(
								'Inside the theme’s content area',
								'advercio-story-studio'
							),
						},
					] }
					onChange={ set( 'displayMode' ) }
				/>
			</PanelBody>
			<PanelBody
				title={ __( 'Search & social', 'advercio-story-studio' ) }
				initialOpen={ false }
			>
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'SEO title', 'advercio-story-studio' ) }
					value={ fields.seoTitle ?? '' }
					onChange={ set( 'seoTitle' ) }
					help={ __(
						'Used as the page title if no SEO plugin is active; copied to Yoast SEO or Rank Math when one is (only if filled in).',
						'advercio-story-studio'
					) }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Meta description', 'advercio-story-studio' ) }
					value={ fields.seoDescription ?? '' }
					onChange={ set( 'seoDescription' ) }
					help={ sprintf(
						/* translators: %d characters */ __(
							'%d characters (aim for 120–160).',
							'advercio-story-studio'
						),
						( fields.seoDescription || '' ).length
					) }
				/>
			</PanelBody>
			<Migration
				postId={ postId }
				data={ data }
				onMigrated={ onReload }
			/>
			<div className="ass-publish__actions">
				<ErrorNotice error={ error } />
				{ missing.length > 0 && p.canPublish && (
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __(
							'Publish anyway with empty required fields',
							'advercio-story-studio'
						) }
						checked={ force }
						onChange={ setForce }
					/>
				) }
				<p className="ass-muted">
					{ __( 'Status:', 'advercio-story-studio' ) }{ ' ' }
					<Badge
						tone={ p.status === 'publish' ? 'success' : 'neutral' }
					>
						{ p.status }
					</Badge>{ ' ' }
					{ p.previewLink && (
						<a
							href={ p.previewLink }
							target="_blank"
							rel="noreferrer"
						>
							{ __( 'Preview on site', 'advercio-story-studio' ) }{ ' ' }
							↗
						</a>
					) }{ ' ' }
					{ p.status === 'publish' && (
						<a href={ p.link } target="_blank" rel="noreferrer">
							{ __( 'View', 'advercio-story-studio' ) } ↗
						</a>
					) }
				</p>
				<div className="ass-button-row">
					{ p.canPublish ? (
						<Button
							variant="primary"
							isBusy={ busy }
							disabled={
								busy || ( missing.length > 0 && ! force )
							}
							onClick={ () =>
								publish( scheduled ? 'future' : 'publish' )
							}
						>
							{ publishLabel }
						</Button>
					) : (
						<Button
							variant="primary"
							isBusy={ busy }
							disabled={ busy }
							onClick={ () => publish( 'pending' ) }
						>
							{ __(
								'Submit for review',
								'advercio-story-studio'
							) }
						</Button>
					) }
					{ p.status !== 'draft' && (
						<Button
							variant="secondary"
							disabled={ busy }
							onClick={ () => publish( 'draft' ) }
						>
							{ __( 'Switch to draft', 'advercio-story-studio' ) }
						</Button>
					) }
				</div>
			</div>
		</div>
	);
}
