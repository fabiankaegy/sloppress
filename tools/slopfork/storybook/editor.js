/**
 * The post editor for one story, without its bars. `php/stories.php` prints this after the scripts of the editor.
 *
 * The preview of Storybook is the parent of this document. It gets each change through `onStoryChange()`, and
 * sets other blocks with `setStory()`.
 */
( () => {
	const { createElement: h, createRoot } = wp.element;
	const { dispatch, resolveSelect, select, subscribe } = wp.data;
	const { globals, post, settings, template } = window.story;
	const { unlock } = wp.privateApis.__dangerousOptInToUnstableAPIsOnlyForCoreModules( 'I acknowledge private features are not for use in themes or plugins and doing so will break in the next version of WordPress.', '@wordpress/edit-post' );
	const editorApis = unlock( wp.editor.privateApis );
	const { Editor } = editorApis;

	// The styles and the language that the toolbar chose are also for what the editor asks for later.
	// While something is missing, such as an icon, the preview must not compare.
	let openRequests = 0;
	window.isLoading = () => openRequests > 0 || select( 'core' ).hasResolvingSelectors();
	wp.apiFetch.use( async ( options, next ) => {
		openRequests++;
		try {
			return await next( { ...options, headers: { ...options.headers, 'X-Story-Globals': JSON.stringify( globals ) } } );
		} finally {
			openRequests--;
		}
	} );

	wp.blockLibrary.registerCoreBlocks();
	// It is private in WordPress 7.2.
	( wp.editor.registerCoreBlockBindingsSources ?? editorApis.registerCoreBlockBindingsSources )?.();
	dispatch( 'core/preferences' ).setDefaults( 'core', { editorMode: 'visual', enableChoosePatternModal: false, renderingModes: {} } );
	dispatch( 'core/preferences' ).setDefaults( 'core/edit-post', { themeStyles: true } );
	/** Creates blocks from the data of a story, and returns what the editor saves for them. */
	window.toMarkup = ( data ) => {
		const { createBlock, createBlocksFromInnerBlocksTemplate, getBlockType, parse, serialize } = wp.blocks;
		const create = ( { name, attributes = {}, innerBlocks = [], isExample, markup } ) => {
			if ( markup ) {
				return parse( markup );
			}
			const type = getBlockType( name );
			if ( ! type ) {
				throw new Error( `The editor has no block ${ name }. Does its script run?` );
			}
			const example = isExample ? type.example : null;
			return createBlock( name, { ...example?.attributes, ...attributes }, innerBlocks.length ? innerBlocks.flatMap( create ) : createBlocksFromInnerBlocksTemplate( example?.innerBlocks ?? [] ) );
		};
		return serialize( data.flatMap( create ) );
	};

	let isOurs = false;
	// Before the editor has a post, there is nothing to change, and an error here would remove the whole story.
	const hasPost = () => Boolean( select( 'core/editor' ).getCurrentPostId() );
	let waiting = null;
	window.setStory = ( markup ) => {
		waiting = hasPost() ? null : markup;
		if ( waiting !== null ) {
			return;
		}
		isOurs = true;
		dispatch( 'core/editor' ).resetEditorBlocks( wp.blocks.parse( markup ), { __unstableShouldCreateUndoLevel: false } );
		isOurs = false;
	};
	subscribe( () => waiting !== null && hasPost() && window.setStory( waiting ), 'core/editor' );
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
			if ( template ) {
				dispatch( 'core' ).receiveEntityRecords( 'postType', template.type, [ template ] );
				dispatch( 'core' ).finishResolution( 'getEntityRecord', [ 'postType', template.type, template.id ] );
			}
			createRoot( document.getElementById( 'editor' ) ).render( h( Editor, template ? { postType: template.type, postId: template.id, settings } : { postType: post.type, postId: post.id, settings } ) );
		} );
} )();
