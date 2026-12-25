import { Button as WCButton } from '@wordpress/components';
import { useId, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { Collapsible, SelectControl, Stack } from '@wordpress/ui';
import type { ComponentProps } from 'react';
import {
	getAnswer,
	getInherited,
	getOptions,
	getSameOption,
	getSummary,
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

const isReadOnly = ( { cases }: Ability ) =>
	cases.every( ( { effects } ) => effects.join() === 'read' );

const getInheritedLabel = ( { scope }: Person ) =>
	( {
		everyone: __( 'Default, which depends on the role' ),
		roles: '',
		apps: __( 'No limit of its own' ),
	} )[ scope ];

/**
 * One group with its choice, and the exceptions for single abilities.
 *
 * @param props
 * @param props.group     The group.
 * @param props.person    Whose agents it is about.
 * @param props.settings  The settings, with changes.
 * @param props.inherited The choice when there is none here, or null when it depends on something else.
 * @param props.options   The choices that make a difference.
 * @param props.abilities The abilities of the group that this person can use, with those that change something first.
 * @param props.isUsable  Whether the role has the rights for any of them.
 * @param props.onChange  Changes a choice.
 */
function GroupRow( {
	group,
	person,
	settings,
	inherited,
	options,
	abilities: usable,
	isUsable,
	onChange,
}: {
	group: Group;
	person: Person;
	settings: Settings;
	inherited: Choice | null;
	options: Choice[];
	abilities: Ability[];
	isUsable: boolean;
	onChange: OnChange;
} ) {
	const answers = getAnswerLabels();
	// One that is in several groups has its exception in the first one.
	const abilities = usable.filter(
		( ability ) => ability.group === group.id
	);
	const exceptions = abilities.filter(
		( { name } ) => settings.abilities[ name ]
	).length;
	const [ isExpanded, setIsExpanded ] = useState( false );

	const items = [
		{
			value: null,
			label: inherited
				? sprintf(
						/* translators: %s: What a group of abilities can do, such as "Only read". */
						__( 'Default: %s' ),
						getSameOption( inherited, options, usable ).label
					)
				: getInheritedLabel( person ),
		},
		...options.map( ( { id, label } ) => ( { value: id, label } ) ),
	];
	const chosen = options.find(
		( { id } ) => id === settings.groups[ group.id ]
	);
	const current = chosen ?? inherited;

	if ( ! isUsable ) {
		return (
			<div className="admin-app__agents-group">
				<h3>{ group.label }</h3>
				<p>{ __( 'This role has no rights for it in WordPress.' ) }</p>
			</div>
		);
	}

	const getExceptionItems = ( { cases }: Ability ) => {
		const inGroup = current
			? cases.map( ( { effects } ) => getAnswer( current, effects ) )
			: [];
		const isSame = new Set( inGroup ).size === 1;
		return [
			{
				value: null,
				label: isSame
					? sprintf(
							/* translators: %s: What happens, such as "Ask first". */
							__( 'As the group: %s' ),
							answers[ inGroup[ 0 ] ]
						)
					: __( 'As the group' ),
			},
			...( Object.keys( answers ) as Answer[] )
				.filter(
					( answer ) => answer !== 'review' || group.id === 'content'
				)
				.map( ( value ) => ( { value, label: answers[ value ] } ) ),
		];
	};

	return (
		<div className="admin-app__agents-group">
			<SelectControl
				label={ group.label }
				items={ items }
				value={ items.find(
					( { value } ) => value === ( chosen?.id ?? null )
				) }
				onValueChange={ ( item ) =>
					onChange( 'groups', group.id, item?.value ?? null )
				}
			/>
			{ abilities.length > 0 ? (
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
								const choices = getExceptionItems( ability );
								return (
									<li key={ name }>
										<SelectControl
											label={ label }
											description={
												isDeclared
													? undefined
													: __(
															'The plugin does not say what it does.'
														)
											}
											size="compact"
											items={ choices }
											value={ choices.find(
												( { value } ) =>
													value ===
													( settings.abilities[
														name
													] ?? null )
											) }
											onValueChange={ ( item ) =>
												onChange(
													'abilities',
													name,
													item?.value ?? null
												)
											}
										/>
									</li>
								);
							} ) }
						</ul>
					</Collapsible.Panel>
				</Collapsible.Root>
			) : (
				! usable.length && (
					<p>{ __( 'There are none now. This is for new ones.' ) }</p>
				)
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
	const rows = groups.map( ( group ) => {
		const all = abilities.flatMap( ( ability ) => {
			const cases = ability.cases.filter(
				( item ) => item.group === group.id
			);
			return cases.length ? [ { ...ability, cases } ] : [];
		} );
		const usable = all.filter(
			( { name } ) =>
				! person.cannot.includes( `${ name }:${ group.id }` )
		);
		const inGroup = [
			...usable.filter( ( ability ) => ! isReadOnly( ability ) ),
			...usable.filter( isReadOnly ),
		];
		const options = getOptions( choices, group.id, inGroup );
		const inherited = getInherited( person, group.id, everyone, choices );
		const chosen =
			options.find( ( { id } ) => id === settings.groups[ group.id ] ) ??
			inherited;
		return {
			group,
			options,
			inherited,
			abilities: inGroup,
			choice: chosen && getSameOption( chosen, options, inGroup ),
			isUsable: ! all.length || usable.length > 0,
		};
	} );
	const summary = getSummary(
		rows.flatMap( ( { group, choice, abilities: usable } ) =>
			choice && usable.length
				? [ { group, choice, abilities: usable } ]
				: []
		)
	);
	const intro = {
		everyone: __(
			'This is for all roles that have no choice of their own. By default, agents of administrators can make changes, and ask before they delete. All others also ask before visitors see something.'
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
								'The same as the role of the person who connected it.'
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
				</section>
				<div className="admin-app__agents-groups">
					{ rows.map( ( { group, options, inherited, ...row } ) => (
						<GroupRow
							key={ group.id }
							group={ group }
							person={ person }
							settings={ settings }
							inherited={ inherited }
							options={ options }
							abilities={ row.abilities }
							isUsable={ row.isUsable }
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
