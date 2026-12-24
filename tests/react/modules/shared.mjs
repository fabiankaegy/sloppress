console.log( 'shared' );
export let count = 0;
export function increase( by = 1 ) {
	count += by;
}
export const twice = ( value ) => value * 2;
export function* letters( length ) {
	for ( let index = 0; index < length; index++ ) {
		yield String.fromCharCode( 97 + index );
	}
}
export class Shape {
	constructor( name ) {
		this.name = name;
	}
}
export const make = ( strings, ...values ) => strings.raw.join( '-' ) + values.join();
export default 'start';
