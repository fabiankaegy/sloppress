import { beforeEach, describe, expect, it, vi } from 'vitest';
import { route } from '../route';

const { getPostType, getEntityRecord } = vi.hoisted( () => ( {
	getPostType: vi.fn(),
	getEntityRecord: vi.fn(),
} ) );

vi.mock( import( '@wordpress/data' ), async ( importOriginal ) => ( {
	...( await importOriginal() ),
	resolveSelect: ( () => ( { getPostType, getEntityRecord } ) ) as any,
} ) );

const open = ( type: string, id: string ) =>
	route.beforeLoad( { params: { type, '*': id } } );

describe( 'post-edit route', () => {
	beforeEach( () => {
		getPostType.mockReset().mockResolvedValue( {} );
		getEntityRecord.mockReset().mockResolvedValue( {} );
	} );

	it( 'opens a synced pattern from a file by its slug', async () => {
		await expect(
			open( 'wp_block', 'theme%2Fhero' )
		).resolves.toBeUndefined();
		expect( getEntityRecord ).toHaveBeenCalledWith(
			'postType',
			'wp_block',
			'theme/hero'
		);
	} );

	it( 'is not found for a pattern that does not exist', async () => {
		getEntityRecord.mockRejectedValue( { status: 404 } );

		await expect( open( 'wp_block', 'theme/gone' ) ).rejects.toMatchObject(
			{ isNotFound: true }
		);
	} );

	it( 'only opens other posts by their ID', async () => {
		await expect( open( 'page', '12' ) ).resolves.toBeUndefined();
		await expect( open( 'page', 'about' ) ).rejects.toMatchObject( {
			isNotFound: true,
		} );
	} );
} );
