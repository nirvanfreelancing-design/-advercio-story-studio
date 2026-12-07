import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	TabPanel,
	TextareaControl,
	TextControl,
	SelectControl,
	CheckboxControl,
	RadioControl,
	Notice,
	FormFileUpload,
	Card,
	CardBody,
	CardHeader,
} from '@wordpress/components';
import { get, post, upload, viewUrl, errorMessage, errorReport } from '../api';
import {
	Page,
	Report,
	ErrorNotice,
	Badge,
	can,
	Empty,
	Loading,
} from '../components/common';
import PreviewFrame from '../components/PreviewFrame';
import { buildPrompt } from '../lib/aiPrompt';
import { CATEGORIES } from '../lib/categories';

function kb( bytes ) {
	return bytes > 1048576
		? ( bytes / 1048576 ).toFixed( 1 ) + ' MB'
		: Math.max( 1, Math.round( bytes / 1024 ) ) + ' KB';
}

function DiffSummary( { diff } ) {
	if ( ! diff ) {
		return null;
	}
	const p = diff.placeholders;
	const n = diff.nodes;
	return (
		<ul className="ass-diff">
			<li>
				{ __( 'Fields added:', 'advercio-story-studio' ) }{ ' ' }
				{ p.added.length ? p.added.join( ', ' ) : '—' }
			</li>
			<li>
				{ __( 'Fields removed:', 'advercio-story-studio' ) }{ ' ' }
				{ p.removed.length ? (
					<strong>{ p.removed.join( ', ' ) }</strong>
				) : (
					'—'
				) }
			</li>
			<li>
				{ __( 'Fields with a changed type:', 'advercio-story-studio' ) }{ ' ' }
				{ p.changed.length
					? p.changed
							.map(
								( c ) => `${ c.id } (${ c.from } → ${ c.to })`
							)
							.join( ', ' )
					: '—' }
			</li>
			<li>
				{ sprintf(
					/* translators: 1 added, 2 removed, 3 modified */
					__(
						'Elements: %1$d added, %2$d removed, %3$d modified',
						'advercio-story-studio'
					),
					n.added.length,
					n.removed.length,
					n.modified.length
				) }
			</li>
			{ diff.tokensChanged && (
				<li>
					{ __(
						'Colours or fonts changed',
						'advercio-story-studio'
					) }
				</li>
			) }
			{ diff.settingsChanged && (
				<li>
					{ __( 'Page settings changed', 'advercio-story-studio' ) }
				</li>
			) }
		</ul>
	);
}

