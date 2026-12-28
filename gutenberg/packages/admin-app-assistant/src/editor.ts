import apiFetch from '@wordpress/api-fetch';
import { useCallback, useSyncExternalStore } from '@wordpress/element';
import type { ChangeData, SimpleEdit } from './types';

/**
 * Puts a change into the post that is open in the editor, as an edit that is not saved.
 *
 * The change was made from the saved post, and the editor can have newer words. So a text only goes in where exactly the
 * old text is, once. Everything goes in, or nothing.
 *
 * The panel is also on screens without an editor, so it does not depend on its packages.
 */

/** `possible`: it can go in. `used`: it is in, and not saved. `no`: a person has to look at it in the editor. */
export type EditorState = 'elsewhere' | 'possible' | 'used' | 'no';

interface Target {
	clientId: string;
	edit: SimpleEdit;
}

const getData = () => ( window as any ).wp?.data;
const selectEditor = () => getData()?.select( 'core/editor' );
const selectBlocks = () => getData()?.select( 'core/block-editor' );

/** Where the changes went that somebody has used on this page. */
const used = new Map< number, Target[] >();

/** @return The post that is open, or 0. */
export const getOpenPost = () =>
	Number( selectEditor()?.getCurrentPostId?.() ) || 0;

const getText = ( clientId: string, attribute: string ) =>
	String(
		selectBlocks().getBlockAttributes( clientId )?.[ attribute ] ?? ''
	);

const canEdit = ( clientId: string ) =>
	selectBlocks().canEditBlock( clientId ) &&
	selectBlocks().getBlockEditingMode( clientId ) !== 'disabled';

/**
 * Lists the blocks of the post itself. A synced pattern in it and the template around it are other posts, and a change
 * in one of them would show up on other pages.
 */
function getBlocksOfPost(): string[] {
	const blocks = selectBlocks();
	const ids: string[] = blocks.getClientIdsWithDescendants();
	const isInTemplate =
		selectEditor().getRenderingMode?.() === 'template-locked';
	return ids.filter( ( id ) => {
		const around: string[] = blocks
			.getBlockParents( id )
			.map( blocks.getBlockName );
		return (
			! around.includes( 'core/block' ) &&
			! around.includes( 'core/template-part' ) &&
			( ! isInTemplate || around.includes( 'core/post-content' ) )
		);
	} );
}

/**
 * Finds the block of each text.
 *
 * @param edits The texts.
 * @return Null when one is not there, is there twice, or can not be changed.
 */
function findTargets( edits: SimpleEdit[] ): Target[] | null {
	const blocks = selectBlocks();
	if ( ! edits.length || blocks.getSettings().isPreviewMode ) {
		return null;
	}
	const ids = getBlocksOfPost();
	const targets: Target[] = [];
	for ( const edit of edits ) {
		const found = ids.filter(
			( id ) =>
				blocks.getBlockName( id ) === edit.block &&
				getText( id, edit.attribute ) === edit.old
		);
		if ( found.length !== 1 || ! canEdit( found[ 0 ] ) ) {
			return null;
		}
		targets.push( { clientId: found[ 0 ], edit } );
	}
	return targets;
}

const isInPost = ( targets: Target[] ) =>
	targets.every(
		( { clientId, edit } ) =>
			getText( clientId, edit.attribute ) === edit.new
	);

/**
 * Says what can happen with a change in this editor.
 *
 * @param change The change.
 */
export function getEditorState( change: ChangeData ): EditorState {
	if ( change.status !== 'waiting' || getOpenPost() !== change.page ) {
		return 'elsewhere';
	}
	const targets = used.get( change.id );
	if ( targets && isInPost( targets ) ) {
		return 'used';
	}
	return findTargets( change.edits ) ? 'possible' : 'no';
}

/**
 * Writes the texts, as one step for undo.
 *
 * @param targets The blocks.
 * @param which   Which text.
 */
