// These depend on the order in which they run, so they cannot wait.
const registry = new Map();
function register( name ) {
	registry.set( name, registry.size );
	return name;
}
const registerTwice = ( name ) => register( register( name ) + '-again' );
export const one = register( 'one' );
export const two = registerTwice( 'two' );
export const names = () => [ ...registry.keys() ].join();

let count = 0;
const next = () => ++count;
export const firstNumber = next();
export const secondNumber = next();
export const countNow = count;

const options = {};
export const same = Object.assign( options, { isSet: true } );
export const readOptions = () => options.isSet;
