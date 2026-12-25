import type { Action, RenderModalProps } from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { backup, drawerRight, external, trash } from '@wordpress/icons';
import { clickRowAction } from '@wordpress/routes-admin-app/row-action';
import type { ReactNode } from 'react';
import { InputControl, Text } from '@wordpress/ui';
import { ActionDialog } from '../admin-screen/action-dialog';
import {
	CANNOT_BE_UNDONE,
	getDeleteLabel,
	getDeleteQuestion,
	getItems,
	type ItemWords,
	type Question,
} from '../admin-screen/questions';
import { getText } from './get-text';
import type { Item, ListAction, Screen } from './types';

export interface ActionParts< T = Item > {
	icon?: ReactNode;
	/** What to confirm before the action runs. */
	getQuestion?: ( items: T[], words?: ItemWords | null ) => Question;
	/** The same, for an action that only asks about some items. */
	getRareQuestion?: (
		items: T[],
		words?: ItemWords | null
	) => Question | undefined;
	/** The text of the button, when there is no question. */
	submitLabel?: string;
	/** Whether it deletes something, when there is no question. */
	isDestructive?: boolean;
	/** The input for the new value. */
	input?: {
		label: string;
		type?: 'number';
		help?: string;
		getValue: ( item: T ) => string;
	};
	getMessage: ( items: T[] ) => string;
}

const getTitle = ( items: Item[] ) => items[ 0 ].title || __( '(no title)' );

/**
 * Returns what visitors see when the homepage or the posts page is gone.
 *
 * @param items The posts that are gone then.
 */
function getSitePageText( items: Item[] ) {
	const has = ( page: Item[ 'sitePage' ] ) =>
		items.some( ( { sitePage } ) => sitePage === page );
	if ( has( 'homepage' ) ) {
		return __(
			'This is your homepage. Without it, visitors see your latest posts there.'
		);
	}
	return has( 'posts' )
		? __(
				'This page shows your latest posts. Without it, they have no page of their own.'
			)
		: undefined;
}

/**
 * Returns the question before posts go to the trash. There is an "Undo" after it, so only
 * what visitors see at once needs a question.
 *
 * @param items The posts.
 */
function getTrashQuestion(
	items: Item[],
	words?: ItemWords | null
): Question | undefined {
	const text = getSitePageText( items );
	return text
		? {
				title:
					items.length === 1
						? sprintf(
								/* translators: %s: Title of a page. */
								__( 'Move “%s” to the trash?' ),
								getTitle( items )
							)
						: sprintf(
								/* translators: %s: Number of posts and what they are, such as "3 pages". */
								__( 'Move %s to the trash?' ),
								getItems( items.length, words )
							),
				label: __( 'Move to trash' ),
				text,
			}
		: undefined;
}

const getAllPagesText = ( items: Item[] ) =>
	items.some( ( { isPartial } ) => isPartial )
		? __( 'They are on all pages of this list, not only on this one.' )
		: undefined;

