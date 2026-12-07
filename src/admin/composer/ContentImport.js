/**
 * Bring in existing content (paste or file) and map it to template fields.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	CheckboxControl,
	Button,
	TextareaControl,
	FormFileUpload,
	SelectControl,
	Notice,
} from '@wordpress/components';
import { post, upload, errorMessage } from '../api';
import { ErrorNotice } from '../components/common';

export default function ContentImport( { postId, story, onApply } ) {
	const [ text, setText ] = useState( '' );
	const [ format, setFormat ] = useState( 'md' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ result, setResult ] = useState( null );
	const [ overwrite, setOverwrite ] = useState( false );

	const analyse = async ( promise ) => {
		setBusy( true );
		setError( null );
		try {
			const parsed = await promise;
			const suggestion = await post( `/stories/${ postId }/suggest`, {
				source: parsed.doc,
			} );
			setResult( { parsed, suggestion } );
		} catch ( e ) {
			setError( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};

	const placeholders = story.snapshot.placeholders;
	const nameOf = ( id ) =>
		placeholders.find( ( p ) => p.id === id )?.name || id;

	return (
		<div className="ass-content-import">
			<p className="ass-help">
				{ __(
					'Paste the article (Markdown or plain text) or upload a .docx, .md or .txt file. Headings become chapters, and the title, introduction, quotes and sources are recognised automatically. You review the result before anything is applied.',
					'advercio-story-studio'
				) }
			</p>
			<ErrorNotice error={ error } />
			{ ! result && (
				<>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __(
							'Pasted text format',
							'advercio-story-studio'
						) }
						value={ format }
						options={ [
							{ value: 'md', label: 'Markdown' },
							{
								value: 'txt',
								label: __(
									'Plain text',
									'advercio-story-studio'
								),
							},
						] }
						onChange={ setFormat }
					/>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Article text', 'advercio-story-studio' ) }
						rows={ 10 }
						value={ text }
						onChange={ setText }
					/>
					<div className="ass-button-row">
						<Button
							variant="primary"
							disabled={ ! text.trim() || busy }
							isBusy={ busy }
							onClick={ () =>
								analyse(
									post( '/content/parse', { text, format } )
								)
							}
						>
							{ __( 'Analyse text', 'advercio-story-studio' ) }
						</Button>
						<FormFileUpload
							accept=".docx,.md,.markdown,.txt"
							onChange={ ( e ) => {
								const f = e.target.files?.[ 0 ];
								if ( f ) {
									analyse( upload( '/content/parse', f ) );
								}
								e.target.value = '';
							} }
							render={ ( { openFileDialog } ) => (
								<Button
									variant="secondary"
									onClick={ openFileDialog }
									disabled={ busy }
								>
									{ __(
										'Upload file',
										'advercio-story-studio'
									) }
								</Button>
							) }
						/>
					</div>
				</>
			) }
			{ result && (
				<div className="ass-mapping">
					{ result.parsed.warnings?.map( ( w, i ) => (
						<Notice
							key={ i }
							status="warning"
							isDismissible={ false }
						>
							{ w }
						</Notice>
					) ) }
					<h3>
						{ __( 'Suggested mapping', 'advercio-story-studio' ) }
					</h3>
					<table className="widefat striped">
						<thead>
							<tr>
								<th>
									{ __(
										'Template field',
										'advercio-story-studio'
									) }
								</th>
								<th>
									{ __(
										'Content found',
										'advercio-story-studio'
									) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ Object.entries(
								result.suggestion.assignments
							).map( ( [ id, from ] ) => (
								<tr key={ id }>
									<td>{ nameOf( id ) }</td>
									<td>{ from }</td>
								</tr>
							) ) }
						</tbody>
					</table>
					{ result.suggestion.unassigned?.length > 0 && (
						<Notice status="info" isDismissible={ false }>
							{ sprintf(
								/* translators: %d blocks */
								__(
									'%d content blocks could not be placed automatically. They stay available in the "Unplaced content" list so you can copy them into fields.',
									'advercio-story-studio'
								),
								result.suggestion.unassigned.length
							) }
						</Notice>
					) }
					{ result.suggestion.status?.missingRequired?.length > 0 && (
						<Notice status="warning" isDismissible={ false }>
							{ __( 'Still missing:', 'advercio-story-studio' ) }{ ' ' }
							{ result.suggestion.status.missingRequired
								.map( ( m ) => m.name )
								.join( ', ' ) }
						</Notice>
					) }
					<CheckboxControl
						__nextHasNoMarginBottom
						checked={ overwrite }
						onChange={ setOverwrite }
						label={ __(
							'Replace fields I have already filled in',
							'advercio-story-studio'
						) }
					/>
					<div className="ass-button-row">
						<Button
							variant="primary"
							onClick={ () => {
								onApply(
									result.suggestion.values,
									result.parsed.doc,
									overwrite
								);
								setResult( null );
								setText( '' );
							} }
						>
							{ __( 'Apply to story', 'advercio-story-studio' ) }
						</Button>
						<Button
							variant="tertiary"
							onClick={ () => setResult( null ) }
						>
							{ __( 'Back', 'advercio-story-studio' ) }
						</Button>
					</div>
				</div>
			) }
		</div>
	);
}
