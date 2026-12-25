import { useEvent } from '@wordpress/compose';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	canLeave,
	inOrder,
	loadBundle,
	replaceAddress,
	RequestError,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { focusRow } from '@wordpress/routes-admin-app/list';
import { getQuickEdit } from './functions';
import type { QuickEditContext } from './quick-edit-context';
import type { Item, QuickEditData, Screen } from './types';

interface QuickEditForm {
	key: number;
	data: QuickEditData;
	isOpen: boolean;
	/** Whether it has a step of its own in the history, so that closing it goes back. */
	hasStep: boolean;
}

/** Marks a step in the history. */
const STEP = { isQuickEdit: true };

const getStep = () => !! window.history.state?.isQuickEdit;

/**
 * Returns an address of the list with a post in it, or without one.
 *
 * @param id  The ID of the post.
 * @param url The address.
 */
function getAddress( id?: number, url = window.location.href ) {
	const address = new URL( url );
	address.hash = '';
	address.searchParams.delete( 'edit' );
	if ( id ) {
		address.searchParams.set( 'edit', String( id ) );
	}
	return address.href;
}

/** Returns the ID of the post in the address. */
const getOpenId = () =>
	Number( new URLSearchParams( window.location.search ).get( 'edit' ) ) ||
	undefined;

/**
 * Keeps the forms of quick edit and bulk edit. One can be open. Others wait until the server has their changes,
 * because they come back when it refuses them.
 *
 * The address has the open post in `edit`. The drawer is a step in the history, so that going back closes it. For
 * several posts, that step has the address of the list.
 *
 * @param options
 * @param options.screen      The data of the screen.
 * @param options.items       The posts in the list.
 * @param options.showMessage Shows a message.
 * @param options.save        Saves the changes.
 */
