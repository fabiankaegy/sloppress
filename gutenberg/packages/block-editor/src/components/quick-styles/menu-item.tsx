import { MenuItem } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { store as keyboardShortcutsStore } from '@wordpress/keyboard-shortcuts';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import { hasQuickStyles } from './use-quick-styles-shortcut';

/**
 * Opens the most used styles of a block, where its menu was opened.
 *
 * @param props
 * @param props.anchor   The place of the pointer, when the menu opened there.
 * @param props.clientId Client ID of the block.
 * @param props.onClose  Closes the menu.
 */
export default function QuickStylesMenuItem( {
	anchor,
	clientId,
	onClose,
}: {
	anchor?: { getBoundingClientRect: () => DOMRect } | Element | null;
	clientId: string;
	onClose: () => void;
} ) {
	const { isAvailable, shortcut } = useSelect(
		( select ) => {
			const { getBlockEditingMode, getBlockName } =
				select( blockEditorStore );
			const name = getBlockName( clientId );
			return {
				isAvailable:
					getBlockEditingMode( clientId ) === 'default' &&
					!! name &&
					hasQuickStyles( name ),
				shortcut: select(
					keyboardShortcutsStore
				).getShortcutRepresentation( 'core/block-editor/quick-styles' ),
			};
		},
		[ clientId ]
	);
	const { openQuickStyles, selectBlock } = unlock(
		useDispatch( blockEditorStore )
	);
	if ( ! isAvailable ) {
		return null;
	}
	return (
		<MenuItem
			shortcut={ shortcut ?? undefined }
			onClick={ () => {
				const rect = anchor?.getBoundingClientRect();
				onClose();
				selectBlock( clientId, null );
				openQuickStyles(
					clientId,
					// A button in the toolbar has a size, and the pointer none.
					rect && ! rect.width ? { x: rect.x, y: rect.y } : undefined
				);
			} }
		>
			{ __( 'Quick styles' ) }
		</MenuItem>
	);
}