function Inspection( { info, onReset } ) {
	const [ device, setDevice ] = useState( 'desktop' );
	const [ mode, setMode ] = useState( info.conflict ? 'copy' : 'new' );
	const [ confirmed, setConfirmed ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ result, setResult ] = useState( null );
	const [ error, setError ] = useState( null );
	const t = info.template;

	const install = async () => {
		setBusy( true );
		setError( null );
		try {
			const r = await post( '/import/install', {
				token: info.token,
				mode,
				confirm: true,
			} );
			setResult( r );
		} catch ( e ) {
			setError( {
				message: errorMessage( e ),
				report: errorReport( e ),
			} );
		} finally {
			setBusy( false );
		}
	};

	if ( result ) {
		return (
			<Card>
				<CardBody>
					<Notice status="success" isDismissible={ false }>
						{ result.mode === 'update'
							? __(
									'The template was updated. Existing stories keep their current design until you migrate them.',
									'advercio-story-studio'
							  )
							: __(
									'The template was installed.',
									'advercio-story-studio'
							  ) }
					</Notice>
					<Report report={ result.validation } compact />
					<p className="ass-button-row">
						<Button
							variant="primary"
							href={ viewUrl( 'compose', {
								template: result.id,
							} ) }
						>
							{ __(
								'Create a story with it',
								'advercio-story-studio'
							) }
						</Button>
						{ can( 'design' ) && (
							<Button
								variant="secondary"
								href={ viewUrl( 'studio', { id: result.id } ) }
							>
								{ __(
									'Open in Template Studio',
									'advercio-story-studio'
								) }
							</Button>
						) }
						<Button variant="tertiary" onClick={ onReset }>
							{ __( 'Import another', 'advercio-story-studio' ) }
						</Button>
					</p>
				</CardBody>
			</Card>
		);
	}

	return (
		<div className="ass-import-result">
			<Report
				report={ info.validation }
				compact={ info.validation.status !== 'error' }
			/>
			{ ! info.installable && (
				<Notice status="error" isDismissible={ false }>
					{ __(
						'This package cannot be installed. Fix the errors above and try again. Nothing was changed on your site.',
						'advercio-story-studio'
					) }
				</Notice>
			) }
			{ t && (
				<div className="ass-two-col ass-two-col--wide-right">
					<Card>
						<CardHeader>
							<h2>{ t.name }</h2>
						</CardHeader>
						<CardBody>
							<dl className="ass-dl">
								<dt>{ __( 'ID', 'advercio-story-studio' ) }</dt>
								<dd>
									<code>{ t.id }</code>
								</dd>
								<dt>
									{ __( 'Version', 'advercio-story-studio' ) }
								</dt>
								<dd>{ t.version }</dd>
								<dt>
									{ __( 'Author', 'advercio-story-studio' ) }
								</dt>
								<dd>{ t.author || '—' }</dd>
								<dt>
									{ __(
										'Category',
										'advercio-story-studio'
									) }
								</dt>
								<dd>{ t.category }</dd>
								<dt>
									{ __(
										'Sections',
										'advercio-story-studio'
									) }
								</dt>
								<dd>{ t.sections }</dd>
							</dl>
							{ t.description && <p>{ t.description }</p> }
							<h3>
								{ __(
									'Content fields',
									'advercio-story-studio'
								) }
							</h3>
							<ul className="ass-list ass-list--compact">
								{ t.placeholders.map( ( p ) => (
									<li key={ p.id }>
										<strong>{ p.name }</strong>{ ' ' }
										<Badge>{ p.type }</Badge>{ ' ' }
										{ p.required && (
											<Badge tone="warning">
												{ __(
													'required',
													'advercio-story-studio'
												) }
											</Badge>
										) }
										{ p.fields?.length > 0 && (
											<span className="ass-muted">
												{ ' ' }
												(
												{ p.fields
													.map( ( f ) => f.name )
													.join( ', ' ) }
												)
											</span>
										) }
									</li>
								) ) }
							</ul>
							{ t.assets?.length > 0 && (
								<>
									<h3>
										{ __(
											'Bundled images',
											'advercio-story-studio'
										) }
									</h3>
									<ul className="ass-list ass-list--compact">
										{ t.assets.map( ( a ) => (
											<li key={ a.id }>
												<code>{ a.path || a.id }</code>{ ' ' }
												{ a.present ? (
													<span className="ass-muted">
														{ kb( a.size ) }
													</span>
												) : (
													<Badge tone="warning">
														{ __(
															'missing',
															'advercio-story-studio'
														) }
													</Badge>
												) }
											</li>
										) ) }
									</ul>
								</>
							) }
							{ info.conflict && (
								<>
									<h3>
										{ __(
											'A template with this ID is already installed',
											'advercio-story-studio'
										) }
									</h3>
									<p>
										{ sprintf(
											/* translators: 1 name, 2 installed version, 3 incoming version, 4 usage */
											__(
												'"%1$s" v%2$s is installed (incoming: v%3$s) and used by %4$d stories.',
												'advercio-story-studio'
											),
											info.conflict.existingName,
											info.conflict.existingVersion,
											info.conflict.incomingVersion,
											info.conflict.usage
										) }
									</p>
									<DiffSummary diff={ info.conflict.diff } />
								</>
							) }
						</CardBody>
					</Card>
					<div>
						<div className="ass-device-switch">
							{ [ 'desktop', 'tablet', 'mobile' ].map( ( d ) => (
								<Button
									key={ d }
									isPressed={ device === d }
									onClick={ () => setDevice( d ) }
								>
									{ d }
								</Button>
							) ) }
						</div>
						{ info.preview ? (
							<PreviewFrame
								output={ {
									...info.preview,
									fontsUrl: info.fontsUrl,
								} }
								device={ device }
								sandboxed
								fixedHeight={ 760 }
								title={ __(
									'Imported template preview',
									'advercio-story-studio'
								) }
							/>
						) : (
							<Empty
								title={ __(
									'No preview available',
									'advercio-story-studio'
								) }
							/>
						) }
					</div>
				</div>
			) }
			{ info.installable && (
				<Card className="ass-install-box">
					<CardBody>
						{ info.conflict && (
							<RadioControl
								label={ __(
									'How should it be installed?',
									'advercio-story-studio'
								) }
								selected={ mode }
								onChange={ setMode }
								options={ [
									{
										value: 'copy',
										label: __(
											'Install as a separate copy (safest)',
											'advercio-story-studio'
										),
									},
									...( can( 'manage' )
										? [
												{
													value: 'update',
													label: __(
														'Update the installed template (creates a new version; stories are not changed until migrated)',
														'advercio-story-studio'
													),
												},
										  ]
										: [] ),
								] }
							/>
						) }
						<CheckboxControl
							__nextHasNoMarginBottom
							checked={ confirmed }
							onChange={ setConfirmed }
							label={ __(
								'I have reviewed the validation report and preview, and want to install this template.',
								'advercio-story-studio'
							) }
						/>
						{ error && (
							<>
								<ErrorNotice error={ error.message } />
								<Report report={ error.report } />
							</>
						) }
						<p className="ass-button-row">
							<Button
								variant="primary"
								disabled={ ! confirmed || busy }
								isBusy={ busy }
								onClick={ install }
							>
								{ __(
									'Install template',
									'advercio-story-studio'
								) }
							</Button>
							<Button variant="tertiary" onClick={ onReset }>
								{ __( 'Cancel', 'advercio-story-studio' ) }
							</Button>
						</p>
					</CardBody>
				</Card>
			) }
		</div>
	);
}

