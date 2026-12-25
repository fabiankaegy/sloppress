/**
 * Tests all stories of a theme or plugin in a browser. `cli.js` starts it.
 *
 * A story fails if its component throws, if its `play` function fails, if it is not accessible, or if it looks
 * different in the editor without a reason. With `--pictures`, it also has to look like the last time.
 */

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const playwright = require( 'playwright' );

/** Only a slow computer without PHP needs this long. */
const TIMEOUT = 60000;

const KINDS = { error: 'Errors', play: 'Tests', accessibility: 'Accessibility', editor: 'Different in the editor', picture: 'Pictures' };

/** Collects what Storybook and `preview/frames.jsx` say about the story that the page shows. */
function listen() {
	window.storyResult = {};
	const connect = () => {
		const channel = window.__STORYBOOK_ADDONS_CHANNEL__;
		if ( ! channel ) {
			return void setTimeout( connect, 5 );
		}
		const { storyResult } = window;
		channel.on( 'storyFinished', ( finished ) => Object.assign( storyResult, { finished } ) );
		channel.on( 'wordpress/differences', ( { differences } ) => Object.assign( storyResult, { differences, comparedAt: performance.now() } ) );
		[ 'playFunctionThrewException', 'storyThrewException', 'storyErrored', 'storyMissing' ].forEach( ( name ) => channel.on( name, ( error ) => Object.assign( storyResult, { error: { name, message: error?.message ?? error?.description ?? ( document.getElementById( 'error-message' )?.textContent.trim().split( '\n' )[ 0 ] || name ) } } ) ) );
	};
	connect();
}

/** Compares two pictures in the page, and returns how many pixels are different, and a picture of these. */
async function comparePictures( [ before, after ] ) {
	const load = async ( data ) => createImageBitmap( await ( await fetch( `data:image/png;base64,${ data }` ) ).blob() );
	const images = await Promise.all( [ before, after ].map( load ) );
	const [ width, height ] = [ 'width', 'height' ].map( ( name ) => Math.max( ...images.map( ( image ) => image[ name ] ) ) );
	const [ one, two ] = images.map( ( image ) => {
		const context = new OffscreenCanvas( width, height ).getContext( '2d' );
		context.drawImage( image, 0, 0 );
		return context.getImageData( 0, 0, width, height );
	} );
	let count = 0;
	for ( let index = 0; index < one.data.length; index += 4 ) {
		const isSame = [ 0, 1, 2, 3 ].every( ( channel ) => Math.abs( one.data[ index + channel ] - two.data[ index + channel ] ) <= 24 );
		count += isSame ? 0 : 1;
		// What is the same is pale.
		two.data.set( isSame ? [ 0, 1, 2 ].map( ( channel ) => 230 + two.data[ index + channel ] / 10 ) : [ 230, 0, 60 ], index );
		two.data[ index + 3 ] = 255;
	}
	const canvas = new OffscreenCanvas( width, height );
	canvas.getContext( '2d' ).putImageData( two, 0, 0 );
	const bytes = new Uint8Array( await ( await canvas.convertToBlob() ).arrayBuffer() );
	return { count, picture: btoa( bytes.reduce( ( text, byte ) => text + String.fromCharCode( byte ), '' ) ) };
}

async function checkPicture( page, id, { directory, update } ) {
	const file = path.join( directory, `${ id }.png` );
	const differences = path.join( directory, `${ id }.different.png` );
	const frame = page.locator( 'iframe[title="Site"][data-ready]' );
	const height = await frame.evaluate( ( { contentDocument } ) => contentDocument.documentElement.scrollHeight );
	await page.setViewportSize( { ...page.viewportSize(), height: Math.min( 4000, Math.max( 200, height ) ) } );
	const picture = await frame.screenshot( { animations: 'disabled', caret: 'hide' } );
	fs.rmSync( differences, { force: true } );
	if ( update || ! fs.existsSync( file ) ) {
		fs.mkdirSync( directory, { recursive: true } );
		fs.writeFileSync( file, picture );
		return [];
	}
	const result = await page.evaluate( comparePictures, [ fs.readFileSync( file ), picture ].map( ( data ) => data.toString( 'base64' ) ) );
	if ( result.count <= 10 ) {
		return [];
	}
	fs.writeFileSync( differences, Buffer.from( result.picture, 'base64' ) );
	return [ { kind: 'picture', cause: 'Looks different than before', detail: path.relative( process.cwd(), differences ) } ];
}

/** Many scripts have errors that nothing depends on. So this only gives up if nothing happens for some time after one. */
const waitForStop = ( page ) => new Promise( ( resolve ) => {
	const check = async () => {
		await new Promise( ( next ) => setTimeout( next, 30000 ) );
		resolve( await page.evaluate( () => Boolean( window.storyResult.comparedAt && window.storyResult.finished ) ).catch( () => false ) );
	};
	page.once( 'pageerror', check );
} );

