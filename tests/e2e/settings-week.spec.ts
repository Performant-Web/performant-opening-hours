import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

const SCREEN = 'options-general.php?page=performant-opening-hours';

// What the screen saves. The spec puts each back as it found it, so the specs after it (soon.spec.ts
// reads the soon window and the until text) see the site's settings and not this spec's.
const SAVED = [ 'perfhours_week', 'perfhours_texts', 'perfhours_exceptions', 'perfhours_schema', 'perfhours_address', 'perfhours_keep_data' ];
const before: Record< string, string > = {};

test.describe( 'Settings → Opening Hours', () => {
	test.beforeAll( () => {
		for ( const name of SAVED ) {
			before[ name ] = wpCli( `option get ${ name } --format=json 2>/dev/null` ).trim();
		}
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

	test( 'saves a week and refuses a 00:00 to 00:00 day', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN );
		await page.getByLabel( 'Monday, From, range 1' ).fill( '09:00' );
		await page.getByLabel( 'Monday, To, range 1' ).fill( '12:00' );
		await page.getByLabel( 'Monday, From, range 2' ).fill( '13:00' );
		await page.getByLabel( 'Monday, To, range 2' ).fill( '17:00' );
		await page.locator( 'input[name="perfhours_week[mon][closed]"]' ).uncheck();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();

		await page.reload();
		await expect( page.getByLabel( 'Monday, From, range 1' ) ).toHaveValue( '09:00' );
		await expect( page.getByLabel( 'Monday, To, range 2' ) ).toHaveValue( '17:00' );

		await page.getByLabel( 'Monday, From, range 1' ).fill( '00:00' );
		await page.getByLabel( 'Monday, To, range 1' ).fill( '00:00' );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Use 00:00 to 24:00 for a full day' ) ).toBeVisible();

		await admin.visitAdminPage( SCREEN );
		await expect( page.getByLabel( 'Monday, From, range 1' ) ).toHaveValue( '09:00' );
	} );

	test( 'saves the soon window and an until text, and refuses 4 minutes', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN );
		await page.getByLabel( 'Soon means (minutes)' ).fill( '15' );
		await page.getByLabel( 'When open, until' ).fill( 'Here until {time}' );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await page.reload();
		await expect( page.getByLabel( 'Soon means (minutes)' ) ).toHaveValue( '15' );
		await expect( page.getByLabel( 'When open, until' ) ).toHaveValue( 'Here until {time}' );

		// The browser would stop 4 at min=5, so skip its check to reach the server's.
		await page.locator( 'form' ).first().evaluate( ( f ) => ( ( f as HTMLFormElement ).noValidate = true ) );
		await page.getByLabel( 'Soon means (minutes)' ).fill( '4' );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Soon means (minutes)' ).first() ).toBeVisible();
		await expect( page.locator( '.notice-error' ) ).toContainText( 'Soon means (minutes)' );
	} );

	test( 'adds a closed exception, lists it under Upcoming and removes it', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN );
		await page.getByLabel( 'From date' ).fill( '2099-12-25' );
		await page.getByLabel( 'Closed' ).last().check();
		await page.getByLabel( 'Note' ).fill( 'Christmas' );
		await page.getByRole( 'button', { name: 'Add exception' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: 'Upcoming' } ) ).toBeVisible();
		await expect( page.getByText( 'Christmas' ) ).toBeVisible();

		await page.getByRole( 'button', { name: 'Remove' } ).click();
		await expect( page.getByText( 'No exceptions yet.' ) ).toBeVisible();
	} );
} );
