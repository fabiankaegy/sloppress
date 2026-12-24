import { Button as WCButton, Icon as WCIcon } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { check, plugins as pluginIcon, published } from '@wordpress/icons';
import type { AdminScreenState } from '@wordpress/routes-admin-app';
import { Badge, Checkbox, Spinner, VisuallyHidden } from '@wordpress/ui';
import type { SubmitEvent } from 'react';
import { ServerHtml } from '../server-html';
import { Section } from '../tools/section';
import type { Screen } from '../types';
import { hasUpdates } from '../updates';
import { HtmlText } from './html';
import {
	deferTranslations,
	type Run,
	type UpdateState,
	type UpdateStates,
} from './run-updates';
import { SectionTitle } from './section-title';
import type { Update, UpdateList, UpdateType } from './types';

const TITLES: Record< UpdateType, string > = {
	plugins: __( 'Plugins' ),
	themes: __( 'Themes' ),
	translations: __( 'Translations' ),
};

const EMPTY: Record< UpdateType, string > = {
	plugins: __( 'Your plugins are all up to date.' ),
	themes: __( 'Your themes are all up to date.' ),
	translations: __( 'Your translations are all up to date.' ),
};

/**
 * Returns what a section is about.
 *
 * @param type  What it has updates for.
 * @param count The number of updates.
 */
function getDescription( type: UpdateType, count: number ) {
	switch ( type ) {
		case 'plugins':
			return count
				? sprintf(
						/* translators: %d: Number of plugins. */
						_n(
							'%d plugin has a new version.',
							'%d plugins have new versions.',
							count
						),
						count
					)
				: __( 'New versions of your installed plugins.' );
		case 'themes':
			return count
				? sprintf(
						/* translators: %d: Number of themes. */
						_n(
							'%d theme has a new version. Changes that you made to its files will be lost.',
							'%d themes have new versions. Changes that you made to their files will be lost.',
							count
						),
						count
					)
				: __( 'New versions of your installed themes.' );
		case 'translations':
			return count
				? __(
						'Translation updates you leave unchecked will remain available until you select them.'
					)
				: __( 'New translations of WordPress, plugins, and themes.' );
	}
}

/**
 * Returns the label of the button that starts the updates.
 *
 * @param type  What it updates.
 * @param count The number of updates that are selected.
 */
function getButtonLabel( type: UpdateType, count: number ) {
	const labels: Record< UpdateType, string > = {
		plugins: __( 'Update Plugins' ),
		themes: __( 'Update Themes' ),
		translations: __( 'Update Translations' ),
	};
	return count
		? sprintf(
				/* translators: 1: Label of a button, such as "Update Plugins". 2: Number of plugins. */
				__( '%1$s (%2$d)' ),
				labels[ type ],
				count
			)
		: labels[ type ];
}

function State( { state }: { state: UpdateState } ) {
	if ( typeof state === 'object' ) {
		return null;
	}
	const labels = {
		waiting: __( 'Waiting' ),
		running: __( 'Updating…' ),
		done: __( 'Updated' ),
	};
	return (
		<span className={ `admin-app__update-state is-${ state }` }>
			{ state === 'running' && <Spinner /> }
			{ state === 'done' && <WCIcon icon={ check } size={ 20 } /> }
			{ labels[ state ] }
		</span>
	);
}

/**
 * An update.
 *
 * @param props
 * @param props.type       What it is for.
 * @param props.update     The update.
 * @param props.html       What plugins print for it.
 * @param props.state      How far it is, once it started.
 * @param props.isSelected Whether it is selected.
 * @param props.isDisabled Whether updates run.
 * @param props.onChange   Selects it.
 * @param props.onOpen     Opens the details of a plugin.
 */
