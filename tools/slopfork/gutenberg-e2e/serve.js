#!/usr/bin/env node

/**
 * Serves a site with several PHP servers behind one port: serve.js <port> <folder> <log> <php>...
 *
 * A few tests kill the PHP process that answers them. PHP has workers of its own, but one of them is the server, so
 * sometimes the whole site was gone for a moment, and the next test failed. Here, each process is on its own, and only
 * that one connection is lost.
 */

const { spawn } = require( 'child_process' );
const fs = require( 'fs' );
const net = require( 'net' );

const [ port, folder, log, php, ...options ] = process.argv.slice( 2 );
const PROCESSES = 4;

const output = fs.openSync( log, 'a' );
const idle = [];
const waiting = [];
const children = new Set();

// Each server answers one request at a time, and closes the connection after it.
function assign() {
	while ( idle.length && waiting.length ) {
		const server = idle.shift();
		const client = waiting.shift();
		if ( client.destroyed ) {
			idle.unshift( server );
			continue;
		}
		const upstream = net.connect( server.port, '127.0.0.1' );
		upstream.on( 'error', () => client.destroy() );
		client.on( 'error', () => upstream.destroy() );
		client.on( 'close', () => upstream.destroy() );
		upstream.on( 'close', () => {
			client.destroySoon();
			if ( server.isAlive ) {
				idle.push( server );
				assign();
			}
		} );
		client.pipe( upstream ).pipe( client );
	}
}

function getFreePort() {
	return new Promise( ( resolve ) => {
		const probe = net.createServer().listen( 0, '127.0.0.1', () => {
			const { port: free } = probe.address();
			probe.close( () => resolve( free ) );
		} );
	} );
}

async function start() {
	const server = { port: await getFreePort(), isAlive: true };
	const child = spawn( php, [ ...options, '-S', `127.0.0.1:${ server.port }`, '-t', folder ], {
		stdio: [ 'ignore', output, output ],
	} );
	children.add( child );
	child.on( 'exit', () => {
		server.isAlive = false;
		children.delete( child );
		if ( idle.includes( server ) ) {
			idle.splice( idle.indexOf( server ), 1 );
		}
		start();
	} );
	const check = () => {
		const probe = net.connect( server.port, '127.0.0.1' );
		probe.on( 'connect', () => {
			probe.destroy();
			idle.push( server );
			assign();
		} );
		probe.on( 'error', () => server.isAlive && setTimeout( check, 20 ) );
	};
	check();
}

for ( const signal of [ 'SIGINT', 'SIGTERM', 'SIGHUP' ] ) {
	process.on( signal, () => process.exit() );
}
process.on( 'exit', () => children.forEach( ( child ) => child.kill( 'SIGKILL' ) ) );

for ( let i = 0; i < PROCESSES; i++ ) {
	start();
}
net.createServer( ( client ) => {
	client.on( 'error', () => client.destroy() );
	// Browsers also open connections that they may never use. These must not hold a process.
	client.once( 'data', ( data ) => {
		client.pause();
		client.unshift( data );
		waiting.push( client );
		assign();
	} );
} ).listen( Number( port ), '127.0.0.1' );
