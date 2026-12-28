import { Command } from 'cmdk';
import type { KeyboardEvent as ReactKeyboardEvent, RefObject } from 'react';
import { useSelect, useDispatch } from '@wordpress/data';
import {
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	Button as WCButton,
	// The ones of `@wordpress/ui` would add that package to every page of the admin.
	Spinner as WCSpinner,
	VisuallyHidden as WCVisuallyHidden,
} from '@wordpress/components';
import {
	store as keyboardShortcutsStore,
	useShortcut,
} from '@wordpress/keyboard-shortcuts';
import {
	displayShortcut,
	isAppleOS,
	withIgnoreIMEEvents,
} from '@wordpress/keycodes';
import {
	Icon,
	chevronDown,
	close as closeIcon,
	search as inputIcon,
} from '@wordpress/icons';
import { store as commandsStore } from '../store';
import { unlock } from '../lock-unlock';
import {
	arrange,
	GROUPS,
	isDestructive,
	isOpener,
	type Group,
	type Shown,
} from '../utils/arrange';
import { openUrl } from '../utils/open-url';
import { findScreen } from '../utils/find-screen';
import { findCommands } from '../utils/rank';
import type { CommandConfig } from '../store/types';
import { CommandItem } from './command-item';
import { Panel } from './panel';
import type { CommandItemProps, CommandMenuProps } from './palette-types';
import { useMemory } from './use-memory';
import {
	CommandLoaderRunner,
	usePaletteCommands,
} from './use-palette-commands';

const inputLabel = __( 'Search commands and settings' );

/** How many recent items there are, and how many screens for people who have none. */
/** How long the rows wait for each other, in milliseconds. */
const MAX_WAIT = 200;

/** How long what takes any text waits for the results, which come above it. */
const MAX_WAIT_FOR_RESULTS = 600;
const MAX_RECENT = 5;
const MAX_SUGGESTIONS = 8;

/** How many results of a group show at first, so that the next group is in view. */
const LIMITS: Record< Group, number > = { results: 6, content: 8, more: 6 };

interface Section {
	name: string;
	heading: string;
	commands: CommandConfig[];
}

interface Row extends Omit< CommandItemProps, 'search' > {
	key: string;
}

/**
 * Returns what shows for a text, and keeps what is there in its place while more arrives.
 *
 * @param commands  All commands.
 * @param search    The text.
 * @param isLoading Whether there can be more.
 * @param memory    What the person did before.
 */
function useResults(
	commands: CommandConfig[],
	search: string,
	isLoading: boolean,
	memory: ReturnType< typeof useMemory >[ 'memory' ]
) {
	const shown = useRef< Shown >( undefined );
	const groups = useMemo(
		() =>
			search
				? arrange(
						findCommands( commands, search, memory ),
						isLoading,
						shown.current?.search === search
							? shown.current.groups
							: undefined
					)
				: undefined,
		[ commands, search, isLoading, memory ]
	);
	useEffect( () => {
		// Loaders that have their commands already add them before the browser paints.
		const frame = window.requestAnimationFrame( () => {
			shown.current = groups && { search, groups };
		} );
		return () => window.cancelAnimationFrame( frame );
	}, [ search, groups ] );
	return groups;
}

/**
 * Returns the place of a command among those for what is open: the way back to the document around
 * it, what opens something, everything else, and what deletes it.
 *
 * @param command The command.
 */
function getRank( command: CommandConfig ) {
	if ( command.category === 'edit' ) {
		return 0;
	}
	if ( isOpener( command ) ) {
		return 1;
	}
	return isDestructive( command ) ? 3 : 2;
}

/**
 * Returns what shows before someone types. The order is the same on every screen.
 *
 * @param commands   All commands.
 * @param contextual The commands for what is open.
 * @param selection  The commands for the selected blocks.
 * @param recent     The names of what was used, the last one first.
 * @param current    The name of the content on the screen.
 */
