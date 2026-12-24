import { __, _n, sprintf } from '@wordpress/i18n';
import { plugins as pluginIcon, starFilled } from '@wordpress/icons';
import { Icon, Stack } from '@wordpress/ui';
import { ItemButton, type Run } from './item-button';
import type { Plugin } from './types';

/**
 * How many of five stars a plugin or a theme has.
 *
 * @param props
 * @param props.rating      From 0 to 100.
 * @param props.ratingCount How many people rated it.
 */
export function Rating( {
	rating,
	ratingCount,
}: Pick< Plugin, 'rating' | 'ratingCount' > ) {
	if ( ! ratingCount ) {
		return <span>{ __( 'No ratings yet' ) }</span>;
	}
	const stars = ( rating / 20 ).toFixed( 1 );
	return (
		<span className="admin-app__rating">
			<Icon icon={ starFilled } size={ 16 } />
			<span className="screen-reader-text">
				{ sprintf(
					/* translators: 1: Rating out of five. 2: Number of ratings. */
					_n(
						'%1$s out of 5 stars from %2$s rating',
						'%1$s out of 5 stars from %2$s ratings',
						ratingCount
					),
					stars,
					ratingCount.toLocaleString()
				) }
			</span>
			<span aria-hidden="true">
				<strong>{ stars }</strong> ({ ratingCount.toLocaleString() })
			</span>
		</span>
	);
}

/**
 * The icon of a plugin, or the one that all without have.
 *
 * @param props
 * @param props.src The URL.
 */
export function PluginIcon( { src }: { src: string | null } ) {
	return (
		<span className="admin-app__plugin-icon">
			{ src ? (
				<img src={ src } alt="" loading="lazy" />
			) : (
				<Icon icon={ pluginIcon } />
			) }
		</span>
	);
}

/**
 * What to know before installing a plugin.
 *
 * @param props
 * @param props.plugin The plugin.
 */
export function PluginNotes( { plugin }: { plugin: Plugin } ) {
	return plugin.notes.map( ( { isError, html } ) => (
		<div
			key={ html }
			className={ `admin-app__plugin-note ${
				isError ? 'is-error' : ''
			}`.trim() }
			dangerouslySetInnerHTML={ { __html: html } }
		/>
	) );
}

/**
 * A plugin in the directory. A click anywhere on the card opens its details, like the button
 * with its name does.
 *
 * @param props
 * @param props.plugin The plugin.
 * @param props.isBusy Whether its action runs.
 * @param props.onRun  Runs its action.
 * @param props.onOpen Opens its details.
 */
export function PluginCard( {
	plugin,
	isBusy,
	onRun,
	onOpen,
}: {
	plugin: Plugin;
	isBusy: boolean;
	onRun: Run;
	onOpen: ( slug: string ) => void;
} ) {
	return (
		<li
			className={ `admin-app__card plugin-card-${ plugin.slug }` }
			// Some plugins look for the card of theirs.
			data-slug={ plugin.slug }
		>
			<Stack direction="row" gap="md" align="flex-start">
				<PluginIcon src={ plugin.icon } />
				<div className="admin-app__card-heading">
					<h2>
						<button
							type="button"
							onClick={ () => onOpen( plugin.slug ) }
						>
							{ plugin.name }
						</button>
					</h2>
					<p>{ plugin.author }</p>
				</div>
				<ItemButton
					action={ plugin.action }
					isBusy={ isBusy }
					onRun={ ( action ) =>
						onRun( plugin.slug, plugin.name, action )
					}
				/>
			</Stack>
			<p className="admin-app__card-description">
				{ plugin.description }
			</p>
			<PluginNotes plugin={ plugin } />
			{ plugin.links.map( ( html ) => (
				<div
					key={ html }
					className="admin-app__card-link"
					dangerouslySetInnerHTML={ { __html: html } }
				/>
			) ) }
			<div className="admin-app__card-facts">
				<Rating
					rating={ plugin.rating }
					ratingCount={ plugin.ratingCount }
				/>
				<span>{ plugin.installs }</span>
				<span>{ plugin.updated }</span>
				{ plugin.untested && ! plugin.action?.isActive && (
					<span>{ plugin.untested }</span>
				) }
			</div>
		</li>
	);
}
