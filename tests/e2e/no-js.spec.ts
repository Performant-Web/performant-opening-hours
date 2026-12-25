import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// Must never 4: without JavaScript the label keeps the neutral text; the server never says open or closed.
const WEEK = JSON.stringify( {
	mon: [ [ '00:00', '24:00' ] ],
	tue: [ [ '00:00', '24:00' ] ],
	wed: [ [ '00:00', '24:00' ] ],
	thu: [ [ '00:00', '24:00' ] ],
	fri: [ [ '00:00', '24:00' ] ],
	sat: [ [ '00:00', '24:00' ] ],
	sun: [ [ '00:00', '24:00' ] ],
} );

let pageId = '';

test.use( { javaScriptEnabled: false } );

test.beforeAll( () => {
	wpCli( `option update perfhours_week '${ WEEK }' --format=json` );
	pageId = wpCli(
		`post create --post_type=page --post_status=publish --post_title='No JS page' --post_content='[performant_opening_hours]' --porcelain`
	).trim();
} );

test.afterAll( () => {
	wpCli( `post delete ${ pageId } --force` );
	wpCli( 'option delete perfhours_week' );
} );

test( 'without JavaScript the label shows only the neutral text', async ( { page } ) => {
	await page.goto( `/?page_id=${ pageId }` );
	const body = page.locator( 'body' );
	await expect( page.locator( '.perfhours-label' ) ).toHaveText( 'See our opening hours' );
	await expect( body ).not.toContainText( 'Open now' );
	await expect( body ).not.toContainText( 'Closed now' );
} );
