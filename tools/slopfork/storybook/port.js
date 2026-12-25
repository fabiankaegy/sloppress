const net = require( 'net' );

/**
 * Returns a port that nothing uses. It is not one of those that the system gives to others on its own, because one of
 * them could get it before the server starts.
 *
 * @return {Promise<number>}
 */
function findPort() {
	const port = 20000 + Math.floor( Math.random() * 12000 );
	return new Promise( ( resolve ) => {
		const server = net.createServer();
		server.once( 'error', () => resolve( findPort() ) );
		server.listen( port, () => server.close( () => resolve( port ) ) );
	} );
}

module.exports = { findPort };
