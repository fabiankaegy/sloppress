import { useReducer } from '@wordpress/element';

type UserSettings = {
	setUserSetting?: ( name: string, value: number ) => void;
	deleteUserSetting?: ( name: string ) => void;
};

/** The widths that changed on this page. A screen that was open before still has the old one. */
const changedWidths = new Map< string, number >();

/**
 * Returns how wide the list of a screen is, and a function to change it.
 *
 * It is one of the settings of the user that WordPress keeps in a cookie, so the server knows
 * it for the first HTML.
 *
 * @param setting       The setting.
 * @param setting.name  Its name.
 * @param setting.value What the server has. It is 0 when the user did not change it.
 */
export function useListWidth( {
	name,
	value,
}: {
	name: string;
	value: number;
} ) {
	const [ , update ] = useReducer( ( count: number ) => count + 1, 0 );
	const setWidth = ( width: number ) => {
		const { setUserSetting, deleteUserSetting } =
			window as unknown as UserSettings;
		if ( width ) {
			setUserSetting?.( name, width );
		} else {
			deleteUserSetting?.( name );
		}
		changedWidths.set( name, width );
		update();
	};
	return [ changedWidths.get( name ) ?? value, setWidth ] as const;
}
