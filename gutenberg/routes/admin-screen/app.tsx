import {
	createElement,
	useEffect,
	useState,
	useSyncExternalStore,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	getRegisteredBundle,
	getScreenBundle,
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
	const { data } = useLocation();
	const { page, posts, post, error } = data;
	if ( error ) {
		return (
			<ErrorScreen screen={ data.screen } error={ error as AdminError } />
		);
	}
	const bundle = getScreenBundle( data );
	if ( posts ) {
		const screen = data.screen as any;
		return (
			<ScreenBundle
				key={ `posts-${ screen.postType }` }
				name="posts"
				props={ { screen, posts } }
			/>
		);
	}
	const screen = data.screen as Screen;
	if ( post ) {
		return (
			<ScreenBundle
				key={ `post-${ post }` }
				name="post-form"
				props={ { screen } }
			/>
		);
	}
	const { file, args, list } = screen;
	if ( bundle === 'terms' ) {
		return (
			<ScreenBundle
				// The list stays when another term opens.
				key={ `terms ${ args.taxonomy }` }
				name={ bundle }
				props={ { screen } }
			/>
		);
	}
	if ( bundle === 'list' ) {
		return (
			<ScreenBundle
				key={ `${ file } ${ list!.args.taxonomy } ${ list!.args.id }` }
				name={ bundle }
				props={ { screen, list } }
			/>
		);
	}
	if ( bundle ) {
		return (
			<ScreenBundle
				key={ `more-${ file }-${ page ?? '' }` }
				name={ bundle }
				props={ { screen, page } }
			/>
		);
	}
	return <ContentScreen key={ `${ file } ${ args.id }` } screen={ screen } />;
}
