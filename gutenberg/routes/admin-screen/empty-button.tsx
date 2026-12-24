import { Button as WCButton, Modal } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Stack, Text } from '@wordpress/ui';
import { submitBulk, useRun } from './actions';
import type { ListTable } from './list-table';
import { ModalActions } from './modal-actions';
import type { AdminScreen } from './types';

/**
 * The button that empties what the list shows, such as the spam or the recently active
 * plugins. WordPress prints it above the classic list.
 *
 * @param props
 * @param props.screen The screen.
 * @param props.table  The list table.
 */
export function EmptyButton( {
	screen,
	table,
}: {
	screen: AdminScreen;
	table: ListTable;
} ) {
	const [ isOpen, setIsOpen ] = useState( false );
	const { run, isBusy } = useRun( () => setIsOpen( false ) );
	const button = table.form?.querySelector< HTMLInputElement >(
		'.tablenav :is([name="delete_all"], [name="clear-recent-list"])'
	);
	if ( ! button ) {
		return null;
	}

	const { name, value: label } = button;
	const deletesItems = name === 'delete_all';
	const submit = () =>
		void run( () => submitBulk( table, screen, [], { [ name ]: label } ) );
	return (
		<>
			<WCButton
				variant="secondary"
				size="compact"
				isDestructive={ deletesItems }
				isBusy={ isBusy && ! isOpen }
				onClick={ deletesItems ? () => setIsOpen( true ) : submit }
			>
				{ label }
			</WCButton>
			{ isOpen && (
				<Modal
					title={ label }
					size="small"
					onRequestClose={ () => setIsOpen( false ) }
				>
					<Stack direction="column" gap="xl">
						<Text>
							{ sprintf(
								/* translators: %s: Number of items. */
								_n(
									'Delete %s item permanently? You can’t undo this.',
									'Delete %s items permanently? You can’t undo this.',
									table.totalItems
								),
								table.totalItems.toLocaleString()
							) }
						</Text>
						<ModalActions
							label={ __( 'Delete permanently' ) }
							isDestructive
							isBusy={ isBusy }
							onConfirm={ submit }
							onCancel={ () => setIsOpen( false ) }
						/>
					</Stack>
				</Modal>
			) }
		</>
	);
}
