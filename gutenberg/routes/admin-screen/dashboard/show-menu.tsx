import { DropdownMenu, MenuGroup, MenuItem } from '@wordpress/components';
import { check, settings } from '@wordpress/icons';

/**
 * The menu with all widgets.
 *
 * @param props
 * @param props.label    What it is called.
 * @param props.items    The names of the widgets, and whether they show.
 * @param props.onToggle Shows or hides one.
 */
export function ShowMenu( {
	label,
	items,
	onToggle,
}: {
	label: string;
	items: { id: string; title: string; isShown: boolean }[];
	onToggle: ( id: string ) => void;
} ) {
	return (
		<DropdownMenu
			icon={ settings }
			label={ label }
			toggleProps={ { size: 'compact' } }
			popoverProps={ { placement: 'bottom-end' } }
		>
			{ () => (
				<MenuGroup label={ label }>
					{ items.map( ( { id, title, isShown } ) => (
						<MenuItem
							key={ id }
							role="menuitemcheckbox"
							isSelected={ isShown }
							icon={ isShown ? check : null }
							onClick={ () => onToggle( id ) }
						>
							{ title }
						</MenuItem>
					) ) }
				</MenuGroup>
			) }
		</DropdownMenu>
	);
}
