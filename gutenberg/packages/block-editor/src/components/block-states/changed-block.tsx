import { Button as WCButton } from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { reset } from '@wordpress/icons';
import { Text } from '@wordpress/ui';
import BlockIcon from '../block-icon';
import useBlockDisplayInformation from '../use-block-display-information';
import useBlockDisplayTitle from '../block-title/use-block-display-title';
import { store as blockEditorStore } from '../../store';

/**
 * A block that is different in a state, with a way back to its default look.
 *
 * @param props            Component props.
 * @param props.clientId   The block.
 * @param props.isSelected Whether it is the selected block.
 * @param props.note       How it is different, if that is about whether it shows.
 * @param props.onReset    Removes what is different.
 */
export default function ChangedBlock( {
	clientId,
	isSelected,
	note,
	onReset,
}: {
	clientId: string;
	isSelected: boolean;
	note?: string;
	onReset: () => void;
} ) {
	const { selectBlock, toggleBlockHighlight } =
		useDispatch( blockEditorStore );
	const title = useBlockDisplayTitle( {
		clientId,
		context: 'list-view',
	} ) as string;
	const icon = useBlockDisplayInformation( clientId )?.icon;

	return (
		<li className="block-editor-block-states__block">
			<WCButton
				size="compact"
				className="block-editor-block-states__block-title"
				aria-current={ isSelected || undefined }
				onClick={ () => selectBlock( clientId ) }
				onMouseEnter={ () => toggleBlockHighlight( clientId, true ) }
				onMouseLeave={ () => toggleBlockHighlight( clientId, false ) }
			>
				<BlockIcon icon={ icon } />
				<span>{ title }</span>
				{ note && (
					<Text className="block-editor-block-states__help">
						{ note }
					</Text>
				) }
			</WCButton>
			<WCButton
				size="small"
				icon={ reset }
				label={ sprintf(
					/* translators: %s: Name of a block, for example "Image". */
					__( 'Reset “%s” to the default look' ),
					title
				) }
				onClick={ () => {
					toggleBlockHighlight( clientId, false );
					onReset();
				} }
			/>
		</li>
	);
}
