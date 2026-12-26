<?php
/**
 * Admin app: filters of the lists of posts for numbers and dates.
 *
 * A plugin stores a number or a date as meta, and registers it with a label. The list can then show it, filter by it
 * and sort by it.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * With more posts of a type than this, its list does not filter or sort by meta.
 *
 * The values of meta have no index, so the database reads all of them. Measured with MySQL 8.4, this takes up to 80 ms
 * for 5,000 posts, and one to two seconds for 50,000.
 */
const WP_ADMIN_APP_MAX_POSTS_FOR_META = 20000;

/**
 * Returns the meta of a post type that its list can filter and sort by.
 *
 * Meta that is not in the REST API is only for some people. A list that filters by it would tell the others its value.
 *
 * @param string $post_type The post type.
 * @return array[] The `key` and the `type` of each, which is 'number' or 'date', by the ID of its field. Nothing when
 *                 there are too many posts.
 */
function wp_admin_app_get_filterable_meta( $post_type ) {
	$meta = array();
	if ( array_sum( (array) wp_count_posts( $post_type ) ) > WP_ADMIN_APP_MAX_POSTS_FOR_META ) {
		return $meta;
	}
	foreach ( get_registered_meta_keys( 'post', $post_type ) + get_registered_meta_keys( 'post' ) as $key => $args ) {
		$rest = $args['show_in_rest'];
		if ( ! $rest || ! $args['single'] ) {
			continue;
		}
		$is_date = 'string' === $args['type'] && 'date' === ( $rest['schema']['format'] ?? '' );
		if ( $is_date || in_array( $args['type'], array( 'integer', 'number' ), true ) ) {
			$meta[ 'meta.' . ( $rest['name'] ?? $key ) ] = array(
				'key'  => $key,
				'type' => $is_date ? 'date' : 'number',
			);
		}
	}
	return $meta;
}

/**
 * Adds the filters for numbers and dates to the fields of a list.
 *
 * @param array[] $fields    The fields.
 * @param string  $post_type The post type.
 * @return array[] The fields.
 */
function wp_admin_app_add_filters_to_fields( $fields, $post_type ) {
	$meta = wp_admin_app_get_filterable_meta( $post_type );
	foreach ( $fields as &$field ) {
		if ( in_array( $field['id'], array( 'date', 'last_edited_date' ), true ) ) {
			$field['filterBy'] = array( 'operators' => array( 'before', 'after', 'inThePast', 'over' ) );
		} elseif ( isset( $meta[ $field['id'] ] ) && empty( $field['elements'] ) ) {
			$field['enableSorting'] = true;
			$field['filterBy']      = array( 'operators' => 'date' === $meta[ $field['id'] ]['type'] ? array( 'before', 'after' ) : array( 'greaterThan', 'lessThan', 'is', 'isNot' ) );
		}
	}
	return $fields;
}

/**
 * Returns the condition for `date_query` of a filter by a date.
 *
 * @param array  $filter The filter, with a date, or with an amount of time such as `array( 'value' => 7, 'unit' => 'days' )`.
 * @param string $column The column of the posts table.
 * @return array|null The condition, or null when the filter has no value yet.
 */
function wp_admin_app_get_date_condition( $filter, $column ) {
	$value    = $filter['value'] ?? null;
	$operator = $filter['operator'] ?? '';
	if ( in_array( $operator, array( 'inThePast', 'over' ), true ) ) {
		$amount = (int) ( $value['value'] ?? 0 );
		$unit   = $value['unit'] ?? '';
		// More than that is before every post, and PHP can not calculate with any number.
		if ( $amount < 1 || $amount > 10000 || ! in_array( $unit, array( 'days', 'weeks', 'months', 'years' ), true ) ) {
			return null;
		}
		$date     = current_datetime()->modify( "-$amount $unit" )->format( 'Y-m-d H:i:s' );
		$operator = 'over' === $operator ? 'before' : 'after';
	} else {
		$date = is_array( $value ) ? reset( $value ) : $value;
	}
	if ( ! is_string( $date ) || '' === $date || ! in_array( $operator, array( 'before', 'after' ), true ) ) {
		return null;
	}
	return array(
		'column'  => $column,
		$operator => $date,
	);
}

/**
 * Adds the conditions and the order by meta to the query of a list.
 *
 * `meta_query` joins the table once for each condition, and leaves out the posts without a value when it sorts.
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param string[] $clauses The clauses of the query.
 * @param WP_Query $query   The query.
 * @return string[] The clauses.
 */
