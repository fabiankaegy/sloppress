// The functions of PHP have the names that they have there.
/* eslint-disable camelcase, @eslint-community/eslint-comments/disable-enable-pair */
import {
	wp_admin_app_get_page_data,
	wp_admin_app_get_screen_data,
} from 'wordpress';
import AdminPostForm from '../admin-post-form/app';
import AdminPostList from '../admin-post-list/app';
import { ContentScreen } from './content-screen';
import { DashboardScreen } from './dashboard/dashboard-screen';
import { ListScreen } from './list-screen';
import { pages } from './pages';
import { ThemesScreen } from './themes-screen';

/**
 * The admin app. All screens are in one app, so that one can replace another.
 *
 * It renders in PHP. The posts list has its own data. The other screens are made
 * from what their classic file prints.
 *
 * @param props
 * @param props.postType The post type, for the posts list.
 * @param props.post     The ID of a post, for the form that edits it.
 * @param props.page     The slug of a screen that only exists in the app.
 * @param props.screen   The name of the file, such as `users.php`.
 */
export default function AdminApp( {
	postType,
	post,
	page,
	screen: file,
}: {
	postType?: string;
	post?: number;
	page?: string;
	screen?: string;
} ) {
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
	if ( screen.themes ) {
		return (
			<ThemesScreen
				key={ file }
				screen={ screen }
				themes={ screen.themes }
			/>
		);
	}
	return screen.list ? (
		<ListScreen
			key={ `${ file } ${ screen.list.args.taxonomy }` }
			screen={ screen }
			list={ screen.list }
		/>
	) : (
		<ContentScreen key={ file } screen={ screen } />
	);
}
