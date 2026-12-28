#!/usr/bin/env node
/**
 * An AI provider without an AI, to try long answers. It thinks, writes slowly, and does what real ones do wrong.
 *
 *     node tools/slopfork/runs/simulated-ai/provider.mjs [port, by default 9890]
 *
 * - `POST /v1/chat/completions` is like OpenAI's API, with and without `stream`. The answer is gone when the
 *   connection breaks.
 * - `POST /v1/jobs` does the same in the background. `GET /v1/jobs/<id>?after=<number>` sends everything after a number
 *   again, also after the connection was closed. `POST /v1/jobs/<id>/cancel` stops it.
 *
 * With functions, it is an agent that gives the posts of a site better titles: it looks for them, asks the person which
 * style they want, changes one after another, and says what it did. When the request has the word "publish", it
 * publishes the newest draft, which needs a yes, and then tries to delete it for good, which needs another one. With
 * "show", it answers with references to the newest posts, such as `[[page 12]]`.
 *
 * `POST /v1/decisions` picks one of the given answers, with probabilities, and writes no text. It looks for words of a
 * comment, so it is no AI at all. A chat request with a `response_format` gets the same decision as text.
 *
 * `simulated` in the request says how: `seconds` for the whole answer, `thinking` for the seconds before the first word,
 * and `cut` for the number of the word at which the connection breaks once.
 */
import http from 'node:http';

const port = Number( process.argv[ 2 ] ?? 9890 );
const jobs = new Map();
const wait = ( seconds ) => new Promise( ( resolve ) => setTimeout( resolve, seconds * 1000 ) );

const thoughts = 'The person wants a draft, not a list of facts. I should look at what the sources agree on first. Two of them give different years for the opening, so I will not state one as certain. The story is about the people who kept the place open, so I start with them. Then the numbers, then what happens next.';
const paragraphs = [
	'The lights in the reading room went on at seven, as they had every morning for forty years. This time, eleven people were already waiting outside. Someone had brought coffee. Nobody had asked them to come.',
	'A year ago, the town had decided to close the library. The roof leaked, the heating was from another century, and fewer than thirty people came on a normal day. On paper, it was an easy decision. The paper did not say who those thirty people were.',
	'One of them was a retired train driver who read the same three newspapers every day and discussed them with anyone who sat down. Another was a girl who did her homework there because four people lived in two rooms at home. A third had learned the language in the corner by the window, one children’s book at a time.',
	'They did not start a campaign. They made a list. Who can fix a roof? Who knows somebody at the town hall? Who has a van? By the end of the first evening, the list had sixty names, and the most important question had an answer: enough people cared to try.',
	'What followed was less romantic than it sounds. It was eight months of forms. The group had to become an association, the association needed insurance, and the insurance wanted a new fire door. The fire door cost more than everything they had collected until then.',
	'They sold cake, of course. But they also did something that others can learn from: they put every number on the wall. How much was there, how much was missing, and what the next step would cost. People who came to return a book left ten euros, because they could see what the money would do.',
	'By autumn, the roof was dry. The heating still made noises that nobody could explain, but it was warm. The town, which had been skeptical, offered a contract: the building for one euro a year, as long as the association keeps it open on at least four days a week.',
	'It is open on six. On Tuesdays, the train driver teaches people to repair bicycles in the yard. The girl who did her homework there now helps younger children with theirs. On a normal day, there are ninety visitors, and on a rainy one there are more.',
	'Is it a model for other towns? Partly. It worked because the building was small, because one person knew how to read a budget, and because the town was willing to listen at the second attempt. Without any one of these, the list with the sixty names would be a nice memory.',
	'What can be copied is the order of the steps. First the people, then the numbers, and only then the plan. The group never asked whether the library could be saved. It asked what the next thing was, and who could do it by Friday.',
];

function* write( question, words ) {
	const text = [ `# ${ question.replace( /\s+/g, ' ' ).slice( 0, 90 ) }`, ...paragraphs ].join( '\n\n' ).match( /\S+\s*/g );
	for ( let index = 0; index < words; index++ ) {
		const word = text[ index % text.length ];
		yield index && index % text.length === 0 ? '\n\n' + word : word;
	}
}