/** The parts of the actions that change posts. The server has their names, and runs them. */
export const getActionParts = (): Record< string, ActionParts > => ( {
	'move-to-trash': {
		icon: trash,
		getRareQuestion: getTrashQuestion,
		getMessage: ( items ) =>
			items.length === 1
				? sprintf(
						/* translators: %s: The item's title. */
						__( '"%s" moved to the trash.' ),
						getTitle( items )
					)
				: sprintf(
						/* translators: %d: The number of items. */
						_n(
							'%d item moved to the trash.',
							'%d items moved to the trash.',
							items.length
						),
						items.length
					),
	},
	restore: {
		icon: backup,
		getMessage: ( items ) =>
			items.length === 1
				? sprintf(
						/* translators: %s: The title of a post. */
						__( '"%s" has been restored.' ),
						getTitle( items )
					)
				: sprintf(
						/* translators: %d: The number of posts. */
						__( '%d posts have been restored.' ),
						items.length
					),
	},
	'permanently-delete': {
		icon: trash,
		getQuestion: ( items, words ) => ( {
			title: getDeleteQuestion(
				items.map( ( { title } ) => title ),
				words
			),
			label: getDeleteLabel(
				items.length,
				__( 'Delete permanently' ),
				words
			),
			text: [
				getAllPagesText( items ),
				getSitePageText( items ),
				CANNOT_BE_UNDONE(),
			]
				.filter( Boolean )
				.join( ' ' ),
			isDestructive: true,
		} ),
		getMessage: ( items ) =>
			items.length === 1
				? sprintf(
						/* translators: %s: The posts's title. */
						__( '"%s" permanently deleted.' ),
						getTitle( items )
					)
				: __( 'The items were permanently deleted.' ),
	},
	'rename-post': {
		input: {
			label: __( 'Name' ),
			getValue: ( { title } ) => title,
		},
		getMessage: () => __( 'Name updated' ),
	},
	'order-pages': {
		input: {
			label: __( 'Order' ),
			type: 'number',
			help: __(
				'Determines the order of pages. Pages with the same order value are sorted alphabetically. Negative order values are supported.'
			),
			getValue: ( { order } ) => String( order ),
		},
		getMessage: () => __( 'Order updated.' ),
	},
	'set-as-homepage': {
		getQuestion: ( items ) => ( {
			title: sprintf(
				/* translators: %s: Title of a page. */
				__( 'Set “%s” as the homepage?' ),
				getTitle( items )
			),
			label: __( 'Set homepage' ),
			text: __( 'Visitors see it first when they open your site.' ),
		} ),
		getMessage: () => __( 'Homepage updated.' ),
	},
	'set-as-posts-page': {
		getQuestion: ( items ) => ( {
			title: sprintf(
				/* translators: %s: Title of a page. */
				__( 'Set “%s” as the posts page?' ),
				getTitle( items )
			),
			label: __( 'Set posts page' ),
			text: __(
				'It shows your latest posts, instead of its own content.'
			),
		} ),
		getMessage: () => __( 'Posts page updated.' ),
	},
} );

/**
 * What is in the dialog of an action: its question, or an input for the new value.
 *
 * @param props
 * @param props.items      The items.
 * @param props.closeModal Closes the dialog.
 * @param props.parts      What the dialog shows.
 * @param props.words      What the items are.
 * @param props.run        Runs the action.
 * @param props.children   What to know before that, such as where the item is used.
 * @param props.isWaiting  Whether that is not there yet.
 */
export function ActionForm< T >( {
	items,
	closeModal,
	parts,
	words,
	run,
	children,
	isWaiting,
}: RenderModalProps< T > & {
	parts: Omit< ActionParts< T >, 'getMessage' >;
	words?: ItemWords | null;
	run: ( items: T[], value?: string ) => void;
	children?: ReactNode;
	isWaiting?: boolean;
} ) {
	const { getQuestion, input, submitLabel, isDestructive } = parts;
	const question = getQuestion?.( items, words );
	const [ value, setValue ] = useState(
		() => input?.getValue( items[ 0 ] ) ?? ''
	);
	return (
		<ActionDialog
			label={ question?.label ?? submitLabel ?? __( 'Save' ) }
			isDestructive={ question?.isDestructive ?? isDestructive }
			isDisabled={ isWaiting }
			closeModal={ closeModal }
			onConfirm={ () => run( items, value ) }
		>
			{ question && <Text>{ question.text }</Text> }
			{ children }
			{ input && (
				<InputControl
					label={ input.label }
					description={ input.help }
					type={ input.type ?? 'text' }
					value={ value }
					onValueChange={ setValue }
					required
				/>
			) }
		</ActionDialog>
	);
}

/**
 * Returns the actions of the list.
 *
 * @param options
 * @param options.screen      The data of the screen.
 * @param options.items       The posts on the page.
 * @param options.runAction   Runs an action of core. The function returns the message for when it is done.
 * @param options.onAsk       Shows a question that an action only sometimes has. The function runs the action.
 * @param options.onQuickEdit Opens the form to edit posts.
 * @param options.onHomepage  Opens the homepage settings.
 * @param options.onEdit      Opens the form of a post, when there is one in the list. Quick edit is only for more then.
 * @return The actions for `DataViews`.
 */
