// The functions of PHP have the names that they have there.
/* eslint-disable camelcase, @eslint-community/eslint-comments/disable-enable-pair */
import { wp_admin_app_get_screen_data } from 'wordpress';
import AdminPostList from '../admin-post-list/app';
import { ContentScreen } from './content-screen';
import { ListScreen } from './list-screen';

/**
 * The admin app. All screens are in one app, so that one can replace another.
 *
 * It renders in PHP. The posts list has its own data. The other screens are made
 * from what their classic file prints.
 *
 * @param props
 * @param props.postType The post type, for the posts list.
 * @param props.screen   The name of the file, such as `users.php`.
 */
export default function AdminApp( {
	postType,
	screen: file,
}: {
	postType?: string;
	screen?: string;
} ) {
	if ( postType ) {
		return <AdminPostList postType={ postType } />;
	}
	const screen = wp_admin_app_get_screen_data();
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
