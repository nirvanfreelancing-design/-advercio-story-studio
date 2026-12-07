import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Card, CardBody, CardHeader } from '@wordpress/components';
import { get, viewUrl, config } from '../api';
import {
	Page,
	Loading,
	ErrorNotice,
	LinkButton,
	Badge,
	can,
	formatDate,
	Empty,
} from '../components/common';
import { STATUS_TONE, statusLabel } from '../lib/status';

function Stat( { label, value, href } ) {
	const inner = (
		<>
			<span className="ass-stat-tile__value">{ value }</span>
			<span className="ass-stat-tile__label">{ label }</span>
		</>
	);
	return href ? (
		<a className="ass-stat-tile" href={ href }>
			{ inner }
		</a>
	) : (
		<div className="ass-stat-tile">{ inner }</div>
	);
}

export default function Dashboard() {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( null );
	const load = () => {
		setError( null );
		get( '/dashboard' ).then( setData, setError );
	};
	useEffect( load, [] );

	return (
		<Page
			title={ __( 'Story Studio', 'advercio-story-studio' ) }
			subtitle={ sprintf(
				/* translators: %s: user name */
				__(
					'Welcome, %s. Design visual stories from reusable templates.',
					'advercio-story-studio'
				),
				config.user?.name || ''
			) }
			actions={
				<>
					{ can( 'create' ) && (
						<LinkButton variant="primary" view="compose">
							{ __( 'New story', 'advercio-story-studio' ) }
						</LinkButton>
					) }
					{ can( 'design' ) && (
						<LinkButton variant="secondary" view="studio">
							{ __( 'New template', 'advercio-story-studio' ) }
						</LinkButton>
					) }
					{ can( 'import' ) && (
						<LinkButton variant="secondary" view="import">
							{ __( 'Import template', 'advercio-story-studio' ) }
						</LinkButton>
					) }
				</>
			}
		>
			<ErrorNotice error={ error } onRetry={ load } />
			{ ! data && ! error && <Loading /> }
			{ data && (
				<>
					<div className="ass-stat-tiles">
						<Stat
							label={ __( 'Stories', 'advercio-story-studio' ) }
							value={ data.stories.total }
							href={ viewUrl( 'stories' ) }
						/>
						<Stat
							label={ __( 'Drafts', 'advercio-story-studio' ) }
							value={ data.stories.draft }
							href={ viewUrl( 'stories', { status: 'draft' } ) }
						/>
						<Stat
							label={ __( 'Published', 'advercio-story-studio' ) }
							value={ data.stories.published }
							href={ viewUrl( 'stories', { status: 'publish' } ) }
						/>
						<Stat
							label={ __( 'Templates', 'advercio-story-studio' ) }
							value={ data.templates.installed }
							href={ viewUrl( 'library' ) }
						/>
						<Stat
							label={ __( 'Custom', 'advercio-story-studio' ) }
							value={ data.templates.custom }
						/>
						<Stat
							label={ __( 'Imported', 'advercio-story-studio' ) }
							value={ data.templates.imported }
						/>
					</div>
					<div className="ass-two-col">
						<Card>
							<CardHeader>
								<h2>
									{ __(
										'Recent stories',
										'advercio-story-studio'
									) }
								</h2>
							</CardHeader>
							<CardBody>
								{ data.recentStories.length === 0 ? (
									<Empty
										title={ __(
											'No visual stories yet',
											'advercio-story-studio'
										) }
									>
										{ __(
											'Start a story from a template, or turn an existing post into a visual story from the Posts screen.',
											'advercio-story-studio'
										) }
									</Empty>
								) : (
									<ul className="ass-list">
										{ data.recentStories.map( ( s ) => (
											<li key={ s.id }>
												<a
													href={ viewUrl( 'compose', {
														post: s.id,
													} ) }
												>
													{ s.title ||
														__(
															'(no title)',
															'advercio-story-studio'
														) }
												</a>
												<Badge
													tone={
														STATUS_TONE[
															s.status
														] || 'neutral'
													}
												>
													{ statusLabel( s.status ) }
												</Badge>
												<span className="ass-muted">
													{ s.templateName } ·{ ' ' }
													{ formatDate( s.modified ) }
												</span>
											</li>
										) ) }
									</ul>
								) }
							</CardBody>
						</Card>
						<Card>
							<CardHeader>
								<h2>
									{ __(
										'Recently used templates',
										'advercio-story-studio'
									) }
								</h2>
							</CardHeader>
							<CardBody>
								<ul className="ass-list">
									{ data.recentTemplates.map( ( t ) => (
										<li key={ t.id }>
											<span className="ass-swatches">
												{ t.colors.map( ( c, i ) => (
													<i
														key={ i }
														style={ {
															background: c,
														} }
													/>
												) ) }
											</span>
											<strong>{ t.name }</strong>{ ' ' }
											<span className="ass-muted">
												v{ t.version }
											</span>
											{ can( 'create' ) && (
												<LinkButton
													variant="link"
													view="compose"
													params={ {
														template: t.id,
													} }
												>
													{ __(
														'Use',
														'advercio-story-studio'
													) }
												</LinkButton>
											) }
										</li>
									) ) }
								</ul>
							</CardBody>
						</Card>
					</div>
				</>
			) }
		</Page>
	);
}
