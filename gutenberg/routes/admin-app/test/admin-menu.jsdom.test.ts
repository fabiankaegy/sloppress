import { beforeEach, describe, expect, it } from 'vitest';
import {
	canPreload,
	getLinkedPath,
	getScreen,
	setCurrentMenuItem,
} from '../admin-menu';

const settings = {
	basePath: '/site/wp-admin',
	screens: {
		'/comment.php': [ 'editcomment' ],
		'/edit.php': [],
		'/edit.php?post_type=page': [],
		'/edit-tags.php': [],
		'/users.php': [],
	},
};

function getLink( href: string, target = '' ) {
	const link = document.createElement( 'a' );
	link.href = href;
	link.target = target;
	return link;
}

describe( 'getLinkedPath', () => {
	it.each( [
		'/site/wp-admin/edit.php',
		'/site/wp-admin/edit.php?post_type=page',
		'/site/wp-admin/edit.php?post_status=draft&paged=2',
		'/site/wp-admin/edit-tags.php?taxonomy=category',
		'/site/wp-admin/users.php?role=editor',
		'/site/wp-admin/users.php?plugin_filter=1#top',
		'/site/wp-admin/comment.php?action=editcomment&c=3',
	] )( 'returns %s', ( path ) => {
		expect( getLinkedPath( getLink( path ), settings ) ).toBe( path );
	} );

	it.each( [
		[ 'another screen', '/site/wp-admin/upload.php' ],
		[
			'a post type that is not in the app',
			'/site/wp-admin/edit.php?post_type=book',
		],
		[
			'an action that changes something',
			'/site/wp-admin/comment.php?action=trashcomment&c=3',
		],
		[ 'a request with a nonce', '/site/wp-admin/users.php?_wpnonce=a' ],
		[ 'the screen of a plugin', '/site/wp-admin/users.php?page=tools' ],
		[ 'a part of the page', '#top' ],
		[ 'another folder', '/wp-admin/edit.php' ],
		[ 'another site', 'https://example.org/site/wp-admin/edit.php' ],
	] )( 'leaves a link to %s alone', ( _, href ) => {
		expect( getLinkedPath( getLink( href ), settings ) ).toBeUndefined();
	} );

	it( 'leaves a link that opens a new tab alone', () => {
		expect(
			getLinkedPath(
				getLink( '/site/wp-admin/edit.php', '_blank' ),
				settings
			)
		).toBeUndefined();
	} );
} );

describe( 'canPreload', () => {
	it( 'is only true when WordPress has all arguments', () => {
		expect( canPreload( '/wp-admin/edit.php?post_status=draft' ) ).toBe(
			true
		);
		expect( canPreload( '/wp-admin/edit.php?dismiss_hint=1' ) ).toBe(
			false
		);
	} );
} );

describe( 'getScreen', () => {
	it.each( [
		[ '/edit.php?post_status=draft&paged=2', '/edit.php' ],
		[ '/edit.php?post_type=post', '/edit.php' ],
		[ '/edit.php?s=tea&post_type=page', '/edit.php?post_type=page' ],
		[
			'/edit-tags.php?s=tea&taxonomy=category',
			'/edit-tags.php?taxonomy=category',
		],
	] )( 'returns the screen of %s', ( url, screen ) => {
		expect( getScreen( settings.basePath + url, settings ) ).toBe( screen );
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

	it( 'marks the section of a page that is pinned, too', () => {
		menu.insertAdjacentHTML(
			'afterbegin',
			'<li class="menu-top menu-pinned"><a class="menu-top" href="/site/wp-admin/edit.php?post_type=page">All Pages</a></li>'
		);
		setCurrentMenuItem( menu, '/edit.php?post_type=page', settings );

		expect( menu.querySelector( '.wp-has-current-submenu' )?.id ).toBe(
			'pages'
		);
	} );

	it( 'moves the current classes and attributes to the new screen', () => {
		const submenu =
			menu.querySelector< HTMLElement >( '#pages .wp-submenu' )!;
		// It was open next to the menu.
		submenu.style.marginTop = '-80px';
		setCurrentMenuItem( menu, '/edit.php?post_type=page', settings );

		expect( submenu ).toHaveStyle( { marginTop: '' } );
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
