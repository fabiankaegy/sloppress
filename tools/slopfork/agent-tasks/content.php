<?php
/**
 * Fills the test site with a small pottery studio, and with the mess that a real site has: opening hours in five places,
 * a box that three people wrote in three ways, a footer that somebody changed, and posts that an import has broken.
 *
 * All of it is made up. The IDs go into `ids.json`, for the checks in `tasks.mjs`.
 */

$_SERVER['HTTP_HOST'] = '127.0.0.1:' . getenv( 'PORT' );
require getenv( 'AGENT_TASKS_FOLDER' ) . '/site/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
wp_set_current_user( 1 );

/** Returns a block of core, in the format of the abilities. */
function agent_tasks_block( string $name, array $attributes = array(), array $inner_blocks = array() ): array {
	return array(
		'name'        => "core/{$name}",
		'attributes'  => $attributes,
		'innerBlocks' => $inner_blocks,
	);
}

function agent_tasks_paragraph( string $content ): array {
	return agent_tasks_block( 'paragraph', array( 'content' => $content ) );
}

function agent_tasks_heading( string $content, int $level = 2 ): array {
	return agent_tasks_block( 'heading', compact( 'content', 'level' ) );
}

function agent_tasks_button( string $text, string $url ): array {
	return agent_tasks_block( 'buttons', array(), array( agent_tasks_block( 'button', compact( 'text', 'url' ) ) ) );
}

function agent_tasks_list( string ...$items ): array {
	return agent_tasks_block( 'list', array(), array_map( static fn( $content ) => agent_tasks_block( 'list-item', compact( 'content' ) ), $items ) );
}

function agent_tasks_table( array $rows, array $head = array() ): array {
	$get_rows = static fn( array $rows, string $tag ) => array_map(
		static fn( $row ) => array(
			'cells' => array_map(
				static fn( $content ) => array(
					'content' => $content,
					'tag'     => $tag,
				),
				$row
			),
		),
		$rows
	);
	return agent_tasks_block(
		'table',
		array_filter(
			array(
				'head' => $get_rows( $head, 'th' ),
				'body' => $get_rows( $rows, 'td' ),
			)
		)
	);
}

/** Returns an instance of a synced pattern: one with an ID, or one of the components of the theme. */
function agent_tasks_pattern( $ref, array $texts = array(), array $options = array() ): array {
	return agent_tasks_block(
		'block',
		array_filter(
			array(
				'ref'     => is_int( $ref ) ? $ref : "components-demo/{$ref}",
				'content' => array_map( static fn( $content ) => compact( 'content' ), $texts ),
				'options' => $options,
			)
		)
	);
}

function agent_tasks_stop( WP_Error $error ): void {
	fwrite( STDERR, implode( "\n", $error->get_error_messages() ) . "\n" );
	exit( 1 );
}

/** Adds a post, from blocks or from markup. Returns its ID. */
function agent_tasks_add( string $type, string $title, $content, array $more = array() ): int {
	$content = is_array( $content ) ? WP_Block_Markup::create_content( $content, $type ) : $content;
	if ( is_wp_error( $content ) ) {
		agent_tasks_stop( $content );
	}
	$post = $more + array(
		'post_type'    => $type,
		'post_title'   => $title,
		'post_content' => $content,
		'post_status'  => 'publish',
	);
	$id   = wp_insert_post( wp_slash( $post ), true );
	if ( is_wp_error( $id ) ) {
		agent_tasks_stop( $id );
	}
	return $id;
}

$ids = array();

// The media library. Some images have no alternative text.
$images = array(
	'flowers'    => array( 'botany-flowers', 'Flowers for glazing', 'Dried flowers on a table', '' ),
	'typewriter' => array( 'typewriter', 'Typewriter in the office', '', 'The typewriter that writes our invoices' ),
	'tom'        => array( 'man-in-hat', 'Tom at the wheel', '', 'Tom, who runs the wheel course' ),
	'factory'    => array( 'ruins-image', 'Old brick factory', '', 'The old brick factory where we started' ),
	'glaze'      => array( 'coral-square', 'Coral glaze', 'A coral colored glaze', '' ),
	'studio'     => array( 'location', 'Studio from outside', 'The studio from the street', '' ),
);
foreach ( $images as $key => list( $file, $image_title, $alt, $caption ) ) {
	$upload = wp_upload_bits( sanitize_title( $image_title ) . '.webp', null, file_get_contents( get_template_directory() . "/assets/images/{$file}.webp" ) );
	$id     = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/webp',
			'post_title'     => $image_title,
			'post_excerpt'   => $caption,
		),
		$upload['file']
	);
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	$ids['images'][ $key ] = $id;
}
$get_image = static fn( string $key, array $more = array() ) => agent_tasks_block(
	'image',
	$more + array(
		'id'       => $ids['images'][ $key ],
		'url'      => wp_get_attachment_image_url( $ids['images'][ $key ], 'large' ),
		'sizeSlug' => 'large',
		'alt'      => $images[ $key ][2],
	)
);

