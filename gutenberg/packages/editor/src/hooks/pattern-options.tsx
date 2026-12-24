import { addFilter } from '@wordpress/hooks';
import { privateApis as patternsPrivateApis } from '@wordpress/patterns';
import { createHigherOrderComponent } from '@wordpress/compose';
import { useBlockEditingMode } from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
import { store as editorStore } from '../store';
import { unlock } from '../lock-unlock';
import type { BlockEditComponent, HookBlockEditProps } from './types';

const { PatternOptionsControls, PATTERN_TYPES, PATTERN_SYNC_TYPES } =
	unlock( patternsPrivateApis );

function PatternControls( { clientId, name, attributes }: HookBlockEditProps ) {
	const blockEditingMode = useBlockEditingMode();
	const isEditingSyncedPattern = useSelect( ( select ) => {
		const { getCurrentPostType, getEditedPostAttribute } =
			select( editorStore );
		const meta = getEditedPostAttribute( 'meta' ) as
			{ wp_pattern_sync_status?: string } | undefined;
		return (
			getCurrentPostType() === PATTERN_TYPES.user &&
			meta?.wp_pattern_sync_status !== PATTERN_SYNC_TYPES.unsynced &&
			getEditedPostAttribute( 'wp_pattern_sync_status' ) !==
				PATTERN_SYNC_TYPES.unsynced
		);
	}, [] );

	if ( ! isEditingSyncedPattern || blockEditingMode !== 'default' ) {
		return null;
	}

	return (
		<PatternOptionsControls
			clientId={ clientId }
			name={ name }
			attributes={ attributes }
		/>
	);
}

/**
 * Adds controls to define the overrides, options, and slots of a synced pattern, while
 * someone edits the pattern itself.
 */
const withPatternOptions = createHigherOrderComponent(
	( BlockEdit: BlockEditComponent ) => ( props: HookBlockEditProps ) => (
		<>
			<BlockEdit key="edit" { ...props } />
			{ props.isSelected && <PatternControls { ...props } /> }
		</>
	),
	'withPatternOptions'
);

addFilter(
	'editor.BlockEdit',
	'core/editor/with-pattern-options',
	withPatternOptions
);
