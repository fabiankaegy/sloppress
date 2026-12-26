import { useEvent } from '@wordpress/compose';
import type { Action, RenderModalProps } from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	check,
	cloud,
	comment,
	external,
	pencil,
	trash,
	undo,
} from '@wordpress/icons';
import {
	canShowAgain,
	inOrder,
	type AdminScreenState,
	type SendInit,
	waitForScripts,
} from '@wordpress/routes-admin-app';
import { clickRowAction } from '@wordpress/routes-admin-app/row-action';
import {
	revertChange,
	type ListChange,
	type ListState,
} from '@wordpress/routes-admin-app/list';
import { SelectControl, Text, TextareaControl } from '@wordpress/ui';
import { ActionDialog } from './action-dialog';
import { getListChange, getRoleChange } from './list-changes';
import {
	CANNOT_BE_UNDONE,
	getDeleteLabel,
	getDeleteQuestion,
	getQuestion,
} from './questions';
import type { List, ListAction, Row, Screen } from './types';
import { canRunUpdates, runUpdates } from './updates';

const ICONS: Record< string, Action< Row >[ 'icon' ] > = {
	approve: check,
	delete: trash,
	edit: pencil,
	remove: trash,
	trash,
	untrash: undo,
	update: cloud,
	view: external,
};

const PRIMARY = [ 'approve', 'edit' ];

/** A list with the changes that the server has not made yet, and what its actions need. */
export interface ChangedList extends ListState< Row > {
	screen: Screen;
	/** The list, as the server has it. */
	list: List;
	/** Sends requests. */
	submit: AdminScreenState[ 'submit' ];
	/** Shows a change before the server has made it. */
	showChange: ( change: ListChange< Row > ) => void;
}

/**
 * Sends a request, and shows until the answer is there what it changes.
 *
 * @param changedList            What `useChangedList()` returned.
 * @param changedList.rows
 * @param changedList.submit
 * @param changedList.showChange
 * @param change                 The change.
 * @param items                  The rows that it is for.
 * @param request                The request.
 */
const submitChange = (
	{ rows, submit, showChange }: ChangedList,
	change: ListChange< Row >,
	items: Row[],
	request: [ string, RequestInit? ]
) => {
	const [ url, init ] = request;
	return submit( ( send ) => {
		showChange( change );
		return inOrder( () =>
			send( url, init, () =>
				showChange( revertChange( change, rows, items ) )
			)
		);
	} );
};

/**
 * Clicks the control of the classic table, which is still in the page. Scripts of
 * plugins can listen to it. When none stops the click, `useForms()` sends the request.
 * A link that is not among the row actions there, such as "Visit plugin site", is
 * clicked in a copy.
 *
 * @param item The row.
 * @param id   The name of the row action.
 */
async function clickControl( item: Row, id: string ) {
	await waitForScripts();
	const control = document.querySelector< HTMLElement >(
		`[data-admin-app-row="${ CSS.escape( item.id ) }"] [data-admin-app-control="${ CSS.escape( id ) }"]`
	);
	const html = item.actions[ id ]?.html;
	if ( control ) {
		control.click();
	} else if ( html ) {
		await clickRowAction( html );
	}
}

/**
 * Runs a bulk action with the controls of the classic table, which is still in the page.
 *
 * @param items  The rows.
 * @param bulkId The name of the bulk action.
 */
async function clickBulkAction( items: Row[], bulkId: string ) {
	await waitForScripts();
	const ids = new Set( items.map( ( { id } ) => id ) );
	document
		.querySelectorAll< HTMLInputElement >(
			'[data-admin-app-row] .check-column input[type="checkbox"]'
		)
		.forEach( ( input ) => ( input.checked = ids.has( input.value ) ) );
	const select = document.querySelector< HTMLSelectElement >(
		'#bulk-action-selector-top'
	);
	if ( select ) {
		select.value = bulkId;
		document.getElementById( 'doaction' )?.click();
	}
}

