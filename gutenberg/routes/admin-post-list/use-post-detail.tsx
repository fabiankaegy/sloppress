import {
	startTransition,
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	canLeave,
	replaceAddress,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { getListUrl } from './list-view';
import type {
	Item,
	ListSearch,
	PostDetail,
	Screen,
	ServerFunctions,
} from './types';

/** How long the pointer is on an item before its form loads. */
const INTENT_DELAY = 80;

/** How long the arrow keys rest on an item before its form loads. */
const MOVE_DELAY = 150;

/** How long a form that loaded ahead is good for. */
const FRESH_TIME = 30000;

/** An item, or a new one that nobody has saved. */
type Selected = number | 'new' | null;

interface Shown extends PostDetail {
	/** Another one makes a new form, without what someone changed in it. */
	key: number;
	isNew?: boolean;
}

/**
 * Keeps which post is open in a form next to the list, or in a drawer over it, and loads its
 * form. The address of the list has the ID of the post in `edit`.
 *
 * The form from before stays until the next one is there.
 *
 * @param options
 * @param options.screen          The data of the screen.
 * @param options.items           The posts in the list.
 * @param options.serverDetail    The form that the server rendered with the list.
 * @param options.view            The name of what the list shows. The first post is open in another one.
 * @param options.serverFunctions The server functions.
 * @param options.admin           What `useAdminScreen()` returned.
 */
export function usePostDetail( {
	screen,
	items,
	serverDetail,
	view,
	serverFunctions,
	admin,
}: {
	screen: Screen;
	items: Item[];
	serverDetail: PostDetail | null;
	view: string;
	serverFunctions: Pick< ServerFunctions, 'openPost' | 'createPost' >;
	admin: Pick< AdminScreenState, 'showMessage' | 'isNavigating' >;
} ) {
	const { postType, nonce, search } = screen;
	const { showMessage, isNavigating } = admin;
	const [ selected, setSelected ] = useState< Selected >(
		serverDetail?.id ?? null
	);
	const [ shown, setShown ] = useState< Shown | null >(
		serverDetail && { ...serverDetail, key: 0 }
	);
	/** Whether someone chose the post. The address has it then. */
	const [ isChosen, setIsChosen ] = useState(
		!! serverDetail && String( serverDetail.id ) === search.edit
	);
	const [ isOpen, setIsOpen ] = useState( isChosen );

	const [ last, setLast ] = useState( { serverDetail, view } );
	if ( last.serverDetail !== serverDetail || last.view !== view ) {
		setLast( { serverDetail, view } );
		if ( serverDetail && serverDetail.id === shown?.id ) {
			setShown( { ...shown, ...serverDetail } );
		} else if (
			// The server had no form for the post, for example because it is in the trash.
			( shown && search.edit === String( shown.id ) ) ||
			( search.edit !== 'new' && ( ! isChosen || last.view !== view ) )
		) {
			setShown(
				serverDetail && {
					...serverDetail,
					key: ( shown?.key ?? 0 ) + 1,
				}
			);
			setSelected( serverDetail?.id ?? null );
			setIsChosen( false );
			setIsOpen( false );
		}
	}

	const hasUnsavedRef = useRef( false );
	/** A list with other posts keeps the form, so there is nothing to ask then. */
	const isStayingRef = useRef( false );
	const savingRef = useRef< Promise< boolean > | null >( null );
	const loadTimeoutRef =
		useRef< ReturnType< typeof setTimeout > >( undefined );
	const intentTimeoutRef =
		useRef< ReturnType< typeof setTimeout > >( undefined );
	const selectedRef = useRef< Selected >( selected );
	const requestsRef = useRef(
		new Map<
			number,
			{ time: number; request: Promise< PostDetail | null > }
		>()
	);

	useEffect( () => {
		selectedRef.current = selected;
	}, [ selected ] );

	// What loaded ahead can be old after a change.
	useEffect( () => requestsRef.current.clear(), [ items ] );

	useEffect( () => {
		if ( ! isNavigating ) {
			isStayingRef.current = false;
		}
	}, [ isNavigating ] );

	useEffect( () => {
		const onClick = () => {
			isStayingRef.current = false;
		};
		// Before the form asks.
		const onLeave = ( event: Event ) => {
			if ( ! event.isTrusted && isStayingRef.current ) {
				event.stopImmediatePropagation();
			}
		};
		window.addEventListener( 'click', onClick, true );
		window.addEventListener( 'beforeunload', onLeave, true );
		return () => {
			clearTimeout( loadTimeoutRef.current );
			clearTimeout( intentTimeoutRef.current );
			window.removeEventListener( 'click', onClick, true );
			window.removeEventListener( 'beforeunload', onLeave, true );
		};
	}, [] );

	const request = useCallback(
		( id: number ) => {
			const known = requestsRef.current.get( id );
			if ( known && Date.now() - known.time < FRESH_TIME ) {
				return known.request;
			}
			const promise = serverFunctions.openPost( postType, nonce, id );
			requestsRef.current.set( id, {
				time: Date.now(),
				request: promise,
			} );
			promise.catch( () => requestsRef.current.delete( id ) );
			return promise;
		},
		[ postType, nonce, serverFunctions ]
	);

	const getUrl = useCallback(
		( edit: Selected, changes: ListSearch = {} ) =>
			getListUrl( {
				...search,
				...changes,
				edit: edit ? String( edit ) : undefined,
			} ),
		[ search ]
	);

	/** Closes the form. Next to a list, it only covers the list when there is no room for both. */
	const close = () => {
		replaceAddress( getUrl( null ) );
		setIsOpen( false );
	};

	/** Opens a post. Returns whether that is possible. */
	const select = ( id: number | 'new', delay = 0 ): boolean => {
		const isSame = id === selectedRef.current;
		if ( ! isSame && hasUnsavedRef.current ) {
			if ( ! canLeave() ) {
				return false;
			}
			hasUnsavedRef.current = false;
			setShown( ( old ) => old && { ...old, key: old.key + 1 } );
		}
		clearTimeout( loadTimeoutRef.current );
		replaceAddress( getUrl( id ) );
		setIsChosen( true );
		setIsOpen( true );
		if ( isSame ) {
			return true;
		}
		const previous = shown?.isNew ? 'new' : ( shown?.id ?? null );
		const saving = savingRef.current;
		selectedRef.current = id;
		setSelected( id );

		const load = async () => {
			let detail: PostDetail | null = null;
			try {
				detail = await ( id === 'new'
					? serverFunctions.createPost( postType, nonce )
					: request( id ) );
				if ( ! detail ) {
					showMessage( __( 'This can not be edited.' ) );
				}
			} catch ( error ) {
				// eslint-disable-next-line no-console
				console.error( error );
				showMessage(
					__(
						'The form could not be opened. Reload the page and try again.'
					)
				);
			}
			// When the server refuses the last form, it has to stay, with what is in it.
			const isSaved =
				( await saving ) !== false &&
				( await savingRef.current ) !== false;
			if ( selectedRef.current !== id ) {
				return;
			}
			// Someone can also have changed the last form while this one loaded.
			if ( ! isSaved || hasUnsavedRef.current ) {
				selectedRef.current = previous;
				setSelected( previous );
				replaceAddress( getUrl( previous ) );
				return;
			}
			startTransition( () =>
				setShown(
					( old ) =>
						detail && {
							...detail,
							key: ( old?.key ?? 0 ) + 1,
							isNew: id === 'new',
						}
				)
			);
			if ( ! detail ) {
				close();
			}
		};
		loadTimeoutRef.current = setTimeout( () => void load(), delay );
		return true;
	};

	/** Closes the form, and forgets the post. */
	const clear = () => {
		clearTimeout( loadTimeoutRef.current );
		selectedRef.current = null;
		setSelected( null );
		setShown( null );
		setIsChosen( false );
		close();
	};

	// The address can have another post than the server, after going back in the history.
	const selectFromAddressRef = useRef( select );
	useEffect( () => {
		selectFromAddressRef.current = select;
	} );
	useEffect( () => {
		const edit = new URLSearchParams( window.location.search ).get(
			'edit'
		);
		if (
			! screen.hasForm ||
			! edit ||
			edit === String( selectedRef.current )
		) {
			return;
		}
		if ( edit === 'new' ) {
			selectFromAddressRef.current( 'new' );
		} else if ( edit === search.edit || ! Number( edit ) ) {
			// The server has no form for it.
			replaceAddress( getUrl( null ) );
		} else {
			selectFromAddressRef.current( Number( edit ) );
		}
	}, [ screen, search, getUrl ] );

	const isLoading =
		selected !== null &&
		( selected === 'new' ? ! shown?.isNew : selected !== shown?.id );

	return {
		selected,
		shown,
		isOpen,
		isLoading,
		getUrl,
		select: ( id: number ) => select( id ),
		/** Selects an item for the arrow keys, which may go on to the next one. */
		moveTo: ( id: number ) => select( id, MOVE_DELAY ),
		create: () => select( 'new' ),
		/** Loads the form of a post that someone may open soon. */
		prepare: ( id?: number ) => {
			clearTimeout( intentTimeoutRef.current );
			if ( id && id !== selectedRef.current ) {
				intentTimeoutRef.current = setTimeout(
					() => void request( id ).catch( () => {} ),
					INTENT_DELAY
				);
			}
		},
		/** Shows the list again, when there is no room for both. */
		back: close,
		/** Closes the drawer. Returns whether that is possible. */
		close: () => {
			if ( hasUnsavedRef.current && ! canLeave() ) {
				return false;
			}
			clear();
			return true;
		},
		/** Whether someone can go on without losing changes. */
		canClose: () => ! hasUnsavedRef.current || canLeave(),
		clear,
		/** Keeps the post open while the list shows others, and returns the address for that. */
		stay: ( changes: ListSearch ) => {
			isStayingRef.current = true;
			return getUrl( isOpen ? selected : null, changes );
		},
		/** For the form of the post. */
		form: useMemo(
			() => ( {
				onUnsaved: ( hasChanges: boolean ) => {
					hasUnsavedRef.current = hasChanges;
				},
				onRequest: ( isSaved: Promise< boolean > ) => {
					savingRef.current = isSaved;
					void isSaved.then( () => {
						if ( savingRef.current === isSaved ) {
							savingRef.current = null;
						}
					} );
				},
			} ),
			[]
		),
		/** Keeps the address when someone starts to work in the form that the list opened with. */
		onEdit: () => {
			if ( ! isOpen && shown && shown.id === selectedRef.current ) {
				replaceAddress( getUrl( shown.id ) );
				setIsChosen( true );
				setIsOpen( true );
			}
		},
		/** Makes a new post one of the list, after its first save. */
		onCreated: ( id: number ) => {
			setShown( ( old ) =>
				old?.id === id ? { ...old, isNew: false } : old
			);
			if ( selectedRef.current === 'new' ) {
				selectedRef.current = id;
				setSelected( id );
				replaceAddress( getUrl( id ) );
			}
		},
	};
}
