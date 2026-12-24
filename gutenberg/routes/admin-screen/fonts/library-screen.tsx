'use client';

import {
	Button as WCButton,
	DropZone,
	__experimentalConfirmDialog as ConfirmDialog,
} from '@wordpress/components';
import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews';
import type { Action, Field, View } from '@wordpress/dataviews';
import {
	createContext,
	useContext,
	useEffect,
	useMemo,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	getItemCount,
	replaceAddress,
	RequestError,
	useAdminScreen,
	type HeaderAction,
} from '@wordpress/routes-admin-app';
import { EmptyState } from '@wordpress/ui';
import { pickFiles } from '../patterns/files';
import { NameCell, StylesPanel } from './font-parts';
import { installFont } from './install';
import { getNavigation } from './navigation';
import { isSameStyles } from './styles';
import type { Font, FontsData } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

const FILE_TYPES = '.ttf,.otf,.woff,.woff2';

/** The styles that someone picked and did not save, by the ID of the font. */
type Draft = Record< string, string[] >;

/**
 * Loads what can read all formats of fonts, which is a lot of code. The condition keeps it out of the
 * version for PHP.
 */
const loadReader = async () =>
	typeof window === 'undefined' ? null : import( './read-files' );

const getItemId = ( { id }: Font ) => id;

const getSummary = ( font: Font, selected: string[] ) =>
	sprintf(
		/* translators: 1: Number of styles of a font that the site uses. 2: Number of all its styles. */
		_n(
			'%1$d of %2$d style in use',
			'%1$d of %2$d styles in use',
			font.faces.length
		),
		selected.length,
		font.faces.length
	);

const DraftContext = createContext< Draft >( {} );

// A cell is always the same component. React would replace it otherwise.
function SummaryCell( { item }: { item: Font } ) {
	return getSummary(
		item,
		useContext( DraftContext )[ item.id ] ?? item.active
	);
}

/**
 * The fonts of the theme and the installed ones, next to the styles of one of them.
 *
 * @param props
 * @param props.screen          The data of the screen.
 * @param props.serverFunctions The functions of `actions.ts`.
 */