/**
 * Runs an action of a list.
 *
 * It sends what the classic list sends. WordPress answers with the list for the
 * ones that only change something, so those need no page load.
 *
 * @param changedList What `useChangedList()` returned.
 * @param listAction  The action.
 * @param items       The rows.
 */
export async function runListAction(
	changedList: ChangedList,
	listAction: ListAction,
	items: Row[]
) {
	const { screen, list, submit } = changedList;
	const { id, bulkId, isRun, isOpen, isClick, form } = listAction;
	const action = items[ 0 ].actions[ id ];
	const isOne = items.length === 1 && !! action;
	const { itemType } = list;
	if ( itemType && ( id === 'update' || id === 'delete' ) ) {
		if ( canRunUpdates() ) {
			await submit( ( send ) =>
				runUpdates( `${ id }-${ itemType }`, items, send )
			);
		} else {
			// The script of WordPress asks for the credentials of the server.
			await clickControl( items[ 0 ], id );
		}
		return;
	}
	if ( isOne && isClick ) {
		await clickControl( items[ 0 ], id );
		return;
	}
	if ( isClick && bulkId && ! itemType ) {
		await clickBulkAction( items, bulkId );
		return;
	}
	// Without markup, only the request for several rows does it.
	if ( isOne && action.html && ! ( ( isRun || isOpen ) && action.href ) ) {
		await clickRowAction( action.html );
		return;
	}
	let request: [ string, SendInit? ];
	if ( isOne && action.href ) {
		request = [ new URL( action.href, window.location.href ).href ];
	} else if ( form ) {
		request = getBulkRequest( { ...list, form }, items, {} );
	} else {
		request = getBulkRequest( list, items, { action: bulkId ?? id } );
	}
	if ( isOpen && canShowAgain() ) {
		const [ url, init ] = request;
		await submit( ( send ) => send( url, { ...init, opensScreen: true } ) );
		return;
	}
	if ( isRun && ( ! ( list.isKept || list.isSortable ) || canShowAgain() ) ) {
		const change = getListChange( screen, list, id, items );
		await ( change
			? submitChange( changedList, change, items, request )
			: submit( ( send ) => send( ...request ) ) );
	} else {
		openRequest( ...request );
	}
}

/**
 * Returns the request of the classic list for an action on several rows.
 *
 * @param list   The list.
 * @param items  The rows.
 * @param values The controls that say what to do.
 * @return The URL, and the options for `fetch()`.
 */
export function getBulkRequest(
	list: List,
	items: Row[],
	values: Record< string, string >
): [ string, RequestInit | undefined ] {
	const form = list.form!;
	const data = new URLSearchParams( form.fields );
	Object.entries( values ).forEach( ( [ name, value ] ) =>
		data.set( name, value )
	);
	items.forEach( ( { id } ) => data.append( form.name, id ) );
	// Without it, `users.php` leads back to the first page of all users.
	const referrer = data.get( '_wp_http_referer' );
	if ( referrer ) {
		data.set( 'wp_http_referer', referrer );
	}
	const url = new URL(
		form.url || window.location.href,
		window.location.href
	);
	if ( form.method === 'post' ) {
		return [ url.href, { method: 'POST', body: data } ];
	}
	url.search = data.toString();
	return [ url.href, undefined ];
}

/**
 * Sends a request with a page load, because it leads to another screen, or because
 * only the plugin knows what it does.
 *
 * @param url  The URL.
 * @param init The request.
 */
function openRequest( url: string, init?: RequestInit ) {
	if ( ! init ) {
		window.location.assign( url );
		return;
	}
	const form = document.createElement( 'form' );
	form.method = 'post';
	form.action = url;
	form.hidden = true;
	for ( const [ name, value ] of init.body as URLSearchParams ) {
		const input = document.createElement( 'input' );
		input.name = name;
		input.value = value;
		form.append( input );
	}
	document.body.append( form );
	// A field can have the name `submit`.
	HTMLFormElement.prototype.submit.call( form );
}