function getChunks( { messages = [], model = 'simulated', simulated = {}, tools } ) {
	if ( tools ) {
		return getAgentChunks( { messages, model } );
	}
	const { seconds = 20, thinking = 4 } = simulated;
	const content = messages.findLast?.( ( { role } ) => role === 'user' )?.content ?? '';
	const question = getText( content ) || 'Untitled';
	const id = 'sim-' + Math.random().toString( 36 ).slice( 2, 12 );
	const chunk = ( delta, more = {} ) => ( { id, object: 'chat.completion.chunk', model, choices: [ { index: 0, delta, finish_reason: null } ], ...more } );
	const words = Math.max( 20, Math.round( ( seconds - thinking ) * 8 ) );
	const ideas = thoughts.match( /\S+\s*/g );
	const chunks = ideas.map( ( idea ) => [ thinking / ideas.length, chunk( { reasoning_content: idea } ) ] );
	for ( const word of write( question, words ) ) {
		chunks.push( [ ( seconds - thinking ) / words, chunk( { content: word } ) ] );
	}
	const usage = { prompt_tokens: question.split( ' ' ).length, completion_tokens: words + ideas.length, completion_tokens_details: { reasoning_tokens: ideas.length } };
	usage.total_tokens = usage.prompt_tokens + usage.completion_tokens;
	chunks.push( [ 0, { ...chunk( {} ), choices: [ { index: 0, delta: {}, finish_reason: 'stop' } ] } ], [ 0, { ...chunk( {} ), choices: [], usage } ] );
	return { id, model, chunks, usage };
}

const STYLES = {
	'Shorter': ( title ) => title.split( ' ' ).slice( 0, 3 ).join( ' ' ),
	'As a question': ( title ) => title.replace( /[.?!]*$/, '?' ),
};

/** What the agent does next. It reads that from the conversation, so it needs no memory. */
function getAgentChunks( { messages: all, model } ) {
	// In a conversation, only what came after the last words of the person counts.
	const messages = all.slice( all.findLastIndex( ( { role } ) => role === 'user' ) );
	const id = 'sim-' + Math.random().toString( 36 ).slice( 2, 12 );
	const chunk = ( delta, finish_reason = null ) => ( { id, object: 'chat.completion.chunk', model, choices: [ { index: 0, delta, finish_reason } ] } );
	const results = messages.filter( ( { role } ) => role === 'tool' ).map( ( { content } ) => JSON.parse( content ) );
	const turn = messages.filter( ( { role } ) => role === 'assistant' ).length;
	const say = ( text ) => text.match( /\S+\s*/g ).map( ( word ) => [ 0.06, chunk( { content: word } ) ] );
	const call = ( ...calls ) => calls.flatMap( ( [ name, input ], index ) => {
		const json = JSON.stringify( input );
		return [
			[ 0.1, chunk( { tool_calls: [ { index, id: `call-${ turn }-${ index }`, type: 'function', function: { name: 'wpab__core__' + name, arguments: '' } } ] } ) ],
			...json.match( /.{1,12}/gsu ).map( ( piece ) => [ 0.01, chunk( { tool_calls: [ { index, function: { arguments: piece } } ] } ) ] ),
		];
	} );
	const posts = results[ 0 ]?.posts ?? results[ 0 ]?.items ?? [];
	const request = JSON.stringify( messages.find( ( { role } ) => role === 'user' )?.content ?? '' );
	let chunks;
	if ( /show/i.test( request ) ) {
		chunks = turn === 0
			? [ ...say( 'I look for them. ' ), ...call( [ 'content-query', { where: { type: 'post' }, fields: [ 'id', 'title' ] } ] ) ]
			: say( posts.length ? `These are the newest ones, **${ posts.length }** in all.\n\n[[page ${ posts[ 0 ].id }]]\n\nAll of them:\n\n[[pages ${ posts.slice( 0, 20 ).map( ( { id: post } ) => post ).join( ' ' ) }]]\n\nShall I give them better titles?` : 'There are no posts.' );
	} else if ( /publish/i.test( request ) ) {
		const where = { type: 'post', id: posts[ 0 ]?.id };
		const isNo = results.at( -1 )?.error;
		if ( turn === 0 ) {
			chunks = [ ...say( 'I look for your newest draft. ' ), ...call( [ 'content-query', { where: { type: 'post', status: [ 'draft' ] }, fields: [ 'id', 'title' ] } ] ) ];
		} else if ( ! posts.length ) {
			chunks = say( 'There is no draft.' );
		} else if ( isNo ) {
			chunks = say( `Then I leave it as it is. ${ isNo }` );
		} else if ( results.length === 1 ) {
			chunks = call( [ 'content-update', { where, data: { status: 'publish' } } ] );
		} else if ( results.length === 2 ) {
			chunks = [ ...say( 'It is published. Now I try to delete it for good, to show you that question. ' ), ...call( [ 'content-delete', { where, permanent: true } ] ) ];
		} else {
			chunks = say( 'It is gone, because you allowed it.' );
		}
	} else if ( turn === 0 ) {
		chunks = [ ...say( 'I look at your posts first. ' ), ...call( [ 'content-query', { where: { type: 'post' }, fields: [ 'id', 'title' ] } ] ) ];
	} else if ( results.length === 1 ) {
		chunks = call( [ 'person-ask', { question: `How should the titles of these ${ posts.length } posts be?`, choices: Object.keys( STYLES ) } ] );
	} else if ( results.length === 2 && results[ 1 ].answer ) {
		const style = STYLES[ results[ 1 ].answer ] ?? ( ( title ) => `${ title } (${ results[ 1 ].answer })` );
		chunks = [ ...say( 'Thank you. I change them now. ' ), ...call( ...posts.map( ( post ) => [ 'content-update', { where: { type: 'post', id: post.id }, data: { title: style( post.title.raw ?? post.title.rendered ?? post.title ) } } ] ) ) ];
	} else {
		const failed = results.filter( ( { error } ) => error );
		chunks = say( failed.length ? `I did not finish everything: ${ failed[ 0 ].error }` : `All ${ results.length - 2 } titles are different now. You can undo each of them in the revisions of the post.` );
	}
	const usage = { prompt_tokens: 100, completion_tokens: chunks.length, total_tokens: 100 + chunks.length };
	const reason = chunks.some( ( [ , { choices } ] ) => choices[ 0 ].delta.tool_calls ) ? 'tool_calls' : 'stop';
	chunks.push( [ 0, chunk( {}, reason ) ], [ 0, { ...chunk( {} ), choices: [], usage } ] );
	return { id, model, chunks, usage };
}

