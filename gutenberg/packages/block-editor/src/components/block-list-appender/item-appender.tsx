import { Button as WCButton } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { plus } from '@wordpress/icons';
import { useBlockEditContext } from '../block-edit/context';
import useAddItem from '../../hooks/use-add-item';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';

/**
 * Adds another item, such as a card, after the last one that a pattern has.
 */
export default function ItemAppender() {
	const { clientId } = useBlockEditContext();
	const lastItemId: string | undefined = useSelect(
		( select ) =>
			unlock( select( blockEditorStore ) )
				.getContentItems( clientId )
				.at( -1 ),
		[ clientId ]
	);
	const addItem = useAddItem( lastItemId );
	const { selectBlock } = useDispatch( blockEditorStore );

	return (
		addItem && (
			<WCButton
				size="compact"
				className="block-editor-item-appender"
				icon={ plus }
				onClick={ async () => selectBlock( await addItem() ) }
			>
				{ __( 'Add another' ) }
			</WCButton>
		)
	);
}