function PromptGenerator() {
	const [ schema, setSchema ] = useState( null );
	const [ brief, setBrief ] = useState( {
		type: '',
		category: 'documentary',
		language: 'Hindi (Devanagari)',
		mood: '',
		colors: '',
		sections: '',
		notes: '',
	} );
	const [ copied, setCopied ] = useState( false );
	useEffect( () => {
		get( '/schema' ).then( setSchema );
	}, [] );
	if ( ! schema ) {
		return <Loading />;
	}
	const prompt = buildPrompt( brief, schema.elements, schema.styles );
	const set = ( k ) => ( v ) => setBrief( { ...brief, [ k ]: v } );
	return (
		<div className="ass-two-col">
			<div>
				<p>
					{ __(
						'Describe the template you want, copy the prompt into any AI assistant, then paste its JSON reply into the "Paste JSON" tab. No API key is needed and nothing is sent anywhere by this screen.',
						'advercio-story-studio'
					) }
				</p>
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'Story type', 'advercio-story-studio' ) }
					value={ brief.type }
					onChange={ set( 'type' ) }
					placeholder={ __(
						'e.g. freedom-struggle documentary',
						'advercio-story-studio'
					) }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Category', 'advercio-story-studio' ) }
					value={ brief.category }
					options={ CATEGORIES }
					onChange={ set( 'category' ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'Language', 'advercio-story-studio' ) }
					value={ brief.language }
					onChange={ set( 'language' ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					label={ __(
						'Mood and visual direction',
						'advercio-story-studio'
					) }
					value={ brief.mood }
					onChange={ set( 'mood' ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'Colours', 'advercio-story-studio' ) }
					value={ brief.colors }
					onChange={ set( 'colors' ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'Sections', 'advercio-story-studio' ) }
					value={ brief.sections }
					onChange={ set( 'sections' ) }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Other notes', 'advercio-story-studio' ) }
					value={ brief.notes }
					onChange={ set( 'notes' ) }
				/>
			</div>
			<div>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Prompt', 'advercio-story-studio' ) }
					value={ prompt }
					readOnly
					rows={ 24 }
					className="ass-code"
				/>
				<Button
					variant="primary"
					onClick={ async () => {
						await window.navigator.clipboard.writeText( prompt );
						setCopied( true );
						window.setTimeout( () => setCopied( false ), 2000 );
					} }
				>
					{ copied
						? __( 'Copied!', 'advercio-story-studio' )
						: __( 'Copy prompt', 'advercio-story-studio' ) }
				</Button>
			</div>
		</div>
	);
}

