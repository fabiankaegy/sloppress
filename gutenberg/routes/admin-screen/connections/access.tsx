import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { check, chevronDownSmall, help, lineSolid } from '@wordpress/icons';
import {
	Icon,
	// eslint-disable-next-line @wordpress/use-recommended-components -- The frame of the admin app has the same menu, and nothing of `@wordpress/components` opens above it here.
	Menu,
} from '@wordpress/ui';
import { ConfirmDialog } from '../confirm-dialog';
import {
	alwaysAsks,
	applyEdits,
	getAbilitiesWithMore,
	getAbilityText,
	getAnswerLabels,
	getEffective,
	getGroupState,
	getKey,
	isOpening,
	OTHER_APPS,
	SITE_AI,
	type Effective,
	type GroupState,
	type Who,
} from './choices';
import type {
	Ability,
	Answer,
	Edits,
	Limits,
	Person,
	Settings,
} from './limit-types';
import type { Apps, Connection } from './types';

const NO_SETTINGS: Settings = { groups: {}, abilities: {} };

/** The choice after which nobody asks before visitors see something. */
const EVERYTHING = 'all';

/** Changes what somebody may do. */
export type OnLimit = (
	person: Pick< Person, 'scope' | 'id' >,
	edits: Edits
) => void;

/**
 * A choice that looks like a text until someone points at it.
 *
 * @param props
 * @param props.label           What it is about.
 * @param props.text            What counts now.
 * @param props.hint            What else to know about that.
 * @param props.inherited       What counts without a choice.
 * @param props.inherited.label What counts without a choice.
 * @param props.inherited.hint  Why.
 * @param props.items           The choices.
 * @param props.value           The choice, when there is one.
 * @param props.onChange        Changes it. Null takes it away.
 * @param props.more            Another item of the menu.
 * @param props.more.label      Another item of the menu.
 * @param props.more.onClick    What it does.
 */
function ChoiceMenu( {
	label,
	text,
	hint,
	inherited,
	items,
	value,
	onChange,
	more,
}: {
	label: string;
	text: string;
	hint?: string;
	inherited: { label: string; hint: string };
	items: { value: string; label: string; description?: string }[];
	value?: string;
	onChange: ( value: string | null ) => void;
	more?: { label: string; onClick: () => void };
} ) {
	return (
		<Menu.Root>
			<Menu.Trigger
				className="admin-app__connections-value"
				aria-label={ sprintf(
					/* translators: 1: What a choice is about, such as "Content". 2: The choice, such as "Only read". */
					__( '%1$s: %2$s' ),
					label,
					[ text, hint ].filter( Boolean ).join( '. ' )
				) }
			>
				<span>
					{ text }
					{ hint && <small>{ hint }</small> }
				</span>
				<Icon icon={ chevronDownSmall } />
			</Menu.Trigger>
			<Menu.Popup className="admin-app__connections-menu">
				<Menu.RadioGroup
					value={ value ?? '' }
					onValueChange={ ( next: string ) =>
						onChange( next || null )
					}
				>
					<Menu.RadioItem value="" closeOnClick>
						<Menu.ItemLabel>{ inherited.label }</Menu.ItemLabel>
						<Menu.ItemDescription>
							{ inherited.hint }
						</Menu.ItemDescription>
					</Menu.RadioItem>
					{ items.map( ( item ) => (
						<Menu.RadioItem
							key={ item.value }
							value={ item.value }
							closeOnClick
						>
							<Menu.ItemLabel>{ item.label }</Menu.ItemLabel>
							{ !! item.description && (
								<Menu.ItemDescription>
									{ item.description }
								</Menu.ItemDescription>
							) }
						</Menu.RadioItem>
					) ) }
				</Menu.RadioGroup>
				{ more && (
					<>
						<Menu.Separator />
						<Menu.Item onClick={ more.onClick }>
							<Menu.ItemLabel>{ more.label }</Menu.ItemLabel>
						</Menu.Item>
					</>
				) }
			</Menu.Popup>
		</Menu.Root>
	);
}

/** Whose limits these are, for an app with the rights of the person who has connected it. */
interface AppOfPerson {
	connection: Connection;
	rights: Apps[ 'profiles' ][ string ];
}

