import { __ } from '@wordpress/i18n';
import { postAjax, type AdminScreenState } from '@wordpress/routes-admin-app';
import {
	useOptimisticState,
	type Saved,
} from '@wordpress/routes-admin-app/optimistic-state';
import type { ActivityData, Comment, CommentCounts } from './types';

export type CommentState = Pick< ActivityData, 'comments' | 'counts' >;

type Status = Comment[ 'status' ];

/** A comment has another status after it, or there is a new one. */
type CommentChange =
	{ id: number; status: Status } | { reply: Comment; parent: Comment };

/** The number that a comment is part of. */
const COUNTS: Record< Status, keyof CommentCounts | null > = {
	approved: 'approved',
	unapproved: 'moderated',
	spam: 'spam',
	trash: 'trash',
	deleted: null,
};

const isShown = ( status: Status ) =>
	status === 'approved' || status === 'unapproved';

function count(
	counts: CommentCounts | null,
	status: Status,
	step: 1 | -1
): CommentCounts | null {
	const name = COUNTS[ status ];
	return (
		counts &&
		name && {
			...counts,
			[ name ]: Math.max( 0, counts[ name ] + step ),
			...( isShown( status ) && { all: counts.all + step } ),
		}
	);
}

function setStatus(
	{ comments, counts }: CommentState,
	id: number,
	status: Status
): CommentState {
	const comment = comments.find( ( other ) => other.id === id );
	if ( ! comment || comment.status === status ) {
		return { comments, counts };
	}
	const rest = count( counts, comment.status, -1 );
	return {
		comments: comments.map( ( other ) =>
			other === comment ? { ...comment, status } : other
		),
		counts: count( rest, status, 1 ) ?? rest,
	};
}

export function reduceComments(
	state: CommentState,
	change: CommentChange
): CommentState {
	if ( 'status' in change ) {
		return setStatus( state, change.id, change.status );
	}
	const { reply, parent } = change;
	if ( state.comments.some( ( { id } ) => id === reply.id ) ) {
		return state;
	}
	// WordPress approves a comment when someone answers it.
	const { comments, counts } = setStatus( state, parent.id, 'approved' );
	return {
		comments: [ reply, ...comments ],
		counts: count( counts, reply.status, 1 ),
	};
}

/** What the classic list sends for each action, what is the case after, and what to say. */
const ACTIONS: Record<
	string,
	{
		status: Status;
		fields: Record< string, string >;
		undo?: Record< string, string >;
		getMessage: () => string;
	}
> = {
	approve: {
		status: 'approved',
		fields: { action: 'dim-comment', new: 'approved' },
		getMessage: () => __( 'Comment approved.' ),
	},
	unapprove: {
		status: 'unapproved',
		fields: { action: 'dim-comment', new: 'unapproved' },
		getMessage: () => __( 'Comment unapproved.' ),
	},
	spam: {
		status: 'spam',
		fields: { action: 'delete-comment', spam: '1' },
		undo: { action: 'delete-comment', unspam: '1' },
		getMessage: () => __( 'Comment marked as spam.' ),
	},
	trash: {
		status: 'trash',
		fields: { action: 'delete-comment', trash: '1' },
		undo: { action: 'delete-comment', untrash: '1' },
		getMessage: () => __( 'Comment moved to the trash.' ),
	},
	delete: {
		status: 'deleted',
		fields: { action: 'delete-comment', delete: '1' },
		getMessage: () => __( 'Comment permanently deleted.' ),
	},
};

function send( { id, nonces }: Comment, fields: Record< string, string > ) {
	return postAjax( {
		...fields,
		id,
		_ajax_nonce:
			fields.action === 'dim-comment' ? nonces!.approve : nonces!.delete,
	} );
}

/**
 * The comments of the dashboard, and what the user can do with them.
 *
 * @param admin       What `useAdminScreen()` returned.
 * @param serverState The comments that the server sent.
 */
export function useComments(
	admin: AdminScreenState,
	serverState: CommentState
) {
	const [ state, apply ] = useOptimisticState(
		admin,
		serverState,
		reduceComments
	);

	const moderate = ( comment: Comment, name: string ) => {
		const { status, fields, undo, getMessage } = ACTIONS[ name ];
		const errorMessage = __( 'The comment could not be changed.' );
		apply(
			{ id: comment.id, status },
			async () => {
				await send( comment, fields );
				return {
					message: {
						content: getMessage(),
						actions: undo && [
							{
								label: __( 'Undo' ),
								onClick: () =>
									apply(
										{
											id: comment.id,
											status: comment.status,
										},
										() =>
											send(
												comment,
												undo
											) as Promise< unknown > as Promise< void >,
										errorMessage
									),
							},
						],
					},
				};
			},
			errorMessage
		);
	};

	const reply = (
		parent: Comment,
		text: string,
		{ nonce, user }: { nonce: string; user: ActivityData[ 'user' ] },
		onError: () => void
	) => {
		const change = {
			parent,
			reply: {
				...parent,
				...user,
				id: -Date.now(),
				type: 'comment',
				status: 'approved' as const,
				excerpt: text,
				date: new Date().toISOString(),
				nonces: null,
				actions: [],
				extraActions: [],
			},
		};
		apply(
			change,
			async (): Promise< Saved< CommentChange > > => {
				try {
					const answer = await postAjax( {
						action: 'replyto-comment',
						mode: 'dashboard',
						comment_ID: parent.id,
						comment_post_ID: parent.post!.id,
						content: text,
						approve_parent: parent.status === 'unapproved' ? 1 : '',
						'_ajax_nonce-replyto-comment': nonce,
					} );
					const id = Number(
						answer.match( /<comment id=['"](\d+)/ )?.[ 1 ]
					);
					const href = `${ parent.post!.href }#comment-${ id }`;
					return {
						message: {
							content: __( 'Reply sent.' ),
							actions: [ { label: __( 'View' ), url: href } ],
						},
						change: {
							...change,
							reply: {
								...change.reply,
								id: id || change.reply.id,
								href,
							},
						},
					};
				} catch ( error ) {
					onError();
					throw error;
				}
			},
			__( 'The reply could not be sent.' )
		);
	};

	return { ...state, moderate, reply };
}

/**
 * Shows the number of comments that wait in the admin menu and in the toolbar.
 *
 * @param number The number.
 */
export function showPendingCount( number: number ) {
	for ( const element of document.querySelectorAll( '.pending-count' ) ) {
		element.textContent = new Intl.NumberFormat(
			document.documentElement.lang || undefined
		).format( number );
		element
			.closest( '.awaiting-mod' )
			?.classList.toggle( 'count-0', ! number );
	}
}