export default function Import() {
	const [ json, setJson ] = useState( '' );
	const [ info, setInfo ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );

	const run = async ( promise ) => {
		setBusy( true );
		setError( null );
		setInfo( null );
		try {
			setInfo( await promise );
		} catch ( e ) {
			setError( e );
		} finally {
			setBusy( false );
		}
	};
	const reset = () => {
		setInfo( null );
		setJson( '' );
		setError( null );
	};

	if ( ! can( 'import' ) ) {
		return (
			<Page title={ __( 'Import Templates', 'advercio-story-studio' ) }>
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'You do not have permission to import templates.',
						'advercio-story-studio'
					) }
				</Notice>
			</Page>
		);
	}

	return (
		<Page
			title={ __( 'Template Import Studio', 'advercio-story-studio' ) }
			subtitle={ __(
				'Import Advercio Template Packages (.zip or .json). Packages are validated and previewed before anything is installed; imported files never run code.',
				'advercio-story-studio'
			) }
			wide
		>
			{ info ? (
				<Inspection info={ info } onReset={ reset } />
			) : (
				<TabPanel
					className="ass-tabs"
					tabs={ [
						{
							name: 'upload',
							title: __(
								'Upload package',
								'advercio-story-studio'
							),
						},
						{
							name: 'paste',
							title: __( 'Paste JSON', 'advercio-story-studio' ),
						},
						{
							name: 'ai',
							title: __(
								'Generate with AI',
								'advercio-story-studio'
							),
						},
					] }
				>
					{ ( tab ) => (
						<div className="ass-tab-body">
							{ error && (
								<ErrorNotice error={ errorMessage( error ) } />
							) }
							{ tab.name === 'upload' && (
								<div className="ass-dropzone">
									<p>
										{ __(
											'Choose a .zip package (template.json, manifest.json and images) or a single .atp.json file. Maximum 20 MB.',
											'advercio-story-studio'
										) }
									</p>
									<FormFileUpload
										accept=".zip,.json,application/zip,application/json"
										onChange={ ( e ) => {
											const file = e.target.files?.[ 0 ];
											if ( file ) {
												run(
													upload(
														'/import/inspect',
														file
													)
												);
											}
											e.target.value = '';
										} }
										render={ ( { openFileDialog } ) => (
											<Button
												variant="primary"
												onClick={ openFileDialog }
												isBusy={ busy }
												disabled={ busy }
											>
												{ busy
													? __(
															'Checking package…',
															'advercio-story-studio'
													  )
													: __(
															'Choose file',
															'advercio-story-studio'
													  ) }
											</Button>
										) }
									/>
								</div>
							) }
							{ tab.name === 'paste' && (
								<>
									<TextareaControl
										__nextHasNoMarginBottom
										label={ __(
											'Template package JSON',
											'advercio-story-studio'
										) }
										help={ __(
											'A full package or a bare template object. Markdown code fences from AI replies are removed automatically.',
											'advercio-story-studio'
										) }
										value={ json }
										onChange={ setJson }
										rows={ 18 }
										className="ass-code"
									/>
									<Button
										variant="primary"
										disabled={ ! json.trim() || busy }
										isBusy={ busy }
										onClick={ () =>
											run(
												post( '/import/inspect', {
													json,
												} )
											)
										}
									>
										{ __(
											'Validate and preview',
											'advercio-story-studio'
										) }
									</Button>
								</>
							) }
							{ tab.name === 'ai' && <PromptGenerator /> }
						</div>
					) }
				</TabPanel>
			) }
		</Page>
	);
}
