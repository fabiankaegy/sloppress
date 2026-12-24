'use client';

import { Modal, Button as WCButton } from '@wordpress/components';
import type { Action } from '@wordpress/dataviews';
import {
	createContext,
	useContext,
	useEffect,
	useMemo,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { download, trash } from '@wordpress/icons';
import {
	invalidateScreens,
	RequestError,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import {
	CheckboxControl,
	EmptyState,
	InputControl,
	Notice,
	Text,
} from '@wordpress/ui';
import type { ReactNode } from 'react';
import { ActionDialog } from '../action-dialog';
import { runListAction, useListActions } from '../list-actions';
import { getFields, ListContent, useChangedList } from '../list-screen';
import type { Row } from '../types';
import { runTask, type Outcome, type Task } from './request-data';
import type { PrivacyRequests, ToolProps } from './types';
/* eslint-disable-next-line @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import './style.css';

const PROGRESS: Record< Task, ( percent: number ) => string > = {
	download: ( percent ) =>
		/* translators: %d: Number from 0 to 100. */
		sprintf( __( 'Downloading data… %d%%' ), percent ),
	email: ( percent ) =>
		/* translators: %d: Number from 0 to 100. */
		sprintf( __( 'Sending email… %d%%' ), percent ),
	erase: ( percent ) =>
		/* translators: %d: Number from 0 to 100. */
		sprintf( __( 'Erasing data… %d%%' ), percent ),
};

/** What came out of a task, or why it did not work. */
interface Result extends Omit< Outcome, 'intent' | 'url' > {
	id: string;
	person: string;
	intent: Outcome[ 'intent' ] | 'error';
}

/**
 * Exports and erases the data of people. It takes several requests, so the screen has to stay
 * open for it.
 *
 * @param refresh Loads the list again.
 */
function useTasks( refresh: () => void ) {
	const [ running, setRunning ] = useState<
		Record< string, { task: Task; progress: number } >
	>( {} );
	const [ results, setResults ] = useState< Result[] >( [] );
	const removeResult = ( id: string ) =>
		setResults( ( all ) => all.filter( ( result ) => result.id !== id ) );

	const isRunning = Object.keys( running ).length > 0;
	useEffect( () => {
		if ( ! isRunning ) {
			return undefined;
		}
		const onBeforeUnload = ( event: Event ) => event.preventDefault();
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ isRunning ] );

	const [ file, setFile ] = useState< string >();
	useEffect( () => {
		// After the last task, because this looks as if the page goes away.
		if ( file && ! isRunning ) {
			setFile( undefined );
			window.location.assign( file );
		}
	}, [ file, isRunning ] );

	const run = async ( { id, title, request }: Row, task: Task ) => {
		const setProgress = ( progress: number ) =>
			setRunning( ( all ) => ( { ...all, [ id ]: { task, progress } } ) );
		removeResult( id );
		setProgress( 0 );
		let result: Omit< Result, 'id' | 'person' >;
		try {
			const { url, ...outcome } = await runTask(
				id,
				request!,
				task,
				setProgress
			);
			result = outcome;
			setFile( url );
		} catch ( error ) {
			console.error( error );
			result = {
				intent: 'error',
				message:
					task === 'erase'
						? __(
								'An error occurred while attempting to find and erase personal data.'
							)
						: __(
								'An error occurred while attempting to export personal data.'
							),
				details:
					error instanceof RequestError ||
					! ( error instanceof SyntaxError )
						? [ ( error as Error ).message ].filter( Boolean )
						: [],
			};
		}
		setResults( ( all ) => [ { ...result, id, person: title }, ...all ] );
		setRunning( ( { [ id ]: _, ...others } ) => others );
		invalidateScreens();
		if ( task !== 'download' && result.intent !== 'error' ) {
			// The request is complete now.
			refresh();
		}
	};
	return { running, results, run, removeResult };
}

function AddRequest( {
	tool: { isErase, confirmation },
	onSubmit,
	onClose,
}: {
	tool: PrivacyRequests;
	onSubmit: (
		person: string,
		needsConfirmation: boolean
	) => Promise< boolean >;
	onClose: () => void;
} ) {
	const [ person, setPerson ] = useState( '' );
	const [ needsConfirmation, setNeedsConfirmation ] = useState( true );
	return (
		<Modal
			title={
				isErase
					? __( 'Add data erasure request' )
					: __( 'Add data export request' )
			}
			size="medium"
			onRequestClose={ onClose }
		>
			<ActionDialog
				label={ __( 'Send request' ) }
				isDisabled={ ! person.trim() }
				closeModal={ onClose }
				onConfirm={ () => onSubmit( person, needsConfirmation ) }
			>
				<InputControl
					label={ __( 'Username or email address' ) }
					value={ person }
					onValueChange={ setPerson }
				/>
				<CheckboxControl
					label={ confirmation }
					description={ __(
						'The request stays pending until the person confirms it from that email. Without one, it is confirmed at once.'
					) }
					checked={ needsConfirmation }
					onCheckedChange={ setNeedsConfirmation }
				/>
			</ActionDialog>
		</Modal>
	);
}

const NextStepsContext = createContext< ( item: Row ) => ReactNode >( null! );

// Gets what changes from the context, so that the button stays the same element.
function NextSteps( { item }: { item: Row } ) {
	return useContext( NextStepsContext )( item );
}

/**
 * The requests of people for their personal data.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   What is around the list.
 */
export function RequestsScreen( {
	screen,
	tool,
}: ToolProps< PrivacyRequests > ) {
	const admin = useAdminScreen( screen );
	const { submit } = admin;
	const list = screen.list!;
	const [ isAdding, setIsAdding ] = useState( false );
	const changedList = useChangedList( screen, list, submit );
	const { running, results, run, removeResult } = useTasks(
		() => void submit( ( send ) => send( window.location.href ) )
	);

	/**
	 * Sends a form to the classic file.
	 *
	 * @param fields The names and values.
	 */
	const post = ( fields: [ string, string ][] ) =>
		submit( ( send ) =>
			send( window.location.href, {
				method: 'POST',
				body: new URLSearchParams( fields ),
			} )
		);
	const renderNextSteps = ( item: Row ) => {
		const state = running[ item.id ];
		if ( state ) {
			return (
				<span className="admin-app__request-progress">
					{ PROGRESS[ state.task ](
						Math.round( state.progress * 100 )
					) }
				</span>
			);
		}
		const steps: Record< string, [ string, () => void ] > = {
			'request-confirmed': tool.isErase
				? [
						__( 'Erase personal data' ),
						() => void run( item, 'erase' ),
					]
				: [ __( 'Send export link' ), () => void run( item, 'email' ) ],
			'request-failed': [
				__( 'Retry' ),
				() =>
					void post( [
						...list.form!.fields,
						[ `privacy_action_email_retry[${ item.id }]`, '1' ],
					] ),
			],
			'request-completed': [
				__( 'Remove request' ),
				() =>
					void runListAction(
						changedList,
						list.actions.find( ( { id } ) => id === 'delete' )!,
						[ item ]
					),
			],
		};
		const step = steps[ item.request!.status ];
		return step ? (
			<WCButton
				variant={
					item.request!.status === 'request-completed'
						? 'tertiary'
						: 'secondary'
				}
				size="compact"
				onClick={ step[ 1 ] }
			>
				{ step[ 0 ] }
			</WCButton>
		) : (
			<span className="admin-app__request-progress">
				{ __( 'Waiting for confirmation' ) }
			</span>
		);
	};

	const fields = useMemo(
		() =>
			getFields( list ).map( ( field ) =>
				field.id === 'next_steps'
					? { ...field, render: NextSteps }
					: field
			),
		[ list ]
	);

	const ownActions = useMemo( (): Action< Row >[] => {
		if ( ! tool.isErase ) {
			return [
				{
					id: 'download-data',
					label: __( 'Download personal data' ),
					icon: download,
					isEligible: ( { id } ) => ! running[ id ],
					callback: ( [ item ] ) => void run( item, 'download' ),
				},
			];
		}
		return [
			{
				id: 'erase-data',
				label: __( 'Force erase personal data' ),
				icon: trash,
				isEligible: ( { id, request } ) =>
					! running[ id ] && request!.status !== 'request-confirmed',
				hideModalHeader: true,
				modalHeader: __( 'Force erase personal data' ),
				RenderModal: ( { items: [ item ], closeModal } ) => (
					<ActionDialog
						label={ __( 'Force erase personal data' ) }
						isDestructive
						closeModal={ closeModal }
						onConfirm={ async () => void run( item, 'erase' ) }
					>
						<Text>
							{ sprintf(
								/* translators: %s: An email address. */
								__(
									'The personal data of %s will be erased without waiting for their confirmation. This cannot be undone.'
								),
								item.title
							) }
						</Text>
					</ActionDialog>
				),
			},
		];
		// eslint-disable-next-line react-hooks/exhaustive-deps -- `run` only uses functions that stay the same.
	}, [ tool.isErase, running ] );
	const listActions = useListActions( changedList );
	const actions = useMemo(
		() => [ ...ownActions, ...listActions ],
		[ ownActions, listActions ]
	);

	return (
		<NextStepsContext.Provider value={ renderNextSteps }>
			<ListContent
				admin={ admin }
				changedList={ changedList }
				actions={ actions }
				fields={ fields }
				headerActions={ [
					{
						id: 'add',
						label: __( 'Add request' ),
						isPrimary: true,
						variant: 'primary',
						onClick: () => setIsAdding( true ),
					},
				] }
				empty={
					// Not when a search or a view has none.
					list.args.s || list.args[ 'filter-status' ] ? undefined : (
						<EmptyState.Root className="admin-app__requests-empty">
							<EmptyState.Title>
								{ __( 'No requests here' ) }
							</EmptyState.Title>
							<EmptyState.Description>
								{ tool.isErase
									? __(
											'When someone asks you to erase their personal data, add their request and it will show up here.'
										)
									: __(
											'When someone asks for a copy of their personal data, add their request and it will show up here.'
										) }
							</EmptyState.Description>
						</EmptyState.Root>
					)
				}
				before={
					<Notice.List className="admin-app__request-results">
						{ results.map(
							( { id, person, intent, message, details } ) => (
								<Notice.Root key={ id } intent={ intent }>
									<Notice.Title>{ person }</Notice.Title>
									<Notice.Description>
										{ message }
										{ details.map( ( detail, index ) => (
											<span key={ index }>
												<br />
												{ detail }
											</span>
										) ) }
									</Notice.Description>
									<Notice.CloseIconButton
										onClick={ () => removeResult( id ) }
									/>
								</Notice.Root>
							)
						) }
					</Notice.List>
				}
			/>
			{ isAdding && (
				<AddRequest
					tool={ tool }
					onClose={ () => setIsAdding( false ) }
					onSubmit={ ( person, needsConfirmation ) =>
						post( [
							...tool.fields,
							[ 'username_or_email_for_privacy_request', person ],
							...( needsConfirmation
								? [
										[ 'send_confirmation_email', '1' ] as [
											string,
											string,
										],
									]
								: [] ),
						] )
					}
				/>
			) }
		</NextStepsContext.Provider>
	);
}
