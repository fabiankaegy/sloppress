<?php
/**
 * Plugin Name: Document Drafts
 * Description: Makes drafts from the documents of a connected service. For people, and for agents.
 * Requires PHP: 8.4
 *
 * An example of an import plugin. It only uses public functions of WordPress, see README.md.
 */

declare( strict_types = 1 );

/** Where a post is from: the connector and the ID of the document. */
const DOCUMENT_DRAFTS_ID_KEY = '_document_drafts_id';

/** The document as it was when it was imported. */
const DOCUMENT_DRAFTS_KEY = '_document_drafts_document';

/** A newer version of the document that somebody looks at. It replaces the one above when the post is saved. */
const DOCUMENT_DRAFTS_NEXT_KEY = '_document_drafts_next';

/** The version of the document that somebody has decided about in the editor. */
const DOCUMENT_DRAFTS_DECIDED_KEY = 'document_drafts_decided';

/** For a file in the media library: the file of a document that it was made from. */
const DOCUMENT_DRAFTS_FILE_KEY = '_document_drafts_file';

require __DIR__ . '/class-document-drafts-converter.php';
require __DIR__ . '/class-document-drafts-text.php';
require __DIR__ . '/class-document-drafts-file.php';
require __DIR__ . '/class-document-drafts-markdown.php';
require __DIR__ . '/fields.php';
require __DIR__ . '/documents.php';
require __DIR__ . '/abilities.php';
require __DIR__ . '/changes.php';
require __DIR__ . '/screen.php';

// Without a connected service, the plugin does nothing.
add_action(
	'init',
	static function () {
		wp_register_connector_use(
			'document-drafts/import',
			array(
				'label' => __( 'Drafts from documents', 'document-drafts' ),
				'needs' => array( 'core/document-query', 'core/document-get' ),
			)
		);
	}
);
