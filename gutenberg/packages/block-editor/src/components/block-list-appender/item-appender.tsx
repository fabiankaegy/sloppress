import { Button as WCButton } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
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
	const add = useAddItem( lastItemId );
	const { selectBlock } = useDispatch( blockEditorStore );

	return (
		add && (
			<WCButton
				size="compact"
				// The same button as in the slots of synced patterns.
				className="block-editor-pattern-slot-appender"
				icon={ plus }
				onClick={ async () => selectBlock( await add.addItem() ) }
			>
				{ add.label }
			</WCButton>
		)
	);
}
