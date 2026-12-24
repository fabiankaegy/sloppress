import { Button as WCButton } from '@wordpress/components';
import { DataViews, type View } from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { getReason } from '@wordpress/routes-admin-app/list';
import { Empty } from '@wordpress/routes-admin-app';
import type { AdminScreenState } from '@wordpress/routes-admin-app';
import { InputControl, SelectControl, Stack } from '@wordpress/ui';
import type { MouseEvent, ReactNode } from 'react';
import { ServerHtml } from '../server-html';
import type { Directory } from './types';

const LAYOUTS = { table: {} };

const SEARCH_TYPES = [
	{ value: 'term', label: __( 'Keyword' ) },
	{ value: 'author', label: __( 'Author' ) },
	{ value: 'tag', label: __( 'Tag' ) },
];

/** What decides which items the directory returns. */
export interface Query {
	tab?: string;
	search?: string;
	searchType?: string;
	page?: number;
}

/**
 * Says why a list has no items.
 *
 * @param search     What the user searched for.
 * @param hasFilters Whether the user filters the items.
 */
function getEmptyText( search: string | undefined, hasFilters?: boolean ) {
	if ( hasFilters ) {
		return __( 'Try fewer features, or a different search.' );
	}
	return search
		? getReason( search, false )[ 0 ]
		: __( 'This list is empty.' );
}

/**
 * Asks whose favorites to show.
 *
 * @param props
 * @param props.user     The username from the last time.
 * @param props.help     What the favorites are.
 * @param props.onSubmit Shows the favorites of a user.
 */
function Favorites( {
	user,
	help,
	onSubmit,
}: {
	user: string;
	help: string;
	onSubmit: ( user: string ) => void;
} ) {
	const [ value, setValue ] = useState( user );
	return (
		<form
			className="admin-app__favorites"
			onSubmit={ ( event ) => {
				event.preventDefault();
				onSubmit( value );
			} }
		>
			<InputControl
				label={ __( 'Your WordPress.org username' ) }
				description={ help }
				value={ value }
				onChange={ ( { target } ) => setValue( target.value ) }
			/>
			<WCButton
				__next40pxDefaultSize
				variant="secondary"
				type="submit"
				accessibleWhenDisabled
				disabled={ ! value }
			>
				{ __( 'Get favorites' ) }
			</WCButton>
		</form>
	);
}

/**
 * What the directories of plugins and themes have in common: the search, the pages, and what to
 * say without items. DataViews only has these two controls, because the directory decides the
 * order, and a card shows its action.
 *
 * @param props
 * @param props.admin         What `useAdminScreen()` returned.
 * @param props.directory     The directory.
 * @param props.firstTab      The tab that shows after someone clears the search.
 * @param props.searchLabel   The label of the search.
 * @param props.favoritesHelp What the favorites are.
 * @param props.filters       More controls next to the search.
 * @param props.hasFilters    Whether one of these controls is in use.
 * @param props.onQuery       Opens another part of the directory.
 * @param props.onFavorites   Shows the favorites of a user.
 * @param props.children      The items.
 */
export function DirectoryFrame( {
	admin: { screen, isNavigating, navigate },
	directory,
	firstTab,
	searchLabel,
	favoritesHelp,
	filters,
	hasFilters,
	onQuery,
	onFavorites,
	children,
}: {
	admin: AdminScreenState;
	directory: Directory< { slug: string } >;
	firstTab: string;
	searchLabel: string;
	favoritesHelp: string;
	filters?: ReactNode;
	hasFilters?: boolean;
	onQuery: ( query: Query, replace?: boolean ) => void;
	onFavorites: ( user: string ) => void;
	children: ReactNode;
} ) {
	const { items, tab, search, searchType, page, favorites } = directory;
	const [ type, setType ] = useState(
		SEARCH_TYPES.find( ( { value } ) => value === searchType ) ??
			SEARCH_TYPES[ 0 ]
	);
	const view = useMemo< View >(
		() => ( {
			type: 'table',
			search,
			page,
			perPage: Math.max( items.length, 1 ),
			filters: [],
			fields: [],
		} ),
		[ search, page, items ]
	);

	const onChangeView = ( changed: View ) => {
		const newSearch = changed.search ?? '';
		if ( newSearch !== search ) {
			onQuery(
				newSearch
					? {
							tab: 'search',
							search: newSearch,
							searchType: type.value,
						}
					: { tab: firstTab },
				// Typing a search is one step back, not one for each letter.
				!! search
			);
		} else if ( changed.page !== page ) {
			onQuery( { tab, search, searchType, page: changed.page } );
		}
	};

	return (
		<DataViews
			data={ items }
			fields={ [] }
			view={ view }
			onChangeView={ onChangeView }
			paginationInfo={ directory }
			defaultLayouts={ LAYOUTS }
			getItemId={ ( { slug } ) => slug }
			isLoading={ isNavigating }
		>
			<div className="admin-app__directory">
				<div className="admin-app__directory-controls">
					<DataViews.Search label={ searchLabel } />
					<SelectControl
						label={ __( 'Search by' ) }
						hideLabelFromVision
						size="compact"
						items={ SEARCH_TYPES }
						value={ type }
						onValueChange={ ( value ) => {
							setType( value as ( typeof SEARCH_TYPES )[ 0 ] );
							if ( search ) {
								onQuery( {
									tab,
									search,
									searchType: value!.value!,
								} );
							}
						} }
					/>
					{ filters }
				</div>
				{ screen.parts?.intro && (
					<ServerHtml name="intro" html={ screen.parts.intro } />
				) }
				{ favorites && (
					<Favorites
						user={ favorites.user }
						help={ favoritesHelp }
						onSubmit={ onFavorites }
					/>
				) }
				{ children }
				{ ! items.length &&
					( ! favorites || favorites.user || directory.problem ) && (
						<Empty
							title={
								directory.problem
									? __( 'The directory did not answer' )
									: __( 'Nothing found' )
							}
							text={
								directory.problem ??
								getEmptyText( search, hasFilters )
							}
						>
							{ directory.problem && (
								<WCButton
									__next40pxDefaultSize
									variant="secondary"
									isBusy={ isNavigating }
									onClick={ () =>
										navigate( window.location.href, {
											replace: true,
										} )
									}
								>
									{ __( 'Try again' ) }
								</WCButton>
							) }
							{ ! directory.problem && search && (
								<WCButton
									variant="secondary"
									size="compact"
									onClick={ ( {
										currentTarget,
									}: MouseEvent< HTMLElement > ) => {
										// This button goes away.
										currentTarget
											.closest( '.dataviews-wrapper' )
											?.querySelector< HTMLElement >(
												'input[type="search"]'
											)
											?.focus();
										onQuery( { tab: firstTab } );
									} }
								>
									{ getReason( search, false )[ 1 ] }
								</WCButton>
							) }
						</Empty>
					) }
				{ directory.totalPages > 1 && (
					<Stack
						direction="row"
						justify="flex-end"
						className="admin-app__directory-pages"
					>
						<DataViews.Pagination />
					</Stack>
				) }
			</div>
		</DataViews>
	);
}
