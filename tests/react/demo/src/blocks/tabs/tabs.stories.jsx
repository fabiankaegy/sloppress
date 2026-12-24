import { expect } from 'storybook/test';
import { Block } from '@sloppress/storybook';
import Card from '../card/view';
import Tab from '../tab/view';
import Tabs from './view';

export default { component: Tabs };

export const WithCards = {
	render: () => (
		<Tabs align="wide">
			<Tab title="Studio">
				<Card title="Drawn by hand" isFeatured>
					<Block name="core/paragraph" content="Every line." />
				</Card>
			</Tab>
			<Tab title="Workshop">
				<Card title="Built to last" />
			</Tab>
		</Tabs>
	),
	async play( { canvas, userEvent } ) {
		await userEvent.click( canvas.getByRole( 'tab', { name: 'Workshop' } ) );
		await expect( canvas.getByRole( 'tab', { name: 'Workshop' } ) ).toHaveAttribute( 'aria-selected', 'true' );
		await expect( canvas.getByRole( 'heading', { name: 'Built to last' } ) ).toBeVisible();
	},
};
