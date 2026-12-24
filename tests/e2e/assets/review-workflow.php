<?php
/**
 * Plugin Name: Review workflow
 * Description: Adds stories that somebody else has to review before they are published.
 */

add_action(
	'init',
	static function () {
		register_post_type(
			'story',
			array(
				'labels'       => array(
					'name'          => 'Stories',
					'singular_name' => 'Story',
					'item_updated'  => 'Story updated.',
				),
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'author' ),
			)
		);
		register_post_status(
			'in-review',
			array(
				'label'       => 'In review',
				'description' => 'An editor reads the story.',
				'protected'   => true,
				'post_types'  => array( 'story' ),
			)
		);
		register_post_status(
			'changes-requested',
			array(
				'label'       => 'Changes requested',
				'description' => 'The author has something to do.',
				'protected'   => true,
				'post_types'  => array( 'story' ),
			)
		);
	}
);

// Only editors publish stories. The interface follows, but this is what enforces it.
add_filter(
	'rest_pre_insert_story',
	static function ( $post ) {
		if ( in_array( $post->post_status ?? '', array( 'publish', 'future', 'private' ), true ) && ! current_user_can( 'edit_others_posts' ) ) {
			return new WP_Error( 'needs_review', 'An editor has to review this story first.', array( 'status' => 403 ) );
		}
		return $post;
	}
);

add_action(
	'enqueue_block_editor_assets',
	static function () {
		if ( 'story' !== get_current_screen()->post_type ) {
			return;
		}
		wp_register_script( 'review-workflow', false, array( 'wp-data', 'wp-editor', 'wp-element', 'wp-plugins' ), '1.0', true );
		wp_enqueue_script( 'review-workflow' );
		wp_add_inline_script(
			'review-workflow',
			'const isReviewer = ' . wp_json_encode( current_user_can( 'edit_others_posts' ) ) . ';' .
			<<<'JS'
wp.plugins.registerPlugin( 'review-workflow', {
	render() {
		const status = wp.data.useSelect( ( select ) => select( 'core/editor' ).getCurrentPostAttribute( 'status' ) );
		const { editPost, savePost } = wp.data.useDispatch( 'core/editor' );
		const action = ( label, newStatus, props ) =>
			wp.element.createElement(
				wp.editor.PluginPublishAction,
				{
					...props,
					onClick: () => {
						editPost( { status: newStatus } );
						savePost();
					},
				},
				label
			);

		if ( ! isReviewer ) {
			return action( 'Submit for review', 'in-review', {
				variant: 'primary',
				replacesPublishButton: true,
				disabled: status === 'in-review',
			} );
		}
		return status === 'in-review' && action( 'Request changes', 'changes-requested' );
	},
} );
JS
		);
	}
);
