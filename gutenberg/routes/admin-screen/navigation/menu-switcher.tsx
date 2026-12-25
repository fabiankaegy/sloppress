import { MenuGroup, MenuItem as WCMenuItem } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { check } from '@wordpress/icons';
import { TitleMenu } from '../title-menu';
import type { MenuChoice } from './types';

/**
 * The name of the menu, which opens a list of all menus when there are more.
 *
 * @param props
 * @param props.name    The name.
 * @param props.current The key of the menu.
 * @param props.menus   All menus.
 */
export function MenuSwitcher( {
	name,
	current,
	menus,
}: {
	name: string;
	current: string;
	menus: MenuChoice[];
} ) {
	if ( ! menus.some( ( { key } ) => key !== current ) ) {
		return name;
	}
	const groups = [ menus[ 0 ].isClassic, ! menus[ 0 ].isClassic ].map(
		( isClassic ) =>
			menus.filter( ( menu ) => menu.isClassic === isClassic )
	);
	return (
		<TitleMenu
			title={ name }
			label={ sprintf(
				/* translators: %s: Name of a menu. */
				__( 'Menu: %s' ),
				name
			) }
		>
			{ ( onClose ) =>
				groups.map(
					( group, index ) =>
						group.length > 0 && (
							<MenuGroup
								key={ index }
								label={
									index && group[ 0 ].isClassic
										? __( 'Classic menus' )
										: undefined
								}
							>
								{ group.map( ( menu ) => (
									<WCMenuItem
										key={ menu.key }
										href={ menu.url }
										icon={
											menu.key === current
												? check
												: undefined
										}
										aria-current={
											menu.key === current || undefined
										}
										onClick={ onClose }
									>
										{ menu.name }
									</WCMenuItem>
								) ) }
							</MenuGroup>
						)
				)
			}
		</TitleMenu>
	);
}