/**
 * Says why there is nothing to choose in a group. Empty when there is.
 *
 * @param state  The group.
 * @param app    The app, when it is about one.
 * @param limits What abilities there are.
 * @param person Whose limits it is about.
 */
function getFixedText(
	state: GroupState,
	app: AppOfPerson | undefined,
	limits: Limits,
	person: Person
): string {
	if ( state.isUsable && ! state.isReadOnly ) {
		return '';
	}
	if ( ! app ) {
		return state.isUsable
			? __(
					'Only read. This role has no rights to change it in WordPress.'
				)
			: __( 'Nothing. This role has no rights for it in WordPress.' );
	}
	const ofPerson = getGroupState(
		{ ...person, cannot: app.rights.person },
		person.settings,
		NO_SETTINGS,
		state.group,
		limits.choices,
		limits.abilities
	);
	const isBecauseOfPerson = state.isUsable
		? ofPerson.isReadOnly
		: ! ofPerson.isUsable;
	if ( ! isBecauseOfPerson ) {
		return state.isUsable
			? __( 'Only read. It was connected without more.' )
			: __( 'Nothing. It was connected without this.' );
	}
	const { name } = app.connection.person;
	return state.isUsable
		? /* translators: %s: Name of a person. */
			sprintf( __( 'Only read, because %s can’t change it' ), name )
		: /* translators: %s: Name of a person. */
			sprintf( __( 'Nothing, because %s can’t' ), name );
}

/**
 * One group with its choice, and the exceptions for single abilities.
 *
 * @param props
 * @param props.state    The group.
 * @param props.person   Whose limits it is about.
 * @param props.app      The app, when it is about one that somebody has connected.
 * @param props.limits   All limits.
 * @param props.onChange Changes a choice.
 */
