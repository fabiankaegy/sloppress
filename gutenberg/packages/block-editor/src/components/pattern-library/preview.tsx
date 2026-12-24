import {
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOptionIcon as ToggleGroupControlOptionIcon,
} from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { desktop, mobile } from '@wordpress/icons';
import { Stack, Text } from '@wordpress/ui';
import BlockPreview from '../block-preview';
import { PatternDetails } from './details';
import { FavoriteButton } from './favorites';
import { getPreviewBlocks, getPreviewStyles, isComponent } from './groups';
import { PatternOptions } from './options';
import type { PatternPreviewProps } from './types';

const DESKTOP_WIDTH = 1200;
const MOBILE_WIDTH = 390;
// Enough for a whole page. There has to be a limit, because blocks that are as
// tall as the screen keep growing with the preview.
const MAX_HEIGHT = 8000;
const MIN_HEIGHT = 120;

/**
 * A closer look at a pattern: at the size it has on the site, next to
 * everything there is to know and to choose about it.
 *
 * @param props
 * @param props.pattern          The pattern.
 * @param props.categories       The registered categories.
 * @param props.options          Its chosen options.
 * @param props.onChangeOptions  Called when an option changes.
 * @param props.isFavorite       Whether it is a favorite.
 * @param props.onToggleFavorite Changes that.
 * @param props.getBlocks        Returns the blocks to show.
 * @param props.children         Buttons for what can be done with the pattern.
 */
export function PatternPreview( {
	pattern,
	categories,
	options,
	onChangeOptions,
	isFavorite,
	onToggleFavorite,
	getBlocks = getPreviewBlocks,
	children,
}: PatternPreviewProps ) {
	const [ device, setDevice ] = useState( 'desktop' );
	const blocks = useMemo(
		() => getBlocks( pattern, options ),
		[ getBlocks, pattern, options ]
	);
	const styles = useMemo( () => getPreviewStyles( pattern ), [ pattern ] );
	const width =
		device === 'mobile'
			? MOBILE_WIDTH
			: ( ( pattern.viewportWidth as number | undefined ) ??
				DESKTOP_WIDTH );

	return (
		<div className="block-editor-pattern-preview">
			<div className="block-editor-pattern-preview__stage">
				<ToggleGroupControl
					className="block-editor-pattern-preview__device"
					label={ __( 'Preview width' ) }
					hideLabelFromVision
					value={ device }
					onChange={ ( value ) => setDevice( value as string ) }
				>
					<ToggleGroupControlOptionIcon
						value="desktop"
						icon={ desktop }
						label={ __( 'Desktop' ) }
					/>
					<ToggleGroupControlOptionIcon
						value="mobile"
						icon={ mobile }
						label={ __( 'Mobile' ) }
					/>
				</ToggleGroupControl>
				<div
					className="block-editor-pattern-preview__frame"
					style={ { maxWidth: width } }
				>
					<BlockPreview
						blocks={ blocks }
						viewportWidth={ width }
						minHeight={ MIN_HEIGHT }
						maxHeight={ MAX_HEIGHT }
						additionalStyles={ styles }
					/>
				</div>
			</div>
			<Stack
				direction="column"
				gap="xl"
				className="block-editor-pattern-preview__details"
			>
				<Stack direction="column" gap="sm">
					<Stack justify="space-between" align="flex-start" gap="sm">
						<Text
							variant="heading-lg"
							render={ <h2 /> }
							className="block-editor-pattern-preview__title"
						>
							{ pattern.title }
						</Text>
						{ onToggleFavorite && (
							<FavoriteButton
								isFavorite={ !! isFavorite }
								onToggle={ () =>
									onToggleFavorite( pattern.name )
								}
							/>
						) }
					</Stack>
					{ !! pattern.description && (
						<Text render={ <p /> }>{ pattern.description }</Text>
					) }
					{ isComponent( pattern ) && (
						<Text
							render={ <p /> }
							className="block-editor-pattern-library__hint"
						>
							{ __(
								'Changes to the original show everywhere this pattern is used.'
							) }
						</Text>
					) }
				</Stack>
				<PatternOptions
					pattern={ pattern }
					values={ options }
					onChange={ onChangeOptions }
				>
					{ ( patternBlocks ) => (
						<PatternDetails
							pattern={ pattern }
							categories={ categories }
							blocks={ patternBlocks }
						/>
					) }
				</PatternOptions>
				{ children && (
					<div className="block-editor-pattern-preview__actions">
						{ children }
					</div>
				) }
			</Stack>
		</div>
	);
}
