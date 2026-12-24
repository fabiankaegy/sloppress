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

/** The argument with the view, and the others that the links of WordPress have. */
const VIEW_ARGS: Record< string, string[] > = {
	'edit.php': [ 'post_status', 'post_type', 'all_posts' ],
	'edit-comments.php': [ 'comment_status', 'comment_type', 'p', 'user_id' ],
	'sites.php': [ 'status' ],
	'upload.php': [ 'attachment-filter' ],
	'export-personal-data.php': [ 'filter-status' ],
	'erase-personal-data.php': [ 'filter-status' ],
};

/**
 * The name of the view that a tab opens, for the lists in `VIEW_ARGS`. The tabs of
 * plugins and of other lists have their URL.
 * @param href
 */
export function getTabName( href: string ) {
	const [ path, query ] = href.split( '?' );
	const args = VIEW_ARGS[ path.slice( path.lastIndexOf( '/' ) + 1 ) ];
	const search = new URLSearchParams( query );
	return args &&
		Array.from( search.keys() ).every( ( name ) => args.includes( name ) )
		? ( search.get( args[ 0 ] ) ?? 'all' )
		: href;
}

/**
 * Returns what an action does to files, which all of them take out of the list.
 *
 * @param list      The list.
 * @param list.args
 * @param action    The name of the action.
 * @param ids       The IDs of the files.
 */
function getMediaChange(
	{ args }: List,
	action: string,
	ids: Set< string >
): ListChange< Row > {
	const view = args[ 'attachment-filter' ];
	return {
		update: ( row ) => ( ids.has( row.id ) ? null : row ),
		getCounts: ( { actions } ): Record< string, number > => {
			if ( view === 'trash' ) {
				return { trash: -1, all: action === 'untrash' ? 1 : 0 };
			}
			return {
				all: -1,
				trash: action === 'trash' ? 1 : 0,
				detached: actions.attach ? -1 : 0,
				// Only the server knows this in the other views.
				mine: view === 'mine' ? -1 : 0,
			};
		},
	};
}

/**
 * Returns what an action does to posts, which all of them take out of the list.
 *
 * @param action The name of the action.
 * @param ids    The IDs of the posts.
 */
const getPostChange = (
	action: string,
	ids: Set< string >
): ListChange< Row > => ( {
	update: ( row ) => ( ids.has( row.id ) ? null : row ),
	getCounts: ( { status } ): Record< string, number > =>
		status === 'trash'
			? { trash: -1, all: action === 'untrash' ? 1 : 0 }
			: {
					all: -1,
					trash: action === 'trash' ? 1 : 0,
					...( status && { [ status ]: -1 } ),
				},
} );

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

/** The state that an action of a site or a user of the network gives, or takes away. */
const STATE_CHANGES: Record<
	string,
	{ id: string; label: string; isOn: boolean }
> = {
	archive: { id: 'archived', label: __( 'Archived' ), isOn: true },
	unarchive: { id: 'archived', label: '', isOn: false },
	spam: { id: 'spam', label: _x( 'Spam', 'site' ), isOn: true },
	unspam: { id: 'spam', label: '', isOn: false },
	deactivate: {
		id: 'deleted',
		label: __( 'Flagged for Deletion' ),
		isOn: true,
	},
	activate: { id: 'deleted', label: '', isOn: false },
};

/**
 * Returns what an action does to the sites or the users of the network.
 *
 * @param list      The list.
 * @param list.args
 * @param action    The name of the action.
 * @param ids       The IDs of the rows.
 */
function getStateChange(
	{ args }: List,
	action: string,
	ids: Set< string >
): ListChange< Row > {
	const change = STATE_CHANGES[ action ];
	return {
		update: ( row ) => {
			if ( ! ids.has( row.id ) ) {
				return row;
			}
			if ( ! change || ( ! change.isOn && args.status === change.id ) ) {
				// It is not in this view anymore.
				return null;
			}
			const states = ( row.states ?? [] ).filter(
				( { id } ) => id !== change.id
			);
			if ( change.isOn ) {
				states.push( { id: change.id, label: change.label } );
			}
			// The server has the link for the opposite.
			const { [ action ]: _, ...actions } = row.actions;
			return { ...row, states, actions };
		},
		getCounts: ( { states = [] } ): Record< string, number > => {
			if ( ! change ) {
				return {
					all: -1,
					...Object.fromEntries(
						states.map( ( { id } ) => [ id, -1 ] )
					),
				};
			}
			const wasOn = states.some( ( { id } ) => id === change.id );
			return {
				[ change.id ]: Number( change.isOn ) - Number( wasOn ),
			};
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
	if (
		file === 'edit.php' &&
		[ 'trash', 'untrash', 'delete' ].includes( action )
	) {
		return getPostChange( action, ids );
	}
	if (
		file === 'upload.php' &&
		[ 'trash', 'untrash', 'delete' ].includes( action )
	) {
		return getMediaChange( list, action, ids );
	}
	if (
		( file === 'sites.php' &&
			( action in STATE_CHANGES || action === 'delete' ) ) ||
		( file === 'users.php' && /^(un)?spam$/.test( action ) )
	) {
		return getStateChange( list, action, ids );
	}
	if (
		( [ 'edit-tags.php', 'link-manager.php' ].includes( file ) &&
			action === 'delete' ) ||
		( file === 'site-users.php' && action === 'remove' )
	) {
		return { update: ( row ) => ( ids.has( row.id ) ? null : row ) };
	}
	if ( file.endsWith( '-personal-data.php' ) && action === 'delete' ) {
		return {
			update: ( row ) => ( ids.has( row.id ) ? null : row ),
			getCounts: ( { request } ) => ( {
				all: -1,
				[ request!.status ]: -1,
			} ),
		};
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
