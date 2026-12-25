import { __, _n, sprintf } from '@wordpress/i18n';
import { getItems, type ItemWords } from '../admin-app/item-count';

export { getItems, type ItemWords };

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
 * @param words What they are.
 */
export const getDeleteQuestion = (
	names: string[],
	words?: ItemWords | null
) =>
	names.length === 1
		? /* translators: %s: Name of an item. */
			sprintf( __( 'Delete “%s”?' ), names[ 0 ] || __( '(no title)' ) )
		: getQuestion( getDeleteLabel( names.length, '', words ) );

/**
 * Returns the text of the button that deletes items.
 *
 * @param count The number of items.
 * @param label The name of the action, which is enough for one item.
 * @param words What they are.
 */
export const getDeleteLabel = (
	count: number,
	label: string,
	words?: ItemWords | null
) =>
	count === 1
		? label
		: sprintf(
				/* translators: %s: Number of items and what they are, such as "3 categories". */
				__( 'Delete %s' ),
				getItems( count, words )
			);

/**
 * Returns the question before a theme becomes the one of the site.
 *
 * @param name The name of the theme.
 */
export const getActivateQuestion = ( name: string ): Question => ( {
	/* translators: %s: Name of a theme. */
	title: sprintf( __( 'Activate “%s”?' ), name ),
	label: __( 'Activate' ),
	text: __(
		'This changes how the whole site looks to visitors, immediately.'
	),
} );

/**
 * Returns what happens to everything in the trash or in the spam.
 *
 * @param count The number of items.
 * @param words What they are.
 */
export const getEmptyText = ( count: number, words?: ItemWords | null ) =>
	sprintf(
		/* translators: %s: Number of items and what they are, such as "3 comments". */
		_n(
			'%s will be deleted. You can’t undo this.',
			'%s will be deleted. You can’t undo this.',
			count
		),
		getItems( count, words )
	);
