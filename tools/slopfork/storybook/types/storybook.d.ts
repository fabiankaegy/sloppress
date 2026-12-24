/** `@wordpress/storybook`: what stories of themes and plugins import. */

import type { ComponentProps, ComponentType, ReactNode } from 'react';
import type { Meta as StorybookMeta, StoryObj } from '@storybook/react-vite';
import type { Blocks } from '@wordpress/block-primitives';

/** The arguments of a story are the attributes of the block, its inner blocks, and what its supports add. */
type Args< Component extends ComponentType< any > > = ( ComponentProps< Component > extends { attributes: infer Attributes } ? Partial< Attributes > : Partial< ComponentProps< Component > > ) & {
	align?: 'left' | 'center' | 'right' | 'wide' | 'full';
	backgroundColor?: string;
	children?: ReactNode;
	className?: string;
	textColor?: string;
};

interface Parameters {
	/** Why something looks different in the editor: one reason for everything, or one for each `property` in the panel. */
	siteAndEditor?: { intended: string | Record< string, string > };
	[ name: string ]: unknown;
}

/** The type of the default export: `export default { component: Card } satisfies Meta< typeof Card >;` */
export type Meta< Component extends ComponentType< any > > = Omit< StorybookMeta< Args< Component > >, 'component' | 'parameters' > & { component: Component; parameters?: Parameters };

/** The type of a story: `export const Long: Story< typeof Card > = { args: { title: '…' } };` */
export type Story< Component extends ComponentType< any > > = Omit< StoryObj< Args< Component > >, 'parameters' > & { parameters?: Parameters };

/** Any block, with its attributes as props: `<Block name="core/paragraph" content="Text" />`. */
export function Block< Name extends keyof Blocks | ( string & {} ) >( props: { name: Name; children?: ReactNode } & ( Name extends keyof Blocks ? Partial< Blocks[ Name ] > : Record< string, unknown > ) ): ReactNode;
