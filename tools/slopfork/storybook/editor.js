/**
 * The post editor for one story, without its bars. `php/stories.php` prints this after the scripts of the editor.
 *
 * The preview of Storybook is the parent of this document. It gets each change through `onStoryChange()`, and
 * sets other blocks with `setStory()`.
 */
( () => {
	const { createElement: h, createRoot } = wp.element;
	const { dispatch, resolveSelect, select, subscribe } = wp.data;
	const { globals, post, settings } = window.story;
	const { unlock } = wp.privateApis.__dangerousOptInToUnstableAPIsOnlyForCoreModules( 'I acknowledge private features are not for use in themes or plugins and doing so will break in the next version of WordPress.', '@wordpress/edit-post' );
	const { Editor } = unlock( wp.editor.privateApis );

	// The styles and the language that the toolbar chose are also for what the editor asks for later.
	// While something is missing, such as an icon, the preview must not compare.
	window.openRequests = 0;
	wp.apiFetch.use( async ( options, next ) => {
		window.openRequests++;
		try {
			return await next( { ...options, headers: { ...options.headers, 'X-Story-Globals': JSON.stringify( globals ) } } );
		} finally {
			window.openRequests--;
		}
	} );

	wp.blockLibrary.registerCoreBlocks();
	wp.editor.registerCoreBlockBindingsSources();
	dispatch( 'core/preferences' ).setDefaults( 'core', { editorMode: 'visual', enableChoosePatternModal: false, renderingModes: {} } );
	dispatch( 'core/preferences' ).setDefaults( 'core/edit-post', { themeStyles: true } );
	let isOurs = false;
	window.setStory = ( markup ) => {
		isOurs = true;
		dispatch( 'core/editor' ).resetEditorBlocks( wp.blocks.parse( markup ), { __unstableShouldCreateUndoLevel: false } );
		isOurs = false;
	};
	let known;
	subscribe( () => {
		const blocks = select( 'core/editor' ).getEditorBlocks();
		if ( blocks !== known && known?.length && ! isOurs ) {
			window.onStoryChange?.( blocks );
		}
		known = blocks;
	}, 'core' );
	subscribe( () => document.body.classList.toggle( 'has-selection', select( 'core/block-editor' ).hasSelectedBlock() ), 'core/block-editor' );

	resolveSelect( 'core' )
		.getEntitiesConfig( 'postType' )
		.then( () => {
			dispatch( 'core' ).receiveEntityRecords( 'postType', post.type, [ post ] );
			// Otherwise it asks for the page, which has no story.
			dispatch( 'core' ).finishResolution( 'getEntityRecord', [ 'postType', post.type, post.id ] );
			createRoot( document.getElementById( 'editor' ) ).render( h( Editor, { postType: post.type, postId: post.id, settings } ) );
		} );
} )();
