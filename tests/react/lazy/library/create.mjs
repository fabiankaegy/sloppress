/** Says when something is created. PHP must not create what nothing reads, so only `cases.mjs` prints it. */
export const created = [];
export const create = ( name ) => ( { name, isCreated: true } );
export const say = ( name ) => {
	created.push( name );
	return { name };
};
