import { Button as WCButton } from '@wordpress/components';
import type { Action, RenderModalProps } from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	check,
	comment,
	external,
	pencil,
	trash,
	undo,
} from '@wordpress/icons';
import { clickRowAction, type Send } from '@wordpress/routes-admin-app';
import { SelectControl, Stack, Text, TextareaControl } from '@wordpress/ui';
import type { ReactNode } from 'react';
import type { List, ListAction, Row } from './types';

type Submit = (
	run: ( sendRequest: Send ) => Promise< void >
) => Promise< void >;

const ICONS: Record< string, Action< Row >[ 'icon' ] > = {
	approve: check,
	delete: trash,
	edit: pencil,
	remove: trash,
	trash,
	untrash: undo,
	view: external,
};

const PRIMARY = [ 'approve', 'edit' ];

/**
 * Returns the request of the classic list for an action on several rows.
 *
 * @param list   The list.
 * @param items  The rows.
 * @param values The controls that say what to do.
 */
function getBulkRequest(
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

/**
 * The dialog of an action.
 *
 * @param props
 * @param props.label         The text of the button.
 * @param props.isDisabled    Whether something is missing.
 * @param props.isDestructive Whether it deletes something.
 * @param props.closeModal    Closes the dialog.
 * @param props.onConfirm     Runs the action.
 * @param props.children      The content.
 */
function ActionDialog( {
	label,
	isDisabled = false,
	isDestructive,
	closeModal,
	onConfirm,
	children,
}: {
	label: string;
	isDisabled?: boolean;
	isDestructive?: boolean;
	closeModal?: () => void;
	onConfirm: () => Promise< void >;
	children: ReactNode;
} ) {
	const [ isBusy, setIsBusy ] = useState( false );
	return (
		<form
			onSubmit={ async ( event ) => {
				event.preventDefault();
				setIsBusy( true );
				await onConfirm();
				closeModal?.();
			} }
		>
			<Stack direction="column" gap="xl">
				{ children }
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
						type="submit"
						isDestructive={ isDestructive }
						isBusy={ isBusy }
						disabled={ isBusy || isDisabled }
						accessibleWhenDisabled
					>
						{ label }
					</WCButton>
				</Stack>
			</Stack>
		</form>
	);
}

function RoleDialog( {
	list,
	closeModal,
	onConfirm,
}: RenderModalProps< Row > & {
	list: List;
	onConfirm: ( role: string ) => Promise< void >;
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
	onConfirm: ( text: string ) => Promise< void >;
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
 * Returns the actions of a list: the row actions, and the bulk actions.
 *
 * They send what the classic list sends. WordPress answers with the list for the
 * ones that only change something, so those need no page load.
 *
 * @param list   The list.
 * @param submit Sends requests.
 * @return The actions for `DataViews`.
 */
export function useListActions( list: List, submit: Submit ): Action< Row >[] {
	return useMemo( () => {
		const getAction = ( {
			id,
			label,
			isBulk,
			isRun,
		}: ListAction ): Action< Row > => {
			const run = async ( items: Row[] ) => {
				const action = items[ 0 ].actions[ id ];
				const href = items.length === 1 && action?.href;
				if ( items.length === 1 && action && ! ( isRun && href ) ) {
					clickRowAction( action.html );
					return;
				}
				const request: [ string, RequestInit? ] = href
					? [ new URL( href, window.location.href ).href ]
					: getBulkRequest( list, items, { action: id } );
				if ( isRun ) {
					await submit( ( send ) => send( ...request ) );
				} else {
					openRequest( ...request );
				}
			};
			const base = {
				id,
				label,
				icon: ICONS[ id ],
				isPrimary: PRIMARY.includes( id ),
				supportsBulk: isBulk,
				isEligible: ( item: Row ) =>
					!! item.actions[ id ] ||
					// The bulk action of a plugin has no link in the rows.
					( isBulk &&
						item.isSelectable &&
						! list.rows.some( ( { actions } ) => actions[ id ] ) ),
			};
			if ( id !== 'delete' || ! isRun ) {
				return { ...base, callback: ( items ) => void run( items ) };
			}
			return {
				...base,
				hideModalHeader: true,
				modalHeader: label,
				RenderModal: ( { items, closeModal } ) => (
					<ActionDialog
						label={ label }
						isDestructive
						closeModal={ closeModal }
						onConfirm={ () => run( items ) }
					>
						<Text>
							{ items.length === 1
								? sprintf(
										/* translators: %s: Title of an item. */
										__(
											'“%s” will be permanently deleted. This cannot be undone.'
										),
										items[ 0 ].title
									)
								: sprintf(
										/* translators: %d: Number of items. */
										_n(
											'%d item will be permanently deleted. This cannot be undone.',
											'%d items will be permanently deleted. This cannot be undone.',
											items.length
										),
										items.length
									) }
						</Text>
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
				RenderModal: ( props ) => (
					<RoleDialog
						{ ...props }
						list={ list }
						onConfirm={ ( role ) =>
							submit( ( send ) =>
								send(
									...getBulkRequest( list, props.items, {
										new_role: role,
										changeit: '1',
									} )
								)
							)
						}
					/>
				),
			} );
		}
		return actions;
	}, [ list, submit ] );
}
