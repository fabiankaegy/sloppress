import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { store as editorStore } from '../../store';

/**
 * Returns the width that a component usually has on a page. A card is not as wide as the screen.
 * The file of a pattern says it, as its `Viewport Width`.
 *
 * @return The width in pixels, or nothing for a component that has all of the width.
 */
export default function useComponentWidth(): number | undefined {
	return useSelect( ( select ) => {
		const { id, slug } = select( editorStore ).getCurrentPost() as {
			id?: number | string;
			slug?: string;
		};
		const width = (
			select( coreStore ).getBlockPatterns() as
				{ name: string; viewportWidth?: number }[] | undefined
		 )?.find(
			( { name } ) => name === id || name.split( '/' ).pop() === slug
		)?.viewportWidth;
		return width && width < 1000 ? width : undefined;
	}, [] );
}
