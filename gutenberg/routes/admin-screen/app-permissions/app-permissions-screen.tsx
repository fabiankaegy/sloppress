import {
	DataViews,
	filterSortAndPaginate,
	type Field,
	type View,
} from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminPanel,
	AdminScreen,
	callFunction,
	canLeave,
	replaceAddress,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Empty } from '@wordpress/routes-admin-app/empty';
import { AdminList } from '@wordpress/routes-admin-app/list';
import { useListAndDetail } from '../../admin-post-list/use-list-and-detail';
import { AccessPanel } from './access-panel';
import { OTHER_APPS, applyEdits, getGroupState, getKey } from './choices';
import type { AppPermissionsData, Edits, Person } from './types';

/** A site with a few roles and apps has nothing to search. */
const MIN_FOR_SEARCH = 12;

const NO_SETTINGS = { groups: {}, abilities: {} };
const NO_EDITS: Edits = NO_SETTINGS;

const VIEW: View = {
	type: 'list',
	titleField: 'name',
	fields: [ 'about' ],
	groupBy: { field: 'section', direction: 'desc', showLabel: false },
	perPage: 100,
	page: 1,
};

const getUrl = ( key: string ) =>
	`options-general.php?page=app-permissions&who=${ encodeURIComponent( key ) }`;

/**
 * What apps may do here: everyone, the roles and the apps, and next to them the limits of one.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_app_permissions_screen()` returned.
 */
export function AppPermissionsScreen( {
	screen,
}: {
	screen: AppPermissionsData;
} ) {
	const { people, groups, choices, abilities } = screen;
	const admin = useAdminScreen( screen );
	const [ openKey, setOpenKey ] = useState( screen.open );
	const [ isOpen, setIsOpen ] = useState( !! screen.open );
	const [ view, setView ] = useState( VIEW );
	const [ edits, setEdits ] = useState( NO_EDITS );
	const [ hasSaved, setHasSaved ] = useState( false );

	const found = people.find( ( item ) => getKey( item ) === openKey );
	// Never the limits of everyone in place of an app that is gone.
	const isGone = !! openKey && ! found;
	const person = found ?? people[ 0 ];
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
		if ( isGone || key !== getKey( person ) ) {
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
			await callFunction(
				'app-permissions/save',
				person.scope,
				person.id,
				edits
			);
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
				getValue: ( { item } ) => {
					if ( item.scope !== 'roles' ) {
						return item.about;
					}
					// The other groups are in the panel. This is what people ask for first.
					const { chosen, inherited, isReadOnly } = getGroupState(
						item,
						item.settings,
						people[ 0 ].settings,
						groups[ 0 ],
						choices,
						abilities
					);
					return sprintf(
						/* translators: 1: Name of a group, such as "Content". 2: What apps can do, such as "Only read". */
						__( '%1$s: %2$s' ),
						groups[ 0 ].label,
						isReadOnly
							? __( 'Only read' )
							: ( ( chosen ?? inherited )?.label ?? '' )
					);
				},
			},
		],
		[ people, groups, choices, abilities ]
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
				isGone ? (
					<AdminPanel
						panelProps={ split.detail }
						title={ __( 'App permissions' ) }
						isOpen={ isOpen }
						onClose={ () => setIsOpen( false ) }
					>
						<Empty
							title={ __( 'Not connected anymore' ) }
							text={ __(
								'This app or role is gone, so it has no limits to change.'
							) }
						/>
					</AdminPanel>
				) : (
					<AccessPanel
						key={ getKey( person ) }
						person={ person }
						settings={ settings }
						everyone={ people[ 0 ].settings }
						otherApps={
							people.find( ( { id } ) => id === OTHER_APPS )
								?.settings ?? NO_SETTINGS
						}
						choices={ choices }
						groups={ groups }
						abilities={ abilities }
						appsUrl={ screen.appsUrl }
						switchUrl={ screen.switchUrl }
						areAppsOff={ screen.areAppsOff }
						hasChanges={ hasChanges }
						hasSaved={ hasSaved }
						isBusy={ admin.isChanging }
						onChange={ ( part, key, value ) =>
							setEdits( ( current ) => ( {
								...current,
								[ part ]: {
									...current[ part ],
									[ key ]: value,
								},
							} ) )
						}
						onSave={ save }
						isOpen={ isOpen }
						onClose={ () => setIsOpen( false ) }
						panelProps={ split.detail }
					/>
				)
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
					selection={ isGone ? [] : [ getKey( person ) ] }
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
