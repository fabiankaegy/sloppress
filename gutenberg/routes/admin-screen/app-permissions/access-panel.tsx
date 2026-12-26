import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { Collapsible, Link, SelectControl, Stack } from '@wordpress/ui';
import type { ComponentProps } from 'react';
import {
	alwaysAsks,
	getAbilityText,
	getGroupState,
	OTHER_APPS,
	SITE_AI,
	type GroupState,
} from './choices';
import { Question } from './question';
import type { Ability, Answer, Choice, Group, Person, Settings } from './types';

type OnChange = (
	part: 'groups' | 'abilities',
	key: string,
	value: string | null
) => void;

export const getAnswerLabels = (): Record< Answer, string > => ( {
	allow: __( 'Allowed' ),
	ask: __( 'Ask first' ),
	review: __( 'A person publishes it' ),
	off: __( 'Off' ),
} );

/**
 * A field that shows what counts, also when nobody chose anything. Then it says quietly where that comes from.
 *
 * @param props
 * @param props.inherited What counts without a choice.
 * @param props.hint      Where that comes from.
 * @param props.items     The choices.
 * @param props.value     The choice, when there is one.
 * @param props.onChange  Changes it. Null takes it away.
 */
function ChoiceControl( {
	inherited,
	hint,
	items,
	value,
	onChange,
	...props
}: {
	inherited: string;
	hint: string;
	items: { value: string; label: string; description?: string }[];
	value?: string;
	onChange: ( value: string | null ) => void;
} & Pick<
	ComponentProps< typeof SelectControl >,
	'label' | 'description' | 'size'
> ) {
	const all = [
		{ value: null, label: inherited, description: hint },
		...items,
	];
	const current =
		all.find( ( item ) => item.value === ( value ?? null ) ) ?? all[ 0 ];
	return (
		<SelectControl
			{ ...props }
			items={ all }
			value={ current }
			onValueChange={ ( item ) => onChange( item?.value ?? null ) }
			trigger={
				<SelectControl.Trigger>
					<span className="admin-app__permissions-value">
						<span title={ current.label }>{ current.label }</span>
						{ current.value === null && <small>{ hint }</small> }
					</span>
				</SelectControl.Trigger>
			}
		/>
	);
}

/**
 * One group with its choice, and the exceptions for single abilities.
 *
 * @param props
 * @param props.state    The group, with what the person has in it.
 * @param props.person   Whose apps it is about.
 * @param props.settings The settings, with changes.
 * @param props.everyone The settings for everyone.
 * @param props.onChange Changes a choice.
 */
function GroupRow( {
	state: {
		group,
		usable,
		isUsable,
		isReadOnly,
		hasChanges,
		options,
		chosen,
		inherited,
	},
	person,
	settings,
	everyone,
	onChange,
}: {
	state: GroupState;
	person: Person;
	settings: Settings;
	everyone: Settings;
	onChange: OnChange;
} ) {
	const answers = getAnswerLabels();
	const [ isExpanded, setIsExpanded ] = useState( false );
	// One that is in several groups has its exception in the first one.
	const abilities = usable.filter(
		( ability ) => ability.group === group.id
	);
	const exceptions = abilities.filter(
		( { name } ) => settings.abilities[ name ]
	).length;

	if ( ! isUsable ) {
		return (
			<div className="admin-app__permissions-group">
				<h3>{ group.label }</h3>
				<p>{ __( 'This role has no rights for it in WordPress.' ) }</p>
			</div>
		);
	}

	if ( isReadOnly ) {
		return (
			<div className="admin-app__permissions-group">
				<h3>{ group.label }</h3>
				<p>
					{ __(
						'Only read. This role has no rights to change it in WordPress.'
					) }
				</p>
			</div>
		);
	}

	const isApp = person.scope === 'apps';
	let hint: string = __( 'Default' );
	if ( isApp && inherited ) {
		hint = __( 'As all other apps' );
	} else if ( person.scope === 'roles' && everyone.groups[ group.id ] ) {
		hint = __( 'As everyone' );
	}
	// Only the AI of a plugin that nobody has limited. See `_wp_get_ability_limit()`.
	const silent =
		! chosen && ( person.scope === 'everyone' || person.id === SITE_AI )
			? abilities.filter( ( { isDeclared } ) => ! isDeclared ).length
			: 0;
	const answerItems = ( Object.keys( answers ) as Answer[] )
		.filter( ( answer ) => answer !== 'review' || group.id === 'content' )
		.map( ( value ) => ( { value, label: answers[ value ] } ) );

	return (
		<div className="admin-app__permissions-group">
			<ChoiceControl
				label={ group.label }
				description={
					hasChanges
						? undefined
						: __(
								'Nothing here makes changes yet. This is for new abilities.'
							)
				}
				inherited={
					inherited?.label ?? __( 'As the role of the person' )
				}
				hint={ hint }
				items={ options.map( ( { id, label, hint: description } ) => ( {
					value: id,
					label,
					description: description || undefined,
				} ) ) }
				value={ chosen?.id }
				onChange={ ( value ) => onChange( 'groups', group.id, value ) }
			/>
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
			{ abilities.length > 0 && (
				<Collapsible.Root
					open={ isExpanded }
					onOpenChange={ setIsExpanded }
				>
					<Collapsible.Trigger
						render={
							<WCButton
								variant="link"
								className="admin-app__permissions-toggle"
							/>
						}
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
							: __( 'Set exceptions' ) }
					</Collapsible.Trigger>
					<Collapsible.Panel>
						<ul className="admin-app__permissions-abilities">
							{ abilities.map( ( ability ) => {
								const { name, label, isDeclared } = ability;
								return (
									<li key={ name }>
										<ChoiceControl
											label={ label }
											description={
												isDeclared
													? undefined
													: __(
															'The plugin does not say what it does.'
														)
											}
											size="compact"
											inherited={
												getAbilityText(
													ability,
													chosen ?? inherited,
													person.scope === 'everyone'
														? undefined
														: everyone.abilities[
																name
															],
													answers
												) ||
												__(
													'As the role of the person'
												)
											}
											hint={ __( 'As the group' ) }
											items={ answerItems.filter(
												( { value } ) =>
													value !== 'allow' ||
													! alwaysAsks( ability )
											) }
											value={ settings.abilities[ name ] }
											onChange={ ( value ) =>
												onChange(
													'abilities',
													name,
													value
												)
											}
										/>
									</li>
								);
							} ) }
						</ul>
					</Collapsible.Panel>
				</Collapsible.Root>
			) }
		</div>
	);
}