export function LibraryScreen( {
	screen,
	serverFunctions,
}: {
	screen: FontsData;
	serverFunctions: typeof import( './actions' );
} ) {
	const { nonce, fonts } = screen;
	const admin = useAdminScreen( screen );
	const { change, isChanging } = admin;
	const [ draft, setDraft ] = useState< Draft >( {} );
	const [ openId, setOpenId ] = useState( screen.font );
	const [ isOpen, setIsOpen ] = useState( !! screen.font );
	const hasSources =
		new Set( fonts.map( ( { source } ) => source ) ).size > 1;
	const [ ownView, setView ] = useState< View >( {
		type: 'list',
		titleField: 'name',
		descriptionField: 'styles',
		perPage: 100,
		page: 1,
		search: '',
		filters: [],
	} );
	const view = useMemo(
		(): View => ( {
			...ownView,
			groupBy: hasSources
				? { field: 'source', direction: 'desc', showLabel: false }
				: undefined,
		} ),
		[ ownView, hasSources ]
	);

	const open = fonts.find( ( { id } ) => id === openId ) ?? fonts[ 0 ];
	const changes = Object.fromEntries(
		fonts.flatMap( ( { id, active } ) =>
			draft[ id ] && ! isSameStyles( draft[ id ], active )
				? [ [ id, draft[ id ] ] ]
				: []
		)
	);
	const isDirty = Object.keys( changes ).length > 0;
	useEffect( () => {
		if ( ! isDirty ) {
			return;
		}
		const onBeforeUnload = ( event: BeforeUnloadEvent ) =>
			event.preventDefault();
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ isDirty ] );

	const openFont = ( id: string ) => {
		setOpenId( id );
		setIsOpen( true );
		replaceAddress( `${ screen.url }?font=${ encodeURIComponent( id ) }` );
	};

	const save = () =>
		change( async () => {
			const error = await serverFunctions.saveFonts( nonce, changes );
			if ( error ) {
				throw new RequestError( error );
			}
			setDraft( {} );
			return __( 'Fonts saved.' );
		}, __( 'The fonts could not be saved.' ) );

	const [ deleting, setDeleting ] = useState< Font | null >( null );
	const deleteFont = ( { id, name }: Font ) => {
		setDeleting( null );
		change( async () => {
			const error = await serverFunctions.deleteFont( nonce, id );
			if ( error ) {
				throw new RequestError( error );
			}
			setIsOpen( false );
			/* translators: %s: Name of a font. */
			return sprintf( __( '“%s” deleted.' ), name );
		}, __( 'The font could not be deleted.' ) );
	};

	const upload = ( files: File[] ) =>
		change( async () => {
			const { readFonts } = ( await loadReader() )!;
			const added: Draft = {};
			const names: string[] = [];
			const errors: string[] = [];
			for ( const font of await readFonts( files ) ) {
				const result = await installFont(
					font,
					fonts.filter( ( { postId } ) => postId )
				);
				errors.push( ...result.errors );
				if ( result.keys.length ) {
					const id = `custom/${ result.slug }`;
					const before = fonts.find( ( other ) => other.id === id );
					added[ id ] = Array.from(
						new Set( [
							...( before?.active ?? [] ),
							...result.keys,
						] )
					);
					names.push( font.name );
				}
			}
			if ( names.length ) {
				const error = await serverFunctions.saveFonts( nonce, added );
				if ( error ) {
					errors.push( error );
				}
				openFont( Object.keys( added )[ 0 ] );
			}
			if ( errors.length ) {
				throw new RequestError( errors.join( ' ' ) );
			}
			return names.length > 1
				? __( 'Fonts installed.' )
				: /* translators: %s: Name of a font. */
					sprintf( __( '“%s” installed.' ), names[ 0 ] );
		} );

	const fields = useMemo(
		(): Field< Font >[] => [
			{
				id: 'name',
				label: __( 'Name' ),
				enableGlobalSearch: true,
				enableHiding: false,
				filterBy: false,
				getValue: ( { item } ) => item.name,
				render: NameCell,
			},
			{
				id: 'styles',
				label: __( 'Styles' ),
				enableSorting: false,
				filterBy: false,
				getValue: ( { item } ) => item.active.length,
				render: SummaryCell,
			},
			{
				id: 'source',
				label: __( 'Source' ),
				filterBy: false,
				getValue: ( { item } ) =>
					item.source === 'theme' ? __( 'Theme' ) : __( 'Installed' ),
			},
		],
		[]
	);
	const actions = useMemo(
		(): Action< Font >[] => [
			{
				id: 'delete',
				label: __( 'Delete' ),
				isEligible: ( { canDelete } ) => canDelete,
				callback: ( [ font ] ) => setDeleting( font ),
			},
		],
		[]
	);
	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( fonts, view, fields ),
		[ fonts, view, fields ]
	);

	const headerActions: HeaderAction[] = screen.canInstall
		? [
				{
					id: 'upload',
					label: __( 'Upload fonts' ),
					isPrimary: true,
					variant: 'primary',
					hasPlus: true,
					disabled: isChanging,
					onClick: () => pickFiles( upload, FILE_TYPES ),
				},
			]
		: [];
	const selected = open ? ( draft[ open.id ] ?? open.active ) : [];

	return (
		<AdminScreen
			admin={ admin }
			navigation={ getNavigation( screen ) }
			actions={ headerActions }
			count={
				fonts.length
					? getItemCount( data.length, paginationInfo.totalItems )
					: undefined
			}
			width={ open ? 'list' : 'fill' }
			panels={
				open && (
					<StylesPanel
						font={ open }
						hint={ __(
							'Choose the styles that your site uses. Each one makes it a little slower.'
						) }
						sample={ __(
							'The quick brown fox jumps over the lazy dog'
						) }
						selected={ selected }
						onChange={ ( keys ) =>
							setDraft( ( current ) => ( {
								...current,
								[ open.id ]: keys,
							} ) )
						}
						isOpen={ isOpen }
						onClose={ () => setIsOpen( false ) }
						footer={
							<>
								<span aria-live="polite">
									{ isDirty && __( 'Unsaved changes' ) }
								</span>
								<WCButton
									variant="primary"
									__next40pxDefaultSize
									disabled={ ! isDirty || isChanging }
									accessibleWhenDisabled
									isBusy={ isDirty && isChanging }
									onClick={ save }
								>
									{ __( 'Save' ) }
								</WCButton>
							</>
						}
					/>
				)
			}
		>
			<style>{ screen.css }</style>
			<div className="admin-app__fonts">
				{ screen.canInstall && (
					<DropZone
						label={ __( 'Drop fonts to install them' ) }
						onFilesDrop={ upload }
					/>
				) }
				{ fonts.length ? (
					<DraftContext.Provider value={ draft }>
						<DataViews
							data={ data }
							fields={ fields }
							view={ view }
							onChangeView={ setView }
							actions={ actions }
							paginationInfo={ paginationInfo }
							defaultLayouts={ { list: {} } }
							getItemId={ getItemId }
							selection={ open ? [ open.id ] : [] }
							onChangeSelection={ ( [ id ] ) =>
								id && openFont( id )
							}
							searchLabel={ __( 'Search fonts' ) }
							empty={ __( 'No fonts found.' ) }
						/>
					</DraftContext.Provider>
				) : (
					<EmptyState.Root>
						<EmptyState.Title>
							{ __( 'No fonts yet' ) }
						</EmptyState.Title>
						<EmptyState.Description>
							{ __(
								'Your theme has no fonts of its own. Upload .ttf, .otf, .woff or .woff2 files, or install fonts from a collection.'
							) }
						</EmptyState.Description>
					</EmptyState.Root>
				) }
			</div>
			<ConfirmDialog
				isOpen={ !! deleting }
				confirmButtonText={ __( 'Delete' ) }
				onCancel={ () => setDeleting( null ) }
				onConfirm={ () => deleteFont( deleting! ) }
				size="medium"
			>
				{ deleting &&
					sprintf(
						/* translators: %s: Name of a font. */
						__(
							'Delete “%s” with all of its files? Text that uses it will show in another font.'
						),
						deleting.name
					) }
			</ConfirmDialog>
		</AdminScreen>
	);
}
