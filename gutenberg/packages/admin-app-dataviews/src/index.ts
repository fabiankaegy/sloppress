/*
 * Shared DataViews runtime for admin list screens.
 */
import { hasTranslation, setLocaleData } from '@wordpress/i18n';

export * from '@wordpress/dataviews';

// The classic forms have it in lower case. Another language keeps its translation.
const REQUIRED = '%s (Required)';
if ( ! hasTranslation( REQUIRED ) ) {
	setLocaleData( { [ REQUIRED ]: [ '%s (required)' ] } );
}
