import { beforeEach, describe, expect, it } from 'vitest';
import { getLinkedScreen, getScreen, setCurrentMenuItem } from '../admin-menu';

const settings = {
	basePath: '/site/wp-admin',
	screens: [ '/edit.php', '/edit.php?post_type=page' ],
	files: {
		'/users.php': [],
		'/comment.php': [ 'editcomment' ],
		'/post.php': [ 'edit' ],
	},
	removableArgs: [],
};

function getLink( href: string, target = '' ) {
	const link = document.createElement( 'a' );
	link.href = href;
	link.target = target;
	return link;
}

describe( 'getLinkedScreen', () => {
	it.each( [
		[ '/site/wp-admin/edit.php', '/edit.php' ],
		[
			'/site/wp-admin/edit.php?post_type=page',
			'/edit.php?post_type=page',
		],
	] )( 'finds the screen of %s', ( href, screen ) => {
		expect( getLinkedScreen( getLink( href ), settings ) ).toBe( screen );
	} );

	it.each( [
		[ 'another screen', '/site/wp-admin/upload.php' ],
		[
			'a post type that is not in the app',
			'/site/wp-admin/edit.php?post_type=book',
		],
		[ 'the editor', '/site/wp-admin/post.php?post=1&action=edit' ],
		[ 'a filter', '/site/wp-admin/edit.php?cat=3' ],
		[ 'another folder', '/wp-admin/edit.php' ],
		[ 'another site', 'https://example.org/site/wp-admin/edit.php' ],
	] )( 'leaves a link to %s alone', ( _, href ) => {
		expect( getLinkedScreen( getLink( href ), settings ) ).toBeUndefined();
	} );

	it( 'finds the screen of a file, which is not in the editor', () => {
		const link = getLink(
			'/site/wp-admin/post.php?post=1&action=edit&post_type=attachment'
		);
		expect( getLinkedScreen( link, settings ) ).toBeDefined();
	} );

	it( 'leaves a link that opens a new tab alone', () => {
		expect(
			getLinkedScreen(
				getLink( '/site/wp-admin/edit.php', '_blank' ),
				settings
			)
		).toBeUndefined();
	} );
} );

describe( 'getScreen', () => {
	it.each( [
		[ '/edit.php?post_status=draft&paged=2', '/edit.php' ],
		[ '/edit.php?post_type=post', '/edit.php' ],
		[ '/edit.php?s=tea&post_type=page', '/edit.php?post_type=page' ],
	] )( 'returns the screen of %s', ( url, screen ) => {
		expect( getScreen( url ) ).toBe( screen );
	} );
} );

describe( 'setCurrentMenuItem', () => {
	let menu: HTMLElement;

	beforeEach( () => {
		// The markup of `_wp_menu_output()`, on the Posts screen.
		menu = document.createElement( 'ul' );
		menu.innerHTML = `
			<li class="wp-has-submenu wp-has-current-submenu wp-menu-open menu-top" id="posts">
				<a href="/site/wp-admin/edit.php" class="wp-has-submenu wp-has-current-submenu wp-menu-open menu-top">Posts</a>
				<ul class="wp-submenu">
					<li class="current"><a href="/site/wp-admin/edit.php" class="current" aria-current="page">All Posts</a></li>
					<li><a href="/site/wp-admin/post-new.php">Add Post</a></li>
				</ul>
			</li>
			<li class="wp-has-submenu wp-not-current-submenu menu-top" id="pages">
				<a href="/site/wp-admin/edit.php?post_type=page" class="wp-has-submenu wp-not-current-submenu menu-top">Pages</a>
				<ul class="wp-submenu">
					<li><a href="/site/wp-admin/edit.php?post_type=page">All Pages</a></li>
				</ul>
			</li>`;
	} );

	it( 'moves the current classes and attributes to the new screen', () => {
		setCurrentMenuItem( menu, '/edit.php?post_type=page', settings );

		expect( menu.querySelector( '#posts' ) ).toHaveClass(
			'wp-not-current-submenu'
		);
		expect( menu.querySelector( '#posts' ) ).not.toHaveClass(
			'wp-has-current-submenu',
			'wp-menu-open'
		);
		expect( menu.querySelector( '#pages' ) ).toHaveClass(
			'wp-has-current-submenu',
			'wp-menu-open'
		);
		expect( menu.querySelector( '#pages' ) ).not.toHaveClass(
			'wp-not-current-submenu'
		);

		const current = menu.querySelectorAll( '[aria-current="page"]' );
		expect( current ).toHaveLength( 1 );
		expect( current[ 0 ] ).toHaveTextContent( 'All Pages' );
		expect( current[ 0 ].parentElement ).toHaveClass( 'current' );
	} );

	it( 'restores the markup of WordPress on the way back', () => {
		const before = menu.innerHTML;
		setCurrentMenuItem( menu, '/edit.php?post_type=page', settings );
		setCurrentMenuItem( menu, '/edit.php', settings );

		expect( menu.querySelector( '#posts' ) ).toHaveClass(
			'wp-has-current-submenu',
			'wp-menu-open'
		);
		expect(
			menu.querySelector( '#posts .wp-submenu .current a' )
		).toHaveAttribute( 'aria-current', 'page' );
		expect( menu.querySelectorAll( 'a' ) ).toHaveLength(
			before.match( /<a /g )!.length
		);
	} );

	it( 'does not change the menu for a screen without a menu item', () => {
		const before = menu.innerHTML;
		setCurrentMenuItem( menu, '/edit.php?post_type=book', settings );
		expect( menu.innerHTML ).toBe( before );
	} );
} );
