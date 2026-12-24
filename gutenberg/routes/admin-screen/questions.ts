import { __, _n, sprintf } from '@wordpress/i18n';

/** What a dialog says before an action. */
export interface Question {
	/** The question. */
	title: string;
	/** The text of the button. It names the action. */
	label: string;
	/** What is going to happen. */
	text: string;
	/** Whether it deletes something. */
	isDestructive?: boolean;
}

/** What a question says about an action that is final. */
export const CANNOT_BE_UNDONE = () => __( 'You can’t undo this.' );

/**
 * Returns the question before an action, for the title of its dialog.
 *
 * @param label The name of the action.
 */
export const getQuestion = ( label: string ) =>
	/* translators: %s: Name of an action, such as "Empty trash". */
	sprintf( __( '%s?' ), label );

/**
 * Returns the question before items are deleted, for the title of its dialog.
 *
 * @param names The names of the items.
 */
export const getDeleteQuestion = ( names: string[] ) =>
	names.length === 1
		? /* translators: %s: Name of an item. */
			sprintf( __( 'Delete “%s”?' ), names[ 0 ] || __( '(no title)' ) )
		: getQuestion( getDeleteLabel( names.length, '' ) );

/**
 * Returns the text of the button that deletes items.
 *
 * @param count The number of items.
 * @param label The name of the action, which is enough for one item.
 */
export const getDeleteLabel = ( count: number, label: string ) =>
	count === 1
		? label
		: sprintf(
				/* translators: %s: Number of items. */
				_n( 'Delete %s item', 'Delete %s items', count ),
				count.toLocaleString()
			);

/**
 * Returns what happens to everything in the trash or in the spam.
 *
 * @param count The number of items.
 */
export const getEmptyText = ( count: number ) =>
	sprintf(
		/* translators: %s: Number of items. */
		_n(
			'%s item will be deleted. You can’t undo this.',
			'%s items will be deleted. You can’t undo this.',
			count
		),
		count.toLocaleString()
	);