export function usePostActions( {
	screen,
	items: allItems,
	runAction,
	onAsk,
	onQuickEdit,
	onHomepage,
	onEdit,
}: {
	screen: Screen;
	items: Item[];
	runAction: (
		id: string,
		items: Item[],
		getMessage: ( items: Item[] ) => string,
		value?: string
	) => void;
	onAsk: ( question: Question, run: () => void ) => void;
	onQuickEdit: ( items: Item[] ) => void;
	onHomepage: ( items: Item[] ) => void;
	onEdit?: ( item: Item ) => void;
} ): Action< Item >[] {
	// All rows render again with a new action, and most changes of a post do not change these.
	const rowActionNames = Array.from(
		new Set(
			allItems.flatMap( ( { rowActions } ) => Object.keys( rowActions ) )
		)
	).join( '\n' );
	return useMemo( () => {
		const allParts = getActionParts();
		const words = screen.itemWords;
		const isEligible = ( id: string ) => ( item: Item ) =>
			item.actions.includes( id );

		const getAction = ( {
			id,
			label,
			supportsBulk,
		}: ListAction ): Action< Item > | null => {
			const base = { id, supportsBulk, isEligible: isEligible( id ) };
			if ( id === 'quick-edit' ) {
				return {
					...base,
					label: ( items ) => {
						if ( items.length > 1 ) {
							return __( 'Bulk edit' );
						}
						return onEdit ? __( 'Edit' ) : label;
					},
					icon: drawerRight,
					isPrimary: true,
					callback: ( items ) =>
						onEdit && items.length === 1
							? onEdit( items[ 0 ] )
							: onQuickEdit( items ),
				};
			}
			if ( id === 'homepage-settings' ) {
				return { ...base, label, callback: onHomepage };
			}
			if ( id === 'view-post' ) {
				return {
					...base,
					label,
					icon: external,
					callback: ( [ { link } ] ) =>
						void window.open( link, '_blank' ),
				};
			}
			if ( id === 'view-post-revisions' ) {
				return {
					...base,
					label: ( [ item ] ) =>
						sprintf(
							/* translators: %d: number of revisions. */
							__( 'View revisions (%d)' ),
							item?.revisions?.count ?? 0
						),
					callback: ( [ { revisions } ] ) =>
						window.location.assign(
							`revision.php?revision=${ revisions?.id }`
						),
				};
			}

			const parts = allParts[ id ];
			if ( ! parts ) {
				return null;
			}
			const run = ( items: Item[], value?: string ) =>
				runAction( id, items, parts.getMessage, value );
			const { input, getQuestion, getRareQuestion } = parts;
			if ( ! input && ! getQuestion ) {
				return {
					...base,
					label,
					icon: parts.icon,
					callback: ( items ) => {
						const question = getRareQuestion?.( items, words );
						if ( question ) {
							onAsk( question, () => run( items ) );
						} else {
							run( items );
						}
					},
				};
			}
			return {
				...base,
				label,
				icon: parts.icon,
				modalHeader: getQuestion
					? ( items ) => getQuestion( items, words ).title
					: label,
				modalSize: 'small',
				modalFocusOnMount: 'firstContentElement',
				RenderModal: ( props ) => (
					<ActionForm
						{ ...props }
						parts={ parts }
						words={ words }
						run={ run }
					/>
				),
			};
		};

		const names = rowActionNames ? rowActionNames.split( '\n' ) : [];
		const rowActions = names.map( ( name ): Action< Item > => ( {
			id: `row-${ name }`,
			label: ( [ item ] ) =>
				getText( item?.rowActions[ name ] ?? '' ) || name,
			isEligible: ( item ) => !! item.rowActions[ name ],
			callback: ( [ item ] ) => clickRowAction( item.rowActions[ name ] ),
		} ) );

		// WordPress runs these on the server, and comes back with a notice.
		const bulkActions = screen.bulkActions.map(
			( { id, label } ): Action< Item > => ( {
				id: `bulk-${ id }`,
				label,
				supportsBulk: true,
				// A homepage with the latest posts is not a post. The URL has no room for the
				// posts of all pages.
				isEligible: ( item ) => !! item.id && ! item.isPartial,
				callback: ( items ) => {
					const url = new URL( screen.bulkUrl );
					url.searchParams.set( 'action', id );
					items.forEach( ( item ) =>
						url.searchParams.append( 'post[]', String( item.id ) )
					);
					window.location.assign( url );
				},
			} )
		);
		return [
			...screen.actions
				.map( getAction )
				.filter( ( action ) => !! action ),
			...rowActions,
			...bulkActions,
		];
	}, [
		screen,
		rowActionNames,
		runAction,
		onAsk,
		onQuickEdit,
		onHomepage,
		onEdit,
	] );
}
