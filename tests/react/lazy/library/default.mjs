class Space {
	constructor( id, base ) {
		this.id = id;
		this.base = base;
	}
}

export const base = new Space( 'base' );
/** Nothing depends on when this one is there. */
export default new Space( 'default', base );
