/** What the constructors below did, in this order. */
export const registry = [];

/** The bundler writes a default export as `var`. This one changes something, so it can not wait. */
class Registered {
	constructor( name ) {
		registry.push( name );
		this.name = name;
	}
}
class Child extends Registered {}

class Counted {
	static count = 0;
	index = ++Counted.count;
}

export const firstRegistered = new Registered( 'first' );
export const child = new Child( 'child' );
export const counted = [ new Counted(), new Counted() ];
export default new Registered( 'default' );