function RoleDialog( {
	list,
	closeModal,
	onConfirm,
}: RenderModalProps< Row > & {
	list: List;
	onConfirm: ( role: string ) => void;
} ) {
	const [ role, setRole ] = useState( '' );
	return (
		<ActionDialog
			label={ __( 'Change' ) }
			isDisabled={ ! role }
			closeModal={ closeModal }
			onConfirm={ () => onConfirm( role ) }
		>
			<SelectControl
				label={ __( 'New role' ) }
				placeholder={ __( 'Select a role' ) }
				items={ list.roles! }
				onValueChange={ ( item ) => setRole( item?.value ?? '' ) }
			/>
		</ActionDialog>
	);
}

function ReplyDialog( {
	items: [ item ],
	closeModal,
	onConfirm,
}: RenderModalProps< Row > & {
	onConfirm: ( text: string ) => Promise< boolean >;
} ) {
	const [ text, setText ] = useState( '' );
	return (
		<ActionDialog
			label={
				item.reply?.isPending
					? __( 'Approve and reply' )
					: __( 'Reply' )
			}
			isDisabled={ ! text.trim() }
			closeModal={ closeModal }
			onConfirm={ () => onConfirm( text ) }
		>
			<TextareaControl
				label={ __( 'Your reply' ) }
				value={ text }
				onValueChange={ setText }
				rows={ 6 }
			/>
		</ActionDialog>
	);
}

/**
 * Replies to a comment, with the request of the classic list.
 *
 * @param list  The list.
 * @param reply What the request needs to know about the comment.
 * @param text  The reply.
 */
async function sendReply( list: List, reply: Row[ 'reply' ], text: string ) {
	const response = await window.fetch( 'admin-ajax.php', {
		method: 'POST',
		body: new URLSearchParams( {
			action: 'replyto-comment',
			mode: 'dashboard',
			comment_ID: String( reply!.commentId ),
			comment_post_ID: String( reply!.postId ),
			content: text,
			approve_parent: reply!.isPending ? '1' : '',
			'_ajax_nonce-replyto-comment': list.replyNonce ?? '',
		} ),
	} );
	if ( ! response.ok ) {
		const answer = new DOMParser().parseFromString(
			await response.text(),
			'text/html'
		);
		throw new Error(
			answer.body.textContent?.trim() ||
				__( 'The reply could not be sent.' )
		);
	}
}

/**
 * Returns the name of the action that takes back another one, such as "unspam" for "spam".
 * A row that has one of them does not need the other.
 *
 * @param id The name of the action.
 */
const getOpposite = ( id: string ) =>
	id.startsWith( 'un' ) ? id.slice( 2 ) : `un${ id }`;

/** How many names a dialog has. */
const MAX_NAMES = 5;

/**
 * Returns the names of the rows that an action is for.
 *
 * @param items The rows.
 */
function getNames( items: Row[] ): string {
	const names = items
		.slice( 0, MAX_NAMES )
		.map( ( { title } ) => title )
		.join( ', ' );
	const count = items.length - MAX_NAMES;
	return count > 0
		? sprintf(
				/* translators: 1: List of names, 2: Number of items. */
				_n( '%1$s and %2$d more', '%1$s and %2$d more', count ),
				names,
				count
			)
		: names;
}

/**
 * Returns the question before items are deleted.
 *
 * @param file  The name of the file of the screen.
 * @param items The items.
 * @param words What they are.
 */
const getDeleteTitle = (
	file: string,
	items: Row[],
	words: List[ 'itemWords' ]
) =>
	file === 'edit-comments.php' && items.length === 1
		? /* translators: %s: Name of the person who wrote a comment. */
			sprintf( __( 'Delete the comment by %s?' ), items[ 0 ].title )
		: getDeleteQuestion(
				items.map( ( { title } ) => title ),
				words
			);

/**
 * Returns the actions of a list: the row actions, and the bulk actions.
 *
 * @param changedList What `useChangedList()` returned.
 * @return The actions for `DataViews`.
 */
