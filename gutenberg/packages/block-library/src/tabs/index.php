<?php
/**
 * Tabs Block
 *
 * @package WordPress
 */

/**
 * Extract tabs list from tab-panel innerblocks.
 *
 * @since 7.1.0
 *
 * @param array  $innerblocks Parsed inner blocks of tabs block.
 * @param string $tabs_id     Unique ID for the tabs instance, used to generate tab IDs.
 *
 * @return array List of tab IDs.
 */
function block_core_tabs_generate_tabs_list( array $innerblocks = array(), string $tabs_id = '' ): array {
	$tabs_list = array();

	// Find tab-panel block
	foreach ( $innerblocks as $inner_block ) {
		if ( 'core/tab-panels' === ( $inner_block['blockName'] ?? '' ) ) {
			$tab_number = 1;
			foreach ( $inner_block['innerBlocks'] ?? array() as $tab_block ) {
				if ( 'core/tab-panel' === ( $tab_block['blockName'] ?? '' ) ) {
					$attrs = $tab_block['attrs'] ?? array();

					$tab_id = ! empty( $attrs['anchor'] )
						? $attrs['anchor']
						: ( ! empty( $tabs_id )
							? $tabs_id . '-tab-' . $tab_number
							: 'tab-' . $tab_number );

					// Escaped where it's output, so escaping here would double-escape it.
					$tabs_list[] = (string) $tab_id;
					++$tab_number;
				}
			}
			break;
		}
	}

	return $tabs_list;
}

/**
 * Filter to provide tabs list context to core/tabs and core/tab-list blocks.
 * It is more performant to do this here, once, rather than in the tabs render and tabs context filters.
 * In this way core/tabs is both a provider and a consumer of the core/tabs-list context.
 *
 * @since 7.1.0
 *
 * @param array $context      Default block context.
 * @param array $parsed_block The block being rendered.
 *
 * @return array Modified context.
 */
function block_core_tabs_provide_context( array $context, array $parsed_block ): array {
	if ( 'core/tabs' === $parsed_block['blockName'] ) {
		static $seen_ids = array();

		$anchor = $parsed_block['attrs']['anchor'] ?? '';
		$anchor = is_string( $anchor ) ? $anchor : '';

		/*
		 * Use the anchor as the tabs ID the first time it is rendered, so links
		 * to its tabs keep working. A repeat render (e.g. a synced pattern used
		 * twice) gets a generated ID, so its tab IDs don't clash. Every ID used
		 * is recorded so generated IDs and anchors never collide.
		 */
		if ( '' !== $anchor && ! isset( $seen_ids[ $anchor ] ) ) {
			$tabs_id = $anchor;
		} else {
			do {
				$tabs_id = wp_unique_prefixed_id( '' !== $anchor ? $anchor . '__' : 'tabs_' );
			} while ( isset( $seen_ids[ $tabs_id ] ) );
		}

		$seen_ids[ $tabs_id ] = true;

		$tabs_list                 = block_core_tabs_generate_tabs_list( $parsed_block['innerBlocks'] ?? array(), $tabs_id );
		$context['core/tabs-list'] = $tabs_list;
		$context['core/tabs-id']   = $tabs_id;

		// Tabs that are an accordion in some spaces have their buttons next to the panels.
		$context['core/tabs-accordion'] = wp_get_block_display_as( 'core/tabs', $parsed_block['attrs']['style'] ?? null )
			? block_core_tabs_get_accordion_parts( $parsed_block['innerBlocks'] ?? array(), $tabs_list, $parsed_block['attrs']['activeTabIndex'] ?? 0 )
			: null;
	}

	return $context;
}
add_filter( 'render_block_context', 'block_core_tabs_provide_context', 10, 2 );

/**
 * Gets what the panels need to be an accordion.
 *
 * The buttons are saved in the tab list. An accordion has each one in a heading in front of its
 * panel, and that is also what reads right without JavaScript.
 *
 * @since 7.3.0
 *
 * @param array $inner_blocks Parsed inner blocks of tabs block.
 * @param array $tabs_list    IDs of the tabs.
 * @param mixed $active       Index of the tab that is open at first.
 * @return array{ buttons: string[], level: int, active: int }|null HTML of the buttons, the level of the headings, and the
 *                                                                 index of the panel that is open. Null if the tab list
 *                                                                 does not fit the panels.
 */
