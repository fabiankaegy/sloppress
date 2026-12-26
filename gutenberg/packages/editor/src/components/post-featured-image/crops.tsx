import {
	MediaUpload,
	MediaUploadCheck,
	useSettings,
} from '@wordpress/block-editor';
import { privateApis as blockLibraryPrivateApis } from '@wordpress/block-library';
import {
	Button as WCButton,
	Dropdown,
	FocalPointPicker,
} from '@wordpress/components';
import { useViewportMatch } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Stack, Text } from '@wordpress/ui';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';

interface FocalPoint {
	x: number;
	y: number;
}
interface OwnCrop {
	id?: number;
	focalPoint?: FocalPoint;
}
interface FeaturedImageCropsValue {
	image?: number;
	focalPoint?: FocalPoint;
	crops?: Record< string, OwnCrop >;
}
interface ThemeCrop {
	slug: string;
	name: string;
	aspectRatio: string;
}
interface Picture {
	id: number;
	source_url: string;
	media_details?: {
		sizes?: Record< string, { source_url: string } >;
	};
}

const { getFeaturedImageCrop } = unlock( blockLibraryPrivateApis ) as {
	getFeaturedImageCrop: (
		stored: FeaturedImageCropsValue | undefined,
		featured: number,
		slug: string,
		shown?: number
	) => { id: number; focalPoint?: FocalPoint };
};

const MIDDLE = { x: 0.5, y: 0.5 };

const getUrl = ( { source_url: url, media_details: details }: Picture ) =>
	details?.sizes?.medium_large?.source_url ??
	details?.sizes?.large?.source_url ??
	url;

/**
 * What a crop has for itself: a focal point, or another picture.
 *
 * @param props               Props.
 * @param props.name          Name of the crop.
 * @param props.url           URL of its picture.
 * @param props.focalPoint    Focal point that it has now.
 * @param props.own           What the crop has for itself.
 * @param props.hasOwnPicture Whether it has another picture.
 * @param props.onChange      Changes what it has for itself.
 * @param props.onChoose      Opens the media library.
 */
function CropSettings( {
	name,
	url,
	focalPoint,
	own,
	hasOwnPicture,
	onChange,
	onChoose,
}: {
	name: string;
	url: string;
	focalPoint: FocalPoint;
	own?: OwnCrop;
	hasOwnPicture: boolean;
	onChange: ( crop: OwnCrop ) => void;
	onChoose: () => void;
} ) {
	return (
		<Stack
			className="editor-post-featured-image__crop-settings"
			direction="column"
			gap="sm"
		>
			<FocalPointPicker
				label={ sprintf(
					/* translators: %s: Name of a crop, such as "Square cards". */
					__( 'Focal point: %s' ),
					name
				) }
				url={ url }
				value={ focalPoint }
				onChange={ ( value ) =>
					onChange( { ...own, focalPoint: value } )
				}
			/>
			<MediaUploadCheck>
				<Stack direction="column" gap="xs">
					<WCButton
						variant="secondary"
						__next40pxDefaultSize
						onClick={ onChoose }
					>
						{ hasOwnPicture
							? __( 'Replace picture' )
							: __( 'Use another picture' ) }
					</WCButton>
					<Text variant="body-sm">
						{ __(
							'It must show the same thing, because both have one text for screen readers.'
						) }
					</Text>
				</Stack>
			</MediaUploadCheck>
			{ /* It stays when there is nothing to undo, so that the focus does too. */ }
			<WCButton
				variant="tertiary"
				__next40pxDefaultSize
				accessibleWhenDisabled
				disabled={ ! own?.id && ! own?.focalPoint }
				onClick={ () => onChange( {} ) }
			>
				{ own?.id
					? __( 'Use the featured image' )
					: __( 'Use the focal point of all crops' ) }
			</WCButton>
		</Stack>
	);
}

/**
 * Previews of the crops that the theme uses for the featured image, with what stays in view.
 *
 * There is one focal point for all of them. A crop only has its own, or another picture, when
 * someone changes it.
 */