export function useListActions( changedList: ChangedList ): Action< Row >[] {
	const { screen, list, submit } = changedList;
	// All rows render again with a new action, so these do not depend on the changes.
	const getChangedList = useEvent( () => changedList );
	return useMemo( () => {
		// Where the title already leads to the same screen, "Edit" is only in the menu.
		const isEditInTitle = list.rows.some(
			( { href, isLinked, actions: { edit } } ) =>
				!! href && isLinked !== false && href === edit?.href
		);
		const getAction = ( action: ListAction ): Action< Row > => {
			const { id, label, bulkId, isRun, confirm } = action;
			const run = ( items: Row[] ) =>
				runListAction( getChangedList(), action, items );
			const base = {
				id,
				label,
				icon: ICONS[ id ],
				isPrimary:
					PRIMARY.includes( id ) &&
					! ( id === 'edit' && isEditInTitle ),
				supportsBulk: !! bulkId,
				isEligible: ( item: Row ) =>
					!! item.actions[ id ] ||
					// The bulk action of a plugin has no link in the rows.
					( !! bulkId &&
						! action.isInRow &&
						! item.actions[ getOpposite( id ) ] &&
						! list.itemType &&
						item.isSelectable &&
						! list.rows.some( ( { actions } ) => actions[ id ] ) ),
			};
			const isDelete = id === 'delete' && ( isRun || !! list.itemType );
			if ( ! confirm && ! isDelete ) {
				return { ...base, callback: ( items ) => void run( items ) };
			}
			return {
				...base,
				modalHeader: ( items ) =>
					confirm
						? getQuestion( label )
						: getDeleteTitle( screen.file, items, list.itemWords ),
				modalSize: 'small',
				modalFocusOnMount: 'firstContentElement',
				RenderModal: ( { items, closeModal } ) => (
					<ActionDialog
						label={
							confirm
								? label
								: getDeleteLabel(
										items.length,
										label,
										list.itemWords
									)
						}
						isDestructive={ [ 'delete', 'remove' ].includes( id ) }
						closeModal={ closeModal }
						onConfirm={ () => {
							const isDone = run( items );
							return getListChange( screen, list, id, items )
								? undefined
								: isDone;
						} }
					>
						{ confirm ? (
							<>
								<Text variant="heading-md">
									{ getNames( items ) }
								</Text>
								<Text>{ confirm }</Text>
							</>
						) : (
							<Text>{ CANNOT_BE_UNDONE() }</Text>
						) }
					</ActionDialog>
				),
			};
		};

		const actions = list.actions.map( getAction );
		if ( list.replyNonce ) {
			actions.unshift( {
				id: 'reply',
				label: __( 'Reply' ),
				icon: comment,
				isPrimary: true,
				isEligible: ( { reply } ) => !! reply,
				modalHeader: ( [ { title } ] ) =>
					/* translators: %s: Name of the person who wrote a comment. */
					sprintf( __( 'Reply to %s' ), title ),
				modalFocusOnMount: 'firstContentElement',
				RenderModal: ( props ) => (
					<ReplyDialog
						{ ...props }
						onConfirm={ ( text ) =>
							submit( async ( send ) => {
								await sendReply(
									list,
									props.items[ 0 ].reply,
									text
								);
								await send( window.location.href );
							} )
						}
					/>
				),
			} );
		}
		if ( list.roles ) {
			actions.push( {
				id: 'change-role',
				label: __( 'Change role' ),
				supportsBulk: true,
				isEligible: ( { isSelectable } ) => isSelectable,
				modalHeader: __( 'Change role' ),
				modalFocusOnMount: 'firstContentElement',
				RenderModal: ( props ) => (
					<RoleDialog
						{ ...props }
						list={ list }
						onConfirm={ ( role ) =>
							void submitChange(
								getChangedList(),
								getRoleChange(
									list.roles!.find(
										( { value } ) => value === role
									)!.label,
									props.items
								),
								props.items,
								getBulkRequest( list, props.items, {
									new_role: role,
									changeit: '1',
								} )
							)
						}
					/>
				),
			} );
		}
		return actions;
	}, [ screen, list, submit, getChangedList ] );
}
