import { describe, expect, it, vi } from 'vitest';
import { parsePluginInformation } from '../directory/plugin-information';

// The router comes from the server.
vi.mock( '@wordpress/routes-admin-app', () => ( {
	fetchAdmin: vi.fn(),
	RequestError: Error,
} ) );

const HTML = `
	<style>#plugin-information-title.with-banner { background-image: url( https://example.com/banner.png ); }</style>
	<div id="plugin-information-scrollable">
		<div id="plugin-information-title" class="with-banner"><div class="vignette"></div><h2>Green &amp; tea</h2></div>
		<div id="plugin-information-tabs"><a name="description" href="#">Description</a><a name="faq" href="#">FAQ</a><a name="reviews" href="#">Reviews</a></div>
		<div id="plugin-information-content">
			<div class="fyi"><ul>
				<li><strong>Version:</strong> 1.0</li>
				<li><strong>Author:</strong> <a href="https://example.com/ada">Ada</a></li>
				<li><a target="_blank" href="https://example.com/">Page of the plugin</a></li>
			</ul><h3>Contributors</h3><ul><li>Ada</li></ul></div>
			<div id="section-holder">
				<div class="notice notice-warning"><p>Not tested.</p></div>
				<div id="section-description" class="section"><p>All about it.</p></div>
				<div id="section-faq" class="section"> </div>
				<div id="section-reviews" class="section"><p>Good.</p></div>
			</div>
		</div>
	</div>
	<div id="plugin-information-footer"><a class="install-now button button-primary" href="update.php?action=install-plugin&amp;plugin=tea" aria-label="Install Green now" data-slug="tea">Install Now</a></div>`;

describe( 'parsePluginInformation', () => {
	it( 'reads the page about a plugin', () => {
		const information = parsePluginInformation( HTML )!;
		expect( information.title ).toBe( 'Green & tea' );
		expect( information.banner ).toBe( 'https://example.com/banner.png' );
		expect( information.facts ).toEqual( [
			{ label: 'Version', html: '1.0' },
			{
				label: 'Author',
				html: '<a href="https://example.com/ada" target="_blank" rel="noreferrer">Ada</a>',
			},
		] );
		expect( information.links ).toHaveLength( 1 );
		expect( information.notes ).toEqual( [ '<p>Not tested.</p>' ] );
		// A section without text has no tab.
		expect( information.sections.map( ( { id } ) => id ) ).toEqual( [
			'description',
			'reviews',
		] );
		expect( information.action ).toEqual( {
			type: 'install',
			label: 'Install Now',
			name: 'Install Green now',
			url: 'update.php?action=install-plugin&plugin=tea',
			plugin: null,
			isActive: false,
		} );
	} );

	it( 'returns nothing for an error', () => {
		expect(
			parsePluginInformation( '<p>Plugin not found.</p>' )
		).toBeUndefined();
	} );
} );
