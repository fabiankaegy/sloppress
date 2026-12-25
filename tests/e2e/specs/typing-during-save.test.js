/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { addPagePlugin } from '../fixtures/page-plugin';

const FIELD = `<?php
add_action( 'init', function () {
	register_post_meta( 'post', 'e2e_subtitle', array( 'label' => 'Subtitle', 'single' => true, 'type' => 'string', 'show_in_rest' => true ) );
} );
`;

/**
 * Holds the answers to requests that save the post back.
 *
 * @param {Object} page   The page.
 * @param {Object} [fail] What the server answers instead.
 * @return {Object} `started()` waits for the request, and `finish()` lets its answer through.
 */
const holdSave = async ( page, fail ) => {
	const start = Promise.withResolvers();
	const end = Promise.withResolvers();
	const isPost = ( url ) =>
		/\/wp\/v2\/posts\/\d+(\/autosaves)?(&|\?|$)/.test(
			decodeURIComponent( url.href )
		);
	await page.route( isPost, async ( route ) => {
		if ( route.request().method() === 'GET' ) {
			return route.fallback();
		}
		start.resolve();
		if ( fail ) {
			await end.promise;
			return route.fulfill( fail );
		}
		const response = await route.fetch();
		await end.promise;
		await route.fulfill( { response } );
	} );
	return {
		started: () => start.promise,
		finish: async () => {
			end.resolve();
			await page.waitForFunction(
				() => ! window.wp.data.select( 'core/editor' ).isSavingPost()
			);
			await page.unroute( isPost );
		},
	};
};

const save = ( page ) => page.keyboard.press( 'ControlOrMeta+s' );
const autosave = ( page ) =>
	page.evaluate(
		() => void window.wp.data.dispatch( 'core/editor' ).autosave()
	);
const undo = ( page ) => page.keyboard.press( 'ControlOrMeta+z' );

/** Whether the browser asks before it leaves the page. */
const warns = ( page ) =>
	page.evaluate( () => {
		const event = document.createEvent( 'BeforeUnloadEvent' );
		event.initEvent( 'beforeunload', false, true );
		window.dispatchEvent( event );
		return event.defaultPrevented || !! event.returnValue;
	} );

const expectSaved = async ( page, isSaved ) => {
	const header = page.getByRole( 'region', { name: 'Editor top bar' } );
	await expect(
		header.getByRole( 'button', {
			name: isSaved ? 'Saved' : /^(Save draft|Not saved)$/,
			exact: true,
		} )
	).toBeVisible();
	expect( await warns( page ) ).toBe( ! isSaved );
};

/** What the server has. */
const getSaved = async ( page, requestUtils ) => {
	const id = await page.evaluate( () =>
		window.wp.data.select( 'core/editor' ).getCurrentPostId()
	);
	const { title, content, meta } = await requestUtils.rest( {
		path: `/wp/v2/posts/${ id }`,
		params: { context: 'edit' },
	} );
	return {
		title: title.raw,
		texts: [ ...content.raw.matchAll( /<p[^>]*>(.*?)<\/p>/g ) ].map(
			( [ , text ] ) => text
		),
		subtitle: meta.e2e_subtitle,
	};
};

