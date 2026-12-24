import { getText, takeChildren } from './dom';

export interface Column {
	id: string;
	label: string;
	/** The value of `orderby` that sorts the list by the column. */
	orderby?: string;
	/** The order that the first click on the header sorts by. */
	firstOrder: 'asc' | 'desc';
	isPrimary: boolean;
	isHidden: boolean;
	isNumber: boolean;
}

export interface Row {
	/** The value of the checkbox, or else something that no other row has. */
	id: string;
	element: HTMLTableRowElement;
	/** Whether the row has a checkbox. */
	isSelectable: boolean;
	/** What is in each cell, without the row actions, keyed by column. */
	cells: Record< string, HTMLElement >;
	/** The links and buttons of the row actions, keyed by name. */
	actions: Record< string, HTMLElement >;
	/** The URL that the title links to. */
	href?: string;
	/** What the table shows in a row of its own, such as an available update. */
	note?: HTMLElement;
}

export interface ViewLink {
	slug: string;
	label: string;
	href: string;
	isCurrent: boolean;
}

export interface Filter {
	name: string;
	label: string;
	/** The option that does not filter. */
	defaultValue: string;
	elements: { value: string; label: string }[];
}

export interface ListTable {
	element: HTMLTableElement;
	columns: Column[];
	rows: Row[];
	views: ViewLink[];
	filters: Filter[];
	bulkActions: { id: string; label: string }[];
	/** The form that sends the bulk actions. */
	form: HTMLFormElement | null;
	hasSearch: boolean;
	/** The message that the table has without rows. */
	emptyMessage: string;
	totalItems: number;
	totalPages: number;
	/** The number of items per page, when the user can change it. */
	perPage?: number;
	sort?: { field: string; direction: 'asc' | 'desc' };
}

/** The controls next to a list that do something else than filter it. */
const NO_FILTER = [ 'action', 'action2', 'paged', 'new_role', 'new_role2' ];

function getTexts( element: Element ): string[] {
	return Array.from( element.childNodes ).flatMap( ( child ) =>
		child instanceof Element ? getTexts( child ) : getText( child ) || []
	);
}

function parseColumns( table: HTMLTableElement ) {
	let sort: ListTable[ 'sort' ];
	const columns = Array.from(
		table.tHead?.rows[ 0 ]?.cells ?? [],
		( cell ): Column => {
			const link = cell.querySelector( 'a[href*="orderby"]' );
			const args = new URLSearchParams(
				link?.getAttribute( 'href' )?.split( '?' )[ 1 ]
			);
			const isSorted = cell.classList.contains( 'sorted' );
			const nextOrder = args.get( 'order' ) === 'desc' ? 'desc' : 'asc';
			if ( isSorted ) {
				sort = {
					field: cell.id,
					direction: nextOrder === 'asc' ? 'desc' : 'asc',
				};
			}
			// The first text, because plugins add tooltips after it. Some columns
			// only have an icon, with a text for screen readers.
			const label =
				getTexts( cell )[ 0 ] ||
				cell.textContent?.replace( /\s+/g, ' ' ).trim();
			return {
				id: cell.id,
				label: label || cell.getAttribute( 'abbr' ) || cell.id,
				orderby: args.get( 'orderby' ) ?? undefined,
				firstOrder: isSorted ? 'asc' : nextOrder,
				isPrimary: cell.classList.contains( 'column-primary' ),
				isHidden: cell.classList.contains( 'hidden' ),
				isNumber: cell.classList.contains( 'num' ),
			};
		}
	);
	return { columns, sort };
}

function parseRow(
	element: HTMLTableRowElement,
	columns: Column[],
	index: number
): Row {
	const checkbox = element.querySelector< HTMLInputElement >(
		'.check-column input[type="checkbox"]'
	);
	const primary = columns.find( ( { isPrimary } ) => isPrimary )?.id;
	const primaryCell = element.querySelector( '.column-primary' );
	// Other columns can have their own, such as the sites of a user.
	const holder = primaryCell?.querySelector( '.row-actions' )
		? primaryCell
		: element;
	const actions: Row[ 'actions' ] = {};
	holder
		.querySelectorAll< HTMLElement >( '.row-actions > span' )
		.forEach( ( action ) => {
			const control = action.querySelector< HTMLElement >( 'a, button' );
			const name = action.classList[ 0 ];
			if ( control && name ) {
				actions[ name ] = control;
			}
		} );
	// They stay in the table, where their scripts look for them.
	element
		.querySelectorAll( '.row-actions, .toggle-row, [id^="inline"].hidden' )
		.forEach( ( part ) => element.append( part ) );

	const cells: Row[ 'cells' ] = {};
	Array.from( element.cells ).forEach( ( cell, position ) => {
		const column = columns[ position ];
		if ( column && column.id !== 'cb' ) {
			cells[ column.id ] = takeChildren(
				cell,
				Array.from( cell.classList )
					.filter( ( name ) => name !== 'hidden' )
					.join( ' ' )
			);
		}
	} );
	return {
		id: checkbox?.value || element.id || `row-${ index }`,
		element,
		isSelectable: !! checkbox,
		cells,
		actions,
		href:
			cells[ primary ?? '' ]
				?.querySelector( 'strong a[href], a.row-title' )
				?.getAttribute( 'href' ) ??
			actions.edit?.getAttribute( 'href' ) ??
			undefined,
	};
}

