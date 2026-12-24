// This file and `second.mjs` import each other, and both use `shared.mjs`.
import start, { Shape, count, increase, letters, make, twice } from './shared.mjs';
import { describe } from './second.mjs';
import * as second from './second.mjs';
import * as shared from './shared.mjs';

console.log( 'first', start, count );
increase();
increase( 5 );
console.log( count, shared.count, twice( 4 ), [ ...letters( 3 ) ].join() );

export class Square extends Shape {
	constructor( size ) {
		super( 'square' );
		this.size = size;
	}
	area = () => this.size ** 2;
}
export const name = 'first';
export function area( shape ) {
	return shape.area();
}
console.log( describe( new Square( 3 ) ), new Square( 2 ) instanceof Shape, Object.keys( shared ).join() );
console.log( make`a${ 1 }b`, [ 1, 2 ].map( twice ).join(), typeof increase, twice.name, increase.length );

import( './later.mjs' ).then( ( { default: later, ...rest } ) => {
	later();
	console.log( Object.keys( rest ).join(), count, second.current, second.double( 2 ) );
	return import( './later.mjs' );
} ).then( ( module ) => console.log( JSON.stringify( module.value ), module === shared ) );
