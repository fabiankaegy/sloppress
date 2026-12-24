'use client';

import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews';
import type { Field } from '@wordpress/dataviews';
import {
	createContext,
	useCallback,
	useContext,
	useEffect,
	useMemo,
	useState,
} from '@wordpress/element';
import { Button as WCButton, Modal } from '@wordpress/components';
import { __, _x, sprintf } from '@wordpress/i18n';
import { refresh } from '@wordpress/react-server';
import {
	AdminScreen,
	getItemCount,
	openLink,
	replaceAddress,
	RequestError,
	useAdminScreen,
	useOptimisticState,
	type HeaderAction,
} from '@wordpress/routes-admin-app';
import { Icon, Stack, Text } from '@wordpress/ui';
import { symbol } from '@wordpress/icons';
import type { ComponentProps, ReactNode } from 'react';
import { ActionForm } from '../../admin-post-list/post-actions';
import { useRegisteredParts } from '../../admin-post-list/registered-parts';
import type { View } from '../../admin-post-list/types';
import { TemplatePreview } from '../templates/preview';
import {
	getCountingMessage,
	getUsedByField,
	USED_BY,
	UsedByProvider,
	useUsedBy,
} from '../used-by';
import { downloadFiles, pickFiles, readPattern } from './files';
import {
	ALL,
	COMPONENTS,
	DEFAULT_SOURCES,
	FAVORITES,
	filterByGroup,
	getCategoryNames,
	getGroupCounts,
	getGroups,
	getSource,
	getUsedItem,
	hasSourceFilter,
	searchPatterns,
	UNCATEGORIZED,
} from './groups';
import { getPatternActions } from './pattern-actions';
import { PatternModal } from './pattern-form';
import {
	FavoriteButton,
	getPreviewUrl,
	PatternOptions,
} from './pattern-options';
import { PatternPanel } from './pattern-panel';
import type {
	ChosenOptions,
	NewPattern,
	Pattern,
	PatternCategory,
	PatternsData,
} from './types';
import {
	getChanges,
	getFilterValue,
	getLayers,
	getShownView,
	getView,
	getViewUrl,
} from './view';

const getItemId = ( { id }: Pattern ) => id;

/** How long the list waits for the preview in the panel, in milliseconds. */
const MAX_WAIT = 5000;

interface Change {
	action: string;
	ids: string[];
	/** The new name, or the labels of categories. */
	value?: string | string[];
	/** The categories, for their names. */
	categories: PatternCategory[];
}

/**
 * Returns the patterns after an action.
 *
 * @param items  The patterns.
 * @param change The action. What a pattern has after a reset is only known by the server.
 */
function applyChange( items: Pattern[], change: Change ) {
	const { action, ids, value, categories } = change;
	if ( action === 'delete-post' ) {
		return items.filter( ( { id } ) => ! ids.includes( id ) );
	}
	return items.map( ( item ): Pattern => {
		if ( ! ids.includes( item.id ) ) {
			return item;
		}
		switch ( action ) {
			case 'rename-post':
				return { ...item, title: value as string };
			case 'reset-post':
				return {
					...item,
					isCustomized: false,
					hasUpdate: false,
					actions: item.actions.filter( ( id ) => id !== action ),
				};
			case 'add-to-category':
				return {
					...item,
					categories: Array.from(
						new Set( [
							...item.categories,
							...categories
								.filter( ( { label } ) =>
									value!.includes( label )
								)
								.map( ( { name } ) => name ),
						] )
					),
				};
		}
		return item;
	} );
}

const applyFavorite = (
	favorites: string[],
	{ id, isFavorite }: { id: string; isFavorite: boolean }
) => {
	const others = favorites.filter( ( favorite ) => favorite !== id );
	return isFavorite ? [ ...others, id ] : others;
};

/** What the cells need, apart from their pattern. */
interface CellsData {
	options: ChosenOptions;
	setOptions: ( id: string, values: ChosenOptions[ string ] ) => void;
	favorites: string[];
	toggleFavorite: ( item: Pattern ) => void;
	isGrid: boolean;
	/** Whether the large preview in the panel loads. */
	isWaiting: boolean;
}

/**
 * The cells are always the same components, and get what changes from here. With a new component,
 * React would replace the cell, and each preview would load its page of the site again.
 */
const CellsContext = createContext< CellsData >( null! );

