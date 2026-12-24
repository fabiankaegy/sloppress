import type { Action, Field, View } from '@wordpress/dataviews';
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
import { Badge } from '@wordpress/ui';
import { getRoleAction, type ActionConfig } from './actions';
import { DomContent, getText } from './dom';
import type { ListTable, Row } from './list-table';
import {
	AuthorDetails,
	CommentReplyModal,
	getReplyHeader,
} from './screens/comments';
import {
	deletePlugins,
	getPluginFields,
	preparePlugins,
	updatePlugins,
} from './screens/extensions';
import styles from './style.module.css';
import type { AdminScreen } from './types';

export interface ListConfig {
	actions: ActionConfig;
	/** The parts of the view that are different from a plain table. */
	view?: Partial< Omit< View, 'type' > >;
	/** The columns that come first, in this order. */
	order?: string[];
	/** The columns that are a part of the title. */
	merged?: string[];
	/** What the fields of columns do differently, keyed by column. */
	fields?: Record< string, Partial< Field< Row > > >;
	/** Fields that are not columns. */
	getExtraFields?: (
		table: ListTable,
		screen: AdminScreen
	) => Field< Row >[];
	/** Which of these show from the start, before the columns. */
	extraColumns?: string[];
	/** Short names for the filters, keyed by query argument. */
	filterLabels?: Record< string, string >;
	/** Actions that need more than the link of the classic list. */
	getExtraActions?: (
		table: ListTable,
		screen: AdminScreen
	) => Action< Row >[];
	/** Adds to the rows what is elsewhere on the screen. */
	prepare?: ( table: ListTable, screen: AdminScreen ) => void;
}

const VIEW = { icon: external };
const EDIT = { icon: pencil, isPrimary: true };

const confirmDelete = ( items: Row[] ) =>
	sprintf(
		/* translators: %d: Number of items. */
		_n(
			'You are about to permanently delete %d item. This cannot be undone.',
			'You are about to permanently delete %d items. This cannot be undone.',
			items.length
		),
		items.length
	);

function getImage( row: Row, column: string ) {
	return row.cells[ column ]?.querySelector< HTMLImageElement >( 'img' );
}

/** The name of a user. The classic list only has it next to the username. */
function UserName( { item }: { item: Row } ) {
	const login = getText( item.cells.username?.querySelector( 'strong' ) );
	const name = getText( item.cells.name );
	const hasName = item.cells.name?.querySelector( '[aria-hidden]' ) === null;
	return hasName && name !== login ? (
		<span className={ styles.lines }>
			{ name }
			<span className={ styles.detail }>{ login }</span>
		</span>
	) : (
		<>{ login }</>
	);
}

const users: ListConfig = {
	actions: {
		known: {
			edit: EDIT,
			view: VIEW,
			// These lead to a screen that asks what to do with the content.
			delete: { icon: trash },
			remove: { icon: trash },
			resetpassword: {},
		},
	},
	view: { mediaField: 'avatar' },
	merged: [ 'name' ],
	fields: { username: { label: __( 'Name' ), render: UserName } },
	getExtraFields: ( { rows } ) =>
		// Avatars can be off.
		rows.some( ( row ) => getImage( row, 'username' ) )
			? [
					{
						id: 'avatar',
						label: __( 'Avatar' ),
						enableSorting: false,
						filterBy: false,
						render: ( { item } ) => {
							const image = getImage( item, 'username' );
							return image ? (
								<img src={ image.src } alt="" />
							) : null;
						},
					},
				]
			: [],
	getExtraActions: getRoleAction,
};

const terms: ListConfig = {
	actions: {
		known: {
			edit: EDIT,
			view: VIEW,
			delete: { icon: trash, confirm: confirmDelete },
		},
		hidden: [ 'inline' ],
	},
};

const getAuthor = ( { cells }: Row ) =>
	getText( cells.author?.querySelector( 'strong' ) ) || __( 'Anonymous' );

