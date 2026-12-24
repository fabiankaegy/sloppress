import { create } from './create.mjs';

export const first = create( 'first' );
export const second = { first, list: [ first, create( 'second' ) ] };
export const nothing = [].find( () => true );
export const many = [ 'a', 'b' ].map( ( name ) => create( name ) );
export const joined = many.map( ( { name } ) => name ).join( '-' );
export const compute = [ ( value ) => value * 2, ( value ) => value + 1 ].reduce( ( a, b ) => ( value ) => b( a( value ) ) );
export const Named = Object.assign( ( value ) => `named ${ value }`, { part: create( 'part' ) } );
Named.displayName = 'Named';

export class Base {
	static kind = 'base';
	constructor( name ) {
		this.name = name;
	}
	describe() {
		return `${ this.constructor.kind } ${ this.name }`;
	}
}
export class Special extends Base {
	static kind = 'special';
}
export const special = new Special( 'one' );
