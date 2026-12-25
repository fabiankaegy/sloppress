import { useDispatch, useSelect } from '@wordpress/data';
import {
	useCallback,
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { store as commandsStore } from '../store';
import { unlock } from '../lock-unlock';
import type { CommandConfig, CommandLoader } from '../store/types';

const NO_COMMANDS: CommandConfig[] = [];

type OnResolved = ( name: string, commands: CommandConfig[] ) => void;

interface LoaderProps {
	loader: CommandLoader;
	search: string;
	onResolved: OnResolved;
}

/**
 * Runs the hook of a loader. It is a component because the number of loaders can change.
 *
 * @param props
 * @param props.loader     The loader.
 * @param props.search     The text.
 * @param props.onResolved Gets its commands, before the browser paints.
 */
function Loader( { loader, search, onResolved }: LoaderProps ) {
	const { name, category, hook } = loader;
	const { isLoading, commands = NO_COMMANDS } = hook( { search } ) ?? {};
	const { setLoaderLoading } = unlock( useDispatch( commandsStore ) );

	useLayoutEffect( () => {
		setLoaderLoading( name, isLoading );
	}, [ setLoaderLoading, name, isLoading ] );

	useLayoutEffect( () => {
		onResolved(
			name,
			commands.some( ( command ) => ! command.category )
				? commands.map( ( command ) => ( { category, ...command } ) )
				: commands
		);
	}, [ onResolved, name, category, commands ] );

	// A loader that is gone must not keep the palette loading.
	useEffect(
		() => () => {
			setLoaderLoading( name, false );
			onResolved( name, NO_COMMANDS );
		},
		[ setLoaderLoading, onResolved, name ]
	);
	return null;
}

/**
 * Runs the hook again from the start when a loader gets another one, because each hook
 * has a state of its own.
 *
 * @param props See `Loader`.
 */
export function CommandLoaderRunner( props: LoaderProps ) {
	const { hook } = props.loader;
	const [ current, setCurrent ] = useState( { hook, key: 0 } );
	if ( current.hook !== hook ) {
		setCurrent( { hook, key: current.key + 1 } );
	}
	return <Loader key={ current.key } { ...props } />;
}

const isSame = ( a: CommandConfig, b: CommandConfig ) =>
	a.name === b.name &&
	a.label === b.label &&
	a.url === b.url &&
	a.path === b.path &&
	a.kind === b.kind;

/**
 * Returns all commands, and the loaders that have to run for them.
 */
export function usePaletteCommands() {
	const {
		commands,
		contextualCommands,
		loaders,
		contextualLoaders,
		isBlockSelected,
	} = useSelect( ( select ) => {
		const { getCommands, getCommandLoaders, getContext } =
			select( commandsStore );
		return {
			commands: getCommands( false ),
			contextualCommands: getCommands( true ),
			loaders: getCommandLoaders( false ),
			contextualLoaders: getCommandLoaders( true ),
			isBlockSelected: getContext() === 'block-selection-edit',
		};
	}, [] );

	const latest = useRef( new Map< string, CommandConfig[] >() );
	const [ resolved, setResolved ] = useState(
		() => new Map< string, CommandConfig[] >()
	);
	const onResolved: OnResolved = useCallback( ( name, next ) => {
		// Their callbacks can be new each time, which must not render the palette again.
		latest.current.set( name, next );
		setResolved( ( previous ) => {
			const known = previous.get( name ) ?? NO_COMMANDS;
			return known.length === next.length &&
				known.every( ( command, index ) =>
					isSame( command, next[ index ] )
				)
				? previous
				: new Map( previous ).set( name, next );
		} );
	}, [] );

	const { all, contextual, selection } = useMemo( () => {
		const unique = new Map< string, CommandConfig >();
		const names = new Set< string >();
		const add = ( list: CommandConfig[] ) =>
			list.forEach( ( command ) => {
				// A screen can suggest what is in the menu too. That one has more words and
				// a name that stays the same, so it takes the place of the other one.
				const key = command.url
					? new URL( command.url, window.location.href ).href
					: command.name;
				// One command of a plugin without a label must not break the others.
				if ( command.label && ! names.has( command.name ) ) {
					names.add( command.name );
					unique.set( key, command );
				}
			} );
		const addLoaded = ( list: CommandLoader[] ) =>
			list.forEach( ( { name } ) =>
				add( resolved.get( name ) ?? NO_COMMANDS )
			);
		add( contextualCommands );
		addLoaded( contextualLoaders );
		const count = unique.size;
		if ( isBlockSelected ) {
			// The post that has the block is still open.
			const isOfPost = ( { context }: { context?: string } ) =>
				context === 'entity-edit';
			add( commands.filter( isOfPost ) );
			addLoaded( loaders.filter( isOfPost ) );
		}
		const countWithPost = unique.size;
		add( commands );
		addLoaded( loaders );
		const list = Array.from( unique.values() );
		return {
			all: list,
			contextual: isBlockSelected
				? list.slice( count, countWithPost )
				: list.slice( 0, count ),
			selection: isBlockSelected ? list.slice( 0, count ) : NO_COMMANDS,
		};
	}, [
		commands,
		contextualCommands,
		loaders,
		contextualLoaders,
		isBlockSelected,
		resolved,
	] );

	/** Returns the command with its newest callback. */
	const getLatest = useCallback( ( command: CommandConfig ) => {
		for ( const list of latest.current.values() ) {
			const found = list.find( ( { name } ) => name === command.name );
			if ( found ) {
				return found;
			}
		}
		return command;
	}, [] );

	return {
		commands: all,
		contextual,
		selection,
		loaders: useMemo(
			() => [ ...contextualLoaders, ...loaders ],
			[ contextualLoaders, loaders ]
		),
		onResolved,
		getLatest,
	};
}
