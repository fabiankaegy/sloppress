import { __, _x } from '@wordpress/i18n';
import type { ListChange } from '@wordpress/routes-admin-app';
import type { List, Row, Screen } from './types';

/** The views of the comments that a comment is in, by its status. */
const VIEWS: Record< string, string[] > = {
	approved: [ 'all', 'approved' ],
	moderated: [ 'all', 'moderated' ],
	spam: [ 'spam' ],
	trash: [ 'trash' ],
	deleted: [],
};

/** The status of a comment after an action, by the name of the action. */
const STATUS_AFTER: Record< string, string | undefined > = {
	approve: 'approved',
	unapprove: 'moderated',
	spam: 'spam',
	trash: 'trash',
	delete: 'deleted',
};

const escapeHtml = ( text: string ) =>
	text.replace( /[&<>"]/g, ( char ) => `&#${ char.charCodeAt( 0 ) };` );

/**
 * The name of the view of comments that a tab opens. The tabs of other lists have their URL.
 * @param href
 */
export function getTabName( href: string ) {
	const [ file, query ] = href.split( '?' );
	return file.endsWith( 'edit-comments.php' )
		? ( new URLSearchParams( query ).get( 'comment_status' ) ?? 'all' )
		: href;
}

/**
 * Returns what an action does to the comments.
 *
 * @param list      The list.
 * @param list.args
 * @param action    The name of the action.
 * @param ids       The IDs of the comments.
 */
function getCommentChange(
	{ args }: List,
	action: string,
	ids: Set< string >
): ListChange< Row > {
	const view = args.comment_status ?? 'all';
	const after = STATUS_AFTER[ action ];
	const getViews = ( { actions }: Row ) =>
		VIEWS[ view === 'all' || view === 'mine' ? '' : view ] ??
		VIEWS[ actions.approve ? 'moderated' : 'approved' ];
	return {
		update: ( row ) => {
			if ( ! ids.has( row.id ) ) {
				return row;
			}
			if (
				! after ||
				! VIEWS[ after ].includes( view === 'mine' ? 'all' : view )
			) {
				return null;
			}
			if ( ! row.actions[ action ] ) {
				// It has that status already.
				return row;
			}
			const isPending = after === 'moderated';
			const { [ action ]: _, ...actions } = row.actions;
			return {
				...row,
				actions,
				reply: row.reply && { ...row.reply, isPending },
				cells: {
					...row.cells,
					status: isPending
						? `<span class="admin-app__badge">${ escapeHtml( __( 'Pending' ) ) }</span>`
						: escapeHtml( _x( 'Approved', 'comment status' ) ),
				},
			};
		},
		getCounts: ( row ) => {
			const counts: Record< string, number > = {};
			getViews( row ).forEach( ( name ) => ( counts[ name ] = -1 ) );
			// What it was before the spam or the trash is something only the server knows.
			( after ? VIEWS[ after ] : [] ).forEach(
				( name ) => ( counts[ name ] = ( counts[ name ] ?? 0 ) + 1 )
			);
			return counts;
		},
	};
}

/**
 * Returns what an action changes in the list, before the server has done it.
 *
 * @param screen      The data of the screen.
 * @param screen.file
 * @param list        The list.
 * @param action      The name of the action.
 * @param items       The rows.
 * @return The change, or undefined when only the server knows it.
 */
export function getListChange(
	{ file }: Screen,
	list: List,
	action: string,
	items: Row[]
): ListChange< Row > | undefined {
	const ids = new Set( items.map( ( { id } ) => id ) );
	if ( file === 'edit-comments.php' ) {
		return action in STATUS_AFTER || /^un(spam|trash)$/.test( action )
			? getCommentChange( list, action, ids )
			: undefined;
	}
	if ( file === 'edit-tags.php' && action === 'delete' ) {
		return { update: ( row ) => ( ids.has( row.id ) ? null : row ) };
	}
	return undefined;
}

/**
 * Returns the change of the list when users get another role.
 *
 * @param label The name of the role.
 * @param items The users.
 */
export function getRoleChange(
	label: string,
	items: Row[]
): ListChange< Row > {
	const ids = new Set( items.map( ( { id } ) => id ) );
	const role = escapeHtml( label );
	return {
		update: ( row ) =>
			ids.has( row.id ) && row.cells.role !== role
				? { ...row, cells: { ...row.cells, role } }
				: row,
	};
}
