/** Runs the build of the project next to Storybook, such as `npm start`, and reads from its output what is wrong. */

const { spawn } = require( 'child_process' );
const { stripVTControlCharacters } = require( 'util' );

const FAILED = /\bERROR in\b|\bSyntaxError\b|Build failed|error during build|\[ERROR\]|✘|Module build failed/;
const DONE = /compiled (successfully|with \d+ (error|warning))|\bbuilt in\b|build finished|Watching for changes/i;

/**
 * @param {string}   command
 * @param {string}   cwd
 * @param {Function} onChange Gets the message, or null when the build works again.
 * @return {Function} Stops it.
 */
function watchBuild( command, cwd, onChange ) {
	const child = spawn( command, { cwd, shell: true, detached: process.platform !== 'win32', stdio: [ 'ignore', 'pipe', 'pipe' ], env: { ...process.env, FORCE_COLOR: '0' } } );
	let output = '';
	let last = null;
	const set = ( message ) => {
		if ( message !== last ) {
			last = message;
			onChange( message );
		}
	};
	const read = ( part ) => {
		process.stdout.write( part );
		output += stripVTControlCharacters( part.toString() );
		if ( ! DONE.test( output ) ) {
			return;
		}
		// Only the message, without the list of files before it and the summary after it.
		const start = output.search( FAILED );
		set( start === -1 ? null : output.slice( start, start + 3000 ).replace( /\n\s*(at .*|\d+ errors? ha(s|ve) detailed.*|webpack .*compiled.*)(?=\n|$)/g, '' ).replaceAll( `${ cwd }/`, '' ).trim() );
		output = '';
	};
	child.stdout.on( 'data', read );
	child.stderr.on( 'data', read );
	child.on( 'exit', ( code ) => code && set( `\`${ command }\` stopped:\n\n${ output.slice( -3000 ).trim() }` ) );
	return () => {
		try {
			// npm starts others, which have to stop, too.
			process.kill( process.platform === 'win32' ? child.pid : -child.pid );
		} catch {
			// It has stopped already.
		}
	};
}

module.exports = { watchBuild };
