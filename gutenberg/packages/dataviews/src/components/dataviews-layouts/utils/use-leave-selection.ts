import { useEvent } from '@wordpress/compose';
import type { SetSelection } from '../../../types/private';

/**
 * Returns a handler for `keydown` that clears the selection with Escape.
 *
 * @param options                   Options.
 * @param options.selection         The current selection.
 * @param options.onChangeSelection Changes the selection.
 *
 * @return The handler. It returns whether it cleared the selection.
 */
export default function useLeaveSelection( {
	selection,
	onChangeSelection,
}: {
	selection: string[];
	onChangeSelection: SetSelection;
} ) {
	return useEvent( ( event: React.KeyboardEvent ) => {
		if (
			event.key !== 'Escape' ||
			event.defaultPrevented ||
			! selection.length ||
			// Escape closes a menu or a dialog of an item first. React sends
			// their events here too, although they are elsewhere on the page.
			! event.currentTarget.contains( event.target as Node )
		) {
			return false;
		}
		// A dialog around the view stays open.
		event.preventDefault();
		event.stopPropagation();
		onChangeSelection( [] );
		return true;
	} );
}
