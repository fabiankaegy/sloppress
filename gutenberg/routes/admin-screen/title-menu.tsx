import { DropdownMenu } from '@wordpress/components';
import { chevronDown } from '@wordpress/icons';
import type { ReactNode } from 'react';

/**
 * A title that is also a button, which opens a list of other things to show here.
 *
 * @param props
 * @param props.title    The title.
 * @param props.label    What the menu is for, with the title in it, such as "Menu: Main".
 * @param props.children Gets a function that closes the list, and returns it.
 */
export function TitleMenu( {
	title,
	label,
	children,
}: {
	title: string;
	label: string;
	children: ( onClose: () => void ) => ReactNode;
} ) {
	return (
		<DropdownMenu
			icon={ chevronDown }
			label={ label }
			popoverProps={ {
				placement: 'bottom-start',
				className: 'admin-app__title-menu-list',
			} }
			toggleProps={ {
				className: 'admin-app__title-menu',
				// An element, so that a long title ends with an ellipsis before the arrow.
				children: <span>{ title }</span>,
				iconPosition: 'right',
				showTooltip: false,
				__next40pxDefaultSize: true,
			} }
		>
			{ ( { onClose } ) => children( onClose ) }
		</DropdownMenu>
	);
}
