/**
 * Story Composer: fill a template with content, tweak the design, publish.
 */
import {
	useCallback,
	useEffect,
	useReducer,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, TabPanel, Notice } from '@wordpress/components';
import { get, post, put, viewUrl, queryParam, errorMessage } from '../api';
import {
	Loading,
	ErrorNotice,
	Page,
	can,
	formatDate,
} from '../components/common';
import PreviewFrame from '../components/PreviewFrame';
import Start, { TemplatePicker } from '../composer/Start';
import ContentImport from '../composer/ContentImport';
import FieldsForm from '../composer/FieldsForm';
import DesignTweaks from '../composer/DesignTweaks';
import Publish from '../composer/Publish';
import * as history from '../lib/history';
import { isEmpty } from '../lib/fields';

const AUTOSAVE_MS = 3000;

function saveLabel( saveState, dirty ) {
	if ( saveState.saving ) {
		return __( 'Saving…', 'advercio-story-studio' );
	}
	if ( saveState.error ) {
		return __( 'Not saved', 'advercio-story-studio' );
	}
	if ( dirty ) {
		return __( 'Unsaved changes', 'advercio-story-studio' );
	}
	if ( saveState.savedAt ) {
		return sprintf(
			/* translators: %s: time the story was last saved. */
			__( 'Saved %s', 'advercio-story-studio' ),
			formatDate( saveState.savedAt )
		);
	}
	return __( 'All changes saved', 'advercio-story-studio' );
}

function publishedMessage( status ) {
	switch ( status ) {
		case 'publish':
			return __( 'Published.', 'advercio-story-studio' );
		case 'future':
			return __( 'Scheduled.', 'advercio-story-studio' );
		case 'pending':
			return __( 'Submitted for review.', 'advercio-story-studio' );
		default:
			return __( 'Saved as draft.', 'advercio-story-studio' );
	}
}

function reducer( state, action ) {
	switch ( action.type ) {
		case 'load':
			return history.init( action.state );
		case 'change':
			return history.push(
				state,
				{ ...state.present, ...action.patch },
				action.key || null
			);
		case 'replace':
			return history.replace( state, {
				...state.present,
				...action.patch,
			} );
		case 'undo':
			return history.undo( state );
		case 'redo':
			return history.redo( state );
	}
	return state;
}

function AssignTemplate( { postId, title, onDone } ) {
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	return (
		<Page
			title={ sprintf(
				/* translators: %s title */ __(
					'Choose a template for “%s”',
					'advercio-story-studio'
				),
				title
			) }
			subtitle={ __(
				'The post’s existing content is kept and can be imported into the template in the next step.',
				'advercio-story-studio'
			) }
		>
			<ErrorNotice error={ error } />
			<TemplatePicker
				onSelect={ async ( t ) => {
					if ( busy ) {
						return;
					}
					setBusy( true );
					try {
						await post( `/stories/${ postId }/template`, {
							templateId: t.id,
							values: { title },
						} );
						onDone();
					} catch ( e ) {
						setError( errorMessage( e ) );
						setBusy( false );
					}
				} }
			/>
		</Page>
	);
}

function initialFields( p ) {
	return {
		title: p.title,
		excerpt: p.excerpt,
		slug: p.slug,
		date: [ 'publish', 'future' ].includes( p.status ) ? p.date : '',
		categories: p.categories,
		tags: p.tags,
		featuredImage: p.featuredImage,
		displayMode: p.displayMode,
		seoTitle: p.seoTitle,
		seoDescription: p.seoDescription,
		language: p.language,
	};
}