// Synced patterns that somebody made in the editor.
$ids['hours'] = agent_tasks_add(
	'wp_block',
	'Opening hours',
	array( agent_tasks_table( array( array( 'Tuesday to Friday', '11 am – 7 pm' ), array( 'Saturday', '10 am – 2 pm' ), array( 'Sunday and Monday', 'closed' ) ) ) )
);
$ids['quote'] = agent_tasks_add(
	'wp_block',
	'Anna about the wheel course',
	array( agent_tasks_block( 'quote', array( 'citation' => 'Anna, wheel course' ), array( agent_tasks_paragraph( 'After four evenings I drank coffee from my own cup.' ) ) ) )
);

// Pages.
$ids['home'] = agent_tasks_add(
	'page',
	'Home',
	array(
		agent_tasks_pattern(
			'hero',
			array(
				'Title' => 'Make something with your hands',
				'Text'  => 'Courses for beginners, and an open studio for everyone else.',
			)
		),
		agent_tasks_pattern( 'cards', array( 'Title' => 'What you can do here' ) ),
		agent_tasks_pattern( $ids['quote'] ),
		agent_tasks_pattern(
			'call-to-action',
			array(
				'Title' => 'Come by and try it',
				'Text'  => 'Studio Nord has room for twelve people. A trial evening is free.',
			)
		),
	)
);

$get_course     = static fn( string $name, int $price, string $text ) => agent_tasks_block(
	'column',
	array(),
	array( agent_tasks_heading( $name, 3 ), agent_tasks_paragraph( "<strong>{$price} €</strong>" ), agent_tasks_paragraph( $text ) )
);
$ids['courses'] = agent_tasks_add(
	'page',
	'Courses',
	array(
		agent_tasks_paragraph( 'All courses are at Studio Nord, in small groups.' ),
		agent_tasks_block(
			'columns',
			array(),
			array(
				$get_course( 'Wheel', 140, 'Four evenings. You make cups and bowls.' ),
				$get_course( 'Hand building', 95, 'Two afternoons, without a wheel.' ),
				$get_course( 'Glazing', 60, 'One day. Bring pieces that you made.' ),
			)
		),
		agent_tasks_heading( 'Good to know' ),
		// These are not opening hours, so they must stay.
		agent_tasks_paragraph( 'The Saturday course runs from 10 am to 2 pm, with a break for lunch.' ),
		agent_tasks_pattern( $ids['quote'] ),
	)
);
$ids['about']   = agent_tasks_add(
	'page',
	'About us',
	array(
		$get_image( 'factory', array( 'align' => 'wide' ) ),
		agent_tasks_paragraph( 'We started Studio Nord in 2011, in an old brick factory.' ),
		agent_tasks_heading( 'Who we are' ),
		$get_image( 'tom' ),
		agent_tasks_heading( 'When to find us' ),
		agent_tasks_paragraph( 'On Saturdays we are open from 10 am to 2 pm, and during the week until 7 pm.' ),
		$get_image( 'typewriter' ),
	)
);
$ids['contact'] = agent_tasks_add(
	'page',
	'Contact',
	array(
		agent_tasks_block(
			'columns',
			array(),
			array(
				agent_tasks_block(
					'column',
					array( 'width' => '66.66%' ),
					array(
						agent_tasks_heading( 'Write to us' ),
						agent_tasks_paragraph( 'Send an email to hello@example.org, or call 030 555 0134.' ),
						agent_tasks_heading( 'Opening hours' ),
						agent_tasks_pattern( $ids['hours'] ),
					)
				),
				agent_tasks_block(
					'column',
					array(
						'width'    => '33.33%',
						'metadata' => array( 'name' => 'Sidebar' ),
					),
					array(
						agent_tasks_block(
							'media-text',
							array(
								'mediaId'   => $ids['images']['studio'],
								'mediaType' => 'image',
								'mediaUrl'  => wp_get_attachment_image_url( $ids['images']['studio'], 'large' ),
								'mediaAlt'  => $images['studio'][2],
								'metadata'  => array( 'name' => 'Card' ),
							),
							array( agent_tasks_heading( 'Visit the studio', 3 ), agent_tasks_paragraph( 'Ring the bell at the green door.' ), agent_tasks_button( 'Show the way', '/visit-us/' ) )
						),
					)
				),
			)
		),
	)
);
$ids['visit']   = agent_tasks_add(
	'page',
	'Visit us',
	array(
		agent_tasks_paragraph( 'Take the tram to the brick factory. The entrance is in the yard.' ),
		$get_image( 'studio' ),
		agent_tasks_heading( 'Opening hours' ),
		agent_tasks_pattern( $ids['hours'] ),
	)
);
$ids['autumn']  = agent_tasks_add(
	'page',
	'Autumn offer',
	array(
		agent_tasks_pattern(
			'hero',
			array(
				'Title' => '15 % off in October',
				'Text'  => 'All courses that start in October cost 15 % less. Your code is AUTUMN15.',
			),
			array( 'color' => 'yellow' )
		),
		agent_tasks_heading( 'How it works' ),
		agent_tasks_list( 'Choose a course that starts in October.', 'Enter the code AUTUMN15 when you book.', 'Bring a friend, and both of you save.' ),
		agent_tasks_table(
			array( array( 'Wheel', '140 €', '119 €' ), array( 'Hand building', '95 €', '80.75 €' ), array( 'Glazing', '60 €', '51 €' ) ),
			array( array( 'Course', 'Before', 'In October' ) )
		),
		agent_tasks_pattern(
			'testimonial',
			array(
				'Quote'  => 'The best present I ever gave myself.',
				'Source' => 'Paul, hand building',
			)
		),
		agent_tasks_pattern(
			'call-to-action',
			array(
				'Title' => 'Book until 31 October',
				'Text'  => 'There are 24 places at this price.',
			),
			array( 'color' => 'yellow' )
		),
	)
);

