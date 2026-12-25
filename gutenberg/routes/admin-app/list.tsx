import { speak } from '@wordpress/a11y';
import { Button as WCButton } from '@wordpress/components';
import { DataViews, type Field, type ViewTable } from '@wordpress/dataviews';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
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

const hasValue = ( { value }: { value?: unknown } ) =>
	Array.isArray( value ) ? value.length > 0 : !! value;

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

/**
 * Returns the fields with a mark on the values that show on a phone, where an item has its
 * title first and these below it. `style.css` hides the others there.
 *
 * @param fields       The fields.
 * @param view         The view.
 * @param view.fields
 * @param view.layout
 * @param phoneFields  Returns the ones of an item.
 * @param getPhoneUnit Returns what a number counts.
 */
export function preparePhoneFields< Item >(
	fields: Field< Item >[],
	{ fields: shown = [], layout }: Pick< ViewTable, 'fields' | 'layout' >,
	phoneFields: ( item: Item ) => string[] = () =>
		shown.slice( 0, PHONE_FIELDS ),
	getPhoneUnit?: ( item: Item, field: string ) => string | undefined
): Field< Item >[] {
	return fields.map( ( field ) => {
		if ( ! shown.includes( field.id ) ) {
			return field;
		}
		const { id, label, render: Render } = field;
		const isNumber = layout?.styles?.[ id ]?.align === 'end';
		return {
			...field,
			render: ( props ) => {
				const value = Render ? (
					<Render { ...props } />
				) : (
					props.field.getValueFormatted( props )
				);
				const unit = getPhoneUnit?.( props.item, id );
				return phoneFields( props.item ).includes( id ) ? (
					<span className="admin-app__phone-value">
						{ isNumber && ! unit && (
							// A number says nothing without it.
							<span className="admin-app__phone-label">
								{ label }
							</span>
						) }
						{ value }
						{ unit && (
							<span className="admin-app__phone-label">
								{ ` ${ unit }` }
							</span>
						) }
					</span>
				) : (
					<>{ value }</>
				);
			},
		};
	} );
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
};

/**
 * The list of a screen. All of them have the same rules:
 *
 * - Without any items, there is nothing to search, to filter or to configure, so only a message shows.
 * - When nothing matches, the message has a button that shows everything again.
 * - The filters are always in view, but a short list has none.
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
	...props
}: AdminListProps< Item > ) {
	const { view, fields, onChangeView, isLoading, paginationInfo } = props;
	const total = paginationInfo.totalItems;
	const { search, filters = [] } = view as FilterView;
	// The other filters belong to the tab.
	const activeFilters = filters.filter(
		( filter ) =>
			hasValue( filter ) &&
			fields.find( ( { id } ) => id === filter.field )?.filterBy
	);
	const isFiltered = !! search || activeFilters.length > 0;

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
			? preparePhoneFields(
					prepared,
					{ fields: columns, layout },
					phoneFields,
					getPhoneUnit
				)
			: prepared;
	}, [
		fields,
		hasFilters,
		isTable,
		columns,
		layout,
		phoneFields,
		getPhoneUnit,
	] );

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
						search: '',
						page: 1,
						filters: view.filters?.filter(
							( { field } ) =>
								! activeFilters.some(
									( active ) => active.field === field
								)
						),
					} );
				} }
			>
				{ clearLabel }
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
	const listProps = { ...props, fields: shownFields, empty } as any;
	return <DataViews< Item > { ...listProps } />;
}
