import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { SlotFillProvider } from '@wordpress/components';
import { useViewportMatch } from '@wordpress/compose';
import { seen } from '@wordpress/icons';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components
	Menu,
} from '@wordpress/ui';
import PluginHeaderToggle from '../';

vi.mock( import( '@wordpress/compose' ), async ( importOriginal ) => {
	return {
		...( await importOriginal() ),
		useViewportMatch: vi.fn(),
	} as unknown as Awaited< ReturnType< typeof importOriginal > >;
} );

const labels = [ 'One', 'Two', 'Three', 'Four' ];
const onChange = vi.fn();

function renderToggles() {
	render(
		<SlotFillProvider>
			<PluginHeaderToggle.Slot />
			<Menu.Root>
				<Menu.Trigger>Options</Menu.Trigger>
				<Menu.Popup>
					<PluginHeaderToggle.MenuSlot />
				</Menu.Popup>
			</Menu.Root>
			{ labels.map( ( label, index ) => (
				<PluginHeaderToggle
					key={ label }
					icon={ seen }
					isPressed={ index === 0 }
					label={ label }
					onChange={ onChange }
				/>
			) ) }
		</SlotFillProvider>
	);
}

describe( 'PluginHeaderToggle', () => {
	beforeEach( () => {
		onChange.mockClear();
		vi.mocked( useViewportMatch ).mockReturnValue( true );
	} );

	it( 'shows three buttons, and passes the new state', async () => {
		renderToggles();
		expect( screen.getByRole( 'button', { name: 'Three' } ) ).toBeVisible();
		expect(
			screen.queryByRole( 'button', { name: 'Four' } )
		).not.toBeInTheDocument();

		await userEvent.click(
			screen.getByRole( 'button', { pressed: true } )
		);
		expect( onChange ).toHaveBeenLastCalledWith( false );
		await userEvent.click( screen.getByRole( 'button', { name: 'Two' } ) );
		expect( onChange ).toHaveBeenLastCalledWith( true );
	} );

	it( 'lists all toggles in the options menu, also on phones', async () => {
		vi.mocked( useViewportMatch ).mockReturnValue( false );
		renderToggles();
		expect( screen.getAllByRole( 'button' ) ).toHaveLength( 1 );

		await userEvent.click( screen.getByRole( 'button' ) );
		expect( await screen.findAllByRole( 'menuitemcheckbox' ) ).toHaveLength(
			4
		);
		await userEvent.click(
			screen.getByRole( 'menuitemcheckbox', { name: 'Four' } )
		);
		expect( onChange ).toHaveBeenLastCalledWith( true );
	} );
} );