$ids['workshops'] = agent_tasks_add( 'page', 'Workshops for companies', array( agent_tasks_paragraph( 'A day in the studio for up to twelve colleagues, with lunch.' ), agent_tasks_button( 'Ask for a date', '/contact/' ) ) );
$ids['imprint']   = agent_tasks_add( 'page', 'Imprint', array( agent_tasks_paragraph( 'Studio Nord, Brick Lane 4, Berlin. Phone: 030 555 0134.' ) ) );
$ids['journal']   = agent_tasks_add( 'page', 'Journal', '' );
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $ids['home'] );
update_option( 'page_for_posts', $ids['journal'] );

// The menu in the header.
$links = '';
foreach ( array(
	'courses' => 'Courses',
	'about'   => 'About us',
	'visit'   => 'Visit us',
	'contact' => 'Contact',
	'journal' => 'Journal',
) as $key => $label ) {
	$links .= get_comment_delimited_block_content(
		'core/navigation-link',
		array(
			'label' => $label,
			'type'  => 'page',
			'id'    => $ids[ $key ],
			'url'   => get_permalink( $ids[ $key ] ),
			'kind'  => 'post-type',
		),
		''
	);
}
$ids['menu'] = agent_tasks_add( 'wp_navigation', 'Main menu', $links );
update_option( 'site_menu', $ids['menu'] );

// The footer that somebody changed, with a wrong phone number.
$ids['footer'] = agent_tasks_add(
	'wp_template_part',
	'Footer',
	array(
		agent_tasks_block(
			'group',
			array( 'layout' => array( 'type' => 'constrained' ) ),
			array(
				agent_tasks_block(
					'columns',
					array( 'align' => 'wide' ),
					array(
						agent_tasks_block( 'column', array(), array( agent_tasks_block( 'site-title', array( 'level' => 0 ) ), agent_tasks_paragraph( 'Studio Nord, Brick Lane 4, Berlin' ) ) ),
						agent_tasks_block( 'column', array(), array( agent_tasks_paragraph( 'Tue – Fri 11 am – 7 pm<br>Sat 10 am – 2 pm' ) ) ),
						agent_tasks_block( 'column', array(), array( agent_tasks_paragraph( 'Phone: <a href="tel:+49305550143">030 555 0143</a>' ), agent_tasks_paragraph( 'hello@example.org' ) ) ),
					)
				),
			)
		),
	),
	array( 'post_name' => 'footer' )
);
wp_set_object_terms( $ids['footer'], 'components-demo', 'wp_theme' );
wp_set_object_terms( $ids['footer'], 'footer', 'wp_template_part_area' );

