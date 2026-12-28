import { useCommandLoader } from '@wordpress/commands';
import type { CommandConfig } from '@wordpress/commands';
import { useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { textCursor } from '@wordpress/icons';

/**
 * Returns the command that asks the assistant what someone typed. The answer is in its panel, and not in the palette.
 *
 * @param props
 * @param props.search The text.
 */
function useAskLoader( { search }: { search: string } ) {
	const text = search.trim();
	const commands = useMemo(
		(): CommandConfig[] =>
			// The assistant is only there when the site has an AI, and the user can use it.
			text && document.getElementById( 'wp-admin-bar-assistant' )
				? [
						{
							name: 'core/ask-assistant',
							label: sprintf(
								/* translators: %s: What someone typed, for an assistant. */
								__( 'Ask: “%s”' ),
								text
							),
							kind: __( 'Assistant' ),
							icon: textCursor,
							category: 'command',
							isForAnyText: true,
							callback: ( { close }: { close: () => void } ) => {
								close();
								document.dispatchEvent(
									new window.CustomEvent(
										'wp-assistant-show',
										{ detail: { text } }
									)
								);
							},
						},
					]
				: [],
		[ text ]
	);
	return { commands, isLoading: false };
}

/** Adds "Ask: …" to the palette. */
export const useAskCommand = () =>
	useCommandLoader( {
		name: 'core/ask-assistant',
		category: 'command',
		hook: useAskLoader,
	} );
