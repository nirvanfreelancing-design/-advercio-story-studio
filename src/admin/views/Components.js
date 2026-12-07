import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { get, post, del, errorMessage } from '../api';
import {
	Page,
	Loading,
	ErrorNotice,
	Empty,
	can,
	ConfirmButton,
	Badge,
} from '../components/common';
import PreviewFrame from '../components/PreviewFrame';

function ComponentPreview( { component } ) {
	const [ output, setOutput ] = useState( null );
	useEffect( () => {
		post( '/preview', {
			doc: {
				schemaVersion: '1.0',
				id: 'preview.component',
				name: component.name,
				version: '1.0.0',
				placeholders: [],
				sections: [
					{
						id: 'preview-section',
						type: 'section',
						children: [ component.node ],
					},
				],
			},
		} ).then( setOutput, () => setOutput( { html: '', css: '' } ) );
	}, [ component ] );
	return output ? (
		<PreviewFrame
			output={ output }
			device="desktop"
			fixedHeight={ 320 }
			title={ component.name }
		/>
	) : (
		<Loading />
	);
}

export default function Components() {
	const [ list, setList ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const reload = () => get( '/components' ).then( setList, setError );
	useEffect( () => {
		reload();
	}, [] );
	return (
		<Page
			title={ __( 'Reusable Components', 'advercio-story-studio' ) }
			subtitle={ __(
				'Element groups saved from the Template Studio. Insert them into any template from the Elements panel.',
				'advercio-story-studio'
			) }
		>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }
			<ErrorNotice error={ error && errorMessage( error ) } />
			{ ! list && ! error && <Loading /> }
			{ list && list.length === 0 && (
				<Empty
					title={ __( 'No components yet', 'advercio-story-studio' ) }
				>
					{ __(
						'In the Template Studio, select an element and choose “Save as reusable component”.',
						'advercio-story-studio'
					) }
				</Empty>
			) }
			<div className="ass-component-grid">
				{ ( list || [] ).map( ( c ) => (
					<div key={ c.id } className="ass-component-card">
						<ComponentPreview component={ c } />
						<div className="ass-component-card__body">
							<h3>{ c.name }</h3>
							<Badge>{ c.category }</Badge>{ ' ' }
							<Badge tone="info">{ c.node.type }</Badge>
							{ c.description && <p>{ c.description }</p> }
							{ can( 'manage' ) && (
								<ConfirmButton
									variant="link"
									isDestructive
									title={ __(
										'Delete component',
										'advercio-story-studio'
									) }
									message={ __(
										'Remove this component from the library? Templates that already contain a copy are not affected.',
										'advercio-story-studio'
									) }
									confirmLabel={ __(
										'Delete',
										'advercio-story-studio'
									) }
									onConfirm={ () =>
										del( `/components/${ c.id }` ).then(
											reload,
											( e ) =>
												setNotice( {
													status: 'error',
													message: errorMessage( e ),
												} )
										)
									}
								>
									{ __( 'Delete', 'advercio-story-studio' ) }
								</ConfirmButton>
							) }
						</div>
					</div>
				) ) }
			</div>
		</Page>
	);
}
