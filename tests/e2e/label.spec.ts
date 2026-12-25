import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// The open-now label (SPEC F4, P5): the visitor's clock against the absolute intervals on the page.
// The site's zone has no daylight saving time, so local times are a fixed offset from UTC.
const ZONE = 'America/Regina';
const OFFSET_HOURS = -6;
const WEEK = JSON.stringify( {
	mon: [ [ '09:00', '17:00' ] ],
	tue: [ [ '09:00', '17:00' ] ],
	wed: [ [ '09:00', '17:00' ] ],
	thu: [ [ '09:00', '17:00' ] ],
	fri: [ [ '09:00', '17:00' ], [ '22:00', '02:00' ] ],
} );
const DAY = 86_400_000;

/** Midnight UTC of today's date in the site's zone, as the date's Date.UTC value. */
function siteToday(): number {
	const local = new Date( Date.now() + OFFSET_HOURS * 3_600_000 );
	return Date.UTC( local.getUTCFullYear(), local.getUTCMonth(), local.getUTCDate() );
}

/** The next date (1 to 7 days from today, site's zone) on this weekday; 0 is Sunday. */
function next( weekday: number ): number {
	const today = siteToday();
	const ahead = ( ( weekday - new Date( today ).getUTCDay() + 7 ) % 7 ) || 7;
	return today + ahead * DAY;
}

/** The instant of a site-local time on a date from next(). */
function at( date: number, hhmm: string, plusDays = 0 ): Date {
	const [ h, m ] = hhmm.split( ':' ).map( Number );
	return new Date( date + plusDays * DAY + ( h - OFFSET_HOURS ) * 3_600_000 + m * 60_000 );
}

function ymd( date: number ): string {
	return new Date( date ).toISOString().slice( 0, 10 );
}

let pageId = '';
let savedZone = '';

async function visit( page: Page, when: Date ) {
	await page.clock.setFixedTime( when );
	return page.goto( `/?page_id=${ pageId }` );
}

test.beforeAll( () => {
	savedZone = wpCli( 'option get timezone_string' ).trim();
	wpCli( `option update timezone_string ${ ZONE }` );
	wpCli( `option update perfhours_week '${ WEEK }' --format=json` );
	const sunday = ymd( next( 0 ) );
	wpCli(
		`option update perfhours_exceptions '${ JSON.stringify( [ { from: sunday, to: sunday, closed: true, note: 'Closed for stocktaking' } ] ) }' --format=json`
	);
	pageId = wpCli(
		`post create --post_type=page --post_status=publish --post_title='Label page' --post_content='[performant_opening_hours][performant_opening_hours exceptions="no"]' --porcelain`
	).trim();
} );

test.afterAll( () => {
	wpCli( `post delete ${ pageId } --force` );
	wpCli( 'option delete perfhours_week' );
	wpCli( 'option delete perfhours_exceptions' );
	wpCli( `option update timezone_string '${ savedZone }'` );
} );

function checks() {
	test( 'reads open inside an interval and closed outside it, on every label', async ( { page } ) => {
		const labels = page.locator( '.perfhours-label' );

		await visit( page, at( next( 1 ), '10:00' ) );
		await expect( labels ).toHaveCount( 2 );
		for ( const label of await labels.all() ) {
			await expect( label ).toHaveText( 'Open now' );
			await expect( label ).toHaveAttribute( 'data-perfhours-state', 'open' );
		}

		await visit( page, at( next( 1 ), '18:00' ) );
		for ( const label of await labels.all() ) {
			await expect( label ).toHaveText( 'Closed now' );
			await expect( label ).toHaveAttribute( 'data-perfhours-state', 'closed' );
		}
	} );

	test( 'an overnight Friday range is open at 01:00 Saturday and closed at 02:00', async ( { page } ) => {
		const label = page.locator( '.perfhours-label' ).first();

		await visit( page, at( next( 5 ), '01:00', 1 ) );
		await expect( label ).toHaveText( 'Open now' );

		await visit( page, at( next( 5 ), '02:00', 1 ) );
		await expect( label ).toHaveText( 'Closed now' );
	} );
}

test.describe( 'Open-now label', () => {
	checks();

	test( 'a copy cached at 16:59 reads closed when served at 17:01', async ( { page } ) => {
		const response = await visit( page, at( next( 1 ), '16:59' ) );
		await expect( page.locator( '.perfhours-label' ).first() ).toHaveText( 'Open now' );
		const cached = await response!.text();

		await page.route( /page_id=/, ( route ) => route.fulfill( { status: 200, contentType: 'text/html', body: cached } ) );
		await visit( page, at( next( 1 ), '17:01' ) );
		await expect( page.locator( '.perfhours-label' ).first() ).toHaveText( 'Closed now' );
	} );

	test( 'past the intervals the neutral text stays', async ( { page } ) => {
		await visit( page, new Date( siteToday() + 20 * DAY ) );
		const label = page.locator( '.perfhours-label' ).first();
		await expect( label ).toHaveText( 'See our opening hours' );
		await expect( label ).not.toHaveAttribute( 'data-perfhours-state', /./ );
	} );

	test( 'an exception row is hidden once it has expired', async ( { page } ) => {
		const row = page.locator( '[data-perfhours-expires]' );

		await visit( page, at( next( 0 ), '12:00' ) );
		await expect( row ).toBeVisible();

		await visit( page, at( next( 0 ), '12:00', 1 ) );
		await expect( row ).toBeHidden();
	} );
} );

test.describe( 'Open-now label in a browser in another time zone', () => {
	test.use( { timezoneId: 'Asia/Tokyo' } );
	checks();
} );
