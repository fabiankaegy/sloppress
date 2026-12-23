import LayoutControl from '../block-editing-mode/layout-control';
import JustifyContentUI from './ui';
import type { JustifyContentControlProps } from './types';

const JustifyContentControl = ( props: JustifyContentControlProps ) => {
	return (
		<LayoutControl>
			<JustifyContentUI { ...props } isToolbar={ false } />
		</LayoutControl>
	);
};

const JustifyToolbar = ( props: JustifyContentControlProps ) => {
	return (
		<LayoutControl>
			<JustifyContentUI { ...props } isToolbar />
		</LayoutControl>
	);
};

/**
 * @see https://github.com/WordPress/gutenberg/blob/HEAD/packages/block-editor/src/components/justify-content-control/README.md
 */
export { JustifyContentControl, JustifyToolbar };
