/**
 * External dependencies
 */
import { request } from '@playwright/test';

/**
 * WordPress dependencies
 */
import { test } from '@wordpress/e2e-test-utils-playwright';

const VERSION = '2026-07-28';
const VIEWS = 'io.modelcontextprotocol/ui';

/** Turns the server on, only for the requests of these tests. */
const PLUGIN = `<?php
if ( isset( $_SERVER['HTTP_X_E2E_MCP'] ) ) {
	add_filter( 'wp_is_mcp_enabled', '__return_true' );
}`;

/** The page of a chat app: the views, one below the other. It passes on what a view asks for. */
const PAGE = `<!DOCTYPE html>
<html lang="en"><head><title>Chat</title><style>
	:root { color-scheme: light dark; }
	body { margin: 0 auto; padding: 16px; max-width: 760px; font: 14px system-ui; }
	iframe { width: 100%; border: 1px solid #8884; border-radius: 12px; }
</style></head><body><script>
	window.showView = function ( tool, input, result, context ) {
		const frame = document.createElement( 'iframe' );
		frame.sandbox = 'allow-scripts';
		frame.title = tool.title;
		const send = ( message ) => frame.contentWindow.postMessage( { jsonrpc: '2.0', ...message }, '*' );
		addEventListener( 'message', async function ( { source, data } ) {
			if ( source !== frame.contentWindow ) {
				return;
			}
			if ( data.method === 'ui/initialize' ) {
				send( { id: data.id, result: { protocolVersion: '2026-01-26', hostInfo: { name: 'e2e', version: '1' }, hostCapabilities: {}, hostContext: context } } );
			} else if ( data.method === 'ui/notifications/initialized' ) {
				send( { method: 'ui/notifications/tool-input', params: { arguments: input } } );
				send( { method: 'ui/notifications/tool-result', params: result } );
			} else if ( data.method === 'ui/notifications/size-changed' ) {
				frame.height = data.params.height;
			} else if ( data.method ) {
				send( { id: data.id, ...( await window.answerView( data.method, data.params ) ) } );
			}
		} );
		frame.src = '?e2e-view=' + encodeURIComponent( tool._meta.ui.resourceUri );
		document.body.append( frame );
	};
</script></body></html>`;

/**
 * A small app for MCP: it calls the tools of the site, and shows their views in a sandbox as chat apps do.
 */
export class McpApp {
	/** What the views wrote to the agent. */
	messages = [];
	/** What the views told the agent without a question. */
	context = [];
	/** The pages that the views opened. */
	links = [];

