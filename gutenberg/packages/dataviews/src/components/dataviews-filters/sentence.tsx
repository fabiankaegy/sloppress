import clsx from 'clsx';
import type { ReactNode } from 'react';
import {
	Fragment,
	memo,
	useContext,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { useEvent } from '@wordpress/compose';
import { __, _x } from '@wordpress/i18n';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- The same menu as the one of `add-filter.tsx`.
	Menu,
} from '@wordpress/ui';
import { plus } from '@wordpress/icons';
import { Button as WCButton } from '@wordpress/components';
import Filter from './filter';
import { AddFilterMenu } from './add-filter';
import DataViewsContext from '../dataviews-context';
import type { SortDirection } from '../../types';
import {
	describeFilter,
	describeOrder,
	getLocale,
	hasValue,
	isTranslated,
	splitText,
} from '../../utils/describe-view';

export interface SentenceOptions {
	/** What the items are, in the plural, as in a sentence: "pages". */
	items: string;
	/** The same for all of them: "All pages". */
	allItems: string;
	/** Conditions whose field does not exist anymore. They stay in the sentence, because the list is not what they say. */
	missing?: { field: string; label: string }[];
	/** Whether the best matches of a search come first. */
	isByRelevance?: boolean;
	/** What is after the sentence, such as a button that saves the view. */
	children?: ReactNode;
}

const DIRECTIONS: SortDirection[] = [ 'asc', 'desc' ];

/**
 * Says what the list shows, in the place of the filters. Each condition is a button that changes it, and so is the
 * order. The filters that nobody uses are quiet buttons behind it.
 *
 * @param props               See `SentenceOptions`.
 * @param props.items
 * @param props.allItems
 * @param props.missing
 * @param props.isByRelevance
 * @param props.children
 */