function UpdateRow( {
	type,
	update,
	html,
	state,
	isSelected,
	isDisabled,
	onChange,
	onOpen,
}: {
	type: UpdateType;
	update: Update;
	html?: string;
	state?: UpdateState;
	isSelected: boolean;
	isDisabled: boolean;
	onChange: ( isSelected: boolean ) => void;
	onOpen: () => void;
} ) {
	const {
		id,
		name,
		description,
		version,
		newVersion,
		image,
		canUpdate,
		problem,
		notes,
		autoUpdate,
		notice,
		detailsUrl,
		detailsLabel,
		part,
	} = update;
	return (
		<li className="admin-app__update">
			<span className="admin-app__update-select">
				{ canUpdate && (
					<Checkbox
						name="checked[]"
						value={ id }
						checked={ isSelected }
						disabled={ isDisabled }
						onCheckedChange={ onChange }
						aria-label={ sprintf(
							/* translators: %s: Name of a plugin, a theme, or what is translated. */
							__( 'Select %s' ),
							description ? `${ name }: ${ description }` : name
						) }
					/>
				) }
			</span>
			{ type !== 'translations' && (
				<span
					className={ `admin-app__update-image is-${ type }${
						image ? '' : ' is-empty'
					}` }
				>
					{ image ? (
						<img src={ image } alt="" loading="lazy" />
					) : (
						<WCIcon icon={ pluginIcon } />
					) }
				</span>
			) }
			<div className="admin-app__update-text">
				<div className="admin-app__update-title">
					<h3>{ name }</h3>
					{ version && (
						<span className="admin-app__update-version">
							<VisuallyHidden>
								{ sprintf(
									/* translators: 1: Plugin version, 2: New version. */
									__(
										'You have version %1$s installed. Update to %2$s.'
									),
									version,
									newVersion
								) }
							</VisuallyHidden>
							<span aria-hidden="true">
								<span>
									<bdi>{ version }</bdi>
								</span>
								<span>
									<bdi>{ newVersion }</bdi>
								</span>
							</span>
						</span>
					) }
					{ autoUpdate && (
						<Badge intent="informational">
							{ __( 'Auto-updates on' ) }
						</Badge>
					) }
				</div>
				{ description && <p>{ description }</p> }
				{ problem && (
					<HtmlText
						className="admin-app__update-problem"
						html={ problem }
					/>
				) }
				{ notes.map( ( note ) => (
					<HtmlText key={ note } html={ note } />
				) ) }
				{ autoUpdate && <p>{ autoUpdate }</p> }
				{ notice && (
					<p className="admin-app__update-notice">{ notice }</p>
				) }
				{ part && <ServerHtml name={ part } html={ html ?? '' } /> }
				{ detailsUrl && (
					<p>
						<a
							href={ detailsUrl }
							onClick={ ( event ) => {
								if ( ! event.metaKey && ! event.ctrlKey ) {
									event.preventDefault();
									onOpen();
								}
							} }
							aria-label={ sprintf(
								/* translators: 1: Plugin name, 2: Version number. */
								__( 'View %1$s version %2$s details' ),
								name,
								newVersion
							) }
						>
							{ detailsLabel }
						</a>
					</p>
				) }
				{ typeof state === 'object' && (
					<p className="admin-app__update-problem">{ state.error }</p>
				) }
			</div>
			{ state && <State state={ state } /> }
		</li>
	);
}

/**
 * The updates of plugins, themes, or translations.
 *
 * @param props
 * @param props.admin    What `useAdminScreen()` returned.
 * @param props.screen   The data of the screen.
 * @param props.type     What the updates are for.
 * @param props.list     The updates.
 * @param props.states   How far they are.
 * @param props.run      The updates that run.
 * @param props.onUpdate Starts updates.
 * @param props.onOpen   Opens the details of a plugin.
 */