	/**
	 * @param {Object} fixtures
	 * @param {Object} fixtures.page         The page.
	 * @param {Object} fixtures.muPlugin     The fixture for plugins.
	 * @param {Object} fixtures.requestUtils The utilities of an administrator.
	 * @param {Object} account               The account to use, from `userFactory`. An administrator by default.
	 */
	static async connect( { page, muPlugin, requestUtils }, account ) {
		await muPlugin.write( 'mcp.php', PLUGIN );
		const userId = account ? account.user.id : 'me';
		const { password } = await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/users/${ userId }/application-passwords`,
			data: { name: `MCP ${ Date.now() } ${ Math.random() }` },
		} );
		const username = account?.username ?? requestUtils.user.username;
		const app = new McpApp();
		app.page = page;
		app.client = await request.newContext( {
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${ Buffer.from(
					`${ username }:${ password }`
				).toString( 'base64' ) }`,
				'X-E2E-MCP': '1',
			},
		} );
		return app;
	}

	/**
	 * Sends a request, and returns the whole answer.
	 *
	 * @param {string} method     The method of the protocol.
	 * @param {Object} params     The parameters.
	 * @param {Object} extensions The extensions that the app says it has.
	 */
	async send( method, params = {}, extensions = { [ VIEWS ]: {} } ) {
		const name = params.name ?? params.uri;
		const url = new URL(
			'?rest_route=/wp/v2/mcp',
			test.info().project.use.baseURL
		);
		const response = await this.client.post( url.href, {
			headers: {
				'MCP-Protocol-Version': VERSION,
				'Mcp-Method': method,
				...( name ? { 'Mcp-Name': name } : {} ),
			},
			data: {
				jsonrpc: '2.0',
				id: 1,
				method,
				params: {
					...params,
					_meta: {
						'io.modelcontextprotocol/protocolVersion': VERSION,
						'io.modelcontextprotocol/clientCapabilities': {
							elicitation: {},
							extensions,
						},
					},
				},
			},
		} );
		return response.json();
	}

	async getTools() {
		return ( await this.send( 'tools/list' ) ).result.tools;
	}

	/**
	 * Calls a tool as the agent does, and returns its text.
	 *
	 * @param {string} name  The name of the tool.
	 * @param {Object} input The input.
	 */
	async call( name, input ) {
		const { result, error } = await this.send( 'tools/call', {
			name,
			arguments: input,
		} );
		if ( error || result.isError ) {
			throw new Error( error?.message ?? result.content[ 0 ].text );
		}
		return JSON.parse( result.content[ 0 ].text );
	}

	/**
	 * Calls a tool, and shows its view below the others.
	 *
	 * @param {string} name    The name of the tool.
	 * @param {Object} input   The input.
	 * @param {Object} context What the app says about itself.
	 * @return {import('@playwright/test').FrameLocator} The view.
	 */
	async show( name, input, context = { theme: 'light' } ) {
		if ( ! this.isOpen ) {
			this.isOpen = true;
			await this.open();
		}
		const tool = ( await this.getTools() ).find(
			( item ) => item.name === name
		);
		const { result } = await this.send( 'tools/call', {
			name,
			arguments: input,
		} );
		await this.page.evaluate(
			( all ) => window.showView( ...all ),
			[ tool, input, result, context ]
		);
		return this.page.locator( 'body > iframe' ).last().contentFrame();
	}

	async open() {
		const { page } = this;
		const base = test.info().project.use.baseURL;
		// The browser does not know that this page is from the same computer as the styles.
		await page.context().grantPermissions( [ 'local-network-access' ] );
		await page.route( /[?&]e2e-(chat|view)=/, async ( route ) => {
			const uri = new URL( route.request().url() ).searchParams.get(
				'e2e-view'
			);
			if ( ! uri ) {
				return route.fulfill( {
					contentType: 'text/html',
					body: PAGE,
				} );
			}
			const { text, _meta } = (
				await this.send( 'resources/read', { uri } )
			).result.contents[ 0 ];
			const { resourceDomains, connectDomains } = _meta.ui.csp;
			const from = resourceDomains.join( ' ' );
			return route.fulfill( {
				contentType: 'text/html',
				headers: {
					'Content-Security-Policy': `default-src 'none'; script-src 'unsafe-inline' ${ from }; style-src 'unsafe-inline' ${ from }; img-src data: blob: ${ from }; font-src data: ${ from }; connect-src ${
						connectDomains.join( ' ' ) || "'none'"
					}; frame-src 'none'; form-action 'none'`,
				},
				body: text,
			} );
		} );
		await page.exposeFunction( 'answerView', async ( method, params ) => {
			switch ( method ) {
				case 'tools/call': {
					const tool = ( await this.getTools() ).find(
						( { name } ) => name === params.name
					);
					const visibility = tool?._meta?.ui?.visibility;
					if (
						! tool ||
						( visibility && ! visibility.includes( 'app' ) )
					) {
						return {
							error: { code: -32601, message: 'Not allowed' },
						};
					}
					const { result, error } = await this.send( method, params );
					return error ? { error } : { result };
				}
				case 'ui/message':
					this.messages.push( params.content[ 0 ].text );
					return { result: {} };
				case 'ui/update-model-context':
					this.context.push( params.content[ 0 ].text );
					return { result: {} };
				case 'ui/open-link':
					this.links.push( params.url );
					return { result: {} };
			}
			return { error: { code: -32601, message: 'Unknown' } };
		} );
		await page.goto( new URL( '?e2e-chat=1', base ).href );
	}
}
