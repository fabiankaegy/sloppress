import {
	Bundle,
	getPageBundle,
	useLocation,
} from '@wordpress/routes-admin-app';
import { ContentScreen } from './content-screen';
import { ErrorScreen, type AdminError } from './error-screen';
import type { Screen } from './types';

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
			<Bundle
				key={ `posts-${ list.postType }` }
				name="posts"
				props={ { screen: list, posts } }
			/>
		);
	}
	if ( post ) {
		return (
			<Bundle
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
			<Bundle
				key={ `more-${ screen.file }-${ page ?? '' }` }
				name={ page ? getPageBundle( page ) : 'more' }
				props={ { screen, page } }
			/>
		);
	}
	if ( screen.list ) {
		return (
			<Bundle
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