function TitleCell( { item }: { item: Pattern } ) {
	return (
		<span className="admin-post-list__title">
			{ item.isSynced && (
				<Icon
					className="admin-app__pattern-mark"
					icon={ symbol }
					size={ 20 }
				/>
			) }
			<span className="admin-post-list__title-text">
				{ item.title || __( '(no title)' ) }
			</span>
			{ ( item.hasUpdate || item.isCustomized ) && (
				<span className="admin-post-list__state">
					{ item.hasUpdate
						? __( 'Update available' )
						: _x( 'Customized', 'template' ) }
				</span>
			) }
		</span>
	);
}

function PreviewCell( { item }: { item: Pattern } ) {
	const { options, isGrid, isWaiting } = useContext( CellsContext );
	const preview = getPreviewUrl( item, options[ item.id ] );
	return (
		<TemplatePreview
			key={ preview }
			item={ { title: item.title, preview } }
			size={ item.size }
			isContentSize={ isGrid }
			isWaiting={ isWaiting }
		/>
	);
}

function OptionsCell( { item }: { item: Pattern } ) {
	const { options, setOptions, favorites, toggleFavorite } =
		useContext( CellsContext );
	return (
		<div className="admin-app__pattern-options">
			<FavoriteButton
				isFavorite={ favorites.includes( item.id ) }
				onToggle={ () => toggleFavorite( item ) }
			/>
			<PatternOptions
				pattern={ item }
				values={ options[ item.id ] }
				onChange={ ( values ) => setOptions( item.id, values ) }
				isCompact
			/>
		</div>
	);
}

/**
 * All patterns: of the site, its theme, plugins and WordPress. They are all here, so a search or a
 * filter needs no request.
 *
 * @param props
 * @param props.screen          The data of the screen.
 * @param props.serverFunctions The functions of `actions.ts`.
 */
