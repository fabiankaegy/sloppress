import { expect, it } from 'vitest';
import { render, screen, within } from '@testing-library/react';
import { SlotFillProvider } from '@wordpress/components';
import PluginDocumentBadge from '../';

it( 'shows the badges of all plugins in the bar and in the sidebar', () => {
	render(
		<SlotFillProvider>
			<div data-testid="bar">
				<PluginDocumentBadge.BarSlot />
			</div>
			<div data-testid="card">
				<PluginDocumentBadge.CardSlot />
			</div>
			<PluginDocumentBadge>Members only</PluginDocumentBadge>
			<PluginDocumentBadge intent="medium">
				Translation outdated
			</PluginDocumentBadge>
		</SlotFillProvider>
	);

	for ( const place of [ 'bar', 'card' ] ) {
		const { getByText } = within( screen.getByTestId( place ) );
		expect( getByText( 'Members only' ) ).toBeVisible();
		expect( getByText( 'Translation outdated' ) ).toBeVisible();
	}
} );
