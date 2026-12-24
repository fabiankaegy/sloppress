import { describe, expect, it } from 'vitest';
import { readControls } from '../read-controls';

function read( html: string ) {
	const container = document.createElement( 'div' );
	container.innerHTML = html;
	document.body.append( container );
	const names = readControls( container ).map( ( { label } ) => label );
	container.remove();
	return names;
}

describe( 'readControls', () => {
	it( 'has the name of each control once', () => {
		expect(
			read( `
				<h2 class="components-panel__body-title"><button>Advanced</button></h2>
				<label for="anchor">HTML anchor</label><input id="anchor">
				<div class="components-base-control">
					<span class="components-base-control__label">Radius</span>
					<input aria-label="Value"><select aria-label="Unit"></select>
				</div>
				<button>Choose</button>
				<input type="hidden" aria-label="Secret">
			` )
		).toEqual( [ 'HTML anchor', 'Radius', 'Choose' ] );
	} );

	it( 'names a group, and not each choice in it', () => {
		expect(
			read(
				'<fieldset><legend>Align</legend><button>Left</button><button>Right</button></fieldset>'
			)
		).toEqual( [ 'Align' ] );
	} );
} );
