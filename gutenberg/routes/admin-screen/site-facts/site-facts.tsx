'use client';

import {
	Button as WCButton,
	Dropdown,
	Modal,
	SearchControl,
} from '@wordpress/components';
import {
	useCallback,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { info, pencil, plus, trash } from '@wordpress/icons';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { EmptyState, Link, Stack, Text } from '@wordpress/ui';
// eslint-disable-next-line @typescript-eslint/no-restricted-imports -- `@wordpress/element` does not have it yet.
import { useOptimistic } from 'react';
import { formatBitDate } from '../../../packages/editor/src/components/bits/date';
import { FactForm, getTypes } from './fact-form';
import { FactPlaces } from './fact-places';
import type {
	Fact,
	FactPlace,
	FactValues,
	ServerFunctions,
	SiteFactsData,
} from './types';
/* eslint-disable-next-line @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import './style.css';

/** With more facts than this, there is a search field. */
const SEARCH_FROM = 10;

/** The key of a new fact, until the server has made one. */
const NEW_KEY = ' new';

/** What is in the form: a new fact, or the one with this key. */
interface Editing {
	key: string | null;
	/** What the server refused. */
	values?: FactValues;
	errors?: Record< string, string >;
}

/**
 * The text next to the title.
 *
 * @param shown How many facts the search finds.
 * @param all   How many there are.
 */
const getCount = ( shown: number, all: number ) =>
	shown === all
		? sprintf(
				/* translators: %s: Number of facts. */
				_n( '%s fact', '%s facts', all ),
				all.toLocaleString()
			)
		: sprintf(
				/* translators: 1: Number of facts that a search found. 2: Number of all facts. */
				_n(
					'Showing %1$s of %2$s fact',
					'Showing %1$s of %2$s facts',
					all
				),
				shown.toLocaleString(),
				all.toLocaleString()
			);

const getUsage = ( places: number ) =>
	sprintf(
		/* translators: %s: Number of places. */
		_n( '%s place', '%s places', places ),
		places.toLocaleString()
	);

function FactValue( { fact: { type, value } }: { fact: Fact } ) {
	if ( type === 'url' && value ) {
		return (
			<Link href={ value } openInNewTab>
				{ value }
			</Link>
		);
	}
	return type === 'date' ? formatBitDate( value ) || value : value;
}

/**
 * The Site Facts screen. The server renders it with all facts, and this continues
 * in the browser.
 *
 * @param props
 * @param props.screen          The data of the screen.
 * @param props.serverFunctions The functions from `actions.ts`.
 */
export function SiteFacts( {
	screen,
	serverFunctions: { saveFact, removeFact, getFactPlaces },
}: {
	screen: SiteFactsData;
	serverFunctions: ServerFunctions;
} ) {
	const admin = useAdminScreen( screen );
	const { nonce } = screen;
	const getPlaces = useCallback(
		( key: string ) => getFactPlaces( nonce, key ),
		[ getFactPlaces, nonce ]
	);

	// With the changes that the server has not answered yet. They go away again when it
	// refuses them.
	const [ facts, updateFacts ] = useOptimistic(
		screen.facts,
		( current, update: ( list: Fact[] ) => Fact[] ) => update( current )
	);
	const [ editing, setEditing ] = useState< Editing | null >( () =>
		facts.some(
			( { key, isReadOnly } ) => key === screen.openKey && ! isReadOnly
		)
			? { key: screen.openKey }
			: null
	);
	const [ removing, setRemoving ] = useState< Fact | null >( null );
	const [ search, setSearch ] = useState( '' );
	const containerRef = useRef< HTMLDivElement >( null );

	// The button that someone used goes away with its row, and the keyboard would
	// start at the top of the page again.
	const [ focusOn, setFocusOn ] = useState< string | null >( null );
	useLayoutEffect( () => {
		const container = containerRef.current;
		if ( focusOn === null || ! container ) {
			return;
		}
		const buttons = Array.from(
			container.querySelectorAll< HTMLElement >( '[data-edit]' )
		);
		const button = focusOn
			? buttons.find( ( { dataset } ) => dataset.edit === focusOn )
			: ( buttons[ 0 ] ?? container );
		// A fact that comes from the server may not be there yet.
		if ( button ) {
			button.focus();
			setFocusOn( null );
		}
	}, [ focusOn, facts ] );

	const save = ( values: FactValues, fact?: Fact ) => {
		const { label, type, value } = values;
		const key = fact?.key ?? NEW_KEY;
		setEditing( null );
		setFocusOn( key );
		// What someone typed comes back when it was not saved, unless there is something
		// else in the form by then.
		const reopen = ( errors: Record< string, string > ) => {
			setFocusOn( null );
			setEditing(
				( current ) =>
					current ?? { key: fact?.key ?? null, values, errors }
			);
		};

		admin.change( async () => {
			updateFacts( ( list ) =>
				fact
					? list.map( ( item ) =>
							item.key === key ? { ...item, ...values } : item
						)
					: [
							{ key, places: 0, isReadOnly: false, ...values },
							...list,
						]
			);
			try {
				const {
					key: savedKey,
					error,
					field,
				} = await saveFact( nonce, {
					key: fact?.key ?? '',
					label,
					type,
					value,
				} );
				if ( error ) {
					reopen( field ? { [ field ]: error } : {} );
				} else if ( ! fact ) {
					setFocusOn( savedKey );
				}
				// A message for a field shows next to it.
				return field ? undefined : ( error ?? undefined );
			} catch ( error ) {
				reopen( {} );
				throw error;
			}
		}, __( 'The fact could not be saved. Reload the page and try again.' ) );
	};

	const restore = ( fact: Fact, position: number ) =>
		admin.change(
			async () => {
				updateFacts( ( list ) => list.toSpliced( position, 0, fact ) );
				setFocusOn( fact.key );
				const { key, label, type, value } = fact;
				const { error } = await saveFact(
					nonce,
					{ key, label, type, value },
					position
				);
				return error ?? undefined;
			},
			sprintf(
				/* translators: %s: Name of a fact, such as "Phone number". */
				__(
					'“%s” could not be restored. Reload the page and try again.'
				),
				fact.label
			)
		);

	const remove = ( fact: Fact ) => {
		const position = facts.indexOf( fact );
		setRemoving( null );
		setFocusOn(
			( facts[ position + 1 ] ?? facts[ position - 1 ] )?.key ?? ''
		);
		admin.change(
			async () => {
				updateFacts( ( list ) =>
					list.filter( ( { key } ) => key !== fact.key )
				);
				await removeFact( nonce, fact.key );
				admin.showMessage( {
					content: sprintf(
						/* translators: %s: Name of a fact, such as "Phone number". */
						__( '“%s” removed.' ),
						fact.label
					),
					actions: [
						{
							label: __( 'Undo' ),
							onClick: () => restore( fact, position ),
						},
					],
				} );
			},
			sprintf(
				/* translators: %s: Name of a fact, such as "Phone number". */
				__(
					'“%s” could not be removed. Reload the page and try again.'
				),
				fact.label
			)
		);
	};

	const types = Object.fromEntries(
		getTypes().map( ( { value, label } ) => [ value, label ] )
	);
	const shownFacts = search
		? facts.filter( ( { label, value } ) =>
				`${ label } ${ value }`
					.toLowerCase()
					.includes( search.trim().toLowerCase() )
			)
		: facts;
	const isEmpty = facts.length === 0 && ! editing;
	const add = () => {
		setSearch( '' );
		setEditing( { key: null } );
	};

	return (
		<AdminScreen
			admin={ admin }
			count={
				facts.length
					? getCount( shownFacts.length, facts.length )
					: undefined
			}
			actions={
				isEmpty
					? []
					: [
							{
								id: 'add',
								label: __( 'Add fact' ),
								isPrimary: true,
								variant: 'primary' as const,
								hasPlus: true,
								onClick: add,
							},
						]
			}
		>
			<div
				ref={ containerRef }
				className="admin-app__site-facts"
				// For the keyboard, when there is nothing else to focus.
				tabIndex={ -1 }
			>
				{ isEmpty ? (
					<EmptyState.Root className="admin-app__site-facts-empty">
						<EmptyState.Icon icon={ info } />
						<EmptyState.Title>
							{ __( 'No facts yet' ) }
						</EmptyState.Title>
						<EmptyState.Description>
							{ __(
								'Save a phone number, a price or a date once, use it in any text, and change it everywhere from here.'
							) }
						</EmptyState.Description>
						<EmptyState.Actions>
							<WCButton
								variant="primary"
								size="compact"
								icon={ plus }
								onClick={ add }
							>
								{ __( 'Add fact' ) }
							</WCButton>
						</EmptyState.Actions>
					</EmptyState.Root>
				) : (
					<>
						{ facts.length > SEARCH_FROM && (
							<div className="admin-app__site-facts-search">
								<SearchControl
									label={ __( 'Search facts' ) }
									placeholder={ __( 'Search facts' ) }
									value={ search }
									onChange={ setSearch }
									size="compact"
								/>
							</div>
						) }
						{ ( shownFacts.length > 0 ||
							editing?.key === null ) && (
							<table>
								<colgroup>
									<col className="admin-app__site-fact-name-column" />
									<col />
									<col className="admin-app__site-fact-type-column" />
									<col className="admin-app__site-fact-usage-column" />
									<col className="admin-app__site-fact-actions-column" />
								</colgroup>
								<thead>
									<tr>
										<th scope="col">{ __( 'Name' ) }</th>
										<th scope="col">{ __( 'Value' ) }</th>
										<th scope="col">{ __( 'Type' ) }</th>
										<th scope="col">{ __( 'Used in' ) }</th>
										<td></td>
									</tr>
								</thead>
								<tbody>
									{ editing?.key === null && (
										<tr className="admin-app__site-fact-editing">
											<td colSpan={ 5 }>
												<FactForm
													fact={ editing.values }
													errors={ editing.errors }
													onSave={ ( values ) =>
														save( values )
													}
													onCancel={ () => {
														setEditing( null );
														setFocusOn( '' );
													} }
												/>
											</td>
										</tr>
									) }
									{ shownFacts.map( ( fact ) =>
										editing?.key === fact.key ? (
											<tr
												key={ fact.key }
												className="admin-app__site-fact-editing"
											>
												<td colSpan={ 5 }>
													<FactForm
														fact={
															editing.values ??
															fact
														}
														errors={
															editing.errors
														}
														onSave={ ( values ) =>
															save( values, fact )
														}
														onCancel={ () => {
															setEditing( null );
															setFocusOn(
																fact.key
															);
														} }
													/>
												</td>
											</tr>
										) : (
											<FactRow
												key={ fact.key }
												fact={ fact }
												typeLabel={ types[ fact.type ] }
												getPlaces={ getPlaces }
												onEdit={ () =>
													setEditing( {
														key: fact.key,
													} )
												}
												onRemove={ () =>
													fact.places
														? setRemoving( fact )
														: remove( fact )
												}
											/>
										)
									) }
								</tbody>
							</table>
						) }
						{ shownFacts.length === 0 && search && (
							<Text
								render={ <p /> }
								className="admin-app__site-fact-quiet"
							>
								{ __( 'No facts found.' ) }
							</Text>
						) }
					</>
				) }
			</div>
			{ removing && (
				<Modal
					title={ sprintf(
						/* translators: %s: Name of a fact, such as "Phone number". */
						__( 'Remove “%s”?' ),
						removing.label
					) }
					size="medium"
					onRequestClose={ () => setRemoving( null ) }
				>
					<Stack direction="column" gap="lg">
						<Text>
							{ sprintf(
								/* translators: %s: Number of places. */
								_n(
									'The text stays as it is now in %s place, but nobody can change it from here anymore.',
									'The text stays as it is now in %s places, but nobody can change it from here anymore.',
									removing.places
								),
								removing.places.toLocaleString()
							) }
						</Text>
						<FactPlaces
							factKey={ removing.key }
							getPlaces={ getPlaces }
						/>
						<Stack direction="row" justify="end" gap="sm">
							<WCButton
								__next40pxDefaultSize
								variant="tertiary"
								onClick={ () => setRemoving( null ) }
							>
								{ __( 'Cancel' ) }
							</WCButton>
							<WCButton
								__next40pxDefaultSize
								variant="primary"
								isDestructive
								onClick={ () => remove( removing ) }
							>
								{ __( 'Remove' ) }
							</WCButton>
						</Stack>
					</Stack>
				</Modal>
			) }
		</AdminScreen>
	);
}

function FactRow( {
	fact,
	typeLabel,
	getPlaces,
	onEdit,
	onRemove,
}: {
	fact: Fact;
	typeLabel: string;
	getPlaces: ( key: string ) => Promise< FactPlace[] >;
	onEdit: () => void;
	onRemove: () => void;
} ) {
	return (
		<tr>
			<th scope="row">{ fact.label }</th>
			<td>
				<div className="admin-app__site-fact-value" dir="auto">
					<FactValue fact={ fact } />
				</div>
			</td>
			<td className="admin-app__site-fact-type admin-app__site-fact-quiet">
				{ typeLabel }
			</td>
			<td className="admin-app__site-fact-usage">
				{ fact.places ? (
					<Dropdown
						popoverProps={ { placement: 'bottom-start' } }
						// The links are not there yet, and Escape has to close it.
						focusOnMount
						contentClassName="admin-app__site-fact-popover"
						renderToggle={ ( { isOpen, onToggle } ) => (
							<WCButton
								variant="link"
								aria-expanded={ isOpen }
								onClick={ onToggle }
							>
								{ getUsage( fact.places ) }
							</WCButton>
						) }
						renderContent={ () => (
							<FactPlaces
								factKey={ fact.key }
								getPlaces={ getPlaces }
							/>
						) }
					/>
				) : (
					<span className="admin-app__site-fact-quiet">
						{ __( 'Not used' ) }
					</span>
				) }
			</td>
			<td className="admin-app__site-fact-actions">
				{ fact.isReadOnly ? (
					<span className="admin-app__site-fact-quiet">
						{ __( 'From a plugin' ) }
					</span>
				) : (
					<>
						<WCButton
							icon={ pencil }
							size="compact"
							data-edit={ fact.key }
							label={ sprintf(
								/* translators: %s: Name of a fact, such as "Phone number". */
								__( 'Edit “%s”' ),
								fact.label
							) }
							// It has its key when the server has saved it.
							disabled={ fact.key === NEW_KEY }
							accessibleWhenDisabled
							onClick={ onEdit }
						/>
						<WCButton
							icon={ trash }
							size="compact"
							label={ sprintf(
								/* translators: %s: Name of a fact, such as "Phone number". */
								__( 'Remove “%s”' ),
								fact.label
							) }
							disabled={ fact.key === NEW_KEY }
							accessibleWhenDisabled
							onClick={ onRemove }
						/>
					</>
				) }
			</td>
		</tr>
	);
}
