import {
	createElement,
	useEffect,
	useSyncExternalStore,
} from '@wordpress/element';
import {
	getPageBundle,
	getRegisteredBundle,
	getScreenBundle,
	loadBundle,
	subscribeBundles,
	useLocation,
} from '@wordpress/routes-admin-app';
import { ContentScreen } from './content-screen';
import { ErrorScreen, type AdminError } from './error-screen';
import type { Screen } from './types';

function LazyBundle( {
	bundle,
	props,
}: {
	bundle: string;
	props: Record< string, any >;
} ) {
	const ScreenComponent = useSyncExternalStore( subscribeBundles, () =>
		getRegisteredBundle( bundle )
	);
	useEffect( () => {
		if ( ! ScreenComponent ) {
			void loadBundle( bundle );
		}
	}, [ bundle, ScreenComponent ] );
	if ( ! ScreenComponent ) {
		return null;
	}
	return createElement( ScreenComponent, props );
}

/**
 * The admin app shell. ContentScreen and ErrorScreen live in the shell;
 * heavier screens (Posts, ListScreen, Dashboard, Media, Tools, Directory, Themes)
 * live in split bundles loaded on demand or in idle time.
 */
export function AdminApp() {
	const { data } = useLocation();
	const { page, posts, error } = data;
	if ( error ) {
		return (
			<ErrorScreen screen={ data.screen } error={ error as AdminError } />
		);
	}
	const bundle = getScreenBundle( data );
	if ( posts ) {
		const screen = data.screen as any;
		return (
			<LazyBundle
				key={ `posts-${ screen.postType }` }
				bundle="posts"
				props={ { screen, posts } }
			/>
		);
	}
	const screen = data.screen as Screen;
	const { file, args, list } = screen;
	if ( bundle === 'list' ) {
		return (
			<LazyBundle
<<<<<<< HEAD
				key={ `${ file } ${ list!.args.taxonomy } ${ list!.args.id }` }
				bundle={ bundle }
				props={ { screen, list } }
			/>
		);
	}
	if ( bundle ) {
		return (
			<LazyBundle
				key={ `more-${ file }-${ page ?? '' }` }
				bundle={ bundle }
=======
				key={ `more-${ screen.file }-${ page ?? '' }` }
				bundle={ page ? getPageBundle( page ) : 'more' }
>>>>>>> origin/feature/site-screens-browser
				props={ { screen, page } }
			/>
		);
	}
	return <ContentScreen key={ `${ file } ${ args.id }` } screen={ screen } />;
}
