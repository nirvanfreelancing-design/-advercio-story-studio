import { useEffect, useState, useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, SearchControl, Notice } from '@wordpress/components';
import { get, del, viewUrl, queryParam, errorMessage } from '../api';
import {
	Page,
	Loading,
	ErrorNotice,
	Badge,
	can,
	formatDate,
	Empty,
	LinkButton,
	ConfirmButton,
} from '../components/common';

const STATUS_TONE = { publish: 'success', pending: 'warning', future: 'info' };

const STATUSES = [
	{ value: '', label: __( 'All', 'advercio-story-studio' ) },
	{ value: 'draft', label: __( 'Drafts', 'advercio-story-studio' ) },
	{
		value: 'pending',
		label: __( 'Pending review', 'advercio-story-studio' ),
	},
	{ value: 'future', label: __( 'Scheduled', 'advercio-story-studio' ) },
	{ value: 'publish', label: __( 'Published', 'advercio-story-studio' ) },
];

export default function Stories() {
	const [ status, setStatus ] = useState( queryParam( 'status' ) || '' );
	const [ search, setSearch ] = useState( '' );
	const [ list, setList ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const reload = useCallback( () => {
		setError( null );
		get( '/stories', { status } ).then( setList, setError );
	}, [ status ] );
	useEffect( reload, [ reload ] );
	const shown = ( list || [] ).filter(
		( s ) =>
			! search ||
			( s.title + ' ' + s.templateName )
				.toLowerCase()
				.includes( search.toLowerCase() )
	);
	return (
		<Page
			title={ __( 'Stories', 'advercio-story-studio' ) }
			actions={
				can( 'create' ) && (
					<LinkButton variant="primary" view="compose">
						{ __( 'New story', 'advercio-story-studio' ) }
					</LinkButton>
				)
			}
		>
			<div className="ass-toolbar">
				<div className="ass-segmented">
					{ STATUSES.map( ( s ) => (
						<Button
							key={ s.value }
							isPressed={ status === s.value }
							onClick={ () => setStatus( s.value ) }
						>
							{ s.label }
						</Button>
					) ) }
				</div>
				<SearchControl
					__nextHasNoMarginBottom
					value={ search }
					onChange={ setSearch }
					placeholder={ __(
						'Search stories',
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
			{ list && shown.length === 0 && (
				<Empty
					title={ __(
						'No stories here yet',
						'advercio-story-studio'
					) }
				>
					{ __(
						'Create a story from a template, or use “Make visual story” on any post in the Posts list.',
						'advercio-story-studio'
					) }
				</Empty>
			) }
			{ shown.length > 0 && (
				<table className="widefat striped ass-table">
					<thead>
						<tr>
							<th>{ __( 'Title', 'advercio-story-studio' ) }</th>
							<th>
								{ __( 'Template', 'advercio-story-studio' ) }
							</th>
							<th>{ __( 'Status', 'advercio-story-studio' ) }</th>
							<th>{ __( 'Author', 'advercio-story-studio' ) }</th>
							<th>
								{ __( 'Modified', 'advercio-story-studio' ) }
							</th>
							<th>
								<span className="screen-reader-text">
									{ __( 'Actions', 'advercio-story-studio' ) }
								</span>
							</th>
						</tr>
					</thead>
					<tbody>
						{ shown.map( ( s ) => (
							<tr key={ s.id }>
								<td>
									<a
										href={ viewUrl( 'compose', {
											post: s.id,
										} ) }
									>
										<strong>
											{ s.title ||
												__(
													'(no title)',
													'advercio-story-studio'
												) }
										</strong>
									</a>
									<div className="ass-muted ass-small">
										{ s.type }
									</div>
								</td>
								<td>
									{ s.templateName }{ ' ' }
									<span className="ass-muted">
										v{ s.templateVersion }
									</span>
									{ s.latestVersion &&
										s.latestVersion !==
											s.templateVersion && (
											<Badge tone="info">
												{ __(
													'update available',
													'advercio-story-studio'
												) }
											</Badge>
										) }
								</td>
								<td>
									<Badge
										tone={
											STATUS_TONE[ s.status ] || 'neutral'
										}
									>
										{ s.status }
									</Badge>
								</td>
								<td>{ s.author }</td>
								<td>{ formatDate( s.modified ) }</td>
								<td className="ass-table__actions">
									<Button
										variant="secondary"
										size="small"
										href={ viewUrl( 'compose', {
											post: s.id,
										} ) }
									>
										{ __(
											'Edit',
											'advercio-story-studio'
										) }
									</Button>
									{ s.viewLink && (
										<Button
											variant="tertiary"
											size="small"
											href={ s.viewLink }
											target="_blank"
										>
											{ s.status === 'publish'
												? __(
														'View',
														'advercio-story-studio'
												  )
												: __(
														'Preview',
														'advercio-story-studio'
												  ) }
										</Button>
									) }
									<ConfirmButton
										variant="tertiary"
										size="small"
										isDestructive
										title={ __(
											'Remove visual story',
											'advercio-story-studio'
										) }
										message={ __(
											'Remove the Story Studio design from this post? The post itself and its readable text stay; only the template and field data are removed.',
											'advercio-story-studio'
										) }
										confirmLabel={ __(
											'Remove design',
											'advercio-story-studio'
										) }
										onConfirm={ () =>
											del( `/stories/${ s.id }` ).then(
												() => {
													setNotice( {
														status: 'success',
														message: __(
															'Story design removed; the post was kept.',
															'advercio-story-studio'
														),
													} );
													reload();
												},
												( e ) =>
													setNotice( {
														status: 'error',
														message:
															errorMessage( e ),
													} )
											)
										}
									>
										{ __(
											'Remove design',
											'advercio-story-studio'
										) }
									</ConfirmButton>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }
		</Page>
	);
}
