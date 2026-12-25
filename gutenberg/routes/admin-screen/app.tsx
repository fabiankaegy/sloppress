import {
	createElement,
	useEffect,
	useSyncExternalStore,
} from '@wordpress/element';
import {
	getPageBundle,
	getRegisteredBundle,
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
	const { screen: data, page, posts, error } = useLocation().data;
	if ( error ) {
		return <ErrorScreen screen={ data } error={ error as AdminError } />;
	}
	if ( posts ) {
		const list = data as any;
		return (
			<LazyBundle
				key={ `posts-${ list.postType }` }
				bundle="posts"
				props={ { screen: list, posts } }
			/>
		);
	}
	const screen = data as Screen;
	if (
		page ||
		screen.dashboard ||
		screen.request ||
		screen.options ||
		screen.directory ||
		screen.themes ||
		screen.tool ||
		screen.media
	) {
		return (
			<LazyBundle
				key={ `more-${ screen.file }-${ page ?? '' }` }
				bundle={ page ? getPageBundle( page ) : 'more' }
				props={ { screen, page } }
			/>
		);
	}
	if ( screen.list ) {
		return (
			<LazyBundle
				key={ `${ screen.file } ${ screen.list.args.taxonomy } ${ screen.list.args.id }` }
				bundle="list"
				props={ { screen, list: screen.list } }
			/>
		);
	}
	return (
		<ContentScreen
			key={ `${ screen.file } ${ screen.args.id }` }
			screen={ screen }
		/>
	);
}
