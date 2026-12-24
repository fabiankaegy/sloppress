import type { ComponentType } from 'react';
import type {
	DataFormControlProps,
	DataViewRenderFieldProps,
} from '@wordpress/dataviews';

/**
 * How a field configures one of these controls, for example in PHP:
 *
 *     'Edit' => array(
 *         'control'  => 'relation',
 *         'kind'     => 'postType',
 *         'name'     => 'page',
 *         'multiple' => true,
 *     )
 */
export type ControlConfig =
	| {
			/** One or more items of the media library, stored as ids. */
			control: 'image' | 'gallery' | 'file';
			/** The types to choose from, such as `application/pdf`. */
			allowedTypes?: string[];
	  }
	| {
			/** One or more other entities, stored as ids. */
			control: 'relation';
			/** The kind of the entities, such as `postType` or `taxonomy`. */
			kind: string;
			/** The name of the entities, such as `page` or `category`. */
			name: string;
			/** Whether the value is a list. */
			multiple?: boolean;
	  }
	| {
			/**
			 * An address in a field of the type `url`. In any other field, an
			 * object with `url`, `title` and `opensInNewTab`.
			 */
			control: 'link';
	  }
	| {
			/** Text with bold, italic and links, stored as HTML. */
			control: 'richText';
	  };

export type ConfigOf< Name extends ControlConfig[ 'control' ] > = Extract<
	ControlConfig,
	{ control: Name }
>;

export type EditProps< Config > = Omit<
	DataFormControlProps< any >,
	'config'
> & { config: Config };

export type RenderProps< Config > = Omit<
	DataViewRenderFieldProps< any >,
	'config'
> & { config: Config };

/** The two components of a control. */
export type Control< Config > = {
	Edit: ComponentType< EditProps< Config > >;
	render: ComponentType< RenderProps< Config > >;
};
