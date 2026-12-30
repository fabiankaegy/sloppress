import { Button as WCButton } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { Empty } from '@wordpress/routes-admin-app/empty';
import { AccessRows, type OnLimit } from './access';
import { getGroupState, getKey, OTHER_APPS } from './choices';
import type { Limits, Person } from './limit-types';
import { Chevron, Section } from './parts';
import { Why } from './why';

/**
 * Returns what somebody in the list has, in a few words.
 *
 * @param person The role or the app.
 * @param limits All limits.
 */
function getSummary( person: Person, limits: Limits ): string {
	const { people, groups, choices, abilities } = limits;
	const others = people.find( ( { id } ) => id === OTHER_APPS )!;
	const isApp = person.scope === 'apps';
	const states = groups.map( ( group ) =>
		getGroupState(
			person,
			person.settings,
			( isApp ? others : people[ 0 ] ).settings,
			group,
			choices,
			abilities
		)
	);
	// The parts come in the order that people ask for them.
	const chosen = states.find( ( state ) => state.chosen );
	if ( chosen ) {
		return sprintf(
			/* translators: 1: Name of a group, such as "Content". 2: What apps can do, such as "Only read". */
			__( '%1$s: %2$s' ),
			chosen.group.label,
			chosen.chosen!.label
		);
	}
	if ( Object.keys( person.settings.abilities ).length ) {
		return __( 'Has exceptions' );
	}
	const [ content ] = states;
	if ( ! content.isUsable ) {
		return __( 'Nothing' );
	}
	if ( content.isReadOnly ) {
		return __( 'Only read' );
	}
	return isApp ? __( 'As the role of the person' ) : __( 'As every app' );
}

/**
 * What any app may do at most, and who has other limits: roles, the AI features of the site, and apps with a password.
 *
 * @param props
 * @param props.limits  All limits.
 * @param props.who     Whose limits are open, as `getKey()` returns it.
 * @param props.known   The IDs of the apps that are in the list, with their limits next to them.
 * @param props.onOpen  Opens the limits of somebody else.
 * @param props.onLimit Changes a choice.
 * @param props.onClose Closes the panel.
 */
export function LimitsPanel( {
	limits,
	who,
	known,
	onOpen,
	onLimit,
	onClose,
}: {
	limits: Limits;
	who: string;
	known: string[];
	onOpen: ( who: string ) => void;
	onLimit: OnLimit;
	onClose: () => void;
} ) {
	const { people, abilities } = limits;
	const person = people.find( ( item ) => getKey( item ) === who );
	const panel = {
		width: 'details',
		hasPadding: true,
		canClose: true,
		isOpen: true,
		takesFocus: true,
		onClose,
	} as const;
	const back = (
		<div>
			<WCButton
				variant="link"
				onClick={ () => onOpen( getKey( people[ 0 ] ) ) }
			>
				{ __( 'Back to every app' ) }
			</WCButton>
		</div>
	);

	if ( ! person ) {
		// Never the limits of everyone in place of an app that is gone.
		return (
			<AdminPanel { ...panel } title={ __( 'Limits' ) }>
				<Empty
					title={ __( 'Not connected anymore' ) }
					text={ __(
						'This app or role is gone, so it has no limits to change.'
					) }
				>
					{ back }
				</Empty>
			</AdminPanel>
		);
	}

	if ( person.scope !== 'everyone' ) {
		return (
			<AdminPanel { ...panel } title={ person.name }>
				<div className="admin-app__connections-details">
					{ back }
					{ person.hasPassword && (
						<p>
							{ __(
								'These limits do not stop this app. It has an application password, so it can also use the rest of the REST API.'
							) }
						</p>
					) }
					<AccessRows
						person={ person }
						limits={ limits }
						onLimit={ onLimit }
					/>
					{ person.id === OTHER_APPS && (
						<p className="admin-app__connections-quiet">
							{ __(
								'An app can connect again as a new one, so limit all other apps, and allow more to the ones that you know.'
							) }
						</p>
					) }
					<Why person={ person } abilities={ abilities } />
				</div>
			</AdminPanel>
		);
	}

	const others = people
		.slice( 1 )
		.filter(
			( item ) => item.scope !== 'apps' || ! known.includes( item.id )
		);
	return (
		<AdminPanel
			{ ...panel }
			title={ __( 'What every app may do at most' ) }
		>
			<div className="admin-app__connections-details">
				<AccessRows
					person={ person }
					limits={ limits }
					onLimit={ onLimit }
				/>
				<p className="admin-app__connections-quiet">
					{ __(
						'Apps and AI never get more rights than the person they work for.'
					) }
				</p>
				<Section title={ __( 'Limits for some of them' ) }>
					<ul className="admin-app__connections-others">
						{ others.map( ( item ) => (
							<li key={ getKey( item ) }>
								<button
									type="button"
									onClick={ () => onOpen( getKey( item ) ) }
								>
									<span>
										<strong dir="auto">
											{ item.name }
										</strong>
										<small>
											{ getSummary( item, limits ) }
										</small>
									</span>
									<Chevron />
								</button>
							</li>
						) ) }
					</ul>
				</Section>
			</div>
		</AdminPanel>
	);
}
