import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useSelect } from '@wordpress/data';
import RevisionFieldsDiffPanel from '../';

vi.mock( '@wordpress/data/src/components/use-select', () => ( {
	default: vi.fn(),
} ) );
vi.mock( '../../post-fields', () => {
	const fields = [ { id: 'meta.client', label: 'Client' } ];
	return { default: () => fields };
} );

describe( 'RevisionFieldsDiffPanel', () => {
	const setUp = (
		meta: Record< string, unknown >,
		previousMeta?: Record< string, unknown >
	) => {
		vi.mocked( useSelect ).mockReturnValue( {
			revision: { meta },
			previousRevision: previousMeta && { meta: previousMeta },
			postType: 'project',
		} );
		render( <RevisionFieldsDiffPanel /> );
	};

	beforeEach( () => vi.mocked( useSelect ).mockReset() );

	it( 'shows a field with its label at once, and other meta with its key in a closed panel', async () => {
		setUp(
			{ client: 'Studio', footnotes: 'New' },
			{ client: 'Atomic', footnotes: 'Old' }
		);
		expect( screen.getByText( 'Client' ) ).toBeVisible();
		expect( screen.getByText( 'Studio' ) ).toBeVisible();
		expect( screen.queryByText( 'footnotes' ) ).not.toBeInTheDocument();
		await userEvent.click( screen.getByRole( 'button', { name: 'Meta' } ) );
		expect( screen.getByText( 'footnotes' ) ).toBeVisible();
	} );

	it( 'leaves out a field that one of the revisions does not know', () => {
		setUp( { client: 'Studio' }, {} );
		expect( screen.queryByText( 'Client' ) ).not.toBeInTheDocument();
		setUp( {}, { client: 'Studio' } );
		expect( screen.queryByText( 'Client' ) ).not.toBeInTheDocument();
	} );
} );
