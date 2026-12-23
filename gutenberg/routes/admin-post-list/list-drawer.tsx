import {
	Button as WCButton,
	__experimentalConfirmDialog as ConfirmDialog,
	Popover as WCPopover,
} from '@wordpress/components';
import { useEvent } from '@wordpress/compose';
import { createPortal, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { fullscreen } from '@wordpress/icons';
import { SnackbarNotices } from '@wordpress/notices';
import {
	// It has its own layer below, so that it works with the other components.
	// eslint-disable-next-line @wordpress/use-recommended-components
	Drawer,
} from '@wordpress/ui';
import type { ReactNode } from 'react';
import styles from './style.module.css';

interface ListDrawerProps {
	isOpen: boolean;
	/** Whether the user asked to close it. */
	isClosing: boolean;
	setIsClosing: ( isClosing: boolean ) => void;
	/** Whether something changed that is not saved. */
	hasEdits: boolean;
	isSaving: boolean;
	/** Drops the changes. */
	onDiscard: () => void;
	/** Closes the drawer. It is not called while there are changes. */
	onClose: () => void;
	/** Called when the drawer is out of sight. */
	onClosed: () => void;
	children: ReactNode;
}

/**
 * A drawer over the list, to edit what is in it. Closing waits until a save is
 * done, and asks when there are changes left.
 *
 * @param props
 * @param props.isOpen
 * @param props.isClosing
 * @param props.setIsClosing
 * @param props.hasEdits
 * @param props.isSaving
 * @param props.onDiscard
 * @param props.onClose
 * @param props.onClosed
 * @param props.children     A header, the content, and a footer.
 */
export default function ListDrawer( {
	isOpen,
	isClosing,
	setIsClosing,
	hasEdits,
	isSaving,
	onDiscard,
	onClose,
	onClosed,
	children,
}: ListDrawerProps ) {
	const popupRef = useRef< HTMLDivElement >( null );
	const [ layer, setLayer ] = useState< HTMLDivElement | null >( null );
	const canClose = isClosing && isOpen && ! hasEdits && ! isSaving;
	const close = useEvent( onClose );
	useEffect( () => {
		if ( canClose ) {
			close();
		}
	}, [ canClose, close ] );

	return (
		<Drawer.Root
			open={ isOpen }
			swipeDirection="right"
			onOpenChange={ ( willBeOpen ) => setIsClosing( ! willBeOpen ) }
			onOpenChangeComplete={ ( wasOpened ) => {
				if ( ! wasOpened ) {
					onClosed();
					setIsClosing( false );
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
						className={ styles.drawer }
					/>
				}
			>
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
				<SnackbarNotices className={ styles.snackbars } />
				<ConfirmDialog
					isOpen={ isClosing && hasEdits && ! isSaving }
					confirmButtonText={ __( 'Discard changes' ) }
					cancelButtonText={ __( 'Keep editing' ) }
					onCancel={ () => setIsClosing( false ) }
					onConfirm={ onDiscard }
				>
					{ __( 'There are changes that are not saved.' ) }
				</ConfirmDialog>
			</Drawer.Popup>
		</Drawer.Root>
	);
}

/**
 * The header of the drawer.
 *
 * @param props
 * @param props.title
 * @param props.badge   What to show after the title.
 * @param props.pageUrl The page with everything that can be edited.
 */
export function ListDrawerHeader( {
	title,
	badge,
	pageUrl,
}: {
	title?: ReactNode;
	badge?: ReactNode;
	pageUrl?: string;
} ) {
	return (
		<Drawer.Header>
			<div className={ styles.heading }>
				<Drawer.Title>{ title }</Drawer.Title>
				{ badge }
			</div>
			{ pageUrl && (
				<WCButton
					size="small"
					icon={ fullscreen }
					label={ __( 'Open as a page' ) }
					href={ pageUrl }
				/>
			) }
			<Drawer.CloseIconButton />
		</Drawer.Header>
	);
}
