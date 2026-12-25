import type { CommandConfig } from '../store/types';

/**
 * Finds the screen of the admin at an address, which can have more arguments, such as a filter of
 * a list.
 *
 * @param commands All commands.
 * @param address  The address.
 */
export function findScreen(
	commands: CommandConfig[],
	address: string
): CommandConfig | undefined {
	const { origin, pathname, searchParams } = new URL( address );
	// Such as after signing in.
	const file = pathname.replace( /\/$/, '/index.php' );
	let screen: CommandConfig | undefined;
	let most = -1;
	for ( const command of commands ) {
		if ( ! command.menu || ! command.url ) {
			continue;
		}
		const url = new URL( command.url, address );
		const args = Array.from( url.searchParams );
		if (
			url.origin === origin &&
			url.pathname === file &&
			args.length > most &&
			args.every(
				( [ name, value ] ) => searchParams.get( name ) === value
			)
		) {
			screen = command;
			most = args.length;
		}
	}
	return screen;
}
