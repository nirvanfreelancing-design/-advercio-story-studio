/**
 * Template Studio: visual template designer.
 */
import {
	useCallback,
	useEffect,
	useMemo,
	useReducer,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	TabPanel,
	Notice,
	Modal,
	SelectControl,
	TextControl,
	Dropdown,
	MenuItem,
} from '@wordpress/components';
import {
	get,
	post,
	put,
	del,
	viewUrl,
	queryParam,
	errorMessage,
	errorReport,
} from '../api';
import {
	Loading,
	ErrorNotice,
	Report,
	can,
	downloadText,
} from '../components/common';
import PreviewFrame from '../components/PreviewFrame';
import Palette from './Palette';
import Layers from './Layers';
import Inspector from './Inspector';
import Fields from './Fields';
import Design from './Design';
import * as tree from '../lib/tree';
import * as history from '../lib/history';
import { CATEGORIES } from '../lib/categories';

function reducer( state, action ) {
	switch ( action.type ) {
		case 'load':
			return history.init( action.doc );
		case 'change':
			return history.push( state, action.doc, action.key || null );
		case 'replace':
			return history.replace( state, action.doc );
		case 'undo':
			return history.undo( state );
		case 'redo':
			return history.redo( state );
	}
	return state;
}

function NewTemplate() {
	const [ name, setName ] = useState( '' );
	const [ category, setCategory ] = useState( 'documentary' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	return (
		<div className="ass-page">
			<header className="ass-page__header">
				<h1 className="ass-page__title">
					{ __( 'New template', 'advercio-story-studio' ) }
				</h1>
			</header>
			<form
				className="ass-narrow-form"
				onSubmit={ async ( e ) => {
					e.preventDefault();
					setBusy( true );
					try {
						const r = await post( '/templates', {
							name,
							category,
						} );
						window.location.href = viewUrl( 'studio', {
							id: r.id,
						} );
					} catch ( err ) {
						setError( errorMessage( err ) );
						setBusy( false );
					}
				} }
			>
				<ErrorNotice error={ error } />
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'Template name', 'advercio-story-studio' ) }
					value={ name }
					onChange={ setName }
					required
				/>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Category', 'advercio-story-studio' ) }
					value={ category }
					options={ CATEGORIES }
					onChange={ setCategory }
				/>
				<p className="ass-help">
					{ __(
						'Tip: you can also duplicate a starter template from the Library and adapt it.',
						'advercio-story-studio'
					) }
				</p>
				<Button
					variant="primary"
					type="submit"
					isBusy={ busy }
					disabled={ busy || ! name.trim() }
				>
					{ __(
						'Create and open in Studio',
						'advercio-story-studio'
					) }
				</Button>
			</form>
		</div>
	);
}

function SaveComponentModal( { node, onClose, onSaved } ) {
	const [ name, setName ] = useState( node.name || '' );
	const [ description, setDescription ] = useState( '' );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	return (
		<Modal
			title={ __(
				'Save as reusable component',
				'advercio-story-studio'
			) }
			onRequestClose={ onClose }
			size="small"
		>
			<p className="ass-help">
				{ __(
					'The element and its children are saved to the site-wide component library. Content bindings are removed so it can be reused in any template.',
					'advercio-story-studio'
				) }
			</p>
			<ErrorNotice error={ error } />
			<TextControl
				__nextHasNoMarginBottom
				label={ __( 'Name', 'advercio-story-studio' ) }
				value={ name }
				onChange={ setName }
			/>
			<TextControl
				__nextHasNoMarginBottom
				label={ __( 'Description', 'advercio-story-studio' ) }
				value={ description }
				onChange={ setDescription }
			/>
			<div className="ass-modal-actions">
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Cancel', 'advercio-story-studio' ) }
				</Button>
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={ busy || ! name.trim() }
					onClick={ async () => {
						setBusy( true );
						try {
							await post( '/components', {
								component: { name, description, node },
							} );
							onSaved();
						} catch ( e ) {
							setError( errorMessage( e ) );
							setBusy( false );
						}
					} }
				>
					{ __( 'Save component', 'advercio-story-studio' ) }
				</Button>
			</div>
		</Modal>
	);
}

