import apiFetch from '@wordpress/api-fetch';
import {
	privateApis as commandsPrivateApis,
	useCommandLoader,
} from '@wordpress/commands';
import type { CommandConfig, CommandLoaderHook } from '@wordpress/commands';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	category,
	commentAuthorAvatar,
	file,
	globe,
	image,
	layout,
	navigation,
	page,
	plus,
	post,
	symbol,
	symbolFilled,
	tag,
} from '@wordpress/icons';
import { privateApis as routerPrivateApis } from '@wordpress/router';
import type { RouterPrivateApis } from '@wordpress/router';
import { addQueryArgs } from '@wordpress/url';
import { unlock } from './lock-unlock';
import { isInSiteEditor } from './site-editor-navigation-commands';
import type { CommandPaletteSettings, ContentItem } from './types';

const { useHistory } = unlock< RouterPrivateApis >( routerPrivateApis );
const { getRecents } = unlock< any >( commandsPrivateApis );

/** How long someone does not type before the server searches. */
const DELAY = 120;

/** How long an answer of the server is used again. */
const FRESH_TIME = 60000;

const ICONS: Record< string, CommandConfig[ 'icon' ] > = {
	page,
	attachment: file,
	category,
	post_tag: tag,
	user: commentAuthorAvatar,
	wp_template: layout,
	wp_template_part: symbolFilled,
	wp_block: symbol,
	wp_navigation: navigation,
	nav_menu: navigation,
	site: globe,
	image,
};

const NOTHING: [] = [];

/** The types that the Site Editor opens itself. */
const SITE_EDITOR_NAME =
	/^(page|wp_template|wp_template_part|wp_block|wp_navigation)-(.+)$/;

const answers = new Map< string, { time: number; items: ContentItem[] } >();

/**
 * Searches the content of the site or the network, some time after someone typed.
 *
 * @param search The text.
 * @param scope  Which of them.
 * @return What the server found last, for which text, and whether it is searching.
 */
function useContentSearch(
	search: string,
	scope?: CommandPaletteSettings[ 'scope' ]
) {
	const [ answer, setAnswer ] = useState< {
		search: string;
		items: ContentItem[];
	} >( { search: '', items: [] } );
	// One letter finds everything. One character of Chinese or a digit can be enough.
	const isTooShort = /^[\p{Script=Latin}\p{P}\p{S}]?$/u.test( search );

	useEffect( () => {
		if ( isTooShort ) {
			return;
		}
		const known = answers.get( search );
		if ( known && Date.now() - known.time < FRESH_TIME ) {
			setAnswer( { search, items: known.items } );
			return;
		}
		const controller = new AbortController();
		const timeout = setTimeout( () => {
			apiFetch< ContentItem[] >( {
				path: addQueryArgs( '/wp-block-editor/v1/admin-search', {
					search,
					scope,
				} ),
				signal: controller.signal,
			} )
				.catch( () => [] )
				.then( ( items ) => {
					if ( ! controller.signal.aborted ) {
						answers.set( search, { time: Date.now(), items } );
						setAnswer( { search, items } );
					}
				} );
		}, DELAY );
		return () => {
			clearTimeout( timeout );
			controller.abort();
		};
	}, [ search, scope, isTooShort ] );

	return { answer, isLoading: ! isTooShort && answer.search !== search };
}

/**
 * Returns a command that opens an item.
 *
 * @param item  The item.
 * @param found The text that the server found it with. It can be in what does not show, such as the username.
 */
const getCommand = ( item: ContentItem, found = '' ): CommandConfig => ( {
	name: item.name,
	label: item.label,
	url: item.url,
	path: item.path,
	kind: item.kind,
	image: item.image,
	icon:
		ICONS[ item.name.slice( 0, item.name.lastIndexOf( '-' ) ) ] ??
		ICONS[ item.name.split( '-' )[ 0 ] ] ??
		post,
	keywords: found ? [ found ] : undefined,
	category: 'edit',
} );

/**
 * Returns the hook of the loader for posts, files, templates, terms and users.
 *
 * @param recentsKey The key of what was open last in the storage of the browser.
 * @param create     What the user can add.
 * @param scope      Which admin this is.
 */
const getContentCommandLoader = (
	recentsKey?: string,
	create: CommandPaletteSettings[ 'create' ] = NOTHING,
	scope?: CommandPaletteSettings[ 'scope' ]
): CommandLoaderHook =>
	function useContentLoader( { search } ) {
		const history = useHistory();
		const { answer, isLoading } = useContentSearch( search, scope );
		// They are there at once, and also when nobody has typed yet.
		const [ recents ] = useState( () =>
			getRecents( recentsKey ).filter(
				( { label }: ContentItem ) => label
			)
		);

		const commands = useMemo( () => {
			const found = answer.items.map( ( item ) =>
				getCommand( item, answer.search )
			);
			const names = new Set( found.map( ( { name } ) => name ) );
			const list = [
				...found,
				...recents
					.filter( ( { name }: ContentItem ) => ! names.has( name ) )
					.map( ( item: ContentItem ) => getCommand( item ) ),
			];
			return isInSiteEditor()
				? list.map( ( command ) => {
						const [ , type, id ] =
							command.name.match( SITE_EDITOR_NAME ) ?? [];
						return type
							? {
									...command,
									callback: ( {
										close,
									}: {
										close: () => void;
									} ) => {
										close();
										history.navigate(
											`/${ type }/${ id }?canvas=edit`
										);
									},
								}
							: command;
					} )
				: list;
		}, [ answer, recents, history ] );

		const all = useMemo(
			() => [
				...commands,
				...( search ? create : NOTHING ).map(
					( { label, url } ): CommandConfig => ( {
						name: `core/add/${ url }`,
						label: sprintf(
							/* translators: 1: What it adds, such as "Add Page". 2: The title. */
							__( '%1$s “%2$s”' ),
							label,
							search
						),
						url: addQueryArgs( url, { post_title: search } ),
						icon: plus,
						category: 'command',
						isFallback: true,
					} )
				),
			],
			[ commands, search ]
		);

		return { commands: all, isLoading };
	};

/**
 * Adds the content of the site to the palette.
 *
 * @param options
 * @param options.recentsKey The key of what was open last in the storage of the browser.
 * @param options.create     What the user can add with the text that finds nothing.
 * @param options.scope      Which admin this is.
 */
export function useContentCommands( {
	recentsKey,
	create,
	scope,
}: {
	recentsKey?: string;
	create?: CommandPaletteSettings[ 'create' ];
	scope: CommandPaletteSettings[ 'scope' ];
} ) {
	const hook = useMemo(
		() => getContentCommandLoader( recentsKey, create, scope ),
		[ recentsKey, create, scope ]
	);
	useCommandLoader( {
		name: 'core/content',
		category: 'edit',
		hook,
		disabled: scope === 'user',
	} );
}