export default function FeaturedImageCrops() {
	const [ crops ] = useSettings( 'featuredImageCrops' ) as [
		ThemeCrop[] | undefined,
	];
	const isPhone = useViewportMatch( 'medium', '<' );
	const [ anchor, setAnchor ] = useState< HTMLElement | null >( null );
	// Next to the previews, so that all of them stay in view.
	const popoverProps = {
		anchor,
		// The sidebar has the whole width of a phone.
		placement: isPhone ? 'bottom-start' : 'left-start',
		offset: isPhone ? 8 : 36,
		shift: true,
	} as const;
	const { featured, stored, pictures, isMissingInPreview } = useSelect(
		( select ) => {
			const {
				getCurrentPostAttribute,
				getEditedPostAttribute,
				isCurrentPostPublished,
			} = select( editorStore );
			const id = getEditedPostAttribute( 'featured_media' ) as
				number | undefined;
			const value = getEditedPostAttribute( 'featured_image_crops' ) as
				FeaturedImageCropsValue | undefined;
			// What the post has is only for the featured image that it had then.
			const own = value?.image === id ? value : undefined;
			const ids = id
				? [
						id,
						...Object.values( own?.crops ?? {} ).flatMap(
							( crop ) => ( crop.id ? [ crop.id ] : [] )
						),
					]
				: [];
			return {
				featured: id,
				stored: own,
				// Its preview comes from an autosave, which does not have the crops.
				isMissingInPreview:
					isCurrentPostPublished() &&
					value !== getCurrentPostAttribute( 'featured_image_crops' ),
				// One request for all of them.
				pictures:
					crops?.length && ids.length
						? ( select( coreStore ).getEntityRecords(
								'postType',
								'attachment',
								{ include: ids, per_page: -1 }
							) as Picture[] | null )
						: null,
			};
		},
		[ crops ]
	);
	const { editPost } = useDispatch( editorStore );

	const main = pictures?.find( ( { id } ) => id === featured );
	if ( ! crops?.length || ! featured || ! main ) {
		return null;
	}

	const save = ( value: FeaturedImageCropsValue ) =>
		editPost( {
			featured_image_crops: { ...stored, ...value, image: featured },
		} );
	const saveCrop = ( slug: string, crop: OwnCrop ) =>
		save( { crops: { ...stored?.crops, [ slug ]: crop } } );

	return (
		<Stack
			ref={ setAnchor }
			className="editor-post-featured-image__crops"
			direction="column"
			gap="xs"
			role="group"
			aria-label={ __( 'Crops' ) }
		>
			<Stack direction="row" align="center" justify="space-between">
				<Text variant="body-sm">{ __( 'Crops' ) }</Text>
				<Dropdown
					popoverProps={ popoverProps }
					renderToggle={ ( { isOpen, onToggle } ) => (
						<WCButton
							size="small"
							variant="tertiary"
							onClick={ onToggle }
							aria-expanded={ isOpen }
							aria-haspopup="dialog"
						>
							{ __( 'Focal point' ) }
						</WCButton>
					) }
					renderContent={ () => (
						<div className="editor-post-featured-image__crop-settings">
							<FocalPointPicker
								label={ __( 'Focal point of all crops' ) }
								url={ getUrl( main ) }
								value={ stored?.focalPoint ?? MIDDLE }
								onChange={ ( focalPoint ) =>
									save( { focalPoint } )
								}
								help={ __(
									'What stays in view when a card cuts something off.'
								) }
							/>
						</div>
					) }
				/>
			</Stack>
			<Stack direction="row" align="end" gap="sm" wrap="wrap">
				{ crops.map( ( { slug, name, aspectRatio } ) => {
					const wanted = getFeaturedImageCrop(
						stored,
						featured,
						slug
					);
					// Somebody can have deleted the picture of the crop.
					const picture =
						pictures?.find( ( { id } ) => id === wanted.id ) ??
						main;
					const { focalPoint = MIDDLE } = getFeaturedImageCrop(
						stored,
						featured,
						slug,
						picture.id
					);
					const own = stored?.crops?.[ slug ];
					const hasOwnPicture = picture.id !== featured;
					return (
						<MediaUpload
							key={ slug }
							allowedTypes={ [ 'image' ] }
							value={ hasOwnPicture ? picture.id : undefined }
							onSelect={ ( media ) =>
								saveCrop( slug, {
									id: ( media as { id: number } ).id,
								} )
							}
							render={ ( { open } ) => (
								<Dropdown
									popoverProps={ popoverProps }
									renderToggle={ ( { isOpen, onToggle } ) => (
										<WCButton
											__next40pxDefaultSize
											className="editor-post-featured-image__crop"
											onClick={ onToggle }
											aria-expanded={ isOpen }
											aria-haspopup="dialog"
										>
											<img
												src={ getUrl( picture ) }
												alt=""
												style={ {
													aspectRatio,
													// All have the same height, except for very wide ones.
													width: `min(120px, 48px * (${ aspectRatio }))`,
													objectPosition: `${
														focalPoint.x * 100
													}% ${ focalPoint.y * 100 }%`,
												} }
											/>
											{ name }
										</WCButton>
									) }
									renderContent={ ( { onClose } ) => (
										<CropSettings
											name={ name }
											url={ getUrl( picture ) }
											focalPoint={ focalPoint }
											own={ own }
											hasOwnPicture={ hasOwnPicture }
											onChange={ ( crop ) =>
												saveCrop( slug, crop )
											}
											onChoose={ () => {
												// It would be on top of the media library.
												onClose();
												open();
											} }
										/>
									) }
								/>
							) }
						/>
					);
				} ) }
			</Stack>
			{ isMissingInPreview && (
				<Text variant="body-sm">
					{ __( 'The preview shows the new crops after you save.' ) }
				</Text>
			) }
		</Stack>
	);
}
