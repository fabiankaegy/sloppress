import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { SlotFillProvider } from '@wordpress/components';
import { useViewportMatch } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components
	Menu,
} from '@wordpress/ui';
import PluginPublishAction, { useIsPublishButtonReplaced } from '../';

vi.mock( import( '@wordpress/data' ), async ( importOriginal ) => {
	return {
		...( await importOriginal() ),
		useSelect: vi.fn(),
	} as Awaited< ReturnType< typeof importOriginal > >;
} );

vi.mock( import( '@wordpress/compose' ), async ( importOriginal ) => {
	return {
		...( await importOriginal() ),
		useViewportMatch: vi.fn(),
	} as unknown as Awaited< ReturnType< typeof importOriginal > >;
} );

function Header() {
	return (
		<>
			<PluginPublishAction.Slot />
			{ ! useIsPublishButtonReplaced() && <button>Publish</button> }
		</>
	);
}

describe( 'PluginPublishAction', () => {
	beforeEach( () => {
		vi.mocked( useViewportMatch ).mockReturnValue( false );
	} );

	it( 'renders a button next to the publish button', async () => {
		vi.mocked( useSelect ).mockReturnValue( true );
		const onClick = vi.fn();
		render(
			<SlotFillProvider>
				<Header />
				<PluginPublishAction onClick={ onClick }>
					Request changes
				</PluginPublishAction>
			</SlotFillProvider>
		);

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Request changes' } )
		);
		expect( onClick ).toHaveBeenCalledTimes( 1 );
		expect(
			screen.getByRole( 'button', { name: 'Publish' } )
		).toBeVisible();
	} );

	it( 'replaces the publish button only while it is rendered', () => {
		vi.mocked( useSelect ).mockReturnValue( true );
		const ui = ( isRendered: boolean ) => (
			<SlotFillProvider>
				<Header />
				{ isRendered && (
					<PluginPublishAction replacesPublishButton>
						Submit for review
					</PluginPublishAction>
				) }
			</SlotFillProvider>
		);
		const { rerender } = render( ui( true ) );
		expect(
			screen.getByRole( 'button', { name: 'Submit for review' } )
		).toBeVisible();
		expect(
			screen.queryByRole( 'button', { name: 'Publish' } )
		).not.toBeInTheDocument();

		rerender( ui( false ) );
		expect(
			screen.getByRole( 'button', { name: 'Publish' } )
		).toBeVisible();
	} );

	it( 'moves into the options menu on phones', async () => {
		vi.mocked( useSelect ).mockReturnValue( true );
		vi.mocked( useViewportMatch ).mockReturnValue( true );
		render(
			<SlotFillProvider>
				<Header />
				<Menu.Root defaultOpen>
					<Menu.Popup>
						<PluginPublishAction.MenuSlot />
					</Menu.Popup>
				</Menu.Root>
				<PluginPublishAction>Request changes</PluginPublishAction>
			</SlotFillProvider>
		);

		expect(
			await screen.findByRole( 'menuitem', { name: 'Request changes' } )
		).toBeInTheDocument();
		expect(
			screen.queryByRole( 'button', { name: 'Request changes' } )
		).not.toBeInTheDocument();
	} );

	it( 'moves into the options menu when the header has a button already', async () => {
		vi.mocked( useSelect ).mockReturnValue( true );
		render(
			<SlotFillProvider>
				<Header />
				<Menu.Root defaultOpen>
					<Menu.Popup>
						<PluginPublishAction.MenuSlot />
					</Menu.Popup>
				</Menu.Root>
				<PluginPublishAction>Request changes</PluginPublishAction>
				<PluginPublishAction>Archive</PluginPublishAction>
			</SlotFillProvider>
		);

		expect(
			await screen.findByRole( 'menuitem', { name: 'Archive' } )
		).toBeInTheDocument();
		expect( screen.getAllByRole( 'menuitem' ) ).toHaveLength( 1 );
		expect( screen.getByText( 'Request changes' ) ).toBeInTheDocument();
	} );

	it( 'is disabled while the post cannot be saved', () => {
		vi.mocked( useSelect ).mockReturnValue( false );
		render(
			<SlotFillProvider>
				<Header />
				<PluginPublishAction>Request changes</PluginPublishAction>
			</SlotFillProvider>
		);

		expect(
			screen.getByRole( 'button', { name: 'Request changes' } )
		).toHaveAttribute( 'aria-disabled', 'true' );
	} );
} );
