import { Button as WCButton } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, isRTL } from '@wordpress/i18n';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- The admin has no other drawer.
	Drawer,
	EmptyState,
	Skeleton,
	Stack,
	Tabs,
} from '@wordpress/ui';
import { ItemButton, type Run } from './item-button';
import { PluginIcon, PluginNotes } from './plugin-card';
import {
	fetchPluginInformation,
	type PluginInformation,
} from './plugin-information';
import type { Plugin } from './types';

/**
 * What the drawer shows. The card of the plugin has some of it right away.
 *
 * @param props
 * @param props.slug    The slug of the plugin.
 * @param props.plugin  The plugin, when its card is on the page.
 * @param props.section The section that shows first, such as `changelog`.
 * @param props.isBusy  Whether its action runs.
 * @param props.onRun   Runs its action.
 */
function Details( {
	slug,
	plugin,
	section,
	isBusy,
	onRun,
}: {
	slug: string;
	plugin?: Plugin;
	section?: string;
	isBusy: boolean;
	onRun: Run;
} ) {
	const [ information, setInformation ] = useState< PluginInformation >();
	const [ problem, setProblem ] = useState< string >();
	const [ attempt, setAttempt ] = useState( 0 );
	useEffect( () => {
		let isActual = true;
		setProblem( undefined );
		fetchPluginInformation( slug ).then(
			( result ) => isActual && setInformation( result ),
			( error ) => isActual && setProblem( error.message )
		);
		return () => void ( isActual = false );
	}, [ slug, attempt ] );

	const name = plugin?.name ?? information?.title ?? '';
	const sections = information?.sections ?? [];
	const firstSection =
		sections.find( ( { id } ) => id === section ) ?? sections[ 0 ];
	return (
		<>
			<Drawer.Header>
				<Drawer.Title>{ name || __( 'Plugin' ) }</Drawer.Title>
				<Drawer.CloseIconButton />
			</Drawer.Header>
			<Drawer.Content>
				<Stack
					direction="column"
					gap="xl"
					className="admin-app__plugin-details"
				>
					{ information?.banner && (
						<img
							className="admin-app__plugin-banner"
							src={ information.banner }
							alt=""
						/>
					) }
					{ plugin && (
						<Stack direction="row" gap="md" align="flex-start">
							<PluginIcon src={ plugin.icon } />
							<Stack direction="column" gap="xs">
								<span className="admin-app__plugin-author">
									{ plugin.author }
								</span>
								<span>{ plugin.description }</span>
							</Stack>
						</Stack>
					) }
					{ plugin && plugin.notes.length > 0 ? (
						<PluginNotes plugin={ plugin } />
					) : (
						information?.notes.map( ( html ) => (
							<div
								key={ html }
								className="admin-app__plugin-note"
								dangerouslySetInnerHTML={ { __html: html } }
							/>
						) )
					) }
					{ problem && (
						<EmptyState.Root>
							<EmptyState.Title>
								{ __( 'The details did not load' ) }
							</EmptyState.Title>
							<EmptyState.Description>
								{ problem }
							</EmptyState.Description>
							<EmptyState.Actions>
								<WCButton
									__next40pxDefaultSize
									variant="secondary"
									onClick={ () =>
										setAttempt( ( count ) => count + 1 )
									}
								>
									{ __( 'Try again' ) }
								</WCButton>
							</EmptyState.Actions>
						</EmptyState.Root>
					) }
					{ ! information && ! problem && (
						<Stack direction="column" gap="sm" aria-busy="true">
							{ [ '90%', '100%', '75%' ].map( ( width ) => (
								<Skeleton
									key={ width }
									style={ { width, height: 14 } }
								/>
							) ) }
						</Stack>
					) }
					{ information && (
						<>
							<dl className="admin-app__plugin-facts">
								{ information.facts.map(
									( { label, html } ) => (
										<div key={ label }>
											<dt>{ label }</dt>
											<dd
												dangerouslySetInnerHTML={ {
													__html: html,
												} }
											/>
										</div>
									)
								) }
							</dl>
							{ firstSection && (
								<Tabs.Root defaultValue={ firstSection.id }>
									<Tabs.List className="admin-app__plugin-tabs">
										{ sections.map( ( { id, title } ) => (
											<Tabs.Tab key={ id } value={ id }>
												{ title }
											</Tabs.Tab>
										) ) }
									</Tabs.List>
									{ sections.map( ( { id, html } ) => (
										<Tabs.Panel key={ id } value={ id }>
											<div
												className="admin-app__prose"
												dangerouslySetInnerHTML={ {
													__html: html,
												} }
											/>
										</Tabs.Panel>
									) ) }
								</Tabs.Root>
							) }
							{ information.links.length > 0 && (
								<ul className="admin-app__plugin-links">
									{ information.links.map( ( html ) => (
										<li
											key={ html }
											dangerouslySetInnerHTML={ {
												__html: html,
											} }
										/>
									) ) }
								</ul>
							) }
						</>
					) }
				</Stack>
			</Drawer.Content>
			<Drawer.Footer>
				<ItemButton
					action={
						plugin ? plugin.action : ( information?.action ?? null )
					}
					isBusy={ isBusy }
					onRun={ ( action ) => onRun( slug, name, action ) }
				/>
			</Drawer.Footer>
		</>
	);
}

/**
 * Everything that the directory knows about a plugin.
 *
 * @param props
 * @param props.slug    The slug of the plugin, or undefined when the drawer is closed.
 * @param props.plugin  The plugin, when its card is on the page.
 * @param props.section The section that shows first, such as `changelog`.
 * @param props.isBusy  Whether its action runs.
 * @param props.onRun   Runs its action.
 * @param props.onClose Closes the drawer.
 */
export function PluginDetails( {
	slug,
	onClose,
	...props
}: {
	slug?: string;
	plugin?: Plugin;
	section?: string;
	isBusy: boolean;
	onRun: Run;
	onClose: () => void;
} ) {
	return (
		<Drawer.Root
			open={ !! slug }
			onOpenChange={ ( isOpen ) => ! isOpen && onClose() }
			swipeDirection={ isRTL() ? 'left' : 'right' }
		>
			<Drawer.Popup size="large">
				{ slug && <Details key={ slug } slug={ slug } { ...props } /> }
			</Drawer.Popup>
		</Drawer.Root>
	);
}
