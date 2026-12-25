import { Popover as WCPopover, SlotFillProvider } from '@wordpress/components';
import { createPortal, useEffect, useRef, useState } from '@wordpress/element';
import { isRTL } from '@wordpress/i18n';
import {
	// It has its own layer below, so that it works with the other components.
	// eslint-disable-next-line @wordpress/use-recommended-components
	Drawer,
	VisuallyHidden,
} from '@wordpress/ui';
import type { ComponentProps, CSSProperties, ReactNode } from 'react';

/**
 * Returns the styles that keep an element in the part of the window that the keyboard of a phone leaves free.
 * Browsers show the keyboard on top of what is `fixed`.
 */
function useRoomForKeyboard() {
	const [ style, setStyle ] = useState< CSSProperties >();
	useEffect( () => {
		const viewport = window.visualViewport;
		if ( ! viewport ) {
			return;
		}
		const update = () => {
			const { height, offsetTop: top, scale } = viewport;
			// Someone who zooms in also sees less, and can move to all of it.
			const hasKeyboard =
				scale === 1 && window.innerHeight - height > 100;
			setStyle(
				hasKeyboard ? { top, bottom: 'auto', height } : undefined
			);
		};
		update();
		viewport.addEventListener( 'resize', update );
		viewport.addEventListener( 'scroll', update );
		return () => {
			viewport.removeEventListener( 'resize', update );
			viewport.removeEventListener( 'scroll', update );
		};
	}, [] );
	return style;
}

/**
 * A drawer over a list, to edit what is in it.
 *
 * @param props
 * @param props.label      What the drawer is for. Without it, the content has the `Drawer.Title`.
 * @param props.isOpen     Whether it is open. The content has to stay until it is out of the window.
 * @param props.onClose    Called when someone wants to close it.
 * @param props.onClosed   Called when it is out of the window.
 * @param props.finalFocus Where the focus goes then, or `false` when it is somewhere else already.
 * @param props.children   The content, such as an `AdminPanel`.
 */
export function ListDrawer( {
	label,
	isOpen = true,
	onClose,
	onClosed,
	finalFocus,
	children,
}: {
	label?: string;
	isOpen?: boolean;
	onClose: () => void;
	onClosed?: () => void;
	finalFocus?: ComponentProps< typeof Drawer.Popup >[ 'finalFocus' ];
	children: ReactNode;
} ) {
	const popupRef = useRef< HTMLDivElement >( null );
	const [ layer, setLayer ] = useState< HTMLDivElement | null >( null );
	const style = useRoomForKeyboard();

	// One that is open from the start would not slide in.
	const [ isReady, setIsReady ] = useState( false );
	useEffect( () => setIsReady( true ), [] );

	return (
		<SlotFillProvider>
			{ /* The drawer is not in the page. This moves the messages above its buttons. */ }
			<div className="admin-app__drawer-place" hidden />
			<Drawer.Root
				open={ isReady && isOpen }
				swipeDirection={ isRTL() ? 'left' : 'right' }
				onOpenChangeComplete={ ( isShown ) =>
					! isShown && onClosed?.()
				}
				onOpenChange={ ( willOpen, { reason } ) => {
					if ( willOpen ) {
						return;
					}
					// The focus can be on nothing, for example after the button that had it is
					// gone. Escape is still for the popover, and not for all of the form.
					const popover =
						reason === 'escape-key' &&
						layer?.querySelector( '.components-popover' );
					if ( popover ) {
						popover.dispatchEvent(
							new window.KeyboardEvent( 'keydown', {
								key: 'Escape',
								code: 'Escape',
								bubbles: true,
							} )
						);
					} else {
						onClose();
					}
				} }
			>
				<Drawer.Popup
					ref={ popupRef }
					style={ style }
					size="large"
					finalFocus={ finalFocus }
					// The first field, and not the buttons before it. On a phone, the keyboard would cover the others.
					initialFocus={ () =>
						window.matchMedia( '(pointer: coarse)' ).matches
							? popupRef.current
							: ( popupRef.current?.querySelector< HTMLElement >(
									'form :is(input, textarea, select, button)'
								) ?? true )
					}
					portal={
						// Outside of the layer for overlays, which would cover the
						// media library and the dialogs that open from the form.
						<Drawer.Portal
							ref={ setLayer }
							container={ document.body }
							className="admin-app admin-app__drawer"
						/>
					}
				>
					{ label && (
						<VisuallyHidden render={ <Drawer.Title /> }>
							{ label }
						</VisuallyHidden>
					) }
					{ children }
					{ layer &&
						// Outside of the popup, which would clip popovers. The
						// attribute keeps Base UI from hiding them from screen
						// readers, like everything else that is behind the drawer.
						createPortal(
							<div data-base-ui-portal="">
								<WCPopover.Slot />
							</div>,
							layer
						) }
				</Drawer.Popup>
			</Drawer.Root>
		</SlotFillProvider>
	);
}
