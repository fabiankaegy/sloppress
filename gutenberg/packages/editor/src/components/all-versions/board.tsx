import { store as blockEditorStore } from '@wordpress/block-editor';
import { store as blocksStore, type Block } from '@wordpress/blocks';
import clsx from 'clsx';
import { useEvent } from '@wordpress/compose';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import {
	createPortal,
	useCallback,
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { speak } from '@wordpress/a11y';
import { __, sprintf } from '@wordpress/i18n';
import { privateApis as patternsPrivateApis } from '@wordpress/patterns';
import { store as editorStore } from '../../store';
import type { ViewportSettings } from '../../utils/types';
import { unlock } from '../../lock-unlock';
import Bar, { type FoundProblem } from './bar';
import { watchDocument, type CopiedDocument } from './copy-document';
import Frame from './frame';
import Row from './row';
import {
	getChoicesKey,
	getCombination,
	getDesignedSizes,
	getOptionGroups,
	getSizes,
	getSpaces,
	getStates,
	type PatternOptionOverview,
	type Version,
	type VersionGroup,
} from './get-versions';
import Look, { useContentContext } from './look';
import useContent from './use-content';
import { findText, type Position } from './position';
import { useThrottledValue } from './use-throttled-value';
import useComponentWidth from './use-component-width';
import useLayoutProblems from './use-layout-problems';
import { getSameVersions, isIdentical } from './same-versions';
import { getScale } from './get-scale';
import {
	getHiddenBlocks,
	getStylesWithout,
	getVersionStyles,
} from './version-styles';

type Attributes = Record< string, unknown >;

const {
	getChoiceAttributes,
	getOptionPresets,
	getPatternOptions,
	withAttributes,
} = unlock( patternsPrivateApis ) as {
	getChoiceAttributes: (
		blocks: Block[],
		choices: Record< string, string >,
		presets: unknown
	) => Record< string, Attributes >;
	getOptionPresets: ( settings: object ) => unknown;
	getPatternOptions: (
		blocks: Block[],
		presets: unknown
	) => PatternOptionOverview[];
	withAttributes: (
		blocks: Block[],
		attributes: Record< string, Attributes >
	) => Block[];
};

const DESKTOP = 'Desktop';
// What the blocks look like when each option has its default.
const DEFAULT_LOOK = 'default';
const PADDING = 24;

// The choices that change attributes, and do not only leave out blocks.
const getDesignChoices = ( version?: Version ) =>
	version?.choices?.filter( ( { hasAttributes } ) => hasAttributes ) ?? [];

// The versions whose blocks have other attributes, or another post, need a render of their own.
const getLook = ( version: Version ) =>
	version.content || getDesignChoices( version ).length
		? version.key
		: DEFAULT_LOOK;

/**
 * Watches the canvas while the view is open.
 *
 * @param canvas The element around the canvas.
 */
function useCanvasDocument( canvas: HTMLElement | null ) {
	const [ source, setSource ] = useState< {
		target: Document;
		copied: CopiedDocument;
	} >();
	useLayoutEffect( () => {
		if ( ! canvas ) {
			return;
		}
		let frame = 0;
		let copied: CopiedDocument | undefined;
		const connect = () => {
			const target = canvas.querySelector< HTMLIFrameElement >(
				'iframe[name="editor-canvas"]'
			)?.contentDocument;
			if ( target?.querySelector( '.is-root-container' ) ) {
				copied = watchDocument( target );
				setSource( { target, copied } );
			} else {
				frame = window.requestAnimationFrame( connect );
			}
		};
		connect();
		return () => {
			window.cancelAnimationFrame( frame );
			copied?.stop();
			setSource( undefined );
		};
	}, [ canvas ] );
	return source;
}

// Sets the attributes that are gone to `undefined`, because an update keeps the others.
const unsetMissing = ( before: Attributes, after: Attributes ) => ( {
	...Object.fromEntries(
		Object.keys( before ).map( ( key ) => [ key, undefined ] )
	),
	...after,
} );

// Returns a function that makes the blocks in the canvas look like the choice of a version.
function useShowChoice() {
	const registry = useRegistry();
	return useCallback(
		( version?: Version ) => {
			const { getBlocks, getBlockAttributes, getSettings } =
				registry.select( blockEditorStore );
			const {
				updateBlockAttributes,
				__unstableMarkNextChangeAsNotPersistent: skipUndo,
			} = registry.dispatch( blockEditorStore );
			const blocks = getBlocks() as Block[];
			const presets = getOptionPresets( getSettings() );
			const changed = getChoiceAttributes(
				blocks,
				getShownChoices(
					getPatternOptions( blocks, presets ),
					version
				),
				presets
			);
			const clientIds = Object.keys( changed );
			if ( clientIds.length ) {
				skipUndo();
				updateBlockAttributes(
					clientIds,
					Object.fromEntries(
						clientIds.map( ( clientId ) => [
							clientId,
							unsetMissing(
								getBlockAttributes( clientId )!,
								changed[ clientId ]
							),
						] )
					),
					{ uniqueByBlock: true }
				);
			}
		},
		[ registry ]
	);
}

// Returns the choice of each option in a version: its own, and the default of all others.
const getShownChoices = (
	options: PatternOptionOverview[],
	version?: Version
) =>
	Object.fromEntries(
		options.map( ( { name, defaultValue } ) => [
			name,
			getDesignChoices( version ).find(
				( { option } ) => option === name
			)?.value ?? defaultValue,
		] )
	);

/**
 * Shows all versions of the component, and puts the canvas in the place of one of them.
 *
 * @param props
 * @param props.canvas     The element around the canvas.
 * @param props.barElement Where the bar goes, above of what scrolls.
 * @param props.isReady    Whether the canvas is in its place, so that it can get the focus.
 * @param props.setIsReady Changes that.
 * @param props.setContext Sets the block context of the canvas.
 * @param props.zoom       How much larger than usual the versions are.
 * @param props.setZoom    Changes that.
 */
export default function Board( {
	canvas,
	barElement,
	isReady,
	setIsReady,
	setContext,
	zoom,
	setZoom,
}: {
	canvas: HTMLElement | null;
	barElement: HTMLElement | null;
	isReady: boolean;
	setIsReady: ( isReady: boolean ) => void;
	setContext: ( context: object ) => void;
	zoom: number;
	setZoom: ( zoom: number ) => void;
} ) {
	const source = useCanvasDocument( canvas );
	const {
		blocks,
		settings,
		canvasWidth,
		physicalCanvasWidth,
		isResponsive,
		selectedId,
	} = useSelect( ( select ) => {
		const { getCanvasWidth, getPhysicalCanvasWidth } = unlock(
			select( editorStore )
		);
		const {
			getBlocks,
			getSelectedBlockClientId,
			getSettings,
			isResponsiveEditing,
		} = unlock( select( blockEditorStore ) );
		return {
			blocks: getBlocks() as Block[],
			settings: getSettings(),
			canvasWidth: getCanvasWidth() as number | undefined,
			physicalCanvasWidth: getPhysicalCanvasWidth() as number | undefined,
			isResponsive: isResponsiveEditing() as boolean,
			selectedId: getSelectedBlockClientId() as string | null,
		};
	}, [] );
	const viewport = settings.__experimentalFeatures
		?.viewport as ViewportSettings;
	const { getBlockType } = useSelect( blocksStore );
	const { setCanvasWidth } = unlock( useDispatch( editorStore ) );
	const {
		selectionChange,
		selectBlock,
		setResponsiveEditing,
		setSelectedBlockStyleState,
		setStyleStateViewport,
	} = unlock( useDispatch( blockEditorStore ) );
	const { getBlockOrder } = useSelect( blockEditorStore );
	const componentWidth = useComponentWidth();
	const showChoice = useShowChoice();

	const presets = getOptionPresets( settings );
	const sizes = useMemo( () => getSizes( viewport ), [ viewport ] );
	const options = useMemo(
		() => getPatternOptions( blocks, presets ),
		[ blocks, presets ]
	);
	const desktop = sizes.find( ( { key } ) => key === DESKTOP )!;
	const {
		hasPostData,
		content: chosenContent,
		shown: content,
		choose: chooseContent,
		getNext: getNextContent,
		versions: contentVersions,
	} = useContent( blocks, desktop );
	// Two choices at once, only for as long as the view is open.
	const [ combinations, setCombinations ] = useState<
		Record< string, string >[]
	>( [] );
	const addCombination = ( choices: Record< string, string > ) =>
		setCombinations( ( previous ) =>
			previous.some(
				( item ) => getChoicesKey( item ) === getChoicesKey( choices )
			)
				? previous
				: [ ...previous, choices ]
		);
	const optionGroups = useMemo(
		() => getOptionGroups( options, desktop ),
		[ options, desktop ]
	);
	const groups: VersionGroup[] = useMemo(
		() =>
			[
				{ name: 'sizes', label: __( 'Sizes' ), versions: sizes },
				{
					name: 'spaces',
					label: __( 'Spaces' ),
					versions: getSpaces( blocks, viewport, desktop ),
				},
				{
					name: 'content',
					label: __( 'Content' ),
					versions: contentVersions,
				},
				{
					name: 'states',
					label: __( 'States' ),
					versions: getStates(
						blocks,
						sizes,
						( { name, attributes } ) =>
							(
								attributes.metadata as
									{ name?: string } | undefined
							 )?.name ??
							getBlockType( name )?.title ??
							name
					),
				},
				...optionGroups,
				{
					name: 'combinations',
					label: __( 'Combinations' ),
					versions: combinations.flatMap(
						( choices ) =>
							getCombination( optionGroups, choices ) ?? []
					),
				},
			].filter( ( group ) => group.versions.length ),
		[
			blocks,
			combinations,
			contentVersions,
			desktop,
			optionGroups,
			sizes,
			viewport,
			getBlockType,
		]
	);
	const versions = useMemo(
		() => groups.flatMap( ( group ) => group.versions ),
		[ groups ]
	);

	const [ activeKey, setActiveKeyState ] = useState( DESKTOP );
	// The blocks change at once, and the state a moment later.
	const nextKeyRef = useRef( activeKey );
	const setActiveKey = useCallback( ( key: string ) => {
		nextKeyRef.current = key;
		setActiveKeyState( key );
	}, [] );
	const active = versions.find( ( { key } ) => key === activeKey ) ?? desktop;

	// The canvas shows a block that is selected in one of its states, for example an item of an
	// accordion as open. The other versions must not.
	// The same goes for the hints where a post has no data.
	const needsLooks = hasPostData || versions.some( ( { state } ) => state );

	// What the canvas does not show follows a moment later.
	const settledBlocks = useThrottledValue( blocks, 100 );
	const looks = useMemo( () => {
		const others = versions.filter(
			( version ) => getLook( version ) !== DEFAULT_LOOK
		);
		if ( ! others.length && ! needsLooks ) {
			return [];
		}
		const settledOptions = getPatternOptions( settledBlocks, presets );
		return [ undefined, ...others ].map( ( version ) => ( {
			name: version?.key ?? DEFAULT_LOOK,
			content: version?.content ?? content,
			blocks: withAttributes(
				settledBlocks,
				getChoiceAttributes(
					settledBlocks,
					getShownChoices( settledOptions, version ),
					presets
				)
			),
		} ) );
		// The versions are new objects after each change.
	}, [ settledBlocks, presets, versions.length, needsLooks, content ] );
	const [ lookDocuments, setLookDocuments ] = useState<
		Record< string, CopiedDocument | undefined >
	>( {} );
	const setLookDocument = useCallback(
		( name: string, copied?: CopiedDocument ) =>
			setLookDocuments( ( previous ) => ( {
				...previous,
				[ name ]: copied,
			} ) ),
		[]
	);
	const getSource = ( version: Version ) =>
		! needsLooks && getLook( version ) === getLook( active )
			? source?.copied
			: lookDocuments[ getLook( version ) ];

	const context = useContentContext( active.content ?? content );
	useLayoutEffect( () => {
		setContext( context );
	}, [ context, setContext ] );

	const boardRef = useRef< HTMLDivElement >( null );
	const [ boardWidth, setBoardWidth ] = useState( 0 );
	useLayoutEffect( () => {
		const observer = new window.ResizeObserver( ( [ entry ] ) =>
			setBoardWidth( entry.contentRect.width )
		);
		observer.observe( boardRef.current! );
		return () => observer.disconnect();
	}, [] );

	const getWidth = ( version: Version ) =>
		version.componentWidth ?? componentWidth;
	const hidingStyles = useMemo(
		() => getHiddenBlocks( blocks, viewport ),
		[ blocks, viewport ]
	);
	const getCss = ( version: Version ) =>
		getVersionStyles( getWidth( version ) ) +
		hidingStyles +
		getStylesWithout(
			version.choices?.flatMap( ( { hiddenIds } ) => hiddenIds )
		);
	const canvasCss = getCss( active );

	const { problems, snapshots, setDocument, check } = useLayoutProblems(
		versions,
		active.key
	);
	// A version that looks like another one does not show. Once someone works here, those that are
	// there stay, so that nothing goes away. Before that, pictures and posts can still load.
	const [ hasChosen, setHasChosen ] = useState( false );
	const [ firstBlocks ] = useState( blocks );
	const isInUse =
		blocks !== firstBlocks || activeKey !== DESKTOP || hasChosen;
	const [ shownKeys, setShownKeys ] = useState< Set< string > >();
	const same = useMemo(
		() =>
			snapshots
				? getSameVersions(
						groups,
						snapshots,
						DESKTOP,
						getDesignedSizes( blocks, sizes )
					)
				: {},
		[ blocks, groups, sizes, snapshots ]
	);
	useLayoutEffect( () => {
		if ( ! snapshots ) {
			return;
		}
		setShownKeys( ( previous ) => {
			const next = versions
				.map( ( { key } ) => key )
				.filter(
					( key ) =>
						// One without a snapshot is new.
						( ! same[ key ] && snapshots[ key ] ) ||
						key === activeKey ||
						key === DESKTOP
				);
			if ( ! isInUse ) {
				return new Set( next );
			}
			return previous && next.every( ( key ) => previous.has( key ) )
				? previous
				: new Set( [ ...( previous ?? [] ), ...next ] );
		} );
	}, [ snapshots, same, versions, activeKey, isInUse ] );
	const show = ( keys: string[] ) => {
		setHasChosen( true );
		setShownKeys(
			( previous ) => new Set( [ ...( previous ?? [] ), ...keys ] )
		);
	};
	// The canvas is there at once, and the others when it is known how they look.
	const isHidden = ( { key }: Version ) =>
		shownKeys ? ! shownKeys.has( key ) && !! same[ key ] : key !== DESKTOP;

	// The versions in a row have the same scale, so that people can compare them.
	const scales = Object.fromEntries(
		groups.map( ( group ) => [
			group.name,
			zoom *
				getScale(
					// Until then, there is most likely one more next to it.
					( shownKeys
						? group.versions.filter(
								( version ) => ! isHidden( version )
							)
						: [ desktop, desktop ]
					).map( ( version ) => {
						const width = getWidth( version );
						return width && width < version.width
							? { width, around: 2 * PADDING }
							: { width: version.width, around: 0 };
					} ),
					boardWidth,
					PADDING,
					!! componentWidth
				),
		] )
	);
	const scale =
		scales[
			groups.find( ( group ) =>
				group.versions.some( ( { key } ) => key === active.key )
			)!.name
		];

	// The canvas gets the size of the version.
	useLayoutEffect( () => {
		setCanvasWidth( active.width );
	}, [ active.width, isResponsive, setCanvasWidth ] );
	useEffect( () => {
		setResponsiveEditing( true );
		return () => {
			setCanvasWidth( undefined );
			setResponsiveEditing( false );
			setStyleStateViewport( 'default' );
			showChoice();
		};
	}, [
		setCanvasWidth,
		setResponsiveEditing,
		setStyleStateViewport,
		showChoice,
	] );

	const [ canvasBox, setCanvasBox ] = useState( {
		left: 0,
		width: 0,
		height: 0,
	} );
	const canvasDocument = source?.target;
	useLayoutEffect( () => {
		if ( ! canvasDocument ) {
			return;
		}
		const style = canvasDocument.createElement( 'style' );
		style.dataset.allVersions = '';
		style.textContent = canvasCss;
		canvasDocument.documentElement.append( style );
		return () => style.remove();
	}, [ canvasDocument, canvasCss ] );
	useLayoutEffect( () => {
		const root = canvasDocument?.querySelector( '.is-root-container' );
		if ( ! root ) {
			return;
		}
		const observer = new window.ResizeObserver( () => {
			const { left, width, height } = root.getBoundingClientRect();
			setCanvasBox( { left, width, height: Math.ceil( height ) } );
		} );
		observer.observe( root );
		return () => observer.disconnect();
	}, [ canvasDocument ] );
	useLayoutEffect( () => {
		const { left, width, height } = canvasBox;
		Object.entries( {
			'--screen': active.width * scale,
			'--height': height * scale,
			'--left': -left * scale,
			// Before the browser scales it.
			'--clip-left': left,
			'--clip-right': active.width - left - width,
		} ).forEach( ( [ name, value ] ) =>
			canvas?.style.setProperty( name, `${ value }px` )
		);
	}, [ canvas, active.width, scale, canvasBox ] );

	// Whoever chooses a look in the toolbar of a block opens its version, also one with choices
	// of several options.
	const shownChoices = Object.fromEntries(
		options.flatMap( ( { name, shownValue, defaultValue } ) =>
			shownValue === defaultValue ? [] : [ [ name, shownValue ] ]
		)
	);
	const shownCount = Object.keys( shownChoices ).length;
	const shownKey = shownCount ? getChoicesKey( shownChoices ) : undefined;
	const activeChoices = getDesignChoices( active );
	const designKey = activeChoices.length
		? getChoicesKey(
				Object.fromEntries(
					activeChoices.map( ( { option, value } ) => [
						option,
						value,
					] )
				)
			)
		: undefined;
	const syncChoices = useEvent( () => {
		if ( shownKey === designKey || nextKeyRef.current !== activeKey ) {
			return;
		}
		const isOwner = options.some( ( { clientIds } ) =>
			clientIds.includes( selectedId ?? '' )
		);
		if ( ! isOwner ) {
			// The default comes back when a block without the option is selected.
			showChoice( active );
		} else if ( ! shownKey ) {
			setActiveKey( DESKTOP );
		} else {
			if ( shownCount > 1 ) {
				addCombination( shownChoices );
			}
			setActiveKey( shownKey );
		}
	} );
	useEffect( syncChoices, [ shownKey, designKey, activeKey, syncChoices ] );

	// The state stays while people select something else in the component.
	const designedState = useSelect(
		( select ) =>
			active.state
				? unlock( select( blockEditorStore ) ).getDesignedState(
						active.state.clientId
					)?.name
				: undefined,
		[ active.state ]
	);
	const wasDesigningRef = useRef( false );
	const stateId = active.state?.clientId;
	const stateName = active.state?.name;
	useEffect( () => {
		if ( ! stateId ) {
			wasDesigningRef.current = false;
		} else if ( designedState === stateName ) {
			wasDesigningRef.current = true;
		} else if ( wasDesigningRef.current && selectedId === stateId ) {
			// "Done", or another state in the menu.
			setActiveKey(
				versions.find(
					( { state } ) =>
						state?.clientId === stateId &&
						state.name === designedState
				)?.key ?? DESKTOP
			);
		} else {
			// The space of a block is a state of its own.
			const isSpace = stateName!.startsWith( '@' );
			setSelectedBlockStyleState( stateId, {
				custom: isSpace ? 'default' : stateName,
				space: isSpace ? stateName : undefined,
			} );
		}
	}, [
		stateId,
		stateName,
		designedState,
		selectedId,
		versions,
		setActiveKey,
		setSelectedBlockStyleState,
	] );

	const isInPlace =
		!! source &&
		canvasWidth === active.width &&
		Math.abs( ( physicalCanvasWidth ?? 0 ) - active.width * scale ) < 1.5;
	// What someone clicked is selected as soon as the canvas is there.
	const [ position, setPosition ] = useState< Position >();
	useLayoutEffect( () => {
		setIsReady( isInPlace );
	}, [ isInPlace, activeKey, position, setIsReady ] );
	useEffect( () => {
		if ( ! position || ! isReady ) {
			return;
		}
		setPosition( undefined );
		const scroller = boardRef.current!.parentElement!;
		const { scrollTop, scrollLeft } = scroller;
		// The click gave the focus to the copy.
		canvasDocument?.defaultView?.focus();
		const text = canvasDocument && findText( canvasDocument, position );
		if ( text ) {
			selectionChange(
				position.clientId,
				text.attributeKey,
				text.offset,
				text.offset
			);
		} else {
			selectBlock( position.clientId );
		}
		if ( ! position.texts ) {
			// It was not a click into the version, so it can be anywhere.
			boardRef.current
				?.querySelector( '.is-active' )
				?.scrollIntoView( { block: 'nearest' } );
			return;
		}
		// The editor scrolls to a block that it selects, but people see this one already.
		const stay = () => scroller.scrollTo( scrollLeft, scrollTop );
		stay();
		window.requestAnimationFrame( () => {
			stay();
			window.requestAnimationFrame( stay );
		} );
	}, [ position, isReady, canvasDocument, selectionChange, selectBlock ] );
	const open = useCallback(
		( version: Version, clicked?: Position ) => {
			wasDesigningRef.current = false;
			setActiveKey( version.key );
			showChoice( version );
			setIsReady( false );
			const clientId =
				version.state?.clientId ??
				version.choices?.[ 0 ].clientIds[ 0 ] ??
				getBlockOrder()[ 0 ];
			// Also with the keyboard, people are in the canvas then.
			setPosition( clicked ?? ( clientId ? { clientId } : undefined ) );
			speak(
				sprintf(
					/* translators: %s: Name of a version of a component, such as "Tablet". */
					__( 'Editing “%s”' ),
					version.label
				)
			);
		},
		[ getBlockOrder, setActiveKey, setIsReady, showChoice ]
	);

	// The same problem is often in several versions, and there is only one thing to fix then.
	const foundProblems = new Map< string, FoundProblem >();
	for ( const version of versions ) {
		for ( const problem of problems[ version.key ] ?? [] ) {
			const { clientId, type, message } = problem;
			const id = `${ clientId } ${ type }`;
			const known = foundProblems.get( id );
			foundProblems.set( id, {
				id,
				clientId,
				message: known?.message ?? message,
				versions: [ ...( known?.versions ?? [] ), version ],
			} );
		}
	}

	const isLocal = !! (
		( active.state && active.state.clientId === selectedId ) ||
		activeChoices.some(
			( { isPreset, clientIds } ) =>
				! isPreset && clientIds.includes( selectedId ?? '' )
		) ||
		( active.device !== DESKTOP && isResponsive )
	);

	return (
		<>
			{ barElement &&
				createPortal(
					<Bar
						active={ active }
						isLocal={ isLocal }
						onChangeLocal={
							active.device !== DESKTOP && ! active.state
								? ( isLocalNow ) => {
										setResponsiveEditing( isLocalNow );
										if ( ! isLocalNow ) {
											setStyleStateViewport( 'default' );
										}
									}
								: undefined
						}
						problems={ [ ...foundProblems.values() ] }
						onShowProblem={ ( { clientId, versions: broken } ) =>
							open(
								// A change there is for all versions.
								broken.find( ( { key } ) => key === DESKTOP ) ??
									broken[ 0 ],
								{ clientId }
							)
						}
						scale={ scale }
						zoom={ zoom }
						onZoom={ setZoom }
						content={ chosenContent }
						onChooseContent={
							hasPostData
								? ( post ) => {
										setHasChosen( true );
										chooseContent( post );
									}
								: undefined
						}
						getNextContent={ getNextContent }
						optionGroups={ optionGroups }
						onCombine={ ( choices ) => {
							addCombination( choices );
							const version = getCombination(
								optionGroups,
								choices
							);
							if ( version ) {
								open( version );
							}
						} }
					/>,
					barElement
				) }
			<div
				ref={ boardRef }
				className={ clsx( 'editor-all-versions__board', {
					'is-ready': !! shownKeys,
				} ) }
			>
				{ source &&
					boardWidth > 0 &&
					groups.map( ( group ) => (
						<Row
							key={ group.name }
							group={ group }
							hidden={ group.versions.filter( isHidden ) }
							onShow={ ( { key } ) => show( [ key ] ) }
						>
							{ group.versions.map( ( version ) => {
								const others =
									group.name === 'sizes'
										? group.versions.filter(
												( other ) =>
													isHidden( other ) &&
													same[ other.key ] ===
														version.key
											)
										: [];
								return (
									<Frame
										key={ version.key }
										version={ version }
										source={ getSource( version ) }
										css={ getCss( version ) }
										scale={ scales[ group.name ] }
										componentWidth={ getWidth( version ) }
										isActive={ version.key === active.key }
										canvasHeight={ canvasBox.height }
										isHidden={ isHidden( version ) }
										others={ others }
										isExact={ others.every( ( { key } ) =>
											isIdentical(
												snapshots?.[ key ],
												snapshots?.[ version.key ]
											)
										) }
										onShowOthers={ () =>
											show(
												others.map( ( { key } ) => key )
											)
										}
										problems={
											problems[ version.key ] ?? []
										}
										onOpen={ open }
										onChangeDocument={ setDocument }
										onUpdate={ check }
									/>
								);
							} ) }
						</Row>
					) ) }
			</div>
			{ looks.map( ( look ) => (
				<Look
					key={ look.name }
					{ ...look }
					width={ desktop.width }
					onChange={ setLookDocument }
				/>
			) ) }
		</>
	);
}
