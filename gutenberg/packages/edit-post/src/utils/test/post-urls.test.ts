import { describe, expect, it } from 'vitest';
import { getPostListURL } from '../post-urls';

describe( 'getPostListURL()', () => {
	it.each( [
		[ 'post', 'edit.php?post_type=post' ],
		[ 'wp_template', 'themes.php?page=templates' ],
		[
			'wp_template_part',
			'themes.php?page=templates&type=wp_template_part',
		],
		[ 'wp_navigation', 'themes.php?page=navigation&menu=5' ],
	] )( 'returns the screen that has a %s', ( postType, url ) => {
		expect( getPostListURL( postType, {}, 5 ) ).toBe( url );
	} );
} );
