import {
	InspectorControls,
	MediaUpload,
	MediaUploadCheck,
	getStyleForState,
	privateApis as blockEditorPrivateApis,
	setStyleForState,
	store as blockEditorStore,
	useBlockEditingMode,
	useSettings,
	useStyleOverride,
} from '@wordpress/block-editor';
import type { BlockStyle, BlockStyleState } from '@wordpress/block-editor';
import {
	FocalPointPicker,
	__experimentalToolsPanel as ToolsPanel,
	__experimentalToolsPanelItem as ToolsPanelItem,
	Button as WCButton,
} from '@wordpress/components';
import { createHigherOrderComponent } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { Stack, Text } from '@wordpress/ui';
import { store as editorStore } from '../store';
import { unlock } from '../lock-unlock';
import type { BlockEditComponent, HookBlockEditProps } from './types';

/**
 * Other images for other sizes: another crop, or another file. The format and what browsers can
 * do is in `wp-includes/block-supports/image-states.php`, which does the same on the server.
 */
interface StateImage {
	focalPoint?: { x: number; y: number };
	image?: { id: number; url: string };
}

const { useSpacePreview } = unlock( blockEditorPrivateApis );
const { getResponsiveMediaQueries } = unlock(
	globalStylesEnginePrivateApis
) as {
	getResponsiveMediaQueries: (
		settings: unknown
	) => Record< string, string >;
};

/** The element with the picture, for each block that can have others. */
const SELECTORS: Record< string, string > = {
	'core/image': 'img',
	'core/post-featured-image': 'img',
	'core/cover': '> img.wp-block-cover__image-background',
};

// In the grid of the panel, a text gets the whole row.
const HELP_STYLE = {
	gridColumn: '1 / -1',
	color: 'var(--wpds-color-foreground-content-neutral-weak)',
};

const getPosition = ( { x, y }: { x: number; y: number } ) =>
	`${ Math.round( x * 100 ) }% ${ Math.round( y * 100 ) }%`;

/**
 * Returns CSS that shows the crops and files on the canvas.
 *
 * @param style            The style attribute.
 * @param selector         Selector of the image.
 * @param viewportSettings Viewport settings.
 * @return CSS.
 */
export function getStateImageCSS(
	style: BlockStyle | undefined,
	selector: string,
	viewportSettings: unknown
) {
	return Object.entries( getResponsiveMediaQueries( viewportSettings ) )
		.map( ( [ size, query ] ) => {
			const { focalPoint, image } = ( style?.[ size ] ??
				{} ) as StateImage;
			const css = [
				focalPoint &&
					`object-position: ${ getPosition( focalPoint ) } !important;`,
				// The site has a `<picture>` for this, which loads only one file.
				image?.url &&
					query.startsWith( '@media' ) &&
					`content: url(${ JSON.stringify( image.url ) });`,
			]
				.filter( Boolean )
				.join( ' ' );
			return css && `${ query }{${ selector } { ${ css } }}`;
		} )
		.join( '' );
}

function StateImagePreview( { clientId, name, attributes }: Props ) {
	const [ viewportSettings ] = useSettings( 'viewport' );
	const css = useSpacePreview(
		clientId,
		getStateImageCSS(
			attributes.style as BlockStyle | undefined,
			`[data-block="${ clientId }"] ${ SELECTORS[ name ] }`,
			viewportSettings
		)
	);
	useStyleOverride( { css } );
	return null;
}

type Props = HookBlockEditProps & {
	attributes: Record< string, unknown >;
	setAttributes: ( attributes: Record< string, unknown > ) => void;
	context?: { postId?: number; postType?: string };
};

/**
 * Returns the picture that a block shows without other sizes.
 *
 * @param props            Props of the block.
 * @param props.name       Name of the block type.
 * @param props.attributes Attributes of the block.
 * @param props.context    The post around the block.
 * @return Its URL, if there is one.
 */
function useImageUrl( { name, attributes, context }: Props ) {
	return useSelect(
		( select ) => {
			const isFeatured =
				name === 'core/post-featured-image' ||
				!! attributes.useFeaturedImage;
			if ( ! isFeatured ) {
				return attributes.url as string | undefined;
			}
			const { getEditedEntityRecord, getEntityRecord } =
				select( coreStore );
			const { getCurrentPostId, getCurrentPostType } =
				select( editorStore );
			const post = getEditedEntityRecord(
				'postType',
				context?.postType ?? getCurrentPostType()!,
				context?.postId ?? getCurrentPostId()!
			) as { featured_media?: number } | false | undefined;
			const media =
				post && post.featured_media
					? ( getEntityRecord(
							'postType',
							'attachment',
							post.featured_media,
							{ context: 'view' }
						) as { source_url?: string } | undefined )
					: undefined;
			return media?.source_url;
		},
		[
			name,
			attributes.url,
			attributes.useFeaturedImage,
			context?.postId,
			context?.postType,
		]
	);
}

