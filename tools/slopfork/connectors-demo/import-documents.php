<?php
/**
 * Plugin Name: Import documents
 * Description: Imports all documents of a folder as drafts, from any service that is connected.
 *
 * An example of an importer. It knows no service and no key. A run does the work, so it goes on after a pause that the service
 * wants, when somebody closes the tab, and when the host stops PHP. The next time, it only gets what changed since.
 *
 * It keeps the HTML as it is. Making blocks from it is not the job of a connector.
 */

const IMPORT_DOCUMENTS_NEEDS = array( 'core/document-query', 'core/document-folder-query', 'core/document-get' );

add_action(
	'init',
	function () {
		wp_register_connector_use(
			'import-documents/import',
			array(
				'label'       => 'Import of documents',
				'needs'       => IMPORT_DOCUMENTS_NEEDS,
				'asks_person' => true,
			)
		);
		wp_register_run_type(
			'import-documents/import',
			array(
				'label'               => 'Import of documents',
				'permission_callback' => static fn() => current_user_can( 'import' ) && current_user_can( 'edit_others_posts' ),
				'callback'            => 'import_documents_run',
			)
		);
	}
);

add_action(
	'admin_init',
	function () {
		if ( function_exists( 'register_importer' ) ) {
			register_importer( 'documents', 'Documents', 'Import the documents of a folder in another service as drafts.', 'import_documents_print' );
		}
	}
);

/** The form, and how far the import is. */
function import_documents_print() {
	$ids = array_filter( wp_get_connectors_for_use( 'import-documents/import' ), static fn( $id ) => 'connected' === wp_get_connector_state( $id )['state'] );
	echo '<div class="wrap"><h1>Import documents</h1>';
	if ( ! $ids ) {
		echo '<p>No service with documents is connected. <a href="' . esc_url( admin_url( 'options-connectors.php' ) ) . '">Connect one</a></p></div>';
		return;
	}

	if ( isset( $_POST['folder'] ) && check_admin_referer( 'import-documents' ) ) {
		list( $connector, $folder ) = explode( '|', sanitize_text_field( wp_unslash( $_POST['folder'] ) ), 2 ) + array( '', '' );

		$run = wp_start_run( 'import-documents/import', compact( 'connector', 'folder' ) );
		if ( is_wp_error( $run ) ) {
			echo '<p>' . esc_html( $run->get_error_message() ) . '</p>';
		} else {
			update_user_option( get_current_user_id(), 'import_documents_run', $run->id );
		}
	}

	$run = wp_get_run( (string) get_user_option( 'import_documents_run' ) );
	if ( $run ) {
		$progress = $run->get_progress();
		$texts    = array(
			'completed' => 'Done.',
			'failed'    => 'It stopped: ' . ( is_wp_error( $run->result ) ? $run->result->get_error_message() : '' ),
		);
		echo '<p id="import-documents-state">' . esc_html( ( $progress['done'] ?? 0 ) . ' documents. ' . ( $texts[ $run->state ] ?? 'It goes on, also when you leave this page.' ) ) . '</p>';
	}

	echo '<form method="post">';
	wp_nonce_field( 'import-documents' );
	echo '<p><label for="import-documents-folder">Folder</label> <select name="folder" id="import-documents-folder">';
	foreach ( $ids as $id ) {
		$folders = wp_ask_connector( 'import-documents/import', 'core/document-folder-query', array(), array( 'connector' => $id ) );
		if ( is_wp_error( $folders ) ) {
			continue;
		}
		echo '<optgroup label="' . esc_attr( wp_get_connector( $id )['name'] ) . '">';
		foreach ( $folders['items'] as $folder ) {
			echo '<option value="' . esc_attr( "$id|{$folder['id']}" ) . '">' . esc_html( $folder['name'] ) . '</option>';
		}
		echo '</optgroup>';
	}
	echo '</select></p>';
	submit_button( 'Import' );
	echo '</form></div>';
}

