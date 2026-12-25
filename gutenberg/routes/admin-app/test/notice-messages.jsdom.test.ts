import { beforeEach, describe, expect, it, vi } from 'vitest';
import { getUndoUrl, sendUndo } from '../notice-messages';
import { fetchAdmin, RequestError } from '../requests';

vi.mock( '../requests', async ( importOriginal ) => ( {
	...( await importOriginal< object >() ),
	fetchAdmin: vi.fn(),
} ) );

const LIST = '/wp-admin/edit.php';
const href = getUndoUrl(
	`${ LIST }?action=untrash&_wpnonce=aaaaaaaaaa&ids=1`,
	LIST
);

describe( 'sendUndo', () => {
	const getList = vi.mocked( fetchAdmin );
	beforeEach( () => getList.mockReset() );

	const expired = new RequestError( 'The link has expired.', 403 );

	it.each( [
		`"bulkUrl":"http://localhost${ LIST }?post_type=book&_wpnonce=bbbbbbbbbb"`,
		'"fields":[["post_type","post"],["_wpnonce","bbbbbbbbbb"]]',
	] )( 'takes the current nonce from the list: %s', async ( html ) => {
		getList.mockResolvedValue( new Response( html ) );
		const send = vi.fn().mockRejectedValueOnce( expired );
		await sendUndo( href, send );
		expect( getList ).toHaveBeenCalledWith( LIST );
		expect( send ).toHaveBeenLastCalledWith(
			href.replace( 'aaaaaaaaaa', 'bbbbbbbbbb' )
		);
	} );

	it( 'does not try again when the nonce is not the reason', async () => {
		getList.mockImplementation(
			async () => new Response( '[["_wpnonce","aaaaaaaaaa"]]' )
		);
		for ( const error of [ expired, new RequestError( 'Offline' ) ] ) {
			const send = vi.fn().mockRejectedValue( error );
			await expect( sendUndo( href, send ) ).rejects.toBe( error );
			expect( send ).toHaveBeenCalledTimes( 1 );
		}
	} );
} );