const getText = ( content ) => ( Array.isArray( content ) ? content.map( ( { text } ) => text ?? '' ).join( ' ' ) : content );

const SIGNS = {
	spam: [ /https?:|www\./i, /buy|cheap|casino|offer|discount/i, /click|visit/i ],
	approve: [ /thank|great|lovely|helpful|agree|enjoyed/i, /recipe|library|article|post|story/i ],
};

/** Decides about a comment. Without a sign, it is unsure, and does not make something up. */
function decide( state, names ) {
	const { comment } = typeof state === 'string' && state.startsWith( '{' ) ? JSON.parse( state ) : state;
	const text = comment ?? JSON.stringify( state );
	const points = names.map( ( name ) => ( name === 'unsure' ? 1 : 2 * ( SIGNS[ name ] ?? [] ).filter( ( sign ) => sign.test( text ) ).length ) );
	const weights = points.map( ( point ) => Math.exp( 1.5 * point ) );
	const sum = weights.reduce( ( a, b ) => a + b, 0 );
	const probabilities = Object.fromEntries( names.map( ( name, index ) => [ name, weights[ index ] / sum ] ) );
	return { choice: names[ points.indexOf( Math.max( ...points ) ) ], probabilities };
}

const isOver = ( job ) => job.isCanceled || job.sent.length === job.chunks.length;
async function work( job ) {
	for ( const [ pause, chunk ] of job.chunks ) {
		await wait( pause );
		if ( job.isCanceled ) {
			return;
		}
		job.sent.push( chunk );
	}
}

async function follow( job, after, response, cut ) {
	response.writeHead( 200, { 'Content-Type': 'text/event-stream' } );
	response.write( `id: ${ after }\ndata: ${ JSON.stringify( { job: job.id } ) }\n\n` );
	let isGone = false;
	response.on( 'close', () => ( isGone = true ) );
	for ( let number = after; ! isGone; ) {
		while ( number < job.sent.length ) {
			const event = `id: ${ number + 1 }\ndata: ${ JSON.stringify( job.sent[ number++ ] ) }\n\n`;
			if ( cut && number === cut ) {
				response.write( event.slice( 0, 30 ) );
				await wait( 0.05 );
				return response.socket.destroy();
			}
			response.write( event );
		}
		if ( isOver( job ) ) {
			return response.end( 'data: [DONE]\n\n' );
		}
		await wait( 0.03 );
	}
}