function FilterSentence( {
	items,
	allItems,
	missing = [],
	isByRelevance,
	children,
}: SentenceOptions ) {
	const {
		fields,
		filters,
		view,
		onChangeView,
		openedFilter,
		setOpenedFilter,
	} = useContext( DataViewsContext );
	const addFilterRef = useRef< HTMLButtonElement >( null );
	// A filter goes into the sentence when its popover closes. Before that, the popover would move while someone uses it.
	const [ openChip, setOpenChip ] = useState< string | null >( null );
	const textRef = useRef< HTMLDivElement >( null );
	const [ moved, setMoved ] = useState< string | null >( null );
	useEffect( () => {
		if ( moved ) {
			// It was a chip before, which had the focus.
			textRef.current
				?.querySelector< HTMLElement >(
					`[data-filter="${ CSS.escape( moved ) }"]`
				)
				?.focus( { preventScroll: true } );
			setMoved( null );
		}
	}, [ moved ] );
	const [ names ] = useState( () => new Map() );
	const locale = getLocale();

	const getActive = ( field: string ) =>
		view.filters?.find(
			( filter ) => filter.field === field && hasValue( filter )
		);
	// "that are published" comes first. After the others, it would be about them: "by Anna and that are published".
	const getRank = ( {
		field,
		isLocked,
	}: {
		field: string;
		isLocked?: boolean;
	} ) => ( field === 'status' ? 0 : Number( ! isLocked ) + 1 );
	// Those that someone is choosing are still chips.
	const inSentence = ( view.filters ?? [] )
		.filter(
			( filter ) =>
				hasValue( filter ) &&
				filter.field !== openChip &&
				filter.field !== openedFilter &&
				! missing.some( ( { field } ) => field === filter.field )
		)
		.sort( ( a, b ) => getRank( a ) - getRank( b ) );
	const chips = filters.filter(
		( filter ) =>
			filter.isVisible &&
			! inSentence.some( ( { field } ) => field === filter.field )
	);

	// The popover can close later than the last render, so this always has the newest view.
	const onToggleChip = useEvent( ( field: string, isOpen: boolean ) => {
		if ( isOpen ) {
			setOpenChip( field );
			return;
		}
		if ( field !== openChip && field !== openedFilter ) {
			return;
		}
		setOpenChip( null );
		setOpenedFilter( null );
		if ( getActive( field ) ) {
			setMoved( field );
		} else if (
			! filters.find( ( one ) => one.field === field )?.isPrimary
		) {
			// Someone added it and then chose nothing.
			onChangeView( {
				...view,
				filters: view.filters?.filter( ( one ) => one.field !== field ),
			} );
		}
	} );

	const renderFilter = ( field: string, isPhrase: boolean ) => (
		<Filter
			key={ field }
			filter={ filters.find( ( one ) => one.field === field )! }
			view={ view }
			fields={ fields }
			onChangeView={ onChangeView }
			addFilterRef={ addFilterRef }
			openedFilter={ openedFilter }
			isPhrase={ isPhrase }
			names={ names }
			onToggle={
				isPhrase
					? undefined
					: ( isOpen ) => onToggleChip( field, isOpen )
			}
		/>
	);

	// The conditions, joined as the language does it.
	const conditions = [
		...inSentence.map( ( filter ) => {
			const { field } = filter;
			if ( filters.some( ( one ) => one.field === field ) ) {
				return renderFilter( field, true );
			}
			// Nobody can change it here, but the sentence has to say it.
			const definition = fields.find( ( { id } ) => id === field );
			return (
				<span key={ field } data-filter={ field }>
					{ definition
						? describeFilter(
								filter,
								definition,
								definition.elements ?? [],
								locale
							)
								.map( ( { text } ) => text )
								.join( '' )
						: field }
				</span>
			);
		} ),
		...missing.map( ( { field, label } ) => (
			<span
				key={ field }
				className="dataviews-sentence__missing"
				title={ __( 'This is not there anymore.' ) }
			>
				{ label }
			</span>
		) ),
	];
	let index = 0;
	const joined = new Intl.ListFormat( locale )
		.formatToParts( conditions.map( String ) )
		.map( ( { type, value }, position ) =>
			type === 'element' ? (
				conditions[ index++ ]
			) : (
				<Fragment key={ `text-${ position }` }>{ value }</Fragment>
			)
		);

	const upper = ( text: string ) =>
		text.charAt( 0 ).toLocaleUpperCase( locale ) + text.slice( 1 );
	let frame = [ '%1$s.' ] as ( string | number )[];
	if ( ! isTranslated( locale ) ) {
		frame = splitText( conditions.length ? '%1$s – %2$s.' : '%1$s.' );
	} else {
		frame = splitText(
			conditions.length
				? /* translators: What a list shows, as in "Pages in Courses and by Anna." 1: The items, such as "Pages". 2: All conditions. */
					_x( '%1$s %2$s.', 'what a list shows' )
				: /* translators: What a list shows, as in "All pages." 1: "All pages". */
					_x( '%1$s.', 'what a list shows' )
		);
	}
	const ownNoun = conditions.length ? items : allItems;
	const noun = frame[ 0 ] === 1 ? upper( ownNoun ) : ownNoun;

	const sortField = fields.find( ( { id } ) => id === view.sort?.field );
	// Only what the list shows, and what has its own words for an order. Nobody looks for "Slug, Z to A".
	const shownFields = [ view.titleField, ...( view.fields ?? [] ) ];
	const sortableFields = fields.filter(
		( { id, enableSorting, phrases } ) =>
			enableSorting !== false &&
			( shownFields.includes( id ) ||
				id === view.sort?.field ||
				phrases?.desc )
	);
	const order = isByRelevance
		? __( 'Best matches first' )
		: sortField && describeOrder( sortField, view.sort!.direction, locale );

	return (
		<div className="dataviews-sentence dataviews-filters__container">
			<div
				ref={ textRef }
				className="dataviews-sentence__text"
				role="group"
				aria-label={ __( 'What this list shows' ) }
			>
				{ frame.map( ( part, position ) => {
					if ( part === 2 ) {
						return <Fragment key="conditions">{ joined }</Fragment>;
					}
					return (
						<Fragment key={ `frame-${ position }` }>
							{ part === 1 ? noun : part }
						</Fragment>
					);
				} ) }{ ' ' }
				{ order && sortableFields.length > 0 && (
					<>
						<Menu.Root>
							<Menu.Trigger
								render={
									<button
										type="button"
										className="dataviews-sentence__phrase"
									/>
								}
							>
								{ order }
							</Menu.Trigger>
							<Menu.Popup>
								<Menu.RadioGroup
									value={
										isByRelevance
											? ''
											: `${ view.sort?.field } ${ view.sort?.direction }`
									}
									onValueChange={ ( value ) => {
										const [ field, direction ] =
											String( value ).split( ' ' );
										onChangeView( {
											...view,
											page: 1,
											sort: {
												field,
												direction:
													direction as SortDirection,
											},
											showLevels: false,
											// An order that nobody can see looks like none.
											...( view.type === 'table' &&
												! shownFields.includes(
													field
												) && {
													fields: [
														field,
														...( view.fields ??
															[] ),
													],
												} ),
										} );
									} }
								>
									{ sortableFields.flatMap( ( field ) =>
										DIRECTIONS.map( ( direction ) => (
											<Menu.RadioItem
												closeOnClick
												key={ `${ field.id } ${ direction }` }
												value={ `${ field.id } ${ direction }` }
											>
												<Menu.ItemLabel>
													{ describeOrder(
														field,
														direction,
														locale
													) }
												</Menu.ItemLabel>
											</Menu.RadioItem>
										) )
									) }
								</Menu.RadioGroup>
							</Menu.Popup>
						</Menu.Root>
						{ /* translators: The end of a sentence. */ }
						{ _x( '.', 'what a list shows' ) }
					</>
				) }
			</div>
			{ filters.length > 0 && (
				<div className="dataviews-sentence__more">
					{ chips.map( ( { field } ) =>
						renderFilter( field, false )
					) }
					{ filters.some( ( { isVisible } ) => ! isVisible ) && (
						<AddFilterMenu
							triggerProps={ {
								render: (
									<WCButton
										size="compact"
										className={ clsx(
											'dataviews-filters-button',
											'dataviews-sentence__add'
										) }
										icon={ plus }
										label={ __( 'Add filter' ) }
										ref={ addFilterRef }
									/>
								),
							} }
							{ ...{
								filters,
								view,
								onChangeView,
								setOpenedFilter,
							} }
						/>
					) }
				</div>
			) }
			{ children }
		</div>
	);
}

export default memo( FilterSentence );
