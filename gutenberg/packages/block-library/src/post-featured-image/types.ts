import type { BlockStyle } from '@wordpress/block-editor';

export interface PostFeaturedImageAttributes {
	isLink?: boolean;
	aspectRatio?: string;
	crop?: string;
	width?: string;
	height?: string;
	scale?: string;
	sizeSlug?: string;
	rel: string;
	linkTarget?: string;
	overlayColor?: string;
	customOverlayColor?: string;
	dimRatio?: number;
	gradient?: string;
	customGradient?: string;
	useFirstImageFromPost?: boolean;
	style?: BlockStyle;
	borderColor?: string;
	className?: string;
	[ key: string ]: unknown;
}

export interface PostFeaturedImageContext {
	postId?: number;
	postType?: string;
	queryId?: number;
}

export interface AttachmentMedia {
	source_url?: string;
	alt_text?: string;
	media_details?: {
		sizes?: Record< string, { source_url?: string } >;
	};
}

export interface FocalPoint {
	x: number;
	y: number;
}

/** A crop in `settings.featuredImageCrops` of the theme. */
export interface ThemeCrop {
	slug: string;
	name: string;
	aspectRatio: string;
}

/** What a post has for its crops. */
export interface FeaturedImageCrops {
	/** The featured image that all of this is for. */
	image?: number;
	/** For all crops. */
	focalPoint?: FocalPoint;
	crops?: Record< string, { id?: number; focalPoint?: FocalPoint } >;
}

export interface OverlayColorValue {
	color?: string;
	class?: string;
	name?: string;
	slug?: string;
}
