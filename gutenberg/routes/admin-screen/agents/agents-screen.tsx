import {
	DataViews,
	filterSortAndPaginate,
	type Field,
	type View,
} from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	AdminScreen,
	callFunction,
	canLeave,
	replaceAddress,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { AdminList } from '@wordpress/routes-admin-app/list';
import { useListAndDetail } from '../../admin-post-list/use-list-and-detail';
import { AccessPanel } from './access-panel';
import { applyEdits, getKey } from './choices';
import type { AgentsData, Edits, Person } from './types';

/** A site with a few roles and apps has nothing to search. */
const MIN_FOR_SEARCH = 12;

const NO_EDITS: Edits = { groups: {}, abilities: {} };

const VIEW: View = {
	type: 'list',
	titleField: 'name',
	fields: [ 'about' ],
	groupBy: { field: 'section', direction: 'desc', showLabel: false },
	perPage: 100,
	page: 1,
};

const getUrl = ( key: string ) =>
	`options-general.php?page=agents&who=${ encodeURIComponent( key ) }`;

/**
 * What agents may do here: everyone, the roles and the apps, and next to them the limits of one.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_agents_screen()` returned.
 */
export function AgentsScreen( { screen }: { screen: AgentsData } ) {
	const { people } = screen;
	const admin = useAdminScreen( screen );
	const [ openKey, setOpenKey ] = useState( screen.open );
	const [ isOpen, setIsOpen ] = useState( !! screen.open );
	const [ view, setView ] = useState( VIEW );
	const [ edits, setEdits ] = useState( NO_EDITS );
	const [ hasSaved, setHasSaved ] = useState( false );

	const person =
		people.find( ( item ) => getKey( item ) === openKey ) ?? people[ 0 ];
	const settings = useMemo(
		() => applyEdits( person.settings, edits ),
		[ person, edits ]
	);
	const hasChanges = ( [ 'groups', 'abilities' ] as const ).some( ( part ) =>
		Object.keys( edits[ part ] ).some(
			( key ) =>
				settings[ part ][ key ] !== person.settings[ part ][ key ]
		)
	);
	useEffect( () => {
		if ( ! hasChanges ) {
			return;
		}
		const onBeforeUnload = ( event: Event ) => event.preventDefault();
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ hasChanges ] );

	const select = ( key: string ): boolean => {
		if ( key !== getKey( person ) ) {
			if ( ! canLeave() ) {
				return false;
			}
			setOpenKey( key );
			setEdits( NO_EDITS );
			setHasSaved( false );
		}
		replaceAddress( getUrl( key ) );
		setIsOpen( true );
		return true;
	};

	const save = () =>
		admin.change( async () => {
			await callFunction( 'agents/save', person.scope, person.id, edits );
			// Unless someone changed something else meanwhile.
			setEdits( ( current ) =>
				current === edits ? NO_EDITS : current
			);
			setHasSaved( true );
			return { content: __( 'Limits saved.' ), isVisible: true };
		}, __( 'The limits could not be saved.' ) );

	const fields = useMemo(
		(): Field< Person >[] => [
			{
				id: 'name',
				label: __( 'Name' ),
				filterBy: false,
				enableGlobalSearch: true,
			},
			{ id: 'section', label: __( 'Kind' ), filterBy: false },
			{
				id: 'about',
				label: __( 'About' ),
				filterBy: false,
				enableSorting: false,
				enableGlobalSearch: true,
				getValue: ( { item: { scope, about, settings: own } } ) => {
					if ( scope !== 'roles' ) {
						return about;
					}
					return Object.keys( { ...own.groups, ...own.abilities } )
						.length
						? __( 'Own limits' )
						: __( 'Default limits' );
				},
			},
		],
		[]
	);

	// They come in groups, so the order stays the one of PHP.
	const { data: shown, paginationInfo } = useMemo(
		() =>
			filterSortAndPaginate(
				people,
				{ ...view, groupBy: undefined },
				fields
			),
		[ people, view, fields ]
	);

	const split = useListAndDetail( {
		isDetailOpen: isOpen,
		isLoading: false,
		getUrl: ( index ) => getUrl( getKey( shown[ index ] ) ),
		onIntent: () => {},
		onMove: ( index ) => select( getKey( shown[ index ] ) ),
		onEnter: ( index ) => select( getKey( shown[ index ] ) ),
	} );

	return (
		<AdminScreen
			admin={ admin }
			width="list"
			panels={
				<AccessPanel
					key={ getKey( person ) }
					person={ person }
					settings={ settings }
					everyone={ people[ 0 ].settings }
					choices={ screen.choices }
					groups={ screen.groups }
					abilities={ screen.abilities }
					hasChanges={ hasChanges }
					hasSaved={ hasSaved }
					isBusy={ admin.isChanging }
					onChange={ ( part, key, value ) =>
						setEdits( ( current ) => ( {
							...current,
							[ part ]: { ...current[ part ], [ key ]: value },
						} ) )
					}
					onSave={ save }
					isOpen={ isOpen }
					onClose={ () => setIsOpen( false ) }
					panelProps={ split.detail }
				/>
			}
		>
			<div { ...split.list } className="admin-app__list">
				<AdminList
					data={ shown }
					fields={ fields }
					view={ view }
					onChangeView={ setView }
					paginationInfo={ paginationInfo }
					defaultLayouts={ { list: {} } }
					getItemId={ getKey }
					selection={ [ getKey( person ) ] }
					onChangeSelection={ ( [ key ] ) => key && select( key ) }
					searchLabel={ __( 'Search roles and apps' ) }
				>
					{ people.length < MIN_FOR_SEARCH ? (
						<DataViews.Layout />
					) : undefined }
				</AdminList>
			</div>
		</AdminScreen>
	);
}
