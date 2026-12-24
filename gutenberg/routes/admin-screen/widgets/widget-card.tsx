import {
	Button as WCButton,
	DropdownMenu,
	MenuGroup,
	MenuItem,
} from '@wordpress/components';
import { useLayoutEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	chevronDown,
	chevronUp,
	dragHandle,
	Icon,
	moreVertical,
} from '@wordpress/icons';
import { ServerHtml } from '../server-html';
import type { WidgetInfo } from './types';

/** Something that the user can do with a widget. */
export interface WidgetAction {
	label: string;
	isDisabled?: boolean;
	isDestructive?: boolean;
	onClick: () => void;
}

/**
 * The place of the element of a widget. It is the one from the server, or the one that the
 * widget had before it moved here.
 *
 * @param props
 * @param props.id       The ID of the widget.
 * @param props.html     The markup that WordPress printed. A new widget has none.
 * @param props.elements The elements of the widgets that are new, or that someone used.
 */
function WidgetBody( {
	id,
	html,
	elements,
}: {
	id: string;
	html: string;
	elements: Map< string, HTMLElement >;
} ) {
	const ref = useRef< HTMLDivElement >( null );
	useLayoutEffect( () => {
		const container = ref.current!.firstElementChild!;
		const element = elements.get( id );
		if ( element && element.parentElement !== container ) {
			container.replaceChildren( element );
		}
	}, [ id, elements ] );
	return (
		<div ref={ ref }>
			<ServerHtml
				name={ `widget-${ id }` }
				html={ html }
				className="admin-app__section-fields"
			/>
		</div>
	);
}

/**
 * A widget in an area.
 *
 * @param props
 * @param props.id          The ID.
 * @param props.info        What it is.
 * @param props.html        Its markup.
 * @param props.elements    The elements of the widgets that are new, or that someone used.
 * @param props.isOpen      Whether its settings show.
 * @param props.isChanged   Whether they have changes that are not saved.
 * @param props.isBusy      Whether they are being saved.
 * @param props.getGroups   Returns what the user can do with it, in groups with a label.
 * @param props.onToggle    Shows or hides its settings.
 * @param props.onSave      Saves its settings.
 * @param props.onDragStart Gets the event of the pointer on its title.
 */
export function WidgetCard( {
	id,
	info: { name, title, hasOptions },
	html,
	elements,
	isOpen,
	isChanged,
	isBusy,
	getGroups,
	onToggle,
	onSave,
	onDragStart,
}: {
	id: string;
	info: WidgetInfo;
	html: string;
	elements: Map< string, HTMLElement >;
	isOpen: boolean;
	isChanged: boolean;
	isBusy: boolean;
	getGroups: () => { label?: string; actions: WidgetAction[] }[];
	onToggle: () => void;
	onSave: () => void;
	onDragStart: ( event: React.PointerEvent ) => void;
} ) {
	const label = title ? `${ name }: ${ title }` : name;
	return (
		<section
			className="admin-app__widget"
			data-widget={ id }
			aria-label={ label }
		>
			{ /* The menu has the same for the keyboard. */ }
			<header onPointerDown={ onDragStart }>
				<span className="admin-app__widget-handle" aria-hidden="true">
					<Icon icon={ dragHandle } size={ 20 } />
				</span>
				<button
					type="button"
					className="admin-app__widget-title"
					aria-expanded={ isOpen }
					onClick={ onToggle }
				>
					<strong>{ name }</strong>
					{ title && <span>{ title }</span> }
					{ isChanged && ! isOpen && <em>{ __( 'Not saved' ) }</em> }
					<Icon
						icon={ isOpen ? chevronUp : chevronDown }
						size={ 20 }
					/>
				</button>
				<DropdownMenu
					icon={ moreVertical }
					label={ sprintf(
						/* translators: %s: The name of a widget. */
						__( 'Options for %s' ),
						label
					) }
					toggleProps={ { size: 'small' } }
					popoverProps={ { placement: 'bottom-end' } }
				>
					{ ( { onClose } ) => (
						<>
							{ getGroups().map(
								( { label: heading, actions } ) => (
									<MenuGroup
										key={ actions[ 0 ].label }
										label={ heading }
									>
										{ actions.map( ( action ) => (
											<MenuItem
												key={ action.label }
												disabled={ action.isDisabled }
												isDestructive={
													action.isDestructive
												}
												onClick={ () => {
													action.onClick();
													onClose();
												} }
											>
												{ action.label }
											</MenuItem>
										) ) }
									</MenuGroup>
								)
							) }
						</>
					) }
				</DropdownMenu>
			</header>
			<div className="admin-app__widget-settings" hidden={ ! isOpen }>
				<WidgetBody id={ id } html={ html } elements={ elements } />
				{ hasOptions && (
					<WCButton
						variant="primary"
						size="compact"
						isBusy={ isBusy }
						disabled={ isBusy || ! isChanged }
						accessibleWhenDisabled
						onClick={ onSave }
					>
						{ isChanged || isBusy ? __( 'Save' ) : __( 'Saved' ) }
					</WCButton>
				) }
			</div>
		</section>
	);
}