export function useQuickEdit( {
	screen,
	items,
	showMessage,
	save,
}: {
	screen: Screen;
	items: Item[];
	showMessage: AdminScreenState[ 'showMessage' ];
	save: QuickEditContext[ 'save' ];
} ) {
	const { postType, hasForm } = screen;
	const [ forms, setForms ] = useState< QuickEditForm[] >( [] );
	const [ isLoading, setIsLoading ] = useState( false );
	const openForm = forms.findLast( ( { isOpen } ) => isOpen );

	const lastKeyRef = useRef( 0 );
	const hasChangesRef = useRef( false );
	const onStepBackRef = useRef< ( () => void ) | null >( null );
	/** The address before someone goes back. */
	const addressRef = useRef( '' );
	useEffect( () => {
		addressRef.current = window.location.href;
	} );
	useEffect(
		() => () => {
			// What still loads is for a list that is gone.
			lastKeyRef.current = -1;
		},
		[]
	);

	const setAddress = ( url: string ) => {
		replaceAddress( url );
		addressRef.current = window.location.href;
	};
	/**
	 * Gives a form its address.
	 *
	 * @param ids The posts.
	 */
	const addStep = ( ids: number[] ) => {
		const url = getAddress( ids.length === 1 ? ids[ 0 ] : undefined );
		window.history.pushState( STEP, '', url );
		setAddress( url );
	};
	const leaveStep = ( { hasStep }: QuickEditForm ) =>
		new Promise< void >( ( resolve ) => {
			const stay = () => {
				onStepBackRef.current = null;
				setAddress( getAddress() );
				resolve();
			};
			if ( ! hasStep || ! getStep() ) {
				stay();
				return;
			}
			// A frame can have steps after this one, such as the login that opens over the page. Then only
			// the frame goes back, and nothing says so.
			const timer = window.setTimeout( stay, 500 );
			onStepBackRef.current = () => {
				window.clearTimeout( timer );
				// After the event, because React does not show an optimistic change that starts in a `popstate`
				// before something else changes.
				window.setTimeout( resolve );
			};
			window.history.back();
		} );

	const update = ( key: number, changes: Partial< QuickEditForm > ) =>
		setForms( ( old ) =>
			old.map( ( form ) =>
				form.key === key ? { ...form, ...changes } : form
			)
		);
	const hide = ( { key }: QuickEditForm ) => {
		hasChangesRef.current = false;
		update( key, { isOpen: false } );
	};
	const canClose = () => ! hasChangesRef.current || canLeave();

	const open = async ( ids: number[], isFromAddress = false ) => {
		const key = ++lastKeyRef.current;
		setIsLoading( true );
		try {
			const [ data ] = await Promise.all( [
				// After the changes that the list already shows.
				inOrder( () => getQuickEdit( postType, ids ) ),
				loadBundle( 'quick-edit' ),
			] );
			if ( data.needsControls ) {
				await loadBundle( 'post-form' );
			}
			if (
				key !== lastKeyRef.current ||
				( isFromAddress && getOpenId() !== ids[ 0 ] )
			) {
				return;
			}
			if ( ! isFromAddress ) {
				addStep( ids );
			}
			setForms( ( old ) => [
				...old,
				{ key, data, isOpen: true, hasStep: getStep() },
			] );
		} catch ( error ) {
			if ( key !== lastKeyRef.current ) {
				return;
			}
			// eslint-disable-next-line no-console
			console.error( error );
			showMessage(
				error instanceof RequestError
					? error.message
					: __(
							'The form could not be opened. Reload the page and try again.'
						)
			);
			if ( isFromAddress ) {
				setAddress( getAddress() );
			}
		} finally {
			if ( key === lastKeyRef.current ) {
				setIsLoading( false );
			}
		}
	};

	const onPopState = useEvent( ( event: PopStateEvent ) => {
		if ( getAddress( undefined, addressRef.current ) !== getAddress() ) {
			return;
		}
		// The list stays as it is, also when a step back comes late.
		event.stopImmediatePropagation();
		setAddress( window.location.href );
		if ( onStepBackRef.current ) {
			onStepBackRef.current();
			onStepBackRef.current = null;
			return;
		}
		if ( openForm ) {
			if ( ! canClose() ) {
				addStep( openForm.data.ids );
				update( openForm.key, { hasStep: true } );
				return;
			}
			hide( openForm );
		}
		const id = getOpenId();
		if ( id ) {
			void open( [ id ], true );
		}
	} );
	useEffect( () => {
		if ( hasForm ) {
			// The address is for the form next to the list then.
			return;
		}
		// Before the one of the app, which would open the list again.
		window.addEventListener( 'popstate', onPopState, true );
		return () => window.removeEventListener( 'popstate', onPopState, true );
	}, [ hasForm, onPopState ] );

	const onNewScreen = useEvent( () => {
		const id = getOpenId();
		if ( openForm ) {
			// The answer to another change can have the address from before.
			const { ids } = openForm.data;
			if ( openForm.hasStep ) {
				window.history.replaceState( STEP, '' );
			}
			setAddress( getAddress( ids.length === 1 ? ids[ 0 ] : undefined ) );
		} else if ( id && ! hasForm ) {
			void open( [ id ], true );
		}
	} );
	useEffect( () => onNewScreen(), [ screen, onNewScreen ] );

	return {
		isLoading,
		open: ( ids: number[] ) => void open( ids ),
		forms: forms.map( ( form ) => {
			const { key, data, isOpen } = form;
			const context: QuickEditContext = {
				isOpen,
				save,
				onClose: () => {
					if ( isOpen && canClose() ) {
						hide( form );
						void leaveStep( form );
					}
				},
				onSubmit: () => {
					hide( form );
					return leaveStep( form );
				},
				onRefused: () => {
					addStep( data.ids );
					update( key, { isOpen: true, hasStep: true } );
				},
				onEnd: () =>
					setForms( ( old ) =>
						old.filter( ( other ) => other.key !== key )
					),
				onChange: ( hasChanges ) => {
					hasChangesRef.current = hasChanges;
				},
				focusPost: () =>
					focusRow(
						Math.max(
							0,
							items.findIndex(
								( { id } ) => id === data.ids[ 0 ]
							)
						)
					),
			};
			return { key, data, context };
		} ),
	};
}