const comments: ListConfig = {
	actions: {
		known: {
			approve: { icon: check, isPrimary: true },
			unapprove: {},
			edit: { icon: pencil },
			spam: {},
			unspam: {},
			trash: { icon: trash },
			untrash: { icon: undo },
			delete: { icon: trash, confirm: confirmDelete },
		},
		hidden: [ 'quickedit', 'reply' ],
	},
	view: {
		titleField: 'author',
		layout: {
			styles: {
				comment: { width: '40%' },
				response: { width: '22%' },
			},
		} as any,
	},
	order: [ 'comment', 'status', 'response', 'date' ],
	filterLabels: { comment_type: __( 'Type' ) },
	prepare: ( { rows } ) => {
		for ( const { element, cells, actions } of rows ) {
			// They are in the title and in the column with the date.
			cells.comment
				?.querySelectorAll( '.comment-author, .submitted-on' )
				.forEach( ( part ) => part.remove() );
			// The classic list has both, and hides one.
			delete actions[
				element.classList.contains( 'unapproved' )
					? 'unapprove'
					: 'approve'
			];
		}
	},
	fields: {
		author: {
			getValue: ( { item } ) => getAuthor( item ),
			render: ( { item } ) => {
				const email =
					item.cells.author?.querySelector< HTMLAnchorElement >(
						'a[href^="mailto:"]'
					);
				return (
					<span className={ styles.lines }>
						{ getAuthor( item ) }
						{ email && (
							<span className={ styles.detail }>
								{ getText( email ) }
							</span>
						) }
					</span>
				);
			},
		},
		comment: {
			render: ( { item } ) => (
				<DomContent element={ item.cells.comment } />
			),
		},
	},
	getExtraActions: ( _table, screen ) => [
		{
			id: 'reply',
			label: __( 'Reply' ),
			icon: comment,
			isPrimary: true,
			isEligible: ( { actions } ) => !! actions.reply,
			modalHeader: ( [ item ] ) => getReplyHeader( getAuthor( item ) ),
			RenderModal: ( props ) => (
				<CommentReplyModal { ...props } screen={ screen } />
			),
		},
	],
	extraColumns: [ 'status' ],
	getExtraFields: () => [
		{
			id: 'status',
			label: __( 'Status' ),
			enableSorting: false,
			filterBy: false,
			render: ( { item } ) =>
				item.element.classList.contains( 'unapproved' ) ? (
					<Badge intent="medium">{ __( 'Pending' ) }</Badge>
				) : null,
		},
		{
			id: 'author-details',
			label: __( 'Author details' ),
			enableSorting: false,
			filterBy: false,
			render: AuthorDetails,
		},
	],
};

const links: ListConfig = {
	actions: {
		known: {
			edit: EDIT,
			delete: { icon: trash, confirm: confirmDelete },
		},
	},
};

const pluginList: ListConfig = {
	actions: {
		known: {
			// The switch in front of the name does both.
			activate: { hasListeners: true },
			deactivate: { hasListeners: true },
			'network-activate': { hasListeners: true },
			'network-deactivate': { hasListeners: true },
			resume: {},
			update: {
				label: __( 'Update' ),
				icon: cloud,
				isPrimary: true,
				run: updatePlugins,
			},
			delete: {
				icon: trash,
				confirm: ( items ) =>
					items.length === 1
						? sprintf(
								/* translators: %s: The name of a plugin. */
								__(
									'You are about to delete %s and its data. This cannot be undone.'
								),
								getText(
									items[ 0 ].cells.name?.querySelector(
										'strong'
									)
								)
							)
						: sprintf(
								/* translators: %d: Number of plugins. */
								_n(
									'You are about to delete %d plugin and its data. This cannot be undone.',
									'You are about to delete %d plugins and their data. This cannot be undone.',
									items.length
								),
								items.length
							),
				run: deletePlugins,
			},
			'enable-auto-update': {},
			'disable-auto-update': {},
		},
		bulkNames: {
			'activate-selected': 'activate',
			'deactivate-selected': 'deactivate',
			'network-activate-selected': 'network-activate',
			'network-deactivate-selected': 'network-deactivate',
			'update-selected': 'update',
			'delete-selected': 'delete',
			'enable-auto-update-selected': 'enable-auto-update',
			'disable-auto-update-selected': 'disable-auto-update',
		},
	},
	view: { mediaField: 'state', descriptionField: 'description' },
	extraColumns: [ 'version', 'author' ],
	getExtraFields: getPluginFields,
	prepare: preparePlugins,
};

const configs: Record< string, ListConfig > = {
	'edit-comments.php': comments,
	'edit-tags.php': terms,
	'link-manager.php': links,
	'plugins.php': pluginList,
	'users.php': users,
};

const plain: ListConfig = { actions: { known: { edit: EDIT, view: VIEW } } };

/**
 * Returns what the app knows about the list of a screen.
 *
 * @param screen The screen.
 * @return The configuration.
 */
export function getListConfig( screen: AdminScreen ): ListConfig {
	return configs[ screen.data.file ] ?? plain;
}
