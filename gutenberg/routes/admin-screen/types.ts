import type { ScreenData } from '@wordpress/routes-admin-app';
import type { FileData, Media } from '../admin-media/types';
import type { Upload } from '../admin-media/use-uploads';
import type { Authorization, Options } from './core-pages/types';
import type { Dashboard } from './dashboard/types';
import type { PluginDirectory, ThemeDirectory } from './directory/types';
import type { ItemWords } from './questions';
import type { Tool } from './tools/types';

export interface Column {
	id: string;
	label: string;
	/** The value of `orderby` that sorts the list by the column. */
	orderby: string | null;
	/** The order that the first click on the header sorts by. */
	firstOrder: 'asc' | 'desc';
	isHidden: boolean;
	isNumber: boolean;
}

export interface RowAction {
	label: string;
	html: string;
	href: string | null;
}

/** A request of a person for their personal data. */
export interface PrivacyRequest {
	/** Such as `request-confirmed`. */
	status: string;
	nonce: string;
	/** The number of exporters or erasers. */
	count: number;
}

export interface Row {
	id: string;
	isSelectable: boolean;
	title: string;
	/** What shows below the title. */
	detail: string;
	image: string | null;
	href: string | null;
	isLinked?: boolean;
	/** The depth in a tree. */
	level: number;
	/** The markup of the cells, by column. */
	cells: Record< string, string >;
	/** The row actions, by name. */
	actions: Record< string, RowAction >;
	/** Such as "Archived" for a site. The column with the status shows them. */
	states?: { id: string; label: string }[];
	/** The status of a post, such as `publish`. */
	status?: string | null;
	/** For the reply to a comment. */
	reply?: { postId: number; commentId: number; isPending: boolean };
	/** Whether a plugin or a theme is on, and the row action that changes it. */
	switch?: { isOn: boolean; action: string | null };
	slug?: string;
	request?: PrivacyRequest;
	/** For the media library. */
	file?: FileData;
	/** A file that is on its way there. */
	upload?: Upload;
}

export interface Filter {
	name: string;
	label: string;
	/** The option that does not filter. */
	defaultValue: string;
	elements: { value: string; label: string }[];
}

export interface ListAction {
	id: string;
	label: string;
	/** The name of the bulk action that does the same with several rows. */
	bulkId: string | null;
	/** Whether it leads back to the list, so that it does not need a page load. */
	isRun: boolean;
	/** Whether it leads to another screen of the app, such as one that asks first. */
	isOpen: boolean;
	/** Whether it is only for the rows that have it, also when none has. */
	isInRow?: boolean;
	/** What a dialog says before it runs. */
	confirm: string | null;
	/** Its own request for several rows. */
	form: ListForm | null;
	/** Whether scripts of plugins can listen to the control of the classic table. */
	isClick: boolean;
}

/** The form around the table of the classic list. */
export interface ListForm {
	url: string;
	method: string;
	fields: [ string, string ][];
	/** The name of the checkboxes. */
	name: string;
}

export interface Sort {
	field: string;
	direction: 'asc' | 'desc';
}

/** What `wp_admin_app_read_list()` returns. */
export interface List {
	/** Whether the classic table is still in the page. */
	isKept?: boolean;
	/** Whether the script of a plugin sorts the rows. Its table is in the `table` part, or in the `html`. */
	isSortable?: boolean;
	/** What the rows are, when there are updates for them. */
	itemType: 'plugin' | 'theme' | null;
	/** What the rows are, when the list knows it. */
	itemWords?: ItemWords | null;
	columns: Column[];
	/** The layout of columns, such as a width. */
	styles: Record< string, { width?: string; minWidth?: string } >;
	/** What the numbers in a column count: the words for one, and for several. */
	units?: Record< string, [ string, string ] > | null;
	titleField: string;
	titleLabel: string;
	titleOrderby: string | null;
	rows: Row[];
	filters: Filter[];
	actions: ListAction[];
	form: ListForm | null;
	roles: { value: string; label: string }[] | null;
	replyNonce: string | null;
	hasSearch: boolean;
	searchLabel?: string | null;
	/** How many items there are, such as "12 people". */
	countLabel?: string;
	empty: string;
	/** The link in it, such as the one to search somewhere else. */
	emptyLink?: { label: string; url: string } | null;
	/** Its markup, when a plugin shows more than a sentence. */
	emptyHtml?: string | null;
	/** The label of the button that deletes everything in the Trash or in the spam. */
	emptyAll?: string | null;
	/** Whether the user can create a pattern from a file here. */
	canImport?: boolean;
	totalItems: number;
	totalPages: number;
	/** The number of rows per page, when the user can change it. */
	perPage: number | null;
	/** The number of each layout, when they are different. */
	perPages?: { grid: number; list: number } | null;
	perPageOption?: string;
	perPageNonce?: string;
	sort: Sort | null;
	/** The query arguments of the URL. */
	args: Record< string, string >;
}

/** What `wp_admin_app_get_themes()` returns for each theme. */
export interface ThemeData {
	/** The name of the folder. */
	id: string;
	name: string;
	description: string;
	version: string;
	author: string;
	authorUrl: string;
	tags: string;
	screenshot: string;
	parent: string;
	isActive: boolean;
	isAutoUpdated: boolean;
	/** The version that is available, or an empty string. */
	newVersion: string;
	canUpdate: boolean;
	/** Why it does not work here. */
	problem: string;
	/** The URLs, by name. */
	actions: {
		activate?: string;
		customize?: string;
		autoupdate?: string;
		delete?: string;
	};
}

/** What `wp_admin_app_get_screen_data()` returns. */
export interface Screen extends ScreenData {
	file: string;
	/** How the app shows it. See `wp_admin_app_open()`. */
	kind: 'list' | 'form' | 'page';
	tabs: {
		label: string;
		href: string;
		count: number | null;
		isCurrent: boolean;
	}[];
	/** The query arguments of the URL. */
	args: Record< string, string >;
	list: List | null;
	themes: ThemeData[] | null;
	/** For the screens of files. */
	media: Media | null;
	dashboard: Dashboard | null;
	request: Authorization | null;
	options: Options | null;
	directory: PluginDirectory | ThemeDirectory | null;
	tool: Tool | null;
	/** The content, or what is next to the list. */
	html: string;
	htmlTitle: string;
}
