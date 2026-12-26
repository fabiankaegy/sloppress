import {
	useSettings,
	useStyleOverride,
	privateApis as blockEditorPrivateApis,
} from '@wordpress/block-editor';
import type { BlockStyleState } from '@wordpress/block-editor';
import { __experimentalToolsPanelItem as ToolsPanelItem } from '@wordpress/components';
import { store as coreStore, useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { __ } from '@wordpress/i18n';
import { SelectControl } from '@wordpress/ui';
import { unlock } from '../lock-unlock';
import {
	getDimensionResetAttributes,
	getStyleStateKey,
} from '../utils/style-state';
import type {
	AttachmentMedia,
	FeaturedImageCrops,
	FocalPoint,
	PostFeaturedImageAttributes,
	ThemeCrop,
} from './types';

/**
 * Crops of the featured image, which the theme names in `settings.featuredImageCrops`. The
 * server does the same in `wp-includes/featured-image-crops.php`.
 */
const { useSpacePreview } = unlock( blockEditorPrivateApis );
const { getResponsiveMediaQueries } = unlock(
	globalStylesEnginePrivateApis
) as {
	getResponsiveMediaQueries: (
		settings: unknown
	) => Record< string, string >;
};

/**
 * Returns the picture and the focal point for a crop of a post.
 *
 * @param stored   What the post has for its crops.
 * @param featured ID of the featured image.
 * @param slug     Slug of the crop.
 * @param shown    ID of the picture that shows. Default is the one of the crop.
 * @return ID of the picture, and its focal point if someone chose one.
 */
export function getFeaturedImageCrop(
	stored: FeaturedImageCrops | undefined,
	featured: number,
	slug: string,
	shown?: number
): { id: number; focalPoint?: FocalPoint } {
	// Everything is for the featured image that the post had then.
	const value = stored?.image === featured ? stored : undefined;
	const own = value?.crops?.[ slug ];
	const ownId = own?.id ?? featured;
	const id = shown ?? ownId;
	return {
		id,
		focalPoint:
			( id === ownId ? own?.focalPoint : undefined ) ??
			( id === featured ? value?.focalPoint : undefined ),
	};
}

const getPosition = ( { x, y }: FocalPoint = { x: 0.5, y: 0.5 } ) =>
	`${ Math.round( x * 100 ) }% ${ Math.round( y * 100 ) }%`;

const getCropOfSize = (
	style: PostFeaturedImageAttributes[ 'style' ],
	size: string
) => ( style?.[ size ] as { crop?: string } | undefined )?.crop;

/**
 * Returns how a block shows the featured image with the crops that it has.
 *
 * @param props            Props.
 * @param props.clientId   The block.
 * @param props.attributes Attributes of the block.
 * @param props.postType   Post type of the post.
 * @param props.postId     The post.
 * @param props.featured   ID of the featured image.
 * @return The picture to show, its style, and other pictures for sizes of the screen.
 */
export function useFeaturedImageCrop( {
	clientId,
	attributes: { crop: slug, style },
	postType,
	postId,
	featured,
}: {
	clientId: string;
	attributes: PostFeaturedImageAttributes;
	postType?: string;
	postId?: number;
	featured?: number;
} ) {
	const [ crops, viewportSettings ] = useSettings(
		'featuredImageCrops',
		'viewport'
	) as [ ThemeCrop[] | undefined, unknown ];
	const [ stored ] = useEntityProp< FeaturedImageCrops | undefined >(
		'postType',
		postType!,
		'featured_image_crops',
		postId
	);
	const find = ( name?: string ) =>
		name ? crops?.find( ( item ) => item.slug === name ) : undefined;

	const base = find( slug );
	const sizes = Object.entries(
		getResponsiveMediaQueries( viewportSettings )
	)
		.map( ( [ size, query ] ) => ( {
			size,
			query,
			crop: find( getCropOfSize( style, size ) ),
		} ) )
		.filter( ( { crop } ) => crop );

	// Somebody can have deleted a picture, so only what is there counts.
	const pictures = useSelect(
		( select ) =>
			[ base, ...sizes.map( ( { crop } ) => crop ) ].map( ( crop ) => {
				const id =
					crop && featured
						? getFeaturedImageCrop( stored, featured, crop.slug ).id
						: undefined;
				return id && id !== featured
					? ( select( coreStore ).getEntityRecord(
							'postType',
							'attachment',
							id,
							{ context: 'view' }
						) as ( AttachmentMedia & { id: number } ) | undefined )
					: undefined;
			} ),
		// eslint-disable-next-line react-hooks/exhaustive-deps -- `sizes` is made from these.
		[ slug, style, stored, featured, crops, viewportSettings ]
	);

	const imageId = pictures[ 0 ]?.id ?? featured;
	const sources: { media: string; srcSet: string }[] = [];
	const css = sizes
		.map( ( { size, query, crop }, index ) => {
			const isScreen = query.startsWith( '@media ' );
			const picture = isScreen ? pictures[ index + 1 ] : undefined;
			const { id, focalPoint } = getFeaturedImageCrop(
				stored,
				featured!,
				crop!.slug,
				// No browser can choose a file by the space of a block.
				isScreen ? ( picture?.id ?? featured ) : imageId
			);
			if ( id !== imageId ) {
				sources.push( {
					media: query.slice( '@media '.length ),
					srcSet: picture?.source_url ?? '',
				} );
			}
			const own = style?.[ size ] as
				| {
						dimensions?: Record< string, string >;
						focalPoint?: FocalPoint;
				  }
				| undefined;
			return `${ query }{[data-block="${ clientId }"] img{width:100% !important;${
				own?.dimensions?.aspectRatio
					? ''
					: `aspect-ratio:${ crop!.aspectRatio } !important;`
			}${
				own?.dimensions?.objectFit ? '' : 'object-fit:cover !important;'
			}${
				own?.focalPoint
					? ''
					: `object-position:${ getPosition( focalPoint ) } !important;`
			}}}`;
		} )
		.join( '' );
	useStyleOverride( {
		css: useSpacePreview( clientId, css || undefined ),
	} );

	return {
		imageId,
		aspectRatio: base?.aspectRatio,
		objectPosition:
			base && featured
				? getPosition(
						getFeaturedImageCrop(
							stored,
							featured,
							base.slug,
							imageId
						).focalPoint
					)
				: undefined,
		sources: sources.filter( ( { srcSet } ) => srcSet ),
	};
}

/**
 * The choice of a crop, for the block or for the size that someone designs.
 *
 * @param props                       Props.
 * @param props.clientId              The block.
 * @param props.attributes            Attributes of the block.
 * @param props.setAttributes         Changes them.
 * @param props.selectedStyleState    What someone designs.
 * @param props.hasSelectedStyleState Whether that is not the block in general.
 */
export function CropControl( {
	clientId,
	attributes,
	setAttributes,
	selectedStyleState,
	hasSelectedStyleState,
}: {
	clientId: string;
	attributes: PostFeaturedImageAttributes;
	setAttributes: ( attrs: Partial< PostFeaturedImageAttributes > ) => void;
	selectedStyleState?: BlockStyleState;
	hasSelectedStyleState?: boolean;
} ) {
	const [ crops, viewport ] = useSettings(
		'featuredImageCrops',
		'viewport'
	) as [
		ThemeCrop[] | undefined,
		Record< string, { container?: boolean } > | undefined,
	];
	const size = hasSelectedStyleState
		? selectedStyleState?.viewport
		: undefined;
	// Other states, such as hover, have no crop.
	if (
		! crops?.length ||
		( hasSelectedStyleState && ( ! size || size === 'default' ) )
	) {
		return null;
	}

	const { style } = attributes;
	const value = size ? getCropOfSize( style, size ) : attributes.crop;
	const setCrop = ( crop?: string ) => {
		// The crop has an aspect ratio, so another one would only hide it.
		const reset = crop
			? getDimensionResetAttributes( {
					attributes,
					selectedState: selectedStyleState,
					hasSelectedStyleState,
					keys: [ 'aspectRatio', 'objectFit' ],
					defaultAttributes: {
						aspectRatio: undefined,
						scale: undefined,
					},
				} )
			: attributes;
		const nextStyle = reset.style as Record< string, object > | undefined;
		setAttributes(
			size
				? {
						style: {
							...nextStyle,
							[ size ]: { ...nextStyle?.[ size ], crop },
						},
					}
				: { ...( crop ? reset : undefined ), crop }
		);
	};
	const items = [
		{
			value: null,
			label: size ? __( 'Same as before' ) : __( 'None' ),
		},
		...crops.map( ( { slug, name } ) => ( { value: slug, label: name } ) ),
	];
	return (
		<ToolsPanelItem
			key={ getStyleStateKey( selectedStyleState ) }
			label={ __( 'Crop' ) }
			isShownByDefault
			hasValue={ () => !! value }
			onDeselect={ () => setCrop( undefined ) }
			panelId={ clientId }
		>
			<SelectControl
				label={ __( 'Crop' ) }
				description={
					viewport?.[ size?.slice( 1 ) ?? '' ]?.container
						? __(
								'Only the shape and the focal point change here. Another picture is only possible for a screen size.'
							)
						: __( 'Each post says what stays in view.' )
				}
				items={ items }
				value={
					items.find( ( item ) => item.value === value ) ?? items[ 0 ]
				}
				onValueChange={ ( item ) =>
					setCrop( item?.value ?? undefined )
				}
			/>
		</ToolsPanelItem>
	);
}
