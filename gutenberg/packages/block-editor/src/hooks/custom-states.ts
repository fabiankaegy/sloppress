import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { buildScopedBlockSelector } from './state-utils';
import { unlock } from '../lock-unlock';

/**
 * A state that a block type declares in its `block.json`, such as an open accordion item.
 */
export interface BlockCustomState {
	/** Name of the state, such as `-open`. */
	name: string;
	/** Selector of what is in the state. */
	selector: string;
	/** Whether that is an element in the block, and not the block itself. */
	isInner: boolean;
	/** Name for people. */
	label: string;
}

export const { getBlockCustomStates } = unlock(
	globalStylesEnginePrivateApis
) as { getBlockCustomStates: ( blockName: string ) => BlockCustomState[] };

/**
 * The wrapper of a block has this attribute while someone designs one of its states, so that
 * the canvas shows it. A block can also use it in its editor styles, for example to show a
 * menu that is closed otherwise.
 */
export const STATE_ATTRIBUTE = 'data-style-state';

/**
 * Returns a selector for a state of a block type on the canvas: when the block is in it, or
 * when someone designs it.
 *
 * @param state          The state.
 * @param state.name     Name of the state.
 * @param state.selector Selector of the state.
 *
 * @return The selector.
 */
export const getCanvasStateSelector = ( {
	name,
	selector,
}: BlockCustomState ) =>
	`:is(${ selector }, [${ STATE_ATTRIBUTE }="${ name }"])`;

/**
 * Returns the selector that scopes a single block to one of its states, with the selectors
 * of its features.
 *
 * Mirror of `_wp_build_custom_state_selector()`.
 *
 * @param baseSelector    Selector of the single block.
 * @param state           The state.
 * @param featureSelector Selector of the block type for a feature, if it has one.
 * @param pseudo          Pseudo state in the state, or an empty string.
 * @param blockName       Name of the block type.
 *
 * @return The selector.
 */
export function buildCustomStateSelector(
	baseSelector: string,
	state: BlockCustomState,
	featureSelector: string | undefined,
	pseudo: string,
	blockName: string
) {
	return state.isInner
		? buildScopedBlockSelector(
				baseSelector,
				state.selector,
				pseudo,
				blockName
			)
		: buildScopedBlockSelector(
				`${ baseSelector }${ getCanvasStateSelector( state ) }`,
				featureSelector,
				pseudo,
				blockName
			);
}
