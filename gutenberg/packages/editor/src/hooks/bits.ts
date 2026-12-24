import { addFilter } from '@wordpress/hooks';
import { registerFormatType } from '@wordpress/rich-text';
import { bitCompleter } from '../components/bits/completer';
import { bitFormat } from '../components/bits/format';
import { BIT_FORMAT_NAME } from '../components/bits/utils';

// On import, so that the format is known when the content is parsed.
registerFormatType( BIT_FORMAT_NAME, bitFormat );

addFilter(
	'editor.Autocomplete.completers',
	'editor/autocompleters/bits',
	( completers: unknown[] = [] ) => [ ...completers, { ...bitCompleter } ]
);
