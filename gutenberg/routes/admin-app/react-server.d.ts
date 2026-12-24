// What `tools/slopfork/react/` provides.
declare module '@wordpress/react-server' {
	/**
	 * Renders the app again: after a server function, or at any time in the browser.
	 *
	 * @param element An element of the app. All apps by default.
	 */
	export function refresh( element?: globalThis.Element ): Promise< void >;
	export function useNavigation(): {
		url: string;
		isPending: boolean;
		navigate: ( url: string, options?: { replace?: boolean } ) => void;
		prefetch: ( url: string ) => Promise< void >;
	};
}
