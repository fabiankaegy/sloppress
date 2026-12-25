import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {
	afterEach,
	beforeEach,
	describe,
	expect,
	it,
	vi,
	type Mock,
} from 'vitest';
import type { ComponentProps } from 'react';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import { privateApis as coreDataPrivateApis } from '@wordpress/core-data';
import { store as preferencesStore } from '@wordpress/preferences';
import { MediaUploadModal } from '../index';
import { unlock } from '../../../lock-unlock';

globalThis.wpVitest.mockMatchMedia();
globalThis.wpVitest.mockResizeObserver();

// jsdom has no layout and no URLs for files.
Element.prototype.scrollIntoView = vi.fn();
URL.createObjectURL = vi.fn( () => 'blob:preview' );
URL.revokeObjectURL = vi.fn();

vi.mock( import( '@wordpress/core-data' ), async () => {
	const { __dangerousOptInToUnstableAPIsOnlyForCoreModules } =
		await import( '@wordpress/private-apis' );
	const { lock } = __dangerousOptInToUnstableAPIsOnlyForCoreModules(
		'I acknowledge private features are not for use in themes or plugins and doing so will break in the next version of WordPress.',
		'@wordpress/core-data'
	);
	const privateApis = {};
	lock( privateApis, { useEntityRecordsWithPermissions: vi.fn() } );
	return {
		privateApis,
		store: { name: 'core' },
	} as unknown as typeof import( '@wordpress/core-data' );
} );

const useRecords = unlock( coreDataPrivateApis )
	.useEntityRecordsWithPermissions as Mock;

const getRecord = ( id: number, title: string, update = true ) => ( {
	id,
	title: { raw: title, rendered: title },
	caption: { raw: '', rendered: '' },
	description: { raw: '', rendered: '' },
	media_type: 'image',
	mime_type: 'image/png',
	media_details: {},
	source_url: `https://example.com/${ id }.png`,
	alt_text: `${ title } in the garden`,
	permissions: { update },
} );

const saveEntityRecord = vi.fn();

function open( props: Partial< ComponentProps< typeof MediaUploadModal > > ) {
	const registry = createRegistry();
	registry.register( preferencesStore );
	registry.registerStore( 'core', {
		reducer: ( state = {} ) => state,
		actions: {
			saveEntityRecord:
				( ...args: unknown[] ) =>
				() =>
					saveEntityRecord( ...args ),
		},
		selectors: {
			getPostType: () => undefined,
			getTaxonomies: () => [],
		},
	} );
	const onSelect = vi.fn();
	render(
		<RegistryProvider value={ registry }>
			<MediaUploadModal isOpen onSelect={ onSelect } { ...props } />
		</RegistryProvider>
	);
	return { onSelect, user: userEvent.setup() };
}

const getCard = ( name: string | RegExp ) =>
	within( screen.getByRole( 'listbox' ) ).getByRole( 'option', { name } );

/** Ariakit checks the layout to validate virtual focus, and jsdom has none. */
const expectLayoutWarning = () =>
	expect( console ).toHaveWarnedWith(
		'A composite widget with `virtualFocus` enabled requires a focusable composite element. Set the `focusable` prop to `true` or the `virtualFocus` option to `false`.'
	);

const png = new File( [ 'x' ], 'bird.png', { type: 'image/png' } );

/**
 * Adds a file with the button of the dialog.
 *
 * @param user The user.
 * @param file The file.
 */
const addFile = ( user: ReturnType< typeof userEvent.setup >, file = png ) =>
	user.upload( screen.getByTestId( 'form-file-upload-input' ), file );