function GroupRow( {
	state,
	person,
	app,
	limits,
	onChange,
}: {
	state: GroupState;
	person: Person;
	app?: AppOfPerson;
	limits: Limits;
	onChange: ( edits: Edits ) => void;
} ) {
	const { group, usable, hasChanges, options, chosen, inherited } = state;
	const { settings, scope, id } = person;
	const [ everyone ] = limits.people;
	const answers = getAnswerLabels();
	// One that is in several groups has its exception in the first one.
	const abilities = usable.filter(
		( ability ) => ability.group === group.id
	);
	const exceptions = abilities.filter(
		( { name } ) => settings.abilities[ name ]
	).length;
	const [ isExpanded, setIsExpanded ] = useState( false );
	const [ question, setQuestion ] = useState< {
		label: string;
		edits: Edits;
	} | null >( null );

	const fixed = getFixedText( state, app, limits, person );
	if ( fixed ) {
		return (
			<li>
				<span className="admin-app__connections-label">
					{ group.label }
				</span>
				<span className="admin-app__connections-value is-fixed">
					{ fixed }
				</span>
			</li>
		);
	}

	const effective = app
		? getEffective(
				group.id,
				app.connection.client,
				app.connection.roles,
				limits.people,
				limits.choices
			)
		: null;
	const isApp = scope === 'apps';
	const who: Who = {
		roles: {
			everyone: [],
			roles: [ id ],
			apps: app?.connection.roles,
		}[ scope ],
		client: isApp ? ( app?.connection.client ?? id ) : undefined,
	};
	// With other settings for the one that this is about. An app that has just connected is not in the list yet.
	const getPeople = ( changed: Settings ) => {
		const key = getKey( person );
		return [
			...limits.people.map( ( item ) =>
				getKey( item ) === key ? { ...item, settings: changed } : item
			),
			{ ...person, settings: changed },
		];
	};
	const people = getPeople( settings );
	const withMore = getAbilitiesWithMore(
		usable,
		who,
		people,
		limits.choices
	);
	let origin: string = __( 'Default' );
	if ( isApp ) {
		origin = inherited
			? __( 'As all other apps' )
			: __( 'As the role of the person' );
	} else if ( scope === 'roles' && everyone.settings.groups[ group.id ] ) {
		origin = __( 'As everyone' );
	}
	// Several choices can mean the same here, and then the group has only the first of them.
	const getLabel = ( choice: { id: string; label: string } ) =>
		getGroupState(
			{ ...person, default: choice.id },
			NO_SETTINGS,
			NO_SETTINGS,
			group,
			limits.choices,
			limits.abilities
		).inherited?.label ?? choice.label;
	const getText = ( { choices }: Effective ) =>
		choices.map( getLabel ).join( ' · ' );
	const inheritedLabel =
		inherited?.label ??
		( app
			? getText(
					getEffective(
						group.id,
						'',
						app.connection.roles,
						limits.people,
						limits.choices
					)
				)
			: __( 'As the role of the person' ) );
	const text = effective
		? getText( effective )
		: ( ( chosen ?? inherited )?.label ??
			__( 'As the role of the person' ) );
	const hints: string[] = [];
	if ( effective?.isLimited ) {
		hints.push( __( 'The role of the person has this limit' ) );
	} else if ( ! hasChanges ) {
		hints.push( __( 'Nothing here makes changes yet' ) );
	}
	if ( withMore.length ) {
		hints.push(
			withMore.length === 1
				? sprintf(
						/* translators: %s: Name of an ability, such as "Update Content". */
						__( 'An exception allows more: %s' ),
						withMore[ 0 ].label
					)
				: sprintf(
						/* translators: %s: Number of exceptions. */
						_n(
							'%s exception allows more',
							'%s exceptions allow more',
							withMore.length
						),
						String( withMore.length )
					)
		);
	}
	const hint = hints.join( '. ' ) || undefined;

	/**
	 * Changes a choice. When visitors could then see something without a question, it asks first.
	 *
	 * @param label The group or the ability.
	 * @param edits The change.
	 */
	const change = ( label: string, edits: Edits ) => {
		const isOpen =
			edits.groups[ group.id ] === EVERYTHING ||
			isOpening(
				limits.abilities,
				who,
				people,
				getPeople( applyEdits( settings, edits ) ),
				limits.choices
			);
		if ( isOpen ) {
			setQuestion( { label, edits } );
		} else {
			onChange( edits );
		}
	};
	// Only the AI of a plugin that nobody has limited. See `_wp_get_ability_limit()`.
	const silent =
		! chosen && ( scope === 'everyone' || id === SITE_AI )
			? abilities.filter( ( { isDeclared } ) => ! isDeclared ).length
			: 0;
	const answerItems = ( Object.keys( answers ) as Answer[] )
		.filter( ( answer ) => answer !== 'review' )
		.map( ( value ) => ( { value, label: answers[ value ] } ) );
	const getAbilityAnswer = ( ability: Ability, of: Person[] ) =>
		getAbilityText( ability, who, of, limits.choices, answers ) ||
		__( 'As the role of the person' );

	return (
		<li>
			<span className="admin-app__connections-label">
				{ group.label }
			</span>
			<ChoiceMenu
				label={ group.label }
				text={ text }
				hint={ hint }
				inherited={ { label: inheritedLabel, hint: origin } }
				items={ options.map( ( option ) => ( {
					value: option.id,
					label: option.label,
					description: option.hint || undefined,
				} ) ) }
				value={ chosen?.id }
				onChange={ ( value ) =>
					change( group.label, {
						groups: { [ group.id ]: value },
						abilities: {},
					} )
				}
				more={
					abilities.length
						? {
								label: __( 'Set exceptions…' ),
								onClick: () => setIsExpanded( true ),
							}
						: undefined
				}
			/>
			{ ( silent > 0 || exceptions > 0 || isExpanded ) && (
				<div className="admin-app__connections-exceptions">
					{ silent > 0 && (
						<p>
							{ sprintf(
								/* translators: %s: Number of abilities. */
								_n(
									'%s ability runs without a question in the AI features of its plugin, because the plugin does not say what it does. A choice here changes that.',
									'%s abilities run without a question in the AI features of their plugins, because these do not say what they do. A choice here changes that.',
									silent
								),
								String( silent )
							) }
						</p>
					) }
					{ ( exceptions > 0 || isExpanded ) && (
						<WCButton
							variant="link"
							aria-expanded={ isExpanded }
							onClick={ () => setIsExpanded( ! isExpanded ) }
						>
							{ exceptions
								? sprintf(
										/* translators: %s: Number of exceptions. */
										_n(
											'%s exception',
											'%s exceptions',
											exceptions
										),
										String( exceptions )
									)
								: __( 'Exceptions' ) }
						</WCButton>
					) }
					{ isExpanded && (
						<ul>
							{ abilities.map( ( ability ) => {
								const own = settings.abilities[ ability.name ];
								return (
									<li key={ ability.name }>
										<span>{ ability.label }</span>
										<ChoiceMenu
											label={ ability.label }
											text={ getAbilityAnswer(
												ability,
												people
											) }
											hint={
												ability.isDeclared
													? undefined
													: __(
															'The plugin does not say what it does.'
														)
											}
											inherited={ {
												label: getAbilityAnswer(
													ability,
													getPeople(
														applyEdits( settings, {
															groups: {},
															abilities: {
																[ ability.name ]:
																	null,
															},
														} )
													)
												),
												hint: __( 'As the group' ),
											} }
											items={ answerItems.filter(
												( { value } ) =>
													value !== 'allow' ||
													! alwaysAsks( ability )
											) }
											value={ own }
											onChange={ ( value ) =>
												change( ability.label, {
													groups: {},
													abilities: {
														[ ability.name ]:
															value as Answer | null,
													},
												} )
											}
										/>
									</li>
								);
							} ) }
						</ul>
					) }
				</div>
			) }
			{ question && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: Name of a part of the site, such as "Content", or of an ability, such as "Update Content". */
						__( 'Allow this without asking? (%s)' ),
						question.label
					) }
					text={ __(
						'Nobody is asked anymore before visitors see a change. A person still decides about users and deleting for good.'
					) }
					label={ __( 'Allow' ) }
					onConfirm={ () => onChange( question.edits ) }
					onClose={ () => setQuestion( null ) }
				/>
			) }
		</li>
	);
}

