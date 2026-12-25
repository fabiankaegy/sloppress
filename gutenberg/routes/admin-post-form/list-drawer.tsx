import { Popover as WCPopover, SlotFillProvider } from '@wordpress/components';
import { createPortal, useRef, useState } from '@wordpress/element';
import { isRTL } from '@wordpress/i18n';
import {
	// It has its own layer below, so that it works with the other components.
	// eslint-disable-next-line @wordpress/use-recommended-components
	Drawer,
	VisuallyHidden,
} from '@wordpress/ui';
import type { ReactNode } from 'react';

/**
 * A drawer over a list, to edit what is in it.
 *
 * @param props
 * @param props.label    What the drawer is for.
 * @param props.onClose  Called when someone wants to close it.
 * @param props.children The content, usually an `AdminPanel`.
 */
export function ListDrawer( {
	label,
	onClose,
	children,
}: {
	label: string;
	onClose: () => void;
	children: ReactNode;
} ) {
	const popupRef = useRef< HTMLDivElement >( null );
	const [ layer, setLayer ] = useState< HTMLDivElement | null >( null );

	return (
		<SlotFillProvider>
			{ /* The drawer is not in the page. This moves the messages above its buttons. */ }
			<div className="admin-app__drawer-place" hidden />
			<Drawer.Root
				open
				swipeDirection={ isRTL() ? 'left' : 'right' }
				onOpenChange={ ( isOpen, { reason } ) => {
					if ( isOpen ) {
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
					size="large"
					// The first field, and not the buttons before it.
					initialFocus={ () =>
						popupRef.current?.querySelector< HTMLElement >(
							'form :is(input, textarea, select, button)'
						) ?? true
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
					<VisuallyHidden render={ <Drawer.Title /> }>
						{ label }
					</VisuallyHidden>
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
