import { Button as WCButton } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import { external } from '@wordpress/icons';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- The admin has no other drawer.
	Drawer,
	Stack,
} from '@wordpress/ui';
import type { ReactNode } from 'react';
import type { Run } from './item-button';
import { Rating } from './plugin-card';
import { getByline, Screenshot, ThemeAction } from './theme-card';
import type { Theme } from './types';

/**
 * Says which version something needs.
 *
 * @param version The number, or an empty string.
 */
const getRequirement = ( version: string ) =>
	/* translators: %s: The number of a version. */
	version && sprintf( __( '%s or higher' ), version );

/** What a drawer says about a theme, installed or not. */
interface DrawerContent {
	name: string;
	screenshot: string;
	author: ReactNode;
	/** Why it does not work here. */
	problem: string | null;
	/** Labels and values. Those without a value do not show. */
	facts: [ string, ReactNode ][];
	description: string;
	features: ReactNode;
	/** The buttons. The main one is the last. */
	footer: ReactNode;
}

/**
 * The details of a theme, next to the list it is from.
 *
 * @param props
 * @param props.content What it says, or undefined when it is closed.
 * @param props.onClose Closes it.
 */
export function ThemeDrawer( {
	content,
	onClose,
}: {
	content?: DrawerContent;
	onClose: () => void;
} ) {
	// The first control is below the screenshot, so the focus is on the drawer.
	const ref = useRef< HTMLDivElement >( null );
	// It is still there while the drawer moves out.
	const [ lastContent, setLastContent ] = useState( content );
	if ( content && content !== lastContent ) {
		setLastContent( content );
	}
	const theme = content ?? lastContent;
	return (
		<Drawer.Root
			open={ !! content }
			onOpenChange={ ( isOpen ) => ! isOpen && onClose() }
			swipeDirection={ isRTL() ? 'left' : 'right' }
		>
			<Drawer.Popup size="large" ref={ ref } initialFocus={ ref }>
				{ theme && (
					<>
						<Drawer.Header>
							<Drawer.Title>{ theme.name }</Drawer.Title>
							<Drawer.CloseIconButton />
						</Drawer.Header>
						<Drawer.Content>
							<Stack
								direction="column"
								gap="xl"
								className="admin-app__plugin-details"
							>
								<Screenshot src={ theme.screenshot } />
								{ theme.author && (
									<span className="admin-app__plugin-author">
										{ theme.author }
									</span>
								) }
								{ theme.problem && (
									<p className="admin-app__plugin-note is-error">
										{ theme.problem }
									</p>
								) }
								<dl className="admin-app__plugin-facts">
									{ theme.facts.map(
										( [ label, value ] ) =>
											value && (
												<div key={ label }>
													<dt>{ label }</dt>
													<dd>{ value }</dd>
												</div>
											)
									) }
								</dl>
								<p className="admin-app__theme-description">
									{ theme.description }
								</p>
								{ theme.features && (
									<div className="admin-app__theme-tags">
										<h3>{ __( 'Features' ) }</h3>
										{ theme.features }
									</div>
								) }
							</Stack>
						</Drawer.Content>
						<Drawer.Footer className="admin-app__theme-footer">
							{ theme.footer }
						</Drawer.Footer>
					</>
				) }
			</Drawer.Popup>
		</Drawer.Root>
	);
}

/**
 * Everything that the directory knows about a theme.
 *
 * @param props
 * @param props.theme       The theme, or undefined when the drawer is closed.
 * @param props.isBusy      Whether its action runs.
 * @param props.onRun       Runs its action.
 * @param props.onSearchTag Shows the themes with a tag.
 * @param props.onClose     Closes the drawer.
 */
export function ThemeDetails( {
	theme,
	isBusy,
	onRun,
	onSearchTag,
	onClose,
}: {
	theme?: Theme;
	isBusy: boolean;
	onRun: Run;
	onSearchTag: ( tag: string ) => void;
	onClose: () => void;
} ) {
	const tags = Object.entries( theme?.tags ?? {} );
	return (
		<ThemeDrawer
			onClose={ onClose }
			content={
				theme && {
					...theme,
					author: theme.author && getByline( theme.author ),
					facts: [
						[ __( 'Version' ), theme.version ],
						[ __( 'Last updated' ), theme.updated ],
						[ __( 'Active installations' ), theme.installs ],
						[
							__( 'Rating' ),
							<Rating
								key="rating"
								rating={ theme.rating }
								ratingCount={ theme.ratingCount }
							/>,
						],
						[
							__( 'Requires WordPress' ),
							getRequirement( theme.requires ),
						],
						[
							__( 'Requires PHP' ),
							getRequirement( theme.requiresPhp ),
						],
						[ __( 'Parent theme' ), theme.parent ],
					],
					features: tags.length > 0 && (
						<ul>
							{ tags.map( ( [ tag, label ] ) => (
								<li key={ tag }>
									<WCButton
										variant="secondary"
										size="small"
										onClick={ () => onSearchTag( tag ) }
									>
										{ label }
									</WCButton>
								</li>
							) ) }
						</ul>
					),
					footer: (
						<>
							{ theme.url && (
								<WCButton
									className="admin-app__theme-link"
									variant="tertiary"
									size="compact"
									href={ theme.url }
									target="_blank"
									rel="noreferrer"
									icon={ external }
									iconPosition="right"
								>
									{ __( 'View on WordPress.org' ) }
								</WCButton>
							) }
							{ theme.livePreview && (
								<WCButton
									variant="secondary"
									size="compact"
									href={ theme.livePreview }
								>
									{ __( 'Live preview' ) }
								</WCButton>
							) }
							{ theme.previewUrl && ! theme.isInstalled && (
								<WCButton
									variant="secondary"
									size="compact"
									href={ theme.previewUrl }
									target="_blank"
									rel="noreferrer"
								>
									{ __( 'Preview' ) }
								</WCButton>
							) }
							<ThemeAction
								isMain
								theme={ theme }
								isBusy={ isBusy }
								onRun={ onRun }
							/>
						</>
					),
				}
			}
		/>
	);
}
