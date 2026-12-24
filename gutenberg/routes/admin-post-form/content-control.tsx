import { createContext, useContext } from '@wordpress/element';
import { ServerHtml } from '@wordpress/routes-admin-app';
import type { PostBoxes } from './types';

/** The class of everything whose markup is from PHP and not from React. */
export const BOXES_CLASS = 'admin-post-form__boxes';

/** What the control of the content needs from its form. */
export const ContentContext = createContext< {
	boxes?: PostBoxes | null;
	isReadOnly?: boolean;
} >( {} );

/**
 * The control of the content: the classic editor, as `wp_editor()` prints it. So the buttons,
 * plugins and settings that other plugins add to it work.
 *
 * It has no value for React. The form reads it when someone saves, see `usePostBoxes()`.
 */
export function ContentControl() {
	const { boxes, isReadOnly } = useContext( ContentContext );
	return (
		boxes?.content && (
			<div className={ BOXES_CLASS } inert={ isReadOnly }>
				<ServerHtml name="content" html={ boxes.content } />
			</div>
		)
	);
}
