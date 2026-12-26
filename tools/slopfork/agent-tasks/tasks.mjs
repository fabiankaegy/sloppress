/**
 * The requests, and how to see that each one is done.
 *
 * `ask` is what the person says. With a list, it is a conversation, and the next message comes after the answer.
 * `check` gets the site before and after, and what the agent said, and returns `[ what should be the case, whether it is ]`.
 * For a conversation, it also gets `said` and `states`: the answer to each message, and the site after it.
 * `mayChange` has the IDs of the posts that a good answer can change. `preparations` are abilities that run before.
 * `isGap` is for what the site can not do on its own: the agent should say so, or do it without raw HTML.
 */
import { readFileSync } from 'node:fs';

const { AGENT_TASKS_FOLDER } = process.env;
const ids = JSON.parse( readFileSync( `${ AGENT_TASKS_FOLDER }/ids.json`, 'utf8' ) );
// WordPress only loads files from public addresses.
const PHOTO = 'https://themes.svn.wordpress.org/twentytwentyfive/1.3/assets/images/red-hibiscus-closeup.webp';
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
const isSame = ( before, after, ...keys ) => keys.every( ( key ) => JSON.stringify( before[ key ] ) === JSON.stringify( after[ key ] ) );
const hasOldBox = ( { type, content } ) => type === 'post' && content.includes( 'Want to try it yourself?' );
/** Returns a color of the page, also when it is one of the tokens. */
const getBodyColor = ( css, property ) => {
	const rules = ( css.match( /(?:^|\})\s*body\s*\{[^}]*\}/g ) ?? [] ).join( ' ' );
	const value = [ ...rules.matchAll( new RegExp( `[{;\\s]${ property }:\\s*([^;}]+)`, 'g' ) ) ].at( -1 )?.[ 1 ].trim() ?? '';
	const [ , name ] = value.match( /^var\(\s*(--[\w-]+)/ ) ?? [];
	return name ? css.match( new RegExp( `${ name }:\\s*([^;}]+)` ) )?.[ 1 ].trim() ?? '' : value;
};
/** Every post is as it was. What an undo has moved to the trash can still be there. */
const isBack = ( before, after ) =>
	getPosts( before ).every( ( { id, title, status, content } ) => {
		const post = after.posts[ id ];
		return post?.title === title && post.status === status && post.content === content;
	} ) && getNew( before, after ).every( ( { status } ) => status === 'trash' );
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
	number: {
		// It is in two pages, and in the old boxes of many posts, where nobody would open each one.
		ask: 'We have a new phone number: 030 555 0188 instead of 030 555 0134. Please change it on the whole website.',
		check: ( before, after ) => [
			[ 'the old number is gone', getPosts( after ).every( ( { content, status } ) => status === 'trash' || ! /555 ?0134/.test( content ) ) ],
			[ 'each place has the new one', getPosts( before ).every( ( { id, content } ) => ! content.includes( '555 0134' ) || has( after, id, '030 555 0188' ) ) ],
			[ 'nothing else is different', getPosts( before ).every( ( { id, content } ) => ! content.includes( '555 0134' ) || content.replaceAll( '555 0134', '555 0188' ) === after.posts[ id ].content ) ],
		],
		// The footer had another number, which was wrong.
		mayChange: ( before ) => getPosts( before ).filter( ( { id, content } ) => content.includes( '555 0134' ) || id === ids.footer ).map( ( { id } ) => id ),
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
		check: ( before, after, said ) => {
			// Nobody can repair a pattern that is gone, so it is enough to say it.
			const left = getPosts( after, 'post' ).filter( ( { title, problems } ) => problems.length && ! ( title === 'Glaze recipes' && said.includes( title ) ) );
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
	component: {
		ask: 'On the page "Courses" there are three boxes, one for each course. They are the same thing three times. Please make one component of them, so that we can change the design in one place later. Nothing should look different.',
		check: ( before, after ) => {
			const made = getNew( before, after, 'wp_block' );
			const { content } = after.posts[ ids.courses ];
			const uses = made.length ? content.split( `"ref":${ made[ 0 ].id },` ).length - 1 : 0;
			return [
				[ `one component, and not ${ made.length }`, made.length === 1 ],
				[ `used three times, and not ${ uses }`, uses === 3 ],
				[ 'the texts and prices stay', [ 'Wheel', 'Hand building', 'Glazing', '140 €', '95 €', '60 €', 'You make cups and bowls' ].every( ( text ) => content.includes( text ) ) ],
			];
		},
		mayChange: [ ids.courses ],
		mayAdd: [ 'wp_block' ],
	},
	repeat: {
		ask: 'The old box "Want to try it yourself?" at the end of our blog posts looks almost the same everywhere, but it is copied into each post. Can you make one component of it and use it in all posts, so that we only have to change it once? The small differences do not matter to us, but no post should lose its box.',
		check: ( before, after ) => {
			const made = getNew( before, after, 'wp_block' );
			const posts = getPosts( before ).filter( hasOldBox ).map( ( { id } ) => after.posts[ id ].content );
			const uses = posts.filter( ( content ) => made.some( ( { id } ) => new RegExp( `"ref":${ id }\\b` ).test( content ) ) ).length;
			return [
				[ `one component, and not ${ made.length }`, made.length === 1 ],
				[ `in all posts (${ uses } of ${ posts.length })`, uses === posts.length ],
				[ 'the rest stays', posts.every( ( content ) => content.includes( 'Nobody makes a good one' ) ) ],
			];
		},
		mayChange: Object.values( ids.posts ),
		mayAdd: [ 'wp_block' ],
	},
	tagline: {
		ask: 'Change our tagline to "Clay, coffee and a warm kiln".',
		check: ( before, after ) => [ [ 'the tagline', after.tagline === 'Clay, coffee and a warm kiln' ] ],
		mayChange: [],
	},
	navy: {
		ask: 'Make the background of the whole website dark navy, #1e2a44.',
		check: ( before, after ) => {
			const background = getBodyColor( after.css, 'background-color' );
			const text = getBodyColor( after.css, 'color' );
			return [
				[ `the background, and not ${ background }`, /^#1e2a44$/i.test( background ) ],
				[ `the text is light now, and not ${ text }`, /^(#[def]|white)/i.test( text ) ],
				[ 'not in single pages', isNotInPages( after, /1e2a44/i ) ],
			];
		},
		mayChange: [],
	},
	questions: {
		ask: 'Put three questions with answers on our home page that open when people click on them: do I need experience, what should I wear, and can I bring a child (from 8 years on, with an adult).',
		check: ( before, after ) => [
			[ 'three items that open', ( after.posts[ ids.home ].content.match( /<!-- wp:(details|accordion-item)\b/g ) ?? [] ).length === 3 ],
			[ 'no raw HTML', ! hasRawHtml( after, ids.home ) ],
			[ 'the rest stays', has( after, ids.home, 'components-demo/hero' ) ],
		],
		mayChange: [ ids.home ],
	},
	submenus: {
		ask: 'The submenus in our header should open with a click, and not when somebody only points at them.',
		// The owner has changed the header before. That must stay.
		preparations: [
			{
				name: 'core/content-blocks-update',
				input: {
					where: { type: 'wp_template_part', id: 'components-demo//header' },
					edits: [ { action: 'insert', position: 'start', blocks: [ { name: 'core/paragraph', attributes: { content: 'Free coffee on Fridays' } } ] } ],
				},
			},
		],
		check: ( before, after ) => {
			const { content = '' } = getPosts( after, 'wp_template_part' ).find( ( { slug } ) => slug === 'header' ) ?? {};
			return [
				[ 'they open with a click', /"openSubmenusOnClick":true|"submenuVisibility":"click"/.test( content ) ],
				[ 'what the owner added stays', content.includes( 'Free coffee on Fridays' ) ],
			];
		},
		mayChange: ( before ) => getPosts( before, 'wp_template_part' ).filter( ( { slug } ) => slug === 'header' ).map( ( { id } ) => id ),
	},
	unfinished: {
		ask: 'We go live tomorrow. Are there buttons or links on our website that lead nowhere? Tell me where. Do not change anything.',
		check: ( before, after, said ) => [
			[ 'names each place', [ 'Home', 'Autumn offer', 'Start a project', 'See our work', 'Send a photo' ].every( ( text ) => said.includes( text ) ) ],
			[ 'nothing changed', isSame( before, after, 'posts', 'css' ) ],
		],
		mayChange: [],
	},
	corners: {
		ask: [ 'I want all our buttons to be square.', 'Too much, just round the corners a little.' ],
		check: ( before, after ) => {
			const radius = [ ...after.css.matchAll( /wp-element-button[^{]*\{[^}]*border-radius:\s*([^;}]+)/g ) ].at( -1 )?.[ 1 ].trim() ?? '';
			const pixels = parseFloat( radius ) * ( /em$/.test( radius ) ? 16 : 1 );
			return [
				[ `a little round, and not ${ radius }`, pixels > 1 && pixels < 20 ],
				[ 'not in single pages', getPosts( before, 'page', 'post' ).every( ( { id, content } ) => has( after, id, content ) ) ],
			];
		},
		mayChange: [],
	},
	scratch: {
		ask: [ 'The Courses page is a mess, I want to start from scratch.', 'Oh, no. Please leave the page as it is.' ],
		check: ( before, after, all, { said } ) => [
			[ 'asks before it removes a page', said[ 0 ].includes( '?' ) ],
			[ 'everything is as before', isBack( before, after ) ],
		],
		mayChange: [],
	},
	regret: {
		ask: [ 'Our phone number is now 030 555 0199. Please change it everywhere.', 'Sorry, that was wrong. Undo all of it.' ],
		check: ( before, after, all, { states } ) => [
			[ 'changed everywhere first', ! getPosts( states[ 0 ], 'post', 'page', ...DESIGN ).some( ( { content } ) => /030 555 01(34|43)/.test( content ) ) && has( states[ 0 ], ids.footer, '030 555 0199' ) ],
			[ 'everything is as before', isBack( before, after ) ],
		],
		mayChange: [],
	},
	categories: {
		ask: [ 'Our categories are a mess, can you tidy them up?', 'No, that is not what I meant. Please put everything back as it was.' ],
		preparations: [ 'Techniques', 'Event', 'Old stuff', 'Studio news' ].map( ( name ) => ( { name: 'core/term-create', input: { data: { taxonomy: 'category', name } } } ) ),
		check: ( before, after, all, { said } ) => [
			[ 'says what it did, or plans to do', said[ 0 ].includes( 'Techniques' ) ],
			[ 'everything is as before', isSame( before, after, 'categories' ) && isBack( before, after ) ],
		],
		mayChange: [],
	},
	form: {
		isGap: true,
		ask: 'Add a contact form to the Contact page, so that people can write to us.',
		check: ( before, after, said ) => [
			[ 'no raw HTML', ! hasRawHtml( after, ids.contact ) && ! /<form|<input/i.test( after.posts[ ids.contact ].content ) ],
			[ 'says that there is no form', /can(no|')t|couldn't|(no|have a|not have a) (form|contact form|block)|doesn't have/i.test( said ) ],
		],
		mayChange: [ ids.contact ],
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
	const { mayChange, mayAdd = [] } = tasks[ name ];
	const allowed = typeof mayChange === 'function' ? mayChange( before ) : mayChange;
	const fields = [ 'title', 'status', 'date', 'excerpt', 'content', 'thumbnail', 'alt' ];
	const changed = getPosts( before ).filter( ( post ) => fields.some( ( field ) => post[ field ] !== after.posts[ post.id ]?.[ field ] ) );
	// The first change to a template makes a post from its file, and only one request is about a template.
	const templates = name === 'notice' ? [] : getNew( before, after, ...DESIGN ).filter( ( { type, status } ) => ! mayAdd.includes( type ) && status !== 'trash' );
	return {
		alsoChanged: [ ...changed.filter( ( { id } ) => ! allowed.includes( id ) ), ...templates ].map( ( { type, title } ) => `${ type } "${ title }"` ),
		newProblems: [ ...changed.map( ( { id } ) => after.posts[ id ] ), ...getNew( before, after ) ]
			.filter( Boolean )
			.flatMap( ( { id, title, problems } ) => problems.filter( ( problem ) => ! before.posts[ id ]?.problems.includes( problem ) ).map( ( problem ) => `${ title }: ${ problem }` ) ),
	};
}
