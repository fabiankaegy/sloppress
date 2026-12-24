import type { Columns, Widget } from '../dashboard/types';

/** The names of the contexts of the meta boxes, in the order of the columns. */
export const CONTEXTS = [ 'normal', 'side', 'advanced' ];

/** What `wp_admin_app_read_meta_boxes()` returns as `boxes`. */
export interface MetaBoxes {
	/** The ID of the screen, for the options of the user. */
	page: string;
	columns: Columns;
	/** The boxes that the form has in another place, such as the one with the button to save. */
	fixed: Columns;
	closed: string[];
	hidden: string[];
	widgets: Record< string, Widget >;
	nonces: { boxes: string; order: string };
}
