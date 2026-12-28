import { ChangedText, type ChangedPart } from '@wordpress/admin-ui';
import {
	filterSortAndPaginate,
	type DataViewRenderFieldProps,
	type Field,
	type View,
} from '@wordpress/dataviews';
import {
	createContext,
	useContext,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { AdminList, type ItemWords } from '@wordpress/routes-admin-app/list';
import { Checkbox, Link } from '@wordpress/ui';
import type { KeyboardEvent } from 'react';
import type { Row } from './rows';
import type { Change } from './types';

export const getPlaceWords = (): ItemWords => [
	/* translators: %s: Number of places, such as sentences, that have a value. */
	__( '%s place' ),
	/* translators: %s: Number of places, such as sentences, that have a value. */
	__( '%s places' ),
];

const isOther = ( { others }: Change, { type, id }: Row[ 'item' ] ) =>
	others.some( ( other ) => other.type === type && other.id === id );

/** What changes while the list stays the same, so that only the cells that show it render again. */
const PlacesContext = createContext< {
	chosen: ReadonlySet< string >;
	/** The new text for each old one. */
	forms: Record< string, string >;
	/** What has changed, once it has. */
	changed: Change | null;
	isLocked: boolean;
	choose: ( id: string, isRange: boolean ) => void;
} >( null! );

/**
 * Why a place is not chosen or can not change, and where a pattern shows up. It is always there to read.
 *
 * @param props
 * @param props.row The row.
 */
const Note = ( { row: { note } }: { row: Row } ) =>
	note ? <span className="admin-app__value-note">{ note }</span> : null;

/**
 * The sentence with the old and the new value, and whether it changes.
 *
 * @param props
 * @param props.item The row.
 */
function SentenceCell( { item: row }: DataViewRenderFieldProps< Row > ) {
	const { chosen, forms, changed, isLocked, choose } =
		useContext( PlacesContext );
	const isRangeRef = useRef( false );
	const {
		place,
		parts: [ start, end ],
		item,
	} = row;
	if ( ! place ) {
		return (
			<span className="admin-app__value-place has-no-choice">
				{ item.title }
				<Note row={ row } />
			</span>
		);
	}
	const isChosen = chosen.has( row.id );
	const next = forms[ place.written ];
	const isChanged = !! changed && ! isOther( changed, item );
	const hasNext =
		isChosen &&
		!! next &&
		next !== place.written &&
		( ! changed || isChanged );
	const parts: ChangedPart[] = [
		{
			type: 'same',
			text: place.before ? `${ place.before } ${ start }` : start,
		},
		...( isChanged && hasNext
			? []
			: [
					{
						type: hasNext
							? ( 'old' as const )
							: ( 'mark' as const ),
						text: place.written,
					},
				] ),
		...( hasNext ? [ { type: 'new' as const, text: next } ] : [] ),
		{ type: 'same', text: end },
	];
	const text = (
		<span className="admin-app__value-sentence">
			<ChangedText parts={ parts.filter( ( part ) => part.text ) } />
			<Note row={ row } />
		</span>
	);
	if ( row.group === 'own' ) {
		return (
			<span className="admin-app__value-place has-no-choice">
				{ text }
			</span>
		);
	}
	return (
		// eslint-disable-next-line jsx-a11y/label-has-associated-control -- The checkbox is in it.
		<label
			className="admin-app__value-place"
			// The change event does not know about the Shift key.
			onClickCapture={ ( { shiftKey } ) => {
				isRangeRef.current ||= shiftKey;
			} }
		>
			<Checkbox
				checked={ isChosen }
				disabled={ isLocked }
				onCheckedChange={ () => {
					choose( row.id, isRangeRef.current );
					isRangeRef.current = false;
				} }
			/>
			{ text }
		</label>
	);
}

/**
 * Where the place is, with a link.
 *
 * @param props
 * @param props.item       The row.
 * @param props.item.item  What has the value.
 * @param props.item.place Its place.
 */
function ItemCell( {
	item: { item, place },
}: DataViewRenderFieldProps< Row > ) {
	const { changed, chosen } = useContext( PlacesContext );
	const url =
		changed && place && chosen.has( place.id )
			? ( item.viewUrl ?? item.url )
			: item.url;
	const title = item.title || __( '(no title)' );
	return (
		<span className="admin-app__value-item">
			{ url ? (
				<Link tone="neutral" href={ url }>
					{ title }
				</Link>
			) : (
				title
			) }
			<span className="admin-app__value-type">
				{ [ item.typeLabel, place?.whereLabel ]
					.filter( Boolean )
					.join( ' · ' ) }
			</span>
		</span>
	);
}

const getFields = (): Field< Row >[] => [
	{
		id: 'sentence',
		label: __( 'Text' ),
		getValue: ( { item: { item, place, parts, note } } ) =>
			place
				? [
						place.before,
						parts[ 0 ],
						place.written,
						parts[ 1 ],
						note,
					].join( ' ' )
				: `${ item.title } ${ note }`,
		render: SentenceCell,
		enableGlobalSearch: true,
		enableHiding: false,
		enableSorting: false,
		filterBy: false,
	},
	{
		id: 'item',
		label: __( 'Used in' ),
		getValue: ( { item: { item } } ) => item.title,
		render: ItemCell,
		enableGlobalSearch: true,
		enableSorting: false,
		filterBy: false,
	},
	{
		id: 'group',
		label: __( 'What happens' ),
		getValue: ( { item: { group } } ) =>
			( {
				ready: __( 'Clear matches' ),
				check: __( 'Check these first' ),
				own: __( 'Change these yourself' ),
			} )[ group ],
		enableSorting: false,
		enableHiding: false,
		filterBy: false,
	},
];

/** A page is long, because people go through all of it. */
const PER_PAGE = 100;

/**
 * The places that have the value. Each has a checkbox, which is a part of the form next to the list and no selection for
 * an action, so `DataViews` does not know it.
 *
 * @param props
 * @param props.rows     The rows.
 * @param props.chosen   The IDs of the chosen places.
 * @param props.forms    The new text for each old one.
 * @param props.changed  What has changed, once it has.
 * @param props.isLocked Whether nobody can choose right now.
 * @param props.onChoose Gets the new IDs.
 */
export function PlacesList( {
	rows,
	chosen,
	forms,
	changed,
	isLocked,
	onChoose,
}: {
	rows: Row[];
	chosen: ReadonlySet< string >;
	forms: Record< string, string >;
	changed: Change | null;
	isLocked: boolean;
	onChoose: ( ids: ReadonlySet< string > ) => void;
} ) {
	const [ view, setView ] = useState< View >( {
		type: 'table',
		titleField: 'sentence',
		fields: [ 'item' ],
		groupBy: { field: 'group', direction: 'asc', showLabel: false },
		perPage: PER_PAGE,
		page: 1,
		layout: {
			enableMoving: false,
		},
	} );
	const fields = useMemo( getFields, [] );
	const { data, paginationInfo } = useMemo(
		// The groups have an order that is not the alphabet.
		() =>
			filterSortAndPaginate(
				rows,
				{ ...view, groupBy: undefined },
				fields
			),
		[ rows, view, fields ]
	);

	const lastRef = useRef< string | null >( null );
	const listRef = useRef< HTMLDivElement >( null );
	const context = useMemo(
		() => ( {
			chosen,
			forms,
			changed,
			isLocked,
			choose( id: string, isRange: boolean ) {
				const isOn = ! chosen.has( id );
				const ids = data
					.filter( ( { group } ) => group !== 'own' )
					.map( ( row ) => row.id );
				const from = isRange
					? ids.indexOf( lastRef.current ?? id )
					: -1;
				const to = ids.indexOf( id );
				const range =
					from < 0
						? [ id ]
						: ids.slice(
								Math.min( from, to ),
								Math.max( from, to ) + 1
							);
				const next = new Set( chosen );
				range.forEach( ( one ) =>
					isOn ? next.add( one ) : next.delete( one )
				);
				lastRef.current = id;
				onChoose( next );
			},
		} ),
		[ chosen, forms, changed, isLocked, data, onChoose ]
	);

	/**
	 * The arrow keys go through the checkboxes, and Enter chooses one and goes on. The Tab key and Space work as always.
	 *
	 * @param event The event.
	 */
	const onKeyDown = ( event: KeyboardEvent ) => {
		const { key, target } = event;
		if (
			! [ 'ArrowDown', 'ArrowUp', 'Enter' ].includes( key ) ||
			! ( target as Element ).matches( '[role="checkbox"]' ) ||
			event.metaKey ||
			event.ctrlKey ||
			event.altKey
		) {
			return;
		}
		event.preventDefault();
		const all = Array.from(
			listRef.current?.querySelectorAll< HTMLElement >(
				'.admin-app__value-place [role="checkbox"]'
			) ?? []
		);
		if (
			key === 'Enter' &&
			( target as Element ).getAttribute( 'aria-checked' ) === 'false'
		) {
			( target as HTMLElement ).click();
		}
		const next =
			all[
				all.indexOf( target as HTMLElement ) +
					( key === 'ArrowUp' ? -1 : 1 )
			];
		next?.focus();
	};

	return (
		<PlacesContext.Provider value={ context }>
			{ /* eslint-disable-next-line jsx-a11y/no-static-element-interactions -- For the keys of the checkboxes in it. */ }
			<div
				ref={ listRef }
				className="admin-app__list admin-app__value-list"
				onKeyDown={ onKeyDown }
			>
				<AdminList
					data={ data }
					fields={ fields }
					view={ view }
					onChangeView={ setView }
					paginationInfo={ paginationInfo }
					defaultLayouts={ { table: {} } }
					getItemId={ ( { id } ) => id }
					searchLabel={ __( 'Search places' ) }
					itemWords={ getPlaceWords() }
					phoneFields={ () => [ 'item' ] }
				/>
			</div>
		</PlacesContext.Provider>
	);
}
