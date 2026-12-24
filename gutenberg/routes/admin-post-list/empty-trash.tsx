import { Button as WCButton, Modal } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Stack, Text } from '@wordpress/ui';

/**
 * The question before all posts in the Trash are deleted.
 *
 * @param props
 * @param props.count     The number of posts in the Trash.
 * @param props.onClose   Closes the dialog.
 * @param props.onConfirm Deletes the posts.
 */
export function EmptyTrash( {
	count,
	onClose,
	onConfirm,
}: {
	count: number;
	onClose: () => void;
	onConfirm: () => Promise< unknown >;
} ) {
	const [ isBusy, setIsBusy ] = useState( false );
	return (
		<Modal
			title={ __( 'Empty Trash' ) }
			size="small"
			onRequestClose={ onClose }
		>
			<Stack direction="column" gap="xl">
				<Text>
					{ sprintf(
						/* translators: %s: Number of items. */
						_n(
							'Delete %s item permanently? You can’t undo this.',
							'Delete %s items permanently? You can’t undo this.',
							count
						),
						count.toLocaleString()
					) }
				</Text>
				<Stack direction="row" justify="end" gap="sm">
					<WCButton
						__next40pxDefaultSize
						variant="tertiary"
						onClick={ onClose }
					>
						{ __( 'Cancel' ) }
					</WCButton>
					<WCButton
						__next40pxDefaultSize
						variant="primary"
						isDestructive
						isBusy={ isBusy }
						disabled={ isBusy }
						accessibleWhenDisabled
						onClick={ async () => {
							setIsBusy( true );
							await onConfirm();
							onClose();
						} }
					>
						{ __( 'Delete permanently' ) }
					</WCButton>
				</Stack>
			</Stack>
		</Modal>
	);
}
