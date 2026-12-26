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
import { getSnapshot, type Snapshot } from './same-versions';

export interface VersionProblem {
	clientId: string;
	type: string;
	message: string;
}

/** A stylesheet or font that does not load must not keep the versions hidden. */
const LONGEST_WAIT = 2000;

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
	if ( state?.selector && desktop && ! OPENS.test( state.selector ) ) {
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
 * Whether a version looks as it will. Without its stylesheets, all of them look the same.
 *
 * @param target The document of the version.
 */
const isLoaded = ( target?: Document ) =>
	!! target?.querySelector( '.is-root-container [data-block]' ) &&
	target.fonts.status === 'loaded' &&
	[ ...target.querySelectorAll( 'link[rel="stylesheet"]' ) ].every(
		( link ) => ( link as HTMLLinkElement ).sheet
	);

/**
 * Checks each version when nobody has changed something for a moment, one at a time, so that it
 * never holds up someone who types.
 *
 * @param versions  All versions.
 * @param activeKey The one that the canvas has.
 * @return The problems by version, what each of them looks like, and functions for the documents.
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
	const [ snapshots, setSnapshots ] =
		useState< Record< string, Snapshot > >();
	const hasSnapshotsRef = useRef( false );
	const waitsSinceRef = useRef< number >( undefined );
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
		const start = () => {
			if ( isCanceled ) {
				return;
			}
			const documents = documentsRef.current;
			const isFirst = ! hasSnapshotsRef.current;
			waitsSinceRef.current ??= window.performance.now();
			// The versions only show after this, so it does not wait for a quiet moment.
			if (
				isFirst &&
				window.performance.now() - waitsSinceRef.current <
					LONGEST_WAIT &&
				versionsRef.current.some(
					( { key } ) => ! isLoaded( documents.get( key ) )
				)
			) {
				timeout = window.setTimeout( start, 16 );
				return;
			}
			const queue = versionsRef.current.filter( ( { key } ) =>
				documents.has( key )
			);
			const found: Record< string, VersionProblem[] > = {};
			const looks: Record< string, Snapshot > = {};
			if ( isFirst ) {
				hasSnapshotsRef.current = true;
				for ( const { key } of queue ) {
					looks[ key ] = getSnapshot( documents.get( key )! );
				}
				setSnapshots( { ...looks } );
			}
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
					setSnapshots( looks );
					return;
				}
				const target = documents.get( version.key );
				if ( target?.defaultView ) {
					found[ version.key ] = findProblems(
						version,
						target,
						documents.get( 'Desktop' )
					);
					looks[ version.key ] = getSnapshot( target );
				}
				runWhenIdle( next );
			};
			runWhenIdle( next );
		};
		timeout = window.setTimeout(
			start,
			hasSnapshotsRef.current ? DELAY : 0
		);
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
	return { problems, snapshots, setDocument, check };
}
