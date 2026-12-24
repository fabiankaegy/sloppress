/** The types of `@wordpress/block-primitives`. */

import type { ComponentProps, CSSProperties, ElementType, JSX, ReactNode } from 'react';

/** The attributes of each block. The build adds the blocks of an app in `types.d.ts`. */
export interface Blocks {}

export interface InnerBlock {
	name: string;
	/** Only if the block has a component. */
	attributes?: Record< string, any >;
	/** Only in the editor. */
	setAttributes?: ( attributes: Record< string, any > ) => void;
}

/** Props for an element, such as those that supports of the block add. */
export interface ElementProps {
	className?: string;
	style?: CSSProperties;
	id?: string;
	'aria-label'?: string;
}

/** What the component of a block gets: `BlockProps< 'my-plugin/card' >`. */
export interface BlockProps< Name extends keyof Blocks > {
	attributes: Blocks[ Name ];
	/** Only in the editor. */
	setAttributes?: ( attributes: Partial< Blocks[ Name ] > ) => void;
	/** For the outermost element. */
	blockProps: ElementProps;
	/** For an element inside, from supports with `__experimentalSkipSerialization`. */
	innerProps: ElementProps;
	/** One for each inner block. */
	children: ReactNode[];
	innerBlocks: InnerBlock[];
	context: Record< string, any >;
}

/** What the component in `editorControls` gets. */
export interface ControlsProps< Name extends keyof Blocks > extends Omit< BlockProps< Name >, 'blockProps' | 'innerProps' | 'children' | 'setAttributes' > {
	setAttributes: ( attributes: Partial< Blocks[ Name ] > ) => void;
	clientId: string;
	isSelected: boolean;
}

export interface MediaValue {
	id?: number;
	url: string;
}

export interface ImageValue extends MediaValue {
	alt?: string;
	width?: number;
	height?: number;
	focalPoint?: { x: number; y: number };
}

export interface LinkValue {
	url?: string;
	opensInNewTab?: boolean;
}

/** Like `query` of the query loop of WordPress. */
export interface QueryValue {
	postType?: string;
	perPage?: number;
	offset?: number;
	order?: 'asc' | 'desc';
	orderBy?: string;
	author?: number;
	search?: string;
	categoryIds?: number[];
	tagIds?: number[];
	exclude?: number[];
}

/** The name of an attribute, or a value and how to change it. */
type Editable< Value > = { label?: string } & ( { attribute: string; value?: never; onChange?: never } | { attribute?: never; value: Value | undefined; onChange?: ( value: Value | undefined ) => void } );

type Element< Tag extends ElementType, Own extends string = never > = Omit< ComponentProps< Tag >, 'value' | 'onChange' | 'label' | 'placeholder' | 'children' | Own >;

type RichTextProps< Tag extends keyof JSX.IntrinsicElements > = Editable< string > &
	Element< Tag > & {
		tagName?: Tag;
		placeholder?: string;
		allowedFormats?: string[];
		disableLineBreaks?: boolean;
	};

/** Text with formats. */
export function RichText< Tag extends keyof JSX.IntrinsicElements = 'div' >( props: RichTextProps< Tag > ): ReactNode;

/** An image from the media library, an upload or a URL. */
export function Image(
	props: Editable< ImageValue > &
		Element< 'img', 'src' > & {
			/** The size of the image, by default `large`. */
			size?: string;
			/** Lets people choose the part that is always visible. */
			focalPoint?: boolean;
			/** Lets people drag the image to another width. The block needs the support `dimensions.width`. */
			resizable?: boolean;
			/** Whether there is a placeholder without an image, by default `true`. */
			placeholder?: boolean;
		}
): ReactNode;

export function Video( props: Editable< MediaValue > & Element< 'video', 'src' > & { placeholder?: boolean } ): ReactNode;

export function Audio( props: Editable< MediaValue > & Element< 'audio', 'src' > & { placeholder?: boolean } ): ReactNode;

/** A link around anything. */
export function Link( props: Editable< LinkValue > & Element< 'a', 'href' > & { optional?: boolean; children?: ReactNode } ): ReactNode;

/** An icon from the icon library, by its name. */
export function Icon( props: Editable< string > & Element< 'span' > & { size?: number } ): ReactNode;

/** A date. The format is the one of PHP, by default that of the site. */
export function DateTime( props: Editable< string > & Element< 'time' > & { format?: string; placeholder?: string } ): ReactNode;

/** A list of items. In it, `attribute` is the name of a property of the item. */
export function Repeat< Item = any, Tag extends keyof JSX.IntrinsicElements = 'div' >(
	props: Editable< Item[] > &
		Element< Tag > & {
			tagName?: Tag;
			orientation?: 'horizontal' | 'vertical';
			/** Whether there can be no item at all. */
			optional?: boolean;
			children: ( item: Item, index: number ) => ReactNode;
		}
): ReactNode;

export interface QueryPost {
	id: number;
	type: string;
	title: string;
	url: string;
	date: string;
}

/** Posts, each with the inner blocks of the block. It only works in server components. */
export function Query( props: { children: ( post: QueryPost, blocks: ReactNode ) => ReactNode } & ( { attribute: string } | { value: QueryValue } ) ): ReactNode;

/** The navigation between the pages of a `Query`. It only works in server components, and there is none for a single page. With `clientNavigation`, the browser only replaces the block. */
export function Pagination( props: Element< 'nav' > & { clientNavigation?: boolean; children?: ReactNode } & ( { attribute: string } | { value: QueryValue } ) ): ReactNode;

type PageLinkProps = Editable< string > & Element< 'a', 'href' > & { placeholder?: string; children?: ReactNode };

/** The link to the previous page, with its text. Its children come before the text. */
export function PreviousPage( props: PageLinkProps ): ReactNode;

/** The link to the next page, with its text. Its children come after the text. */
export function NextPage( props: PageLinkProps ): ReactNode;

/** The numbers of the pages. */
export function PageNumbers( props: Element< 'div' > & { tagName?: keyof JSX.IntrinsicElements; midSize?: number } ): ReactNode;
