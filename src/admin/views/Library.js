import { useEffect, useState, useCallback } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	SelectControl,
	SearchControl,
	Modal,
	TextControl,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	Notice,
} from '@wordpress/components';
import { get, post, del, viewUrl, errorMessage } from '../api';
import {
	Page,
	Loading,
	ErrorNotice,
	Badge,
	can,
	formatDate,
	Empty,
	ConfirmButton,
	LinkButton,
} from '../components/common';
import PreviewFrame from '../components/PreviewFrame';
import { CATEGORIES, categoryLabel, SOURCE_LABELS } from '../lib/categories';

const FILTERS = [
	{ value: 'all', label: __( 'All', 'advercio-story-studio' ) },
	{ value: 'favorites', label: __( 'Favourites', 'advercio-story-studio' ) },
	{ value: 'recent', label: __( 'Recently used', 'advercio-story-studio' ) },
	{ value: 'starter', label: __( 'Starter', 'advercio-story-studio' ) },
	{ value: 'mine', label: __( 'Custom', 'advercio-story-studio' ) },
	{ value: 'imported', label: __( 'Imported', 'advercio-story-studio' ) },
	{ value: 'archived', label: __( 'Archived', 'advercio-story-studio' ) },
];

function PreviewModal( { template, onClose } ) {
	const [ output, setOutput ] = useState( null );
	const [ device, setDevice ] = useState( 'desktop' );
	const [ error, setError ] = useState( null );
	useEffect( () => {
		post( '/preview', { templateId: template.id } ).then(
			setOutput,
			setError
		);
	}, [ template.id ] );
	return (
		<Modal title={ template.name } onRequestClose={ onClose } isFullScreen>
			<div className="ass-device-switch">
				{ [ 'desktop', 'tablet', 'mobile' ].map( ( d ) => (
					<Button
						key={ d }
						isPressed={ device === d }
						onClick={ () => setDevice( d ) }
					>
						{
							{
								desktop: __(
									'Desktop',
									'advercio-story-studio'
								),
								tablet: __( 'Tablet', 'advercio-story-studio' ),
								mobile: __( 'Mobile', 'advercio-story-studio' ),
							}[ d ]
						}
					</Button>
				) ) }
			</div>
			<ErrorNotice error={ error } />
			{ output ? (
				<PreviewFrame
					output={ output }
					device={ device }
					title={ template.name }
				/>
			) : (
				! error && <Loading />
			) }
		</Modal>
	);
}

