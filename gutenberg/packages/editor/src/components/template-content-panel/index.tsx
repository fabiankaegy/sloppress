import { useSelect, useDispatch } from '@wordpress/data';
import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { PanelBody } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { store as interfaceStore } from '@wordpress/interface';
import { unlock } from '../../lock-unlock';
import { TEMPLATE_POST_TYPE } from '../../store/constants';
import { store as editorStore } from '../../store';
import usePostContentBlockIds from '../provider/use-post-content-block-ids';

const { BlockQuickNavigation } = unlock( blockEditorPrivateApis );

const TEMPLATE_PART_BLOCK = 'core/template-part';

function TemplateContentPanelInner( {
	postType,
}: {
	postType: string | null;
} ) {
	const isTemplate = TEMPLATE_POST_TYPE === postType;
	const postContentBlockIds = usePostContentBlockIds();
	const templatePartIds = useSelect(
		( select ) =>
			unlock( select( editorStore ) ).getPostBlocksByName(
				TEMPLATE_PART_BLOCK
			),
		[]
	);
	const clientIds = isTemplate ? templatePartIds : postContentBlockIds;

	const { enableComplementaryArea } = useDispatch( interfaceStore );

	if ( clientIds.length === 0 ) {
		return null;
	}

	return (
		<PanelBody title={ __( 'Content' ) }>
			<BlockQuickNavigation
				clientIds={ clientIds }
				onSelect={ () => {
					enableComplementaryArea( 'core', 'edit-post/document' );
				} }
			/>
		</PanelBody>
	);
}

export default function TemplateContentPanel() {
	const { postType, renderingMode, mode } = useSelect( ( select ) => {
		const { getCurrentPostType, getRenderingMode, getEditorMode } = unlock(
			select( editorStore )
		);
		return {
			postType: getCurrentPostType(),
			renderingMode: getRenderingMode(),
			mode: getEditorMode(),
		};
	}, [] );

	// The blocks cannot be selected while the canvas is only a preview.
	if (
		mode === 'fields' ||
		( renderingMode === 'post-only' && postType !== TEMPLATE_POST_TYPE )
	) {
		return null;
	}

	return <TemplateContentPanelInner postType={ postType } />;
}
