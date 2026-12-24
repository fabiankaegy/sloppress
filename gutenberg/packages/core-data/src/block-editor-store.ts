import type { store } from '@wordpress/block-editor';

/**
 * The store of the block editor, by its name.
 *
 * Most screens of the admin read entities, but have no block editor. An import of the
 * package would load all of it there. So this store does not exist on every page, and
 * `select()` and `dispatch()` return nothing then.
 */
export const blockEditorStore = 'core/block-editor' as unknown as typeof store;
