import { Button as WCButton } from '@wordpress/components';
import type { Action, RenderModalProps } from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { backup, drawerRight, external, trash } from '@wordpress/icons';
import { clickRowAction } from '@wordpress/routes-admin-app';
import type { ReactNode } from 'react';
import { InputControl, Stack, Text } from '@wordpress/ui';
import type { Item, ListAction, Screen } from './types';

export interface ActionParts< T = Item > {
	icon?: ReactNode;
	/** What to confirm before the action runs. */
	getQuestion?: ( items: T[] ) => string;
	/** What else happens then. */
	getConsequence?: ( items: T[] ) => string | undefined;
	submitLabel?: string;
	/** Whether it deletes something for good. */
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
function getSitePageConsequence( items: Item[] ) {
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

/** The parts of the actions that change posts. The server has their names, and runs them. */
const getActionParts = (): Record< string, ActionParts > => ( {
	'move-to-trash': {
		icon: trash,
		submitLabel: __( 'Move to trash' ),
		getQuestion: ( items ) =>
			items.length === 1
				? sprintf(
						// translators: %s: The item's title.
						__(
							'Are you sure you want to move "%s" to the trash?'
						),
						getTitle( items )
					)
				: sprintf(
						// translators: %d: The number of items (2 or more).
						_n(
							'Are you sure you want to move %d item to the trash?',
							'Are you sure you want to move %d items to the trash?',
							items.length
						),
						items.length
					),
		getConsequence: getSitePageConsequence,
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
		submitLabel: __( 'Delete permanently' ),
		getQuestion: ( items ) =>
			items.length === 1
				? sprintf(
						// translators: %s: The item's title.
						__(
							'Are you sure you want to permanently delete "%s"?'
						),
						getTitle( items )
					)
				: sprintf(
						// translators: %d: number of items to delete.
						_n(
							'Are you sure you want to permanently delete %d item?',
							'Are you sure you want to permanently delete %d items?',
							items.length
						),
						items.length
					),
		getMessage: ( items ) =>
			items.length === 1
				? sprintf(
						/* translators: %s: The posts's title. */
						__( '"%s" permanently deleted.' ),
						getTitle( items )
					)
				: __( 'The items were permanently deleted.' ),
		getConsequence: getSitePageConsequence,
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
		submitLabel: __( 'Set homepage' ),
		getQuestion: ( items ) =>
			sprintf(
				// translators: %s: Title of a page.
				__( 'Set "%s" as the site homepage?' ),
				getTitle( items )
			),
		getMessage: () => __( 'Homepage updated.' ),
	},
	'set-as-posts-page': {
		submitLabel: __( 'Set posts page' ),
		getQuestion: ( items ) =>
			sprintf(
				// translators: %s: Title of a page.
				__( 'Set "%s" as the posts page?' ),
				getTitle( items )
			),
		getMessage: () => __( 'Posts page updated.' ),
	},
} );

/**
 * The form in the dialog of an action.
 *
 * @param props
 * @param props.items      The items.
 * @param props.closeModal Closes the dialog.
 * @param props.parts      The parts of the action.
 * @param props.run        Runs the action.
 * @param props.children   What someone should know before.
 * @param props.isWaiting  Whether that is not there yet.
 */
export function ActionForm< T >( {
	items,
	closeModal,
	parts,
	run,
	children,
	isWaiting,
}: RenderModalProps< T > & {
	parts: Omit< ActionParts< T >, 'getMessage' >;
	run: ( items: T[], value?: string ) => void;
	children?: ReactNode;
	isWaiting?: boolean;
} ) {
	const { getQuestion, getConsequence, input, submitLabel, isDestructive } =
		parts;
	const consequence = getConsequence?.( items );
	const [ value, setValue ] = useState(
		() => input?.getValue( items[ 0 ] ) ?? ''
	);

	return (
		<form
			onSubmit={ ( event ) => {
				event.preventDefault();
				// The list shows the change at once.
				closeModal?.();
				run( items, input && value );
			} }
		>
			<Stack direction="column" gap="lg">
				{ getQuestion && <Text>{ getQuestion( items ) }</Text> }
				{ ( items as { isPartial?: boolean }[] ).some(
					( { isPartial } ) => isPartial
				) && (
					<Text>
						{ __(
							'They are on all pages of this list, not only on this one.'
						) }
					</Text>
				) }
				{ consequence && <Text>{ consequence }</Text> }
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
				<Stack direction="row" gap="sm" justify="flex-end">
					<WCButton
						__next40pxDefaultSize
						variant="tertiary"
						onClick={ closeModal }
					>
						{ __( 'Cancel' ) }
					</WCButton>
					<WCButton
						__next40pxDefaultSize
						variant="primary"
						isDestructive={ isDestructive }
						disabled={ isWaiting }
						accessibleWhenDisabled
						type="submit"
					>
						{ submitLabel ?? __( 'Save' ) }
					</WCButton>
				</Stack>
			</Stack>
		</form>
	);
}

/**
 * Returns the actions of the list.
 *
 * @param options
 * @param options.screen      The data of the screen.
 * @param options.items       The posts on the page.
 * @param options.runAction   Runs an action of core. The function returns the message for when it is done.
 * @param options.onQuickEdit Opens the form to edit posts.
 * @param options.onEdit      Opens the form of a post, when there is one in the list. Quick edit is only for more then.
 * @param options.onHomepage  Opens the homepage settings.
 * @return The actions for `DataViews`.
 */
export function usePostActions( {
	screen,
	items: allItems,
	runAction,
	onQuickEdit,
	onEdit,
	onHomepage,
}: {
	screen: Screen;
	items: Item[];
	runAction: (
		id: string,
		items: Item[],
		getMessage: ( items: Item[] ) => string,
		value?: string
	) => void;
	onQuickEdit: ( items: Item[] ) => void;
	onEdit?: ( item: Item ) => void;
	onHomepage: ( items: Item[] ) => void;
} ): Action< Item >[] {
	return useMemo( () => {
		const allParts = getActionParts();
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
			if ( ! parts.getQuestion && ! parts.input ) {
				return {
					...base,
					label,
					icon: parts.icon,
					callback: ( items ) => run( items ),
				};
			}
			return {
				...base,
				label,
				icon: parts.icon,
				modalHeader: label,
				hideModalHeader: ! parts.input,
				modalFocusOnMount: 'firstContentElement',
				RenderModal: ( props ) => (
					<ActionForm { ...props } parts={ parts } run={ run } />
				),
			};
		};

		const names = new Set(
			allItems.flatMap( ( { rowActions } ) => Object.keys( rowActions ) )
		);
		const rowActions = Array.from( names, ( name ): Action< Item > => ( {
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
	}, [ screen, allItems, runAction, onQuickEdit, onEdit, onHomepage ] );
}

/**
 * Returns the text of markup.
 *
 * @param html The markup.
 */
function getText( html: string ) {
	if ( typeof document === 'undefined' ) {
		return html.replace( /<[^>]*>/g, '' ).trim();
	}
	const template = document.createElement( 'template' );
	template.innerHTML = html;
	return template.content.textContent?.trim() ?? '';
}