describe( 'The media dialog', () => {
	beforeEach( () => {
		saveEntityRecord.mockResolvedValue( {} );
		useRecords.mockReturnValue( {
			records: [
				getRecord( 1, 'Cat' ),
				getRecord( 2, 'Dog' ),
				getRecord( 3, 'Fox', false ),
			],
			isResolving: false,
			totalItems: 3,
			totalPages: 1,
		} );
	} );

	afterEach( () => {
		vi.clearAllMocks();
	} );

	it( 'inserts several files in the order in which they were chosen', async () => {
		const { onSelect, user } = open( { multiple: true, gallery: true } );
		await user.click( getCard( 'Dog' ) );
		await user.click( getCard( 'Cat' ) );
		expect( getCard( 'Dog, 1 of 2 selected' ) ).toBeVisible();
		expect( getCard( 'Cat, 2 of 2 selected' ) ).toBeVisible();

		await user.click(
			screen.getByRole( 'button', { name: 'Create gallery' } )
		);
		await waitFor( () => expect( onSelect ).toHaveBeenCalled() );
		expect(
			onSelect.mock.calls[ 0 ][ 0 ].map( ( { id }: any ) => id )
		).toEqual( [ 2, 1 ] );
		expectLayoutWarning();
	} );

	it( 'inserts a file with a double click', async () => {
		const { onSelect, user } = open( {} );
		await user.dblClick( getCard( 'Dog' ) );
		await waitFor( () =>
			expect( onSelect ).toHaveBeenCalledWith(
				expect.objectContaining( { id: 2 } )
			)
		);
		expectLayoutWarning();
	} );

	it( 'saves the alternative text when someone leaves it, and says when that failed', async () => {
		saveEntityRecord.mockRejectedValueOnce( new Error( 'Offline' ) );
		const { user } = open( {} );
		await user.click( getCard( 'Cat' ) );
		const field = screen.getByRole( 'textbox', {
			name: 'Alternative text',
		} );
		await user.clear( field );
		await user.type( field, 'A cat' );
		expect( saveEntityRecord ).not.toHaveBeenCalled();
		await user.click( screen.getByRole( 'searchbox' ) );
		expect( saveEntityRecord ).toHaveBeenCalledWith(
			'postType',
			'attachment',
			{ id: 1, alt_text: 'A cat' },
			{ throwOnError: true }
		);

		expect( await screen.findByRole( 'alert' ) ).toHaveTextContent(
			'The texts could not be saved.'
		);
		await user.click( screen.getByRole( 'button', { name: 'Try again' } ) );
		await waitFor( () =>
			expect( screen.queryByRole( 'alert' ) ).not.toBeInTheDocument()
		);
		expect( saveEntityRecord ).toHaveBeenCalledTimes( 2 );
		expectLayoutWarning();
	} );

	it( 'shows texts instead of fields to someone who cannot edit the file', async () => {
		const { user } = open( {} );
		await user.click( getCard( 'Fox' ) );
		expect( screen.getByText( 'Fox in the garden' ) ).toBeVisible();
		expect(
			screen.queryByRole( 'textbox', { name: 'Alternative text' } )
		).not.toBeInTheDocument();
		expectLayoutWarning();
	} );

	it( 'shows an upload at once, and inserts it when the server has it', async () => {
		let finish = () => {};
		const onUpload = vi.fn( ( { onSuccess }: any ) => {
			finish = () =>
				onSuccess( [
					{ id: 9, url: 'https://example.com/9.png', alt: '' },
				] );
		} );
		const { onSelect, user } = open( { onUpload } );
		await addFile( user );
		expect( getCard( /bird\.png/ ) ).toHaveAttribute(
			'aria-selected',
			'true'
		);
		await user.type(
			screen.getByRole( 'textbox', { name: 'Alternative text' } ),
			'A bird'
		);
		await user.click( screen.getByRole( 'button', { name: 'Select' } ) );
		expect( onSelect ).not.toHaveBeenCalled();

		act( finish );
		await waitFor( () =>
			expect( onSelect ).toHaveBeenCalledWith(
				expect.objectContaining( { id: 9, alt: 'A bird' } )
			)
		);
		expect( saveEntityRecord ).toHaveBeenCalledWith(
			'postType',
			'attachment',
			{ id: 9, alt_text: 'A bird' },
			{ throwOnError: true }
		);
	} );

	it( 'keeps an upload that failed, with the reason', async () => {
		const onUpload = vi.fn( ( { onError }: any ) =>
			onError( new Error( 'The file is too large.' ) )
		);
		const { onSelect, user } = open( { onUpload } );
		await addFile( user );
		expect( await screen.findByText( 'Not uploaded' ) ).toBeVisible();
		expect(
			screen.getAllByText( 'The file is too large.' )[ 0 ]
		).toBeVisible();

		await user.click( screen.getByRole( 'button', { name: 'Select' } ) );
		expect( onSelect ).not.toHaveBeenCalled();

		await user.click( screen.getByRole( 'button', { name: 'Try again' } ) );
		expect( onUpload ).toHaveBeenCalledTimes( 2 );
		await user.click( screen.getByRole( 'button', { name: 'Remove' } ) );
		expect( screen.queryByText( 'Not uploaded' ) ).not.toBeInTheDocument();
	} );
} );