http.createServer( async ( request, response ) => {
	const url = new URL( request.url, 'http://localhost' );
	const answer = ( status, data ) => response.writeHead( status, { 'Content-Type': 'application/json' } ).end( JSON.stringify( data ) );
	let body = '';
	for await ( const piece of request ) {
		body += piece;
	}
	const data = body ? JSON.parse( body ) : {};
	const [ , id, action ] = url.pathname.match( /^\/v1\/jobs\/([\w-]+)(?:\/(\w+))?$/ ) ?? [];
	console.log( new Date().toISOString().slice( 11, 19 ), request.method, request.url );

	if ( request.method === 'POST' && url.pathname === '/v1/jobs' ) {
		const job = { ...getChunks( data ), sent: [] };
		jobs.set( job.id, job );
		work( job );
		return follow( job, 0, response, data.simulated?.cut );
	}
	if ( id ) {
		const job = jobs.get( id );
		if ( ! job ) {
			return answer( 404, { error: { message: 'This job does not exist.' } } );
		}
		if ( action === 'cancel' ) {
			job.isCanceled = ! isOver( job ) || job.isCanceled;
			return answer( 200, { canceled: !! job.isCanceled, words: job.sent.length } );
		}
		return follow( job, Number( url.searchParams.get( 'after' ) ?? 0 ), response );
	}
	if ( request.method === 'POST' && url.pathname === '/v1/decisions' ) {
		const answers = Object.fromEntries( Object.entries( data.questions ).map( ( [ name, { options } ] ) => [ name, decide( data.state, options.map( ( { value } ) => value ) ) ] ) );
		return answer( 200, { id: 'dec-' + Math.random().toString( 36 ).slice( 2 ), answers, usage: { input_tokens: Math.ceil( body.length / 4 ) } } );
	}
	if ( request.method === 'POST' && url.pathname === '/v1/chat/completions' && data.response_format ) {
		const names = JSON.stringify( data.response_format ).match( /"enum":\[(.*?)\]/ )[ 1 ].split( ',' ).map( ( name ) => JSON.parse( name ) );
		const content = JSON.stringify( { answer: decide( getText( data.messages.findLast( ( { role } ) => role === 'user' ).content ), names ).choice } );
		return answer( 200, { id: 'sim-decision', model: data.model, choices: [ { index: 0, message: { role: 'assistant', content }, finish_reason: 'stop' } ], usage: { prompt_tokens: Math.ceil( body.length / 4 ), completion_tokens: 6, total_tokens: Math.ceil( body.length / 4 ) + 6 } } );
	}
	if ( request.method === 'POST' && url.pathname === '/v1/chat/completions' ) {
		const { id: name, model, chunks, usage } = getChunks( data );
		const join = ( key ) => chunks.map( ( [ , chunk ] ) => chunk.choices[ 0 ]?.delta[ key ] ?? '' ).join( '' );
		if ( ! data.stream ) {
			await wait( data.simulated?.seconds ?? 20 );
			return answer( 200, { id: name, model, object: 'chat.completion', choices: [ { index: 0, message: { role: 'assistant', content: join( 'content' ), reasoning_content: join( 'reasoning_content' ) }, finish_reason: 'stop' } ], usage } );
		}
		response.writeHead( 200, { 'Content-Type': 'text/event-stream' } );
		let isGone = false;
		response.on( 'close', () => ( isGone = true ) );
		for ( const [ index, [ pause, chunk ] ] of chunks.entries() ) {
			await wait( pause );
			if ( isGone ) {
				return;
			}
			if ( data.simulated?.cut === index ) {
				return response.socket.destroy();
			}
			response.write( `data: ${ JSON.stringify( chunk ) }\n\n` );
		}
		return response.end( 'data: [DONE]\n\n' );
	}
	answer( 404, { error: { message: 'Not found.' } } );
} ).listen( port, '127.0.0.1', () => console.log( `The simulated provider listens on http://127.0.0.1:${ port }` ) );
