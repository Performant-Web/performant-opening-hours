import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// SPEC F5, Must never 6: with structured data on and an address saved, a page with our shortcode twice
// prints one JSON-LD block that parses; a page without our shortcode prints none.
const WEEK = JSON.stringify( {
	mon: [ [ '09:00', '17:00' ] ],
	tue: [ [ '09:00', '17:00' ] ],
} );
const ADDRESS = JSON.stringify( {
	streetAddress: '1 Main Street',
	addressLocality: 'Toronto',
	addressRegion: 'ON',
	postalCode: 'M5V 1A1',
	addressCountry: 'CA',
} );

let withHours = '';
let without = '';

test.beforeAll( () => {
	wpCli( `option update perfhours_week '${ WEEK }' --format=json` );
	wpCli( `option update perfhours_address '${ ADDRESS }' --format=json` );
	wpCli( 'option update perfhours_schema 1' );
	withHours = wpCli(
		`post create --post_type=page --post_status=publish --post_title='Schema page' --post_content='[performant_opening_hours][performant_opening_hours]' --porcelain`
	).trim();
	without = wpCli(
		`post create --post_type=page --post_status=publish --post_title='No hours page' --post_content='Nothing here' --porcelain`
	).trim();
} );

test.afterAll( () => {
	wpCli( `post delete ${ withHours } ${ without } --force` );
	wpCli( 'option delete perfhours_week' );
	wpCli( 'option delete perfhours_address' );
	wpCli( 'option delete perfhours_schema' );
} );

test( 'one JSON-LD block on a page with the shortcode twice, none without it', async ( { page } ) => {
	await page.goto( `/?page_id=${ withHours }` );
	await expect( page.locator( '.perfhours' ) ).toHaveCount( 2 );
	const blocks = page.locator( 'script[type="application/ld+json"]' );
	const ours = [];
	for ( const text of await blocks.allTextContents() ) {
		const node = JSON.parse( text );
		if ( node[ '@id' ]?.endsWith( '#perfhours-business' ) ) {
			ours.push( node );
		}
	}
	expect( ours ).toHaveLength( 1 );
	expect( ours[ 0 ][ '@type' ] ).toBe( 'LocalBusiness' );
	expect( ours[ 0 ].address.addressLocality ).toBe( 'Toronto' );
	expect( ours[ 0 ].openingHoursSpecification.length ).toBeGreaterThan( 0 );

	await page.goto( `/?page_id=${ without }` );
	await expect( page.locator( 'body' ) ).toContainText( 'Nothing here' );
	expect( await page.locator( 'script[type="application/ld+json"]' ).count() ).toBe( 0 );
} );
