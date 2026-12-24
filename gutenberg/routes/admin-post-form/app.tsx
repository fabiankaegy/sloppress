// The functions of PHP have the names that they have there.
/* eslint-disable camelcase, @eslint-community/eslint-comments/disable-enable-pair */
import { wp_admin_app_get_post_form_screen } from 'wordpress';
import { PostFormScreen } from './post-form-screen';

/**
 * The form of a post without content to write, at `post.php` and `post-new.php`.
 *
 * @param props
 * @param props.id The ID of the post.
 */
export default function AdminPostForm( { id }: { id: number } ) {
	return (
		<PostFormScreen
			key={ id }
			screen={ wp_admin_app_get_post_form_screen( id ) }
		/>
	);
}
