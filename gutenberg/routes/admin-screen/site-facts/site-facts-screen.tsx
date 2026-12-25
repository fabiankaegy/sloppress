import { getUses, type Uses } from '@wordpress/admin-ui';
import {
	filterSortAndPaginate,
	type Action,
	type Field,
	type View,
} from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	callFunction,
	canLeave,
	replaceAddress,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import {
	AdminList,
	getItemCount,
	useOptimisticList,
	type ItemWords,
} from '@wordpress/routes-admin-app/list';
import { useListAndDetail } from '../../admin-post-list/use-list-and-detail';
import { ConfirmDialog } from '../confirm-dialog';
import { getDeleteQuestion } from '../questions';
import { FactPanel } from './fact-panel';
import type { Errors, Fact, FactValues, SiteFactsData } from './types';

/** The key of a fact that the server does not have yet. No real one has a space. */
const NEW_KEY = 'new fact';

const getKey = ( { key }: Fact ) => key;

/** Sorts them like the server, so that a new one has its place right away. */
const sortByName = ( facts: Fact[] ) =>
	[ ...facts ].sort( ( a, b ) =>
		a.label.localeCompare( b.label, undefined, {
			numeric: true,
			sensitivity: 'base',
		} )
	);

const getUrl = ( key: string ) =>
	`options-general.php?page=site-facts&fact=${
		key === NEW_KEY ? 'new' : encodeURIComponent( key )
	}`;

const getWords = (): ItemWords => [
	/* translators: %s: Number of site facts. */
	__( '%s fact' ),
	/* translators: %s: Number of site facts. */
	__( '%s facts' ),
];

/**
 * Returns what happens to the texts that use a fact when it is deleted.
 *
 * @param fact
 * @param fact.value
 * @param uses       Where it is used, or null when that could not be checked.
 */
function getConsequence( { value }: Fact, uses: Uses | null ) {
	const places =
		uses?.state === 'used'
			? sprintf(
					/* translators: %s: List of places, such as "3 pages, 7 posts, and 1 template part". */
					__( 'It is used by %s.' ),
					uses.where
				)
			: ( uses?.message ?? __( 'Could not check where this is used.' ) );
	return [
		places,
		sprintf(
			/* translators: %s: Value of a site fact, such as a phone number. */
			__(
				'Texts that use it keep “%s”, and you can only change them one by one.'
			),
			value
		),
	].join( ' ' );
}

/**
 * The facts of the site, with the form of one of them next to the list.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_site_facts_screen()` returned.
 */
