<?php
/**
 * The site details on the General Settings screen.
 *
 * @since 7.3.0
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the site details to the General Settings screen.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_add_site_details_field() {
	add_settings_field( 'site_details', __( 'Site Details' ), '_wp_site_details_field', 'general' );
}
add_action( 'admin_init', '_wp_add_site_details_field' );

/**
 * Prints the table to edit the site details.
 *
 * It ends with an empty row, so that a detail can be added without JavaScript.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_site_details_field() {
	$types   = array(
		'string' => _x( 'Text', 'site detail type' ),
		'date'   => _x( 'Date', 'site detail type' ),
		'url'    => _x( 'Link', 'site detail type' ),
	);
	$inputs  = array(
		'string' => 'text',
		'date'   => 'date',
		'url'    => 'url',
	);
	$details = array_merge(
		get_option( 'site_details', array() ),
		array(
			array(
				'key'   => '',
				'label' => '',
				'type'  => 'string',
				'value' => '',
			),
		)
	);
	?>
<table class="site-details">
	<thead>
		<tr>
			<th scope="col" id="site-details-label"><?php _ex( 'Name', 'site detail' ); ?></th>
			<th scope="col" id="site-details-type"><?php _ex( 'Type', 'site detail' ); ?></th>
			<th scope="col" id="site-details-value"><?php _ex( 'Value', 'site detail' ); ?></th>
			<td></td>
		</tr>
	</thead>
	<tbody>
	<?php
	foreach ( $details as $index => $detail ) :
		$name = "site_details[$index]";
		?>
		<tr>
			<td>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[key]" value="<?php echo esc_attr( $detail['key'] ); ?>" />
				<input type="text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $detail['label'] ); ?>" aria-labelledby="site-details-label" />
			</td>
			<td>
				<select name="<?php echo esc_attr( $name ); ?>[type]" aria-labelledby="site-details-type">
				<?php foreach ( $types as $type => $label ) : ?>
					<option value="<?php echo esc_attr( $type ); ?>" data-input="<?php echo esc_attr( $inputs[ $type ] ); ?>"<?php selected( $type, $detail['type'] ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
				</select>
			</td>
			<td>
				<input type="<?php echo esc_attr( $inputs[ $detail['type'] ] ); ?>" name="<?php echo esc_attr( $name ); ?>[value]" value="<?php echo esc_attr( $detail['value'] ); ?>" aria-labelledby="site-details-value" />
			</td>
			<td>
				<button type="button" class="button-link button-link-delete site-details-remove hide-if-no-js"><?php _e( 'Remove' ); ?></button>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<p><button type="button" class="button site-details-add hide-if-no-js"><?php _e( 'Add detail' ); ?></button></p>
<p class="description"><?php _e( 'Facts that many pages mention, such as a phone number or a price. To use one, type <code>//</code> in a text, or search for it when you add a link. When you change it here, it changes everywhere.' ); ?></p>
	<?php
	ob_start();
	?>
<script>
( function () {
	const getInput = ( row, name ) => row.querySelector( `[name$="[${ name }]"]` );

	function clear( row ) {
		for ( const input of row.querySelectorAll( 'input' ) ) {
			input.value = '';
		}
		getInput( row, 'type' ).selectedIndex = 0;
		getInput( row, 'value' ).type = 'text';
	}

	document.addEventListener( 'change', ( { target } ) => {
		const row = target.closest( '.site-details tr' );
		if ( row && target === getInput( row, 'type' ) ) {
			getInput( row, 'value' ).type = target.selectedOptions[ 0 ].dataset.input;
		}
	} );

	document.addEventListener( 'click', ( { target } ) => {
		const body = document.querySelector( '.site-details tbody' );
		if ( target.closest( '.site-details-add' ) ) {
			const row = body.rows[ 0 ].cloneNode( true );
			const index = Date.now();
			for ( const input of row.querySelectorAll( '[name]' ) ) {
				input.name = input.name.replace( /\d+/, index );
			}
			clear( row );
			body.append( row );
			getInput( row, 'label' ).focus();
		} else if ( target.closest( '.site-details-remove' ) ) {
			const row = target.closest( 'tr' );
			// The last row stays, to add another one.
			if ( body.rows.length === 1 ) {
				clear( row );
			} else {
				row.remove();
			}
			document.querySelector( '.site-details-add' ).focus();
			// Lets the screen know about the change.
			body.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		}
	} );
} )();
</script>
	<?php
	wp_print_inline_script_tag( wp_remove_surrounding_empty_script_tags( ob_get_clean() ) );
}
