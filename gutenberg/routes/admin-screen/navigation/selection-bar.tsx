import {
	Button as WCButton,
	DropdownMenu,
	MenuGroup,
	MenuItem as WCMenuItem,
} from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import { closeSmall } from '@wordpress/icons';
import type { MenuItem } from './types';

/**
 * What someone can do with several items. It is in the place of what is above the tree, so nothing moves.
 *
 * @param props
 * @param props.count    How many items are selected.
 * @param props.targets  The items that they can go into.
 * @param props.onMove   Moves them to the start, the end or into an item.
 * @param props.onRemove Removes them.
 * @param props.onClose  Ends the selection.
 */
export function SelectionBar( {
	count,
	targets,
	onMove,
	onRemove,
	onClose,
}: {
	count: number;
	targets: MenuItem[];
	onMove: ( target: 'start' | 'end' | MenuItem ) => void;
	onRemove: () => void;
	onClose: () => void;
} ) {
	return (
		<div
			className="admin-app__menu-selection"
			role="toolbar"
			aria-label={ __( 'Selected items' ) }
		>
			<span aria-live="polite">
				{ sprintf(
					/* translators: %d: Number of items. */
					_n( '%d selected', '%d selected', count ),
					count
				) }
			</span>
			<DropdownMenu
				icon={ null }
				text={ __( 'Move' ) }
				label={ __( 'Move' ) }
				toggleProps={ {
					size: 'small',
					variant: 'secondary',
					showTooltip: false,
				} }
			>
				{ ( { onClose: closeMenu } ) => {
					const renderItem = (
						label: string,
						target: Parameters< typeof onMove >[ 0 ]
					) => (
						<WCMenuItem
							key={
								typeof target === 'string' ? target : target.uid
							}
							onClick={ () => {
								closeMenu();
								onMove( target );
							} }
						>
							{ label }
						</WCMenuItem>
					);
					return (
						<>
							<MenuGroup>
								{ renderItem( __( 'To the top' ), 'start' ) }
								{ renderItem( __( 'To the end' ), 'end' ) }
							</MenuGroup>
							{ targets.length > 0 && (
								<MenuGroup>
									{ targets.map( ( target ) =>
										renderItem(
											sprintf(
												/* translators: %s: Name of a page or link. */
												__( 'Into “%s”' ),
												target.info.label
											),
											target
										)
									) }
								</MenuGroup>
							) }
						</>
					);
				} }
			</DropdownMenu>
			<WCButton
				size="small"
				variant="secondary"
				isDestructive
				onClick={ onRemove }
			>
				{ __( 'Remove' ) }
			</WCButton>
			<WCButton
				size="small"
				icon={ closeSmall }
				label={ __( 'Clear selection' ) }
				onClick={ onClose }
			/>
		</div>
	);
}