function write( targets: Target[], which: 'old' | 'new' ) {
	const attributes: Record< string, Record< string, unknown > > = {};
	for ( const { clientId, edit } of targets ) {
		// The class of the value that is there, because this script does not have the package.
		const current =
			selectBlocks().getBlockAttributes( clientId )[ edit.attribute ];
		attributes[ clientId ] = {
			...attributes[ clientId ],
			[ edit.attribute ]:
				current?.constructor?.fromHTMLString?.( edit[ which ] ) ??
				edit[ which ],
		};
	}
	getData()
		.dispatch( 'core/block-editor' )
		.updateBlockAttributes( Object.keys( attributes ), attributes, {
			uniqueByBlock: true,
		} );
}

/**
 * Closes the proposal when the post is saved with exactly its words. When somebody took them back or wrote something
 * else, it still waits.
 *
 * @param change  The change.
 * @param onSaved Called after that.
 */
function closeAfterSave( change: ChangeData, onSaved: () => void ) {
	let wasSaving = false;
	const unsubscribe = getData().subscribe( () => {
		const targets = used.get( change.id );
		if ( ! targets || getOpenPost() !== change.page ) {
			unsubscribe();
			return;
		}
		const editor = selectEditor();
		const isSaving = editor.isSavingPost() && ! editor.isAutosavingPost();
		const hasEnded = wasSaving && ! isSaving;
		wasSaving = isSaving;
		if (
			hasEnded &&
			editor.didPostSaveRequestSucceed() &&
			// Without changes, the saved post is what the blocks have.
			! editor.isEditedPostDirty() &&
			isInPost( targets )
		) {
			unsubscribe();
			used.delete( change.id );
			void apiFetch( {
				path: `/wp-block-editor/v1/proposals/${ change.id }/edit`,
				method: 'POST',
				// A newer one stays.
				data: { version: change.version },
			} )
				.catch( () => {} )
				.then( onSaved );
		}
	}, 'core/editor' );
}

/**
 * Shows a block: goes there when it is not in view, and marks it for a moment.
 *
 * @param clientId The block.
 */
function reveal( clientId: string ) {
	const element = document
		.querySelector< HTMLIFrameElement >( 'iframe[name="editor-canvas"]' )
		?.contentDocument?.getElementById( `block-${ clientId }` );
	const view = element?.ownerDocument.defaultView;
	if ( ! element || ! view ) {
		return;
	}
	const { top, bottom } = element.getBoundingClientRect();
	if ( top < 0 || bottom > view.innerHeight ) {
		element.scrollIntoView( {
			block: 'center',
			behavior: view.matchMedia( '(prefers-reduced-motion: reduce)' )
				.matches
				? 'instant'
				: 'smooth',
		} );
	}
	getData().dispatch( 'core/block-editor' ).flashBlock( clientId, 1200 );
}

/**
 * Puts a change into the post, not saved.
 *
 * @param change  The change.
 * @param onSaved Called when the person has saved the post with it.
 * @return Whether it is in.
 */
export function putInEditor( change: ChangeData, onSaved: () => void ) {
	const targets = findTargets( change.edits );
	if ( ! targets ) {
		return false;
	}
	const isFirst = ! used.has( change.id );
	write( targets, 'new' );
	used.set( change.id, targets );
	reveal( targets[ 0 ].clientId );
	if ( isFirst ) {
		closeAfterSave( change, onSaved );
	}
	return true;
}

/**
 * Takes it out of the post again, when it is still as it went in.
 *
 * @param change The change.
 */
export function takeOut( change: ChangeData ) {
	const targets = used.get( change.id );
	if ( targets && isInPost( targets ) ) {
		write( targets, 'old' );
	}
}

/**
 * Selects the block that a change is about.
 *
 * @param change The change.
 * @return Whether there is one.
 */
export function showInEditor( change: ChangeData ) {
	const [ target ] =
		used.get( change.id ) ?? findTargets( change.edits ) ?? [];
	if ( ! target ) {
		return false;
	}
	void getData()
		.dispatch( 'core/block-editor' )
		.selectBlock( target.clientId, null );
	reveal( target.clientId );
	return true;
}

const subscribe = ( listener: () => void ) =>
	getData()?.subscribe( listener ) ?? ( () => {} );

/**
 * Follows what can happen with a change, while somebody edits the post.
 *
 * @param change The change.
 */
export const useEditorState = ( change: ChangeData ) =>
	useSyncExternalStore(
		subscribe,
		useCallback( () => getEditorState( change ), [ change ] )
	);
