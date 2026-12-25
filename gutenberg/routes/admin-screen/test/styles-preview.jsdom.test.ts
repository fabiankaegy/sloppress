import { describe, expect, it } from 'vitest';
import { keepPreview } from '../site-frame';

const PREVIEW =
	'https://example.org/?wp-styles-preview=1&wp_theme_preview=twenty';

function follow( href: string ) {
	const doc = new DOMParser().parseFromString(
		`<base href="https://example.org/news/"><a href="${ href }" target="_blank">Link</a>`,
		'text/html'
	);
	keepPreview( doc, PREVIEW );
	return doc.querySelector( 'a' )!.getAttribute( 'href' );
}

describe( 'keepPreview()', () => {
	it( 'keeps the arguments of the preview on links to the site', () => {
		expect( follow( '/about/?a=1#team' ) ).toBe(
			'https://example.org/about/?a=1&wp-styles-preview=1&wp_theme_preview=twenty#team'
		);
		expect( follow( 'post' ) ).toContain(
			'/news/post?wp-styles-preview=1'
		);
	} );

	it.each( [
		'https://example.net/',
		'/wp-admin/post.php?post=1&action=edit',
		'/wp-login.php',
		'mailto:me@example.org',
	] )( 'does not follow %s', ( href ) => {
		expect( follow( href ) ).toBeNull();
	} );
} );