/** Opens a story, and returns what is wrong with it. */
async function checkStory( page, url, id, options ) {
	const problems = [];
	const add = ( kind, cause, detail ) => problems.push( { kind, cause, detail } );
	page.lastError = null;
	await page.setViewportSize( { width: 1280, height: 900 } );
	await page.goto( `${ url }/iframe.html?id=${ id }&viewMode=story` );
	const isDone = await Promise.race( [ waitForStop( page ), page
		.waitForFunction( () => ( window.storyResult.finished || window.storyResult.error ) && ( window.storyResult.error || document.querySelector( '.wordpress-errors' ) || ! document.querySelector( '.wordpress-story' ) || performance.now() - window.storyResult.comparedAt > 400 ), null, { timeout: TIMEOUT, polling: 50 } )
		.then( () => true, () => false ) ] );
	const { finished, differences = [], error } = await page.evaluate( () => window.storyResult );
	for ( const message of await page.locator( '.wordpress-errors' ).allTextContents() ) {
		add( 'error', message.replace( /^\[[^\]]*\] /, '' ).split( '\n' )[ 0 ].replace( / in \/\S+:\d+$/, '' ) );
	}
	if ( error ) {
		add( error.name === 'playFunctionThrewException' ? 'play' : 'error', error.message.split( '\n' )[ 0 ] );
	} else if ( ! isDone && ! problems.length ) {
		add( 'error', page.lastError ? `The editor does not show it: ${ page.lastError.split( '\n' )[ 0 ] }` : finished ? `The editor does not show it after ${ TIMEOUT / 1000 } seconds` : `It is not done after ${ TIMEOUT / 1000 } seconds` );
	}
	for ( const { result, type } of finished?.reporters ?? [] ) {
		if ( type === 'a11y' ) {
			result.violations?.forEach( ( violation ) => add( 'accessibility', `${ violation.help } (${ violation.id })`, violation.nodes[ 0 ]?.html.slice( 0, 160 ) ) );
		}
	}
	differences.filter( ( { reason } ) => ! reason ).forEach( ( { cause, texts } ) => add( 'editor', cause, texts[ 0 ].slice( 0, 80 ) ) );
	if ( options.pictures && ! error ) {
		problems.push( ...( await checkPicture( page, id, options.pictures ) ) );
	}
	return problems;
}

/** Lists each cause once, with the stories that have it. */
function report( results, seconds ) {
	const failed = results.filter( ( { problems } ) => problems.length );
	const lines = [];
	for ( const [ kind, title ] of Object.entries( KINDS ) ) {
		const causes = Map.groupBy( failed.flatMap( ( { entry, problems } ) => problems.filter( ( problem ) => problem.kind === kind ).map( ( problem ) => ( { ...problem, entry } ) ) ), ( { cause } ) => cause );
		if ( causes.size ) {
			lines.push( '', title );
		}
		for ( const [ cause, found ] of [ ...causes ].sort( ( [ , a ], [ , b ] ) => b.length - a.length ) ) {
			lines.push( `  ${ cause }` );
			if ( found[ 0 ].detail ) {
				lines.push( `    ${ found[ 0 ].detail }` );
			}
			for ( const [ component, stories ] of Map.groupBy( found, ( { entry } ) => entry.title.replace( /(^|\/)Components\//, '$1' ) ) ) {
				lines.push( `    - ${ component }: ${ stories.map( ( { entry } ) => entry.name ).join( ', ' ) }` );
			}
		}
	}
	lines.push( '', `${ results.length } ${ results.length === 1 ? 'story' : 'stories' }: ${ results.length - failed.length } passed${ failed.length ? `, ${ failed.length } failed` : '' } (${ seconds } s)` );
	return lines.join( '\n' ).trim();
}

/**
 * @param {string}   url
 * @param {Object}   options
 * @param {string}   options.filter   Part of the title or name of the stories to test.
 * @param {string}   options.browser  `chromium`, `firefox`, or `webkit`.
 * @param {number}   options.workers  How many stories are open at the same time.
 * @param {?Object}  options.pictures The `directory`, and whether to `update` them.
 * @return {boolean} Whether all stories passed.
 */
async function test( url, { filter = '', browser: name = 'chromium', workers = Math.min( 4, Math.ceil( os.availableParallelism() / 2 ) ), pictures } = {} ) {
	const { entries } = await ( await fetch( `${ url }/index.json` ) ).json();
	const queue = Object.values( entries ).filter( ( { type, tags, title, name: story } ) => type === 'story' && tags.includes( 'test' ) && `${ title } ${ story }`.toLowerCase().includes( filter.toLowerCase() ) );
	const results = [];
	const start = performance.now();
	const browser = await playwright[ name ].launch();
	try {
		const work = async () => {
			// Movements would make a story different each time.
			const page = await browser.newPage( { reducedMotion: 'reduce' } );
			await page.addInitScript( listen );
			page.on( 'pageerror', ( { message } ) => ( page.lastError = message ) );
			while ( queue.length ) {
				const entry = queue.shift();
				results.push( { entry, problems: await checkStory( page, url, entry.id, { pictures } ) } );
			}
		};
		await Promise.all( Array.from( { length: workers }, work ) );
	} finally {
		await browser.close();
	}
	results.sort( ( a, b ) => ( a.entry.id < b.entry.id ? -1 : 1 ) );
	const text = report( results, Math.round( ( performance.now() - start ) / 1000 ) );
	console.log( text );
	if ( process.env.GITHUB_STEP_SUMMARY ) {
		fs.appendFileSync( process.env.GITHUB_STEP_SUMMARY, `### Stories\n\n\`\`\`text\n${ text }\n\`\`\`\n` );
	}
	return results.length > 0 && results.every( ( { problems } ) => ! problems.length );
}

module.exports = { report, test };
