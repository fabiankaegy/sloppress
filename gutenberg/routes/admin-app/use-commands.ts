import { useEffect, useRef } from '@wordpress/element';
import type { ReactElement } from 'react';

/** Something that a screen can do or open. */
export interface ScreenCommand {
	/** A name that stays the same, because the palette learns what people use. */
	name: string;
	label: string;
	/** What it is for, such as the title of a post. */
	path?: string;
	icon?: ReactElement;
	/** The address that it opens, or `onRun`. */
	url?: string;
	onRun?: () => void;
	/** Whether it only shows when someone searches for it. */
	isHidden?: boolean;
}

/**
 * Offers what a screen can do in the command palette, while the screen is open.
 *
 * The palette comes after the screen, and asks for the commands when it opens. See
 * `use-screen-commands.ts` in `@wordpress/core-commands`.
 *
 * @param commands The commands.
 */
export function useScreenCommands( commands: ScreenCommand[] ) {
	const latestRef = useRef( commands );
	useEffect( () => {
		latestRef.current = commands;
	} );
	useEffect( () => {
		const sources = window.wpCommandPalette?.sources;
		const source = () => latestRef.current;
		sources?.add( source );
		return () => void sources?.delete( source );
	}, [] );
}
