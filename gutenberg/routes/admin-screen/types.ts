import type { ScreenData } from '@wordpress/routes-admin-app';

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
	/** For the reply to a comment. */
	reply?: { postId: number; commentId: number; isPending: boolean };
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
	isBulk: boolean;
	/** Whether it leads back to the list, so that it does not need a page load. */
	isRun: boolean;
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
	columns: Column[];
	/** The layout of columns, such as a width. */
	styles: Record< string, { width?: string } >;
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
	totalItems: number;
	totalPages: number;
	/** The number of rows per page, when the user can change it. */
	perPage: number | null;
	perPageOption?: string;
	perPageNonce?: string;
	sort: Sort | null;
	/** The query arguments of the URL. */
	args: Record< string, string >;
}

/** What `wp_admin_app_get_screen_data()` returns. */
export interface Screen extends ScreenData {
	file: string;
	tabs: {
		label: string;
		href: string;
		count: number | null;
		isCurrent: boolean;
	}[];
	list: List | null;
	/** The content, or what is next to the list. */
	html: string;
	htmlTitle: string;
}