export function SiteFactsScreen( { screen }: { screen: SiteFactsData } ) {
	const admin = useAdminScreen( screen );
	const [ { rows }, showChange ] = useOptimisticList< Fact >(
		useMemo(
			() => ( {
				rows: screen.facts,
				total: screen.facts.length,
				counts: {},
			} ),
			[ screen.facts ]
		),
		getKey
	);
	// The key that the server gave the last new fact. Its first row stays as long as another change
	// waits for the server, also next to the real one.
	const [ addedKey, setAddedKey ] = useState< string >();
	const facts = useMemo( () => {
		const isAdded = rows.some( ( { key } ) => key === addedKey );
		return sortByName(
			isAdded ? rows.filter( ( { key } ) => key !== NEW_KEY ) : rows
		);
	}, [ rows, addedKey ] );
	// The form of a new fact stays the same one when the fact has its key, so it has a number.
	const [ open, setOpen ] = useState( () => ( {
		key:
			screen.open === 'new'
				? NEW_KEY
				: ( (
						screen.facts.find(
							( { key } ) => key === screen.open
						) ?? facts[ 0 ]
					)?.key ?? NEW_KEY ),
		form: 0,
	} ) );
	const [ isOpen, setIsOpen ] = useState( !! screen.open );
	const [ question, setQuestion ] = useState< {
		fact: Fact;
		uses: Uses | null;
	} | null >( null );
	const [ view, setView ] = useState< View >( {
		type: 'list',
		titleField: 'label',
		fields: [ 'value' ],
		perPage: 50,
		page: 1,
	} );
	const fields = useMemo(
		(): Field< Fact >[] => [
			{
				id: 'label',
				label: __( 'Name' ),
				enableGlobalSearch: true,
				filterBy: false,
			},
			{
				id: 'value',
				label: __( 'Value' ),
				enableGlobalSearch: true,
				filterBy: false,
			},
		],
		[]
	);
	const { data: shown, paginationInfo } = useMemo(
		() => filterSortAndPaginate( facts, view, fields ),
		[ facts, view, fields ]
	);

	/** Shows another fact, without asking about changes. */
	const show = ( key: string ) =>
		setOpen( ( { form } ) => ( { key, form: form + 1 } ) );

	const select = ( key: string ): boolean => {
		if ( key !== open.key ) {
			if ( ! canLeave() ) {
				return false;
			}
			show( key );
		}
		replaceAddress( getUrl( key ) );
		setIsOpen( true );
		return true;
	};

	const save = ( values: FactValues ) => {
		const isNew = open.key === NEW_KEY;
		const fact = { ...values, key: open.key };
		return new Promise< Errors | undefined >( ( resolve ) =>
			admin.change(
				async () => {
					if ( isNew ) {
						setAddedKey( undefined );
					}
					showChange(
						isNew
							? { insert: [ { row: fact, index: 0 } ] }
							: {
									update: ( row ) =>
										row.key === fact.key ? fact : row,
								}
					);
					try {
						const { key, errors } = await callFunction< {
							key?: string;
							errors?: Errors;
						} >( 'site-facts/save', {
							...fact,
							key: isNew ? '' : fact.key,
						} );
						resolve( errors );
						if ( key && isNew ) {
							setAddedKey( key );
							// Unless someone has opened another one by now.
							setOpen( ( current ) =>
								current.form === open.form
									? { ...current, key }
									: current
							);
							replaceAddress( getUrl( key ) );
						}
						if ( errors ) {
							return undefined;
						}
						return isNew
							? __( 'Fact added.' )
							: __( 'Fact saved.' );
					} catch ( error ) {
						// The message says what is wrong.
						resolve( {} );
						throw error;
					}
				},
				__( 'The fact could not be saved.' ),
				'site-fact'
			)
		);
	};

	const restore = ( fact: Fact ) =>
		admin.change( async () => {
			showChange( { insert: [ { row: fact, index: 0 } ] } );
			await callFunction( 'site-facts/save', fact );
		}, __( 'The fact could not be restored.' ) );

	const remove = ( fact: Fact ) => {
		if ( fact.key === open.key ) {
			const index = facts.indexOf( fact );
			show(
				( facts[ index + 1 ] ?? facts[ index - 1 ] )?.key ?? NEW_KEY
			);
			setIsOpen( false );
			replaceAddress( 'options-general.php?page=site-facts' );
		}
		admin.change( async () => {
			showChange( {
				update: ( row ) => ( row.key === fact.key ? null : row ),
			} );
			await callFunction( 'site-facts/delete', fact.key );
			return {
				content: sprintf(
					/* translators: %s: Name of a site fact, such as "Phone number". */
					__( '“%s” deleted.' ),
					fact.label
				),
				actions: [
					{
						label: __( 'Undo' ),
						onClick: () => restore( fact ),
					},
				],
			};
		}, __( 'The fact could not be deleted.' ) );
	};

	const askToDelete = async ( fact: Fact ) => {
		const uses = await getUses( 'site_fact', fact.key ).catch( () => null );
		if ( uses?.state === 'none' ) {
			remove( fact );
		} else {
			setQuestion( { fact, uses } );
		}
	};

	const actions: Action< Fact >[] = [
		{
			id: 'delete',
			label: __( 'Delete' ),
			isEligible: ( { key } ) => key !== NEW_KEY,
			callback: ( [ fact ] ) => void askToDelete( fact ),
		},
	];

	const split = useListAndDetail( {
		isDetailOpen: isOpen,
		isLoading: false,
		getUrl: ( index ) => getUrl( shown[ index ].key ),
		onIntent: () => {},
		onMove: ( index ) => select( shown[ index ].key ),
		onEnter: ( index ) => select( shown[ index ].key ),
	} );

	// A new one is still under its first key when the server has just answered.
	const opened =
		facts.find( ( { key } ) => key === open.key ) ??
		facts.find( ( { key } ) => key === NEW_KEY );

	return (
		<AdminScreen
			admin={ admin }
			width="list"
			count={
				facts.length
					? getItemCount( shown.length, facts.length, getWords() )
					: undefined
			}
			actions={ [
				{
					id: 'add',
					label: __( 'Add fact' ),
					isPrimary: true,
					variant: 'primary',
					hasPlus: true,
					onClick: () => {
						if ( select( NEW_KEY ) ) {
							setView( { ...view, search: '', page: 1 } );
							split.focusDetail();
						}
					},
				},
			] }
			panels={
				<FactPanel
					key={ open.form }
					fact={ opened }
					isSaved={ open.key !== NEW_KEY }
					onSave={ save }
					onDelete={ () => opened && void askToDelete( opened ) }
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
					actions={ actions }
					paginationInfo={ paginationInfo }
					defaultLayouts={ { list: {} } }
					getItemId={ getKey }
					selection={ [ open.key ] }
					onChangeSelection={ ( [ key ] ) => key && select( key ) }
					searchLabel={ __( 'Search facts' ) }
					itemWords={ getWords() }
					emptyTitle={
						facts.length ? undefined : __( 'No facts yet' )
					}
					emptyText={ __(
						'Save a phone number, a price or an address once, and use it in any text. When you change it here, all of them change.'
					) }
				/>
			</div>
			{ question && (
				<ConfirmDialog
					title={ getDeleteQuestion( [ question.fact.label ] ) }
					label={ __( 'Delete' ) }
					text={ getConsequence( question.fact, question.uses ) }
					isDestructive
					onConfirm={ () => remove( question.fact ) }
					onClose={ () => setQuestion( null ) }
				/>
			) }
		</AdminScreen>
	);
}