/** Says which questions an app could leave out. */
const WhoAsks = () => (
	<p className="admin-app__connections-quiet">
		{ __(
			'Apps ask these questions themselves, and WordPress can’t check that they do. About users and deleting for good, WordPress asks you itself.'
		) }
	</p>
);

/**
 * What apps may do, one row for each part of the site. A click on a text changes it, and it counts at once.
 *
 * @param props
 * @param props.person  Whose limits it is about.
 * @param props.app     The app, when it is about one that somebody has connected.
 * @param props.limits  All limits.
 * @param props.onLimit Changes a choice.
 */
export function AccessRows( {
	person,
	app,
	limits,
	onLimit,
}: {
	person: Person;
	app?: AppOfPerson;
	limits: Limits;
	onLimit: OnLimit;
} ) {
	const { people, groups, choices, abilities } = limits;
	const others = people.find( ( { id } ) => id === OTHER_APPS );
	const fallback = person.scope === 'apps' ? others : people[ 0 ];
	return (
		<>
			<ul className="admin-app__connections-access">
				{ groups.map( ( group ) => (
					<GroupRow
						key={ group.id }
						state={ getGroupState(
							app
								? { ...person, cannot: app.rights.cannot }
								: person,
							person.settings,
							fallback?.settings ?? NO_SETTINGS,
							group,
							choices,
							abilities
						) }
						person={ person }
						app={ app }
						limits={ limits }
						onChange={ ( edits ) => onLimit( person, edits ) }
					/>
				) ) }
			</ul>
			{ person.id !== SITE_AI && <WhoAsks /> }
		</>
	);
}

/**
 * What an app may do, for people who can not change it.
 *
 * @param props
 * @param props.connection The app.
 */
export function AccessLines( {
	connection: { allowed, asks, limits },
}: {
	connection: Connection;
} ) {
	const lines = [
		{ label: __( 'On its own' ), icon: check, texts: allowed },
		{ label: __( 'Told to ask first' ), icon: help, texts: asks },
	].filter( ( { texts } ) => texts.length );
	return (
		<>
			{ lines.length > 0 ? (
				<dl className="admin-app__connections-lines">
					{ lines.map( ( { label, icon, texts } ) => (
						<div key={ label }>
							<dt>
								<Icon icon={ icon } size={ 20 } />
								{ label }
							</dt>
							<dd>{ texts.join( ', ' ) }</dd>
						</div>
					) ) }
				</dl>
			) : (
				<p className="admin-app__connections-quiet">
					<Icon icon={ lineSolid } size={ 20 } />
					{ __( 'Nothing' ) }
				</p>
			) }
			{ asks.length > 0 && <WhoAsks /> }
			{ limits.length > 0 && (
				<p className="admin-app__connections-quiet">
					{ limits.join( ' ' ) }
				</p>
			) }
		</>
	);
}
