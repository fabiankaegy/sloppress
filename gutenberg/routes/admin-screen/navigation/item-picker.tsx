import { speak } from '@wordpress/a11y';
import { Button as WCButton } from '@wordpress/components';
import { useEvent } from '@wordpress/compose';
import {
	useCallback,
	useEffect,
	useId,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	check,
	closeSmall,
	folder,
	link,
	page as pageIcon,
	search as searchIcon,
} from '@wordpress/icons';
import { Icon, Spinner } from '@wordpress/ui';
import type { ClipboardEvent, KeyboardEvent, MouseEvent } from 'react';
import { getIcon } from './kinds';
import {
	createFolder,
	createLink,
	getAddress,
	isAddress,
	isLocal,
} from './new-items';
import type { FoundItems, MenuItem, Source } from './types';

/** Something that someone can choose. */
interface Option {
	id: string;
	icon: typeof pageIcon;
	label: string;
	kindLabel: string;
	status?: string | null;
	isInMenu: boolean;
	/** Whether it is an item that exists, so that someone can choose several. */
	item?: MenuItem;
	create: () => MenuItem | Promise< MenuItem | null >;
}

export interface PickerProps {
	sources: Source[];
	suggestions: FoundItems;
	canCreatePage: boolean;
	/** What is in the menu now. */
	inMenu: Set< string | undefined >;
	/** Whether an item can go where the picker is. */
	canAdd: ( item: MenuItem ) => boolean;
	findItems: (
		search: string,
		source: string,
		page: number,
		inMenu: string[]
	) => Promise< FoundItems >;
	createPage: ( title: string ) => Promise< MenuItem | null >;
	/** Adds items to the menu. The picker stays open for more. */
	onAdd: ( items: MenuItem[] ) => void;
	onClose: () => void;
}

/** What the list shows, and what for. */
interface Result extends FoundItems {
	search: string;
	source: string;
	page: number;
}

/**
 * Finds something for the menu, and adds it where the picker is. It has everything that a menu can
 * have in one search: pages, posts, archives, categories, addresses and new pages.
 *
 * @param props
 * @param props.sources
 * @param props.suggestions
 * @param props.canCreatePage
 * @param props.inMenu
 * @param props.canAdd
 * @param props.findItems
 * @param props.createPage
 * @param props.onAdd
 * @param props.onClose
 */
