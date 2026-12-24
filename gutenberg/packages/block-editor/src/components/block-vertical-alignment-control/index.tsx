import { privateApis } from '@wordpress/components';
import { _x } from '@wordpress/i18n';
import LayoutControl from '../block-editing-mode/layout-control';
import BlockVerticalAlignmentUI from './ui';
import { unlock } from '../../lock-unlock';
import type { BlockVerticalAlignmentControlProps } from './types';

const { MenuEntry } = unlock( privateApis );

// The heading above them says that they align something.
const SHORT_LABELS = {
	[ _x( 'Align top', 'Block vertical alignment setting' ) ]: _x(
		'Top',
		'Block vertical alignment setting'
	),
	[ _x( 'Align middle', 'Block vertical alignment setting' ) ]: _x(
		'Middle',
		'Block vertical alignment setting'
	),
	[ _x( 'Align bottom', 'Block vertical alignment setting' ) ]: _x(
		'Bottom',
		'Block vertical alignment setting'
	),
};

const BlockVerticalAlignmentControl = (
	props: BlockVerticalAlignmentControlProps
) => {
	return (
		<LayoutControl>
			<MenuEntry
				section="layout"
				label={ _x( 'Vertical alignment', 'layout setting' ) }
				optionLabels={ SHORT_LABELS }
			>
				<BlockVerticalAlignmentUI { ...props } isToolbar={ false } />
			</MenuEntry>
		</LayoutControl>
	);
};

const BlockVerticalAlignmentToolbar = (
	props: BlockVerticalAlignmentControlProps
) => {
	return (
		<LayoutControl>
			<BlockVerticalAlignmentUI { ...props } isToolbar />
		</LayoutControl>
	);
};

/**
 * @see https://github.com/WordPress/gutenberg/blob/HEAD/packages/block-editor/src/components/block-vertical-alignment-control/README.md
 */
export { BlockVerticalAlignmentControl, BlockVerticalAlignmentToolbar };
