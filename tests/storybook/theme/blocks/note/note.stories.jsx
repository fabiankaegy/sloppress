import { expect } from 'storybook/test';
import { Block } from '@sloppress/storybook';
import Note from './block.json';

export default {
	component: Note,
	parameters: { siteAndEditor: { intended: { color: 'It is red, so that everybody sees it.' } } },
};

export const Nested = {
	render: () => (
		<Note title="Outside">
			<Note title="Inside" isNew>
				<Block name="core/paragraph" content="A paragraph" />
			</Note>
		</Note>
	),
	async play( { canvas, userEvent } ) {
		await userEvent.click( canvas.getByRole( 'button', { name: 'Clicked 0 times' } ) );
		await expect( await canvas.findByRole( 'button', { name: 'Clicked 1 times' } ) ).toBeVisible();
	},
};
