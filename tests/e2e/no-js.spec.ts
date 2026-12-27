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
let liveId = '';

test.use( { javaScriptEnabled: false } );

test.beforeAll( () => {
	wpCli( `option update perfhours_week '${ WEEK }' --format=json` );
	pageId = wpCli(
		`post create --post_type=page --post_status=publish --post_title='No JS page' --post_content='[performant_opening_hours]' --porcelain`
	).trim();
	liveId = wpCli(
		`post create --post_type=page --post_status=publish --post_title='No JS live page' --post_content='[performant_opening_hours soon="yes" countdown="yes" until="yes" highlight="yes"]' --porcelain`
	).trim();
} );

test.afterAll( () => {
	wpCli( `post delete ${ pageId } --force` );
	wpCli( `post delete ${ liveId } --force` );
	wpCli( 'option delete perfhours_week' );
} );

test( 'without JavaScript the label shows only the neutral text', async ( { page } ) => {
	await page.goto( `/?page_id=${ pageId }` );
	const body = page.locator( 'body' );
	await expect( page.locator( '.perfhours-label' ) ).toHaveText( 'See our opening hours' );
	await expect( body ).not.toContainText( 'Open now' );
	await expect( body ).not.toContainText( 'Closed now' );
} );

test( 'without JavaScript the v0.2 options keep the neutral text and mark no row', async ( { page } ) => {
	await page.goto( `/?page_id=${ liveId }` );
	await expect( page.locator( '.perfhours-label' ) ).toHaveText( 'See our opening hours' );
	await expect( page.locator( 'table.perfhours-table' ) ).toHaveCount( 1 );
	await expect( page.locator( 'tr[aria-current]' ) ).toHaveCount( 0 );
	await expect( page.locator( '.perfhours-label' ) ).not.toHaveAttribute( 'data-perfhours-soon', /.*/ );
} );

test( 'without JavaScript neither state of conditional content is visible', async ( { page } ) => {
	const id = wpCli(
		`post create --post_type=page --post_status=publish --post_title='No JS if page' --post_content='[performant_opening_hours_if state="open"]Open text[/performant_opening_hours_if][performant_opening_hours_if state="closed"]Closed text[/performant_opening_hours_if]' --porcelain`
	).trim();
	await page.goto( `/?page_id=${ id }` );
	await expect( page.locator( '[data-perfhours-if]' ) ).toHaveCount( 2 );
	await expect( page.getByText( 'Open text' ) ).toBeHidden();
	await expect( page.getByText( 'Closed text' ) ).toBeHidden();
	wpCli( `post delete ${ id } --force` );
} );
