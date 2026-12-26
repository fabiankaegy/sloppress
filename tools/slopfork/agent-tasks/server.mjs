/**
 * A small MCP server over stdio: the abilities of the test site are its tools, and there are no others.
 *
 * It is not the one of WordPress, so that a change to the abilities can be measured alone.
 */
import { appendFileSync } from 'node:fs';
import { createInterface } from 'node:readline';

const { PORT, AGENT_TASKS_DATABASE, AGENT_TASKS_SECRET, AGENT_TASKS_LOG, TOOLS } = process.env;

async function askSite( request ) {
	const response = await fetch( `http://127.0.0.1:${ PORT }/`, {
		method: 'POST',
		headers: {
			'Content-Type': 'application/json',
			'X-Agent-Tasks-Database': AGENT_TASKS_DATABASE,
			'X-Agent-Tasks-Secret': AGENT_TASKS_SECRET,
		},
		body: JSON.stringify( request ),
	} );
	const text = await response.text();
	try {
		return JSON.parse( text );
	} catch {
		return { error: { code: 'no_answer', message: `HTTP ${ response.status }: ${ text.slice( 0, 500 ) }` } };
	}
}

/** PHP writes an empty object as a list. */
function repairSchema( schema, name ) {
	if ( Array.isArray( schema ) ) {
		return ( name === 'properties' || name === 'default' ) && ! schema.length ? {} : schema.map( ( item ) => repairSchema( item ) );
	}
	if ( ! schema || typeof schema !== 'object' ) {
		return schema;
	}
	return Object.fromEntries( Object.entries( schema ).map( ( [ key, value ] ) => [ key, repairSchema( value, key ) ] ) );
}

const getToolName = ( name ) => name.replace( /^core\//, '' ).replaceAll( '/', '__' );

const FINDERS = [
	{
		name: 'abilities-find',
		description:
			'Finds what else this site can do. Without arguments, it lists all abilities with one line each. With `names`, it returns the full description and the input schema of these, which you need before you run them.',
		inputSchema: {
			type: 'object',
			additionalProperties: false,
			properties: {
				search: { type: 'string', description: 'Words, such as "media" or "user".' },
				names: { type: 'array', items: { type: 'string' } },
			},
		},
	},
	{
		name: 'ability-run',
		description: 'Runs an ability that `abilities-find` returned.',
		inputSchema: {
			type: 'object',
			additionalProperties: false,
			required: [ 'name', 'input' ],
			properties: {
				name: { type: 'string' },
				input: { type: 'object', description: 'As its input schema says.' },
			},
		},
	},
];

const abilities = ( await askSite( {} ) ).map( ( ability ) => ( {
	ability: ability.name,
	isEssential: ability.essential,
	label: ability.label,
	tool: {
		name: getToolName( ability.name ),
		description: ability.description,
		inputSchema: { type: 'object', ...repairSchema( ability.input_schema ) },
	},
} ) );

function find( { search = '', names } ) {
	if ( names?.length ) {
		const wanted = names.map( getToolName );
		return abilities.filter( ( { tool } ) => wanted.includes( tool.name ) ).map( ( { tool } ) => tool );
	}
	const describe = ( { tool, label } ) => `${ tool.name }: ${ label }`;
	const words = search.toLowerCase().split( /\W+/ ).filter( Boolean );
	const found = abilities.filter( ( { tool, label } ) => {
		const text = `${ tool.name } ${ label } ${ tool.description }`.toLowerCase();
		return words.every( ( word ) => text.includes( word ) );
	} );
	return found.length ? found.map( describe ) : { message: 'Nothing matches. This is all there is.', abilities: abilities.map( describe ) };
}

async function callTool( name, input = {} ) {
	if ( name === 'abilities-find' ) {
		return { result: find( input ) };
	}
	if ( name === 'ability-run' ) {
		return callTool( getToolName( input.name ), input.input );
	}
	const ability = abilities.find( ( { tool } ) => tool.name === name )?.ability;
	return askSite( { name: ability ?? name, input } );
}

async function handle( { method, params } ) {
	switch ( method ) {
		case 'initialize':
			return { protocolVersion: params.protocolVersion, capabilities: { tools: {} }, serverInfo: { name: 'site', version: '1' } };
		case 'tools/list':
			return {
				tools: TOOLS === 'all' ? abilities.map( ( { tool } ) => tool ) : [ ...abilities.filter( ( { isEssential } ) => isEssential ).map( ( { tool } ) => tool ), ...FINDERS ],
			};
		case 'tools/call': {
			const { result, error, note } = await callTool( params.name, params.arguments );
			appendFileSync( AGENT_TASKS_LOG, JSON.stringify( { tool: params.name, input: params.arguments, error, result } ) + '\n' );
			const texts = [ JSON.stringify( error ?? result ), note ].filter( Boolean );
			return { content: texts.map( ( text ) => ( { type: 'text', text } ) ), isError: !! error };
		}
		default:
			return {};
	}
}

for await ( const line of createInterface( { input: process.stdin } ) ) {
	const message = JSON.parse( line );
	if ( message.id === undefined ) {
		continue;
	}
	// Several calls can run at the same time.
	handle( message )
		.then(
			( result ) => ( { result } ),
			( error ) => ( { error: { code: -32603, message: String( error ) } } )
		)
		.then( ( answer ) => process.stdout.write( JSON.stringify( { jsonrpc: '2.0', id: message.id, ...answer } ) + '\n' ) );
}
