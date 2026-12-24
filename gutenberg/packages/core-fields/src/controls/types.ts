import type { ComponentType } from 'react';
import type {
	DataFormControlProps,
	DataViewRenderFieldProps,
} from '@wordpress/dataviews';

/** An item of the media library or another entity, as PHP describes it. */
export interface KnownItem {
	label: string;
	/** The address of a preview. */
	image?: string;
	alt?: string;
}

/**
 * What PHP adds to the configuration, to show the value before the browser has the
 * control. See `wp_admin_app_prepare_form_fields()`.
 */
interface KnownConfig {
	/** The items in the value, by ID. */
	items?: Record< string, KnownItem >;
	/** Rich texts without what the control does not allow, and as plain text. */
	known?: { value: string; html: string; text: string }[];
}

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
export type ControlConfig = KnownConfig &
	(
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
				/** Whether people can write the name of a new term. Only for lists of terms. */
				canCreate?: boolean;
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
		  }
	);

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

/** The components of a control. */
export type Control< Config > = {
	Edit: ComponentType< EditProps< Config > >;
	render: ComponentType< RenderProps< Config > >;
	/** Requests what the control needs to show a value right away. */
	prepare?: ( config: Config, value: unknown ) => Promise< void >;
};
