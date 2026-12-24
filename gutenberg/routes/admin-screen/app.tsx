import { useLocation } from '@wordpress/routes-admin-app';
import { FileScreen } from '../admin-media/file-screen';
import { MediaLibrary } from '../admin-media/media-library';
import { UploadScreen } from '../admin-media/upload-screen';
import AdminPostList from '../admin-post-list/app';
import type {
	PostListData,
	Screen as PostListScreen,
} from '../admin-post-list/types';
import { ContentScreen } from './content-screen';
import { AuthorizeScreen } from './core-pages/authorize-screen';
import { OptionsScreen } from './core-pages/options-screen';
import { DashboardScreen } from './dashboard/dashboard-screen';
import { PluginsScreen } from './directory/plugins-screen';
import { ThemeDirectoryScreen } from './directory/themes-screen';
import { ErrorScreen, type AdminError } from './error-screen';
import { ListScreen } from './list-screen';
import { pages } from './pages';
import { ThemesScreen } from './themes-screen';
import { ToolScreen } from './tools/tool-screen';
import type { Screen } from './types';

/**
 * The admin app. All screens are in one app, so that one can replace another.
 *
 * The posts list has its own data. The other screens are made from what their classic
 * file prints.
 */
export function AdminApp() {
	const { screen: data, page, posts, error } = useLocation().data;
	if ( error ) {
		return (
			<ErrorScreen screen={ data } error={ error as AdminError } />
		);
	}
	if ( posts ) {
		const list = data as PostListScreen;
		return (
			<AdminPostList
				key={ list.postType }
				screen={ list }
				posts={ posts as PostListData }
			/>
		);
	}
	if ( page ) {
		const Page = pages[ page ];
		return <Page key={ page } screen={ data } />;
	}
	const screen = data as Screen;
	const { file } = screen;
	if ( screen.dashboard ) {
		return (
			<DashboardScreen
				key={ screen.dashboard.page }
				screen={ { ...screen, dashboard: screen.dashboard } }
			/>
		);
	}
	if ( screen.request ) {
		return (
			<AuthorizeScreen
				key={ file }
				screen={ screen }
				request={ screen.request }
			/>
		);
	}
	if ( screen.options ) {
		return (
			<OptionsScreen
				key={ `${ file } ${ screen.args.id }` }
				screen={ screen }
				options={ screen.options }
			/>
		);
	}
	if ( screen.directory?.itemType === 'theme' ) {
		return (
			<ThemeDirectoryScreen
				key={ file }
				screen={ screen }
				directory={ screen.directory }
			/>
		);
	}
	if ( screen.directory ) {
		return (
			<PluginsScreen
				key={ file }
				screen={ screen }
				directory={ screen.directory }
			/>
		);
	}
	if ( screen.themes ) {
		return (
			<ThemesScreen
				key={ file }
				screen={ screen }
				themes={ screen.themes }
			/>
		);
	}
	if ( screen.tool ) {
		return (
			<ToolScreen
				key={ `${ file } ${ screen.tool.type }` }
				screen={ screen }
				tool={ screen.tool }
			/>
		);
	}
	if ( screen.media ) {
		const { media } = screen;
		if ( media.kind === 'library' ) {
			return (
				<MediaLibrary key={ file } screen={ screen } media={ media } />
			);
		}
		if ( media.kind === 'upload' ) {
			return (
				<UploadScreen key={ file } screen={ screen } media={ media } />
			);
		}
		if ( media.kind === 'file' ) {
			return (
				<FileScreen
					key={ media.file.id }
					screen={ screen }
					media={ media }
				/>
			);
		}
	}
	return screen.list ? (
		<ListScreen
			key={ `${ file } ${ screen.list.args.taxonomy } ${ screen.list.args.id }` }
			screen={ screen }
			list={ screen.list }
		/>
	) : (
		<ContentScreen
			key={ `${ file } ${ screen.args.id }` }
			screen={ screen }
		/>
	);
}
