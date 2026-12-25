import { describe, expect, it } from 'vitest';
import { changeWidgets, getOrderRequest, getPlace } from '../changes';
import type { WidgetArea } from '../types';

const getArea = ( id: string, widgets: string[] ): WidgetArea => ( {
	id,
	name: id,
	description: '',
	kind: 'theme',
	widgets,
} );

const info = { name: 'Text', title: '', hasOptions: true };

const state = {
	areas: [ getArea( 'top', [ 'a', 'b', 'c' ] ), getArea( 'bottom', [] ) ],
	widgets: { a: info, b: info, c: info },
};

const getIds = ( { areas }: typeof state ) =>
	areas.map( ( { widgets } ) => widgets.join( '' ) );

describe( 'changeWidgets', () => {
	it( 'says where a widget is after a change, also the second time', () => {
		const change = {
			type: 'place',
			id: 'a',
			areaId: 'top',
			index: 2,
		} as const;
		const moved = changeWidgets( state, change );
		expect( getIds( moved ) ).toEqual( [ 'bca', '' ] );
		expect( getIds( changeWidgets( moved, change ) ) ).toEqual( [
			'bca',
			'',
		] );
		expect(
			getIds( changeWidgets( state, { ...change, areaId: 'bottom' } ) )
		).toEqual( [ 'bc', 'a' ] );
	} );

	it( 'adds, renames and removes widgets', () => {
		const added = changeWidgets( state, {
			type: 'place',
			id: 'd',
			areaId: 'bottom',
			index: 0,
			info,
		} );
		expect( getPlace( added, 'd' ) ).toEqual( {
			areaId: 'bottom',
			index: 0,
		} );
		const renamed = changeWidgets( added, {
			type: 'rename',
			id: 'd',
			title: 'New',
		} );
		expect( ( renamed.widgets as any ).d.title ).toBe( 'New' );
		expect(
			getIds(
				changeWidgets( added, { type: 'remove', ids: [ 'a', 'd' ] } )
			)
		).toEqual( [ 'bc', '' ] );
	} );
} );

describe( 'getOrderRequest', () => {
	it( 'has the format of the classic script', () => {
		expect( getOrderRequest( state.areas, 'abc' ) ).toEqual( {
			action: 'widgets-order',
			savewidgets: 'abc',
			'sidebars[top]': 'widget-0_a,widget-0_b,widget-0_c',
			'sidebars[bottom]': '',
		} );
	} );
} );
