import type { Meta, StoryObj } from '@storybook/react-vite';
import { fn } from 'storybook/test';
// @ts-expect-error Vite loads the `?raw` stylesheet as a string, which TypeScript cannot resolve.
import blockLibraryStyles from '@wordpress/block-library/build-style/style.css?raw';
import { registerCoreBlocks } from '@wordpress/block-library';
import { getBlockType } from '@wordpress/blocks';
import BlockPatternsList from '../';
import { ExperimentalBlockEditorProvider } from '../../provider';
import patterns from './fixtures';

const blockEditorSettings = {
	styles: [ { css: blockLibraryStyles } ],
};

const meta = {
	component: BlockPatternsList,
	id: 'blockeditor-blockpatternslist',
	title: 'Editor/Block Editor/BlockPatternsList',
	// The pattern previews render core blocks. Another story may have
	// registered them already, and registering them twice adds their filters
	// twice.
	beforeEach: () => {
		if ( ! getBlockType( 'core/paragraph' ) ) {
			registerCoreBlocks();
		}
	},
} satisfies Meta< typeof BlockPatternsList >;
export default meta;

export const Default: StoryObj< typeof meta > = {
	render: function Template( props ) {
		return (
			<ExperimentalBlockEditorProvider settings={ blockEditorSettings }>
				<BlockPatternsList { ...props } />
			</ExperimentalBlockEditorProvider>
		);
	},
	args: {
		blockPatterns: patterns,
		isDraggable: false,
		label: 'Block patterns story',
		onClickPattern: fn(),
		onHover: fn(),
	},
	argTypes: {
		blockPatterns: { description: 'The patterns to render.' },
		onClickPattern: { type: 'function' },
		onHover: { type: 'function' },
		minColumnWidth: { description: 'The narrowest that a column gets.' },
		isDraggable: {
			description: 'Whether the pattern list item should be draggable.',
		},
	},
	parameters: {
		controls: { expanded: true },
	},
};
