import { ChangeProgress } from '@wordpress/admin-ui';
import { Button as WCButton } from '@wordpress/components';
import { useEvent } from '@wordpress/compose';
import {
	RecordForm,
	useRecordForm,
	type Field,
	type Form,
} from '@wordpress/dataviews';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	AdminPanel,
	AdminScreen,
	callFunction,
	replaceAddress,
	RequestError,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Empty } from '@wordpress/routes-admin-app/empty';
import { getItemCount, type ItemWords } from '@wordpress/routes-admin-app/list';
import { Stack, Text } from '@wordpress/ui';
import type { ReactNode } from 'react';
import { getPlaceWords, PlacesList } from './places-list';
import { getChoice, getRows, type Row } from './rows';
import type { Change, ChangeValueData, Found, Other } from './types';

interface Values {
	find: string;
	replace: string;
}

/** How long to wait after the last key before the server is asked how the new value looks. */
const PREVIEW_DELAY = 300;

const FORM: Form = {
	layout: { type: 'regular' },
	fields: [ 'find', 'replace' ],
};

const getFields = (): Field< Values >[] => [
	{
		id: 'find',
		label: __( 'Value now' ),
		type: 'text',
		description: __(
			'With its currency, unit or area code, such as “240 €”.'
		),
		isValid: { required: true },
	},
	{ id: 'replace', label: __( 'New value' ), type: 'text' },
];

const getUrl = ( args: { find?: string; change?: string } ) =>
	`admin.php?page=change-value${ Object.entries( args )
		.map(
			( [ key, value ] ) => `&${ key }=${ encodeURIComponent( value ) }`
		)
		.join( '' ) }`;

const getWords = (): ItemWords => [
	/* translators: %s: Number of items. */
	__( '%s item' ),
	/* translators: %s: Number of items. */
	__( '%s items' ),
];
const countItems = ( count: number ) =>
	getItemCount( count, count, getWords() );
const countPlaces = ( count: number ) =>
	getItemCount( count, count, getPlaceWords() );

const describeCount = ( places: number, items: number ) =>
	sprintf(
		/* translators: 1: Number of places, such as "19 places". 2: Number of posts, pages, patterns and so on, such as "14 items". */
		__( '%1$s in %2$s.' ),
		countPlaces( places ),
		countItems( items )
	);

/**
 * Says what a change did.
 *
 * @param change  The change.
 * @param find    The old value.
 * @param replace The new value.
 */
function describeChange( change: Change, find: string, replace: string ) {
	if ( change.placeCount === undefined ) {
		return [
			change.title,
			sprintf(
				/* translators: %s: Number of items, such as "10 items". */
				__( '%s changed.' ),
				countItems( change.itemCount )
			),
		]
			.filter( Boolean )
			.join( '. ' );
	}
	return sprintf(
		/* translators: 1: Old value. 2: New value. 3: Such as "14 places in 11 items.". */
		__( '“%1$s” is “%2$s” now: %3$s' ),
		find,
		replace,
		describeCount( change.placeCount, change.itemCount )
	);
}

const getErrorText = ( error: unknown ) =>
	error instanceof RequestError && error.message
		? error.message
		: __( 'Something went wrong. Reload the page and try again.' );

/**
 * What stayed as it is, with the reasons.
 *
 * @param props
 * @param props.others   The items.
 * @param props.count    How many there are.
 * @param props.children The next step.
 */
function Others( {
	others,
	count,
	children,
}: {
	others: Other[];
	count: number;
	children?: ReactNode;
} ) {
	if ( ! others.length ) {
		return null;
	}
	return (
		<Stack direction="column" gap="sm">
			<Text variant="heading-md" render={ <h3 /> }>
				{ __( 'These stayed as they are' ) }
			</Text>
			<ul className="admin-app__value-others">
				{ others.map( ( { type, id, title, reason } ) => (
					<li key={ `${ type } ${ id }` }>
						<strong>{ title || __( '(no title)' ) }</strong>
						{ reason }
					</li>
				) ) }
				{ count > others.length && (
					<li>
						{ sprintf(
							/* translators: %s: Number of items. */
							__( 'And %s more.' ),
							( count - others.length ).toLocaleString()
						) }
					</li>
				) }
			</ul>
			{ children && <div>{ children }</div> }
		</Stack>
	);
}

/**
 * Finds a value, such as a price, in all texts of the site, shows each place, and changes the chosen ones.
 *
 * @param props
 * @param props.screen What `wp_admin_app_get_change_value_screen()` returned.
 */
