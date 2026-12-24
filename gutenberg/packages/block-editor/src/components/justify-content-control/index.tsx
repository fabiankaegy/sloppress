import { privateApis } from '@wordpress/components';
import { _x } from '@wordpress/i18n';
import LayoutControl from '../block-editing-mode/layout-control';
import JustifyContentUI from './ui';
import { unlock } from '../../lock-unlock';
import type { JustifyContentControlProps } from './types';

const { MenuEntry } = unlock( privateApis );

const JustifyContentControl = ( props: JustifyContentControlProps ) => {
	return (
		<LayoutControl>
			<MenuEntry
				section="layout"
				label={ _x( 'Justification', 'layout setting' ) }
			>
				<JustifyContentUI { ...props } isToolbar={ false } />
			</MenuEntry>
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