test.describe( 'What someone changes while the post is saved', () => {
	test.describe.configure( { timeout: 30_000 } );

	test.beforeEach( async ( { admin, editor, muPlugin, page } ) => {
		await addPagePlugin( page, muPlugin, 'typing-during-save', FIELD, {
			isForRequests: true,
		} );
		await admin.createNewPost( { title: 'Harbour' } );
		// A draft, whose autosave changes the post itself.
		await editor.canvas
			.getByRole( 'textbox', { name: 'Add title' } )
			.press( 'Enter' );
		await page.keyboard.type( 'Start' );
		await save( page );
		await expectSaved( page, true );
	} );

	const saved = { title: 'Harbour', texts: [ 'Start one' ], subtitle: '' };

	for ( const [ name, change, expected ] of [
		[
			'in the same paragraph',
			( page ) => page.keyboard.type( ' two' ),
			{ texts: [ 'Start one two' ] },
		],
		[
			'in another block',
			async ( page ) => {
				await page.keyboard.press( 'Enter' );
				await page.keyboard.type( 'two' );
			},
			{ texts: [ 'Start one', 'two' ] },
		],
		[
			'in the title',
			async ( page, editor ) => {
				await editor.canvas
					.getByRole( 'textbox', { name: 'Add title' } )
					.click();
				await page.keyboard.press( 'End' );
				await page.keyboard.type( ' two' );
			},
			{ title: 'Harbour two' },
		],
		[
			'in a field',
			async ( page ) => {
				await page.evaluate( () =>
					window.wp.data
						.dispatch( 'core/editor' )
						.switchEditorMode( 'fields' )
				);
				await page
					.getByRole( 'textbox', { name: 'Subtitle' } )
					.fill( 'two' );
			},
			{ subtitle: 'two' },
		],
		[ 'with undo', undo, { texts: [ 'Start' ] } ],
	] ) {
		for ( const [ how, start ] of [
			[ 'a save', save ],
			[ 'an autosave', autosave ],
		] ) {
			test( `stays: ${ name }, during ${ how }`, async ( {
				editor,
				page,
				requestUtils,
			} ) => {
				const request = await holdSave( page );
				// After a second without typing, the next letter starts a new undo level.
				// eslint-disable-next-line playwright/no-wait-for-timeout
				await page.waitForTimeout( 1100 );
				await page.keyboard.type( ' one' );
				await start( page );
				await request.started();
				await change( page, editor );
				await request.finish();

				expect( await getSaved( page, requestUtils ) ).toEqual( saved );
				await expectSaved( page, false );
				await save( page );
				await expectSaved( page, true );
				expect( await getSaved( page, requestUtils ) ).toEqual( {
					...saved,
					...expected,
				} );
			} );
		}
	}

	for ( const [ how, start ] of [
		[ 'a save', save ],
		[ 'an autosave', autosave ],
	] ) {
		test( `stays when they type until after the end of ${ how }`, async ( {
			page,
			requestUtils,
		} ) => {
			// One time without a letter during the save, and one with some.
			for ( const during of [ '', ' two' ] ) {
				const request = await holdSave( page );
				await page.keyboard.type( ' one' );
				await start( page );
				await request.started();
				await page.keyboard.type( during );
				await request.finish();
				await page.keyboard.type( ' three' );
				await expectSaved( page, false );
				await save( page );
				await expectSaved( page, true );
			}
			expect( ( await getSaved( page, requestUtils ) ).texts ).toEqual( [
				'Start one three one two three',
			] );
		} );
	}

	test( 'stays when the save fails', async ( { page, requestUtils } ) => {
		const request = await holdSave( page, {
			status: 500,
			json: { code: 'broken', message: 'The disk is full.' },
		} );
		await page.keyboard.type( ' one' );
		await save( page );
		await request.started();
		await page.keyboard.type( ' two' );
		await request.finish();
		await expectSaved( page, false );
		await save( page );
		await expectSaved( page, true );
		expect( ( await getSaved( page, requestUtils ) ).texts ).toEqual( [
			'Start one two',
		] );
	} );

	test( 'is one step for undo, also with an autosave in between', async ( {
		editor,
		page,
	} ) => {
		// eslint-disable-next-line playwright/no-wait-for-timeout
		await page.waitForTimeout( 1100 );
		const request = await holdSave( page );
		await page.keyboard.type( ' one' );
		await autosave( page );
		await request.started();
		await page.keyboard.type( ' two' );
		await request.finish();
		await page.keyboard.type( ' three' );
		await undo( page );
		await expect(
			editor.canvas.getByRole( 'document', { name: 'Block: Paragraph' } )
		).toHaveText( 'Start' );
	} );

	test( 'does not count when it is nothing', async ( { page } ) => {
		const request = await holdSave( page );
		await page.keyboard.type( ' one' );
		await save( page );
		await request.started();
		await request.finish();
		await expectSaved( page, true );
	} );
} );