function getStart(
	commands: CommandConfig[],
	contextual: CommandConfig[],
	selection: CommandConfig[],
	recent: string[],
	current?: string
): Section[] {
	commands = commands.filter( ( { isForAnyText } ) => ! isForAnyText );
	const byName = new Map(
		commands.map( ( command ) => [ command.name, command ] )
	);
	const open =
		contextual.find( ( { isCurrent } ) => isCurrent ) ??
		byName.get( current! ) ??
		findScreen( commands, window.location.href );
	const isOpen = ( command: CommandConfig ) =>
		command === open ||
		command.name === current ||
		( !! command.url &&
			new URL( command.url, window.location.href ).href ===
				window.location.href );
	// The other screens of a menu are about the same, such as the categories of the posts.
	const heading =
		( open?.menu && open.path ) || open?.label || __( 'This screen' );
	const actions = [
		...contextual,
		...commands.filter(
			( command ) =>
				!! open?.menu &&
				command.menu === open.menu &&
				! contextual.includes( command )
		),
	].filter( ( command ) => ! isOpen( command ) );
	const recentCommands = recent
		.map( ( name ) => byName.get( name ) )
		.filter(
			( command ): command is CommandConfig =>
				!! command &&
				! actions.includes( command ) &&
				! selection.includes( command ) &&
				! isOpen( command )
		)
		.slice( 0, MAX_RECENT );
	const menus = new Set( [ open?.menu ] );
	const screens = commands.filter( ( command ) => {
		const isAction = contextual.includes( command );
		if ( isAction && command.path ) {
			// Such as "Add User" on the screen of a user, which is not what "Users" opens.
			return false;
		}
		// The first screen of each menu.
		const isFirst = !! command.menu && ! menus.has( command.menu );
		menus.add( command.menu );
		return isFirst && ! isAction && ! recentCommands.includes( command );
	} );
	const rows = actions
		.filter( ( { isUsedHere } ) => ! isUsedHere )
		// The heading says already what they are for.
		.map( ( { path, ...command } ) =>
			path === heading ? command : { ...command, path }
		);
	return [
		{
			name: 'open',
			heading,
			commands: rows.sort( ( a, b ) => getRank( a ) - getRank( b ) ),
		},
		{
			name: 'selection',
			heading: __( 'Selected block' ),
			commands: selection,
		},
		{
			name: 'here',
			heading: __( 'Used on this page' ),
			commands: contextual.filter( ( { isUsedHere } ) => isUsedHere ),
		},
		{
			name: 'recent',
			heading: __( 'Recent' ),
			commands: recentCommands,
		},
		{
			name: 'screens',
			heading: __( 'Go to' ),
			commands: screens.slice( 0, MAX_SUGGESTIONS ),
		},
	];
}

/**
 * The keys that work, for people who have a keyboard.
 */
function Hints() {
	const hints = [
		[ '↵', __( 'Select' ) ],
		[
			isAppleOS() ? '⌘↵' : displayShortcut.primary( '↵' ),
			__( 'Open in new tab' ),
		],
		[ 'Esc', __( 'Close' ) ],
	];
	return (
		<div className="commands-command-menu__footer" aria-hidden>
			{ hints.map( ( [ key, label ] ) => (
				<span key={ key }>
					<kbd>{ key }</kbd> { label }
				</span>
			) ) }
		</div>
	);
}

/**
 * Moves the focus to the search field. It has to come after the dialog, which first remembers what
 * had the focus.
 *
 * @param props
 * @param props.input The search field.
 */
function InitialFocus( {
	input,
}: {
	input: RefObject< HTMLInputElement | null >;
} ) {
	useLayoutEffect( () => input.current?.focus(), [ input ] );
	return null;
}

