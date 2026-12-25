import { Modal } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import type { UsesDialogProps } from './types';
import { UsesOfItem } from './uses-of-item';

/**
 * A dialog with the names of the places where an item is used. For `onShowPlaces` of
 * `UsedBy`.
 *
 * @param props         The props.
 * @param props.type    The post type, such as `wp_block`.
 * @param props.id      The ID. For a pattern from a file, it is the name.
 * @param props.title   The name of the item.
 * @param props.onClose Closes the dialog.
 */
export function UsesDialog( { type, id, title, onClose }: UsesDialogProps ) {
	return (
		<Modal
			title={ sprintf(
				// translators: %s: Name of a pattern, a template part, or another item.
				__( 'Uses of “%s”' ),
				title
			) }
			onRequestClose={ onClose }
			size="medium"
		>
			<UsesOfItem type={ type } id={ id } limit={ 20 } />
		</Modal>
	);
}
