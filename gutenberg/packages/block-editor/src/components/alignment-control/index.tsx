import { privateApis } from '@wordpress/components';
import { __, _x, isRTL } from '@wordpress/i18n';
import LayoutControl from '../block-editing-mode/layout-control';
import AlignmentUI from './ui';
import { unlock } from '../../lock-unlock';
import type { AlignmentControlProps } from './types';

const { MenuEntry } = unlock( privateApis );

// The heading above them says that they align something.
const LEFT = _x( 'Left', 'text alignment' );
const RIGHT = _x( 'Right', 'text alignment' );
const SHORT_LABELS = {
	[ __( 'Align text left' ) ]: LEFT,
	[ __( 'Align text center' ) ]: _x( 'Center', 'text alignment' ),
	[ __( 'Align text right' ) ]: RIGHT,
	[ __( 'Justify text' ) ]: _x( 'Justify', 'text alignment' ),
};

const getDefault = () => ( isRTL() ? RIGHT : LEFT );

const AlignmentControl = ( props: AlignmentControlProps ) => {
	return (
		<LayoutControl>
			<MenuEntry
				section="align"
				label={ _x( 'Text', 'what to align' ) }
				// The same default as the icon of the button.
				value={ props.value ? undefined : getDefault() }
				optionLabels={ SHORT_LABELS }
			>
				<AlignmentUI { ...props } isToolbar={ false } />
			</MenuEntry>
		</LayoutControl>
	);
};

const AlignmentToolbar = ( props: AlignmentControlProps ) => {
	return (
		<LayoutControl>
			<AlignmentUI { ...props } isToolbar />
		</LayoutControl>
	);
};

/**
 * @see https://github.com/WordPress/gutenberg/blob/HEAD/packages/block-editor/src/components/alignment-control/README.md
 */
export { AlignmentControl, AlignmentToolbar };