/**
 * The limits for the apps of a role, for one app, or for everyone.
 *
 * @param props
 * @param props.person     Whose apps it is about.
 * @param props.settings   Their settings, with changes.
 * @param props.everyone   The settings for everyone.
 * @param props.otherApps  The settings for all other apps.
 * @param props.choices    What a group can have.
 * @param props.groups     The groups.
 * @param props.abilities  All abilities.
 * @param props.appsUrl    The screen that ends the connections of apps.
 * @param props.switchUrl  Where apps are turned on or off.
 * @param props.areAppsOff Whether they are off.
 * @param props.hasChanges Whether something is not saved.
 * @param props.hasSaved   Whether something was saved.
 * @param props.isBusy     Whether the server saves.
 * @param props.onChange   Changes a choice.
 * @param props.onSave     Saves the changes.
 */
export function AccessPanel( {
	person,
	settings,
	everyone,
	otherApps,
	choices,
	groups,
	abilities,
	appsUrl,
	switchUrl,
	areAppsOff,
	hasChanges,
	hasSaved,
	isBusy,
	onChange,
	onSave,
	...panelProps
}: {
	person: Person;
	settings: Settings;
	everyone: Settings;
	otherApps: Settings;
	choices: Choice[];
	groups: Group[];
	abilities: Ability[];
	appsUrl: string;
	switchUrl: string;
	areAppsOff: boolean;
	hasChanges: boolean;
	hasSaved: boolean;
	isBusy: boolean;
	onChange: OnChange;
	onSave: () => void;
} & Pick<
	ComponentProps< typeof AdminPanel >,
	'isOpen' | 'onClose' | 'panelProps'
> ) {
	const fallback = person.scope === 'apps' ? otherApps : everyone;
	const states = groups.map( ( group ) =>
		getGroupState( person, settings, fallback, group, choices, abilities )
	);
	const isOtherApps = person.id === OTHER_APPS;
	const isSiteAi = person.id === SITE_AI;
	let appsIntro: string = __(
		'An app can connect again as a new one. So limit all other apps, and allow more to the ones that you know.'
	);
	if ( isOtherApps ) {
		appsIntro = __(
			'These are all apps that have no choice of their own, also those that connect later.'
		);
	} else if ( isSiteAi ) {
		appsIntro = __(
			'These are the features of WordPress and of plugins that let a model decide what to do.'
		);
	}
	const intro = {
		everyone: __(
			'These limits are for all roles that have no choice of their own. An exception for a single ability is a limit for all roles.'
		),
		roles: '',
		apps: appsIntro,
	}[ person.scope ];

	return (
		<AdminPanel
			{ ...panelProps }
			title={ person.name }
			hasPadding
			footer={
				<WCButton
					__next40pxDefaultSize
					variant="primary"
					accessibleWhenDisabled
					disabled={ ! hasChanges || isBusy }
					onClick={ onSave }
				>
					{ hasSaved && ! hasChanges ? __( 'Saved' ) : __( 'Save' ) }
				</WCButton>
			}
		>
			<Stack
				direction="column"
				gap="2xl"
				className="admin-app__permissions"
			>
				<div className="admin-app__permissions-intro">
					<p>
						{ __(
							'This is for connected apps and for the AI features of this site. They never get more rights than the person they work for.'
						) }{ ' ' }
						{ intro }
					</p>
					{ ! isSiteAi && (
						<p>
							{ __(
								'They do not stop an app with an application password, because it can also use the rest of the REST API. With one of an administrator, it can even install plugins.'
							) }
						</p>
					) }
					{ areAppsOff && (
						<p>
							{ __(
								'Connected apps are off. These limits still count for the AI features of this site and for application passwords.'
							) }
						</p>
					) }
					{ ( appsUrl || switchUrl ) && (
						<p className="admin-app__permissions-links">
							{ appsUrl && (
								<Link href={ appsUrl }>
									{ __( 'See connected apps' ) }
								</Link>
							) }
							{ switchUrl && (
								<Link href={ switchUrl }>
									{ __( 'Turn on or off' ) }
								</Link>
							) }
						</p>
					) }
				</div>
				<div className="admin-app__permissions-groups">
					{ states.map( ( state ) => (
						<GroupRow
							key={ state.group.id }
							state={ state }
							person={ person }
							settings={ settings }
							everyone={ everyone }
							onChange={ onChange }
						/>
					) ) }
				</div>
				{ person.scope !== 'everyone' && (
					<Question
						person={ person }
						abilities={ abilities }
						hasChanges={ hasChanges }
					/>
				) }
			</Stack>
		</AdminPanel>
	);
}
