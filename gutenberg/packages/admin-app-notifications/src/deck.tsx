import {
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	check,
	chevronDown,
	chevronLeft,
	Icon,
	scheduled,
} from '@wordpress/icons';
import { Card, forgetDraft, Mark, Time } from './card';
import {
	getItems,
	getPosition,
	getTotal,
	useStore,
	type State,
	type Store,
} from './store';

const EASE = 'cubic-bezier(0.32, 0.72, 0, 1)';

/** From this number on, the list alone is too long to find something. */
const MIN_FOR_FILTERS = 6;

// Not with the keyboard, whose clicks have no `detail`, and not when people prefer less motion.
const canMove = ( event: { detail?: unknown } ) =>
	event.detail !== 0 &&
	! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

function Filters( { state, store }: { state: State; store: Store } ) {
	const all = getTotal( state, 'all' );
	const broken = getTotal( state, 'broken' );
	const kinds = state.kinds.filter(
		( { isBroken, count } ) => ! isBroken && count > 1 && count < all
	);
	const options = [
		{ name: 'all', label: __( 'All' ), count: all },
		...( broken && broken < all
			? [ { name: 'broken', label: __( 'Problems' ), count: broken } ]
			: [] ),
		...kinds.map( ( { name, plural, count } ) => ( {
			name,
			label: plural,
			count,
		} ) ),
	];
	if ( all < MIN_FOR_FILTERS || options.length < 2 ) {
		return null;
	}
	return (
		<div
			className="wp-admin-notifications__filters"
			role="group"
			aria-label={ __( 'Kind' ) }
		>
			{ options.map( ( { name, label, count } ) => (
				<button
					key={ name }
					type="button"
					aria-pressed={ state.filter === name }
					onClick={ () => store.setFilter( name ) }
				>
					{ label } <span>{ count.toLocaleString() }</span>
				</button>
			) ) }
		</div>
	);
}

function Later( {
	state,
	store,
	onShow,
}: {
	state: State;
	store: Store;
	/** Runs before the button is gone. */
	onShow: () => void;
} ) {
	return state.later ? (
		<p className="wp-admin-notifications__later">
			<Icon icon={ scheduled } />
			<span>
				{ sprintf(
					/* translators: %d: Number of notifications. */
					_n(
						'%d comes back tomorrow',
						'%d come back tomorrow',
						state.later
					),
					state.later
				) }
			</span>
			<button
				type="button"
				className="wp-admin-notifications__link"
				onClick={ () => {
					onShow();
					void store.showLater();
				} }
			>
				{ __( 'Show now' ) }
			</button>
		</p>
	) : null;
}

/** All titles, in the same box. */
function Titles( {
	state,
	store,
	onSelect,
	onShowLater,
}: {
	state: State;
	store: Store;
	onShowLater: () => void;
	onSelect: ( index: number ) => void;
} ) {
	const ref = useRef< HTMLDivElement >( null );
	useEffect( () => {
		const row =
			ref.current?.querySelector< HTMLElement >( '[aria-current]' );
		row?.scrollIntoView( { block: 'nearest' } );
		row?.focus( { preventScroll: true } );
	}, [] );
	return (
		<div
			ref={ ref }
			className="wp-admin-notifications__scroll"
			onScroll={ ( { currentTarget: element } ) => {
				if (
					element.scrollHeight -
						element.scrollTop -
						element.clientHeight <
					400
				) {
					store.loadMore();
				}
			} }
		>
			<ul className="wp-admin-notifications__titles">
				{ getItems( state ).map( ( item, index ) => (
					<li key={ item.id }>
						<button
							type="button"
							aria-current={ index === state.index || undefined }
							onClick={ () => onSelect( index ) }
						>
							<Mark
								item={ item }
								kind={ state.kinds.find(
									( { name } ) => name === item.kind
								) }
								isSmall
							/>
							<span dir="auto">{ item.title }</span>
							<Time date={ item.date } />
						</button>
					</li>
				) ) }
			</ul>
			<Later state={ state } store={ store } onShow={ onShowLater } />
		</div>
	);
}

/**
 * What waits for the user, one at a time. The buttons never change their place.
 *
 * @param props
 * @param props.store  The notifications.
 * @param props.tray   The box.
 * @param props.number How many there were before the server said more.
 */
