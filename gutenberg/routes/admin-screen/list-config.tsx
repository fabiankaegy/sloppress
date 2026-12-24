import type { Action, Field, View } from '@wordpress/dataviews';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	check,
	cloud,
	comment,
	dashboard,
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
	deleteExtensions,
	getExtensionFields,
	prepareExtensions,
	updateExtensions,
} from './screens/extensions';
import { getSiteFields, prepareSites } from './screens/sites';
import { getUserFields, UserName } from './screens/users';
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
	/** The file of a link next to the title that the header has another button for. */
	addFile?: string;
	/** Whether the list can also show as a grid of images, and does so at first. */
	hasGrid?: boolean;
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
	getExtraFields: getUserFields,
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

/**
 * Returns the configuration of a list of plugins or themes.
 *
 * @param getDeleteQuestion Returns what to ask before they are deleted.
 * @return The configuration.
 */
const getExtensionList = (
	getDeleteQuestion: ( items: Row[], name: string ) => string
): ListConfig => ( {
	actions: {
		known: {
			// The switch in front of the name does both.
			activate: { hasListeners: true },
			deactivate: { hasListeners: true },
			'network-activate': { hasListeners: true },
			'network-deactivate': { hasListeners: true },
			enable: {},
			disable: {},
			resume: {},
			update: {
				label: __( 'Update' ),
				icon: cloud,
				isPrimary: true,
				run: updateExtensions,
			},
			delete: {
				icon: trash,
				confirm: ( items ) =>
					getDeleteQuestion(
						items,
						getText(
							items[ 0 ].cells.name?.querySelector( 'strong' )
						)
					),
				run: deleteExtensions,
			},
			'enable-auto-update': {},
			'disable-auto-update': {},
		},
		bulkNames: Object.fromEntries(
			[
				'activate',
				'deactivate',
				'network-activate',
				'network-deactivate',
				'enable',
				'disable',
				'update',
				'delete',
				'enable-auto-update',
				'disable-auto-update',
			].map( ( name ) => [ `${ name }-selected`, name ] )
		),
	},
	view: { mediaField: 'state', descriptionField: 'description' },
	extraColumns: [ 'version', 'author' ],
	getExtraFields: getExtensionFields,
	prepare: prepareExtensions,
} );

const pluginList = getExtensionList( ( items, name ) =>
	items.length === 1
		? sprintf(
				/* translators: %s: The name of a plugin. */
				__(
					'You are about to delete %s and its data. This cannot be undone.'
				),
				name
			)
		: sprintf(
				/* translators: %d: Number of plugins. */
				_n(
					'You are about to delete %d plugin and its data. This cannot be undone.',
					'You are about to delete %d plugins and their data. This cannot be undone.',
					items.length
				),
				items.length
			)
);

const themeList = getExtensionList( ( items, name ) =>
	items.length === 1
		? sprintf(
				/* translators: %s: The name of a theme. */
				__(
					'You are about to delete %s. It may be active on other sites in the network. This cannot be undone.'
				),
				name
			)
		: sprintf(
				/* translators: %d: Number of themes. */
				_n(
					'You are about to delete %d theme. It may be active on other sites in the network. This cannot be undone.',
					'You are about to delete %d themes. They may be active on other sites in the network. This cannot be undone.',
					items.length
				),
				items.length
			)
);

/** The form that asks whether to really change or delete a site, and not the list. */
const CONFIRM_SITE =
	'form[action^="sites.php?action="]:not([action$="allblogs"])';

const sites: ListConfig = {
	actions: {
		known: {
			edit: EDIT,
			visit: VIEW,
			backend: { icon: dashboard },
			archive: {
				confirmForm: CONFIRM_SITE,
				confirm: () =>
					__(
						'Archiving a site makes the site unavailable to its users and visitors. This is a reversible action.'
					),
			},
			unarchive: { confirmForm: CONFIRM_SITE },
			spam: {
				confirmForm: CONFIRM_SITE,
				confirm: () =>
					__(
						'Marking a site as spam makes it unavailable to its users and visitors. You can undo this.'
					),
			},
			unspam: { confirmForm: CONFIRM_SITE },
			activate: { confirmForm: CONFIRM_SITE },
			deactivate: {
				confirmForm: CONFIRM_SITE,
				confirm: () =>
					__(
						'Flagging a site for deletion makes the site unavailable to its users and visitors. This is a reversible action. A super admin can permanently delete the site at a later date.'
					),
			},
			delete: {
				icon: trash,
				confirmForm: CONFIRM_SITE,
				confirm: ( items ) =>
					sprintf(
						/* translators: %d: Number of sites. */
						_n(
							'You are about to delete %d site and its uploads directory. This cannot be undone.',
							'You are about to delete %d sites and their uploads directories. This cannot be undone.',
							items.length
						),
						items.length
					),
			},
		},
		bulkNames: { notspam: 'unspam' },
	},
	extraColumns: [ 'status' ],
	getExtraFields: getSiteFields,
	prepare: prepareSites,
};

const configs: Record< string, ListConfig > = {
	'edit-comments.php': comments,
	'edit-tags.php': terms,
	'link-manager.php': links,
	'plugins.php': pluginList,
	'site-themes.php': themeList,
	'site-users.php': users,
	'sites.php': sites,
	// Only the network has a table of them.
	'themes.php': themeList,
	'users.php': users,
};

const plain: ListConfig = { actions: { known: { edit: EDIT, view: VIEW } } };

/**
 * Checks whether a screen usually has a list. A form in its place asks to confirm
 * something, so there is nothing to change before the user sends it.
 *
 * @param screen The screen.
 */
export const isListScreen = ( screen: AdminScreen ) =>
	screen.data.file in configs;

/**
 * Returns what the app knows about the list of a screen.
 *
 * @param screen The screen.
 * @return The configuration.
 */
export function getListConfig( screen: AdminScreen ): ListConfig {
	return configs[ screen.data.file ] ?? plain;
}
