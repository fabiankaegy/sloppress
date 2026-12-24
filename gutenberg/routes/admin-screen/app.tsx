// The functions of PHP have the names that they have there.
/* eslint-disable camelcase, @eslint-community/eslint-comments/disable-enable-pair */
import {
	self_admin_url,
	wp_admin_app_get_page_data,
	wp_admin_app_get_screen,
	wp_admin_app_get_screen_data,
} from 'wordpress';
import AdminPostForm from '../admin-post-form/app';
import { FileScreen } from '../admin-media/file-screen';
import { MediaLibrary } from '../admin-media/media-library';
import { UploadScreen } from '../admin-media/upload-screen';
import { AdminTheme } from '../admin-app/theme';
import AdminPostList from '../admin-post-list/app';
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

/**
 * The admin app. All screens are in one app, so that one can replace another.
 *
 * It renders in PHP. The posts list has its own data. The other screens are made
 * from what their classic file prints.
 *
 * @param props
 * @param props.postType    The post type, for the posts list.
 * @param props.post        The ID of a post, for the form that edits it.
 * @param props.page        The slug of a screen that only exists in the app.
 * @param props.screen      The name of the file, such as `users.php`.
 * @param props.error       An error, in place of a screen.
 * @param props.colorScheme The admin color scheme, for only its colors. See `wp_admin_app_print_theme()`.
 */
export default function AdminApp( {
	postType,
	post,
	page,
	screen: file,
	error,
	colorScheme,
}: {
	postType?: string;
	post?: number;
	page?: string;
	screen?: string;
	error?: AdminError;
	colorScheme?: string;
} ) {
	if ( colorScheme !== undefined ) {
		return <AdminTheme colorScheme={ colorScheme } />;
	}
	if ( error ) {
		return (
			<ErrorScreen
				screen={ { ...wp_admin_app_get_screen(), title: error.title } }
				error={ error }
				homeUrl={ self_admin_url() }
			/>
		);
	}
	if ( postType ) {
		return <AdminPostList postType={ postType } />;
	}
	if ( post ) {
		return <AdminPostForm id={ post } />;
	}
	if ( page ) {
		const Page = pages[ page ];
		return (
			<Page key={ page } screen={ wp_admin_app_get_page_data( page ) } />
		);
	}
	const screen = wp_admin_app_get_screen_data();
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
