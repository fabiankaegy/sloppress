/** Shows a story as WordPress renders it: on the site, in the editor, or both next to each other. */

import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { addons } from 'storybook/preview-api';
import axe from 'virtual:axe';
import catalog from 'virtual:wordpress-catalog';
import { compare } from './compare.mjs';

export const CHANNEL = { canSave: 'wordpress/can-save', differences: 'wordpress/differences', markup: 'wordpress/markup' };

/** The name of a story in a Storybook that `static.js` has built. */
const getKey = async ( text ) => [ ...new Uint8Array( await crypto.subtle.digest( 'SHA-256', new TextEncoder().encode( text ) ) ) ].map( ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' ).slice( 0, 16 );

const post = async ( action, story ) => {
	if ( catalog.isStatic ) {
		if ( ! window.isSecureContext ) {
			throw new Error( 'Open this Storybook with https. Browsers do not have what it needs without it.' );
		}
		const id = await getKey( JSON.stringify( story ) );
		if ( action === 'add' ) {
			return { id };
		}
		const saved = await fetch( `${ catalog.base }/@story/${ action }/${ id }.json` );
		if ( ! saved.ok ) {
			throw new Error( 'This is a copy of the Storybook, without PHP. It has the stories as they are, so nothing can be changed here.' );
		}
		return saved.json();
	}
	const response = await fetch( `${ catalog.base }/@story/${ action }`, { method: 'POST', body: JSON.stringify( story ) } );
	if ( ! response.ok ) {
		throw new Error( await response.text() );
	}
	return response.json();
};

/** Waits until fonts and images are there, and nothing moves anymore. */
async function settle( { contentDocument } ) {
	await contentDocument.fonts?.ready;
	await Promise.all( [ ...contentDocument.images ].filter( ( { complete, loading } ) => ! complete && loading !== 'lazy' ).map( ( image ) => image.decode().catch( () => {} ) ) );
	await new Promise( ( resolve ) => contentDocument.defaultView.requestAnimationFrame( () => setTimeout( resolve ) ) );
}

/** Waits up to a minute, because the editor starts slowly on some computers. */
const waitFor = async ( find, attempts = 2400 ) => {
	for ( let index = 0; index < attempts; index++ ) {
		const result = find();
		if ( result ) {
			return result;
		}
		await new Promise( ( resolve ) => setTimeout( resolve, 25 ) );
	}
	return null;
};

let serializer = {};

/**
 * Returns the block markup of a story. PHP can write that of most blocks. For the others, this needs their `save`
 * function, so it starts an editor that nobody sees, and keeps it.
 */
async function getMarkup( blocks, version, locale ) {
	const { error, guess, markup, needsEditor } = await post( 'markup', { blocks, ...( locale && { globals: { locale } } ) } );
	if ( error ) {
		throw new Error( error );
	}
	if ( ! needsEditor ) {
		return markup;
	}
	if ( serializer.version !== version ) {
		serializer.frame?.remove();
		const frame = document.createElement( 'iframe' );
		Object.assign( frame, { hidden: true, title: 'Block markup' } );
		serializer = {
			version,
			frame,
			isReady: post( 'add', {} ).then( ( { id } ) => {
				frame.src = `${ catalog.base }/@story/editor/${ id }?${ version }`;
				document.body.append( frame );
				return new Promise( ( resolve ) => frame.addEventListener( 'load', resolve, { once: true } ) );
			} ),
		};
	}
	const { frame, isReady } = serializer;
	await isReady;
	if ( ! frame.contentWindow.toMarkup ) {
		throw new Error( frame.contentDocument.getElementById( 'story-error' )?.textContent ?? 'The editor does not start, and only it can write the HTML of this block. The console of the browser has the reason.' );
	}
	let written;
	try {
		written = frame.contentWindow.toMarkup( blocks );
	} catch ( failure ) {
		if ( ! guess ) {
			throw failure;
		}
		written = guess;
	}
	// For `static.js`.
	( window.wordpressMarkup ??= [] ).push( { blocks, markup: written } );
	return written;
}

/** The markup of the last blocks, or why there is none. */
function useMarkup( blocks, version, locale ) {
	const [ result, setResult ] = useState( {} );
	const key = JSON.stringify( [ blocks, version, locale ] );
	useEffect( () => {
		let isCurrent = true;
		getMarkup( blocks, version, locale ).then(
			( markup ) => {
				if ( isCurrent ) {
					addons.getChannel().emit( CHANNEL.markup, markup );
					setResult( { key, markup } );
				}
			},
			( { message } ) => isCurrent && setResult( { key, error: message } )
		);
		return () => ( isCurrent = false );
	}, [ key ] );
	return { ...result, isCurrent: result.key === key };
}

/** What a site shows. It only loads again when this changes. */
const getSiteKey = ( story, version ) => JSON.stringify( [ story, version ] );

/** The site: loads the next version behind the one that is there, so that nothing flickers. */
function Site( { story, version, isInDocs, onReady } ) {
	const [ frames, setFrames ] = useState( [] );
	const shows = getSiteKey( story, version );
	const [ height, setHeight ] = useState( isInDocs ? 120 : undefined );
	useEffect( () => {
		let isCurrent = true;
		post( 'add', story ).then( ( { id } ) => isCurrent && setFrames( ( [ shown ] ) => [ ...( shown?.isReady ? [ shown ] : [] ), { key: `${ id }-${ version }`, shows, src: `${ catalog.base }/@story/site/${ id }${ catalog.isStatic ? '.html' : `?${ version }` }` } ] ) );
		return () => ( isCurrent = false );
	}, [ shows ] );
	const handleLoad = async ( { currentTarget: frame }, { key, shows: shown } ) => {
		const { contentDocument } = frame;
		const errors = contentDocument.getElementById( 'story-errors' );
		const fatal = contentDocument.getElementById( 'story-error' );
		if ( fatal ) {
			// It shows in the message below.
			fatal.hidden = true;
		}
		// The check for accessibility also looks into frames, if they have its code.
		frame.contentWindow.eval( axe );
		await settle( frame );
		if ( isInDocs ) {
			setHeight( Math.min( 1200, Math.max( 24, contentDocument.body.scrollHeight ) ) );
		}
		setFrames( ( current ) => {
			const item = current.find( ( candidate ) => candidate.key === key );
			// A newer version can take its place while this one gets ready. That one has to stay then.
			return item ? [ { ...item, isReady: true, errors: fatal?.textContent ?? ( errors && JSON.parse( errors.textContent ) ) } ] : current;
		} );
		if ( frame.isConnected ) {
			onReady?.( frame, shown );
		}
	};
	const errors = frames.find( ( { isReady } ) => isReady )?.errors;
	return (
		<div className="wordpress-frame" style={ { height } }>
			{ frames.map( ( item ) => (
				<iframe key={ item.key } src={ item.src } title="Site" data-ready={ item.isReady || undefined } onLoad={ ( event ) => handleLoad( event, item ) } />
			) ) }
			{ errors && <Message>{ errors }</Message> }
		</div>
	);
}

/** The editor. It stays when only the content changes, because it needs a moment to start. */
function Editor( { story, version, onEdit, onReady } ) {
	const frame = useRef( null );
	const markup = useRef( null );
	/** What the document in the frame started with. */
	const loaded = useRef( null );
	const [ src, setSrc ] = useState();
	const { markup: content, globals } = story;
	const handlers = useRef( {} );
	handlers.current = { onEdit, onReady };
	const connect = async () => {
		const { contentWindow } = frame.current;
		if ( ! contentWindow.wp ) {
			return;
		}
		// Some blocks change their own attributes when they load. Only what people change is for the story.
		const listen = ( { document: { documentElement } } ) => [ 'pointerdown', 'keydown', 'drop', 'paste' ].forEach( ( type ) => documentElement.addEventListener( type, () => ( contentWindow.isUsed = true ), { capture: true, once: true } ) );
		listen( contentWindow );
		contentWindow.onStoryChange = ( next ) => {
			if ( ! contentWindow.isUsed ) {
				return;
			}
			markup.current = contentWindow.wp.blocks.serialize( next );
			handlers.current.onEdit?.( JSON.parse( JSON.stringify( next ) ) );
		};
		const canvas = await waitFor( () => frame.current?.contentDocument?.querySelector( 'iframe[name="editor-canvas"]' ) );
		const root = canvas && ( await waitFor( () => canvas.contentDocument?.querySelector( '.is-root-container > [data-block]' ) ) );
		if ( root ) {
			listen( canvas.contentWindow );
			await settle( canvas );
			handlers.current.onReady?.( canvas );
		}
	};
	/** The content can change after the frame asked for a new document, and before that is there. */
	const handleLoad = () => {
		if ( loaded.current !== markup.current ) {
			frame.current.contentWindow.setStory?.( markup.current );
		}
		connect();
	};
	// Colors, languages and new code need a new document.
	useEffect( () => {
		post( 'add', story ).then( ( { id } ) => {
			loaded.current = content;
			setSrc( `${ catalog.base }/@story/editor/${ id }?${ version }` );
		} );
	}, [ JSON.stringify( globals ), version ] );
	useEffect( () => {
		if ( markup.current !== null && markup.current !== content ) {
			frame.current?.contentWindow.setStory?.( content );
			connect();
		}
		markup.current = content;
	}, [ content ] );
	return <div className="wordpress-frame">{ src && <iframe ref={ frame } src={ src } title="Editor" data-ready onLoad={ handleLoad } /> }</div>;
}

/**
 * Compares both sides whenever nothing has moved for a moment, and emits what is different.
 *
 * @param {string}        storyId
 * @param {string|Object} intended Why a difference is right: one reason for all of them, or one for each `property`.
 */
function useComparison( storyId, intended ) {
	const sides = useRef( {} );
	const [ differences, setDifferences ] = useState( null );
	const ready = useMemo( () => {
		let timeout;
		const observers = {};
		const run = () => {
			const { contentDocument: canvas, contentWindow } = sides.current.editor ?? {};
			// The canvas is in the document of the editor. On a slow computer, a block still shows that it loads for a
			// while after its answer is there, and before it asks.
			if ( contentWindow?.parent.isLoading() || canvas?.querySelector( '.is-root-container .components-spinner' ) ) {
				return schedule();
			}
			const roots = [ sides.current.site?.contentDocument?.querySelector( '.wp-block-post-content, .wp-site-blocks' ), sides.current.editor?.contentDocument?.querySelector( '.is-root-container' ) ];
			if ( roots.every( Boolean ) && sides.current.site.clientWidth ) {
				const result = compare( ...roots ).map( ( difference ) => ( { ...difference, reason: typeof intended === 'string' ? intended : intended?.[ difference.property ] } ) );
				// To compare hides the hints of the editor for a moment.
				observers.editor.takeRecords();
				setDifferences( result );
				addons.getChannel().emit( CHANNEL.differences, { storyId, differences: result } );
			}
		};
		const schedule = () => {
			clearTimeout( timeout );
			timeout = setTimeout( run, 250 );
		};
		return ( side ) => ( frame ) => {
			sides.current[ side ] = frame;
			const { MutationObserver, ResizeObserver } = frame.contentWindow;
			observers[ side ]?.disconnect();
			observers[ side ] = new MutationObserver( schedule );
			observers[ side ].observe( frame.contentDocument.documentElement, { attributes: true, characterData: true, childList: true, subtree: true } );
			new ResizeObserver( schedule ).observe( frame.contentDocument.body );
			schedule();
		};
	}, [ storyId, JSON.stringify( intended ) ] );
	return [ differences, ready ];
}

/**
 * A component that is not a block has the colors and fonts of the theme, too. The story waits for them, because the
 * check for accessibility would otherwise look at other colors.
 */
export async function loadThemeStyles( { variation = '', direction = '', locale = '' } ) {
	const { id } = await post( 'add', { globals: { variation, direction, locale } } );
	const href = `${ catalog.base }/@story/styles/${ id }${ catalog.isStatic ? '.css' : '' }`;
	const before = document.getElementById( 'theme-styles' );
	if ( before?.getAttribute( 'href' ) === href ) {
		return;
	}
	const link = Object.assign( document.createElement( 'link' ), { id: 'theme-styles', rel: 'stylesheet', href } );
	await new Promise( ( resolve ) => {
		link.onload = link.onerror = resolve;
		document.head.append( link );
	} );
	before?.remove();
}

/** What is wrong, in the place of the story. */
const Message = ( { children } ) => (
	<pre className="wordpress-errors" role="alert">
		{ children }
	</pre>
);

export function Story( { blocks, canSave, globals, viewMode, storyId, template, intended, error: ownError, onEdit } ) {
	const [ { version, error }, setChange ] = useState( window.wordpressChange ?? { version: 0, error: catalog.error } );
	const [ site, setSite ] = useState( null );
	const isInDocs = viewMode === 'docs';
	const view = isInDocs ? 'site' : globals.view ?? 'site';
	const { variation = '', direction = '', locale = '', scheme = '' } = globals;
	const { markup, error: markupError, isCurrent } = useMarkup( blocks, version, locale );
	const story = useMemo( () => ( { markup, template, globals: { variation, direction, locale, ...( scheme && { scheme } ) } } ), [ markup, template, variation, direction, locale, scheme ] );
	const [ differences, ready ] = useComparison( storyId, intended );
	const count = differences?.filter( ( { reason } ) => ! reason ).length;

	useEffect( () => addons.getChannel().emit( CHANNEL.canSave, { storyId, canSave } ), [ storyId, canSave ] );
	useLayoutEffect( () => {
		const listener = ( { detail } ) => setChange( detail );
		window.addEventListener( 'wordpress:change', listener );
		return () => window.removeEventListener( 'wordpress:change', listener );
	}, [] );

	const onSiteReady = ( frame, shows ) => {
		ready( 'site' )( frame );
		setSite( { frame, shows } );
	};
	const onEditorReady = useMemo( () => ready( 'editor' ), [ ready ] );
	// An empty file also stops the build of the project, whose message says less.
	const message = [ ...new Set( [ ownError, error ?? markupError ] ) ].filter( Boolean ).join( '\n\n' );
	// Storybook waits for this after each render, also for one that shows only an error or changes nothing on the site.
	// Without an answer, it would keep all changes after that to itself.
	useEffect( () => {
		const isShown = isCurrent && site?.shows === getSiteKey( story, version );
		if ( ownError || error || ( isCurrent && markupError ) || isShown ) {
			window.dispatchEvent( new CustomEvent( 'wordpress:ready', { detail: { storyId, frame: message ? undefined : site.frame } } ) );
		}
	} );
	if ( message && ( markup === undefined || ownError ) ) {
		return <Message>{ message }</Message>;
	}
	if ( markup === undefined ) {
		return null;
	}
	const hasEditor = ! isInDocs && view !== 'static' && ! catalog.isStatic && ( view !== 'site' || site );
	return (
		<div className={ `wordpress-story is-${ view } ${ isInDocs ? 'is-in-docs' : '' }` }>
			{ message && <Message>{ message }</Message> }
			<section aria-label="Site">
				{ view === 'both' && <h2>Site</h2> }
				<Site story={ story } version={ version } isInDocs={ isInDocs } onReady={ onSiteReady } />
			</section>
			{ hasEditor && (
				<section aria-label="Editor" inert={ view === 'site' }>
					{ view === 'both' && <h2>Editor{ differences && <span data-differences={ JSON.stringify( differences ) }>{ count ? `${ count } ${ count === 1 ? 'difference' : 'differences' }` : differences.length ? 'Differs as intended' : 'Looks the same' }</span> }</h2> }
					<Editor story={ story } version={ version } onEdit={ onEdit } onReady={ onEditorReady } />
				</section>
			) }
		</div>
	);
}
