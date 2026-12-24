import type {
	DataViewRenderFieldProps,
	RenderModalProps,
} from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Stack, TextareaControl } from '@wordpress/ui';
import { useRun } from '../actions';
import { DomContent, takeChildren } from '../dom';
import type { Row } from '../list-table';
import { ModalActions } from '../modal-actions';
import type { AdminScreen } from '../types';

/** The email, the site and the IP address of who wrote a comment. */
export function AuthorDetails( { item }: DataViewRenderFieldProps< Row > ) {
	const details = useMemo( () => {
		const source = item.cells.author?.cloneNode( true ) as
			Element | undefined;
		source
			?.querySelectorAll( 'strong, br:first-of-type' )
			.forEach( ( element ) => element.remove() );
		return source && takeChildren( source );
	}, [ item ] );
	return details ? <DomContent element={ details } /> : null;
}

/**
 * Replies to a comment, with the request of the classic list.
 *
 * @param props
 * @param props.items      The comment.
 * @param props.closeModal Closes the modal.
 * @param props.screen     The screen.
 */
export function CommentReplyModal( {
	items,
	closeModal,
	screen,
}: RenderModalProps< Row > & { screen: AdminScreen } ) {
	const [ item ] = items;
	const [ text, setText ] = useState( '' );
	const { run, isBusy } = useRun( closeModal );
	const isApproved = item.element.classList.contains( 'approved' );
	const send = async () => {
		const { postId, commentId } = item.actions.reply.dataset;
		const nonce = ( name: string ) =>
			document.querySelector< HTMLInputElement >( `#${ name }` )?.value ??
			'';
		const response = await window.fetch( 'admin-ajax.php', {
			method: 'POST',
			body: new URLSearchParams( {
				action: 'replyto-comment',
				mode: 'dashboard',
				comment_ID: commentId ?? '',
				comment_post_ID: postId ?? '',
				content: text,
				approve_parent: isApproved ? '' : '1',
				'_ajax_nonce-replyto-comment': nonce(
					'_ajax_nonce-replyto-comment'
				),
				_wp_unfiltered_html_comment: nonce(
					'_wp_unfiltered_html_comment'
				),
			} ),
		} );
		if ( ! response.ok ) {
			throw new Error( ( await response.text() ).slice( 0, 200 ) );
		}
		await screen.submit( window.location.href );
	};

	return (
		<Stack direction="column" gap="xl">
			<TextareaControl
				label={ __( 'Your reply' ) }
				value={ text }
				onValueChange={ setText }
				rows={ 6 }
			/>
			<ModalActions
				label={ isApproved ? __( 'Reply' ) : __( 'Approve and reply' ) }
				isBusy={ isBusy }
				isDisabled={ ! text.trim() }
				onCancel={ closeModal }
				onConfirm={ () => run( send ) }
			/>
		</Stack>
	);
}

export const getReplyHeader = ( name: string ) =>
	/* translators: %s: Name of the person who wrote a comment. */
	sprintf( __( 'Reply to %s' ), name );
