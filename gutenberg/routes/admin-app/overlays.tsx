/*
 * What opens above the frame. It is a script of its own, because the shell must stay small. See `useOverlays()`.
 */
import { useRef } from '@wordpress/element';
import {
	Dialog,
	IconButton,
	Menu,
	useEnableWpCompatOverlaySlot,
} from '@wordpress/ui';
import type { ComponentProps } from 'react';
import { PanelContent, type Panel } from './panel-content';

export { IconButton };

export interface FrameMenuItem {
	id: string;
	label: string;
	/** What to know about it. */
	info?: string;
	href?: string;
	disabled?: boolean;
	/** Whether it is only for a window without room for it in the header. */
	isOnlyNarrow?: boolean;
	onClick?: () => void;
}

const getClass = ( isOnlyNarrow?: boolean ) =>
	isOnlyNarrow ? 'admin-app__only-in-narrow-menu' : undefined;

/**
 * A button with an icon, and its menu.
 *
 * @param props
 * @param props.button        The button.
 * @param props.items         What is in the menu.
 * @param props.isInitialOpen Whether someone has clicked the button before this has loaded.
 */
export function FrameMenu( {
	button,
	items,
	isInitialOpen,
}: {
	button: ComponentProps< typeof IconButton >;
	items: FrameMenuItem[];
	isInitialOpen: boolean;
} ) {
	useEnableWpCompatOverlaySlot();
	return (
		// Without `modal`, a click outside of it also does what it always does.
		<Menu.Root defaultOpen={ isInitialOpen } modal={ false } loopFocus>
			<Menu.Trigger render={ <IconButton { ...button } /> } />
			<Menu.Popup
				aria-label={ button.label }
				positioner={ <Menu.Positioner align="end" /> }
			>
				{ items.map(
					( {
						id,
						label,
						info,
						href,
						disabled,
						isOnlyNarrow,
						onClick,
					} ) =>
						href ? (
							<Menu.LinkItem
								key={ id }
								className={ getClass( isOnlyNarrow ) }
								href={ href }
								closeOnClick
							>
								<Menu.ItemLabel>{ label }</Menu.ItemLabel>
								{ !! info && (
									<Menu.ItemDescription>
										{ info }
									</Menu.ItemDescription>
								) }
							</Menu.LinkItem>
						) : (
							<Menu.Item
								key={ id }
								className={ getClass( isOnlyNarrow ) }
								disabled={ disabled }
								onClick={ onClick }
							>
								<Menu.ItemLabel>{ label }</Menu.ItemLabel>
							</Menu.Item>
						)
				) }
			</Menu.Popup>
		</Menu.Root>
	);
}

/**
 * Shows the screen options or the help.
 *
 * @param props
 * @param props.panel    The panel, also while it closes.
 * @param props.isOpen   Whether it is open.
 * @param props.onClose  Closes the dialog.
 * @param props.onSubmit Gets the form of the options.
 */
export function PanelDialog( {
	panel,
	isOpen,
	onClose,
	onSubmit,
}: {
	panel: Panel;
	isOpen: boolean;
	onClose: () => void;
	onSubmit: ( form: HTMLFormElement ) => void;
} ) {
	useEnableWpCompatOverlaySlot();
	const ref = useRef< HTMLDivElement >( null );
	return (
		<Dialog.Root
			open={ isOpen }
			onOpenChange={ ( willOpen ) => ! willOpen && onClose() }
		>
			<Dialog.Popup
				ref={ ref }
				// The first link would look like the chosen one.
				initialFocus={ ref }
				size={
					panel.id === 'contextual-help-wrap' ? 'large' : 'medium'
				}
			>
				<Dialog.Header>
					<Dialog.Title>{ panel.label }</Dialog.Title>
					<Dialog.CloseIconButton />
				</Dialog.Header>
				<Dialog.Content>
					<PanelContent id={ panel.id } onSubmit={ onSubmit } />
				</Dialog.Content>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