export function ChangeValueScreen( { screen }: { screen: ChangeValueData } ) {
	const admin = useAdminScreen( screen );
	const [ values, setValues ] = useState< Values >( {
		find: screen.find,
		replace: '',
	} );
	const [ found, setFound ] = useState< ( Found & { find: string } ) | null >(
		null
	);
	const [ chosen, setChosen ] = useState< ReadonlySet< string > >(
		new Set()
	);
	const [ forms, setForms ] = useState< Record< string, string > >( {} );
	const [ errors, setErrors ] = useState< Partial< Values > >();
	/** What runs, as a text. Empty when nothing does. */
	const [ busy, setBusy ] = useState( '' );
	/** How far a change of many items is. */
	const [ progress, setProgress ] = useState< {
		done: number;
		total: number;
	} | null >( null );
	const [ change, setChange ] = useState< Change | null >( () =>
		screen.change
			? {
					id: screen.change.id,
					title: screen.change.title,
					itemCount: screen.change.count,
					isUndone: screen.change.isUndone,
					others: [],
					otherCount: 0,
				}
			: null
	);
	// Without room for both, the form is first, and then the list with what it has found.
	const [ isFormOpen, setIsFormOpen ] = useState( true );

	const rows = useMemo( () => ( found ? getRows( found ) : [] ), [ found ] );
	const itemsOf = ( list: Row[] ) =>
		new Set( list.map( ( { item } ) => `${ item.type } ${ item.id }` ) )
			.size;
	const places = rows.filter( ( { place } ) => place );
	const toCheck = rows.filter( ( { group } ) => group === 'check' ).length;
	const find = values.find.trim();
	const replace = values.replace.trim();
	const isFound = !! found && found.find === find;

	const fields = useMemo( getFields, [] );
	const { formProps, validate } = useRecordForm( {
		data: values,
		fields,
		form: FORM,
		onChange: ( edits ) =>
			setValues( ( current ) => ( { ...current, ...edits } ) ),
		errors: errors as Record< string, string > | undefined,
	} );

	/** The value in the address. */
	const lastFindRef = useRef( '' );

	const look = useEvent( async ( value: string ) => {
		setBusy( __( 'Looking…' ) );
		setErrors( undefined );
		setChange( null );
		setFound( null );
		setForms( {} );
		try {
			let run = '';
			let answer;
			do {
				answer = await callFunction<
					Found & { run?: string; done?: number }
				>( 'change-value/find', value, run );
				run = answer.run ?? '';
				if ( run && answer.done ) {
					setBusy(
						sprintf(
							/* translators: %s: Number of posts and pages. */
							__( 'Looking… %s so far' ),
							answer.done.toLocaleString()
						)
					);
				}
			} while ( run );
			setFound( { ...answer, find: value } );
			setChosen(
				new Set(
					getRows( answer )
						.filter( ( { group } ) => group === 'ready' )
						.map( ( { id } ) => id )
				)
			);
			setIsFormOpen( false );
			lastFindRef.current = value;
			replaceAddress( getUrl( { find: value } ) );
		} catch ( error ) {
			setErrors( { find: getErrorText( error ) } );
			setIsFormOpen( true );
		} finally {
			setBusy( '' );
		}
	} );
	const reset = useEvent( () => {
		setChange( null );
		setFound( null );
		setValues( { find: '', replace: '' } );
		setErrors( undefined );
		setIsFormOpen( true );
	} );
	// Someone who comes with a value, for example from the editor or the command palette, sees its places. The data of the
	// screen also comes after a change, and then it has the same value as before.
	useEffect( () => {
		const last = lastFindRef.current;
		lastFindRef.current = screen.change ? '' : screen.find;
		if ( screen.change || screen.find === last ) {
			return;
		}
		if ( screen.find ) {
			setValues( { find: screen.find, replace: '' } );
			void look( screen.find );
		} else {
			reset();
		}
	}, [ screen, look, reset ] );

	// The next step after a search. Without room for the form, it is the list.
	const { formRef } = formProps;
	useEffect( () => {
		const input = found
			? formRef.current?.querySelectorAll( 'input' )[ 1 ]
			: undefined;
		if ( input?.getClientRects().length ) {
			input.focus();
		}
	}, [ found, formRef ] );

	// The server knows how each place writes it, such as "€240" and "240,00 €".
	const check = isFound ? found.check : undefined;
	useEffect( () => {
		if ( change ) {
			// The list shows what it has changed.
			return undefined;
		}
		if ( ! check || ! replace ) {
			setForms( {} );
			return undefined;
		}
		let isOld = false;
		const timer = window.setTimeout( async () => {
			try {
				const answer = await callFunction< {
					forms?: Record< string, string >;
				} >(
					'change-value/preview',
					check,
					replace,
					rows
						.filter( ( { group } ) => group === 'check' )
						.map( ( { id } ) => id )
				);
				if ( ! isOld ) {
					setForms( answer.forms ?? {} );
				}
			} catch {
				// It is only a preview. The button says what is wrong.
			}
		}, PREVIEW_DELAY );
		return () => {
			isOld = true;
			window.clearTimeout( timer );
		};
	}, [ check, replace, rows, change ] );

	const save = () =>
		admin.changeInBackground( async () => {
			setBusy( __( 'Changing…' ) );
			setErrors( undefined );
			try {
				type Answer = {
					run?: string;
					done?: number;
					total?: number;
					change: string;
					count: number;
					itemCount: number;
					others: Other[];
					otherCount: number;
				};
				let answer = await callFunction< Answer >(
					'change-value/change',
					{ check, replace, ...getChoice( rows, chosen ) }
				);
				while ( answer.run ) {
					if ( answer.total ) {
						setProgress( {
							done: answer.done ?? 0,
							total: answer.total,
						} );
					}
					answer = await callFunction< Answer >(
						'change-value/change',
						{ run: answer.run }
					);
				}
				setChange( {
					id: answer.change,
					placeCount: answer.count,
					itemCount: answer.itemCount,
					isUndone: false,
					others: answer.others,
					otherCount: answer.otherCount,
				} );
				replaceAddress( getUrl( { change: answer.change } ) );
				return {
					content: describeCount( answer.count, answer.itemCount ),
					isVisible: true,
				};
			} catch ( error ) {
				// It is most often about the new value, and it says why.
				setErrors( { replace: getErrorText( error ) } );
				setIsFormOpen( true );
				return undefined;
			} finally {
				setProgress( null );
				setBusy( '' );
			}
		} );

	const undo = () =>
		admin.changeInBackground( async () => {
			if ( ! change ) {
				return undefined;
			}
			setBusy( __( 'Taking it back…' ) );
			try {
				const others: Other[] = [];
				let isDone = false;
				while ( ! isDone ) {
					const answer = await callFunction< {
						isDone: boolean;
						others: Other[];
					} >( 'change-value/undo', change.id );
					others.push( ...answer.others );
					isDone = answer.isDone;
				}
				setChange( {
					...change,
					isUndone: true,
					others,
					otherCount: others.length,
				} );
				return {
					content: __( 'Everything is as it was before.' ),
					isVisible: true,
				};
			} finally {
				setBusy( '' );
			}
		} );

	const submit = () => {
		if ( busy || change ) {
			return;
		}
		if ( ! isFound ) {
			if ( validate() ) {
				void look( find );
			}
		} else if ( ! replace ) {
			setErrors( { replace: __( 'Enter the new value.' ) } );
			setIsFormOpen( true );
		} else if ( replace === find ) {
			setErrors( {
				replace: __( 'This is the value that it has now.' ),
			} );
			setIsFormOpen( true );
		} else if ( chosen.size ) {
			void save();
		}
	};
	const startAgain = () => {
		reset();
		lastFindRef.current = '';
		replaceAddress( getUrl( {} ) );
	};

	const canChange = !! replace && replace !== find && chosen.size > 0;
	const changeLabel = sprintf(
		/* translators: %s: Number of places, such as "14 places". */
		__( 'Change %s' ),
		countPlaces( chosen.size )
	);

	let status = '';
	if ( busy ) {
		status = busy;
	} else if ( isFound ) {
		status = describeCount( places.length, itemsOf( places ) );
	}

	return (
		<AdminScreen
			admin={ admin }
			count={
				found
					? getItemCount( rows.length, rows.length, getPlaceWords() )
					: undefined
			}
			actions={ [
				{
					id: 'form',
					label: change ? __( 'Result' ) : __( 'New value' ),
					isPrimary: true,
					opensPanel: true,
					hasPlus: false,
					onClick: () => setIsFormOpen( true ),
				},
			] }
			panels={
				<AdminPanel
					title={ change ? __( 'Result' ) : __( 'Value' ) }
					width="details"
					hasPadding
					isOpen={ isFormOpen }
					onClose={ () => setIsFormOpen( false ) }
					footer={
						change ? (
							<>
								{ ! change.isUndone && (
									<WCButton
										__next40pxDefaultSize
										accessibleWhenDisabled
										disabled={ !! busy }
										variant="secondary"
										isBusy={ !! busy }
										onClick={ undo }
									>
										{ __( 'Take it all back' ) }
									</WCButton>
								) }
								<WCButton
									__next40pxDefaultSize
									accessibleWhenDisabled
									disabled={ !! busy }
									variant="tertiary"
									onClick={ startAgain }
								>
									{ __( 'Change another value' ) }
								</WCButton>
							</>
						) : (
							<WCButton
								__next40pxDefaultSize
								accessibleWhenDisabled
								variant="primary"
								disabled={
									!! busy || ( isFound && ! canChange )
								}
								isBusy={ !! busy }
								onClick={ submit }
							>
								{ isFound ? changeLabel : __( 'Find' ) }
							</WCButton>
						)
					}
				>
					{ change ? (
						<Stack direction="column" gap="2xl">
							<Text variant="body-md" render={ <p /> }>
								{ change.isUndone
									? __( 'Everything is as it was before.' )
									: describeChange( change, find, replace ) }
							</Text>
							<Others
								others={ change.others }
								count={ change.otherCount }
							>
								{ /* Such as a page that was still open in the editor. */ }
								{ found && ! change.isUndone && (
									<WCButton
										accessibleWhenDisabled
										disabled={ !! busy }
										size="compact"
										variant="secondary"
										onClick={ () => look( found.find ) }
									>
										{ __( 'Look again' ) }
									</WCButton>
								) }
							</Others>
						</Stack>
					) : (
						<Stack direction="column" gap="lg">
							<RecordForm
								{ ...formProps }
								label={ __( 'Value' ) }
								onSubmit={ submit }
							/>
							<div
								className="admin-app__value-hints"
								role="status"
							>
								{ progress ? (
									<ChangeProgress
										label={ busy }
										done={ progress.done }
										total={ progress.total }
									/>
								) : (
									status && <p>{ status }</p>
								) }
								{ isFound && ! busy && toCheck > 0 && (
									<p>
										{ sprintf(
											/* translators: %s: Number of places, such as "5 places". */
											__(
												'%s need a look first, so they are not chosen.'
											),
											countPlaces( toCheck )
										) }
									</p>
								) }
								{ isFound && chosen.size > 0 && (
									<p>
										{ __(
											'Visitors see a change at once. You can take it all back.'
										) }
									</p>
								) }
							</div>
							<div className="admin-app__value-hints">
								<p>
									{ __(
										'Not found: text in images and files, and an amount in other words, such as “two times 120 €”.'
									) }
								</p>
							</div>
						</Stack>
					) }
				</AdminPanel>
			}
		>
			{ found && rows.length > 0 ? (
				<PlacesList
					key={ found.check }
					rows={ rows }
					chosen={ chosen }
					forms={ forms }
					changed={ change && ! change.isUndone ? change : null }
					isLocked={ !! busy || !! change }
					onChoose={ setChosen }
				/>
			) : (
				<div className="admin-app__blank">
					<Empty
						{ ...getEmpty( {
							busy,
							find: found?.find,
							isChange: !! change,
						} ) }
					/>
				</div>
			) }
		</AdminScreen>
	);
}

/**
 * Returns what to say while there is no list.
 *
 * @param state
 * @param state.busy     What runs.
 * @param state.find     The value that is nowhere.
 * @param state.isChange Whether a change from before is open.
 */
function getEmpty( {
	busy,
	find,
	isChange,
}: {
	busy: string;
	find?: string;
	isChange: boolean;
} ) {
	if ( busy ) {
		return { title: busy };
	}
	if ( isChange ) {
		return {
			title: __( 'This change is done' ),
			text: __( 'You can still take it back.' ),
		};
	}
	if ( find ) {
		return {
			title: sprintf(
				/* translators: %s: A value, such as "240 €". */
				__( '“%s” is in no text that you can edit' ),
				find
			),
			text: __(
				'It can be in an image, or somebody wrote it in other words.'
			),
		};
	}
	return {
		title: __( 'Change a price, a phone number or a name in all texts' ),
		text: __(
			'You see every sentence that has it before anything changes.'
		),
	};
}
