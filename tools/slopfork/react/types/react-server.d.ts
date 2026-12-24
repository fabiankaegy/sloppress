/** The types of `@wordpress/react-server`. */

import type { ReactNode } from 'react';
import type { QueryValue } from '@wordpress/block-primitives';

/** Renders the app again, after a server function or at any time in the browser. */
export function refresh(): Promise< void >;

/** The blocks of a post, by default those of the current one. Only for server components. */
export function Blocks( props: { post?: number } ): ReactNode;

/** The posts for an attribute with the control `query`, as `WP_Post`. Only for server components. */
export function getPosts( query?: QueryValue ): Array< Record< string, any > & { ID: number; post_title: string; post_type: string } >;

/** A date in the language of the site. */
export function formatDate( date: string, format?: string ): string;
