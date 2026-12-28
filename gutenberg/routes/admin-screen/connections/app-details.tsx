import { Button as WCButton } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { AdminScreenState } from '@wordpress/routes-admin-app';
import { watchRun } from '@wordpress/runs';
import { Link, Spinner } from '@wordpress/ui';
import { ConfirmDialog } from '../confirm-dialog';
import { RequestQuestion } from '../request/request-question';
import { AccessLines, AccessRows, type OnLimit } from './access';
import { ChangeList } from './changes';
import { answerQuestion } from './functions';
import type { Limits, Person as LimitedPerson } from './limit-types';
import { Person, Section } from './parts';
import type { Apps, Changes, Connection } from './types';
import { Why } from './why';

/**
 * What an app waits for. Only the person whose account it uses has it.
 *
 * @param props
 * @param props.connection The app.
 * @param props.onAnswered Called when an answer counts.
 */
export function Questions( {
	connection: { questions },
	onAnswered,
}: {
	connection: Connection;
	onAnswered: () => void;
} ) {
	const [ answered, setAnswered ] = useState< string[] >( [] );
	const [ working, setWorking ] = useState( 0 );
	const isOpenRef = useRef( true );
	useEffect( () => {
		isOpenRef.current = true;
		return () => void ( isOpenRef.current = false );
	}, [] );
	const waiting = questions.flatMap( ( { id, questions: ofRequest } ) =>
		Object.entries( ofRequest )
			.filter(
				( [ name ] ) => ! answered.includes( `${ id } ${ name }` )
			)
			.map( ( [ name, question ] ) => (
				<div
					key={ `${ id } ${ name }` }
					className="admin-app__connections-waiting"
				>
					<RequestQuestion
						question={ question }
						onAnswer={ async ( answer ) => {
							await answerQuestion( id, name, answer );
							setAnswered( ( current ) => [
								...current,
								`${ id } ${ name }`,
							] );
							// The browser does the work that waited for the answer, or sees when it is done.
							setWorking( ( count ) => count + 1 );
							void watchRun( id )
								.catch( () => {} )
								.then( () => {
									if ( isOpenRef.current ) {
										setWorking( ( count ) => count - 1 );
										onAnswered();
									}
								} );
						} }
					/>
				</div>
			) )
	);
	return questions.length || working ? (
		<div>
			{ waiting }
			<div role="status">
				{ working > 0 && (
					<p className="admin-app__connections-working">
						<Spinner />
						{ __( 'In progress' ) }
					</p>
				) }
			</div>
		</div>
	) : null;
}

/**
 * Returns the settings of an app. One without any choice of its own can be missing there.
 *
 * @param connection        The app.
 * @param connection.client Its ID.
 * @param connection.name   Its name.
 * @param people            Everyone, the roles and the apps.
 */
const getPerson = (
	{ client, name }: Connection,
	people: LimitedPerson[]
): LimitedPerson =>
	people.find( ( { scope, id } ) => scope === 'apps' && id === client ) ?? {
		scope: 'apps',
		id: client,
		name,
		section: '',
		about: '',
		hasPassword: false,
		settings: { groups: {}, abilities: {} },
		default: '',
		cannot: [],
	};

/**
 * Everything about one app: what it waits for, what it may do, and what it did. The panel next to the list starts with what
 * it may do, and the page, which people open to see all changes, with these.
 *
 * @param props
 * @param props.connection The app.
 * @param props.apps       All apps.
 * @param props.limits     What apps may do, for people who can change it.
 * @param props.admin      What `useAdminScreen()` returned.
 * @param props.changes    What it did, when that is in the page already.
 * @param props.moreUrl    The page for the app, when this is the panel.
 * @param props.onLimit    Changes what it may do.
 * @param props.onAnswered Called when an answer to the app counts.
 */
