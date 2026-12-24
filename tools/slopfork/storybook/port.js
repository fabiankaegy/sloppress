const net = require( 'net' );

/** Whether nothing listens at a port. A server for only this computer does not stop one for all addresses. */
const isFree = async ( port ) => {
	for ( const host of [ '127.0.0.1', undefined ] ) {
		const isHostFree = await new Promise( ( resolve ) => {
			const server = net.createServer();
			server.once( 'error', () => resolve( false ) );
			server.listen( port, host, () => server.close( () => resolve( true ) ) );
		} );
		if ( ! isHostFree ) {
			return false;
		}
	}
	return true;
};

/**
 * Returns a port that nothing uses. It is not one of those that the system gives to others on its own, because one of
 * them could get it before the server starts.
 *
 * @return {Promise<number>}
 */
async function findPort() {
	const port = 20000 + Math.floor( Math.random() * 12000 );
	return ( await isFree( port ) ) ? port : findPort();
}

module.exports = { findPort };
