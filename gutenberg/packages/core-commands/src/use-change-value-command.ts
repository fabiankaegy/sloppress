import { useCommandLoader, type CommandLoaderHook } from '@wordpress/commands';
import { useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { replace } from '@wordpress/icons';
import { addQueryArgs } from '@wordpress/url';

/** An amount with its currency, a time, a phone number, or an email address. */
const VALUE =
	/\d\s*(?:[€$£¥%]|(?:eur|usd|gbp|chf|uhr|am|pm)\b)|[€$£¥]\s*\d|\+?\d[\d\s()/.-]{5,}\d|\S@\S/i;

/**
 * Returns whether a text looks like a value that can be in many texts, and not like the name of something.
 *
 * @param text What someone types.
 */
export const isValue = ( text: string ) => VALUE.test( text );

const getLoader = ( url: string ): CommandLoaderHook =>
	function useChangeValueLoader( { search } ) {
		const commands = useMemo( () => {
			const text = search.trim();
			return isValue( text )
				? [
						{
							name: 'core/change-value/text',
							label: sprintf(
								/* translators: %s: A value, such as "240 €". */
								__( 'Change “%s” everywhere' ),
								text
							),
							searchLabel: text,
							url: addQueryArgs( url, { find: text } ),
							icon: replace,
							category: 'command' as const,
						},
					]
				: [];
		}, [ search ] );
		return { commands, isLoading: false };
	};

/**
 * Offers to change a value that someone types into the palette, such as a price, in all texts of the site.
 *
 * @param url Where that is. Without it, the user can not do that here.
 */
export function useChangeValueCommand( url?: string | null ) {
	const hook = useMemo( () => getLoader( url ?? '' ), [ url ] );
	useCommandLoader( {
		name: 'core/change-value',
		category: 'command',
		hook,
		disabled: ! url,
	} );
}