/** Is called from its start again until it is done. What it saved is in `$run->saved`. */
function import_documents_run( WP_Run $run ) {
	$name  = 'import_documents_' . md5( wp_json_encode( $run->input ) );
	$saved = $run->saved ?? array(
		'cursor' => null,
		'done'   => 0,
		'start'  => gmdate( 'Y-m-d\TH:i:s\Z' ),
		'since'  => get_option( $name ),
	);
	$ask   = static function ( $ability, $input ) use ( $run ) {
		$answer = wp_ask_connector(
			'import-documents/import',
			$ability,
			array_filter( $input ),
			array(
				'connector' => $run->input['connector'],
				'is_fresh'  => true,
			)
		);
		if ( is_wp_error( $answer ) && 'connector_try_later' === $answer->get_error_code() ) {
			$run->pause();
		}
		return $answer;
	};

	do {
		$page = $ask(
			'core/document-query',
			array(
				'folder'        => $run->input['folder'],
				'changed_since' => $saved['since'],
				'limit'         => 25,
				'cursor'        => $saved['cursor'],
			)
		);
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		foreach ( $page['items'] as $index => $item ) {
			// After a stop, the page starts again, and what it has already is not asked for again.
			if ( $index < ( $saved['index'] ?? 0 ) ) {
				continue;
			}
			$document = $ask( 'core/document-get', array( 'id' => $item['id'] ) );
			// Somebody can delete one, or stop sharing it, while this runs.
			if ( ! is_wp_error( $document ) ) {
				import_documents_save( $document );
				++$saved['done'];
			} elseif ( 'connector_not_found' !== $document->get_error_code() ) {
				return $document;
			}
			$saved['index'] = $index + 1;
			$run->save( $saved );
			$run->append( 'progress', array( 'done' => $saved['done'] ) );
		}
		$saved['cursor'] = $page['next'] ?? null;
		$saved['index']  = 0;
		$run->save( $saved );
	} while ( $saved['cursor'] );

	// From the start, because somebody can have changed one in the meantime.
	update_option( $name, $saved['start'], false );
	return array( 'imported' => $saved['done'] );
}

/** Saves a document as a draft, or updates the one from before. */
function import_documents_save( array $document ) {
	$source = $document['connector'] . '|' . $document['id'];
	$posts  = get_posts(
		array(
			'post_type'   => 'post',
			'post_status' => 'any',
			'meta_key'    => '_import_documents_source', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only in the background.
			'meta_value'  => $source, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Only in the background.
			'numberposts' => 1,
		)
	);
	$post   = $posts[0] ?? null;
	// Nothing changed, or people work on it here already.
	if ( $post && ( get_post_meta( $post->ID, '_import_documents_version', true ) === $document['version'] || 'draft' !== $post->post_status ) ) {
		return;
	}

	$content = $document['content'];
	$files   = $post ? (array) get_post_meta( $post->ID, '_import_documents_files', true ) : array();
	foreach ( $document['files'] as $file ) {
		if ( empty( $files[ $file['id'] ] ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			// The address ends soon, so this is not for later.
			$path = download_url( $file['url'] );
			$id   = is_wp_error( $path ) ? $path : media_handle_sideload(
				array(
					'name'     => $file['name'] ?? sanitize_file_name( $file['id'] ) . '.jpg',
					'tmp_name' => $path,
				)
			);
			if ( is_wp_error( $id ) ) {
				continue;
			}
			$files[ $file['id'] ] = $id;
		}
		$content = str_replace( 'data-file="' . esc_attr( $file['id'] ) . '"', 'class="wp-image-' . $files[ $file['id'] ] . '" src="' . esc_url( wp_get_attachment_url( $files[ $file['id'] ] ) ) . '"', $content );
	}

	wp_insert_post(
		wp_slash(
			array(
				'ID'           => $post->ID ?? 0,
				'post_status'  => 'draft',
				'post_title'   => $document['title'],
				'post_content' => $content,
				'meta_input'   => array(
					'_import_documents_source'  => $source,
					'_import_documents_version' => $document['version'],
					'_import_documents_files'   => $files,
				),
			)
		)
	);
}