function StateImageControls( props: Props ) {
	const { clientId, attributes, setAttributes } = props;
	const [ viewportSettings ] = useSettings( 'viewport' );
	const blockEditingMode = useBlockEditingMode();
	const size = useSelect(
		( select ) => {
			const state = select( blockEditorStore ).getSelectedBlockStyleState(
				clientId
			) as BlockStyleState;
			return state.viewport !== 'default' ? state.viewport : undefined;
		},
		[ clientId ]
	);
	const url = useImageUrl( props );
	if ( ! size || ! url || blockEditingMode !== 'default' ) {
		return null;
	}

	const style = attributes.style as BlockStyle | undefined;
	const state = { viewport: size };
	const part = ( getStyleForState( style, state ) ?? {} ) as StateImage;
	const { focalPoint, image } = part;
	const set = ( next: StateImage ) =>
		setAttributes( {
			style: setStyleForState( style, state, { ...part, ...next } ),
		} );
	const isSpace =
		getResponsiveMediaQueries( viewportSettings )[ size ]?.startsWith(
			'@container'
		);

	return (
		<InspectorControls group="style-state">
			<ToolsPanel
				label={ __( 'Picture' ) }
				resetAll={ () =>
					set( { focalPoint: undefined, image: undefined } )
				}
			>
				<ToolsPanelItem
					label={ __( 'Focal point' ) }
					isShownByDefault
					hasValue={ () => !! focalPoint }
					onDeselect={ () => set( { focalPoint: undefined } ) }
				>
					<FocalPointPicker
						label={ __( 'Focal point' ) }
						url={ image?.url ?? url }
						value={
							focalPoint ??
							( attributes.focalPoint as StateImage[ 'focalPoint' ] ) ?? {
								x: 0.5,
								y: 0.5,
							}
						}
						onChange={ ( value ) => set( { focalPoint: value } ) }
						help={ __(
							'What stays in view when the aspect ratio cuts something off.'
						) }
					/>
				</ToolsPanelItem>
				{ isSpace ? (
					<Text variant="body-sm" style={ HELP_STYLE }>
						{ __(
							'For a space, the picture can have another crop, but not be another one. Browsers would load both.'
						) }
					</Text>
				) : (
					<ToolsPanelItem
						label={ __( 'Another picture' ) }
						isShownByDefault
						hasValue={ () => !! image }
						onDeselect={ () => set( { image: undefined } ) }
					>
						<MediaUploadCheck>
							<MediaUpload
								allowedTypes={ [ 'image' ] }
								value={ image?.id }
								onSelect={ ( media ) => {
									const { id, url: newUrl } = media as {
										id: number;
										url: string;
									};
									set( { image: { id, url: newUrl } } );
								} }
								render={ ( { open } ) => (
									<Stack direction="column" gap="xs">
										<WCButton
											variant="secondary"
											__next40pxDefaultSize
											onClick={ open }
										>
											{ image
												? __( 'Replace picture' )
												: __( 'Use another picture' ) }
										</WCButton>
										<Text
											variant="body-sm"
											style={ HELP_STYLE }
										>
											{ __(
												'Both pictures share one alternative text, so they should show the same thing.'
											) }
										</Text>
									</Stack>
								) }
							/>
						</MediaUploadCheck>
					</ToolsPanelItem>
				) }
			</ToolsPanel>
		</InspectorControls>
	);
}

const hasSizes = ( style: unknown ) =>
	!! style && Object.keys( style ).some( ( key ) => key[ 0 ] === '@' );

const withImageInStates = createHigherOrderComponent(
	( BlockEdit: BlockEditComponent ) => ( props: HookBlockEditProps ) => {
		if ( ! SELECTORS[ props.name ] ) {
			return <BlockEdit key="edit" { ...props } />;
		}
		const allProps = props as Props;
		return (
			<>
				<BlockEdit key="edit" { ...props } />
				{ hasSizes( allProps.attributes.style ) && (
					<StateImagePreview { ...allProps } />
				) }
				{ props.isSelected && <StateImageControls { ...allProps } /> }
			</>
		);
	},
	'withImageInStates'
);

addFilter(
	'editor.BlockEdit',
	'core/editor/with-image-in-states',
	withImageInStates
);