function VersionsModal( { template, onClose, onRestored } ) {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( null );
	useEffect( () => {
		get( `/templates/${ template.id }` ).then( setData, setError );
	}, [ template.id ] );
	return (
		<Modal
			title={ sprintf(
				/* translators: %s template name */ __(
					'Versions of %s',
					'advercio-story-studio'
				),
				template.name
			) }
			onRequestClose={ onClose }
		>
			<ErrorNotice error={ error } />
			{ ! data && ! error && <Loading /> }
			{ data && (
				<table className="widefat striped">
					<thead>
						<tr>
							<th>
								{ __( 'Version', 'advercio-story-studio' ) }
							</th>
							<th>{ __( 'Saved', 'advercio-story-studio' ) }</th>
							<th>{ __( 'Note', 'advercio-story-studio' ) }</th>
							<th />
						</tr>
					</thead>
					<tbody>
						{ data.versions.map( ( v ) => (
							<tr key={ v.version }>
								<td>
									<code>{ v.version }</code>{ ' ' }
									{ v.version === data.summary.version && (
										<Badge tone="success">
											{ __(
												'current',
												'advercio-story-studio'
											) }
										</Badge>
									) }
								</td>
								<td>{ formatDate( v.created ) }</td>
								<td>{ v.note }</td>
								<td>
									{ can( 'design' ) &&
										v.version !== data.summary.version && (
											<ConfirmButton
												variant="secondary"
												size="small"
												title={ __(
													'Restore version',
													'advercio-story-studio'
												) }
												message={ sprintf(
													/* translators: %s version */
													__(
														'Restore version %s? It is saved as a new version; nothing is lost. Existing stories keep their own copy until you migrate them.',
														'advercio-story-studio'
													),
													v.version
												) }
												confirmLabel={ __(
													'Restore',
													'advercio-story-studio'
												) }
												onConfirm={ () =>
													post(
														`/templates/${ template.id }/restore`,
														{ version: v.version }
													).then( onRestored )
												}
											>
												{ __(
													'Restore',
													'advercio-story-studio'
												) }
											</ConfirmButton>
										) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }
		</Modal>
	);
}

function RenameModal( { template, onClose, onDone, mode } ) {
	const [ name, setName ] = useState(
		mode === 'duplicate'
			? sprintf(
					/* translators: %s name */ __(
						'%s (copy)',
						'advercio-story-studio'
					),
					template.name
			  )
			: template.name
	);
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const submit = async ( e ) => {
		e.preventDefault();
		setBusy( true );
		setError( null );
		try {
			const r = await post(
				`/templates/${ template.id }/${
					mode === 'duplicate' ? 'duplicate' : 'rename'
				}`,
				{ name }
			);
			onDone( r );
		} catch ( err ) {
			setError( errorMessage( err ) );
		} finally {
			setBusy( false );
		}
	};
	return (
		<Modal
			title={
				mode === 'duplicate'
					? __( 'Duplicate template', 'advercio-story-studio' )
					: __( 'Rename template', 'advercio-story-studio' )
			}
			onRequestClose={ onClose }
			size="small"
		>
			<form onSubmit={ submit }>
				<ErrorNotice error={ error } />
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'Name', 'advercio-story-studio' ) }
					value={ name }
					onChange={ setName }
					required
				/>
				<div className="ass-modal-actions">
					<Button variant="tertiary" onClick={ onClose }>
						{ __( 'Cancel', 'advercio-story-studio' ) }
					</Button>
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy || ! name.trim() }
					>
						{ mode === 'duplicate'
							? __( 'Duplicate', 'advercio-story-studio' )
							: __( 'Rename', 'advercio-story-studio' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

function TemplateCard( { t, reload, setModal, setNotice } ) {
	const act = ( promise, message ) =>
		promise.then(
			() => {
				setNotice( { status: 'success', message } );
				reload();
			},
			( e ) =>
				setNotice( { status: 'error', message: errorMessage( e ) } )
		);
	const exportAs = async ( format ) => {
		try {
			const r = await get( `/templates/${ t.id }` );
			window.location.href = r.export[ format ];
		} catch ( e ) {
			setNotice( { status: 'error', message: errorMessage( e ) } );
		}
	};
	const archived = t.status === 'archived';
	return (
		<div className={ 'ass-card' + ( archived ? ' is-archived' : '' ) }>
			<button
				type="button"
				className="ass-card__thumb"
				onClick={ () => setModal( { type: 'preview', t } ) }
				aria-label={ sprintf(
					/* translators: %s name */ __(
						'Preview %s',
						'advercio-story-studio'
					),
					t.name
				) }
			>
				{ t.thumbnail ? (
					<img src={ t.thumbnail } alt="" />
				) : (
					<span className="ass-card__palette">
						{ ( t.colors.length ? t.colors : [ '#ddd' ] ).map(
							( c, i ) => (
								<i key={ i } style={ { background: c } } />
							)
						) }
					</span>
				) }
			</button>
			<div className="ass-card__body">
				<div className="ass-card__title">
					<h3>{ t.name }</h3>
					<Button
						icon={ t.favorite ? 'star-filled' : 'star-empty' }
						label={
							t.favorite
								? __(
										'Remove from favourites',
										'advercio-story-studio'
								  )
								: __(
										'Add to favourites',
										'advercio-story-studio'
								  )
						}
						onClick={ () =>
							act(
								post( `/templates/${ t.id }/favorite`, {
									favorite: ! t.favorite,
								} ),
								t.favorite
									? __(
											'Removed from favourites.',
											'advercio-story-studio'
									  )
									: __(
											'Added to favourites.',
											'advercio-story-studio'
									  )
							)
						}
						size="small"
					/>
				</div>
				<p className="ass-card__meta">
					<Badge>{ SOURCE_LABELS[ t.source ] || t.source }</Badge>{ ' ' }
					<Badge tone="info">{ categoryLabel( t.category ) }</Badge>{ ' ' }
					<span className="ass-muted">v{ t.version }</span>
				</p>
				{ t.description && (
					<p className="ass-card__desc">{ t.description }</p>
				) }
				<p className="ass-muted ass-small">
					{ sprintf(
						/* translators: 1: sections, 2: placeholders, 3: stories */
						__(
							'%1$d sections · %2$d fields · used by %3$d stories',
							'advercio-story-studio'
						),
						t.sections,
						t.placeholders,
						t.usage
					) }
				</p>
			</div>
			<div className="ass-card__actions">
				{ can( 'create' ) && ! archived && (
					<LinkButton
						variant="primary"
						size="small"
						view="compose"
						params={ { template: t.id } }
					>
						{ __( 'Use', 'advercio-story-studio' ) }
					</LinkButton>
				) }
				{ can( 'design' ) && (
					<LinkButton
						variant="secondary"
						size="small"
						view="studio"
						params={ { id: t.id } }
					>
						{ __( 'Edit', 'advercio-story-studio' ) }
					</LinkButton>
				) }
				<DropdownMenu
					icon="ellipsis"
					label={ __( 'More actions', 'advercio-story-studio' ) }
				>
					{ ( { onClose } ) => (
						<>
							<MenuGroup>
								<MenuItem
									onClick={ () => {
										onClose();
										setModal( { type: 'preview', t } );
									} }
								>
									{ __( 'Preview', 'advercio-story-studio' ) }
								</MenuItem>
								<MenuItem
									onClick={ () => {
										onClose();
										setModal( { type: 'versions', t } );
									} }
								>
									{ __(
										'Version history',
										'advercio-story-studio'
									) }
								</MenuItem>
								{ can( 'design' ) && (
									<MenuItem
										onClick={ () => {
											onClose();
											setModal( {
												type: 'duplicate',
												t,
											} );
										} }
									>
										{ __(
											'Duplicate',
											'advercio-story-studio'
										) }
									</MenuItem>
								) }
								{ can( 'design' ) && (
									<MenuItem
										onClick={ () => {
											onClose();
											setModal( { type: 'rename', t } );
										} }
									>
										{ __(
											'Rename',
											'advercio-story-studio'
										) }
									</MenuItem>
								) }
							</MenuGroup>
							<MenuGroup
								label={ __(
									'Export',
									'advercio-story-studio'
								) }
							>
								<MenuItem
									onClick={ () => {
										onClose();
										exportAs( 'zip' );
									} }
								>
									{ __(
										'Download ZIP package',
										'advercio-story-studio'
									) }
								</MenuItem>
								<MenuItem
									onClick={ () => {
										onClose();
										exportAs( 'json' );
									} }
								>
									{ __(
										'Download JSON package',
										'advercio-story-studio'
									) }
								</MenuItem>
							</MenuGroup>
							{ can( 'manage' ) && (
								<MenuGroup>
									<MenuItem
										onClick={ () => {
											onClose();
											act(
												post(
													`/templates/${ t.id }/archive`,
													{ archived: ! archived }
												),
												archived
													? __(
															'Template restored.',
															'advercio-story-studio'
													  )
													: __(
															'Template archived. Existing stories are not affected.',
															'advercio-story-studio'
													  )
											);
										} }
									>
										{ archived
											? __(
													'Restore from archive',
													'advercio-story-studio'
											  )
											: __(
													'Archive',
													'advercio-story-studio'
											  ) }
									</MenuItem>
									<MenuItem
										isDestructive
										onClick={ () => {
											onClose();
											setModal( { type: 'delete', t } );
										} }
									>
										{ __(
											'Delete…',
											'advercio-story-studio'
										) }
									</MenuItem>
								</MenuGroup>
							) }
						</>
					) }
				</DropdownMenu>
			</div>
		</div>
	);
}

function DeleteModal( { t, onClose, onDeleted } ) {
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const blocked = t.usage > 0;
	return (
		<Modal
			title={ __( 'Delete template', 'advercio-story-studio' ) }
			onRequestClose={ onClose }
			size="small"
		>
			{ blocked ? (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %d stories */
						__(
							'This template is used by %d stories, so it cannot be deleted. Archive it instead, or move those stories to another template first.',
							'advercio-story-studio'
						),
						t.usage
					) }
				</Notice>
			) : (
				<p>
					{ sprintf(
						/* translators: %s template */
						__(
							'Permanently delete "%s" and its version history? This cannot be undone. Export it first if you may need it again.',
							'advercio-story-studio'
						),
						t.name
					) }
				</p>
			) }
			<ErrorNotice error={ error } />
			<div className="ass-modal-actions">
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Cancel', 'advercio-story-studio' ) }
				</Button>
				{ ! blocked && (
					<Button
						variant="primary"
						isDestructive
						isBusy={ busy }
						disabled={ busy }
						onClick={ async () => {
							setBusy( true );
							try {
								await del( `/templates/${ t.id }` );
								onDeleted();
							} catch ( e ) {
								setError( errorMessage( e ) );
							} finally {
								setBusy( false );
							}
						} }
					>
						{ __( 'Delete permanently', 'advercio-story-studio' ) }
					</Button>
				) }
			</div>
		</Modal>
	);
}

export default function Library() {
	const [ filter, setFilter ] = useState( 'all' );
	const [ category, setCategory ] = useState( '' );
	const [ search, setSearch ] = useState( '' );
	const [ list, setList ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ modal, setModal ] = useState( null );
	const [ notice, setNotice ] = useState( null );

	const reload = useCallback( () => {
		setError( null );
		get( '/templates', { filter, category, search } ).then(
			setList,
			setError
		);
	}, [ filter, category, search ] );

	useEffect( () => {
		const t = window.setTimeout( reload, search ? 250 : 0 );
		return () => window.clearTimeout( t );
	}, [ reload, search ] );

	const close = () => setModal( null );

	return (
		<Page
			title={ __( 'Template Library', 'advercio-story-studio' ) }
			actions={
				<>
					{ can( 'design' ) && (
						<LinkButton variant="primary" view="studio">
							{ __( 'New template', 'advercio-story-studio' ) }
						</LinkButton>
					) }
					{ can( 'import' ) && (
						<LinkButton variant="secondary" view="import">
							{ __( 'Import', 'advercio-story-studio' ) }
						</LinkButton>
					) }
				</>
			}
		>
			<div className="ass-toolbar">
				<div className="ass-segmented" role="tablist">
					{ FILTERS.map( ( f ) => (
						<Button
							key={ f.value }
							isPressed={ filter === f.value }
							onClick={ () => setFilter( f.value ) }
							role="tab"
							aria-selected={ filter === f.value }
						>
							{ f.label }
						</Button>
					) ) }
				</div>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Category', 'advercio-story-studio' ) }
					hideLabelFromVision
					value={ category }
					options={ [
						{
							value: '',
							label: __(
								'All categories',
								'advercio-story-studio'
							),
						},
						...CATEGORIES,
					] }
					onChange={ setCategory }
				/>
				<SearchControl
					__nextHasNoMarginBottom
					value={ search }
					onChange={ setSearch }
					placeholder={ __(
						'Search templates',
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
			<ErrorNotice error={ error } onRetry={ reload } />
			{ ! list && ! error && <Loading /> }
			{ list && list.length === 0 && (
				<Empty
					title={ __(
						'No templates match',
						'advercio-story-studio'
					) }
				>
					{ __(
						'Try another filter, create a template in the Studio, or import a package.',
						'advercio-story-studio'
					) }
				</Empty>
			) }
			{ list && list.length > 0 && (
				<div className="ass-cards">
					{ list.map( ( t ) => (
						<TemplateCard
							key={ t.id }
							t={ t }
							reload={ reload }
							setModal={ setModal }
							setNotice={ setNotice }
						/>
					) ) }
				</div>
			) }
			{ modal?.type === 'preview' && (
				<PreviewModal template={ modal.t } onClose={ close } />
			) }
			{ modal?.type === 'versions' && (
				<VersionsModal
					template={ modal.t }
					onClose={ close }
					onRestored={ () => {
						close();
						setNotice( {
							status: 'success',
							message: __(
								'Version restored as a new version.',
								'advercio-story-studio'
							),
						} );
						reload();
					} }
				/>
			) }
			{ ( modal?.type === 'rename' || modal?.type === 'duplicate' ) && (
				<RenameModal
					template={ modal.t }
					mode={ modal.type }
					onClose={ close }
					onDone={ ( r ) => {
						close();
						if ( modal.type === 'duplicate' ) {
							window.location.href = viewUrl( 'studio', {
								id: r.id,
							} );
							return;
						}
						reload();
					} }
				/>
			) }
			{ modal?.type === 'delete' && (
				<DeleteModal
					t={ modal.t }
					onClose={ close }
					onDeleted={ () => {
						close();
						setNotice( {
							status: 'success',
							message: __(
								'Template deleted.',
								'advercio-story-studio'
							),
						} );
						reload();
					} }
				/>
			) }
		</Page>
	);
}
