import { memo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/** The IDs of the classic buttons, by their name. Scripts of plugins look for both. */
const IDS = { save: 'publish', submit: 'submit' };

/**
 * The button that saves a form. `watchChanges()` turns it on when there is something to save, and
 * changes its text. So it never renders again.
 *
 * @param props
 * @param props.name The name of the classic button.
 */
export const SaveButton = memo( ( { name }: { name: keyof typeof IDS } ) => (
	<input
		type="submit"
		name={ name }
		id={ IDS[ name ] }
		className="button button-primary"
		defaultValue={ __( 'Save' ) }
		data-admin-app-save=""
		suppressHydrationWarning
	/>
) );
