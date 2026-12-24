import { describe, expect, it } from 'vitest';
import { getText } from '../dom';
import { parseListTable } from '../list-table';

function parse( html: string ) {
	const content = document.createElement( 'div' );
	content.innerHTML = html;
	return parseListTable( content );
}

const TABLE = `
<ul class="subsubsub">
	<li class="all"><a href="users.php" class="current" aria-current="page">All <span class="count">(2)</span></a> |</li>
	<li class="author"><a href="users.php?role=author">Author <span class="count">(1)</span></a></li>
</ul>
<form method="get">
	<input type="search" name="s">
	<div class="tablenav top">
		<label for="bulk-action-selector-top" class="screen-reader-text">Select bulk action</label>
		<select name="action" id="bulk-action-selector-top"><option value="-1">Bulk actions</option><option value="delete">Delete</option></select>
		<label for="plan" class="screen-reader-text">Filter by plan</label>
		<select name="plan" id="plan"><option value="">All plans</option><option value="pro">Pro</option></select>
		<div class="tablenav-pages"><span class="displaying-num">1,200 items</span><span class="total-pages">60</span></div>
	</div>
	<table class="wp-list-table">
		<thead><tr>
			<td id="cb" class="check-column"><input type="checkbox"></td>
			<th id="username" class="column-username column-primary sorted asc"><a href="users.php?orderby=login&amp;order=desc"><span>Username</span></a></th>
			<th id="posts" class="column-posts num sortable desc"><a href="users.php?orderby=posts&amp;order=asc"><span>Posts</span></a></th>
			<th id="plan" class="column-plan hidden">Plan <div>What the user pays for.</div></th>
		</tr></thead>
		<tbody>
			<tr id="user-1">
				<th class="check-column"><input type="checkbox" value="1"></th>
				<td class="column-username column-primary">
					<strong><a href="user-edit.php?user_id=1">ada</a></strong>
					<div class="row-actions"><span class="edit"><a href="user-edit.php?user_id=1">Edit</a> | </span><span class="my-plugin"><button type="button">Email</button></span></div>
					<button type="button" class="toggle-row"><span class="screen-reader-text">Show more details</span></button>
				</td>
				<td class="column-posts num"><a href="edit.php?author=1">3</a></td>
				<td class="column-plan hidden"><b class="plan">Pro</b></td>
			</tr>
			<tr class="note"><td colspan="4"><p>Ada has to confirm.</p></td></tr>
			<tr id="user-2">
				<th class="check-column"></th>
				<td class="column-username column-primary"><strong>bo</strong></td>
				<td class="column-posts num">0</td>
				<td class="column-plan hidden"></td>
			</tr>
		</tbody>
	</table>
</form>`;

describe( 'the list table of a screen', () => {
	it( 'is not there on other screens', () => {
		expect( parse( '<form></form>' ) ).toBeUndefined();
		expect(
			parse(
				'<form><table class="form-table"></table><table class="wp-list-table"></table></form>'
			)
		).toBeUndefined();
	} );

	it( 'has the columns, with their order', () => {
		const table = parse( TABLE );

		expect( table?.columns ).toMatchObject( [
			{
				id: 'username',
				label: 'Username',
				orderby: 'login',
				isPrimary: true,
				isHidden: false,
			},
			{ id: 'posts', label: 'Posts', orderby: 'posts', isNumber: true },
			{ id: 'plan', label: 'Plan', orderby: undefined, isHidden: true },
		] );
		expect( table?.sort ).toEqual( {
			field: 'username',
			direction: 'asc',
		} );
	} );

	it( 'has the cells of each row, and the actions apart from them', () => {
		const [ ada, bo ] = parse( TABLE )?.rows ?? [];

		expect( ada ).toMatchObject( {
			id: '1',
			isSelectable: true,
			href: 'user-edit.php?user_id=1',
		} );
		expect( getText( ada.cells.username ) ).toBe( 'ada' );
		expect( ada.cells.plan.querySelector( 'b.plan' ) ).not.toBeNull();
		expect( Object.keys( ada.actions ) ).toEqual( [ 'edit', 'my-plugin' ] );
		expect( getText( ada.note ) ).toBe( 'Ada has to confirm.' );
		expect( bo ).toMatchObject( {
			id: 'user-2',
			isSelectable: false,
			href: undefined,
		} );
	} );

	it( 'has an ID for each row, and only the actions of the row itself', () => {
		const getRow = ( name: string, site: string ) => `<tr>
			<th class="check-column"></th>
			<td class="column-username column-primary"><strong>${ name }</strong><div class="row-actions"><span class="edit"><a href="user-edit.php?user=${ name }">Edit</a></span></div></td>
			<td class="column-sites"><span>${ site } <small class="row-actions"><span class="edit"><a href="site-info.php">Edit</a></span><span class="view"><a href="/">View</a></span></small></span></td>
		</tr>`;
		const [ ada, bo ] =
			parse( `<table class="wp-list-table">
			<thead><tr><td id="cb"></td><th id="username" class="column-primary">Name</th><th id="sites">Sites</th></tr></thead>
			<tbody>${ getRow( 'ada', 'One' ) }${ getRow( 'bo', 'Two' ) }</tbody>
		</table>` )?.rows ?? [];

		expect( ada.id ).not.toBe( bo.id );
		expect( Object.keys( ada.actions ) ).toEqual( [ 'edit' ] );
		expect( bo.href ).toBe( 'user-edit.php?user=bo' );
		expect( getText( bo.cells.sites ) ).toBe( 'Two' );
	} );

	it( 'keeps the elements that scripts listen to', () => {
		const content = document.createElement( 'div' );
		content.innerHTML = TABLE;
		const button = content.querySelector( '.my-plugin button' );

		expect(
			parseListTable( content )?.rows[ 0 ].actions[ 'my-plugin' ]
		).toBe( button );
	} );

	it( 'has the views, the filters, the bulk actions and the number of pages', () => {
		const table = parse( TABLE );

		expect( table?.views ).toEqual( [
			{
				slug: 'all',
				label: 'All (2)',
				href: 'users.php',
				isCurrent: true,
			},
			{
				slug: 'author',
				label: 'Author (1)',
				href: 'users.php?role=author',
				isCurrent: false,
			},
		] );
		expect( table?.filters ).toEqual( [
			{
				name: 'plan',
				label: 'Filter by plan',
				defaultValue: '',
				elements: [ { value: 'pro', label: 'Pro' } ],
			},
		] );
		expect( table?.bulkActions ).toEqual( [
			{ id: 'delete', label: 'Delete' },
		] );
		expect( table ).toMatchObject( {
			hasSearch: true,
			totalItems: 1200,
			totalPages: 60,
		} );
	} );

	it( 'has the message for a list without rows', () => {
		const table = parse(
			'<table class="wp-list-table"><thead><tr><th id="name" class="column-primary">Name</th></tr></thead><tbody><tr class="no-items"><td colspan="1">No links found.</td></tr></tbody></table>'
		);

		expect( table ).toMatchObject( {
			rows: [],
			emptyMessage: 'No links found.',
		} );
	} );
} );
