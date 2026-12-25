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

/** What the items of a list are, with `%s` for how many: "%s category" and "%s categories". */
export type ItemWords = [ one: string, several: string ];

/**
 * Returns the number of items with the word for them, such as "3 categories".
 *
 * @param count The number of items.
 * @param words What they are. Otherwise, they are items.
 */
export const getItems = ( count: number, words?: ItemWords | null ) =>
	(
		words?.[ count === 1 ? 0 : 1 ] ??
		/* translators: %s: Number of items. */
		_n( '%s item', '%s items', count )
	).replace( '%s', count.toLocaleString() );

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
