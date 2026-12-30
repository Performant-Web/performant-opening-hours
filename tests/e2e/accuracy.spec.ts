import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { ZONE, next } from './utils/site-clock';

// QUALITY §9: what the plugin says about the site matches the site. The state is entered through the
// settings screen; the expected values come from WordPress (/wp/v2/settings and wp_date), never typed.
const SCREEN = 'options-general.php?page=performant-opening-hours';
const SAVED = [ 'perfhours_week', 'perfhours_exceptions', 'timezone_string', 'time_format' ];
// The admin list prints ranges as typed (HH:MM, SPEC F1); the front end follows time_format (SPEC F3).
// The front-end part sets a 12-hour format so it does not depend on the site's default.
const FRONT_TIME_FORMAT = 'g:i a';
const DAY = 86_400_000;
const before: Record< string, string > = {};

const iso = ( ms: number ) => new Date( ms ).toISOString().slice( 0, 10 );

/** Run PHP in WordPress; the code is passed base64-encoded so no quoting can change it. */
function php( code: string ): string {
	const encoded = Buffer.from( code ).toString( 'base64' );
	return wpCli( `eval 'eval( base64_decode( "${ encoded }" ) );'` ).trim();
}

/** A date in the site's date format, as the plugin prints it (noon, so no zone shift). */
const dateText = ( ymd: string, format: string ) =>
	php( `echo wp_date( ${ JSON.stringify( format ) }, ( new DateTimeImmutable( "${ ymd } 12:00", wp_timezone() ) )->getTimestamp() );` );

/** A time in the site's time format. */
const timeText = ( hhmm: string, format: string ) =>
	php( `echo wp_date( ${ JSON.stringify( format ) }, ( new DateTimeImmutable( "2001-01-15 ${ hhmm }", wp_timezone() ) )->getTimestamp() );` );

test.describe( 'Accuracy: the screen and the front end match the site', () => {
	test.beforeAll( () => {
		for ( const name of SAVED ) {
			before[ name ] = wpCli( `option get ${ name } --format=json 2>/dev/null` ).trim();
		}
		wpCli( `option update timezone_string ${ ZONE }` );
		wpCli( 'option delete perfhours_week' );
		wpCli( 'option delete perfhours_exceptions' );
	} );

	test.afterAll( () => {
		for ( const name of SAVED ) {
			wpCli(
				before[ name ]
					? `option update ${ name } '${ before[ name ].replace( /'/g, "'\\''" ) }' --format=json`
					: `option delete ${ name }`
			);
		}
	} );

	test( 'time zone, exceptions, hours and diagnostics agree with WordPress', async ( { admin, page, requestUtils } ) => {
		const closedDay = next( 2 );
		const spanFrom = closedDay + 2 * DAY;
		const spanTo = spanFrom + DAY;

		await admin.visitAdminPage( SCREEN );
		const days: [ string, string, string ][] = [
			[ 'Monday', '09:00', '17:00' ],
			[ 'Tuesday', '09:00', '17:00' ],
			[ 'Wednesday', '09:00', '17:00' ],
			[ 'Thursday', '09:00', '17:00' ],
			[ 'Friday', '09:00', '17:00' ],
			[ 'Saturday', '10:00', '14:00' ],
		];
		for ( const [ name, from, to ] of days ) {
			await page.getByLabel( `${ name }, From, range 1` ).fill( from );
			await page.getByLabel( `${ name }, To, range 1` ).fill( to );
			await page.locator( `input[name="perfhours_week[${ name.slice( 0, 3 ).toLowerCase() }][closed]"]` ).uncheck();
		}
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();

		const addException = async ( from: number, to: number | null, closed: boolean, note: string ) => {
			await page.getByLabel( 'From date' ).fill( iso( from ) );
			if ( to ) {
				await page.getByLabel( 'To date' ).fill( iso( to ) );
			}
			if ( closed ) {
				await page.locator( 'input[name="perfhours_exception[closed]"]' ).check();
			} else {
				await page.getByLabel( 'Exception, From, range 1' ).fill( '12:00' );
				await page.getByLabel( 'Exception, To, range 1' ).fill( '15:00' );
			}
			await page.getByLabel( 'Note' ).fill( note );
			await page.getByRole( 'button', { name: 'Add exception' } ).click();
			await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		};
		// Added in the opposite order to the one the list must show.
		await addException( spanFrom, spanTo, false, 'Stocktake' );
		await addException( closedDay, null, true, 'Inventory' );

		const settings = ( await requestUtils.rest( { path: '/wp/v2/settings' } ) ) as Record< string, string >;
		const dateFormat = settings.date_format;

		// The time-zone line.
		await expect( page.locator( '.wrap > p strong' ).first() ).toHaveText( settings.timezone );
		expect( settings.timezone ).toBe( ZONE );

		// The Upcoming list, in From order.
		const closedDates = dateText( iso( closedDay ), dateFormat );
		const spanDates = `${ dateText( iso( spanFrom ), dateFormat ) } – ${ dateText( iso( spanTo ), dateFormat ) }`;
		const spanHours = '12:00–15:00';
		const items = page.locator( 'h3:has-text("Upcoming") + ul > li' );
		await expect( items ).toHaveCount( 2 );
		await expect( items.nth( 0 ) ).toContainText( `${ closedDates }: Closed (Inventory)` );
		await expect( items.nth( 1 ) ).toContainText( `${ spanDates }: ${ spanHours } (Stocktake)` );

		// Copy diagnostics.
		const diagnostics = await page.getByLabel( 'Copy diagnostics' ).inputValue();
		expect( diagnostics ).toContain( 'Exceptions: 2' );
		expect( diagnostics ).toContain( `Time zone: ${ settings.timezone }` );

		// The front end.
		wpCli( `option update time_format '${ FRONT_TIME_FORMAT }'` );
		const pageId = wpCli(
			"post create --post_type=page --post_status=publish --post_title='Accuracy page' --post_content='[performant_opening_hours]' --porcelain"
		).trim();
		try {
			await page.goto( `/?page_id=${ pageId }` );
			const range = async ( from: string, to: string ) =>
				`${ timeText( from, FRONT_TIME_FORMAT ) } – ${ timeText( to, FRONT_TIME_FORMAT ) }`;
			const weekdays: [ string, string ][] = [
				[ 'Monday', await range( '09:00', '17:00' ) ],
				[ 'Tuesday', await range( '09:00', '17:00' ) ],
				[ 'Wednesday', await range( '09:00', '17:00' ) ],
				[ 'Thursday', await range( '09:00', '17:00' ) ],
				[ 'Friday', await range( '09:00', '17:00' ) ],
				[ 'Saturday', await range( '10:00', '14:00' ) ],
				[ 'Sunday', 'Closed' ],
			];
			for ( const [ name, hours ] of weekdays ) {
				await expect( page.locator( '.perfhours-table tr', { has: page.getByRole( 'rowheader', { name, exact: true } ) } ).locator( 'td' ) ).toHaveText( hours );
			}
			const list = page.locator( '.perfhours-exceptions > li' );
			await expect( list ).toHaveCount( 2 );
			await expect( list.nth( 0 ) ).toHaveText( `${ closedDates }: Closed Inventory` );
			await expect( list.nth( 1 ) ).toHaveText( `${ spanDates }: ${ await range( '12:00', '15:00' ) } Stocktake` );
		} finally {
			wpCli( `post delete ${ pageId } --force` );
		}
	} );
} );
