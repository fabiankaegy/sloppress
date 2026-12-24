import { describe, expect, it } from 'vitest';
import { getFolders } from '../get-folders';

const FILES = [
	{ name: 'acme.php', path: 'acme/acme.php' },
	{
		name: 'includes',
		files: [
			{
				name: 'admin',
				files: [
					{ name: 'page.php', path: 'acme/includes/admin/page.php' },
				],
			},
			{ name: 'acme.php', path: 'acme/includes/acme.php' },
		],
	},
];

describe( 'getFolders', () => {
	it.each( [
		[ 'acme/acme.php', [] ],
		[ 'acme/includes/acme.php', [ 'includes/' ] ],
		[ 'acme/includes/admin/page.php', [ 'includes/', 'includes/admin/' ] ],
		[ 'acme/missing.php', undefined ],
	] )( 'finds the folders around %s', ( path, folders ) => {
		expect( getFolders( FILES, path ) ).toEqual( folders );
	} );
} );
