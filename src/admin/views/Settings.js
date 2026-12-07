import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	SelectControl,
	ToggleControl,
	TextControl,
	Notice,
} from '@wordpress/components';
import { get, put, errorMessage } from '../api';
import { Page, Loading, ErrorNotice } from '../components/common';

export default function Settings() {
	const [ s, setS ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => {
		get( '/settings' ).then( setS, setError );
	}, [] );
	if ( error ) {
		return <ErrorNotice error={ errorMessage( error ) } />;
	}
	if ( ! s ) {
		return <Loading />;
	}
	const set = ( k ) => ( v ) => setS( { ...s, [ k ]: v } );
	const save = async () => {
		setBusy( true );
		try {
			setS( await put( '/settings', s ) );
			setNotice( {
				status: 'success',
				message: __( 'Settings saved.', 'advercio-story-studio' ),
			} );
		} catch ( e ) {
			setNotice( { status: 'error', message: errorMessage( e ) } );
		} finally {
			setBusy( false );
		}
	};
	return (
		<Page
			title={ __( 'Settings', 'advercio-story-studio' ) }
			actions={
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={ busy }
					onClick={ save }
				>
					{ __( 'Save settings', 'advercio-story-studio' ) }
				</Button>
			}
		>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }
			<div className="ass-settings">
				<Card>
					<CardHeader>
						<h2>{ __( 'Stories', 'advercio-story-studio' ) }</h2>
					</CardHeader>
					<CardBody>
						<SelectControl
							__nextHasNoMarginBottom
							label={ __(
								'Default display',
								'advercio-story-studio'
							) }
							value={ s.display_mode }
							options={ [
								{
									value: 'canvas',
									label: __(
										'Full-width canvas (recommended for immersive stories)',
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
							onChange={ set( 'display_mode' ) }
							help={ __(
								'Each story can override this in the Composer.',
								'advercio-story-studio'
							) }
						/>
						<SelectControl
							__nextHasNoMarginBottom
							label={ __(
								'New stories are created as',
								'advercio-story-studio'
							) }
							value={ s.default_post_type }
							options={ [
								{
									value: 'post',
									label: __(
										'Posts',
										'advercio-story-studio'
									),
								},
								{
									value: 'page',
									label: __(
										'Pages',
										'advercio-story-studio'
									),
								},
							] }
							onChange={ set( 'default_post_type' ) }
						/>
						<SelectControl
							__nextHasNoMarginBottom
							label={ __(
								'Default story language',
								'advercio-story-studio'
							) }
							value={ s.default_language }
							options={ [
								{ value: 'hi', label: 'हिन्दी (hi)' },
								{ value: 'en', label: 'English (en)' },
								{ value: 'mr', label: 'मराठी (mr)' },
								{ value: 'sa', label: 'संस्कृतम् (sa)' },
							] }
							onChange={ set( 'default_language' ) }
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Enable scroll effects (fade, slide, parallax)',
								'advercio-story-studio'
							) }
							help={ __(
								'Effects are always disabled for visitors who prefer reduced motion.',
								'advercio-story-studio'
							) }
							checked={ !! s.enable_effects }
							onChange={ set( 'enable_effects' ) }
						/>
					</CardBody>
				</Card>
				<Card>
					<CardHeader>
						<h2>
							{ __( 'Fonts & privacy', 'advercio-story-studio' ) }
						</h2>
					</CardHeader>
					<CardBody>
						<SelectControl
							__nextHasNoMarginBottom
							label={ __( 'Web fonts', 'advercio-story-studio' ) }
							value={ s.web_fonts }
							options={ [
								{
									value: 'none',
									label: __(
										'Do not load external fonts (use installed/system fonts)',
										'advercio-story-studio'
									),
								},
								{
									value: 'google',
									label: __(
										'Load template fonts from Google Fonts',
										'advercio-story-studio'
									),
								},
							] }
							onChange={ set( 'web_fonts' ) }
							help={ __(
								'Loading Google Fonts sends visitors’ IP addresses to Google. Check your privacy policy before enabling it.',
								'advercio-story-studio'
							) }
						/>
					</CardBody>
				</Card>
				<Card>
					<CardHeader>
						<h2>{ __( 'Updates', 'advercio-story-studio' ) }</h2>
					</CardHeader>
					<CardBody>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Check GitHub Releases for plugin updates',
								'advercio-story-studio'
							) }
							checked={ !! s.update_checks }
							onChange={ set( 'update_checks' ) }
						/>
						<TextControl
							__nextHasNoMarginBottom
							label={ __(
								'Release repository',
								'advercio-story-studio'
							) }
							value={ s.update_repository }
							onChange={ set( 'update_repository' ) }
							help={ __(
								'A https://github.com/owner/repo URL. Updates appear on the normal Plugins screen; nothing installs automatically.',
								'advercio-story-studio'
							) }
						/>
					</CardBody>
				</Card>
				<Card>
					<CardHeader>
						<h2>{ __( 'Uninstall', 'advercio-story-studio' ) }</h2>
					</CardHeader>
					<CardBody>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Delete all Story Studio data when the plugin is deleted',
								'advercio-story-studio'
							) }
							help={ __(
								'Off by default. When on, deleting the plugin removes templates, versions, components, settings and story design data. Posts themselves are never deleted, and deactivating never removes anything.',
								'advercio-story-studio'
							) }
							checked={ !! s.delete_on_uninstall }
							onChange={ set( 'delete_on_uninstall' ) }
						/>
					</CardBody>
				</Card>
			</div>
		</Page>
	);
}