export function ItemPicker( {
	sources,
	suggestions,
	canCreatePage,
	inMenu,
	canAdd,
	findItems,
	createPage,
	onAdd,
	onClose,
}: PickerProps ) {
	const id = useId();
	const ref = useRef< HTMLDivElement >( null );
	const inputRef = useRef< HTMLInputElement >( null );
	const [ text, setText ] = useState( '' );
	const [ source, setSource ] = useState( '' );
	const search = text.trim();
	const address = getAddress( search );

	// What is in the menu when the picker opens does not show before someone types. What someone adds
	// stays there with a check.
	const [ known ] = useState( () => [ ...inMenu ].filter( ( x ) => !! x ) );
	const [ result, setResult ] = useState< Result >( () => ( {
		items: suggestions.items.filter(
			( { info } ) => ! inMenu.has( info.identity )
		),
		hasMore: suggestions.hasMore,
		search: '',
		source: '',
		page: 1,
	} ) );
	const [ first ] = useState( result );
	const isCurrent = result.search === search && result.source === source;
	// The server knows which page has an address of this site.
	const isReady = isCurrent || ( isAddress( search ) && ! isLocal( search ) );
	const [ isLoading, setIsLoading ] = useState( false );
	/** What did not work: to search, to load more results, or to add an item. */
	const [ failed, setFailed ] = useState< 'search' | 'more' | 'add' | null >(
		null
	);
	/** The results are for something else, so nobody should choose one. */
	const isBroken = failed === 'search' && ! isReady;
	// Someone has to see that an item is missing, also when the search works.
	const forgetSearch = () =>
		setFailed( ( old ) => ( old === 'add' ? old : null ) );

	// Someone can type while the server is searching.
	const isWanted = useEvent(
		( oldSearch: string, oldSource: string ) =>
			oldSearch === search && oldSource === source
	);
	const load = useEvent( async ( page: number ) => {
		setIsLoading( true );
		try {
			const found = await findItems(
				search,
				source,
				page,
				known as string[]
			);
			if ( isWanted( search, source ) ) {
				setResult( ( old ) => ( {
					items:
						page > 1
							? [ ...old.items, ...found.items ]
							: found.items,
					hasMore: found.hasMore,
					search,
					source,
					page,
				} ) );
				setIsLoading( false );
				forgetSearch();
			}
		} catch {
			if ( isWanted( search, source ) ) {
				setIsLoading( false );
				setFailed( page > 1 ? 'more' : 'search' );
			}
		}
	} );
	useEffect( () => {
		if ( isReady ) {
			return;
		}
		if ( ! search && ! source ) {
			setResult( first );
			forgetSearch();
			return;
		}
		const timeout = window.setTimeout( () => load( 1 ), search ? 120 : 0 );
		return () => window.clearTimeout( timeout );
	}, [ search, source, isReady, first, load ] );

	/** Returns what someone can choose for a search. */
	const getOptions = useCallback(
		( wanted: string, items: MenuItem[] ): Option[] => {
			const url = getAddress( wanted );
			const link_ = url && {
				id: 'link',
				icon: link,
				label: url,
				kindLabel: __( 'Link' ),
				isInMenu: false,
				create: () => createLink( url ),
			};
			const found = items.filter( canAdd ).map( ( item ) => ( {
				id: item.info.identity ?? item.uid,
				icon: getIcon( item ),
				label: item.info.label,
				kindLabel: item.info.kindLabel,
				status: item.info.status,
				isInMenu:
					!! item.info.identity && inMenu.has( item.info.identity ),
				item,
				create: () => item,
			} ) );
			if ( ! wanted ) {
				return found;
			}
			if ( link_ && isAddress( wanted ) ) {
				return isLocal( wanted ) ? [ ...found, link_ ] : [ link_ ];
			}
			return [
				...found,
				...( link_ ? [ link_ ] : [] ),
				...( canCreatePage
					? [
							{
								id: 'page',
								icon: pageIcon,
								label: sprintf(
									/* translators: %s: What someone typed. */
									__( 'Create page “%s”' ),
									wanted
								),
								kindLabel: __( 'Draft' ),
								isInMenu: false,
								create: () => createPage( wanted ),
							},
						]
					: [] ),
				{
					id: 'folder',
					icon: folder,
					/* translators: %s: What someone typed. */
					label: sprintf( __( 'Create folder “%s”' ), wanted ),
					kindLabel: __( 'Folder' ),
					isInMenu: false,
					create: () => createFolder( wanted ),
				},
			];
		},
		[ inMenu, canAdd, canCreatePage, createPage ]
	);
	const options = useMemo(
		() => ( isBroken ? [] : getOptions( search, result.items ) ),
		[ getOptions, search, result, isBroken ]
	);

	const [ active, setActive ] = useState( 0 );
	const [ activeFor, setActiveFor ] = useState( result );
	if ( activeFor !== result ) {
		setActiveFor( result );
		if ( result.page === 1 ) {
			setActive( 0 );
		}
	}
	const activeIndex = Math.min( active, options.length - 1 );

	const [ checked, setChecked ] = useState< Map< string, MenuItem > >(
		() => new Map()
	);
	const toggle = ( { id: key, item }: Option ) =>
		setChecked( ( old ) => {
			const next = new Map( old );
			if ( ! next.delete( key ) && item ) {
				next.set( key, item );
			}
			return next;
		} );
	const addChecked = () => {
		onAdd( [ ...checked.values() ] );
		setChecked( new Map() );
		inputRef.current?.focus();
	};

	// Someone who types fast goes on before the server has answered. The order stays the same.
	const [ pending, setPending ] = useState( 0 );
	const queueRef = useRef( Promise.resolve( true ) );
	const add = useEvent( ( item: MenuItem ) => onAdd( [ item ] ) );
	const restore = useEvent( ( wanted: string ) => {
		setFailed( 'add' );
		if ( ! text ) {
			setText( wanted );
		}
	} );
	const addNext = (
		getItem: () => MenuItem | null | Promise< MenuItem | null >
	) => {
		setPending( ( old ) => old + 1 );
		queueRef.current = queueRef.current.then( async () => {
			const item = await Promise.resolve()
				.then( getItem )
				.catch( () => null );
			setPending( ( old ) => old - 1 );
			if ( item ) {
				add( item );
			} else {
				restore( search );
			}
			return !! item;
		} );
	};
	/** Closes the picker when everything is in the menu. */
	const close = async () => {
		const queue = queueRef.current;
		queueRef.current = Promise.resolve( true );
		if ( await queue ) {
			onClose();
		}
	};
	const choose = ( option: Option, isTyping: boolean ) => {
		addNext( option.create );
		if ( isTyping || ! option.item ) {
			// Ready for the next one.
			setText( '' );
		}
		inputRef.current?.focus();
		// Someone can click on more results, or type something else.
		inputRef.current?.select();
	};
	/** Adds the first result, which does not show yet. */
	const chooseFirst = () => {
		addNext( async () => {
			const found = await findItems(
				search,
				source,
				1,
				known as string[]
			);
			return getOptions( search, found.items )[ 0 ]?.create() ?? null;
		} );
		setText( '' );
	};

	const move = ( index: number ) => {
		const next = Math.max( 0, Math.min( index, options.length - 1 ) );
		setActive( next );
		document
			.getElementById( `${ id }-${ next }` )
			?.scrollIntoView( { block: 'nearest' } );
	};
	const onKeyDown = ( event: KeyboardEvent ) => {
		// An input method uses Enter.
		if ( event.nativeEvent.isComposing ) {
			return;
		}
		// The keys of the tree do nothing here.
		event.stopPropagation();
		if ( event.key === 'Escape' ) {
			void close();
			return;
		}
		if ( event.target !== inputRef.current ) {
			return;
		}
		switch ( event.key ) {
			case 'ArrowDown':
				move( activeIndex + 1 );
				break;
			case 'ArrowUp':
				move( activeIndex - 1 );
				break;
			case 'Enter':
				if ( event.shiftKey ) {
					if ( options[ activeIndex ]?.item ) {
						toggle( options[ activeIndex ] );
						move( activeIndex + 1 );
					}
				} else if ( checked.size ) {
					addChecked();
				} else if ( isBroken ) {
					void load( 1 );
				} else if ( ! isReady ) {
					chooseFirst();
				} else if ( options[ activeIndex ] ) {
					choose( options[ activeIndex ], true );
				}
				break;
			default:
				return;
		}
		event.preventDefault();
	};

	const onPaste = ( event: ClipboardEvent ) => {
		const lines = event.clipboardData
			.getData( 'text/plain' )
			.split( /\s*\n\s*/ )
			.filter( Boolean );
		const addresses = lines.flatMap( ( line ) => getAddress( line ) ?? [] );
		if ( lines.length > 1 && addresses.length === lines.length ) {
			event.preventDefault();
			onAdd( addresses.map( createLink ) );
			setText( '' );
		}
	};

	useLayoutEffect( () => {
		inputRef.current?.focus( { preventScroll: true } );
	}, [] );
	useEffect( () => {
		// It moves down with each item.
		ref.current?.scrollIntoView( { block: 'nearest' } );
	}, [ inMenu ] );

	const hasNoResults =
		isCurrent && ! isLoading && ! result.items.length && ! address;
	useEffect( () => {
		if ( isCurrent && search ) {
			speak(
				sprintf(
					/* translators: %d: Number of results. */
					_n(
						'%d result found.',
						'%d results found.',
						result.items.length
					),
					result.items.length
				)
			);
		}
	}, [ isCurrent, search, result ] );

	return (
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions -- Escape works in all of it.
		<div ref={ ref } className="admin-app__picker" onKeyDown={ onKeyDown }>
			<div className="admin-app__picker-search">
				<Icon icon={ searchIcon } />
				<input
					ref={ inputRef }
					type="text"
					role="combobox"
					aria-expanded={ ! isBroken }
					aria-autocomplete="list"
					aria-controls={ isBroken ? undefined : `${ id }-list` }
					aria-activedescendant={
						options.length ? `${ id }-${ activeIndex }` : undefined
					}
					aria-label={ __( 'Find a page or paste a link' ) }
					placeholder={ __( 'Find a page or paste a link' ) }
					autoComplete="off"
					spellCheck={ false }
					value={ text }
					onChange={ ( event ) => {
						setText( event.target.value );
						setFailed( ( old ) => ( old === 'add' ? null : old ) );
					} }
					onPaste={ onPaste }
				/>
				{ ( isLoading || pending > 0 ) && <Spinner /> }
				<WCButton
					size="small"
					icon={ closeSmall }
					label={ __( 'Close' ) }
					onClick={ close }
				/>
			</div>
			<div
				className="admin-app__picker-filter"
				role="group"
				aria-label={ __( 'Show' ) }
			>
				{ sources.map( ( { id: value, label } ) => (
					<button
						key={ value }
						type="button"
						aria-pressed={ source === value }
						// The focus stays in the search field.
						onMouseDown={ ( event ) => event.preventDefault() }
						onClick={ () => {
							setSource( source === value ? '' : value );
							inputRef.current?.focus();
						} }
					>
						{ label }
					</button>
				) ) }
			</div>
			{ isBroken ? (
				<div className="admin-app__picker-error" role="alert">
					<p>{ __( 'The search did not work.' ) }</p>
					<WCButton
						size="compact"
						variant="secondary"
						// The focus stays in the search field.
						onMouseDown={ ( event: MouseEvent ) =>
							event.preventDefault()
						}
						onClick={ () => load( 1 ) }
					>
						{ __( 'Try again' ) }
					</WCButton>
				</div>
			) : (
				<ul
					id={ `${ id }-list` }
					role="listbox"
					aria-multiselectable
					aria-label={ __( 'Results' ) }
					className={ checked.size ? 'has-checked' : undefined }
					onScroll={ ( { currentTarget: list } ) => {
						if (
							isCurrent &&
							result.hasMore &&
							! isLoading &&
							list.scrollTop + list.clientHeight >
								list.scrollHeight - 100
						) {
							void load( result.page + 1 );
						}
					} }
				>
					{ options.map( ( option, index ) => (
						// eslint-disable-next-line jsx-a11y/click-events-have-key-events -- The search field has the keys.
						<li
							key={ option.id }
							id={ `${ id }-${ index }` }
							role="option"
							aria-selected={ checked.has( option.id ) }
							className={
								index === activeIndex ? 'is-active' : undefined
							}
							onMouseMove={ () => setActive( index ) }
							// The focus stays in the search field.
							onMouseDown={ ( event ) => event.preventDefault() }
							onClick={ () => choose( option, false ) }
						>
							<Icon icon={ option.icon } />
							{ option.item && (
								// eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions -- Shift and Enter do the same.
								<span
									className="admin-app__picker-checkbox"
									title={ __( 'Select' ) }
									onClick={ ( event ) => {
										event.stopPropagation();
										toggle( option );
									} }
								>
									{ checked.has( option.id ) && (
										<Icon icon={ check } />
									) }
								</span>
							) }
							<span className="admin-app__menu-item-label">
								{ option.label }
							</span>
							{ option.status && (
								<span className="admin-app__menu-item-status">
									{ option.status }
								</span>
							) }
							<span className="admin-app__picker-kind">
								{ option.kindLabel }
							</span>
							{ option.isInMenu && (
								<Icon
									icon={ check }
									role="img"
									aria-hidden={ false }
									aria-label={ __( 'In the menu' ) }
								/>
							) }
						</li>
					) ) }
				</ul>
			) }
			{ hasNoResults && ! search && (
				<p>{ __( 'Everything is in the menu.' ) }</p>
			) }
			{ ( failed === 'add' || ( failed === 'more' && isCurrent ) ) && (
				<p role="alert">
					{ __( 'That did not work. Please try again.' ) }
				</p>
			) }
			{ checked.size > 0 && (
				<footer>
					<WCButton
						size="compact"
						variant="tertiary"
						onClick={ () => setChecked( new Map() ) }
					>
						{ __( 'Clear' ) }
					</WCButton>
					<WCButton
						size="compact"
						variant="primary"
						onClick={ addChecked }
					>
						{ sprintf(
							/* translators: %d: Number of items. */
							_n( 'Add %d item', 'Add %d items', checked.size ),
							checked.size
						) }
					</WCButton>
				</footer>
			) }
		</div>
	);
}
