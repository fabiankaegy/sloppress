/*
 * What opens above the frame. It is a script of its own, because the shell must stay small. See `useOverlays()`.
 */
import { useRef, useState } from '@wordpress/element';
import {
	Dialog,
	IconButton,
	Menu,
	useEnableWpCompatOverlaySlot,
} from '@wordpress/ui';
import type { ComponentProps, MouseEvent } from 'react';
import { PanelContent, type Panel } from './panel-content';
import type { ScreenData } from './screen';

export { Divider } from './divider';
export { IconButton };

/** The buttons of the classic screen for its help and its options, and what they open. */
const PANELS = {
	'contextual-help-link': 'contextual-help-wrap',
	'show-settings-link': 'screen-options-wrap',
};

export interface FrameMenuItem {
	id: string;
	label: string;
	/** What to know about it. */
	info?: string;
	href?: string;
	disabled?: boolean;
	onClick?: ( event: MouseEvent ) => void;
}

/**
 * What is in the menu. It is only there while the menu is open.
 *
 * @param props
 * @param props.getItems Returns the items.
 */
const Items = ( { getItems }: { getItems: () => FrameMenuItem[] } ) =>
	getItems().map( ( { id, label, info, href, disabled, onClick } ) =>
		href ? (
			<Menu.LinkItem key={ id } href={ href } closeOnClick>
				<Menu.ItemLabel>{ label }</Menu.ItemLabel>
				{ !! info && (
					<Menu.ItemDescription>{ info }</Menu.ItemDescription>
				) }
			</Menu.LinkItem>
		) : (
			<Menu.Item key={ id } disabled={ disabled } onClick={ onClick }>
				<Menu.ItemLabel>{ label }</Menu.ItemLabel>
			</Menu.Item>
		)
	);

/**
 * A button with an icon, and its menu.
 *
 * @param props
 * @param props.button        The button.
 * @param props.getItems      Returns what is in the menu, when it opens.
 * @param props.isInitialOpen Whether someone has clicked the button before this has loaded.
 */
export function FrameMenu( {
	button,
	getItems,
	isInitialOpen,
}: {
	button: ComponentProps< typeof IconButton >;
	getItems: () => FrameMenuItem[];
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
				<Items getItems={ getItems } />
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

/**
 * The loaded Options menu and Help / Screen Options dialog of a screen.
 *
 * @param props
 * @param props.button        The props of the trigger icon button.
 * @param props.data          The screen data.
 * @param props.actions       Secondary header actions.
 * @param props.buttons       Header buttons shown in the menu on narrow viewports.
 * @param props.isInitialOpen Whether someone clicked the button before overlays loaded.
 * @param props.onSubmit      Submits the screen options form.
 */
export function ScreenMenuOverlay( {
	button,
	data,
	actions,
	buttons,
	isInitialOpen,
	onSubmit,
}: {
	button: ComponentProps< typeof IconButton >;
	data: ScreenData;
	actions: FrameMenuItem[];
	buttons: FrameMenuItem[];
	isInitialOpen: boolean;
	onSubmit: ( form: HTMLFormElement ) => void;
} ) {
	const [ panel, setPanel ] = useState< Panel | null >( null );
	const [ isPanelOpen, setIsPanelOpen ] = useState( false );

	const getItems = () => {
		const hiddenButton = document.querySelector(
			'.admin-app__panel.is-main .admin-app__not-on-phone'
		);
		const showButtonsInMenu =
			!! hiddenButton &&
			getComputedStyle( hiddenButton ).display === 'none';
		const items: FrameMenuItem[] = [
			...( showButtonsInMenu ? buttons : [] ),
			...actions,
		].map( ( { id, label, disabled, href, onClick } ) => ( {
			id,
			label,
			disabled,
			href,
			onClick,
		} ) );
		for ( const [ id, panelId ] of Object.entries( PANELS ) ) {
			const label = document.getElementById( id )?.textContent;
			if (
				label &&
				( id !== 'show-settings-link' || data.hasScreenSettings )
			) {
				items.push( {
					id,
					label,
					onClick: () => {
						setPanel( { id: panelId, label } );
						setIsPanelOpen( true );
					},
				} );
			}
		}
		if ( data.classicUrl ) {
			items.push( {
				id: 'classic',
				label: data.classicLabel ?? '',
				info: data.classicInfo ?? undefined,
				href: data.classicUrl,
			} );
		}
		return items;
	};

	return (
		<>
			<FrameMenu
				button={ button }
				getItems={ getItems }
				isInitialOpen={ isInitialOpen }
			/>
			{ panel && (
				<PanelDialog
					panel={ panel }
					isOpen={ isPanelOpen }
					onClose={ () => setIsPanelOpen( false ) }
					onSubmit={ ( form ) => {
						setIsPanelOpen( false );
						onSubmit( form );
					} }
				/>
			) }
		</>
	);
}
