import { describe, expect, it } from 'vitest';
import type { Row } from '../../admin-screen/types';
import { addUploads } from '../upload-rows';
import type { Upload } from '../use-uploads';

const row = ( id: string ) => ( { id } ) as Row;
const upload = ( id: number, values: Partial< Upload > = {} ) =>
	( {
		id,
		file: { name: `${ id }.jpg`, type: 'image/jpeg' },
		progress: 0,
		...values,
	} ) as Upload;
const attachment = ( id: number ) => ( { id } ) as Upload[ 'attachment' ];
const getIds = ( rows: string[], uploads: Upload[] ) =>
	addUploads( rows.map( row ), uploads ).map( ( { id } ) => id );

describe( 'addUploads', () => {
	it( 'has the newest file first, like the library', () => {
		expect( getIds( [ '7' ], [ upload( 1 ), upload( 2 ) ] ) ).toEqual( [
			'upload-2',
			'upload-1',
			'7',
		] );
	} );

	it( 'keeps the places when the server has the files', () => {
		const uploads = [
			upload( 1, { attachment: attachment( 8 ) } ),
			upload( 2, { problem: 'No' } ),
			upload( 3, { attachment: attachment( 9 ) } ),
		];
		expect( getIds( [ '7' ], uploads ) ).toEqual( [
			'upload-3',
			'upload-2',
			'upload-1',
			'7',
		] );
		expect( getIds( [ '9', '8', '7' ], uploads ) ).toEqual( [
			'9',
			'upload-2',
			'8',
			'7',
		] );
	} );

	it( 'does not bring back a file that is gone', () => {
		expect(
			getIds(
				[ '7' ],
				[ upload( 1, { attachment: attachment( 8 ), isListed: true } ) ]
			)
		).toEqual( [ '7' ] );
	} );
} );
