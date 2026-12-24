/**
 * Makes up content for stories, from what the attributes of a block and the primitives in its component say.
 */

const TITLES = [ 'Made to last', 'Drawn by hand', 'Open all winter', 'Built in a week' ];
const SHORT = [ 'Read more', 'Our work', 'Get in touch', 'All dates' ];
const TEXTS = [ 'A short text that says what this is about, in one or two sentences.', 'It is long enough to fill more than one line on a phone.', 'Everything here is an example, and changes when you edit it.', 'One team, from the first drawing to the last screw.' ];

/** What people really enter, and what breaks layouts: compounds without a place to wrap, addresses, and many words. */
const LONG_TITLE = 'Benachrichtigungseinstellungen für Seán O’Brien-Ó Súilleabháin, and a title that goes on for three lines on most screens';
const LONG_TEXT = `${ TEXTS.join( ' ' ) } https://example.com/workspaces/acme/projects/q3-launch/docs/9f8e7d6c5b4a?tab=comments&amp;filter=unresolved ${ TEXTS.join( ' ' ) } ${ TEXTS.join( ' ' ) }`;

const isText = ( name ) => /text|description|content|caption|note|summary|quote|answer|body/i.test( name ) && ! /link|button|label/i.test( name );
const isShort = ( name ) => /link|button|label|action|cta|newer|older/i.test( name );

const words = [ 'title', 'subtitle', 'heading', 'headline', 'text', 'description', 'content', 'caption', 'label', 'quote', 'message', 'summary', 'biography' ];
const TEXT = new RegExp( `(^|[_-])(${ words.join( '|' ) })$|[a-z0-9](${ words.map( ( word ) => word[ 0 ].toUpperCase() + word.slice( 1 ) ).join( '|' ) })$` );

/**
 * What an attribute is for, by its definition and its name. Only our own build knows it for sure, and most blocks
 * have no other sign.
 */
function guess( name, { role, source, type, selector = '' } = {} ) {
	if ( type === 'object' ) {
		return /image|photo|picture|logo|media/i.test( name ) ? 'Image' : undefined;
	}
	if ( /(image|photo|picture|logo|media|thumbnail)_?id$/i.test( name ) && /^(integer|number)$/.test( type ) ) {
		return 'ImageId';
	}
	if ( type !== 'string' && type !== 'rich-text' ) {
		return undefined;
	}
	if ( /(image|photo|picture|logo|media|thumbnail)_?(url|src)$/i.test( name ) || ( source === 'attribute' && /img/.test( selector ) ) ) {
		return /alt$/i.test( name ) ? 'ImageAlt' : 'ImageUrl';
	}
	if ( /(url|href|link)$/i.test( name ) ) {
		return 'Url';
	}
	if ( /date/i.test( name ) ) {
		return 'DateTime';
	}
	// The last word says what it is: `successText` is a text, and `textColor` is not.
	return type === 'rich-text' || role === 'content' || source === 'html' || source === 'text' || TEXT.test( name ) ? 'RichText' : undefined;
}

/** Whether an attribute is content, and not a setting. */
const isContent = ( name, definition, use ) => Boolean( use ?? ( ! definition?.enum && guess( name, definition ) ) );

/** Returns a value for an attribute, or `undefined` if its default or no value is right. */
function sample( name, definition = {}, use, site, isLong, index ) {
	const pick = ( list ) => list[ index % list.length ];
	switch ( use?.primitive ?? ( definition.enum ? undefined : guess( name, definition ) ) ) {
		case 'RichText':
			if ( isLong ) {
				return isText( name ) ? LONG_TEXT : LONG_TITLE;
			}
			// Many blocks have an empty text as their default.
			return definition.default || pick( isShort( name ) ? SHORT : isText( name ) ? TEXTS : TITLES );
		case 'Image':
			return pick( site.images );
		case 'ImageId':
			return site.images[ 0 ]?.id;
		case 'ImageUrl':
			return site.images[ 0 ]?.url;
		case 'ImageAlt':
			return site.images[ 0 ]?.alt;
		case 'Url':
			return definition.default ?? '#';
		case 'Link':
			return { url: '#' };
		case 'Icon':
			return definition.default ?? pick( site.icons );
		case 'DateTime':
			return `2026-0${ 3 + ( index % 6 ) }-12T18:30:00`;
		case 'Query':
			return definition.default ?? { postType: 'post', perPage: 3 };
		case 'Repeat':
			return Array.from( { length: isLong ? 12 : 3 }, ( _, item ) => sampleAll( definition.items?.properties, use.uses, site, isLong, item ) );
	}
	// A text that people write in the sidebar, such as a name for screen readers.
	const { control, default: initial, enum: options, label, type } = definition;
	return type === 'string' && label && ! control && ! options && ! initial ? pick( SHORT ) : undefined;
}

/** Returns values for all attributes that people edit in place. `site` has its images and icons. */
function sampleAll( definitions = {}, uses = {}, site, isLong = false, index = 0 ) {
	const names = [ ...new Set( [ ...Object.keys( uses ), ...Object.keys( definitions ) ] ) ];
	return Object.fromEntries( names.map( ( name, position ) => [ name, sample( name, definitions[ name ], uses[ name ], site, isLong, index + position ) ] ).filter( ( [ , value ] ) => value !== undefined ) );
}

const PARAGRAPH = { name: 'core/paragraph', attributes: { content: TEXTS[ 0 ] } };
const LONG_PARAGRAPH = { name: 'core/paragraph', attributes: { content: LONG_TEXT } };

/** What a block of WordPress says if a template leaves it empty. Otherwise the editor would show a hint there, and the site nothing. */
const CORE = {
	'core/button': { text: SHORT[ 0 ] },
	'core/heading': { content: TITLES[ 0 ] },
	'core/list-item': { content: SHORT[ 1 ] },
	'core/paragraph': PARAGRAPH.attributes,
};

module.exports = { CORE, isContent, LONG_PARAGRAPH, LONG_TEXT, LONG_TITLE, PARAGRAPH, sampleAll };
