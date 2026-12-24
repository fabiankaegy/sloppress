import { useEffect, useLayoutEffect, useRef } from '@wordpress/element';
import type { RefObject } from 'react';

type Reason = 'hover' | 'focus' | 'hidden';

/**
 * Runs a callback after a while, but not while someone reads the snackbars or can not see them: with
 * the pointer or the focus on one of them, or in another tab. After that, it goes on with the time that was left.
 *
 * @param ref       The element of all snackbars, or of the only one.
 * @param timeout   How long it takes, in milliseconds. Without it, there is no timer.
 * @param onTimeout The callback.
 */
export function useDismissTimer(
	ref: RefObject< HTMLElement | null >,
	timeout: number | undefined,
	onTimeout: () => void
) {
	const onTimeoutRef = useRef( onTimeout );
	const checkFocusRef = useRef< () => void >( undefined );
	useLayoutEffect( () => {
		onTimeoutRef.current = onTimeout;
	} );

	useEffect( () => {
		const element = ref.current;
		if ( timeout === undefined || ! element ) {
			return;
		}
		const { ownerDocument } = element;
		const reasons = new Set< Reason >();
		let timeLeft = timeout;
		let startTime = 0;
		let handle: ReturnType< typeof setTimeout > | undefined;

		const setReason = ( reason: Reason, isActive: boolean ) => {
			if ( isActive ) {
				reasons.add( reason );
			} else {
				reasons.delete( reason );
			}
			if ( reasons.size && handle ) {
				clearTimeout( handle );
				handle = undefined;
				timeLeft -= Date.now() - startTime;
			} else if ( ! reasons.size && ! handle ) {
				startTime = Date.now();
				handle = setTimeout( () => onTimeoutRef.current(), timeLeft );
			}
		};
		// The list itself has the focus after someone dismisses a snackbar.
		const checkFocus = () => {
			const { activeElement } = ownerDocument;
			setReason(
				'focus',
				activeElement !== element && element.contains( activeElement )
			);
		};
		// Not when it enters, because a snackbar can show up below a pointer that rests.
		const onMove = ( { pointerType }: PointerEvent ) =>
			setReason( 'hover', pointerType !== 'touch' );
		const onLeave = () => setReason( 'hover', false );
		const onFocusOut = () => setTimeout( checkFocus );
		const onVisibility = () => setReason( 'hidden', ownerDocument.hidden );

		checkFocusRef.current = checkFocus;
		element.addEventListener( 'pointermove', onMove );
		element.addEventListener( 'pointerleave', onLeave );
		element.addEventListener( 'focusin', checkFocus );
		element.addEventListener( 'focusout', onFocusOut );
		ownerDocument.addEventListener( 'visibilitychange', onVisibility );
		onVisibility();

		return () => {
			clearTimeout( handle );
			checkFocusRef.current = undefined;
			element.removeEventListener( 'pointermove', onMove );
			element.removeEventListener( 'pointerleave', onLeave );
			element.removeEventListener( 'focusin', checkFocus );
			element.removeEventListener( 'focusout', onFocusOut );
			ownerDocument.removeEventListener(
				'visibilitychange',
				onVisibility
			);
		};
	}, [ ref, timeout ] );

	// Browsers do not say that the focus left when the snackbar with it is gone.
	useEffect( () => checkFocusRef.current?.() );
}
