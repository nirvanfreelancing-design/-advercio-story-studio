/**
 * Story Studio admin entry. Every admin page mounts this app; the page slug
 * selects the view.
 */
import { createRoot, lazy, Suspense } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Loading } from './components/common';
import './style.scss';

const VIEWS = {
	dashboard: lazy( () =>
		import( /* webpackChunkName: "dashboard" */ './views/Dashboard' )
	),
	stories: lazy( () =>
		import( /* webpackChunkName: "stories" */ './views/Stories' )
	),
	compose: lazy( () =>
		import( /* webpackChunkName: "composer" */ './views/Composer' )
	),
	library: lazy( () =>
		import( /* webpackChunkName: "library" */ './views/Library' )
	),
	studio: lazy( () =>
		import( /* webpackChunkName: "studio" */ './studio/Studio' )
	),
	import: lazy( () =>
		import( /* webpackChunkName: "import" */ './views/Import' )
	),
	components: lazy( () =>
		import( /* webpackChunkName: "components" */ './views/Components' )
	),
	media: lazy( () =>
		import( /* webpackChunkName: "media" */ './views/Media' )
	),
	settings: lazy( () =>
		import( /* webpackChunkName: "settings" */ './views/Settings' )
	),
	docs: lazy( () => import( /* webpackChunkName: "docs" */ './views/Docs' ) ),
};

function App( { view } ) {
	const View = VIEWS[ view ] || VIEWS.dashboard;
	return (
		<Suspense
			fallback={
				<Loading
					label={ __(
						'Loading Story Studio…',
						'advercio-story-studio'
					) }
				/>
			}
		>
			<View />
		</Suspense>
	);
}

const mount = () => {
	const el = document.getElementById( 'ass-admin-root' );
	if ( el ) {
		createRoot( el ).render( <App view={ el.dataset.view } /> );
	}
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mount );
} else {
	mount();
}
