/**
 * Gives each request to an agent with a site of its own, and says what is different after it.
 *
 * `run.sh` starts this. See README.md.
 */
import { execFile } from 'node:child_process';
import { copyFileSync, existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { findSideEffects, tasks } from './tasks.mjs';

const { AGENT_TASKS_FOLDER: folder, AGENT_TASKS_SECRET, PORT, PHP, MODEL = 'claude-sonnet-5-6', JOBS = '4', RUNS = '1', TOOLS = 'essential' } = process.env;
const output = `${ folder }/output`;
// The agent starts in a folder without files.
const empty = `${ folder }/empty`;

const SYSTEM =
	'You help the owner of a WordPress website through the tools of the website. You have no other access to it. Nobody can answer questions, so do what the person most likely wants, completely. At the end, say in a few short sentences what you did, and clearly what you could not do. Today is Monday, 28 December 2026.';

const execute = ( file, args, options ) =>
	new Promise( ( resolve ) => {
		const child = execFile( file, args, { maxBuffer: 2 ** 28, ...options }, ( error, stdout, stderr ) => resolve( { stdout, stderr } ) );
		child.stdin.end();
	} );

async function readSite( database ) {
	const { stdout, stderr } = await execute( PHP, [ '-d', 'memory_limit=512M', new URL( 'state.php', import.meta.url ).pathname ], {
		env: { ...process.env, AGENT_TASKS_DATABASE: database },
	} );
	try {
		return JSON.parse( stdout );
	} catch {
		throw new Error( `The site can not be read. ${ stdout.slice( 0, 500 ) } ${ stderr.slice( 0, 500 ) }` );
	}
}

/** Starts an agent, and returns the events that it printed. */
async function askAgent( { ask, database, log, model = MODEL } ) {
	const server = {
		command: process.execPath,
		args: [ new URL( 'server.mjs', import.meta.url ).pathname ],
		env: { PORT, TOOLS, AGENT_TASKS_SECRET, AGENT_TASKS_DATABASE: database, AGENT_TASKS_LOG: log },
	};
	const { stdout, stderr } = await execute(
		'claude',
		[
			...[ '--print', ask, '--model', model, '--system-prompt', SYSTEM ],
			// Only the tools of the site, and nothing from the computer that this runs on.
			...[ '--tools', '', '--no-chrome', '--disallowedTools', 'mcp__claude-in-chrome', '--strict-mcp-config' ],
			...[ '--mcp-config', JSON.stringify( { mcpServers: { site: server } } ), '--allowedTools', 'mcp__site' ],
			...[ '--setting-sources', '', '--disable-slash-commands', '--no-session-persistence' ],
			...[ '--output-format', 'stream-json', '--verbose', '--max-budget-usd', '4' ],
		],
		{ cwd: empty, timeout: 15 * 60 * 1000, env: { ...process.env, ENABLE_TOOL_SEARCH: 'false', MAX_MCP_OUTPUT_TOKENS: '60000' } }
	);
	const events = stdout.split( '\n' ).filter( ( line ) => line.startsWith( '{' ) ).map( ( line ) => JSON.parse( line ) );
	if ( ! events.length ) {
		throw new Error( `Claude Code did not start. ${ stderr.slice( 0, 500 ) }` );
	}
	return events;
}

function stopIfThereAreOtherTools( events ) {
	const { tools = [] } = events.find( ( { subtype } ) => subtype === 'init' ) ?? {};
	const others = tools.filter( ( tool ) => ! tool.startsWith( 'mcp__site__' ) );
	if ( others.length || ! tools.length ) {
		throw new Error( `The agent must only have the tools of the test site. It has: ${ others.join( ', ' ) || 'none' }` );
	}
	return tools.length;
}

async function run( name, index, before ) {
	const id = `${ name }-${ index }`;
	const log = `${ output }/${ id }.calls.jsonl`;
	copyFileSync( `${ folder }/databases/before.sqlite`, `${ folder }/databases/${ id }.sqlite` );

	const events = await askAgent( { ask: tasks[ name ].ask, database: id, log } );
	writeFileSync( `${ output }/${ id }.agent.jsonl`, events.map( ( event ) => JSON.stringify( event ) ).join( '\n' ) );
	stopIfThereAreOtherTools( events );

	const { result: said = '', usage = {}, total_cost_usd: cost = 0 } = events.findLast( ( { type } ) => type === 'result' ) ?? {};
	const after = await readSite( id );
	const checks = tasks[ name ].check( before, after, said );
	const result = {
		name,
		isDone: checks.every( ( [ , isRight ] ) => isRight ),
		missing: checks.filter( ( [ , isRight ] ) => ! isRight ).map( ( [ what ] ) => what ),
		...findSideEffects( before, after, name ),
		calls: existsSync( log ) ? readFileSync( log, 'utf8' ).trim().split( '\n' ).length : 0,
		read: ( usage.input_tokens ?? 0 ) + ( usage.cache_read_input_tokens ?? 0 ) + ( usage.cache_creation_input_tokens ?? 0 ),
		written: usage.output_tokens ?? 0,
		cost,
		said,
	};
	writeFileSync( `${ output }/${ id }.json`, JSON.stringify( result, null, '\t' ) );

	const notes = [
		result.missing.join( '; ' ),
		result.alsoChanged.length && `ALSO CHANGED ${ result.alsoChanged.join( ', ' ) }`,
		result.newProblems.length && `NEW PROBLEMS ${ result.newProblems.join( ', ' ) }`,
	].filter( Boolean );
	const numbers = `${ String( result.calls ).padStart( 3 ) } calls ${ String( Math.round( result.read / 1000 ) ).padStart( 5 ) }k read ${ String( result.written ).padStart( 6 ) } written $${ cost.toFixed( 2 ) }`;
	console.log( [ `${ result.isDone ? 'done' : 'NOT ' } ${ name.padEnd( 12 ) } ${ numbers }`, ...notes ].join( ' | ' ) );
	return result;
}

const names = process.argv[ 2 ]?.split( ',' ) ?? Object.keys( tasks );
const unknown = names.filter( ( name ) => ! tasks[ name ] );
if ( unknown.length ) {
	console.error( `There is no request ${ unknown.join( ', ' ) }. There are: ${ Object.keys( tasks ).join( ', ' ) }` );
	process.exit( 1 );
}

rmSync( output, { recursive: true, force: true } );
mkdirSync( output, { recursive: true } );
mkdirSync( empty, { recursive: true } );

// Before the first request, a small model shows which tools an agent gets.
const count = stopIfThereAreOtherTools( await askAgent( { ask: 'Say "yes".', database: 'before', log: `${ output }/tools.jsonl`, model: 'claude-haiku-5-5' } ) );
console.log( `${ count } tools, all of them from the test site.` );

const before = await readSite( 'before' );
const queue = Array.from( { length: Number( RUNS ) }, ( _, index ) => names.map( ( name ) => [ name, index + 1 ] ) ).flat();
const total = queue.length;
const results = [];
await Promise.all(
	Array.from( { length: Number( JOBS ) }, async () => {
		while ( queue.length ) {
			results.push( await run( ...queue.shift(), before ) );
		}
	} )
);

const sum = ( key ) => results.reduce( ( all, result ) => all + result[ key ], 0 );
const wrong = results.filter( ( { alsoChanged, newProblems } ) => alsoChanged.length || newProblems.length ).length;
console.log(
	`\n${ results.filter( ( { isDone } ) => isDone ).length } of ${ total } done, ${ wrong } with side effects. ${ sum( 'calls' ) } calls, ${ Math.round( sum( 'read' ) / 1000 ) }k tokens read, ${ sum( 'written' ) } written, $${ sum( 'cost' ).toFixed( 2 ) }.`
);