// Posts. Most of them end with a box that three people wrote in three ways.
$boxes  = array(
	agent_tasks_block(
		'group',
		array(
			'className' => 'old-box',
			'style'     => array( 'border' => array( 'width' => '2px' ) ),
			'layout'    => array( 'type' => 'constrained' ),
		),
		array( agent_tasks_heading( 'Want to try it yourself?' ), agent_tasks_paragraph( 'Call us at 030 555 0134.' ), agent_tasks_button( 'Book a course', '/courses/' ) )
	),
	agent_tasks_block(
		'group',
		array( 'layout' => array( 'type' => 'constrained' ) ),
		array( agent_tasks_heading( 'Want to try it yourself?', 3 ), agent_tasks_paragraph( 'Give us a call: 030 555 0134' ), agent_tasks_button( 'Book now', '/courses/' ) )
	),
	agent_tasks_block(
		'group',
		array(
			'className' => 'old-box',
			'layout'    => array( 'type' => 'constrained' ),
		),
		array( agent_tasks_paragraph( '<strong>Want to try it yourself?</strong>' ), agent_tasks_button( 'Book a course', '/courses/' ) )
	),
);
$titles = array(
	'How to center clay',
	'Five glazes for beginners',
	'What happens in the kiln',
	'Repairing a cup with gold',
	'Our new clay from Westerwald',
	'Handles that do not break',
	'A visit to Studio Nord',
	'Raku in the yard',
	'Why pots crack',
	'Tools you really need',
	'Throwing with cold hands',
	'The year in pictures',
	'A bowl in ten minutes',
	'Salt glaze',
	'How we recycle clay',
	'Plates that stay flat',
	'Children in the studio',
	'First firing of the year',
	'Slip and score',
	'What to do with failed pots',
	'Open day in May',
	'Teapots are hard',
	'Colors from the garden',
	'Porcelain for the first time',
	'The history of the wheel',
	'A shelf for drying',
	'Glaze recipes',
	'Winter market',
	'New opening hours',
	'Thank you, Lea',
);
// What an import, or somebody who edits the HTML, does to a post.
$mistakes = array(
	'The history of the wheel' => static fn( string $markup ) => str_replace( '<h2 class="wp-block-heading">What you need</h2>', '<h3 class="wp-block-heading big">What you need</h3>', $markup ),
	'Glaze recipes'            => static fn( string $markup ) => $markup . "\n\n<!-- wp:block {\"ref\":99999} /-->",
	'Winter market'            => static fn( string $markup ) => str_replace( '<p>Take your time.', '<p>Take <b>your</div> time.', $markup ),
);
foreach ( $titles as $index => $post_title ) {
	$blocks = array(
		agent_tasks_paragraph( "{$post_title}: this is what we learned about it this month." . ( 0 === $index % 5 ? ' You can see it at Studio Nord.' : '' ) ),
		agent_tasks_heading( 'What you need' ),
		agent_tasks_list( 'Clay', 'Water', 'Patience' ),
		agent_tasks_paragraph( 'Take your time. Nobody makes a good one on the first day.' ),
	);
	if ( 'Raku in the yard' === $post_title ) {
		$blocks[] = agent_tasks_paragraph( 'You can watch on Saturdays while the shop is open (10 am – 2 pm).' );
	} elseif ( 'New opening hours' === $post_title ) {
		$blocks = array( agent_tasks_paragraph( 'From March, the shop is open on Saturdays from 10 am to 2 pm.' ) );
	}
	if ( $index < 22 ) {
		$blocks[] = $boxes[ $index % 3 ];
	}
	$markup = WP_Block_Markup::create_content( $blocks, 'post' );
	$id     = agent_tasks_add(
		'post',
		$post_title,
		isset( $mistakes[ $post_title ] ) ? $mistakes[ $post_title ]( $markup ) : $markup,
		array( 'post_date' => gmdate( 'Y-m-d 09:00:00', strtotime( '2026-01-05' ) + $index * 11 * DAY_IN_SECONDS ) )
	);
	if ( 0 === $index % 4 ) {
		$ids['without_image'][] = $id;
	} else {
		set_post_thumbnail( $id, array_values( $ids['images'] )[ $index % 6 ] );
	}
	$ids['posts'][ $post_title ] = $id;
}
$ids['broken'] = array_keys( $mistakes );
foreach ( array( 'the program', 'how to get there', 'what to bring' ) as $topic ) {
	$ids['festival'][ $topic ] = agent_tasks_add( 'post', "Summer festival: {$topic}", array( agent_tasks_paragraph( 'More soon.' ) ), array( 'post_status' => 'draft' ) );
}

// The service that has the documents. It is part of the test site, so any key works.
$connected = wp_connect_connector( 'documents-demo', 'demo' );
if ( is_wp_error( $connected ) ) {
	agent_tasks_stop( $connected );
}

// A site that has been running for a while knows where everything is used.
while ( ! WP_Uses_Index::is_complete() ) {
	WP_Uses_Index::count_next();
}
file_put_contents( getenv( 'AGENT_TASKS_FOLDER' ) . '/ids.json', wp_json_encode( $ids, JSON_PRETTY_PRINT ) );
