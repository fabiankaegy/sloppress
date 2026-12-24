import { Button as WCButton } from '@wordpress/components';
import type { Action, RenderModalProps } from '@wordpress/dataviews';
import { useMemo, useState, useTransition } from '@wordpress/element';
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { backup, drawerRight, external, trash } from '@wordpress/icons';
import { invalidateScreens } from '@wordpress/routes-admin-app';
import type { ReactNode } from 'react';
import { InputControl, Stack, Text } from '@wordpress/ui';
import type { Item, ListAction, Screen, ServerFunctions } from './types';

interface ActionParts {
	icon?: ReactNode;
	/** What to confirm before the action runs. */
	getQuestion?: ( items: Item[] ) => string;
	submitLabel?: string;
	/** The input for the new value. */
	input?: {
		label: string;
		type?: 'number';
		help?: string;
		getValue: ( item: Item ) => string;
	};
	getMessage: ( items: Item[] ) => string;
}

const getTitle = ( items: Item[] ) => items[ 0 ].title || __( '(no title)' );

/** The parts of the actions that change posts. The server has their names, and runs them. */
const getActionParts = (): Record< string, ActionParts > => ( {
	'move-to-trash': {
		icon: trash,
		submitLabel: _x( 'Trash', 'verb' ),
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
 * @param props.items      The posts.
 * @param props.closeModal Closes the dialog.
 * @param props.parts      The parts of the action.
 * @param props.run        Runs the action.
 */
function ActionForm( {
	items,
	closeModal,
	parts,
	run,
}: RenderModalProps< Item > & {
	parts: ActionParts;
	run: ( items: Item[], value?: string ) => Promise< void >;
} ) {
	const { getQuestion, input, submitLabel } = parts;
	const [ value, setValue ] = useState(
		() => input?.getValue( items[ 0 ] ) ?? ''
	);
	const [ isBusy, startTransition ] = useTransition();

	return (
		<form
			onSubmit={ ( event ) => {
				event.preventDefault();
				startTransition( async () => {
					await run( items, input && value );
					closeModal?.();
				} );
			} }
		>
			<Stack direction="column" gap="lg">
				{ getQuestion && <Text>{ getQuestion( items ) }</Text> }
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
						disabled={ isBusy }
						accessibleWhenDisabled
					>
						{ __( 'Cancel' ) }
					</WCButton>
					<WCButton
						__next40pxDefaultSize
						variant="primary"
						type="submit"
						isBusy={ isBusy }
						disabled={ isBusy }
						accessibleWhenDisabled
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
 * @param options.runAction   Runs an action on the server.
 * @param options.onQuickEdit Opens the form to edit posts.
 * @param options.onDone      Gets a message when an action has changed posts.
 * @return The actions for `DataViews`.
 */
export function usePostActions( {
	screen,
	items: allItems,
	runAction,
	onQuickEdit,
	onDone,
}: {
	screen: Screen;
	items: Item[];
	runAction: ServerFunctions[ 'runAction' ];
	onQuickEdit: ( items: Item[] ) => void;
	onDone: ( message: string ) => void;
} ): Action< Item >[] {
	const { postType, nonce } = screen;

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
					label: ( items ) =>
						items.length > 1 ? __( 'Bulk edit' ) : label,
					icon: drawerRight,
					isPrimary: true,
					callback: onQuickEdit,
				};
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
			const run = async ( items: Item[], value?: string ) => {
				const { done, errors } = await runAction(
					postType,
					nonce,
					id,
					items.map( ( item ) => item.id ),
					value
				).catch( ( error: unknown ) => {
					// eslint-disable-next-line no-console
					console.error( error );
					return {
						done: 0,
						errors: [
							__(
								'The action failed. Reload the page and try again.'
							),
						],
					};
				} );
				invalidateScreens();
				onDone(
					errors.length
						? errors.join( ' ' )
						: parts.getMessage( items.slice( 0, done ) )
				);
			};
			if ( ! parts.getQuestion && ! parts.input ) {
				return {
					...base,
					label,
					icon: parts.icon,
					callback: ( items ) => void run( items ),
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
		// eslint-disable-next-line react-hooks/exhaustive-deps -- The callbacks only set states.
	}, [ screen, allItems, postType, nonce ] );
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

/**
 * Clicks the link or the button of a row action, as if it was in the page. That
 * also runs the scripts that listen to it.
 *
 * @param html The markup of the row action.
 */
function clickRowAction( html: string ) {
	const container = document.createElement( 'div' );
	container.className = 'row-actions';
	container.hidden = true;
	container.innerHTML = html;
	document.getElementById( 'wpbody-content' )?.append( container );
	container.querySelector< HTMLElement >( 'a, button' )?.click();
	container.remove();
}
