import { Button as WCButton } from '@wordpress/components';
import { useId, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { Collapsible, Link, SelectControl, Stack } from '@wordpress/ui';
import type { ComponentProps } from 'react';
import {
	getAbilityText,
	getGroupState,
	getInheritedText,
	getSummary,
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
	items: { value: string; label: string }[];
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
					<span className="admin-app__agents-value">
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
 * @param props.person   Whose agents it is about.
 * @param props.settings The settings, with changes.
 * @param props.everyone The settings for everyone.
 * @param props.onChange Changes a choice.
 */
function GroupRow( {
	state: { group, usable, isUsable, options, chosen, inherited },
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
			<div className="admin-app__agents-group">
				<h3>{ group.label }</h3>
				<p>{ __( 'This role has no rights for it in WordPress.' ) }</p>
			</div>
		);
	}

	const isApp = person.scope === 'apps';
	const current = chosen ? [ chosen ] : inherited;
	const answerItems = ( Object.keys( answers ) as Answer[] )
		.filter( ( answer ) => answer !== 'review' || group.id === 'content' )
		.map( ( value ) => ( { value, label: answers[ value ] } ) );

	return (
		<div className="admin-app__agents-group">
			<ChoiceControl
				label={ group.label }
				inherited={
					isApp
						? __( 'As the role of the person' )
						: getInheritedText( inherited )
				}
				hint={
					person.scope === 'roles' && everyone.groups[ group.id ]
						? __( 'As everyone' )
						: __( 'Default' )
				}
				items={ options.map( ( { id, label } ) => ( {
					value: id,
					label,
				} ) ) }
				value={ chosen?.id }
				onChange={ ( value ) => onChange( 'groups', group.id, value ) }
			/>
			{ abilities.length > 0 && (
				<Collapsible.Root
					open={ isExpanded }
					onOpenChange={ setIsExpanded }
				>
					<Collapsible.Trigger
						render={
							<WCButton
								variant="link"
								className="admin-app__agents-toggle"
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
						<ul className="admin-app__agents-abilities">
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
													current,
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
											items={ answerItems }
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
			{ ! usable.length && (
				<p>{ __( 'There are none now. This is for new ones.' ) }</p>
			) }
		</div>
	);
}

/**
 * The limits of the agents of a role, of an app, or of everyone.
 *
 * @param props
 * @param props.person     Whose agents it is about.
 * @param props.settings   Their settings, with changes.
 * @param props.everyone   The settings for everyone.
 * @param props.choices    What a group can have.
 * @param props.groups     The groups.
 * @param props.abilities  All abilities.
 * @param props.appsUrl    The screen that ends the connections of apps.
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
	choices,
	groups,
	abilities,
	appsUrl,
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
	choices: Choice[];
	groups: Group[];
	abilities: Ability[];
	appsUrl: string;
	hasChanges: boolean;
	hasSaved: boolean;
	isBusy: boolean;
	onChange: OnChange;
	onSave: () => void;
} & Pick<
	ComponentProps< typeof AdminPanel >,
	'isOpen' | 'onClose' | 'panelProps'
> ) {
	const summaryId = useId();
	const states = groups.map( ( group ) =>
		getGroupState( person, settings, everyone, group, choices, abilities )
	);
	const summary = getSummary( states );
	const intro = {
		everyone: __(
			'This is for all roles that have no choice of their own. An exception for a single ability is a limit for all roles.'
		),
		roles: __(
			'An agent is an app or an AI that works for a person. It never gets more rights than that person has in WordPress.'
		),
		apps: __(
			'This only takes away from what the role of the person allows. An app with an application password can also use the rest of the REST API, where these limits do not count.'
		),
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
			<Stack direction="column" gap="2xl" className="admin-app__agents">
				<section
					aria-labelledby={ summaryId }
					className="admin-app__agents-summary"
				>
					<h3 id={ summaryId }>
						{ __( 'What agents can do here' ) }
					</h3>
					{ person.scope === 'apps' && ! summary.length && (
						<p>
							{ __(
								'They can do the same as the role of the person who connected it.'
							) }
						</p>
					) }
					{ summary.length > 0 && (
						<ul aria-live="polite">
							{ summary.map( ( sentence ) => (
								<li key={ sentence }>{ sentence }</li>
							) ) }
						</ul>
					) }
					<p>{ intro }</p>
					{ person.scope === 'apps' && appsUrl && (
						<p>
							<Link href={ appsUrl }>
								{ __( 'See and end its connections' ) }
							</Link>
						</p>
					) }
				</section>
				<div className="admin-app__agents-groups">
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
