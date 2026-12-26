import clsx from 'clsx';
import { useEvent } from '@wordpress/compose';
import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import { Button as WCButton } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import { inertValue } from '@wordpress/react-inert-value';
import { Icon, Stack, Text } from '@wordpress/ui';
import { putIntoState } from '@wordpress/layout-checks';
import type { CSSProperties } from 'react';
import ProblemMark from './problem-mark';
import { getRange } from '../../utils/device-type';
import {
	createEmptyDocument,
	type CopiedDocument,
	type DocumentCopy,
} from './copy-document';
import { getPosition, type Position } from './position';
import type { Version } from './get-versions';
import type { VersionProblem } from './use-layout-problems';

// Before the size of the content is known. A block with the height of the screen keeps it.
const SCREEN_HEIGHT = 800;
/** Also a component without content can be clicked. */
const SMALLEST_HEIGHT = 40;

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
	/** The height of the canvas, which also has hints and buttons to edit. */
	canvasHeight: number;
	problems: VersionProblem[];
	/** The screen sizes that look like this one. They do not show. */
	others: Version[];
	/** Whether they are the same to the pixel. */
	isExact: boolean;
	onShowOthers: () => void;
	/** Whether another version shows in place of this one. */
	isHidden: boolean;
	/** The width that the component has, if it is not all of the screen. */
	componentWidth?: number;
	onOpen: ( version: Version, position?: Position ) => void;
	/** Gets the document once it is there, and nothing when it goes away. */
	onChangeDocument: ( key: string, target?: Document ) => void;
	/** Called after the content of the version changed. */
	onUpdate: () => void;
}

const NO_STATES = {};

// Visitors do not see the hints of the editor where a text is missing.
const WITHOUT_HINTS =
	':has(> [data-rich-text-placeholder]), p:has(> a:only-child:empty){display:none!important}';

// People click into each text of a copy, and only the block it belongs to matters then.
const REACHABLE =
	'*{pointer-events:auto!important;user-select:text!important;-webkit-user-select:text!important}';

const getLimit = (
	limits: ( number | undefined )[],
	pick: ( ...values: number[] ) => number
) =>
	// Together with a size that has no limit, there is none.
	limits.includes( undefined )
		? undefined
		: pick( ...( limits as number[] ) );

/** Shows one version of the component: a copy of the canvas in a screen of its size. */
export default function Frame( {
	version,
	source,
	css,
	scale,
	isActive,
	canvasHeight,
	problems,
	others,
	isExact,
	onShowOthers,
	isHidden,
	componentWidth,
	onOpen,
	onChangeDocument,
	onUpdate,
}: FrameProps ) {
	const { key, label, icon, width, state } = version;
	const ranges = [ version, ...others ].map( ( { range } ) => range ?? [] );
	const first = getLimit(
		ranges.map( ( [ start ] ) => start ),
		Math.min
	);
	const last = getLimit(
		ranges.map( ( [ , end ] ) => end ),
		Math.max
	);
	const merged =
		first === undefined && last === undefined
			? __( 'All screens' )
			: getRange( first, last );
	const detail = others.length ? merged : version.detail;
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
		copyRef.current?.setStyles( css + WITHOUT_HINTS + REACHABLE );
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
		if ( block && stateSelector ) {
			putIntoState( block, stateSelector );
		}
	}, [ stateId, stateName, stateSelector, source, frameDocument ] );

	const height =
		( isActive && canvasHeight ) || ( box?.height ?? SCREEN_HEIGHT );
	const isPart = !! componentWidth && componentWidth < width;
	return (
		<li
			className={ clsx( 'editor-all-versions__version', {
				'is-active': isActive,
				'is-hidden': isHidden,
			} ) }
			inert={ inertValue( isHidden ) }
		>
			<Stack
				className="editor-all-versions__header"
				align="center"
				gap="xs"
			>
				<button
					type="button"
					className="editor-all-versions__title"
					title={ label }
					aria-pressed={ isActive }
					aria-label={ sprintf(
						/* translators: %s: Name of a version of a component, such as "Tablet". */
						__( 'Edit “%s”' ),
						label
					) }
					onClick={ () => open() }
				>
					{ icon && <Icon icon={ icon } size={ 20 } /> }
					<span>{ label }</span>
				</button>
				{ problems.length > 0 && (
					<ProblemMark
						problems={ problems }
						onSelect={ ( clientId ) => open( { clientId } ) }
					/>
				) }
				{ detail && (
					<Text
						variant="body-sm"
						className="editor-all-versions__detail"
					>
						{ detail }
					</Text>
				) }
				{ others.length > 0 && (
					<WCButton
						className="editor-all-versions__others"
						size="small"
						variant="tertiary"
						onClick={ onShowOthers }
					>
						{ isExact
							? sprintf(
									/* translators: %d: The number of screen sizes that look the same. */
									_n(
										'Same in %d more size',
										'Same in %d more sizes',
										others.length
									),
									others.length
								)
							: sprintf(
									/* translators: %d: The number of screen sizes that look nearly the same. */
									_n(
										'Nearly the same in %d more size',
										'Nearly the same in %d more sizes',
										others.length
									),
									others.length
								) }
					</WCButton>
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
							height: Math.max( SMALLEST_HEIGHT, height * scale ),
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
			</div>
		</li>
	);
}
