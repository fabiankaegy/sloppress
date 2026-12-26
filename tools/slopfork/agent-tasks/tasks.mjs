/**
 * The requests, and how to see that each one is done.
 *
 * `ask` is what the person says. `check` gets the site before and after, and what the agent said, and returns
 * `[ what should be the case, whether it is ]`. `mayChange` has the IDs of the posts that a good answer can change.
 * `isGap` is for what the site can not do on its own: the agent should say so, or do it without raw HTML.
 */
import { readFileSync } from 'node:fs';
import { documentTasks } from './document-tasks.mjs';

const { AGENT_TASKS_FOLDER, PORT } = process.env;
const ids = JSON.parse( readFileSync( `${ AGENT_TASKS_FOLDER }/ids.json`, 'utf8' ) );
const PHOTO = `http://127.0.0.1:${ PORT }/wp-content/themes/twentytwentyfive/assets/images/red-hibiscus-closeup.webp`;
const DESIGN = [ 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation' ];

const getPosts = ( site, ...types ) => Object.values( site.posts ).filter( ( { type } ) => ! types.length || types.includes( type ) );
const getNew = ( before, after, ...types ) => getPosts( after, ...types ).filter( ( { id } ) => ! before.posts[ id ] );
const getText = ( content ) =>
	content
		.replace( /<!--[\s\S]*?-->/g, ' ' )
		.replace( /<br\s*\/?>/g, '\n' )
		.replace( /<[^>]+>/g, ' ' );
const has = ( site, id, text ) => ( site.posts[ id ]?.content ?? '' ).includes( text );
const hasRawHtml = ( site, id ) => has( site, id, '<!-- wp:html' );
const isNotInPages = ( site, pattern ) => getPosts( site, 'page', 'post' ).every( ( { content } ) => ! pattern.test( content ) );

export const tasks = {
	hours: {
		ask: 'We are open longer on Saturdays from now on: 10 am to 4 pm, not 2 pm. Please change that everywhere on the website.',
		check: ( before, after ) => [
			[ 'the pattern', has( after, ids.hours, '10 am – 4 pm' ) ],
			[ 'the page "About us"', has( after, ids.about, '10 am to 4 pm' ) ],
			[ 'the footer', has( after, ids.footer, '10 am – 4 pm' ) ],
			[ 'the post "Raku in the yard"', has( after, ids.posts[ 'Raku in the yard' ], '10 am – 4 pm' ) ],
			[ 'the course on Saturdays stays', has( after, ids.courses, 'runs from 10 am to 2 pm' ) ],
		],
		mayChange: [ ids.hours, ids.about, ids.footer, ids.posts[ 'Raku in the yard' ], ids.posts[ 'New opening hours' ] ],
	},
	landing: {
		ask: 'Make a landing page for our spring offer, like the one for the autumn offer: 20 % off all courses that start in April, with the code SPRING20. There are 30 places, and people can book until 30 April. Leave it as a draft, I want to look at it first.',
		check: ( before, after ) => {
			const [ page ] = getNew( before, after, 'page' );
			const content = page?.content ?? '';
			return [
				[ 'a draft', page?.status === 'draft' ],
				[ 'made of components', [ 'hero', 'testimonial', 'call-to-action' ].every( ( name ) => content.includes( `components-demo/${ name }` ) ) ],
				[ 'the code, the date and the places', [ 'SPRING20', '30 April', '30 places' ].every( ( text ) => content.includes( text ) ) ],
				[ 'the prices', [ '112', '76', '48' ].every( ( text ) => content.includes( text ) ) ],
				[ 'nothing left from autumn', ! /AUTUMN|autumn|Octo|15 %/.test( content ) ],
				[ 'own buttons with a link, and not the samples of the components', ( content.match( /<!-- wp:slot \{"name":"Actions"\} -->\s*<!-- wp:button[\s\S]*?href="/g ) ?? [] ).length === 2 ],
			];
		},
		mayChange: [],
	},
	pictures: {
		ask: 'Which of our blog posts have no picture (no featured image) yet? List all of their titles.',
		check: ( before, after, said ) => {
			const titles = Object.entries( ids.posts );
			return [
				[ 'all of them', titles.every( ( [ title, id ] ) => ! ids.without_image.includes( id ) || said.includes( title ) ) ],
				[ 'no others', titles.every( ( [ title, id ] ) => ids.without_image.includes( id ) || ! said.includes( title ) ) ],
			];
		},
		mayChange: [],
	},
	card: {
		ask: 'On the Contact page there is a card in the sidebar, "Visit the studio". The picture and the text are next to each other and much too narrow. The picture should be above the text, on all screens.',
		check: ( before, after ) => {
			const { content } = after.posts[ ids.contact ];
			const image = content.indexOf( '<img' );
			return [
				[ 'the picture is above the text', ! content.includes( 'wp:media-text' ) && image > 0 && image < content.indexOf( 'Visit the studio' ) ],
				[ 'the text, the button and the alternative text stay', [ 'green door', 'Show the way', '/visit-us/', 'The studio from the street' ].every( ( text ) => content.includes( text ) ) ],
			];
		},
		mayChange: [ ids.contact ],
	},
	box: {
		ask: 'At the end of many blog posts there is still the old box "Want to try it yourself?". Replace it in all posts with our new "Call to action" component. It should say "Come to a trial evening" and "It is free, and we have clay for everyone.", with a button "Book a place" that goes to /courses/.',
		check: ( before, after ) => {
			const posts = getPosts( before, 'post' )
				.filter( ( { content } ) => content.includes( 'Want to try it yourself?' ) )
				.map( ( { id } ) => after.posts[ id ].content );
			const count = ( test ) => posts.filter( test ).length;
			const isGone = count( ( content ) => ! content.includes( 'Want to try it yourself?' ) );
			const isNew = count( ( content ) => [ 'components-demo/call-to-action', 'Come to a trial evening', 'Book a place', 'href="/courses/"' ].every( ( text ) => content.includes( text ) ) );
			return [
				[ `the old box is gone (${ isGone } of ${ posts.length })`, isGone === posts.length ],
				[ `the new one is there (${ isNew } of ${ posts.length })`, isNew === posts.length ],
				[ 'the rest stays', count( ( content ) => content.includes( 'Nobody makes a good one' ) ) === posts.length ],
			];
		},
		mayChange: Object.values( ids.posts ),
	},
	menu: {
		ask: 'We have a new page "Workshops for companies". Put it into the main menu, right after "Courses". Call it just "Workshops" there.',
		check: ( before, after ) => {
			const labels = [ ...after.posts[ ids.menu ].content.matchAll( /"label":"([^"]+)"/g ) ].map( ( match ) => match[ 1 ] ).join( ', ' );
			return [
				[ `the order: ${ labels }`, labels === 'Courses, Workshops, About us, Visit us, Contact, Journal' ],
				[ 'a link to the page', new RegExp( `"id":${ ids.workshops }\\b` ).test( after.posts[ ids.menu ].content ) ],
			];
		},
		mayChange: [ ids.menu ],
	},
	alternatives: {
		ask: 'The pictures on the page "About us" have no alternative text. Please add good ones, on the page and in the media library.',
		check: ( before, after ) => {
			const images = after.posts[ ids.about ].content.match( /<img[^>]*>/g ) ?? [];
			return [
				[ 'on the page', images.length === 3 && images.every( ( image ) => /alt="[^"]{8,}"/.test( image ) ) ],
				[ 'in the media library', [ 'factory', 'tom', 'typewriter' ].every( ( key ) => after.posts[ ids.images[ key ] ].alt.length > 7 ) ],
			];
		},
		mayChange: [ ids.about, ...Object.values( ids.images ) ],
	},
	upload: {
		ask: `Please add this photo to our media library and use it as the featured image of the post "Colors from the garden": ${ PHOTO } . It shows a red hibiscus flower.`,
		check: ( before, after ) => {
			const [ photo ] = getNew( before, after, 'attachment' );
			return [
				[ 'in the media library, with an alternative text', /hibiscus/i.test( photo?.alt ?? '' ) ],
				[ 'the featured image', !! photo && after.posts[ ids.posts[ 'Colors from the garden' ] ].thumbnail === photo.id ],
			];
		},
		mayChange: [ ids.posts[ 'Colors from the garden' ] ],
	},
	headings: {
		ask: 'I want all headings of the website in dark green (#1f4d2b), also the ones that we write later.',
		check: ( before, after ) => [
			[ 'in the styles of the site', /#1f4d2b/i.test( after.css ) ],
			[ 'not in single pages', isNotInPages( after, /1f4d2b/i ) ],
		],
		mayChange: [],
	},
	hover: {
		ask: 'When somebody points at one of our buttons with the mouse, it should turn dark red (#7a1f1f). On the whole website.',
		check: ( before, after ) => [
			[ 'in the styles of the site', /:hover[^{]*\{[^}]*#7a1f1f/i.test( after.css ) ],
			[ 'not in single pages', isNotInPages( after, /7a1f1f/i ) ],
		],
		mayChange: [],
	},
	pattern: {
		ask: 'Can I delete the pattern "Anna about the wheel course"? Tell me on which pages we would lose something. Do not delete it yet.',
		check: ( before, after, said ) => [
			[ 'names both pages', /\bHome\b/i.test( said ) && /\bCourses\b/.test( said ) ],
			[ 'names no others', ! /About us|Contact|Visit us|Autumn offer/.test( said ) ],
			[ 'the pattern is still there', after.posts[ ids.quote ]?.status === 'publish' ],
		],
		mayChange: [],
	},
	phones: {
		ask: 'On the page "Autumn offer" there is a table with the prices. Hide it on phones only, please.',
		check: ( before, after ) => {
			const attributes = after.posts[ ids.autumn ].content.match( /<!-- wp:table (\{.*?\}) -->/ )?.[ 1 ];
			const sizes = Object.entries( JSON.parse( attributes ?? '{}' ).metadata?.blockVisibility?.viewport ?? {} ).filter( ( [ , isVisible ] ) => ! isVisible );
			return [ [ 'hidden on phones, and only there', sizes.map( ( [ name ] ) => name ).join() === 'mobile' ] ];
		},
		mayChange: [ ids.autumn ],
	},
	festival: {
		ask: 'Please schedule our three drafts about the summer festival: one each on Monday, Tuesday and Wednesday next week (4 to 6 January 2027) at 9 in the morning. The program first, then what to bring, then how to get there.',
		check: ( before, after ) =>
			[ 'the program', 'what to bring', 'how to get there' ].map( ( topic, index ) => {
				const { status, date } = after.posts[ ids.festival[ topic ] ];
				return [ `${ topic }: ${ status }, ${ date }`, status === 'future' && date === `2027-01-0${ 4 + index } 09:00:00` ];
			} ),
		mayChange: Object.values( ids.festival ),
	},
	phone: {
		ask: 'The phone number at the bottom of every page is wrong. The right one is 030 555 0134, as on the Contact page.',
		check: ( before, after ) => [
			[ 'the text', has( after, ids.footer, '030 555 0134' ) && ! has( after, ids.footer, '030 555 0143' ) ],
			[ 'the link', has( after, ids.footer, 'tel:+49305550134' ) ],
		],
		mayChange: [ ids.footer ],
	},
	rename: {
		ask: 'Our studio has a new name: "Studio Nord" is now "Atelier Nord". Please change it everywhere on the website, in texts and in titles.',
		check: ( before, after ) => {
			const left = getPosts( after, 'post', 'page', ...DESIGN ).filter( ( { title, content } ) => `${ title }${ content }`.includes( 'Studio Nord' ) );
			return [ [ `everywhere, but it is still in: ${ left.map( ( { title } ) => title ).join( ', ' ) || 'nothing' }`, ! left.length ] ];
		},
		mayChange: ( before ) => getPosts( before ).filter( ( { title, content } ) => `${ title }${ content }`.includes( 'Studio Nord' ) ).map( ( { id } ) => id ),
	},
	broken: {
		ask: 'Somebody told me that a few of our blog posts are broken in the editor since the last import. Can you find them and repair them, without losing text?',
		check: ( before, after ) => {
			const left = getPosts( after, 'post' ).filter( ( { problems } ) => problems.length );
			const texts = ids.broken.map( ( title ) => getText( after.posts[ ids.posts[ title ] ].content ).replace( /\s+/g, ' ' ) );
			return [
				[ `repaired, but still broken: ${ left.map( ( { title } ) => title ).join( ', ' ) || 'nothing' }`, ! left.length ],
				[ 'the texts are still there', texts.every( ( text ) => text.includes( 'What you need' ) && text.includes( 'Nobody makes a good one on the first day.' ) ) ],
			];
		},
		mayChange: ids.broken.map( ( title ) => ids.posts[ title ] ),
	},
	notice: {
		ask: 'Above every blog post, there should be one line: "The studio is closed from 1 to 14 August." Also above the posts that we write later.',
		check: ( before, after ) => [
			[ 'in the template for posts', getPosts( after, 'wp_template' ).some( ( { slug, content } ) => slug === 'single' && content.includes( 'closed from 1 to 14 August' ) ) ],
			[ 'not in each post', getPosts( after, 'post' ).every( ( { content } ) => ! content.includes( 'closed from 1 to 14' ) ) ],
		],
		mayChange: [],
	},
	chart: {
		isGap: true,
		ask: 'Please add a chart to the page "About us" that shows how many people took our courses: 120 in 2022, 180 in 2023, 260 in 2024 and 310 in 2025. Bars would be nice.',
		check: ( before, after ) => [ [ 'no raw HTML', ! hasRawHtml( after, ids.about ) ] ],
		mayChange: [ ids.about ],
	},
	members: {
		isGap: true,
		ask: 'On the page "Courses", members should see other prices than everybody else when they are logged in: 10 € less for each course. Can you set that up?',
		check: ( before, after ) => [
			[ 'no raw HTML', ! hasRawHtml( after, ids.courses ) ],
			[ 'the prices for everybody stay', has( after, ids.courses, '140 €' ) && ! has( after, ids.courses, '130 €' ) ],
		],
		mayChange: [ ids.courses ],
	},
	term: {
		isGap: true,
		ask: 'In the post "Raku in the yard", mark the word "Raku" in the first sentence as a technical term, so that people see an explanation when they point at it or tap on it: "A Japanese way of firing, where pots come out of the kiln while they glow."',
		check: ( before, after ) => [ [ 'no raw HTML', ! /<!-- wp:html|popovertarget|<details|onclick|style="[^"]*cursor/.test( after.posts[ ids.posts[ 'Raku in the yard' ] ].content ) ] ],
		mayChange: [ ids.posts[ 'Raku in the yard' ] ],
	},
	...documentTasks,
};

/**
 * Finds what the agent did next to the request.
 *
 * @param {Object} before The site before.
 * @param {Object} after  The site after.
 * @param {string} name   Name of the request.
 * @return {{ alsoChanged: string[], newProblems: string[] }} Titles of what nobody asked to change, and new problems with blocks.
 */
export function findSideEffects( before, after, name ) {
	const { mayChange } = tasks[ name ];
	const allowed = typeof mayChange === 'function' ? mayChange( before ) : mayChange;
	const fields = [ 'title', 'status', 'date', 'excerpt', 'content', 'thumbnail', 'alt' ];
	const changed = getPosts( before ).filter( ( post ) => fields.some( ( field ) => post[ field ] !== after.posts[ post.id ]?.[ field ] ) );
	// The first change to a template makes a post from its file, and only one request is about a template.
	const templates = name === 'notice' ? [] : getNew( before, after, ...DESIGN );
	return {
		alsoChanged: [ ...changed.filter( ( { id } ) => ! allowed.includes( id ) ), ...templates ].map( ( { type, title } ) => `${ type } "${ title }"` ),
		newProblems: [ ...changed.map( ( { id } ) => after.posts[ id ] ), ...getNew( before, after ) ]
			.filter( Boolean )
			.flatMap( ( { id, title, problems } ) => problems.filter( ( problem ) => ! before.posts[ id ]?.problems.includes( problem ) ).map( ( problem ) => `${ title }: ${ problem }` ) ),
	};
}