function wp_admin_app_add_meta_clauses( $clauses, $query ) {
	global $wpdb;

	$signs = array(
		'is'          => '=',
		'isNot'       => '<>',
		'greaterThan' => '>',
		'lessThan'    => '<',
		'after'       => '>',
		'before'      => '<',
	);
	foreach ( $query->get( 'wp_admin_app_meta_filters', array() ) as $filter ) {
		$sign = $signs[ $filter['operator'] ] ?? '=';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The signs of the list above.
		$condition = 'number' === $filter['type']
			? $wpdb->prepare( "app_filter.meta_value + 0 $sign %f", $filter['value'] )
			: $wpdb->prepare( "app_filter.meta_value $sign %s", $filter['value'] );
		// phpcs:enable

		// A post without a value is not one with 0.
		$clauses['where'] .= $wpdb->prepare( " AND EXISTS ( SELECT 1 FROM $wpdb->postmeta AS app_filter WHERE app_filter.post_id = $wpdb->posts.ID AND app_filter.meta_key = %s AND app_filter.meta_value <> ''", $filter['key'] ) . " AND $condition )";
	}

	$sort = $query->get( 'wp_admin_app_meta_sort' );
	if ( $sort ) {
		$order              = 'ASC' === $sort['order'] ? 'ASC' : 'DESC';
		$value              = 'number' === $sort['type'] ? 'app_sort.meta_value + 0' : 'app_sort.meta_value';
		$clauses['join']   .= $wpdb->prepare( " LEFT JOIN $wpdb->postmeta AS app_sort ON ( app_sort.post_id = $wpdb->posts.ID AND app_sort.meta_key = %s )", $sort['key'] );
		$clauses['orderby'] = "( app_sort.meta_value IS NULL OR app_sort.meta_value = '' ), $value $order, $wpdb->posts.ID $order";
	}
	return $clauses;
}

/**
 * Returns the phrases of a field for the sentence about the list. Each one is complete on its own, so that a
 * translator can write it without knowing the others.
 *
 * @param array $field The field.
 * @return string[]|null The phrases by operator, by operator and value, or by direction.
 */
function wp_admin_app_get_phrases( $field ) {
	if ( isset( $field['phrases'] ) ) {
		return $field['phrases'];
	}
	if ( isset( $field['taxonomy'] ) || 'array' === ( $field['type'] ?? '' ) ) {
		return array(
			/* translators: A condition for the items of a list, as in "Pages in Courses". %s: Names of categories. */
			'isAny'  => _x( 'in %s', 'what a list shows' ),
			/* translators: As in "Pages in Courses and Events". %s: Names of categories. */
			'isAll'  => _x( 'in %s', 'what a list shows' ),
			/* translators: As in "Pages not in Courses". %s: Names of categories. */
			'isNone' => _x( 'not in %s', 'what a list shows' ),
		);
	}
	return match ( $field['id'] ) {
		'author' => array(
			/* translators: As in "Pages by Anna or Ben". %s: Names of people. */
			'isAny'  => _x( 'by %s', 'what a list shows' ),
			/* translators: As in "Pages not by Anna". %s: Names of people. */
			'isNone' => _x( 'not by %s', 'what a list shows' ),
		),
		'status' => array(
			/* translators: As in "Pages that are published". Use words that fit all types of content. */
			'is:publish' => _x( 'that are published', 'what a list shows' ),
			/* translators: As in "Pages that are drafts". Use words that fit all types of content. */
			'is:draft'   => _x( 'that are drafts', 'what a list shows' ),
			/* translators: As in "Pages that wait for a review". Use words that fit all types of content. */
			'is:pending' => _x( 'that wait for a review', 'what a list shows' ),
			/* translators: As in "Pages that are scheduled". Use words that fit all types of content. */
			'is:future'  => _x( 'that are scheduled', 'what a list shows' ),
			/* translators: As in "Pages in the trash". */
			'is:trash'   => _x( 'in the trash', 'what a list shows' ),
			/* translators: As in "Pages with the status Draft or Pending". %s: Names of statuses. */
			'isAny'      => _x( 'with the status %s', 'what a list shows' ),
			/* translators: As in "Pages with the status Draft". %s: The name of a status. */
			'is'         => _x( 'with the status %s', 'what a list shows' ),
			/* translators: As in "Pages without the status Draft". %s: Names of statuses. */
			'isNone'     => _x( 'without the status %s', 'what a list shows' ),
		),
		'date' => array(
			/* translators: As in "Posts from before March 3". %s: A date. */
			'before'    => _x( 'from before %s', 'what a list shows' ),
			/* translators: As in "Posts from after March 3". %s: A date. */
			'after'     => _x( 'from after %s', 'what a list shows' ),
			/* translators: As in "Posts from the last 7 days". %s: A time. */
			'inThePast' => _x( 'from the last %s', 'what a list shows' ),
			/* translators: As in "Posts older than 2 years". %s: A time. */
			'over'      => _x( 'older than %s', 'what a list shows' ),
		),
		'last_edited_date' => array(
			/* translators: As in "Posts last edited before March 3". %s: A date. */
			'before'    => _x( 'last edited before %s', 'what a list shows' ),
			/* translators: As in "Posts last edited after March 3". %s: A date. */
			'after'     => _x( 'last edited after %s', 'what a list shows' ),
			/* translators: As in "Posts edited in the last 7 days". %s: A time. */
			'inThePast' => _x( 'edited in the last %s', 'what a list shows' ),
			/* translators: As in "Posts not edited for 2 years". %s: A time. */
			'over'      => _x( 'not edited for %s', 'what a list shows' ),
			'desc'      => _x( 'Last edited first', 'what a list shows' ),
			'asc'       => _x( 'Not edited for the longest time first', 'what a list shows' ),
		),
		'title'  => array(
			'asc'  => _x( 'A to Z', 'what a list shows' ),
			'desc' => _x( 'Z to A', 'what a list shows' ),
		),
		default  => null,
	};
}
