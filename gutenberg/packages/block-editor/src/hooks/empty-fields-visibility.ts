import { hasBlockSupport } from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import { useContext } from '@wordpress/element';
import BlockContext from '../components/block-context';
import { isHiddenWhenEmpty } from '../components/block-visibility/utils';
import type { BlockWithVisibility } from '../components/block-visibility/types';
import { store as blockEditorStore } from '../store';
import { getBoundFields, isFieldEmpty } from '../utils/bound-fields';
import type { BlockListBlockFeatureProps } from './types';

/**
 * Shows in the editor that a block is hidden because the fields in it are empty.
 *
 * The block is dimmed when a field in it can be edited in the canvas, because
 * hiding it would leave no place to fill in the field. Otherwise it is hidden,
 * as on the site.
 *
 * @param props          Block props.
 * @param props.clientId The client ID of the block.
 * @return Props for the block wrapper.
 */
function useBlockProps( { clientId }: BlockListBlockFeatureProps ) {
	const blockContext = useContext( BlockContext );
	const className = useSelect(
		( select ) => {
			const fields = getBoundFields( select, clientId );
			if (
				! fields.length ||
				! fields.every( ( field ) =>
					isFieldEmpty( select, field, blockContext )
				)
			) {
				return undefined;
			}
			const { getBlockEditingMode, getSettings } =
				select( blockEditorStore );
			const canFillIn =
				! getSettings().isPreviewMode &&
				fields.some(
					( field ) =>
						getBlockEditingMode( field.clientId ) !== 'disabled'
				);
			return canFillIn ? 'has-empty-fields' : 'is-hidden-when-empty';
		},
		[ clientId, blockContext ]
	);

	return className ? { className } : undefined;
}

export default {
	useBlockProps,
	attributeKeys: [ 'metadata' ],
	hasSupport: ( name: string ) => hasBlockSupport( name, 'visibility', true ),
	isMatch: ( attributes: BlockWithVisibility[ 'attributes' ] ) =>
		isHiddenWhenEmpty( { attributes } ),
};
