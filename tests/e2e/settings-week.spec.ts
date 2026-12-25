import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const SCREEN = 'options-general.php?page=performant-opening-hours';

test.describe( 'Settings → Opening Hours', () => {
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
} );
