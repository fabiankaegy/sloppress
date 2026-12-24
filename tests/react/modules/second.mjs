import { area, name } from './first.mjs';
import { count, increase } from './shared.mjs';

console.log( 'second', count );
export function describe( shape ) {
	increase();
	return `${ name }: a ${ shape.name } of ${ area( shape ) }`;
}
export { twice as double, count as current } from './shared.mjs';
