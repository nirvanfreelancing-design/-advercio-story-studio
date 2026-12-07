/**
 * First step: choose a template (and create the post).
 */
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	Button,
	TextControl,
	SelectControl,
	SearchControl,
} from '@wordpress/components';
import { get, post, viewUrl, errorMessage, config } from '../api';
import { Loading, ErrorNotice, Badge, Page } from '../components/common';
import { categoryLabel } from '../lib/categories';

export function TemplatePicker( { selected, onSelect } ) {
	const [ list, setList ] = useState( null );
	const [ q, setQ ] = useState( '' );
	const [ error, setError ] = useState( null );
	useEffect( () => {
		get( '/templates', { filter: 'all' } ).then( setList, setError );
	}, [] );
	if ( error ) {
		return <ErrorNotice error={ errorMessage( error ) } />;
	}
	if ( ! list ) {
		return <Loading />;
	}
	const shown = list.filter(
		( t ) =>
			! q ||
			( t.name + ' ' + t.description + ' ' + t.category )
				.toLowerCase()
				.includes( q.toLowerCase() )
	);
	return (
		<div className="ass-template-picker">
			<SearchControl
				__nextHasNoMarginBottom
				value={ q }
				onChange={ setQ }
				placeholder={ __(
					'Search templates',
					'advercio-story-studio'
				) }
			/>
			<div className="ass-picker-grid">
				{ shown.map( ( t ) => (
					<button
						type="button"
						key={ t.id }
						className={
							'ass-picker-card' +
							( selected === t.id ? ' is-selected' : '' )
						}
						onClick={ () => onSelect( t ) }
						aria-pressed={ selected === t.id }
					>
						<span className="ass-card__palette">
							{ ( t.colors.length ? t.colors : [ '#ddd' ] ).map(
								( c, i ) => (
									<i key={ i } style={ { background: c } } />
								)
							) }
						</span>
						<strong>{ t.name }</strong>
						<span className="ass-muted ass-small">
							{ categoryLabel( t.category ) } · v{ t.version }{ ' ' }
							{ t.favorite && <Badge tone="info">★</Badge> }
						</span>
						{ t.description && (
							<span className="ass-small">{ t.description }</span>
						) }
					</button>
				) ) }
			</div>
		</div>
	);
}

export default function Start( { initialTemplate } ) {
	const [ template, setTemplate ] = useState(
		initialTemplate ? { id: initialTemplate } : null
	);
	const [ title, setTitle ] = useState( '' );
	const [ postType, setPostType ] = useState(
		config.settings?.defaultPostType || 'post'
	);
	const [ language, setLanguage ] = useState(
		config.settings?.defaultLanguage || 'hi'
	);
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const create = async () => {
		setBusy( true );
		setError( null );
		try {
			const r = await post( '/stories', {
				templateId: template.id,
				title,
				postType,
				language,
			} );
			window.location.href = viewUrl( 'compose', { post: r.id } );
		} catch ( e ) {
			setError( errorMessage( e ) );
			setBusy( false );
		}
	};
	return (
		<Page
			title={ __( 'New story', 'advercio-story-studio' ) }
			subtitle={ __(
				'Pick a template, give the story a working title, then add your content.',
				'advercio-story-studio'
			) }
		>
			<ErrorNotice error={ error } />
			<div className="ass-start">
				<div className="ass-start__fields">
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Working title', 'advercio-story-studio' ) }
						value={ title }
						onChange={ setTitle }
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'Publish as', 'advercio-story-studio' ) }
						value={ postType }
						options={ [
							{
								value: 'post',
								label: __( 'Post', 'advercio-story-studio' ),
							},
							{
								value: 'page',
								label: __( 'Page', 'advercio-story-studio' ),
							},
						] }
						onChange={ setPostType }
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __(
							'Story language',
							'advercio-story-studio'
						) }
						value={ language }
						options={ [
							{ value: 'hi', label: 'हिन्दी' },
							{ value: 'en', label: 'English' },
							{ value: 'mr', label: 'मराठी' },
							{ value: 'sa', label: 'संस्कृतम्' },
						] }
						onChange={ setLanguage }
					/>
					<Button
						variant="primary"
						disabled={ ! template || busy }
						isBusy={ busy }
						onClick={ create }
					>
						{ __(
							'Create draft and continue',
							'advercio-story-studio'
						) }
					</Button>
					<p className="ass-help">
						{ __(
							'A draft post is created immediately; nothing is published until you choose to.',
							'advercio-story-studio'
						) }
					</p>
				</div>
				<TemplatePicker
					selected={ template?.id }
					onSelect={ setTemplate }
				/>
			</div>
		</Page>
	);
}