function Palette( {
	recentsKey,
	current,
	isWaiting = false,
	initialSearch,
}: CommandMenuProps ) {
	const { close } = useDispatch( commandsStore );
	const { isOpenedByPointer } = unlock( useSelect( commandsStore ) );
	const [ search, setSearch ] = useState( initialSearch ?? '' );
	const [ selected, setSelected ] = useState( '' );
	const [ hasMoved, setHasMoved ] = useState( false );
	const [ expanded, setExpanded ] = useState< string[] >( [] );
	// Someone who clicked did not choose the first row, so Enter must not open it.
	const [ isByPointer ] = useState( isOpenedByPointer );
	const input = useRef< HTMLInputElement >( null );
	const isLoading = useSelect(
		( select ) => unlock( select( commandsStore ) ).isLoading(),
		[]
	);
	const { commands, contextual, selection, loaders, onResolved, getLatest } =
		usePaletteCommands();
	const { memory, remember } = useMemory( recentsKey );
	const query = search.trim();
	const groups = useResults(
		commands,
		isWaiting ? '' : query,
		isLoading,
		memory
	);

	// The loaders come first, and the dialog in the same frame. Otherwise, the browser would have to
	// calculate the layout of the page twice.
	const [ isReady, setIsReady ] = useState( false );
	useLayoutEffect( () => setIsReady( true ), [] );

	// Someone who opens the palette does not have to wait for the loader of a plugin.
	const [ isShown, setIsShown ] = useState( false );
	useEffect( () => {
		const timeout = window.setTimeout( () => setIsShown( true ), MAX_WAIT );
		return () => window.clearTimeout( timeout );
	}, [] );

	// A loader that takes long must not hide what works with any text.
	const [ patientFor, setPatientFor ] = useState( '' );
	const isPatient = !! query && patientFor === query;
	useEffect( () => {
		const timeout = window.setTimeout(
			() => setPatientFor( query ),
			MAX_WAIT_FOR_RESULTS
		);
		return () => window.clearTimeout( timeout );
	}, [ query ] );

	const run = ( command: CommandConfig, isNewTab = false ) => {
		const { callback, url } = getLatest( command );
		// The text of someone is not for the next search.
		if ( ! command.isFallback && ! command.isForAnyText ) {
			remember( command, query );
		}
		if ( isNewTab && url ) {
			openUrl( url, true );
		} else if ( callback ) {
			callback( { close } );
		} else {
			close();
			openUrl( url! );
		}
	};

	const getRows = ( name: string, items: CommandConfig[], limit: number ) => {
		const isCut = items.length > limit + 1 && ! expanded.includes( name );
		const rows: Row[] = ( isCut ? items.slice( 0, limit ) : items ).map(
			( command, index ) => ( {
				command,
				value: `${ name }:${ command.name }`,
				key: index === limit ? 'limit' : command.name,
				onSelect: () => run( command ),
			} )
		);
		if ( isCut ) {
			rows.push( {
				command: {
					name: 'show-all',
					label: sprintf(
						/* translators: %d: Number of results. */
						__( 'Show all %d results' ),
						items.length
					),
					icon: chevronDown,
				},
				value: `${ name }:show-all`,
				// The next result takes its place, so that the selection stays here.
				key: 'limit',
				onSelect: () => {
					setExpanded( [ ...expanded, name ] );
					setSelected( `${ name }:${ items[ limit ].name }` );
				},
			} );
		}
		return rows;
	};

	const headings: Record< Group, string > = {
		results: __( 'Results' ),
		content: __( 'Content' ),
		more:
			groups?.results.length || groups?.content.length
				? __( 'More results' )
				: __( 'Results' ),
	};
	const count = GROUPS.reduce(
		( sum, name ) => sum + ( groups?.[ name ].length ?? 0 ),
		0
	);
	// All rows come together, so that none has to move.
	const isComplete = ! isWaiting && ( !! query || ! isLoading || isShown );
	if ( isReady && isComplete && ! isShown ) {
		// They stay when another loader starts.
		setIsShown( true );
	}
	const isEmpty = !! query && ! count && ! isLoading && ! isWaiting;
	const sections = (
		groups
			? [
					...GROUPS.map( ( name ) => ( {
						name,
						heading: headings[ name ],
						rows: getRows( name, groups[ name ], LIMITS[ name ] ),
					} ) ),
					{
						name: 'fallback',
						heading: __( 'Add it' ),
						rows: getRows(
							'fallback',
							isEmpty
								? commands.filter(
										( { isFallback } ) => isFallback
									)
								: [],
							Infinity
						),
					},
					{
						name: 'any',
						heading: '',
						// It waits for the results, which come above it.
						rows: getRows(
							'any',
							( isLoading && ! isPatient ) || isWaiting
								? []
								: commands.filter(
										( { isForAnyText } ) => isForAnyText
									),
							Infinity
						),
					},
				]
			: getStart(
					commands,
					contextual,
					selection,
					memory.recent,
					current
				).map( ( { name, heading, commands: items } ) => ( {
					name,
					heading,
					rows: getRows( name, items, Infinity ),
				} ) )
	).filter( ( { rows } ) => rows.length > 0 && isComplete );

	// The first row is ready for Enter, but only if that cannot do anything by accident.
	const first = sections[ 0 ]?.rows[ 0 ];
	const isFirstSafe =
		! first ||
		( query
			? // Enter must not send to somebody else what a person only looks for.
				! isDestructive( first.command ) && ! first.command.isForAnyText
			: isOpener( first.command ) && ! isByPointer );
	// Rows can still arrive above the others, so this follows the first row until someone moves.
	// `cmdk` selects the first row by itself, and only gives that up for a value that is new to it.
	const firstValue = isFirstSafe ? first?.value : `not:${ first?.value }`;
	const value = hasMoved || ! firstValue ? selected : firstValue;
	const startMoving = () => {
		if ( ! hasMoved ) {
			setHasMoved( true );
			setSelected( value );
		}
	};

	const onKeyDown = ( event: ReactKeyboardEvent ) => {
		if ( event.nativeEvent.isComposing ) {
			return;
		}
		if (
			[ 'ArrowDown', 'ArrowUp', 'Home', 'End' ].includes( event.key ) ||
			( event.ctrlKey && [ 'n', 'j', 'p', 'k' ].includes( event.key ) )
		) {
			startMoving();
		}
		if ( event.key === 'Escape' ) {
			event.preventDefault();
			close();
		} else if (
			event.key === 'Enter' &&
			( event.metaKey || event.ctrlKey )
		) {
			event.preventDefault();
			const row = sections
				.flatMap( ( { rows } ) => rows )
				.find( ( item ) => item.value === value );
			if ( row?.command.url ) {
				run( row.command, true );
			}
		}
	};

	const content = (
		<div className="commands-command-menu__container">
			<Command
				label={ inputLabel }
				loop
				shouldFilter={ false }
				value={ value }
				onValueChange={ setSelected }
				onKeyDown={ onKeyDown }
			>
				<div className="commands-command-menu__header">
					<Icon
						className="commands-command-menu__header-search-icon"
						icon={ inputIcon }
					/>
					<Command.Input
						ref={ input }
						value={ search }
						onValueChange={ ( text ) => {
							setSearch( text );
							setExpanded( [] );
							setHasMoved( false );
						} }
						placeholder={ __(
							'Search content, settings and actions'
						) }
					/>
					{ ( ! isComplete || ( query && isLoading ) ) && (
						<WCSpinner />
					) }
					<WCButton
						size="compact"
						className="commands-command-menu__close"
						icon={ closeIcon }
						label={ __( 'Close' ) }
						onClick={ close }
					/>
				</div>
				<Command.List
					label={ __( 'Command suggestions' ) }
					onPointerMoveCapture={ startMoving }
				>
					{ isEmpty && (
						<div
							className="commands-command-menu__empty"
							role="presentation"
						>
							{ __( 'No results found.' ) }
						</div>
					) }
					{ sections.map( ( { name, heading, rows } ) => (
						<Command.Group
							key={ name }
							value={ name }
							heading={ heading }
						>
							{ rows.map( ( { key, ...row } ) => (
								<CommandItem
									key={ key }
									search={
										row.command.name === 'show-all'
											? ''
											: query
									}
									{ ...row }
								/>
							) ) }
						</Command.Group>
					) ) }
				</Command.List>
				<Hints />
			</Command>
			<WCVisuallyHidden role="status">
				{ query &&
					! isLoading &&
					( count
						? sprintf(
								/* translators: %d: Number of results. */
								_n( '%d result', '%d results', count ),
								count
							)
						: __( 'No results found.' ) ) }
			</WCVisuallyHidden>
		</div>
	);

	return (
		<>
			{ loaders.map( ( loader ) => (
				<CommandLoaderRunner
					key={ loader.name }
					loader={ loader }
					search={ query }
					onResolved={ onResolved }
				/>
			) ) }
			{ isReady && (
				<Panel
					// With a text, it takes the place of a panel that is there.
					isByPointer={ isByPointer && initialSearch === undefined }
					onClose={ close }
				>
					{ content }
				</Panel>
			) }
			{ isReady && <InitialFocus input={ input } /> }
		</>
	);
}

/**
 * The command palette. It opens with its keyboard shortcut, or with the `open()` action.
 *
 * @ignore
 *
 * @param props See `CommandMenuProps`.
 */
export function CommandMenu( props: CommandMenuProps ) {
	const { registerShortcut } = useDispatch( keyboardShortcutsStore );
	const isOpen = useSelect(
		( select ) => select( commandsStore ).isOpen(),
		[]
	);
	const { open, close } = useDispatch( commandsStore );

	useEffect( () => {
		registerShortcut( {
			name: 'core/commands',
			category: 'global',
			description: __( 'Open the command palette.' ),
			keyCombination: {
				modifier: 'primary',
				character: 'k',
			},
		} );
	}, [ registerShortcut ] );

	useShortcut(
		'core/commands',
		withIgnoreIMEEvents( ( event: KeyboardEvent ) => {
			// Bails to avoid obscuring the effect of the preceding handler(s).
			if ( event.defaultPrevented ) {
				return;
			}

			event.preventDefault();
			if ( isOpen ) {
				close();
			} else {
				open();
			}
		} )
	);

	return isOpen ? <Palette { ...props } /> : null;
}