function parseRows( table: HTMLTableElement, columns: Column[] ): Row[] {
	const rows: Row[] = [];
	for ( const element of Array.from( table.tBodies )
		// The list of comments keeps some for when others go away.
		.filter(
			( { id, style } ) =>
				! id.includes( 'extra' ) && style.display !== 'none'
		)
		.flatMap( ( body ) => Array.from( body.rows ) ) ) {
		if ( element.matches( '.no-items, .inline-edit-row, .hidden' ) ) {
			continue;
		}
		const last = rows[ rows.length - 1 ];
		if (
			last &&
			element.cells.length < columns.length &&
			Array.from( element.cells ).some( ( { colSpan } ) => colSpan > 1 )
		) {
			// Such as the row with an update, below its plugin.
			const note = document.createElement( 'div' );
			Array.from( element.cells ).forEach( ( cell ) =>
				note.append( ...Array.from( cell.childNodes ) )
			);
			last.note = note;
			continue;
		}
		rows.push( parseRow( element, columns, rows.length ) );
	}
	return rows;
}

function parseViews( content: HTMLElement ): ViewLink[] {
	return Array.from(
		content.querySelectorAll< HTMLAnchorElement >( '.subsubsub a[href]' ),
		( link ) => ( {
			slug: link.closest( 'li' )?.classList[ 0 ] ?? link.href,
			label: getText( link ),
			href: link.getAttribute( 'href' ) as string,
			isCurrent:
				link.classList.contains( 'current' ) ||
				link.hasAttribute( 'aria-current' ),
		} )
	);
}

function parseFilters( content: HTMLElement ): Filter[] {
	return Array.from(
		content.querySelectorAll< HTMLSelectElement >(
			'.tablenav.top select[name], .wp-filter select[name]'
		)
	)
		.filter(
			( { name, form } ) =>
				! NO_FILTER.includes( name ) &&
				! name.endsWith( '[]' ) &&
				form?.method !== 'post'
		)
		.map( ( select ) => {
			const [ first, ...options ] = Array.from( select.options );
			return {
				name: select.name,
				label:
					getText( select.labels?.[ 0 ] ) ||
					select.labels?.[ 0 ]?.textContent?.trim() ||
					first?.text.trim() ||
					select.name,
				defaultValue: first?.value ?? '',
				elements: options.map( ( { value, text } ) => ( {
					value,
					label: text.trim(),
				} ) ),
			};
		} );
}

function parseNumber( element: Element | null ) {
	return Number( element?.textContent?.replace( /\D/g, '' ) || 0 );
}

/**
 * Reads the list table of a screen. The content of its cells moves out of it, to
 * be shown in the app.
 *
 * @param content The markup of the screen.
 * @return The list table, or undefined when there is none.
 */
export function parseListTable( content: HTMLElement ): ListTable | undefined {
	const element = content.querySelector< HTMLTableElement >(
		'table.wp-list-table'
	);
	// A form can have one, such as the application passwords of a user.
	if ( ! element || element.closest( 'form:has(.form-table)' ) ) {
		return undefined;
	}
	const { columns, sort } = parseColumns( element );
	const rows = parseRows( element, columns );
	const totalItems = parseNumber(
		content.querySelector( '.tablenav-pages .displaying-num' )
	);
	const perPage =
		document.querySelector< HTMLInputElement >( '.screen-per-page' );
	return {
		element,
		columns: columns.filter( ( { id } ) => id !== 'cb' ),
		rows,
		views: parseViews( content ),
		filters: parseFilters( content ),
		bulkActions: Array.from(
			content.querySelectorAll< HTMLOptionElement >(
				'#bulk-action-selector-top option'
			)
		)
			.filter( ( { value } ) => value !== '-1' )
			.map( ( { value, text } ) => ( {
				id: value,
				label: text.trim(),
			} ) ),
		form: element.closest( 'form' ),
		hasSearch: !! content.querySelector( 'input[name="s"]' ),
		emptyMessage: getText( element.querySelector( '.no-items' ) ),
		totalItems: totalItems || rows.length,
		totalPages:
			parseNumber(
				content.querySelector( '.tablenav-pages .total-pages' )
			) || 1,
		perPage: perPage ? Number( perPage.value ) : undefined,
		sort,
	};
}
