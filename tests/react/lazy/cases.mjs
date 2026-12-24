import { compute, first, joined, many, Named, nothing, second, Special, special } from './library/constants.mjs';
import { created } from './library/create.mjs';
import space, { base } from './library/default.mjs';
import { early, late } from './library/effects.mjs';
import lastRegistered, { child, counted, firstRegistered, registry } from './library/registry.mjs';
import { countNow, firstNumber, names, one, readOptions, same, secondNumber, two } from './library/state.mjs';

// In this file, only what cannot change anything waits.
const plain = { list: [ 1, 2 ], inner: { value: 1 } };
const alsoPlain = { plain };
plain.list.push( 3 );
const copy = [ ...plain.list ];
plain.list.push( 4 );
const pure = /* @__PURE__ */ ( () => ( { isPure: true } ) )();
const set = new Set( [ 1, 2 ] );
function hoisted() {
	return typeof hoisted;
}
hoisted.count = 1;
const arrow = () => arrow.label;
arrow.label = 'arrow';
async function later() {}
const generator = function* () {
	yield 1;
};

console.log( second.first === first, second.list[ 0 ] === first, first === first );
console.log( nothing, typeof nothing, nothing === undefined );
console.log( many.length, joined, compute( 5 ), compute( 6 ) );
console.log( Named( 1 ), Named.displayName, Named.part.name, Named.part === Named.part );
console.log( special.describe(), new Special( 'two' ).describe(), special instanceof Special, Special.name );
console.log( names(), one, two );
console.log( firstNumber, secondNumber, countNow );
console.log( readOptions(), same.isSet );
console.log( created.join(), early.name, late.name );
console.log( alsoPlain.plain === plain, copy.join(), plain.list.join() );
console.log( pure.isPure, pure === pure, set.has( 2 ), set === set );
console.log( hoisted(), hoisted.count, hoisted.name, arrow(), arrow.name, arrow.length );
console.log( later.name, later.constructor.name, generator.name, [ ...generator() ].join() );
console.log( space.id, space.base === base, space === space );
console.log( registry.join(), lastRegistered.name, child.name, firstRegistered.name, counted[ 1 ].index, counted[ 0 ].index );
