import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { watchPanels } from '../panel-movement';

const nextFrame = () =>
	new Promise( ( resolve ) =>
		requestAnimationFrame( () => setTimeout( resolve ) )
	);

/**
 * Shows panels with these widths, on a new surface like another screen, or on the last one.
 * @param widths
 * @param surface
 */
async function show(
	widths: number[],
	surface = document.createElement( 'div' )
) {
	surface.className = 'admin-app__surface';
	surface.style.cssText =
		'position: relative; display: flex; gap: 8px; width: 1000px; height: 100px;';
	surface.replaceChildren(
		...widths.map( ( width ) => {
			const panel = document.createElement( 'div' );
			panel.className = 'admin-app__panel';
			panel.style.width = `${ width }px`;
			panel.style.flex = 'none';
			return panel;
		} )
	);
	document.getElementById( 'wp-admin-app' )!.replaceChildren( surface );
	watchPanels( surface );
	await nextFrame();
	return surface;
}

const getEdges = () =>
	Array.from(
		document.querySelectorAll< HTMLElement >( '.admin-app__moving-edge' ),
		( strip ) => {
			const edge = strip.firstElementChild as HTMLElement;
			const to = strip.offsetLeft + edge.offsetLeft;
			return {
				to,
				from:
					to + parseFloat( edge.style.getPropertyValue( '--from' ) ),
				side: strip.dataset.to,
			};
		}
	);

describe( 'The edge between panels', () => {
	beforeEach( async () => {
		document.body.innerHTML =
			'<style>.admin-app__moving-edge, .admin-app__moving-edge > div { position: absolute }</style><div id="wp-admin-app"></div>';
		await show( [ 1000 ] );
	} );
	afterEach( () => ( document.body.innerHTML = '' ) );

	it( 'comes from the side with a panel, and leaves with it', async () => {
		await show( [ 400, 592 ] );
		expect( getEdges() ).toEqual( [
			{ from: 1000, to: 400, side: 'start' },
		] );
		await show( [ 1000 ] );
		expect( getEdges() ).toEqual( [
			{ from: 400, to: 1000, side: 'end' },
		] );
	} );

	it( 'comes from the other side in a language that is written from right to left', async () => {
		document.getElementById( 'wp-admin-app' )!.dir = 'rtl';
		await show( [ 1000 ] );
		await show( [ 400, 592 ] );
		expect( getEdges() ).toEqual( [
			{ from: -8, to: 592, side: 'start' },
		] );
	} );

	it( 'moves to the place that it has on the next screen', async () => {
		await show( [ 400, 592 ] );
		await show( [ 300, 692 ] );
		expect( getEdges() ).toEqual( [
			{ from: 400, to: 300, side: 'start' },
		] );
		await show( [ 300, 692 ] );
		expect( getEdges() ).toEqual( [] );
	} );

	it( 'stays under the pointer of someone who drags it', async () => {
		const surface = await show( [ 400, 592 ] );
		await show( [ 1000 ] );
		await show( [ 400, 592 ], surface );
		surface.querySelector( '.admin-app__moving-edge' )?.remove();
		const [ first, second ] = surface.children as unknown as HTMLElement[];
		first.style.width = '350px';
		second.style.width = '642px';
		await nextFrame();
		expect( getEdges() ).toEqual( [] );
	} );

	it( 'turns around from where it is', async () => {
		const surface = await show( [ 1000 ] );
		await show( [ 400, 592 ], surface );
		const edge = document.querySelector< HTMLElement >(
			'.admin-app__moving-edge > div'
		)!;
		edge.style.transform = 'translateX(250px)';
		surface.children[ 1 ].remove();
		( surface.children[ 0 ] as HTMLElement ).style.width = '1000px';
		await nextFrame();
		expect( getEdges() ).toEqual( [
			{ from: 650, to: 1000, side: 'end' },
		] );
	} );

	it( 'does not move when the window gets another size', async () => {
		const surface = await show( [ 400, 592 ] );
		surface.replaceChildren();
		await show( [ 1000 ] );
		document.querySelector( '.admin-app__moving-edge' )?.remove();
		const current = document.querySelector< HTMLElement >(
			'.admin-app__surface'
		)!;
		current.style.width = '700px';
		await nextFrame();
		expect( getEdges() ).toEqual( [] );
	} );
} );