export function UpdateSection( {
	admin,
	screen,
	type,
	list,
	states,
	run,
	onUpdate,
	onOpen,
}: {
	admin: AdminScreenState;
	screen: Screen;
	type: UpdateType;
	list: UpdateList;
	states: UpdateStates;
	run: Run | null;
	onUpdate: ( items: Update[] ) => void;
	onOpen: ( item: Update ) => void;
} ) {
	const { items, url, fields } = list;
	const available = items.filter( ( { canUpdate } ) => canUpdate );
	// Only what the user changed, so that a new version of the screen can have other updates.
	const [ changes, setChanges ] = useState< Record< string, boolean > >( {} );
	const isSelected = ( item: Update ) =>
		item.canUpdate && ( changes[ item.id ] ?? item.isSelected );
	const selected = available.filter( isSelected );
	const isAll = selected.length === available.length;
	// Without any, translations stay for later, which the server has to know.
	const canDefer =
		type === 'translations' && items.some( ( item ) => item.isSelected );
	const isOwnRun = run?.type === type;

	const onSubmit = ( event: SubmitEvent< HTMLFormElement > ) => {
		if ( run ) {
			event.preventDefault();
		} else if ( ! selected.length ) {
			event.preventDefault();
			if ( canDefer ) {
				void deferTranslations( list, admin ).then( () =>
					setChanges( {} )
				);
			}
		} else if ( hasUpdates() ) {
			// The page of WordPress asks for the credentials that translations need.
			if (
				type === 'translations' &&
				document.getElementById(
					'request-filesystem-credentials-dialog'
				)
			) {
				return;
			}
			event.preventDefault();
			onUpdate( selected );
		}
	};

	return (
		<Section
			title={
				<SectionTitle count={ items.length }>
					{ TITLES[ type ] }
				</SectionTitle>
			}
			description={ getDescription( type, items.length ) }
		>
			{ items.length ? (
				<form method="post" action={ url } onSubmit={ onSubmit }>
					{ [
						...fields,
						...( type === 'translations'
							? items.map( ( { id } ) => [
									'translations[]',
									id,
								] )
							: [] ),
					].map( ( [ name, value ] ) => (
						<input
							key={ `${ name } ${ value }` }
							type="hidden"
							name={ name }
							value={ value }
						/>
					) ) }
					{ available.length > 0 && (
						<div className="admin-app__update-toolbar">
							{ /* eslint-disable-next-line jsx-a11y/label-has-associated-control -- The checkbox is the control. */ }
							<label>
								<Checkbox
									checked={ isAll }
									indeterminate={
										! isAll && selected.length > 0
									}
									disabled={ !! run }
									onCheckedChange={ ( isChecked ) =>
										setChanges(
											Object.fromEntries(
												available.map( ( { id } ) => [
													id,
													isChecked,
												] )
											)
										)
									}
								/>
								{ __( 'Select All' ) }
							</label>
							<WCButton
								__next40pxDefaultSize
								variant="primary"
								type="submit"
								isBusy={ isOwnRun }
								disabled={
									!! run || ! ( selected.length || canDefer )
								}
								accessibleWhenDisabled
							>
								{ isOwnRun
									? sprintf(
											/* translators: 1: Number of the update that runs. 2: Number of all updates. */
											__( 'Updating %1$d of %2$d…' ),
											run.current,
											run.total
										)
									: getButtonLabel( type, selected.length ) }
							</WCButton>
						</div>
					) }
					<ul className="admin-app__updates">
						{ items.map( ( item ) => (
							<UpdateRow
								key={ item.id }
								type={ type }
								update={ item }
								html={
									item.part
										? screen.parts?.[ item.part ]
										: undefined
								}
								state={ states[ item.id ] }
								isSelected={ isSelected( item ) }
								isDisabled={ !! run }
								onChange={ ( isChecked ) =>
									setChanges( ( all ) => ( {
										...all,
										[ item.id ]: isChecked,
									} ) )
								}
								onOpen={ () => onOpen( item ) }
							/>
						) ) }
					</ul>
				</form>
			) : (
				<p className="admin-app__updates-empty">
					<WCIcon icon={ published } />
					{ EMPTY[ type ] }
				</p>
			) }
		</Section>
	);
}