function block_core_tabs_get_accordion_parts( array $inner_blocks, array $tabs_list, $active ): ?array {
	$buttons = array();
	$levels  = array();
	$collect = static function ( array $blocks ) use ( &$collect, &$levels ): void {
		foreach ( $blocks as $block ) {
			if ( 'core/heading' === ( $block['blockName'] ?? '' ) ) {
				$levels[] = (int) ( $block['attrs']['level'] ?? 2 );
			}
			$collect( $block['innerBlocks'] ?? array() );
		}
	};
	foreach ( $inner_blocks as $inner_block ) {
		if ( 'core/tab-list' === ( $inner_block['blockName'] ?? '' ) ) {
			// A button can not have another one in it.
			preg_match_all( '~<button\b.*?</button>~s', $inner_block['innerHTML'] ?? '', $matches );
			$buttons = $matches[0];
		} elseif ( 'core/tab-panels' === ( $inner_block['blockName'] ?? '' ) ) {
			$collect( $inner_block['innerBlocks'] ?? array() );
		}
	}

	return $buttons && count( $buttons ) === count( $tabs_list ) ? array(
		'buttons' => $buttons,
		'active'  => is_int( $active ) && isset( $tabs_list[ $active ] ) ? $active : 0,
		// One above the headings in the panels, and otherwise the default of the Accordion block.
		'level'   => $levels ? min( 6, max( 2, min( $levels ) - 1 ) ) : 3,
	) : null;
}

/**
 * Render callback for core/tabs.
 *
 * @since 7.1.0
 *
 * @param array     $attributes Block attributes.
 * @param string    $content    Block content.
 * @param \WP_Block $block      WP_Block instance.
 *
 * @return string Updated HTML.
 */
function block_core_tabs_render_block_callback( array $attributes, string $content, \WP_Block $block ): string {
	$tabs_list = $block->context['core/tabs-list'] ?? array();
	$tabs_id   = $block->context['core/tabs-id'] ?? null;

	// A default tab index can be left past the last tab, for example after
	// the default tab was removed. Fall back to the first tab so that a panel
	// is still shown.
	$active_tab_index = isset( $attributes['activeTabIndex'], $tabs_list[ $attributes['activeTabIndex'] ] )
		? $attributes['activeTabIndex']
		: 0;

	if ( empty( $tabs_id ) ) {
		// If malformed tabs, return early to avoid errors.
		return '';
	}

	$tag_processor = new WP_HTML_Tag_Processor( $content );

	$tag_processor->next_tag( array( 'class_name' => 'wp-block-tabs' ) );
	$tag_processor->set_attribute( 'data-wp-interactive', 'core/tabs' );

	$tag_processor->set_attribute(
		'data-wp-context',
		wp_json_encode(
			array(
				'tabsId'         => $tabs_id,
				'activeTabIndex' => $active_tab_index,
			) + ( empty( $block->context['core/tabs-accordion'] ) ? array() : array(
				'form'     => '',
				'openTabs' => array( $active_tab_index ),
			) )
		)
	);
	$tag_processor->set_attribute( 'data-wp-init', 'callbacks.activateTabByHash' );
	$tag_processor->set_attribute( 'data-wp-on-window--hashchange', 'callbacks.activateTabByHash' );

	if ( ! empty( $block->context['core/tabs-accordion'] ) ) {
		$tag_processor->set_attribute( 'data-wp-init---display-as', 'callbacks.initForm' );
		$tag_processor->set_attribute( 'data-wp-on--wp-display-as', 'callbacks.changeForm' );
		if ( $tag_processor->next_tag( array( 'class_name' => 'wp-block-tab-panels' ) ) ) {
			$tag_processor->set_attribute( 'data-display-as-class', 'accordion wp-block-accordion is-layout-flow wp-block-accordion-is-layout-flow' );
			$tag_processor->add_class( 'wp-block-accordion is-layout-flow wp-block-accordion-is-layout-flow' );
		}
		// The accordion looks like the one of the theme.
		foreach ( array( 'accordion', 'accordion-item', 'accordion-heading', 'accordion-panel' ) as $name ) {
			wp_enqueue_style( "wp-block-$name" );
		}
	}

	$output = $tag_processor->get_updated_html();

	// Text direction for the arrow keys, as the view script can't use `isRTL()`.
	wp_interactivity_config( 'core/tabs', array( 'isRTL' => is_rtl() ) );

	/**
	 * Builds a client side state for just this tabs instance, so each
	 * core/tabs block manages its own state, like context.
	 */
	wp_interactivity_state(
		'core/tabs',
		array(
			$tabs_id      => $tabs_list,
			// Without JavaScript, the buttons do nothing.
			'isUndecided' => static fn() => true,
		)
	);

	return $output;
}

/**
 * Registers the `core/tabs` block on the server.
 *
 * @since 7.1.0
 */
function register_block_core_tabs() {
	register_block_type_from_metadata(
		__DIR__ . '/tabs',
		array(
			'render_callback' => 'block_core_tabs_render_block_callback',
		)
	);
}
add_action( 'init', 'register_block_core_tabs' );
