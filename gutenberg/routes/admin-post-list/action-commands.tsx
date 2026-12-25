import { Modal } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { arrowRight } from '@wordpress/icons';
import { useScreenCommands } from '@wordpress/routes-admin-app';
import type { ComponentType, ReactElement, ReactNode } from 'react';

/** The part of an action of `DataViews` that a command needs. */
interface RowAction< Item > {
	id: string;
	label: string | ( ( items: Item[] ) => string );
	icon?: unknown;
	disabled?: boolean;
	supportsBulk?: boolean;
	isEligible?: ( item: Item ) => boolean;
	callback?: ( items: Item[], context: any ) => void;
	RenderModal?: ComponentType< {
		items: Item[];
		closeModal?: () => void;
	} >;
	modalHeader?: string | ( ( items: Item[] ) => string );
	hideModalHeader?: boolean;
	modalSize?: 'small' | 'medium' | 'large' | 'fill';
	modalFocusOnMount?: any;
}

/**
 * Adds the actions for the selected rows of a list to the command palette.
 *
 * @param props
 * @param props.actions  The actions of the list.
 * @param props.items    The rows.
 * @param props.getTitle Returns the title of a row.
 * @return The dialog of an action that asks something first.
 */
export function ActionCommands< Item >( {
	actions,
	items,
	getTitle,
}: {
	actions: RowAction< Item >[];
	items: Item[];
	getTitle: ( item: Item ) => string;
} ): ReactNode {
	const [ open, setOpen ] = useState< {
		action: RowAction< Item >;
		items: Item[];
	} | null >( null );
	const getText = (
		text: RowAction< Item >[ 'modalHeader' ],
		rows: Item[]
	) => ( typeof text === 'function' ? text( rows ) : text );

	useScreenCommands(
		! items.length
			? []
			: actions
					.filter(
						( { disabled, supportsBulk, isEligible } ) =>
							! disabled &&
							( items.length === 1 || supportsBulk ) &&
							items.every(
								( item ) => isEligible?.( item ) ?? true
							)
					)
					.map( ( action ) => ( {
						name: `core/admin-app/${ action.id }`,
						label: getText( action.label, items )!,
						path:
							items.length === 1
								? getTitle( items[ 0 ] )
								: sprintf(
										/* translators: %d: Number of selected items, 2 or more. */
										__( '%d selected' ),
										items.length
									),
						icon: ( action.icon ?? arrowRight ) as ReactElement,
						onRun: () => {
							if ( action.RenderModal ) {
								setOpen( { action, items } );
							} else {
								action.callback?.( items, {
									registry: ( window as any ).wp?.data,
								} );
							}
						},
					} ) )
	);

	if ( ! open ) {
		return null;
	}
	const { action, items: rows } = open;
	const Content = action.RenderModal!;
	const close = () => setOpen( null );
	return (
		<Modal
			title={
				getText( action.modalHeader, rows ) ||
				getText( action.label, rows )
			}
			__experimentalHideHeader={ !! action.hideModalHeader }
			onRequestClose={ close }
			focusOnMount={ action.modalFocusOnMount ?? true }
			size={ action.modalSize || 'medium' }
		>
			<Content items={ rows } closeModal={ close } />
		</Modal>
	);
}
