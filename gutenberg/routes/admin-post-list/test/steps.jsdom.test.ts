import { beforeEach, describe, expect, it, vi } from 'vitest';
import {
	removeMessage,
	showMessage,
	updateMessage,
} from '@wordpress/routes-admin-app';
import { hasPendingChanges } from '../../admin-app/requests';
import { runInSteps, STEP } from '../steps';

vi.mock( '@wordpress/routes-admin-app', async () => ( {
	...( await vi.importActual< object >( '../../admin-app/requests' ) ),
	showMessage: vi.fn( () => 'progress' ),
	updateMessage: vi.fn(),
	removeMessage: vi.fn(),
} ) );

const getIds = ( count: number ) =>
	Array.from( { length: count }, ( _, index ) => index + 1 );

const succeed = async ( ids: number[] ) => ( {
	done: ids.length,
	errors: [] as string[],
} );

describe( 'runInSteps', () => {
	beforeEach( () => {
		vi.clearAllMocks();
	} );

	it( 'sends a few items at once, without a message', async () => {
		const run = vi.fn( succeed );
		await runInSteps( [ 1, 2 ], run );
		expect( run.mock.calls ).toEqual( [ [ [ 1, 2 ], false ] ] );
		expect( showMessage ).not.toHaveBeenCalled();
	} );

	it( 'sends many in steps, and does not hold other screens', async () => {
		const ids = getIds( STEP * 2 + 5 );
		const run = vi.fn( async ( someIds: number[] ) => {
			expect( hasPendingChanges() ).toBe( false );
			return succeed( someIds );
		} );
		const { done, ids: sent } = await runInSteps( ids, run );

		expect( done ).toBe( ids.length );
		expect( sent ).toEqual( ids );
		expect( run.mock.calls.flatMap( ( [ part ] ) => part ) ).toEqual( ids );
		expect( vi.mocked( updateMessage ).mock.calls ).toEqual( [
			[ 'progress', '50 of 105 items done…' ],
			[ 'progress', '100 of 105 items done…' ],
		] );
		expect( removeMessage ).toHaveBeenCalledWith( 'progress' );
	} );

	it( 'stops after the step that runs, and says what the server got', async () => {
		const run = vi.fn( async ( someIds: number[] ) => {
			const [ message ] = vi.mocked( showMessage ).mock.calls[ 0 ];
			if ( typeof message !== 'string' ) {
				message.actions?.[ 0 ].onClick?.();
			}
			return succeed( someIds );
		} );
		const ids = getIds( STEP * 3 );
		const { done, ids: sent } = await runInSteps( ids, run );
		expect( run ).toHaveBeenCalledTimes( 1 );
		expect( done ).toBe( STEP );
		expect( sent ).toEqual( ids.slice( 0, STEP ) );
	} );

	it( 'collects the errors, and gives up when nothing works', async () => {
		const run = vi
			.fn()
			.mockResolvedValueOnce( { done: 49, errors: [ 'Locked.' ] } )
			.mockResolvedValue( { done: 0, errors: [ 'No.', 'Locked.' ] } );
		const { done, errors } = await runInSteps( getIds( STEP * 4 ), run );
		expect( run ).toHaveBeenCalledTimes( 2 );
		expect( done ).toBe( 49 );
		expect( errors ).toEqual( [ 'Locked.', 'No.' ] );
	} );

	it( 'takes the message away when the server cannot be reached', async () => {
		const run = vi.fn().mockRejectedValue( new TypeError( 'offline' ) );
		await expect( runInSteps( getIds( STEP + 1 ), run ) ).rejects.toThrow(
			'offline'
		);
		expect( removeMessage ).toHaveBeenCalledWith( 'progress' );
	} );
} );
