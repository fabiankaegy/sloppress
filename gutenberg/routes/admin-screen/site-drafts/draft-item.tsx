import {
	DropdownMenu,
	MenuGroup,
	MenuItem as WCMenuItem,
} from '@wordpress/components';
import { memo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { moreVertical } from '@wordpress/icons';
import { Badge } from '@wordpress/ui';
import { Parts, type PartHandlers } from './parts';
import type { Item } from './types';

/**
 * Something that a site draft changes, such as a page, with its single changes below it.
 *
 * @param props
 * @param props.item        What changes.
 * @param props.isSelected  Whether the page next to the list shows it.
 * @param props.isOpen      Whether the site draft is not published.
 * @param props.hasConflict Whether it also changed on the live site.
 * @param props.canDecide   Whether someone can accept and reject its changes.
 * @param props.activeId    The change that the page shows, if it is one of these.
 * @param props.isRejecting Whether that one gets a reason.
 * @param props.handlers    What the list can do. They never change.
 */
export const DraftItem = memo( function UnmemoizedDraftItem( {
	item,
	isSelected,
	isOpen,
	hasConflict,
	canDecide,
	activeId,
	isRejecting,
	handlers,
}: {
	item: Item;
	isSelected: boolean;
	isOpen: boolean;
	hasConflict: boolean;
	canDecide: boolean;
	activeId?: string;
	isRejecting: boolean;
	handlers: PartHandlers & {
		onOpen: ( item: Item ) => void;
		onRemove: ( postId: number ) => void;
	};
} ) {
	return (
		<li
			className={ [
				isSelected && 'is-selected',
				item.parts.length > 0 && 'has-parts',
			]
				.filter( Boolean )
				.join( ' ' ) }
		>
			<button
				type="button"
				aria-current={ isSelected || undefined }
				onClick={ () => handlers.onOpen( item ) }
			>
				<strong>{ item.title }</strong>{ ' ' }
				{ item.oldTitle && (
					<span>
						{ sprintf(
							/* translators: %s: Title of a page. */
							__( 'Before: %s' ),
							item.oldTitle
						) }
					</span>
				) }
				<span>
					{ `${ item.type } · ${ item.changes.join( ', ' ) }` }
				</span>
				{ hasConflict && (
					<Badge intent="medium">{ __( 'Also changed live' ) }</Badge>
				) }
			</button>
			{ isOpen && (
				<DropdownMenu
					icon={ moreVertical }
					label={ sprintf(
						/* translators: %s: Title of a page. */
						__( 'Actions for %s' ),
						item.title
					) }
					toggleProps={ { size: 'compact' } }
				>
					{ ( { onClose } ) => (
						<MenuGroup>
							<WCMenuItem
								onClick={ () => {
									handlers.onRemove( item.id );
									onClose();
								} }
							>
								{ __( 'Take out of the site draft' ) }
							</WCMenuItem>
						</MenuGroup>
					) }
				</DropdownMenu>
			) }
			{ item.parts.length > 0 && (
				<Parts
					postId={ item.id }
					parts={ item.parts }
					canDecide={ canDecide }
					activeId={ activeId }
					isRejecting={ isRejecting }
					handlers={ handlers }
				/>
			) }
		</li>
	);
} );