export default function Composer() {
	const postId = Number( queryParam( 'post' ) ) || 0;
	const templateParam = Number( queryParam( 'template' ) ) || 0;
	const [ data, setData ] = useState( null );
	const [ registry, setRegistry ] = useState( null );
	const [ loadError, setLoadError ] = useState( null );
	const [ hist, dispatch ] = useReducer( reducer, null );
	const [ fields, setFields ] = useState( null );
	const [ output, setOutput ] = useState( null );
	const [ status, setStatus ] = useState( null );
	const [ device, setDevice ] = useState( 'desktop' );
	const [ selectedId, setSelectedId ] = useState( null );
	const [ saveState, setSaveState ] = useState( {
		saving: false,
		savedAt: null,
		error: null,
	} );
	const [ notice, setNotice ] = useState( null );
	const [ tab, setTab ] = useState( 'content' );
	const savedRef = useRef( null );
	const seq = useRef( 0 );

	const load = useCallback( () => {
		if ( ! postId ) {
			return;
		}
		Promise.all( [
			get( `/stories/${ postId }` ),
			registry ? Promise.resolve( registry ) : get( '/schema' ),
		] ).then( ( [ d, schema ] ) => {
			setData( d );
			setRegistry( schema );
			setFields( initialFields( d.post ) );
			setStatus( d.status );
			if ( d.story ) {
				const state = {
					values: d.story.values || {},
					overrides: d.story.overrides || {
						nodes: {},
						tokens: { colors: {} },
					},
					source: d.story.source || null,
				};
				dispatch( { type: 'load', state } );
				savedRef.current = JSON.stringify( state );
				if (
					! d.story.source?.blocks?.length &&
					isEmpty(
						Object.values( d.story.values || {} ).filter(
							( v ) => typeof v !== 'string' || v !== d.post.title
						)
					)
				) {
					setTab( 'import' );
				}
			}
		}, setLoadError );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ postId ] );
	useEffect( load, [ load ] );

	const state = hist?.present;
	const dirty = !! state && JSON.stringify( state ) !== savedRef.current;

	// Live preview.
	useEffect( () => {
		if ( ! state || ! data?.story ) {
			return;
		}
		const n = ++seq.current;
		const t = window.setTimeout( () => {
			post( `/stories/${ postId }/render`, {
				values: state.values,
				overrides: state.overrides,
			} ).then(
				( r ) => {
					if ( n === seq.current ) {
						setOutput( r );
						setStatus( ( s ) => ( {
							...( s || {} ),
							...r.status,
						} ) );
					}
				},
				() => {}
			);
		}, 350 );
		return () => window.clearTimeout( t );
	}, [ state, data, postId ] );

	const saveNow = useCallback( async () => {
		if ( ! state ) {
			return;
		}
		const snapshot = JSON.stringify( state );
		setSaveState( ( s ) => ( { ...s, saving: true, error: null } ) );
		try {
			const r = await put( `/stories/${ postId }`, {
				...state,
				post: fields,
			} );
			savedRef.current = snapshot;
			setStatus( r.status );
			setSaveState( { saving: false, savedAt: r.saved, error: null } );
		} catch ( e ) {
			setSaveState( {
				saving: false,
				savedAt: null,
				error: errorMessage( e ),
			} );
			throw e;
		}
	}, [ state, fields, postId ] );

	// Autosave.
	useEffect( () => {
		if ( ! dirty || saveState.saving ) {
			return;
		}
		const t = window.setTimeout(
			() => saveNow().catch( () => {} ),
			AUTOSAVE_MS
		);
		return () => window.clearTimeout( t );
	}, [ dirty, state, saveNow, saveState.saving ] );

	useEffect( () => {
		const h = ( e ) => {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		};
		window.addEventListener( 'beforeunload', h );
		return () => window.removeEventListener( 'beforeunload', h );
	}, [ dirty ] );

	useEffect( () => {
		const onKey = ( e ) => {
			const mod = e.metaKey || e.ctrlKey;
			if ( mod && e.key.toLowerCase() === 's' ) {
				e.preventDefault();
				saveNow().catch( () => {} );
			}
			const inField =
				/^(INPUT|TEXTAREA|SELECT)$/.test( e.target.tagName ) ||
				e.target.isContentEditable;
			if ( ! inField && mod && e.key.toLowerCase() === 'z' ) {
				e.preventDefault();
				dispatch( { type: e.shiftKey ? 'redo' : 'undo' } );
			}
		};
		window.addEventListener( 'keydown', onKey );
		return () => window.removeEventListener( 'keydown', onKey );
	}, [ saveNow ] );

	if ( ! postId ) {
		return can( 'create' ) ? (
			<Start initialTemplate={ templateParam } />
		) : (
			<Notice status="warning" isDismissible={ false }>
				{ __(
					'You do not have permission to create stories.',
					'advercio-story-studio'
				) }
			</Notice>
		);
	}
	if ( loadError ) {
		return <ErrorNotice error={ errorMessage( loadError ) } />;
	}
	if ( ! data || ! registry ) {
		return (
			<Loading
				label={ __( 'Opening story…', 'advercio-story-studio' ) }
			/>
		);
	}
	if ( ! data.story ) {
		return (
			<AssignTemplate
				postId={ postId }
				title={ data.post.title }
				onDone={ load }
			/>
		);
	}
	if ( ! state ) {
		return <Loading />;
	}

	const lang =
		fields?.language ||
		data.post.language ||
		data.story.snapshot.settings?.lang ||
		'';
	const studioRegistry = {
		elements: registry.elements,
		styles: registry.styles,
	};

	return (
		<div className="ass-composer">
			<div className="ass-studio__bar">
				<div className="ass-studio__title">
					<a href={ viewUrl( 'stories' ) } className="ass-back">
						← { __( 'Stories', 'advercio-story-studio' ) }
					</a>
					<strong>
						{ fields?.title ||
							data.post.title ||
							__( '(untitled)', 'advercio-story-studio' ) }
					</strong>
					<span className="ass-muted">
						{ data.story.snapshot.name } v
						{ data.story.template.version } ·{ ' ' }
						{ saveLabel( saveState, dirty ) }
					</span>
				</div>
				<div className="ass-studio__tools">
					<Button
						icon="undo"
						label={ __( 'Undo', 'advercio-story-studio' ) }
						disabled={ ! hist.past.length }
						onClick={ () => dispatch( { type: 'undo' } ) }
					/>
					<Button
						icon="redo"
						label={ __( 'Redo', 'advercio-story-studio' ) }
						disabled={ ! hist.future.length }
						onClick={ () => dispatch( { type: 'redo' } ) }
					/>
					<span className="ass-divider-v" />
					{ [
						[ 'desktop', 'desktop' ],
						[ 'tablet', 'tablet' ],
						[ 'mobile', 'smartphone' ],
					].map( ( [ d, icon ] ) => (
						<Button
							key={ d }
							icon={ icon }
							isPressed={ device === d }
							label={ d }
							onClick={ () => setDevice( d ) }
						/>
					) ) }
				</div>
				<div className="ass-studio__actions">
					<Button
						variant="secondary"
						isBusy={ saveState.saving }
						disabled={ saveState.saving }
						onClick={ () => saveNow().catch( () => {} ) }
					>
						{ __( 'Save draft', 'advercio-story-studio' ) }
					</Button>
					<Button
						variant="primary"
						onClick={ () => setTab( 'publish' ) }
					>
						{ __( 'Publish…', 'advercio-story-studio' ) }
					</Button>
				</div>
			</div>
			{ saveState.error && (
				<Notice
					status="error"
					onRemove={ () =>
						setSaveState( { ...saveState, error: null } )
					}
				>
					{ saveState.error }
				</Notice>
			) }
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }
			<div className="ass-composer__body">
				<aside className="ass-composer__side">
					<TabPanel
						key={ tab }
						initialTabName={ tab }
						onSelect={ setTab }
						tabs={ [
							{
								name: 'import',
								title: __( 'Import', 'advercio-story-studio' ),
							},
							{
								name: 'content',
								title: __( 'Content', 'advercio-story-studio' ),
							},
							{
								name: 'design',
								title: __( 'Design', 'advercio-story-studio' ),
							},
							{
								name: 'publish',
								title: __( 'Publish', 'advercio-story-studio' ),
							},
						] }
					>
						{ ( t ) => (
							<div className="ass-studio__panel">
								{ t.name === 'import' && (
									<ContentImport
										postId={ postId }
										story={ data.story }
										onApply={ (
											values,
											source,
											overwrite
										) => {
											const merged = { ...state.values };
											Object.entries( values ).forEach(
												( [ k, v ] ) => {
													if (
														overwrite ||
														isEmpty(
															merged[ k ]
														) ||
														merged[ k ] ===
															data.post.title
													) {
														merged[ k ] = v;
													}
												}
											);
											dispatch( {
												type: 'change',
												patch: {
													values: merged,
													source,
												},
											} );
											setNotice( {
												status: 'success',
												message: __(
													'Content applied. Review each field in the Content tab.',
													'advercio-story-studio'
												),
											} );
											setTab( 'content' );
										} }
									/>
								) }
								{ t.name === 'content' && (
									<FieldsForm
										story={ data.story }
										values={ state.values }
										lang={ lang }
										unassigned={ status?.unassigned }
										onChange={ ( values, key ) =>
											dispatch( {
												type: 'change',
												patch: { values },
												key,
											} )
										}
									/>
								) }
								{ t.name === 'design' && (
									<DesignTweaks
										story={ data.story }
										overrides={ state.overrides }
										registry={ studioRegistry }
										selectedId={ selectedId }
										device={ device }
										onClearSelection={ () =>
											setSelectedId( null )
										}
										onChange={ ( overrides, key ) =>
											dispatch( {
												type: 'change',
												patch: { overrides },
												key,
											} )
										}
									/>
								) }
								{ t.name === 'publish' && fields && (
									<Publish
										postId={ postId }
										data={ data }
										fields={ fields }
										setFields={ setFields }
										status={ status }
										saveNow={ saveNow }
										onReload={ load }
										onPublished={ ( r ) => {
											setNotice( {
												status: 'success',
												message: publishedMessage(
													r.status
												),
											} );
											load();
										} }
									/>
								) }
							</div>
						) }
					</TabPanel>
				</aside>
				<main className="ass-studio__canvas">
					{ output ? (
						<PreviewFrame
							output={ output }
							device={ device }
							withScript
							selectedId={ tab === 'design' ? selectedId : null }
							onSelect={
								tab === 'design' ? setSelectedId : undefined
							}
							title={ __(
								'Story preview',
								'advercio-story-studio'
							) }
						/>
					) : (
						<Loading
							label={ __(
								'Rendering preview…',
								'advercio-story-studio'
							) }
						/>
					) }
				</main>
			</div>
		</div>
	);
}
