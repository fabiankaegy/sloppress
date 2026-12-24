import { __ } from '@wordpress/i18n';
import { useContext, useMemo, useId } from '@wordpress/element';
import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { privateApis as editorPrivateApis } from '@wordpress/editor';
import { TEMPLATE_PART_POST_TYPE } from '../../utils/constants';
import { unlock } from '../../lock-unlock';
import { PatternOptionsContext, usePatternOfItem } from './pattern-options';
import type { PreviewFieldProps } from './types';

const { getPreviewBlocks, PatternThumbnail } = unlock( blockEditorPrivateApis );
const { useStyle } = unlock( editorPrivateApis );

function PreviewField( { item }: PreviewFieldProps ) {
	const descriptionId = useId();
	const isTemplatePart = item.type === TEMPLATE_PART_POST_TYPE;
	const backgroundColor = useStyle( 'color.background' );
	const { options } = useContext( PatternOptionsContext );
	const pattern = usePatternOfItem( item );
	const { description, viewportWidth } = pattern;
	const values = options[ pattern.name ];
	const blocks = useMemo(
		() =>
			isTemplatePart
				? pattern.blocks
				: getPreviewBlocks( pattern, values ),
		[ isTemplatePart, pattern, values ]
	);
	const isEmpty = ! pattern.blocks.length;

	return (
		<div
			className="page-patterns-preview-field"
			style={ { backgroundColor } }
			aria-describedby={ !! description ? descriptionId : undefined }
		>
			{ isEmpty && isTemplatePart && __( 'Empty template part' ) }
			{ isEmpty && ! isTemplatePart && __( 'Empty pattern' ) }
			{ ! isEmpty && (
				<PatternThumbnail
					name={ String( item.id ?? pattern.name ) }
					blocks={ blocks }
					viewportWidth={ viewportWidth }
				/>
			) }
			{ !! description && (
				<div hidden id={ descriptionId }>
					{ description }
				</div>
			) }
		</div>
	);
}

export const previewField = {
	label: __( 'Preview' ),
	id: 'preview',
	render: PreviewField,
	enableSorting: false,
};