export function AppDetails( {
	connection,
	apps,
	limits,
	admin,
	changes,
	moreUrl,
	onLimit,
	onAnswered,
}: {
	connection: Connection;
	apps: Apps;
	limits: Limits | null;
	admin: AdminScreenState;
	changes?: Changes | null;
	moreUrl?: string;
	onLimit: OnLimit;
	onAnswered: () => void;
} ) {
	const { client, person, uses, usedText, createdText, endsText } =
		connection;
	const rights = connection.profile && apps.profiles[ connection.profile ];
	const others = Array.from(
		new Set(
			apps.connections
				.filter(
					( item ) =>
						item.client === client &&
						item.person.name !== person.name
				)
				.map( ( item ) => item.person.name )
		)
	);
	const access = (
		<Section title={ __( 'What it may do' ) }>
			{ limits && rights ? (
				<>
					<AccessRows
						person={ getPerson( connection, limits.people ) }
						app={ { connection, rights } }
						limits={ limits }
						onLimit={ onLimit }
					/>
					{ others.length > 0 && (
						<p className="admin-app__connections-quiet">
							{ sprintf(
								/* translators: %s: Names of people. */
								__(
									'This also counts for the same app of %s.'
								),
								others.join( ', ' )
							) }
						</p>
					) }
				</>
			) : (
				<AccessLines connection={ connection } />
			) }
		</Section>
	);
	const changed = (
		<Section title={ __( 'What it did' ) }>
			<ChangeList
				connection={ connection }
				admin={ admin }
				initial={ changes }
				moreUrl={ moreUrl }
			/>
		</Section>
	);
	return (
		<div
			className={ `admin-app__connections-details${
				moreUrl ? '' : ' is-page'
			}` }
		>
			{ ! moreUrl && (
				<>
					<Questions
						connection={ connection }
						onAnswered={ onAnswered }
					/>
					<dl className="admin-app__connections-facts">
						<div>
							<dt>{ __( 'Works for' ) }</dt>
							<dd>
								<Person person={ person } />
							</dd>
						</div>
						<div>
							<dt>{ __( 'Last active' ) }</dt>
							<dd>{ usedText }</dd>
						</div>
						<div>
							<dt>{ __( 'Connected' ) }</dt>
							<dd>{ createdText }</dd>
						</div>
						<div>
							<dt>{ __( 'Ends if nobody uses it' ) }</dt>
							<dd>{ endsText }</dd>
						</div>
					</dl>
				</>
			) }
			{ moreUrl ? (
				<>
					{ access }
					{ changed }
				</>
			) : (
				<>
					{ changed }
					{ access }
				</>
			) }
			{ ! moreUrl && limits && (
				<Why
					person={ getPerson( connection, limits.people ) }
					abilities={ limits.abilities }
				/>
			) }
			{ moreUrl && (
				<p className="admin-app__connections-quiet">
					{ sprintf(
						/* translators: 1: Name of a person. 2: Date. 3: Date. */
						__(
							'%1$s connected it on %2$s. If nobody uses it, it ends on %3$s.'
						),
						person.name,
						createdText,
						endsText
					) }{ ' ' }
					{ sprintf(
						/* translators: %s: Name of a part of the site, such as "The abilities of WordPress". */
						__( 'It uses: %s' ),
						uses
					) }
				</p>
			) }
		</div>
	);
}

/**
 * Ends a connection, after a question.
 *
 * @param props
 * @param props.connection The app.
 * @param props.isBusy     Whether something else is changing.
 * @param props.onEnd      Ends it.
 */
export function EndButton( {
	connection: { name },
	isBusy,
	onEnd,
}: {
	connection: Connection;
	isBusy: boolean;
	onEnd: () => void;
} ) {
	const [ isAsking, setIsAsking ] = useState( false );
	return (
		<>
			<WCButton
				variant="tertiary"
				isDestructive
				__next40pxDefaultSize
				disabled={ isBusy }
				accessibleWhenDisabled
				onClick={ () => setIsAsking( true ) }
			>
				{ __( 'End connection' ) }
			</WCButton>
			{ /* The first of two is at the start. */ }
			<span />
			{ isAsking && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: Name of an app. */
						__( 'End the connection with “%s”?' ),
						name
					) }
					text={ __(
						'The app stops working immediately. It can only come back when someone connects it again.'
					) }
					label={ __( 'End connection' ) }
					isDestructive
					onConfirm={ onEnd }
					onClose={ () => setIsAsking( false ) }
				/>
			) }
		</>
	);
}

/**
 * Why there is no app, or none anymore.
 *
 * @param props
 * @param props.url The list.
 */
export const BackToList = ( { url }: { url: string } ) => (
	<Link href={ url }>{ __( 'See all connections' ) }</Link>
);
