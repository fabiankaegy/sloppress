import { speak } from '@wordpress/a11y';
import { Button as WCButton } from '@wordpress/components';
import {
	DataViews,
	type DataViewRenderFieldProps,
	type Field,
	type ViewTable,
} from '@wordpress/dataviews';
import {
	createContext,
	useContext,
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { ComponentProps, MouseEvent, ReactNode } from 'react';
import { Empty } from './empty';
import { getItemCount, type ItemWords } from './item-count';

export { getItemCount, type ItemWords };
export * from './use-optimistic-list';

/** With fewer items, looking is faster than filtering. */
const MIN_ITEMS_FOR_FILTERS = 10;

/** How many filters always show. The others are in the menu of "Add filter". */
const VISIBLE_FILTERS = 3;

interface FilterView {
	search?: string;
	filters?: { field: string; value?: unknown }[];
}

// 0 is a value: "0 sign-ups".
const hasValue = ( { value }: { value?: unknown } ) =>
	Array.isArray( value ) ? value.length > 0 : !! value || value === 0;

/**
 * Returns the fields with the filters that show: the first ones, or none for a short list.
 *
 * @param fields  The fields.
 * @param isShown Whether the list has filters.
 */
export function prepareFilters< Item >(
	fields: Field< Item >[],
	isShown: boolean
): Field< Item >[] {
	if ( ! isShown ) {
		return fields.map( ( field ) => ( { ...field, filterBy: false } ) );
	}
	if ( fields.some( ( { filterBy } ) => filterBy && filterBy.isPrimary ) ) {
		return fields;
	}
	let count = 0;
	return fields.map( ( field ) =>
		field.filterBy && count++ < VISIBLE_FILTERS
			? { ...field, filterBy: { ...field.filterBy, isPrimary: true } }
			: field
	);
}

/**
 * Returns why nothing matches, and the label of the button that shows everything again.
 *
 * @param search     What someone searches for.
 * @param hasFilters Whether there are filters.
 */
export function getReason( search: string | undefined, hasFilters: boolean ) {
	if ( ! search ) {
		return [
			__( 'Nothing matches these filters.' ),
			__( 'Clear filters' ),
		];
	}
	return hasFilters
		? [
				sprintf(
					/* translators: %s: What someone searches for. */
					__( 'Nothing matches “%s” and these filters.' ),
					search
				),
				__( 'Clear search and filters' ),
			]
		: [
				sprintf(
					/* translators: %s: What someone searches for. */
					__( 'Nothing matches “%s”.' ),
					search
				),
				__( 'Clear search' ),
			];
}

/** How many fields an item has on a phone. The others are on its own screen. */
const PHONE_FIELDS = 2;

interface PhoneOptions {
	fields: Field< any >[];
	view: Pick< ViewTable, 'fields' | 'layout' >;
	phoneFields?: ( item: any ) => string[];
	getPhoneUnit?: ( item: any, field: string ) => string | undefined;
}

const PhoneContext = createContext< PhoneOptions >( null! );

/**
 * A cell of a table, with a mark on a value that shows on a phone. There, an item has its title first
 * and these below it. `style.css` hides the others.
 *
 * It gets the list from the context, because a function for each field would be another component after
 * each answer of the server. React would replace all cells then, and a button in one loses the focus.
 *
 * @param props What `DataViews` gives a cell.
 */
function PhoneCell( props: DataViewRenderFieldProps< any > ) {
	const {
		fields,
		view: { fields: shown = [], layout },
		phoneFields = () => shown.slice( 0, PHONE_FIELDS ),
		getPhoneUnit,
	} = useContext( PhoneContext );
	const { item, field } = props;
	const { id, label } = field;
	const Render = fields.find( ( original ) => original.id === id )?.render;
	const value = Render ? (
		<Render { ...props } />
	) : (
		field.getValueFormatted( props )
	);
	const phoneIds = phoneFields( item ).filter( ( name ) =>
		shown.includes( name )
	);
	if ( ! phoneIds.includes( id ) ) {
		return <>{ value }</>;
	}
	const unit = getPhoneUnit?.( item, id );
	const isNumber = layout?.styles?.[ id ]?.align === 'end';
	return (
		<span
			className={
				id === phoneIds.at( -1 )
					? 'admin-app__phone-value'
					: 'admin-app__phone-value has-next'
			}
		>
			{ isNumber && ! unit && (
				// A number says nothing without it.
				<span className="admin-app__phone-label">{ label }</span>
			) }
			{ value }
			{ unit && (
				<span className="admin-app__phone-label">{ ` ${ unit }` }</span>
			) }
		</span>
	);
}

/**
 * Gives the focus back after the list has loaded. `DataViews` makes its rows inert until then, and
 * browsers take the focus away from what is inert.
 *
 * @param isLoading Whether the list loads.
 */
function useKeptFocus( isLoading: boolean ) {
	const ref = useRef< Element | null >( null );
	useLayoutEffect( () => {
		if ( isLoading ) {
			ref.current = document.querySelector( ':focus' );
		}
	}, [ isLoading ] );
	useEffect( () => {
		const element = ref.current as HTMLElement | null;
		if ( ! isLoading && element ) {
			ref.current = null;
			const { activeElement, body } = document;
			// Someone can be somewhere else by now.
			if ( activeElement === body ) {
				element.focus( { preventScroll: true } );
			}
		}
	}, [ isLoading ] );
}

/** `DataViews`, with what the list of a screen needs on top. */
export type AdminListProps< Item > = Omit<
	ComponentProps< typeof DataViews< Item > >,
	'empty'
> & {
	/** What to say when there is nothing. */
	emptyTitle?: string;
	/** What will be here. */
	emptyText?: ReactNode;
	/** Adds the first one, when there is nothing at all. */
	emptyAction?: { label: string; url: string } | null | false;
	/** The next step when nothing matches, next to the button that shows everything. */
	noMatchLink?: { label: string; url?: string; onClick?: () => void } | null;
	/** Why nothing matches, when the list knows more than what someone searches for. */
	noMatchText?: string;
	/** The markup of a plugin, in the place of all of these. */
	emptyContent?: ReactNode;
	/** What the items are, for screen readers. */
	itemWords?: ItemWords | null;
	/** The number of items in all views, when the list has the ones of one view. */
	allItems?: number;
	/**
	 * Returns the IDs of what shows below the title of an item on a phone: at most two values
	 * that people look for. By default, these are the first two columns.
	 */
	phoneFields?: ( item: Item ) => string[];
	/** Returns what a number counts, such as "posts". Without it, the number has the title of its column. */
	getPhoneUnit?: ( item: Item, field: string ) => string | undefined;
	/** What the sentence about the list needs. It is in the place of the filters. */
	sentence?: ComponentProps< typeof DataViews >[ 'sentence' ];
};

/**
 * The list of a screen. All of them have the same rules:
 *
 * - Without any items, there is nothing to search, to filter or to configure, so only a message shows.
 * - When nothing matches, the message has a button that shows everything again.
 * - The filters are always in view, but a short list has none. With `sentence`, those in use are in a sentence.
 * - On a phone, an item has its title first, and at most two values below it.
 * - Screen readers hear how many items a search or a filter finds.
 *
 * @param props
 * @param props.emptyTitle
 * @param props.emptyText
 * @param props.emptyAction
 * @param props.noMatchLink
 * @param props.noMatchText
 * @param props.emptyContent
 * @param props.itemWords
 * @param props.allItems
 * @param props.phoneFields
 * @param props.getPhoneUnit
 * @param props.sentence
 */
export function AdminList< Item >( {
	emptyTitle,
	emptyText,
	emptyAction,
	noMatchLink,
	noMatchText,
	emptyContent,
	itemWords,
	allItems = 0,
	phoneFields,
	getPhoneUnit,
	sentence,
	...props
}: AdminListProps< Item > ) {
	const { view, fields, onChangeView, isLoading, paginationInfo } = props;
	useKeptFocus( !! isLoading );
	const total = paginationInfo.totalItems;
	const { search, filters = [] } = view as FilterView;
	// The other filters belong to the tab.
	const activeFilters = filters.filter(
		( filter ) =>
			hasValue( filter ) &&
			fields.find( ( { id } ) => id === filter.field )?.filterBy
	);
	const isFiltered =
		!! search || activeFilters.length > 0 || !! sentence?.missing?.length;

	// While another page loads, the list stays as it is.
	const isBlankNow = ! total && ! isFiltered;
	const [ isBlank, setIsBlank ] = useState( isBlankNow );
	if ( ! isLoading && isBlank !== isBlankNow ) {
		setIsBlank( isBlankNow );
	}

	// They come and go with a search or a filter, and not while someone adds items, because that would move the list.
	const filterKey = JSON.stringify( [ search ?? '', filters ] );
	const isLongNow = Math.max( total, allItems ) >= MIN_ITEMS_FOR_FILTERS;
	const [ long, setLong ] = useState( { filterKey, isLong: isLongNow } );
	if ( ! isLoading && long.filterKey !== filterKey ) {
		setLong( { filterKey, isLong: isLongNow } );
	}
	const hasFilters = isFiltered || long.isLong;
	const { fields: columns, layout } = view as ViewTable;
	const isTable = view.type === 'table';
	const shownFields = useMemo( () => {
		const prepared = prepareFilters( fields, hasFilters );
		return isTable
			? prepared.map( ( field ) =>
					columns?.includes( field.id )
						? { ...field, render: PhoneCell }
						: field
				)
			: prepared;
	}, [ fields, hasFilters, isTable, columns ] );
	const phoneOptions = useMemo(
		() => ( {
			fields,
			view: { fields: columns, layout },
			phoneFields,
			getPhoneUnit,
		} ),
		[ fields, columns, layout, phoneFields, getPhoneUnit ]
	);

	const matchKey = JSON.stringify( [ search ?? '', activeFilters ] );
	const lastMatchKeyRef = useRef( matchKey );
	const title =
		emptyTitle ??
		( isFiltered ? __( 'Nothing found' ) : __( 'Nothing here' ) );
	const message = total ? getItemCount( total, total, itemWords ) : title;
	useEffect( () => {
		if ( ! isLoading && lastMatchKeyRef.current !== matchKey ) {
			lastMatchKeyRef.current = matchKey;
			speak( message );
		}
	}, [ isLoading, matchKey, message ] );

	if ( isBlank ) {
		return (
			<div className="admin-app__blank">
				{ emptyContent ?? (
					<Empty title={ title } text={ emptyText }>
						{ emptyAction && (
							<WCButton
								variant="secondary"
								size="compact"
								href={ emptyAction.url }
							>
								{ emptyAction.label }
							</WCButton>
						) }
					</Empty>
				) }
			</div>
		);
	}

	const [ reason, clearLabel ] = getReason(
		search,
		activeFilters.length > 0
	);
	// A list without one of its conditions stays closed until someone takes the condition away.
	const missing = sentence?.missing?.map( ( { field } ) => field ) ?? [];
	const empty = isFiltered ? (
		<Empty
			title={ title }
			// Some messages of WordPress already say it.
			text={
				noMatchText ??
				( search && title.includes( search ) ? undefined : reason )
			}
		>
			<WCButton
				variant="secondary"
				size="compact"
				onClick={ ( event: MouseEvent< HTMLElement > ) => {
					// This button goes away.
					event.currentTarget
						.closest( '.dataviews-wrapper' )
						?.querySelector< HTMLElement >( 'input[type="search"]' )
						?.focus();
					onChangeView( {
						...view,
						search: missing.length ? view.search : '',
						page: 1,
						filters: view.filters?.filter( ( { field } ) =>
							missing.length
								? ! missing.includes( field )
								: ! activeFilters.some(
										( active ) => active.field === field
									)
						),
					} );
				} }
			>
				{ missing.length ? __( 'Remove this condition' ) : clearLabel }
			</WCButton>
			{ noMatchLink && (
				<WCButton
					variant="tertiary"
					size="compact"
					href={ noMatchLink.url }
					onClick={ noMatchLink.onClick }
				>
					{ noMatchLink.label.replace( /\.$/, '' ) }
				</WCButton>
			) }
		</Empty>
	) : undefined;
	// The type of `getItemId` depends on the items, which TypeScript can not follow here.
	const listProps = {
		...props,
		fields: shownFields,
		empty,
		sentence,
	} as any;
	return (
		<PhoneContext.Provider value={ phoneOptions }>
			<DataViews< Item > { ...listProps } />
		</PhoneContext.Provider>
	);
}
