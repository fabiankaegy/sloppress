import { describe, expect, it } from 'vitest';
import { getScreenURL } from '../get-screen-url';

const get = ( args: Parameters< typeof getScreenURL >[ 1 ] ) =>
	getScreenURL( 'site-editor.php', args );

describe( 'getScreenURL()', () => {
	it( 'returns the screen that has a part of the Site Editor', () => {
		expect( get( { p: '/template' } ) ).toBe( 'themes.php?page=templates' );
		expect( get( { p: '/navigation' } ) ).toBe(
			'themes.php?page=navigation'
		);
		expect( get( { p: '/pattern' } ) ).toBe( 'themes.php?page=patterns' );
		expect( get( { p: '/pattern', postType: 'wp_template_part' } ) ).toBe(
			'themes.php?page=templates&type=wp_template_part'
		);
		// The Style Book opens on its own where it helps.
		expect( get( { p: '/styles', preview: 'stylebook' } ) ).toBe(
			'themes.php?page=styles'
		);
		expect( get( { p: '/styles', section: '/css' } ) ).toBe(
			'themes.php?page=styles&section=%2Fcss'
		);
	} );

	it( 'returns the editor of an item', () => {
		expect( get( { p: '/page/12', canvas: 'edit' } ) ).toBe(
			'post.php?post=12&action=edit'
		);
		expect( get( { p: '/wp_template/theme//home' } ) ).toBe(
			'post.php?post_type=wp_template&template=theme%2F%2Fhome&action=edit'
		);
	} );
} );
