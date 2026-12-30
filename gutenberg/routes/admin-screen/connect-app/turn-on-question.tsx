import { __, _n, sprintf } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';
import { ConfirmDialog } from '../confirm-dialog';

/**
 * Asks before old connections work again: someone can have stopped all apps because of one of them.
 *
 * @param props
 * @param props.connections How many there are.
 * @param props.onConfirm   Turns connected apps on.
 * @param props.onClose     Closes the question.
 */
export function TurnOnQuestion( {
	connections,
	onConfirm,
	onClose,
}: {
	connections: number;
	onConfirm: () => Promise< void >;
	onClose: () => void;
} ) {
	return (
		<ConfirmDialog
			title={ __( 'Turn on connected apps?' ) }
			label={ __( 'Turn on' ) }
			text={ __(
				'If you do not know one of them, end it before you turn this on.'
			) }
			onConfirm={ onConfirm }
			onClose={ onClose }
		>
			<Text>
				{ sprintf(
					/* translators: %s: Number of connections. */
					_n(
						'%s connection from before works again immediately.',
						'%s connections from before work again immediately.',
						connections
					),
					connections.toLocaleString()
				) }
			</Text>
		</ConfirmDialog>
	);
}
