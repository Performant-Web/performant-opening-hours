import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { ZONE, next, at, siteToday } from './utils/site-clock';

// SPEC F8: the row of the visitor's moment in the site's days is marked; the windows are absolute times.
const WEEK = JSON.stringify( { mon: [ [ '09:00', '17:00' ] ] } );
const MON = 1;

let pageId = '';
const saved = { zone: '', start: '' };

// Tuesday already in Tokyo while it is Monday evening at the site.
test.use( { timezoneId: 'Asia/Tokyo' } );

test.beforeAll( () => {
	saved.zone = wpCli( 'option get timezone_string' ).trim();
	saved.start = wpCli( 'option get start_of_week' ).trim();
	wpCli( `option update timezone_string ${ ZONE }` );
	wpCli( 'option update start_of_week 1' );
	wpCli( `option update perfhours_week '${ WEEK }' --format=json` );
	pageId = wpCli(
		`post create --post_type=page --post_status=publish --post_title='Highlight page' --post_content='[performant_opening_hours highlight="yes"][performant_opening_hours highlight="yes" label="no"]' --porcelain`
	).trim();
} );

test.afterAll( () => {
	wpCli( `post delete ${ pageId } --force` );
	wpCli( 'option delete perfhours_week' );
	wpCli( `option update timezone_string '${ saved.zone }'` );
	wpCli( `option update start_of_week ${ saved.start }` );
} );

test( 'each table marks Monday at 23:30 Monday site time, wherever the visitor is', async ( { page } ) => {
	await page.clock.setFixedTime( at( next( MON ), '23:30' ) );
	await page.goto( `/?page_id=${ pageId }` );
	const tables = page.locator( 'table.perfhours-table' );
	await expect( tables ).toHaveCount( 2 );
	for ( const table of await tables.all() ) {
		const rows = table.locator( 'tbody tr' );
		await expect( rows.nth( 0 ) ).toHaveAttribute( 'aria-current', 'date' );
		await expect( rows.nth( 0 ) ).toHaveClass( /\bperfhours-today\b/ );
		await expect( table.locator( 'tr[aria-current]' ) ).toHaveCount( 1 );
	}
} );

test( 'a clock past the last window marks no row', async ( { page } ) => {
	await page.clock.setFixedTime( at( siteToday(), '12:00', 15 ) );
	await page.goto( `/?page_id=${ pageId }` );
	await expect( page.locator( 'table.perfhours-table' ) ).toHaveCount( 2 );
	await expect( page.locator( 'tr[aria-current]' ) ).toHaveCount( 0 );
	await expect( page.locator( 'tr.perfhours-today' ) ).toHaveCount( 0 );
} );
