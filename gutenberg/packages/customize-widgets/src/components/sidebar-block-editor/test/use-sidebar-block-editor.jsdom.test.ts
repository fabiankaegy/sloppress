import { beforeAll, afterAll, describe, expect, it, vi } from 'vitest';
import { act, renderHook } from '@testing-library/react';
import { StrictMode } from '@wordpress/element';
import {
	createBlock,
	registerBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import { getWidgetIdFromBlock } from '@wordpress/widgets';
import type { SidebarWidget, SidebarWidgetUpdate } from '../../../types';
import type SidebarAdapter from '../sidebar-adapter';
import type { WidgetsSubscriber } from '../types';
import useSidebarBlockEditor from '../use-sidebar-block-editor';

const BLOCK = 'test/paragraph';

/** A sidebar that gives each new widget a new ID, like the one of the Customizer. */
function createSidebar() {
	let widgets: SidebarWidget[] = [];
	let subscriber: WidgetsSubscriber = () => {};
	let count = 0;

	const setWidgets = vi.fn( ( nextWidgets: SidebarWidgetUpdate[] ) => {
		const addedWidgetIds: ( string | null )[] = [];
		widgets = nextWidgets.map( ( widget ) => {
			const isNew = ! widgets.some( ( { id } ) => id === widget.id );
			const id = isNew ? `block-${ ++count }` : widget.id;
			addedWidgetIds.push( isNew ? id! : null );
			return { ...widget, id } as SidebarWidget;
		} );
		return addedWidgetIds;
	} );

	return {
		setWidgets,
		getWidgets: () => widgets,
		getWidget: ( widgetId: string ) =>
			widgets.find( ( { id } ) => id === widgetId ) ?? null,
		subscribe( callback: WidgetsSubscriber ) {
			subscriber = callback;
			return () => {};
		},
		// Changes the widgets from outside of the editor, like undo does.
		change( nextWidgets: SidebarWidget[] ) {
			const prevWidgets = widgets;
			widgets = nextWidgets;
			subscriber( prevWidgets, nextWidgets );
		},
	};
}

function renderEditor() {
	const sidebar = createSidebar();
	const { result } = renderHook(
		() => useSidebarBlockEditor( sidebar as unknown as SidebarAdapter ),
		{ wrapper: StrictMode }
	);
	return {
		sidebar,
		getBlocks: () => result.current[ 0 ],
		type: ( content: string ) =>
			act( () => {
				const [ blocks, onChange ] = result.current;
				const [ block = createBlock( BLOCK ) ] = blocks;
				onChange( [
					{
						...block,
						attributes: { ...block.attributes, content },
					},
				] );
			} ),
	};
}

describe( 'useSidebarBlockEditor', () => {
	beforeAll( () => {
		registerBlockType( BLOCK, {
			apiVersion: 3,
			title: 'Paragraph',
			category: 'text',
			attributes: { content: { type: 'string' } },
			save: () => null,
		} );
	} );

	afterAll( () => {
		unregisterBlockType( BLOCK );
	} );

	it( 'keeps the widget of a block while its text changes', () => {
		const { sidebar, getBlocks, type } = renderEditor();

		type( 'H' );
		type( 'He' );
		type( 'Hel' );

		expect( sidebar.setWidgets ).toHaveBeenCalledTimes( 3 );
		expect( getWidgetIdFromBlock( getBlocks()[ 0 ] ) ).toBe( 'block-1' );
		expect( sidebar.getWidgets() ).toEqual( [
			expect.objectContaining( { id: 'block-1' } ),
		] );
	} );

	it( 'keeps editing the same widget after the sidebar changed', () => {
		const { sidebar, getBlocks, type } = renderEditor();

		type( 'H' );
		const before = sidebar.getWidgets();
		type( 'He' );
		act( () => sidebar.change( before ) );
		expect( getBlocks()[ 0 ].attributes.content ).toBe( 'H' );

		type( 'Hi' );
		expect( sidebar.getWidgets() ).toEqual( [
			expect.objectContaining( { id: 'block-1' } ),
		] );
	} );
} );
