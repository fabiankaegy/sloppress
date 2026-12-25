import { Button as WCButton, DropZone } from '@wordpress/components';
import { filterSortAndPaginate } from '@wordpress/dataviews';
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
	replaceAddress,
	RequestError,
	useAdminScreen,
	type HeaderAction,
} from '@wordpress/routes-admin-app';
import {
	getItemCount,
	AdminList,
	type ItemWords,
} from '@wordpress/routes-admin-app/list';
import { ConfirmDialog } from '../confirm-dialog';
import { pickFiles } from '../patterns/files';
import { getDeleteQuestion } from '../questions';
import { NameCell, StylesPanel } from './font-parts';
import { deleteFont, saveFonts } from './functions';
import { installFont } from './install';
import { getNavigation } from './navigation';
import { readFonts } from './read-files';
import { isSameStyles } from './styles';
import type { Font, FontsData } from './types';

/** What the items are. */
const getWords = (): ItemWords => [
	/* translators: %s: Number of fonts. */
	__( '%s font' ),
	/* translators: %s: Number of fonts. */
	__( '%s fonts' ),
];

const FILE_TYPES = '.ttf,.otf,.woff,.woff2';

/** The styles that someone picked and did not save, by the ID of the font. */
type Draft = Record< string, string[] >;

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
 * @param props.screen The data of the screen.
 */
export function LibraryScreen( { screen }: { screen: FontsData } ) {
	const { fonts } = screen;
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

	const [ hasSaved, setHasSaved ] = useState( false );
	const save = () =>
		change( async () => {
			await saveFonts( changes );
			setDraft( {} );
			setHasSaved( true );
			return { content: __( 'Fonts saved.' ), isVisible: true };
		}, __( 'The fonts could not be saved.' ) );

	const [ deleting, setDeleting ] = useState< Font | null >( null );
	const remove = ( { id, name }: Font ) => {
		change( async () => {
			await deleteFont( id );
			setIsOpen( false );
			/* translators: %s: Name of a font. */
			return sprintf( __( '“%s” deleted.' ), name );
		}, __( 'The font could not be deleted.' ) );
	};

	const upload = ( files: File[] ) =>
		change( async () => {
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
				await saveFonts( added );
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
					? getItemCount(
							data.length,
							paginationInfo.totalItems,
							getWords()
						)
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
									{ hasSaved && ! isDirty
										? __( 'Saved' )
										: __( 'Save' ) }
								</WCButton>
							</>
						}
					/>
				)
			}
		>
			{ /* The app turns off styles without this attribute, because they could belong to another screen. */ }
			<style data-wp-hash="fonts">{ screen.css }</style>
			<div className="admin-app__fonts">
				{ screen.canInstall && (
					<DropZone
						label={ __( 'Drop fonts to install them' ) }
						onFilesDrop={ upload }
					/>
				) }
				<DraftContext.Provider value={ draft }>
					<AdminList
						data={ data }
						fields={ fields }
						view={ view }
						onChangeView={ setView }
						actions={ actions }
						paginationInfo={ paginationInfo }
						defaultLayouts={ { list: {} } }
						getItemId={ getItemId }
						selection={ open ? [ open.id ] : [] }
						onChangeSelection={ ( [ id ] ) => id && openFont( id ) }
						searchLabel={ __( 'Search fonts' ) }
						emptyTitle={
							fonts.length ? undefined : __( 'No fonts yet' )
						}
						emptyText={ __(
							'Your theme has no fonts of its own. Upload .ttf, .otf, .woff or .woff2 files, or install fonts from a collection.'
						) }
						allItems={ fonts.length }
					/>
				</DraftContext.Provider>
			</div>
			{ deleting && (
				<ConfirmDialog
					title={ getDeleteQuestion( [ deleting.name ] ) }
					label={ __( 'Delete font' ) }
					text={ __(
						'All of its files are deleted. Text that uses it will show in another font.'
					) }
					isDestructive
					onClose={ () => setDeleting( null ) }
					onConfirm={ () => remove( deleting ) }
				/>
			) }
		</AdminScreen>
	);
}