function SaveModal( { onClose, onSave, busy } ) {
	const [ bump, setBump ] = useState( 'patch' );
	const [ note, setNote ] = useState( '' );
	return (
		<Modal
			title={ __( 'Save new version', 'advercio-story-studio' ) }
			onRequestClose={ onClose }
			size="small"
		>
			<SelectControl
				__nextHasNoMarginBottom
				label={ __( 'Type of change', 'advercio-story-studio' ) }
				value={ bump }
				onChange={ setBump }
				options={ [
					{
						value: 'patch',
						label: __(
							'Small fix (1.0.x)',
							'advercio-story-studio'
						),
					},
					{
						value: 'minor',
						label: __(
							'New design or fields (1.x.0)',
							'advercio-story-studio'
						),
					},
					{
						value: 'major',
						label: __(
							'Major redesign (x.0.0)',
							'advercio-story-studio'
						),
					},
				] }
			/>
			<TextControl
				__nextHasNoMarginBottom
				label={ __(
					'What changed? (optional)',
					'advercio-story-studio'
				) }
				value={ note }
				onChange={ setNote }
			/>
			<p className="ass-help">
				{ __(
					'Existing stories keep their own copy of the template. Editors can migrate them to this version from the Composer.',
					'advercio-story-studio'
				) }
			</p>
			<div className="ass-modal-actions">
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Cancel', 'advercio-story-studio' ) }
				</Button>
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={ busy }
					onClick={ () => onSave( bump, note ) }
				>
					{ __( 'Save version', 'advercio-story-studio' ) }
				</Button>
			</div>
		</Modal>
	);
}

