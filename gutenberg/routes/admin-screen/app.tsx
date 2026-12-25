import {
	createElement,
	useEffect,
	useState,
	useSyncExternalStore,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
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

function ScreenBundle( {
	name,
	props,
}: {
	name: string;
	props: Record< string, any >;
} ) {
	const ScreenComponent = useSyncExternalStore( subscribeBundles, () =>
		getRegisteredBundle( name )
	);
	const [ error, setError ] = useState< Error >();
	useEffect( () => {
		if ( ! ScreenComponent ) {
			loadBundle( name ).catch( setError );
		}
	}, [ name, ScreenComponent ] );
	if ( ! ScreenComponent ) {
		if ( error && props.screen.classicUrl ) {
			// `ClassicFallback` opens the classic screen.
			throw error;
		}
		return error ? (
			<ErrorScreen
				screen={ props.screen }
				error={ {
					title: props.screen.title,
					html: __(
						'This screen could not be loaded. Check your connection. The script of a plugin can also be the reason.'
					),
					actions: [
						{
							label: __( 'Reload' ),
							url: window.location.href,
						},
					],
					homeUrl: 'index.php',
				} }
			/>
		) : null;
	}
	return createElement( ScreenComponent, props );
}

/**
 * The admin app shell. ContentScreen and ErrorScreen live in the shell;
 * heavier screens (Posts, ListScreen, Dashboard, Media, Tools, Directory, Themes)
 * live in split bundles loaded on demand or in idle time.
 */
export function AdminApp() {
	const { screen: data, page, posts, post, error } = useLocation().data;
	if ( error ) {
		return <ErrorScreen screen={ data } error={ error as AdminError } />;
	}
	if ( posts ) {
		const list = data as any;
		return (
			<ScreenBundle
				key={ `posts-${ list.postType }` }
				name="posts"
				props={ { screen: list, posts } }
			/>
		);
	}
	if ( post ) {
		return (
			<ScreenBundle
				key={ `post-${ post }` }
				name="post-form"
				props={ { screen: data } }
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
			<ScreenBundle
				key={ `more-${ screen.file }-${ page ?? '' }` }
				name={ page ? getPageBundle( page ) : 'more' }
				props={ { screen, page } }
			/>
		);
	}
	if ( screen.list ) {
		return (
			<ScreenBundle
				key={ `${ screen.file } ${ screen.list.args.taxonomy } ${ screen.list.args.id }` }
				name="list"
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
