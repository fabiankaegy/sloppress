import clsx from 'clsx';
import { useEvent } from '@wordpress/compose';
import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Icon, Stack, Text } from '@wordpress/ui';
import { putIntoState } from '@wordpress/layout-checks';
import type { CSSProperties } from 'react';
import {
	createEmptyDocument,
	type CopiedDocument,
	type DocumentCopy,
} from './copy-document';
import { getPosition, type Position } from './position';
import type { Version } from './get-versions';
import Pins from './pins';
import type { VersionProblem } from './use-layout-problems';

/** Before the size of the content is known. A block with the height of the screen keeps it. */
const SCREEN_HEIGHT = 800;

interface Box {
	left: number;
	width: number;
	height: number;
	background: string;
}

interface FrameProps {
	version: Version;
	/** What it is a copy of. */
	source?: CopiedDocument;
	/** The styles of this view. */
	css: string;
	scale: number;
	isActive: boolean;
	problems: VersionProblem[];
	onOpen: ( version: Version, position?: Position ) => void;
	/** Gets the document once it is there, and nothing when it goes away. */
	onChangeDocument: ( key: string, target?: Document ) => void;
	/** Called after the content of the version changed. */
	onUpdate: () => void;
}

const NO_STATES = {};

/** People click into each text of a copy, and only the block it belongs to matters then. */
const REACHABLE =
	'*{pointer-events:auto!important;user-select:text!important;-webkit-user-select:text!important}';

/** Shows one version of the component: a copy of the canvas in a screen of its size. */
export default function Frame( {
	version,
	source,
	css,
	scale,
	isActive,
	problems,
	onOpen,
	onChangeDocument,
	onUpdate,
}: FrameProps ) {
	const { key, label, detail, icon, width, state } = version;
	const ref = useRef< HTMLIFrameElement >( null );
	const copyRef = useRef< DocumentCopy >( undefined );
	const [ box, setBox ] = useState< Box >();
	const [ frameDocument, setFrameDocument ] = useState< Document >();
	const open = useEvent( ( position?: Position ) =>
		onOpen( version, position )
	);

	useLayoutEffect( () => {
		const target = createEmptyDocument( ref.current! );
		setFrameDocument( target );
		// The links and buttons in a copy do nothing.
		const handleClick = ( event: MouseEvent ) => {
			event.preventDefault();
			open( getPosition( target, event ) );
		};
		target.addEventListener( 'click', handleClick );
		return () => target.removeEventListener( 'click', handleClick );
	}, [ open ] );

	useLayoutEffect( () => {
		if ( ! source || ! frameDocument ) {
			return;
		}
		const copy = source.copyTo( frameDocument );
		copyRef.current = copy;
		const root =
			frameDocument.querySelector< HTMLElement >( '.is-root-container' )!;
		const measure = () => {
			const {
				left,
				width: rootWidth,
				height,
			} = root.getBoundingClientRect();
			const next = {
				left,
				width: rootWidth,
				height: Math.ceil( height ),
				background: frameDocument.defaultView!.getComputedStyle(
					frameDocument.body
				).backgroundColor,
			};
			setBox( ( previous ) =>
				previous &&
				Object.entries( next ).every(
					( [ name, value ] ) =>
						previous[ name as keyof Box ] === value
				)
					? previous
					: next
			);
		};
		// It also calls this the first time.
		const observer = new window.ResizeObserver( () => {
			measure();
			onUpdate();
		} );
		observer.observe( root );
		const unsubscribe = source.subscribe( onUpdate );
		onChangeDocument( key, frameDocument );
		return () => {
			observer.disconnect();
			unsubscribe();
			copy.stop();
			onChangeDocument( key );
		};
	}, [ source, frameDocument, key, onChangeDocument, onUpdate ] );

	useLayoutEffect( () => {
		copyRef.current?.setStyles( css + REACHABLE );
	}, [ css, source, frameDocument ] );
	const stateId = state?.clientId;
	const stateName = state?.name;
	const stateSelector = state?.selector;
	useLayoutEffect( () => {
		if ( ! stateId || ! frameDocument ) {
			copyRef.current?.setStates( NO_STATES );
			return;
		}
		copyRef.current?.setStates( { [ stateId ]: stateName! } );
		const block = frameDocument.querySelector(
			`[data-block="${ stateId }"]`
		);
		if ( block ) {
			putIntoState( block, stateSelector! );
		}
	}, [ stateId, stateName, stateSelector, source, frameDocument ] );

	const isPart = !! box && box.width < width;
	return (
		<li
			className={ clsx( 'editor-all-versions__version', {
				'is-active': isActive,
			} ) }
		>
			<Stack
				className="editor-all-versions__header"
				align="center"
				gap="xs"
			>
				<button
					type="button"
					className="editor-all-versions__title"
					aria-pressed={ isActive }
					aria-label={ sprintf(
						/* translators: %s: Name of a version of a component, such as "Tablet". */
						__( 'Edit “%s”' ),
						label
					) }
					onClick={ () => open() }
				>
					{ icon && <Icon icon={ icon } size={ 20 } /> }
					{ label }
				</button>
				{ detail && (
					<Text
						variant="body-sm"
						className="editor-all-versions__detail"
					>
						{ detail }
					</Text>
				) }
			</Stack>
			<div
				className={ clsx( 'editor-all-versions__frame', {
					'is-part': isPart,
				} ) }
				style={ { backgroundColor: box?.background } }
			>
				<div
					className="editor-all-versions__screen"
					style={
						{
							width: ( box?.width ?? width ) * scale,
							height: ( box?.height ?? SCREEN_HEIGHT ) * scale,
							anchorName: isActive
								? '--active-version'
								: undefined,
						} as CSSProperties
					}
				>
					<iframe
						ref={ ref }
						title={ label }
						aria-hidden="true"
						tabIndex={ -1 }
						style={ {
							width,
							height: box?.height ?? SCREEN_HEIGHT,
							transform: `scale(${ scale }) translateX(${ -(
								box?.left ?? 0
							) }px)`,
							visibility: box ? undefined : 'hidden',
						} }
					/>
				</div>
				{ /* The canvas has marks of its own. */ }
				{ ! isActive && (
					<Pins
						target={ frameDocument }
						problems={ problems }
						scale={ scale }
						left={ box?.left ?? 0 }
						height={ box?.height }
						onSelect={ ( clientId ) => open( { clientId } ) }
					/>
				) }
			</div>
		</li>
	);
}
