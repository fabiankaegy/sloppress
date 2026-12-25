import { describe, expect, it } from 'vitest';
import { getChangedView, getListUrl } from '../list-view';
import {
	getUserModifications,
	resolveView,
} from '../../../packages/views/src/resolve-view';
import type { View } from '../types';

describe( 'getListUrl', () => {
	it( 'leaves out what is empty', () => {
		expect( getListUrl( { s: '', paged: undefined } ) ).toBe( 'edit.php' );
		expect( getListUrl( { post_type: 'page', s: 'green tea' } ) ).toBe(
			'edit.php?post_type=page&s=green+tea'
		);
	} );
} );

describe( 'getChangedView', () => {
	it( 'keeps the order when `DataViews` has none', () => {
		const view = {
			type: 'table',
			sort: { field: 'date', direction: 'desc' },
		} as View;
		expect(
			getChangedView( { ...view, sort: undefined }, view, view ).sort
		).toEqual( view.sort );
	} );

	it( 'keeps the columns of the table while the list has its own', () => {
		// Like `wp_admin_app_get_view_layers()`.
		const getLayers = ( persistedView: any ) => ( {
			defaultView: {
				type: 'table',
				fields: [ 'author', 'categories', 'date' ],
			} as View,
			defaultLayouts: {
				table: {
					showMedia: false,
					fields: persistedView?.tableFields ?? [
						'author',
						'categories',
						'date',
					],
				},
				grid: {},
				list: { showMedia: true, fields: [ 'author', 'status' ] },
			} as any,
			persistedView,
		} );
		let persistedView: any = null;
		const getCurrentView = () => resolveView( getLayers( persistedView ) );
		// Like `DataViews` does.
		const change = ( changes: Partial< View > ) => {
			const view = getCurrentView();
			persistedView =
				getUserModifications(
					getChangedView(
						{ ...view, ...changes } as View,
						view,
						getLayers( persistedView ).defaultView
					),
					getLayers( persistedView )
				) ?? null;
		};
		const changeType = ( type: 'table' | 'list' ) =>
			change( {
				type,
				...getLayers( persistedView ).defaultLayouts[ type ],
			} );

		change( { fields: [ 'date' ] } );
		changeType( 'list' );
		expect( getCurrentView() ).toMatchObject( {
			type: 'list',
			fields: [ 'author', 'status' ],
			showMedia: true,
		} );

		changeType( 'table' );
		expect( getCurrentView() ).toMatchObject( {
			type: 'table',
			fields: [ 'date' ],
			showMedia: false,
		} );

		// Columns that nobody changed are not saved, so that new ones of plugins show.
		change( { fields: getLayers( persistedView ).defaultView.fields } );
		changeType( 'list' );
		changeType( 'table' );
		expect( persistedView ).toBeNull();
	} );
} );
