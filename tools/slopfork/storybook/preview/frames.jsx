/** Shows a story as WordPress renders it: on the site, in the editor, or both next to each other. */

import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { addons } from 'storybook/preview-api';
import axe from 'virtual:axe';
import catalog from 'virtual:wordpress-catalog';
import { compare } from './compare.mjs';

export const CHANNEL = { differences: 'wordpress/differences', markup: 'wordpress/markup' };

const post = async ( action, story ) => {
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

const waitFor = async ( find, attempts = 200 ) => {
	for ( let index = 0; index < attempts; index++ ) {
		const result = find();
		if ( result ) {
			return result;
		}
		await new Promise( ( resolve ) => setTimeout( resolve, 25 ) );
	}
	return null;
};

/** The site: loads the next version behind the one that is there, so that nothing flickers. */
function Site( { story, version, isInDocs, onReady } ) {
	const [ frames, setFrames ] = useState( [] );
	const [ height, setHeight ] = useState( isInDocs ? 120 : undefined );
	useEffect( () => {
		let isCurrent = true;
		post( 'add', story ).then( ( { id } ) => isCurrent && setFrames( ( [ shown ] ) => [ ...( shown?.isReady ? [ shown ] : [] ), { key: `${ id }-${ version }`, src: `${ catalog.base }/@story/site/${ id }?${ version }` } ] ) );
		return () => ( isCurrent = false );
	}, [ JSON.stringify( story ), version ] );
	const handleLoad = async ( { currentTarget: frame }, key ) => {
		const { contentDocument } = frame;
		const errors = contentDocument.getElementById( 'story-errors' );
		// The check for accessibility also looks into frames, if they have its code.
		frame.contentWindow.eval( axe );
		await settle( frame );
		if ( isInDocs ) {
			setHeight( Math.min( 1200, Math.max( 24, contentDocument.body.scrollHeight ) ) );
		}
		setFrames( ( current ) => current.filter( ( item ) => item.key === key ).map( ( item ) => ( { ...item, isReady: true, errors: errors && JSON.parse( errors.textContent ) } ) ) );
		onReady?.( frame );
	};
	const errors = frames.find( ( { isReady } ) => isReady )?.errors;
	return (
		<div className="wordpress-frame" style={ { height } }>
			{ frames.map( ( { key, src, isReady } ) => (
				<iframe key={ key } src={ src } title="Site" data-ready={ isReady || undefined } onLoad={ ( event ) => handleLoad( event, key ) } />
			) ) }
			{ errors && <pre className="wordpress-errors" role="alert">{ errors }</pre> }
		</div>
	);
}

/** The editor. It stays when only the content changes, because it needs a moment to start. */
function Editor( { story, version, onEdit, onReady } ) {
	const frame = useRef( null );
	const markup = useRef( null );
	const [ src, setSrc ] = useState();
	const { blocks, globals } = story;
	const handlers = useRef( {} );
	handlers.current = { onEdit, onReady };
	const connect = async () => {
		const { contentWindow } = frame.current;
		if ( ! contentWindow.wp ) {
			return;
		}
		contentWindow.onStoryChange = ( next ) => {
			markup.current = contentWindow.wp.blocks.serialize( next );
			handlers.current.onEdit?.( JSON.parse( JSON.stringify( next ) ) );
		};
		const canvas = await waitFor( () => frame.current?.contentDocument?.querySelector( 'iframe[name="editor-canvas"]' ) );
		const root = canvas && ( await waitFor( () => canvas.contentDocument?.querySelector( '.is-root-container > [data-block]' ) ) );
		if ( root ) {
			await settle( canvas );
			handlers.current.onReady?.( canvas );
		}
	};
	// Colors, languages and new code need a new document.
	useEffect( () => {
		post( 'add', story ).then( ( { id } ) => setSrc( `${ catalog.base }/@story/editor/${ id }?${ version }` ) );
	}, [ JSON.stringify( globals ), version ] );
	useEffect( () => {
		post( 'markup', { blocks, globals } ).then( ( { markup: next } ) => {
			addons.getChannel().emit( CHANNEL.markup, next );
			if ( next && markup.current !== null && markup.current !== next ) {
				frame.current?.contentWindow.setStory?.( next );
				connect();
			}
			markup.current = next;
		} );
	}, [ JSON.stringify( blocks ) ] );
	return <div className="wordpress-frame">{ src && <iframe ref={ frame } src={ src } title="Editor" data-ready onLoad={ connect } /> }</div>;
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
			// The canvas is in the document of the editor.
			if ( sides.current.editor?.contentWindow?.parent.openRequests > 0 ) {
				return schedule();
			}
			const roots = [ sides.current.site?.contentDocument?.querySelector( '.wp-block-post-content' ), sides.current.editor?.contentDocument?.querySelector( '.is-root-container' ) ];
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

export function Story( { blocks, globals, viewMode, storyId, intended, onEdit } ) {
	const [ { version, error }, setChange ] = useState( { version: 0 } );
	const [ isIdle, setIsIdle ] = useState( false );
	const isInDocs = viewMode === 'docs';
	const view = isInDocs ? 'site' : globals.view ?? 'site';
	const { variation = '', direction = '', locale = '' } = globals;
	const story = useMemo( () => ( { blocks, globals: { variation, direction, locale } } ), [ JSON.stringify( blocks ), variation, direction, locale ] );
	const [ differences, ready ] = useComparison( storyId, intended );
	const count = differences?.filter( ( { reason } ) => ! reason ).length;

	useLayoutEffect( () => {
		const listener = ( { detail } ) => setChange( detail );
		window.addEventListener( 'wordpress:change', listener );
		return () => window.removeEventListener( 'wordpress:change', listener );
	}, [] );

	const onSiteReady = ( frame ) => {
		window.dispatchEvent( new CustomEvent( 'wordpress:ready', { detail: { storyId, frame } } ) );
		ready( 'site' )( frame );
		setIsIdle( true );
	};
	const onEditorReady = useMemo( () => ready( 'editor' ), [ ready ] );
	const hasEditor = ! isInDocs && ( view !== 'site' || isIdle );
	return (
		<div className={ `wordpress-story is-${ view } ${ isInDocs ? 'is-in-docs' : '' }` }>
			{ error && <pre className="wordpress-errors" role="alert">{ error }</pre> }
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