export function Deck( {
	store,
	tray,
	number,
}: {
	store: Store;
	tray: HTMLElement;
	number: number;
} ) {
	const state = useStore( store );
	const items = getItems( state );
	const item = items[ state.index ];
	const total = Math.max( getTotal( state ), items.length );
	const [ wantsList, setIsList ] = useState( false );
	const isList = wantsList && items.length > 1;
	const cardRef = useRef< HTMLDivElement >( null );
	/** Whether a card moves. A second click on the same place would be for one that nobody has seen. */
	const isMovingRef = useRef( false );
	const comesInRef = useRef( false );
	const isLoaded = !! state.lists[ state.filter ];

	const focusBox = () => tray.focus( { preventScroll: true } );
	const getContent = () =>
		cardRef.current?.querySelector( '.wp-admin-notifications__scroll' );

	useLayoutEffect( () => {
		tray.classList.toggle( 'has-more', total > 1 );
		tray.classList.toggle( 'has-many', total > 2 );
	}, [ tray, total ] );

	// The next card comes when the last one is gone.
	useLayoutEffect( () => {
		if ( ! comesInRef.current ) {
			return;
		}
		comesInRef.current = false;
		getContent()?.animate(
			[
				{ opacity: 0, transform: 'translateY(8px) scale(0.98)' },
				{ opacity: 1, transform: 'none' },
			],
			{ duration: 200, easing: EASE }
		);
	}, [ item?.id ] );

	const go = ( step: number ) => {
		const index = state.index + step;
		if ( index >= 0 && index < items.length ) {
			store.select( index );
		}
	};

	// Takes the card away, and then does what the user chose.
	const leave = async ( event: { detail?: unknown }, then: () => void ) => {
		if ( isMovingRef.current ) {
			return;
		}
		isMovingRef.current = true;
		if ( canMove( event ) ) {
			await getContent()
				?.animate(
					[
						{ opacity: 1, transform: 'none' },
						{
							opacity: 0,
							transform: `translateX(${
								document.dir === 'rtl' ? -32 : 32
							}px) rotate(1.5deg)`,
						},
					],
					{ duration: 150, easing: 'ease-out', fill: 'forwards' }
				)
				.finished.catch( () => {} );
			comesInRef.current = true;
		}
		then();
		focusBox();
		window.setTimeout( () => ( isMovingRef.current = false ), 200 );
	};

	const actionsRef = useRef( { go, isList, items } );
	useEffect( () => {
		actionsRef.current = { go, isList, items };
	} );

	// On the box, because it has the focus itself after an action.
	useEffect( () => {
		const onKeyDown = ( event: KeyboardEvent ) => {
			const target = event.target as HTMLElement;
			if (
				event.defaultPrevented ||
				tray.classList.contains( 'is-plugins' ) ||
				event.metaKey ||
				event.ctrlKey ||
				event.altKey ||
				target.matches( 'input, textarea, select' )
			) {
				return;
			}
			const { current } = actionsRef;
			const forward = document.dir === 'rtl' ? -1 : 1;
			const step = {
				ArrowDown: 1,
				j: 1,
				ArrowUp: -1,
				k: -1,
				// The buttons in the header point to the sides.
				...( ! current.isList && {
					ArrowRight: forward,
					ArrowLeft: -forward,
				} ),
			}[ event.key ];
			if ( event.key === 'Escape' && current.isList ) {
				event.preventDefault();
				setIsList( false );
				focusBox();
			} else if ( event.key === 'l' && current.items.length > 1 ) {
				event.preventDefault();
				setIsList( ! current.isList );
				focusBox();
			} else if ( step && current.isList ) {
				event.preventDefault();
				const rows = Array.from(
					tray.querySelectorAll< HTMLElement >(
						'.wp-admin-notifications__titles button'
					)
				);
				const from = rows.indexOf(
					tray.ownerDocument.activeElement as HTMLElement
				);
				rows[
					Math.max( 0, Math.min( rows.length - 1, from + step ) )
				]?.focus();
			} else if ( step ) {
				event.preventDefault();
				current.go( step );
				focusBox();
			} else if (
				event.key === 'Enter' &&
				! event.repeat &&
				! current.isList &&
				! target.closest( 'button, a' )
			) {
				event.preventDefault();
				tray.querySelector< HTMLElement >(
					'.wp-admin-notifications__actions .is-primary'
				)?.click();
			}
		};
		const onOpen = () => setIsList( false );
		tray.addEventListener( 'keydown', onKeyDown );
		tray.addEventListener( 'wp-notifications-open', onOpen );
		return () => {
			tray.removeEventListener( 'keydown', onKeyDown );
			tray.removeEventListener( 'wp-notifications-open', onOpen );
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Only the box is from outside.
	}, [ tray ] );

	const problem = item && state.problems[ item.id ];
	const position = getPosition( state );
	return (
		<>
			<div className="wp-admin-notifications__header">
				<h2>{ __( 'Notifications' ) }</h2>
				{ items.length > 1 && (
					<>
						<button
							type="button"
							className="wp-admin-notifications__position"
							aria-expanded={ isList }
							title={
								isList ? undefined : __( 'Show all titles (L)' )
							}
							onClick={ () => {
								setIsList( ! isList );
								if ( isList ) {
									focusBox();
								}
							} }
						>
							{ position }
							<Icon icon={ chevronDown } />
						</button>
						{ [ -1, 1 ].map( ( step ) => {
							const isLast =
								isList || ! items[ state.index + step ];
							return (
								<button
									key={ step }
									type="button"
									className={ `wp-admin-notifications__arrow${
										step > 0 ? ' is-next' : ''
									}` }
									aria-label={
										step > 0
											? __( 'Next' )
											: __( 'Previous' )
									}
									aria-disabled={ isLast || undefined }
									onClick={ () => ! isLast && go( step ) }
								>
									<Icon icon={ chevronLeft } />
								</button>
							);
						} ) }
					</>
				) }
			</div>
			<Filters state={ state } store={ store } />
			{ isList && (
				<Titles
					state={ state }
					store={ store }
					onShowLater={ focusBox }
					onSelect={ ( index ) => {
						store.select( index );
						setIsList( false );
						focusBox();
					} }
				/>
			) }
			{ ! isList && item && (
				<div ref={ cardRef } className="wp-admin-notifications__place">
					<Card
						key={ item.id }
						item={ item }
						kind={ state.kinds.find(
							( { name } ) => name === item.kind
						) }
						busy={ state.busy[ item.id ] }
						problem={ problem }
						onAction={ ( action, text, event ) => {
							const run = () => {
								void store
									.run( item, action, text )
									.then( ( isDone ) => {
										if ( isDone ) {
											forgetDraft( item );
										}
									} );
							};
							if ( action.undo || ! action.requests ) {
								void leave( event as any, run );
							} else {
								run();
								focusBox();
							}
						} }
						onLater={ ( event ) =>
							void leave( event as any, () =>
								store.postponeItem( item )
							)
						}
					/>
				</div>
			) }
			{ ! item && isLoaded && (
				<div className="wp-admin-notifications__nothing">
					<div>
						<Icon icon={ check } />
						<strong>{ __( 'Nothing waits for you' ) }</strong>
						<p>
							{ __(
								'When something breaks, or someone needs an answer from you, it is here.'
							) }
						</p>
					</div>
					<Later
						state={ state }
						store={ store }
						onShow={ focusBox }
					/>
				</div>
			) }
			{ ! item && ! isLoaded && ! state.error && (
				// `admin-notifications.js` shows the same before this script is here.
				<div
					className={ `wp-admin-notifications__wait${
						! state.kinds.length && number >= MIN_FOR_FILTERS
							? ' has-filters'
							: ''
					}` }
					aria-hidden
				>
					<i />
					<b />
					<b />
					<b />
				</div>
			) }
			{ ! item && ! isLoaded && state.error && (
				<div className="wp-admin-notifications__nothing">
					<div>
						<strong>
							{ __( 'Your notifications could not be loaded' ) }
						</strong>
						<p>{ state.error }</p>
						<button
							type="button"
							className="wp-admin-notifications__button"
							onClick={ () => {
								focusBox();
								void store.refresh();
							} }
						>
							{ __( 'Try again' ) }
						</button>
					</div>
				</div>
			) }
			<div className="screen-reader-text" aria-live="polite">
				{ item &&
					! isList &&
					[
						items.length > 1 && position,
						item.longTitle,
						problem?.reason,
					]
						.filter( Boolean )
						.join( '. ' ) }
				{ ! item && isLoaded && __( 'Nothing waits for you' ) }
			</div>
		</>
	);
}
