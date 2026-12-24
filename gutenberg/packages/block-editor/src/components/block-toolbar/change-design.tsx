import { ToolbarButton, ToolbarGroup } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { store as blockEditorStore } from '../../store';
import { selectBlockPatternsKey } from '../../store/private-keys';
import { unlock } from '../../lock-unlock';
import { PatternLibraryModal } from '../pattern-library';

/**
 * Replaces a section with another pattern, and keeps its content.
 *
 * @param props
 * @param props.clientId The section.
 */
export default function ChangeDesign( { clientId }: { clientId: string } ) {
	const [ isOpen, setIsOpen ] = useState( false );
	const { rootClientId, isAvailable } = useSelect(
		( select ) => {
			const {
				canRemoveBlock,
				getBlockName,
				getBlockRootClientId,
				getSettings,
			} = unlock( select( blockEditorStore ) );
			return {
				rootClientId: getBlockRootClientId( clientId ),
				isAvailable:
					!! getSettings()[ selectBlockPatternsKey ] &&
					// They are replaced as a whole, from their own menu.
					getBlockName( clientId ) !== 'core/template-part' &&
					canRemoveBlock( clientId ),
			};
		},
		[ clientId ]
	);

	if ( ! isAvailable ) {
		return null;
	}

	return (
		<ToolbarGroup>
			<ToolbarButton
				aria-haspopup="dialog"
				onClick={ () => setIsOpen( true ) }
			>
				{ __( 'Change design' ) }
			</ToolbarButton>
			{ isOpen && (
				<PatternLibraryModal
					rootClientId={ rootClientId }
					replacedClientId={ clientId }
					onClose={ () => setIsOpen( false ) }
				/>
			) }
		</ToolbarGroup>
	);
}
