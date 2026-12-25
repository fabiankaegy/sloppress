import { Button as WCButton } from '@wordpress/components';
import {
	createInterpolateElement,
	RawHTML,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { Badge, TextareaControl } from '@wordpress/ui';
import type { useComments } from '../comments';
import { formatDate, formatNumber } from '../format';
import type {
	ActivityData,
	ActivityPost,
	Comment as CommentData,
	CommentCounts,
	WidgetProps,
} from '../types';

type Comments = ReturnType< typeof useComments >;

function Posts( { title, posts }: { title: string; posts: ActivityPost[] } ) {
	return (
		posts.length > 0 && (
			<>
				<h3>{ title }</h3>
				<ul className="admin-app__rows">
					{ posts.map( ( { id, title: name, href, date } ) => (
						<li key={ id } className="admin-app__activity-post">
							<time dateTime={ date }>
								{ formatDate( date ) }
							</time>
							<a href={ href }>{ name }</a>
						</li>
					) ) }
				</ul>
			</>
		)
	);
}

function ReplyForm( {
	comment,
	text,
	onChange,
	onSubmit,
	onClose,
}: {
	comment: CommentData;
	text: string;
	onChange: ( text: string ) => void;
	onSubmit: () => void;
	onClose: () => void;
} ) {
	const submit = ( event: React.SyntheticEvent ) => {
		event.preventDefault();
		if ( text.trim() ) {
			onSubmit();
		}
	};
	return (
		<form className="admin-app__reply" onSubmit={ submit }>
			<TextareaControl
				label={ sprintf(
					/* translators: %s: Name of the person who wrote a comment. */
					__( 'Reply to %s' ),
					comment.author
				) }
				value={ text }
				onValueChange={ onChange }
				rows={ 3 }
				// eslint-disable-next-line jsx-a11y/no-autofocus -- It opens when someone clicks "Reply".
				autoFocus
				onKeyDown={ ( event: React.KeyboardEvent ) => {
					if (
						event.key === 'Enter' &&
						( event.metaKey || event.ctrlKey )
					) {
						submit( event );
					} else if (
						event.key === 'Escape' &&
						// Then it is for the word that someone writes, for example in Japanese.
						! event.nativeEvent.isComposing
					) {
						onClose();
					}
				} }
			/>
			<div>
				<WCButton
					variant="primary"
					size="compact"
					type="submit"
					disabled={ ! text.trim() }
					accessibleWhenDisabled
				>
					{ comment.status === 'unapproved'
						? __( 'Approve and Reply' )
						: _x( 'Reply', 'verb' ) }
				</WCButton>
				<WCButton variant="tertiary" size="compact" onClick={ onClose }>
					{ __( 'Cancel' ) }
				</WCButton>
			</div>
		</form>
	);
}

const TYPE_LABELS: Record< string, () => string > = {
	pingback: () => __( 'Pingback' ),
	trackback: () => __( 'Trackback' ),
};

const ACTION_LABELS: Record< string, () => string > = {
	approve: () => __( 'Approve' ),
	unapprove: () => __( 'Unapprove' ),
	reply: () => _x( 'Reply', 'verb' ),
	edit: () => __( 'Edit' ),
	spam: () => _x( 'Spam', 'verb' ),
	trash: () => _x( 'Trash', 'verb' ),
	delete: () => __( 'Delete Permanently' ),
	view: () => __( 'View' ),
};

function Comment( {
	comment,
	onAction,
	onReply,
}: {
	comment: CommentData;
	onAction: ( name: string ) => void;
	onReply: ( text: string, onError: () => void ) => void;
} ) {
	const [ isReplying, setIsReplying ] = useState( false );
	const [ text, setText ] = useState( '' );
	const replyRef = useRef< HTMLButtonElement >( null );
	const { status, author, post, type, actions, extraActions } = comment;
	const isPending = status === 'unapproved';
	const hrefs: Record< string, string > = {
		edit: `comment.php?action=editcomment&c=${ comment.id }`,
		view: comment.href,
	};
	const shownActions = actions.filter( ( name ) =>
		name === 'view' || name === 'unapprove'
			? ! isPending
			: name !== 'approve' || isPending
	);
	const close = () => {
		setIsReplying( false );
		window.requestAnimationFrame( () => replyRef.current?.focus() );
	};

	return (
		<li
			className={ `admin-app__comment ${ isPending ? 'is-pending' : '' }` }
		>
			{ comment.avatar && (
				<img
					src={ comment.avatar }
					alt=""
					width="32"
					height="32"
					loading="lazy"
				/>
			) }
			<div>
				<p className="admin-app__comment-meta">
					{ post
						? createInterpolateElement(
								/* translators: <author>: Name of the person who wrote a comment. <post>: Title of a post. */
								__( '<author /> on <post />' ),
								{
									author: <strong>{ author }</strong>,
									post: (
										<a href={ post.href }>{ post.title }</a>
									),
								}
							)
						: author }{ ' ' }
					{ type !== 'comment' && type !== '' && (
						<Badge>{ TYPE_LABELS[ type ]?.() ?? type }</Badge>
					) }
					{ isPending && (
						<Badge intent="medium">{ __( 'Pending' ) }</Badge>
					) }
				</p>
				<p>{ comment.excerpt }</p>
				<div className="admin-app__comment-footer">
					<time dateTime={ comment.date }>
						{ formatDate( comment.date ) }
					</time>
					{ ! isReplying && (
						<span className="admin-app__comment-actions">
							{ shownActions.map( ( name ) => (
								<WCButton
									key={ name }
									ref={
										name === 'reply' ? replyRef : undefined
									}
									size="small"
									variant="link"
									isDestructive={
										name === 'trash' || name === 'delete'
									}
									href={ hrefs[ name ] }
									onClick={
										hrefs[ name ]
											? undefined
											: () =>
													name === 'reply'
														? setIsReplying( true )
														: onAction( name )
									}
								>
									{ ACTION_LABELS[ name ]() }
								</WCButton>
							) ) }
							{ extraActions.map( ( html ) => (
								<RawHTML key={ html }>{ html }</RawHTML>
							) ) }
						</span>
					) }
				</div>
				{ isReplying && (
					<ReplyForm
						comment={ comment }
						text={ text }
						onChange={ setText }
						onClose={ close }
						onSubmit={ () => {
							close();
							setText( '' );
							onReply( text, () => {
								// Unless there is already something else.
								setText( ( current ) => current || text );
								setIsReplying( true );
							} );
						} }
					/>
				) }
			</div>
		</li>
	);
}

function Views( { counts }: { counts: CommentCounts } ) {
	const views: [ keyof CommentCounts, string ][] = [
		[ 'all', _x( 'All', 'comments' ) ],
		[ 'moderated', _x( 'Pending', 'comments' ) ],
		[ 'approved', _x( 'Approved', 'comments' ) ],
		[ 'spam', _x( 'Spam', 'comments' ) ],
		[ 'trash', _x( 'Trash', 'comments' ) ],
	];
	const shown = views.filter(
		( [ name ] ) => name === 'all' || counts[ name ] > 0
	);
	return (
		<ul className="admin-app__comment-views">
			{ shown.map( ( [ name, label ] ) => (
				<li key={ name }>
					<a href={ `edit-comments.php?comment_status=${ name }` }>
						{ label }{ ' ' }
						<span>{ formatNumber( counts[ name ] ) }</span>
					</a>
				</li>
			) ) }
		</ul>
	);
}

/**
 * The last posts and comments.
 *
 * @param props
 * @param props.data      The posts.
 * @param props.dashboard The dashboard.
 * @param props.comments  The comments, and what the user can do with them.
 */
export function Activity( {
	data,
	dashboard,
	comments: commentState,
}: WidgetProps< ActivityData > & { comments: Comments } ) {
	const { future, published, commentCount, user } = data;
	const { comments, counts, moderate, reply } = commentState;
	const ref = useRef< HTMLUListElement >( null );
	const shown = comments
		.filter( ( { status } ) =>
			[ 'approved', 'unapproved' ].includes( status )
		)
		.slice( 0, commentCount );

	if ( ! future.length && ! published.length && ! comments.length ) {
		return <p>{ __( 'No activity yet!' ) }</p>;
	}
	return (
		<>
			<Posts title={ __( 'Publishing Soon' ) } posts={ future } />
			<Posts title={ __( 'Recently Published' ) } posts={ published } />
			{ comments.length > 0 && (
				<>
					<h3>{ __( 'Recent Comments' ) }</h3>
					<ul
						ref={ ref }
						className="admin-app__rows"
						tabIndex={ -1 }
						aria-label={ __( 'Recent Comments' ) }
					>
						{ shown.map( ( comment ) => (
							<Comment
								key={ comment.id }
								comment={ comment }
								onAction={ ( name ) => {
									moderate( comment, name );
									if ( ! name.endsWith( 'approve' ) ) {
										// Its button is gone.
										ref.current?.focus( {
											preventScroll: true,
										} );
									}
								} }
								onReply={ ( text, onError ) =>
									reply(
										comment,
										text,
										{ nonce: dashboard.nonces.reply, user },
										onError
									)
								}
							/>
						) ) }
					</ul>
				</>
			) }
			{ comments.length > 0 && counts && <Views counts={ counts } /> }
		</>
	);
}
