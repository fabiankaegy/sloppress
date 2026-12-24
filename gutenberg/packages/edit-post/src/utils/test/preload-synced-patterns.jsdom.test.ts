import { describe, expect, it, vi } from 'vitest';
import { resolveSelect } from '@wordpress/data';
import { preloadSyncedPatterns } from '../preload-synced-patterns';

vi.mock( '@wordpress/data', () => ( { resolveSelect: vi.fn() } ) );
vi.mock( '@wordpress/core-data', () => ( { store: 'core' } ) );

const PATTERNS: Record< string, string > = {
	'theme/cards':
		'<!-- wp:group --><div><!-- wp:block {"ref":"theme/card"} /--><!-- wp:block {"ref":"theme/cards"} /--></div><!-- /wp:group -->',
	'theme/card': '<!-- wp:block {"content":{"A":{}},"ref":12} /-->',
	12: '<!-- wp:paragraph --><p>"ref":"text"</p><!-- /wp:paragraph -->',
};

describe( 'preloadSyncedPatterns', () => {
	it( 'loads each pattern once, and the ones inside of them', async () => {
		const getEntityRecord = vi.fn(
			async ( kind: string, name: string, ref: string ) => {
				if ( ! PATTERNS[ ref ] ) {
					throw new Error( 'Not found' );
				}
				return { content: { raw: PATTERNS[ ref ] } };
			}
		);
		vi.mocked( resolveSelect as () => unknown ).mockReturnValue( {
			getEntityRecord,
		} );

		await preloadSyncedPatterns(
			'<!-- wp:block {"ref":"missing/pattern"} /--><!-- wp:block {"ref":"theme/cards"} -->\n<!-- wp:slot {"name":"Cards"} --><!-- wp:block {"ref":"theme/card","options":{"color":"pink"}} /--><!-- /wp:slot -->\n<!-- /wp:block -->'
		);

		expect(
			getEntityRecord.mock.calls.map( ( [ , , ref ] ) => ref )
		).toEqual( [ 'missing/pattern', 'theme/cards', 'theme/card', '12' ] );
	} );
} );