export default function Studio() {
	const id = Number( queryParam( 'id' ) ) || 0;
	const [ registry, setRegistry ] = useState( null );
	const [ library, setLibrary ] = useState( [] );
	const [ meta, setMeta ] = useState( null );
	const [ hist, dispatch ] = useReducer( reducer, null );
	const [ savedDoc, setSavedDoc ] = useState( null );
	const [ selectedId, setSelectedId ] = useState( null );
	const [ device, setDevice ] = useState( 'desktop' );
	const [ output, setOutput ] = useState( null );
	const [ previewError, setPreviewError ] = useState( null );
	const [ report, setReport ] = useState( null );
	const [ loadError, setLoadError ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ modal, setModal ] = useState( null );
	const [ leftTab, setLeftTab ] = useState( 'elements' );
	const seq = useRef( 0 );

	const doc = hist?.present;
	const dirty =
		!! doc &&
		doc !== savedDoc &&
		JSON.stringify( doc ) !== JSON.stringify( savedDoc );

	// Load registry, component library and template.
	useEffect( () => {
		if ( ! id ) {
			return;
		}
		Promise.all( [
			get( '/schema' ),
			get( `/templates/${ id }` ),
			get( '/components' ),
		] ).then( ( [ schema, tpl, comps ] ) => {
			setRegistry( schema );
			setMeta( tpl );
			setLibrary( comps );
			dispatch( { type: 'load', doc: tpl.doc } );
			setSavedDoc( tpl.doc );
		}, setLoadError );
	}, [ id ] );

	// Server-rendered live preview (debounced).
	useEffect( () => {
		if ( ! doc ) {
			return;
		}
		const n = ++seq.current;
		const t = window.setTimeout( () => {
			post( '/preview', { doc, assets: meta?.assets || {} } ).then(
				( r ) => {
					if ( n === seq.current ) {
						setOutput( r );
						setPreviewError( null );
					}
				},
				( e ) => {
					if ( n === seq.current ) {
						setPreviewError( e );
						setReport( errorReport( e ) );
					}
				}
			);
		}, 300 );
		return () => window.clearTimeout( t );
	}, [ doc, meta ] );

	// Warn about unsaved changes.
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

	const change = useCallback(
		( next, key ) => next && dispatch( { type: 'change', doc: next, key } ),
		[]
	);
	const elementsReg = registry?.elements;

	const nodeFromPayload = useCallback(
		( payload ) => {
			if ( payload.kind === 'new' ) {
				const node = tree.create( elementsReg, payload.type );
				if ( payload.type === 'section' ) {
					node.children = [ tree.create( elementsReg, 'heading' ) ];
				}
				return node;
			}
			const base = tree.create(
				elementsReg,
				payload.node.type,
				payload.node
			);
			return tree.cloneWithNewIds(
				payload.kind === 'component' ? payload.node : base,
				tree.ids( doc.sections )
			);
		},
		[ elementsReg, doc ]
	);

	const insertPayload = useCallback(
		( payload, targetId, position ) => {
			if ( ! payload ) {
				return;
			}
			if ( payload.kind === 'move' ) {
				const next =
					targetId === null
						? tree.move(
								doc,
								elementsReg,
								payload.id,
								doc.sections[ doc.sections.length - 1 ]?.id,
								'after'
						  )
						: tree.move(
								doc,
								elementsReg,
								payload.id,
								targetId,
								position
						  );
				if ( next ) {
					change( next );
				} else {
					setNotice( {
						status: 'warning',
						message: __(
							'That element cannot be placed there.',
							'advercio-story-studio'
						),
					} );
				}
				return;
			}
			let node = nodeFromPayload( payload );
			let next = tree.insert(
				doc,
				elementsReg,
				node,
				targetId,
				position
			);
			// Non-section dropped at the top level / end: wrap it in a new section.
			if (
				! next &&
				( targetId === null ||
					( position !== 'inside' &&
						! tree.find( doc.sections, targetId )?.parent ) ) &&
				node.type !== 'section'
			) {
				const section = tree.create( elementsReg, 'section' );
				section.children = [ node ];
				node = section;
				next = tree.insert(
					doc,
					elementsReg,
					section,
					targetId,
					targetId === null ? 'after' : position
				);
			}
			if ( next ) {
				change( next );
				setSelectedId( node.id );
			} else {
				setNotice( {
					status: 'warning',
					message: __(
						'That element cannot be placed there. Sections go at the top level; other elements go inside sections or containers.',
						'advercio-story-studio'
					),
				} );
			}
		},
		[ doc, elementsReg, change, nodeFromPayload ]
	);

	// Click-to-insert from the palette.
	const insertNearSelection = ( payload ) => {
		const loc = selectedId ? tree.find( doc.sections, selectedId ) : null;
		const isSection =
			payload.kind === 'new'
				? payload.type === 'section'
				: payload.node?.type === 'section';
		if ( ! loc ) {
			insertPayload(
				payload,
				isSection
					? null
					: doc.sections[ doc.sections.length - 1 ]?.id ?? null,
				isSection ? 'after' : 'inside'
			);
			return;
		}
		if ( isSection ) {
			insertPayload(
				payload,
				loc.ancestors[ 0 ]?.id || loc.node.id,
				'after'
			);
			return;
		}
		const def = elementsReg.elements[ loc.node.type ];
		insertPayload(
			payload,
			loc.node.id,
			def?.container ? 'inside' : 'after'
		);
	};

	const updateNode = ( nodeId, next, key ) =>
		change(
			tree.update( doc, nodeId, () => next ),
			key
		);
	const removeNode = ( nodeId ) => {
		const loc = tree.find( doc.sections, nodeId );
		if ( loc?.node.locked ) {
			setNotice( {
				status: 'warning',
				message: __(
					'Unlock the element before deleting it.',
					'advercio-story-studio'
				),
			} );
			return;
		}
		change( tree.remove( doc, nodeId ) );
		setSelectedId( loc?.parent?.id || null );
	};
	const duplicateNode = ( nodeId ) => {
		const r = tree.duplicate( doc, elementsReg, nodeId );
		if ( r ) {
			change( r.doc );
			setSelectedId( r.id );
		}
	};

	const save = async ( bump = 'patch', note = '' ) => {
		setSaving( true );
		setNotice( null );
		try {
			const r = await put( `/templates/${ id }`, { doc, bump, note } );
			setReport( r.validation );
			dispatch( { type: 'replace', doc: r.doc } );
			setSavedDoc( r.doc );
			setMeta( ( m ) => ( { ...m, versions: r.versions } ) );
			setNotice( {
				status: 'success',
				message: r.changed
					? sprintf(
							/* translators: %s version */ __(
								'Saved as version %s.',
								'advercio-story-studio'
							),
							r.doc.version
					  )
					: __( 'No changes to save.', 'advercio-story-studio' ),
			} );
			setModal( null );
		} catch ( e ) {
			setReport( errorReport( e ) );
			setNotice( { status: 'error', message: errorMessage( e ) } );
		} finally {
			setSaving( false );
		}
	};

	// Keyboard shortcuts.
	useEffect( () => {
		const onKey = ( e ) => {
			const mod = e.metaKey || e.ctrlKey;
			const inField =
				/^(INPUT|TEXTAREA|SELECT)$/.test( e.target.tagName ) ||
				e.target.isContentEditable;
			if ( mod && e.key.toLowerCase() === 's' ) {
				e.preventDefault();
				if ( dirty && ! saving ) {
					setModal( { type: 'save' } );
				}
				return;
			}
			if ( inField ) {
				return;
			}
			if ( mod && e.key.toLowerCase() === 'z' ) {
				e.preventDefault();
				dispatch( { type: e.shiftKey ? 'redo' : 'undo' } );
			} else if ( mod && e.key.toLowerCase() === 'y' ) {
				e.preventDefault();
				dispatch( { type: 'redo' } );
			} else if ( mod && e.key.toLowerCase() === 'd' && selectedId ) {
				e.preventDefault();
				duplicateNode( selectedId );
			} else if (
				( e.key === 'Delete' || e.key === 'Backspace' ) &&
				selectedId
			) {
				e.preventDefault();
				removeNode( selectedId );
			} else if (
				e.altKey &&
				( e.key === 'ArrowUp' || e.key === 'ArrowDown' ) &&
				selectedId
			) {
				e.preventDefault();
				change(
					tree.nudge( doc, selectedId, e.key === 'ArrowUp' ? -1 : 1 )
				);
			} else if ( e.key === 'Escape' ) {
				setSelectedId( null );
			}
		};
		window.addEventListener( 'keydown', onKey );
		return () => window.removeEventListener( 'keydown', onKey );
	} );

	const canDropInside = useCallback(
		( nodeId ) => {
			const loc = doc && tree.find( doc.sections, nodeId );
			return (
				!! loc && !! elementsReg?.elements[ loc.node.type ]?.container
			);
		},
		[ doc, elementsReg ]
	);

	const studioRegistry = useMemo(
		() =>
			registry && {
				elements: registry.elements,
				styles: registry.styles,
			},
		[ registry ]
	);

	if ( ! id ) {
		return can( 'design' ) ? (
			<NewTemplate />
		) : (
			<Notice status="warning" isDismissible={ false }>
				{ __(
					'You do not have permission to design templates.',
					'advercio-story-studio'
				) }
			</Notice>
		);
	}
	if ( loadError ) {
		return <ErrorNotice error={ errorMessage( loadError ) } />;
	}
	if ( ! hist || ! registry ) {
		return (
			<Loading
				label={ __(
					'Opening Template Studio…',
					'advercio-story-studio'
				) }
			/>
		);
	}

	return (
		<div className="ass-studio">
			<div className="ass-studio__bar">
				<div className="ass-studio__title">
					<a href={ viewUrl( 'library' ) } className="ass-back">
						← { __( 'Library', 'advercio-story-studio' ) }
					</a>
					<strong>{ doc.name }</strong>
					<span className="ass-muted">
						v{ savedDoc?.version }
						{ dirty
							? ' · ' +
							  __( 'unsaved changes', 'advercio-story-studio' )
							: '' }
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
							label={ sprintf(
								/* translators: %s device */ __(
									'%s view',
									'advercio-story-studio'
								),
								d
							) }
							onClick={ () => setDevice( d ) }
						/>
					) ) }
				</div>
				<div className="ass-studio__actions">
					<Dropdown
						renderToggle={ ( { onToggle } ) => (
							<Button variant="tertiary" onClick={ onToggle }>
								{ __( 'Export', 'advercio-story-studio' ) }
							</Button>
						) }
						renderContent={ ( { onClose } ) => (
							<div className="ass-menu">
								<MenuItem
									href={ meta.export?.zip }
									onClick={ onClose }
								>
									{ __(
										'Saved version as ZIP',
										'advercio-story-studio'
									) }
								</MenuItem>
								<MenuItem
									href={ meta.export?.json }
									onClick={ onClose }
								>
									{ __(
										'Saved version as JSON',
										'advercio-story-studio'
									) }
								</MenuItem>
								<MenuItem
									onClick={ () => {
										onClose();
										downloadText(
											`${ doc.id }-draft.template.json`,
											JSON.stringify( doc, null, 2 )
										);
									} }
								>
									{ __(
										'Current draft (template JSON)',
										'advercio-story-studio'
									) }
								</MenuItem>
							</div>
						) }
					/>
					<Button
						variant="secondary"
						onClick={ async () => {
							try {
								const r = await post( '/templates/validate', {
									doc,
								} );
								setReport( r );
								setModal( { type: 'report' } );
							} catch ( e ) {
								setNotice( {
									status: 'error',
									message: errorMessage( e ),
								} );
							}
						} }
					>
						{ __( 'Validate', 'advercio-story-studio' ) }
					</Button>
					<Button
						variant="primary"
						disabled={ ! dirty || saving }
						isBusy={ saving }
						onClick={ () => setModal( { type: 'save' } ) }
					>
						{ __( 'Save', 'advercio-story-studio' ) }
					</Button>
				</div>
			</div>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
					{ report && notice.status === 'error' && (
						<Report report={ report } compact />
					) }
				</Notice>
			) }
			<div className="ass-studio__body">
				<aside className="ass-studio__left">
					<TabPanel
						initialTabName={ leftTab }
						onSelect={ setLeftTab }
						tabs={ [
							{
								name: 'elements',
								title: __(
									'Elements',
									'advercio-story-studio'
								),
							},
							{
								name: 'layers',
								title: __( 'Layers', 'advercio-story-studio' ),
							},
							{
								name: 'fields',
								title: __( 'Fields', 'advercio-story-studio' ),
							},
							{
								name: 'design',
								title: __( 'Design', 'advercio-story-studio' ),
							},
						] }
					>
						{ ( tab ) => (
							<div className="ass-studio__panel">
								{ tab.name === 'elements' && (
									<Palette
										registry={ studioRegistry }
										doc={ doc }
										library={ library }
										onInsert={ insertNearSelection }
										onDeleteComponent={
											can( 'manage' )
												? async ( c ) => {
														await del(
															`/components/${ c.id }`
														);
														setLibrary(
															await get(
																'/components'
															)
														);
												  }
												: null
										}
									/>
								) }
								{ tab.name === 'layers' && (
									<Layers
										doc={ doc }
										registry={ elementsReg }
										device={ device }
										selectedId={ selectedId }
										onSelect={ setSelectedId }
										onToggleHidden={ ( nid ) => {
											const n = tree.find(
												doc.sections,
												nid
											).node;
											const hidden = {
												...( n.hidden || {} ),
												[ device ]:
													! n.hidden?.[ device ],
											};
											Object.keys( hidden ).forEach(
												( k ) =>
													! hidden[ k ] &&
													delete hidden[ k ]
											);
											updateNode(
												nid,
												Object.keys( hidden ).length
													? { ...n, hidden }
													: ( ( {
															hidden: _h,
															...rest
													  } ) => rest )( n )
											);
										} }
										onToggleLock={ ( nid ) => {
											const n = tree.find(
												doc.sections,
												nid
											).node;
											updateNode(
												nid,
												n.locked
													? ( ( {
															locked,
															...rest
													  } ) => rest )( n )
													: { ...n, locked: true }
											);
										} }
										onDropOn={ ( targetId, position ) =>
											insertPayload(
												window.advercioStoryStudioDrag,
												targetId,
												position
											)
										}
									/>
								) }
								{ tab.name === 'fields' && (
									<Fields
										doc={ doc }
										registry={ studioRegistry }
										onChange={ ( d ) =>
											change( d, 'fields' )
										}
									/>
								) }
								{ tab.name === 'design' && (
									<Design
										doc={ doc }
										registry={ studioRegistry }
										device={ device }
										onChange={ change }
									/>
								) }
							</div>
						) }
					</TabPanel>
				</aside>
				<main className="ass-studio__canvas">
					{ previewError && (
						<ErrorNotice error={ errorMessage( previewError ) } />
					) }
					{ doc.sections.length === 0 && (
						<div className="ass-canvas-empty">
							<p>
								{ __(
									'Start by adding a Section from the Elements tab, or drag one here.',
									'advercio-story-studio'
								) }
							</p>
							<Button
								variant="primary"
								onClick={ () =>
									insertPayload(
										{ kind: 'new', type: 'section' },
										null,
										'after'
									)
								}
							>
								{ __(
									'Add a section',
									'advercio-story-studio'
								) }
							</Button>
						</div>
					) }
					{ output ? (
						<PreviewFrame
							output={ output }
							device={ device }
							selectedId={ selectedId }
							onSelect={ setSelectedId }
							canDropInside={ canDropInside }
							onDrop={ ( targetId, position ) => {
								insertPayload(
									window.advercioStoryStudioDrag,
									targetId,
									position
								);
								window.advercioStoryStudioDrag = null;
							} }
							title={ __(
								'Template canvas',
								'advercio-story-studio'
							) }
						/>
					) : (
						! previewError && (
							<Loading
								label={ __(
									'Rendering…',
									'advercio-story-studio'
								) }
							/>
						)
					) }
				</main>
				<aside className="ass-studio__right">
					<Inspector
						doc={ doc }
						registry={ studioRegistry }
						selectedId={ selectedId }
						device={ device }
						onChangeNode={ updateNode }
						onDuplicate={ duplicateNode }
						onDelete={ removeNode }
						onSaveComponent={ ( node ) =>
							setModal( { type: 'component', node } )
						}
					/>
				</aside>
			</div>
			{ modal?.type === 'save' && (
				<SaveModal
					busy={ saving }
					onClose={ () => setModal( null ) }
					onSave={ save }
				/>
			) }
			{ modal?.type === 'report' && (
				<Modal
					title={ __( 'Validation report', 'advercio-story-studio' ) }
					onRequestClose={ () => setModal( null ) }
				>
					<Report report={ report } />
				</Modal>
			) }
			{ modal?.type === 'component' && (
				<SaveComponentModal
					node={ modal.node }
					onClose={ () => setModal( null ) }
					onSaved={ async () => {
						setModal( null );
						setLibrary( await get( '/components' ) );
						setNotice( {
							status: 'success',
							message: __(
								'Saved to the component library.',
								'advercio-story-studio'
							),
						} );
					} }
				/>
			) }
		</div>
	);
}