export function PatternsScreen( {
	screen,
	serverFunctions,
}: {
	screen: PatternsData;
	serverFunctions: typeof import( './actions' );
} ) {
	const { nonce, categories, labels } = screen;
	const group = screen.search.group ?? ALL;
	const admin = useAdminScreen( screen );
	const { change, navigate, showMessage } = admin;
	const [ ownView, setView ] = useState( () => getView( screen ) );
	const view = useMemo(
		() => getShownView( ownView, group ),
		[ ownView, group ]
	);
	const [ selection, setSelection ] = useState< string[] >( [] );
	const [ options, setOptions ] = useState< ChosenOptions >( {} );
	const [ openId, setOpenId ] = useState( screen.search.pattern ?? null );
	const [ modal, setModal ] = useState< NewPattern | null >( null );
	const [ categoryAction, setCategoryAction ] = useState<
		'rename' | 'delete' | null
	>( null );

	const [ savedItems, applyAction ] = useOptimisticState(
		admin,
		screen.items,
		applyChange
	);
	const [ favorites, applyFavoriteChange ] = useOptimisticState(
		admin,
		screen.favorites,
		applyFavorite
	);

	// Those of the pattern directory come from another server. Nobody waits for them who does not look for them.
	const sources = getFilterValue( view, 'source' ) ?? DEFAULT_SOURCES;
	const needsDirectory =
		! screen.hasDirectory &&
		( group === FAVORITES
			? favorites.some(
					( id ) => ! savedItems.some( ( item ) => item.id === id )
				)
			: hasSourceFilter( group ) && sources.includes( 'directory' ) );
	const [ directory, setDirectory ] = useState< Pattern[] | null >( null );
	const isLoadingDirectory = needsDirectory && ! directory;
	const { getAllPatterns } = serverFunctions;
	useEffect( () => {
		if ( ! isLoadingDirectory ) {
			return;
		}
		let isWanted = true;
		getAllPatterns( nonce )
			.catch( () => [] )
			.then( ( all ) => {
				if ( isWanted ) {
					setDirectory(
						all.filter(
							( item ) => getSource( item ) === 'directory'
						)
					);
				}
			} );
		return () => void ( isWanted = false );
	}, [ isLoadingDirectory, getAllPatterns, nonce ] );
	const items = useMemo( () => {
		const ids = new Set( savedItems.map( getItemId ) );
		return [
			...savedItems,
			...( directory ?? [] ).filter( ( { id } ) => ! ids.has( id ) ),
		];
	}, [ savedItems, directory ] );

	const uses = useUsedBy(
		savedItems.flatMap( ( item ) =>
			item.isSynced ? [ getUsedItem( item ).id ] : []
		),
		( ids ) => serverFunctions.getUses( nonce, ids )
	);
	const hasUsesFilter = view.filters?.some(
		( { field, value } ) => field === USED_BY && value
	);
	const usesToFilter = hasUsesFilter ? uses : undefined;

	const save = ( changes: ReturnType< typeof getChanges > | null ) =>
		change(
			() => serverFunctions.savePatternsView( nonce, changes ?? null ),
			__( 'The view could not be saved. Reload the page and try again.' )
		);
	const onChangeView = ( shown: View ) => {
		const changed = {
			...shown,
			filters: [
				...( shown.filters ?? [] ),
				// These have no use in this group, but in the others.
				...( ownView.filters ?? [] ).filter(
					( filter ) => ! view.filters?.includes( filter )
				),
			],
		};
		setView( changed );
		const url = getViewUrl( changed, screen );
		if ( url !== getViewUrl( ownView, screen ) ) {
			replaceAddress( url );
		}
		const changes = getChanges( changed, screen );
		if (
			JSON.stringify( changes ) !==
			JSON.stringify( getChanges( ownView, screen ) )
		) {
			save( changes );
		}
	};

	const toggleFavorite = useCallback(
		( { id }: Pattern ) => {
			const isFavorite = ! favorites.includes( id );
			applyFavoriteChange( { id, isFavorite }, async () => {
				await serverFunctions.setFavorite( nonce, id, isFavorite );
			} );
		},
		[ favorites, applyFavoriteChange, serverFunctions, nonce ]
	);
	const chooseOptions = useCallback(
		( id: string, values: ChosenOptions[ string ] ) =>
			setOptions( ( current ) => ( { ...current, [ id ]: values } ) ),
		[]
	);
	const isGrid = view.type === 'grid';
	// Each preview is a page of the site, and a browser only loads a few at once. Someone who opens a
	// pattern should not wait for those of the list.
	const [ shownId, setShownId ] = useState< string | null >( null );
	const isWaiting =
		shownId !== openId && items.some( ( { id } ) => id === openId );
	useEffect( () => {
		if ( ! isWaiting ) {
			return;
		}
		const timer = setTimeout( () => setShownId( openId ), MAX_WAIT );
		return () => clearTimeout( timer );
	}, [ isWaiting, openId ] );
	const onPreview = useCallback(
		( doc: Document ) => {
			if ( doc.URL !== 'about:blank' ) {
				setShownId( openId );
			}
		},
		[ openId ]
	);
	const cells = useMemo(
		() => ( {
			options,
			setOptions: chooseOptions,
			favorites,
			toggleFavorite,
			isGrid,
			isWaiting,
		} ),
		[ options, chooseOptions, favorites, toggleFavorite, isGrid, isWaiting ]
	);
	const openPattern = ( id: string | null ) => {
		setOpenId( id );
		const url = getViewUrl( ownView, screen );
		replaceAddress(
			id ? `${ url }&pattern=${ encodeURIComponent( id ) }` : url
		);
	};

	const plugins = useRegisteredParts< Pattern >( {
		screen,
		onChange: () => {
			setSelection( [] );
			change( async () => refresh() );
		},
		onMessage: showMessage,
	} );
	const fields = useMemo( () => {
		const all = screen.fields.flatMap(
			( { registered, ...field } ): Field< Pattern >[] => {
				switch ( field.id ) {
					case 'title':
						return [
							{
								...field,
								label: __( 'Name' ),
								getValue: ( { item } ) => item.title,
								render: TitleCell,
							},
						];
					case 'sync-status':
						return [
							{
								...field,
								elements: [
									{
										value: 'synced',
										label: _x(
											'Synced',
											'pattern (singular)'
										),
									},
									{
										value: 'unsynced',
										label: _x(
											'Not synced',
											'pattern (singular)'
										),
									},
								],
								getValue: ( { item } ) =>
									item.isSynced ? 'synced' : 'unsynced',
								// All components are synced.
								filterBy:
									group === COMPONENTS
										? false
										: { operators: [ 'is' ] },
							},
						];
					case 'author':
						return [
							{
								...field,
								getValue: ( { item } ) => item.author ?? '',
								elements: Array.from(
									new Set(
										items.flatMap( ( { author } ) =>
											author ? [ author ] : []
										)
									),
									( author ) => ( {
										value: author,
										label: author,
									} )
								),
								filterBy: { operators: [ 'isAny' ] },
							},
						];
				}
				return registered ? [ field ] : [];
			}
		);
		const used = new Set(
			items.flatMap( ( item ) => getCategoryNames( item, categories ) )
		);
		return [
			...all,
			{
				id: 'category',
				type: 'array',
				label: __( 'Category' ),
				getValue: ( { item } ) => getCategoryNames( item, categories ),
				elements: [
					...categories.filter( ( { name } ) => used.has( name ) ),
					...( used.has( UNCATEGORIZED )
						? [
								{
									name: UNCATEGORIZED,
									label: __( 'Uncategorized' ),
								},
							]
						: [] ),
				].map( ( { name, label } ) => ( { value: name, label } ) ),
				// Next to a panel, there is only room for the button that opens the filters.
				filterBy: { operators: [ 'isAny' ], isPrimary: ! openId },
				enableSorting: false,
			},
			...( hasSourceFilter( group )
				? [
						{
							id: 'source',
							label: _x( 'Source', 'pattern' ),
							getValue: ( { item } ) => getSource( item ),
							elements: [
								{ value: 'user', label: __( 'User' ) },
								{
									value: 'theme',
									label: __( 'Theme & Plugins' ),
								},
								{
									value: 'directory',
									label: __( 'Pattern Directory' ),
								},
							],
							filterBy: { operators: [ 'isAny' ] },
							enableSorting: false,
						} as Field< Pattern >,
					]
				: [] ),
			getUsedByField< Pattern >(
				// One that is not synced becomes a copy, so nobody can tell where it is.
				( item ) => ( item.isSynced ? getUsedItem( item ) : null ),
				usesToFilter
			),
			{
				id: 'preview',
				label: __( 'Preview' ),
				enableSorting: false,
				filterBy: false,
				render: PreviewCell,
			},
			{
				id: 'pattern-options',
				label: __( 'Colors and favorite' ),
				enableSorting: false,
				filterBy: false,
				render: OptionsCell,
			},
		] as Field< Pattern >[];
	}, [ screen.fields, items, categories, group, openId, usesToFilter ] );
	const allFields = useMemo(
		() =>
			fields.map( ( field ) => ( {
				...field,
				...plugins.fields.find( ( { id } ) => id === field.id ),
			} ) ),
		[ fields, plugins.fields ]
	);

	const hasOwnSources = !! getFilterValue( view, 'source' );
	const inGroup = useMemo(
		() =>
			searchPatterns(
				filterByGroup( items, group, favorites ).filter(
					( item ) =>
						// Others are only here for the favorites, or because someone looked for them.
						! hasSourceFilter( group ) ||
						hasOwnSources ||
						DEFAULT_SOURCES.includes( getSource( item ) )
				),
				view.search,
				categories
			),
		[ items, group, favorites, hasOwnSources, view.search, categories ]
	);
	const { data, paginationInfo } = useMemo(
		// The search has its own order.
		() =>
			filterSortAndPaginate(
				inGroup,
				{ ...view, search: '' },
				allFields
			),
		[ inGroup, view, allFields ]
	);

	const runAction = (
		action: string,
		changed: Pattern[],
		message: string,
		value?: string | string[]
	) => {
		const ids = changed.map( getItemId );
		const send = async ( name: string ) => {
			const { errors } = await serverFunctions.runPatternAction(
				nonce,
				name,
				ids,
				value
			);
			if ( errors.length ) {
				throw new RequestError( errors.join( ' ' ) );
			}
		};
		setSelection( [] );
		applyAction( { action, ids, value, categories }, async () => {
			await send( action );
			return {
				message:
					action === 'reset-post'
						? {
								content: message,
								actions: [
									{
										label: __( 'Undo' ),
										onClick: () =>
											change( () =>
												send( 'restore-changes' )
											),
									},
								],
							}
						: message,
			};
		} );
	};

	const create = async (
		pattern: NewPattern
	): Promise< string | undefined > => {
		const result = await serverFunctions
			.createPattern( nonce, pattern )
			.catch( () => ( {
				error: __(
					'The action failed. Reload the page and try again.'
				),
			} ) );
		if ( 'error' in result ) {
			return result.error;
		}
		if ( pattern.copy ) {
			setModal( null );
			showMessage( {
				content: sprintf(
					// translators: %s: The title of a pattern.
					__( '“%s” created.' ),
					result.title
				),
				actions: [ { label: __( 'Edit' ), url: result.editUrl } ],
			} );
			return undefined;
		}
		// The dialog stays until the editor is there.
		await navigate( result.editUrl );
		return undefined;
	};
	const importFiles = ( files: File[] ) =>
		change( async () => {
			for ( const file of files ) {
				const pattern = await readPattern( file ).catch(
					( { message } ) => {
						throw new RequestError( message );
					}
				);
				const result = await serverFunctions.createPattern(
					nonce,
					pattern
				);
				if ( 'error' in result ) {
					throw new RequestError( result.error );
				}
			}
			return files.length > 1
				? __( 'Patterns imported.' )
				: __( 'Pattern imported.' );
		} );
	const duplicate = ( { id, title, categories: names, isSynced }: Pattern ) =>
		setModal( {
			copy: id,
			title: sprintf(
				/* translators: %s: Existing pattern title */
				__( '%s (Copy)' ),
				title
			),
			categories: categories
				.filter( ( { name } ) => names.includes( name ) )
				.map( ( { label } ) => label ),
			isSynced,
		} );

	const actions = getPatternActions( {
		actions: screen.actions,
		categories,
		favorites,
		run: runAction,
		onEdit: ( { editUrl } ) => void navigate( editUrl! ),
		onPreview: ( { id } ) => openPattern( id ),
		onFavorite: toggleFavorite,
		onDuplicate: duplicate,
		onExport: ( patterns ) =>
			change( async () =>
				downloadFiles(
					await serverFunctions.exportPatterns(
						nonce,
						patterns.map( getItemId )
					)
				)
			),
	} );

	const shownCategories = getFilterValue( view, 'category' );
	const category =
		screen.canManageTerms && shownCategories?.length === 1
			? categories.find(
					( { name, id } ) => id && name === shownCategories[ 0 ]
				)
			: undefined;
	const headerActions: HeaderAction[] = [ ...plugins.headerActions ];
	if ( screen.canCreate ) {
		headerActions.push(
			{
				id: 'add',
				label: labels.add,
				isPrimary: true,
				variant: 'primary',
				hasPlus: true,
				onClick: () =>
					setModal( {
						title: '',
						categories: category ? [ category.label ] : [],
					} ),
			},
			{
				id: 'import',
				label: __( 'Import from JSON' ),
				onClick: () => pickFiles( importFiles ),
			}
		);
	}
	if ( category ) {
		headerActions.push(
			{
				id: 'rename-category',
				label: sprintf(
					/* translators: %s: Name of a category. */
					__( 'Rename “%s”' ),
					category.label
				),
				onClick: () => setCategoryAction( 'rename' ),
			},
			{
				id: 'delete-category',
				label: sprintf(
					/* translators: %s: Name of a category. */
					__( 'Delete “%s”' ),
					category.label
				),
				onClick: () => setCategoryAction( 'delete' ),
			}
		);
	}
	const changeCategory = ( label: string | null ) => {
		if ( label === null ) {
			onChangeView( {
				...view,
				filters: view.filters?.filter(
					( { field } ) => field !== 'category'
				),
			} );
		}
		change( async () => {
			const error = await serverFunctions.changeCategory(
				nonce,
				category!.id!,
				label
			);
			if ( error ) {
				throw new RequestError( error );
			}
			return label === null
				? __( 'Category deleted.' )
				: __( 'Category renamed.' );
		} );
	};

	const counts = getGroupCounts( items, favorites, sources );
	const getGroupUrl = ( name: string ) =>
		name === ALL
			? screen.url
			: `${ screen.url }&group=${ encodeURIComponent( name ) }`;
	const open = items.find( ( { id } ) => id === openId );

	let empty: ReactNode = labels.notFound;
	if ( hasUsesFilter && getCountingMessage( uses ) ) {
		empty = getCountingMessage( uses );
	} else if ( inGroup.length && view.filters?.length ) {
		empty = (
			<Stack direction="column" gap="md" align="center">
				<Text>
					{ sprintf(
						/* translators: %d: Number of patterns. */
						__( 'Your filters hide %d patterns.' ),
						inGroup.length
					) }
				</Text>
				<WCButton
					variant="secondary"
					size="compact"
					onClick={ () => onChangeView( { ...view, filters: [] } ) }
				>
					{ __( 'Clear filters' ) }
				</WCButton>
			</Stack>
		);
	} else if (
		view.search &&
		hasSourceFilter( group ) &&
		! sources.includes( 'directory' )
	) {
		empty = (
			<Stack direction="column" gap="md" align="center">
				<Text>{ labels.notFound }</Text>
				<WCButton
					variant="secondary"
					size="compact"
					onClick={ () =>
						onChangeView( {
							...view,
							filters: [
								{
									field: 'source',
									operator: 'isAny',
									value: [ ...DEFAULT_SOURCES, 'directory' ],
								},
							],
						} )
					}
				>
					{ __( 'Search the pattern directory' ) }
				</WCButton>
			</Stack>
		);
	} else if ( group === FAVORITES && ! view.search ) {
		empty = __(
			'No favorites yet. Select the heart on a pattern to find it here.'
		);
	}

	const renderItemLink = ( {
		item,
		...props
	}: { item: Pattern } & ComponentProps< 'a' > ) => (
		<a
			{ ...props }
			href={
				item.editUrl ??
				`${ screen.url }&pattern=${ encodeURIComponent( item.id ) }`
			}
			onClick={ ( event ) => {
				if ( item.editUrl ) {
					openLink( event.nativeEvent );
				} else if ( ! (
					event.metaKey ||
					event.ctrlKey ||
					event.shiftKey
				) ) {
					// What can not be edited has a closer look instead.
					event.preventDefault();
					openPattern( item.id );
				}
			} }
		>
			{ props.children }
		</a>
	);

	return (
		<AdminScreen
			admin={ admin }
			navigation={ {
				items: getGroups().map( ( { name, label } ) => ( {
					label,
					href: getGroupUrl( name ),
					count: counts[ name ],
				} ) ),
				currentHref: getGroupUrl( group ),
			} }
			count={
				paginationInfo.totalItems
					? getItemCount( data.length, paginationInfo.totalItems )
					: undefined
			}
			actions={ headerActions }
			width={ open ? 'list' : 'fill' }
			panels={
				open && (
					<PatternPanel
						key={ open.id }
						pattern={ open }
						categories={ categories }
						values={ options[ open.id ] }
						onChangeValues={ ( values ) =>
							chooseOptions( open.id, values )
						}
						isFavorite={ favorites.includes( open.id ) }
						onToggleFavorite={ () => toggleFavorite( open ) }
						onDuplicate={
							open.actions.includes( 'duplicate-pattern' )
								? () => duplicate( open )
								: undefined
						}
						onPreview={ onPreview }
						onClose={ () => openPattern( null ) }
					/>
				)
			}
		>
			<CellsContext.Provider value={ cells }>
				<UsedByProvider uses={ uses }>
					<DataViews
						data={ data }
						fields={ allFields }
						view={ view }
						onChangeView={ onChangeView }
						actions={ [ ...actions, ...plugins.actions ] }
						isLoading={
							admin.isNavigating ||
							isLoadingDirectory ||
							( hasUsesFilter && ! uses )
						}
						paginationInfo={ paginationInfo }
						defaultLayouts={ getLayers( screen ).defaultLayouts }
						getItemId={ getItemId }
						selection={ selection }
						onChangeSelection={ setSelection }
						onReset={
							screen.persistedView
								? () => {
										setView( {
											...getView( {
												...screen,
												persistedView: null,
											} ),
											search: view.search,
										} );
										save( null );
									}
								: false
						}
						isItemClickable={ () => true }
						renderItemLink={ renderItemLink }
						empty={ empty }
					/>
				</UsedByProvider>
			</CellsContext.Provider>
			{ modal && (
				<PatternModal
					title={
						modal.copy ? __( 'Duplicate pattern' ) : labels.add
					}
					initial={ modal }
					categories={ categories }
					onCreate={ create }
					onClose={ () => setModal( null ) }
				/>
			) }
			{ category && categoryAction && (
				<Modal
					title={
						categoryAction === 'rename'
							? __( 'Rename category' )
							: __( 'Delete category' )
					}
					size="small"
					focusOnMount="firstContentElement"
					onRequestClose={ () => setCategoryAction( null ) }
				>
					<ActionForm
						items={ [ category ] }
						closeModal={ () => setCategoryAction( null ) }
						parts={
							categoryAction === 'rename'
								? {
										input: {
											label: __( 'Name' ),
											getValue: ( { label } ) => label,
										},
									}
								: {
										submitLabel: __( 'Delete' ),
										isDestructive: true,
										getQuestion: ( [ { label } ] ) =>
											sprintf(
												/* translators: %s: Name of a category. */
												__(
													'Delete the category “%s”? Its patterns stay.'
												),
												label
											),
									}
						}
						run={ ( _items, label ) =>
							changeCategory( label ?? null )
						}
					/>
				</Modal>
			) }
			{ plugins.modal }
		</AdminScreen>
	);
}
