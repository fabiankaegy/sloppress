/** `@sloppress/storybook`: what stories of themes and plugins import. */

import type { ReactNode } from 'react';
import type { Meta as StorybookMeta, StoryObj } from '@storybook/react-vite';

/** The arguments of a story are the attributes of the block, its inner blocks, and what its supports add. */
interface Args {
	align?: 'left' | 'center' | 'right' | 'wide' | 'full';
	backgroundColor?: string;
	children?: ReactNode;
	className?: string;
	textColor?: string;
	[ attribute: string ]: unknown;
}

interface Parameters {
	/** Why something looks different in the editor: one reason for everything, or one for each `property` in the panel. */
	siteAndEditor?: { intended: string | Record< string, string > };
	[ name: string ]: unknown;
}

/** The type of the default export: `export default { component: card } satisfies Meta;`, with the `block.json` as `card`. */
export type Meta = Omit< StorybookMeta< Args >, 'component' | 'parameters' > & { component: unknown; parameters?: Parameters };

/** The type of a story: `export const Long: Story = { args: { title: '…' } };` */
export type Story = Omit< StoryObj< Args >, 'parameters' > & { parameters?: Parameters };

/** Any block, with its attributes as props: `<Block name="core/paragraph" content="Text" />`. */
export function Block( props: { name: string; children?: ReactNode; [ attribute: string ]: unknown } ): ReactNode;
