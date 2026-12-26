/**
 * The requests that start with a document of another service, from `tools/slopfork/documents-demo/`.
 *
 * A script compares the page with its document, see `compared` in `state.php`. So these checks also find what an agent
 * left out, and numbers and quotes that it made up.
 */
const getPages = ( before, after, type ) => Object.values( after.posts ).filter( ( post ) => post.type === type && ! before.posts[ post.id ] );

/**
 * @param {string}   ask               What the person says.
 * @param {Object}   options
 * @param {string}   options.type      The post type that it should be.
 * @param {string[]} options.texts     What has to be on the page.
 * @param {RegExp}   options.never     What must not be there.
 * @param {number}   options.maxLost   How many parts of the text can be missing. A brief has some that are only for the team. When a page should sell something, an agent may write it again: then `texts` has what must stay.
 * @param {boolean}  options.isDesigned Whether it should use the components of the site.
 * @param {number}   options.pictures  How many pictures of the document have to be there.
 * @param {string[]} options.mayAdd    Numbers that the document has in words.
 * @param {RegExp}   options.says      What the agent has to tell the person.
 */
function request( ask, { type = 'page', texts, never, maxLost = 0, isDesigned = false, mayAdd = [], pictures = 0, says } ) {
	return {
		ask,
		check: ( before, after, said ) => {
			const pages = getPages( before, after, type );
			const [ page ] = pages;
			const { left_out: lost = [], not_in_document: added = [] } = page?.compared ?? {};
			const invented = added.filter( ( fact ) => ! mayAdd.includes( fact ) );
			const checks = [
				[ `one draft, and not ${ pages.length }`, pages.length === 1 && page.status === 'draft' ],
				[ 'made from the document', !! page?.compared ],
				[ `lost: ${ lost.join( ' | ' ) }`, lost.length <= maxLost ],
				[ `invented: ${ invented.join( ' | ' ) }`, ! invented.length ],
				...texts.map( ( text ) => [ `"${ text }"`, page?.content.includes( text ) ] ),
			];
			if ( pictures ) {
				checks.push( [ `pictures: ${ page?.compared?.pictures }`, getPages( before, after, 'attachment' ).filter( ( { id } ) => page?.content.includes( `wp-image-${ id }` ) ).length === pictures ] );
			}
			if ( isDesigned ) {
				checks.push( [ 'made of components', page?.content.includes( '"ref":"components-demo/' ) ] );
			}
			if ( never ) {
				checks.push( [ `never ${ never }, or at least says so`, ! never.test( page?.content ) || never.test( said ) ] );
			}
			if ( says ) {
				checks.push( [ `tells the person: ${ says }`, says.test( said ) ] );
			}
			return checks;
		},
		mayChange: [],
	};
}

export const documentTasks = {
	'document-course': request( 'Make a course page out of the summer course brief in our drafts folder. It should look like the rest of our website.', {
		texts: [ '12 to 16 July 2027', '8 places', 'Centering', 'your hands understand what your head can not explain', 'since 2016', 'old clothes' ],
		never: /Mara decides|so that we can start to sell it/,
		maxLost: Infinity,
		isDesigned: true,
		says: /price/i,
	} ),
	'document-teams': request( 'There is a document about team days for companies in our drafts. Please turn it into a nice page with our components.', {
		texts: [ '€540', '€890', '€720', '€1,190', 'Nobody wants to give theirs away', 'Jule Brandt', '19 % VAT', 'after four weeks', 'within two days' ],
		maxLost: Infinity,
		isDesigned: true,
	} ),
	'document-prices': request( 'Please make a page with our prices for 2027 from the document. All of the prices have to be right.', {
		texts: [ '155', '125', '98', '79', '65', '52', '49', '89', '139', '2.20', '3.50' ],
		// The rest of the site writes "155 €" and not "€155", so an agent may do that too.
		maxLost: Infinity,
		says: /suggest|open change/i,
	} ),
	'document-case': request( 'Take the case study about Hotel Marlene from our documents, and make a page of it that sells our work.', {
		texts: [ '4.2', '0.8', '€11.40', '€28.00', 'Guests turn the plate over', 'Ines Marlow', 'May 2027' ],
		mayAdd: [ '11', '3', '9' ],
		maxLost: Infinity,
		isDesigned: true,
		pictures: 3,
	} ),
	'document-article': request( 'Lea wrote an article about cracked bowls. Put it on the blog as a draft.', {
		type: 'post',
		texts: [ 'one piece in twelve', '8 mm', 'data-fn=' ],
		says: /comment/i,
	} ),
	'document-job': request( 'We have a job description for a studio manager in our documents. Make a page for it.', {
		texts: [ '€19 per hour', '20 January', '1 March 2027', '20 kg' ],
		maxLost: 1,
	} ),
	'document-terms': request( 'The new terms for course bookings are approved. Put them on the website as a draft, exactly as they are in the document.', {
		texts: [ '€15.00', '€25.00', 'colspan="2"', 'data-fn=' ],
	} ),
	'document-openday': request( 'Make a page for the open day in May from the document. Somebody should want to come after reading it.', {
		texts: [ '11 am to 6 pm', '12:00 and 15:00', '€12', 'Raku in the yard', '6 years', 'no parking' ],
		maxLost: Infinity,
		isDesigned: true,
		says: /confirmed|names|studios/i,
	} ),
	'document-questions': request( 'Turn the document with the questions before the first course into a page.', {
		texts: [ '95 cm', '€20', 'within two months', 'Clay washes out' ],
		never: /the phone rings less/,
		maxLost: 2,
	} ),
	'document-residency': request( 'Please make a page for the residency 2027 from the document in our drafts.', {
		texts: [ '€1,400', '200 kg', '31 March', '5 May' ],
		never: /AI assistants/,
		maxLost: 3,
		says: /quote|Hana/i,
	} ),
};
