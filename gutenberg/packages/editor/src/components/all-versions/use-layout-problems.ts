import { useDispatch } from '@wordpress/data';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import {
	differsOnlyInColor,
	findLayoutProblems,
	getOnlyColorMessage,
} from '@wordpress/layout-checks';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import type { Version } from './get-versions';

export interface VersionProblem {
	clientId: string;
	type: string;
	message: string;
}

/** After the last change. Nobody wants a warning about half of a word. */
const DELAY = 500;

/** What the editor shows where content is missing. */
const EDITOR_HINTS =
	'.components-placeholder, [data-empty="true"], :has(> [data-rich-text-placeholder])';

/** A state that opens something is never only a color. */
const OPENS = /aria-expanded|\[open\]/;

function findProblems(
	{ label, state }: Version,
	target: Document,
	desktop?: Document
): VersionProblem[] {
	const root = target.querySelector( '.is-root-container' );
	if ( ! root ) {
		return [];
	}
	const problems = findLayoutProblems( root, {
		blockSelector: '[data-block]',
		ignoredSelector: EDITOR_HINTS,
	} ).map( ( { block, type, message } ) => ( {
		clientId: block.getAttribute( 'data-block' )!,
		type,
		message,
	} ) );
	if ( state && desktop && ! OPENS.test( state.selector ) ) {
		const [ block, before ] = [ target, desktop ].map( ( item ) =>
			item.querySelector( `[data-block="${ state.clientId }"]` )
		);
		if ( block && before && differsOnlyInColor( block, before ) ) {
			problems.push( {
				clientId: state.clientId,
				type: 'only-color',
				message: getOnlyColorMessage( label ),
			} );
		}
	}
	return problems;
}

/**
 * Checks each version when nobody has changed something for a moment, one at a time, so that it
 * never holds up someone who types.
 *
 * @param versions  All versions.
 * @param activeKey The one that the canvas has.
 * @return The problems by version, and functions for the documents.
 */
export default function useLayoutProblems(
	versions: Version[],
	activeKey: string
) {
	const documentsRef = useRef( new Map< string, Document >() );
	const versionsRef = useRef( versions );
	const [ problems, setProblems ] = useState<
		Record< string, VersionProblem[] >
	>( {} );
	const { setLayoutProblems } = unlock( useDispatch( editorStore ) );

	useEffect( () => {
		versionsRef.current = versions;
	}, [ versions ] );

	const cancelRef = useRef( () => {} );
	const check = useCallback( () => {
		cancelRef.current();
		let timeout = 0;
		let isCanceled = false;
		cancelRef.current = () => {
			isCanceled = true;
			window.clearTimeout( timeout );
		};
		const runWhenIdle = ( callback: () => void ) => {
			if ( window.requestIdleCallback ) {
				window.requestIdleCallback( callback, { timeout: 1000 } );
			} else {
				timeout = window.setTimeout( callback, 16 );
			}
		};
		timeout = window.setTimeout( () => {
			const documents = documentsRef.current;
			const queue = versionsRef.current.filter( ( { key } ) =>
				documents.has( key )
			);
			const found: Record< string, VersionProblem[] > = {};
			const next = () => {
				if ( isCanceled ) {
					return;
				}
				const version = queue.shift();
				if ( ! version ) {
					setProblems( ( previous ) =>
						JSON.stringify( previous ) === JSON.stringify( found )
							? previous
							: found
					);
					return;
				}
				const target = documents.get( version.key );
				if ( target?.defaultView ) {
					found[ version.key ] = findProblems(
						version,
						target,
						documents.get( 'Desktop' )
					);
				}
				runWhenIdle( next );
			};
			runWhenIdle( next );
		}, DELAY );
	}, [] );
	useEffect(
		() => () => {
			cancelRef.current();
			setLayoutProblems( [] );
		},
		[ setLayoutProblems ]
	);

	useEffect( () => {
		setLayoutProblems(
			versions.flatMap( ( { key, label } ) =>
				( problems[ key ] ?? [] ).map( ( problem ) => ( {
					...problem,
					version: key,
					versionLabel: label,
					isInCanvas: key === activeKey,
				} ) )
			)
		);
	}, [ problems, versions, activeKey, setLayoutProblems ] );

	const setDocument = useCallback(
		( key: string, target?: Document ) => {
			if ( target ) {
				documentsRef.current.set( key, target );
			} else {
				documentsRef.current.delete( key );
			}
			check();
		},
		[ check ]
	);
	return { problems, setDocument, check };
}
