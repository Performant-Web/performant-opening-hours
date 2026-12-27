import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';

// The block's main flow (SPEC F3): saved hours show in the editor preview and on the published page,
// seven rows in the site's week order, on a block theme and on a classic one.
const WEEK = JSON.stringify( {
	mon: [ [ '09:00', '17:00' ] ],
	tue: [ [ '09:00', '17:00' ] ],
	wed: [ [ '09:00', '17:00' ] ],
	thu: [ [ '09:00', '17:00' ] ],
	fri: [ [ '09:00', '17:00' ] ],
} );
const CLASSIC = 'perfhours-classic-test';
const DAYS = [ 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ];

test.describe( 'Opening Hours block', () => {
	let theme = '';
	let startOfWeek = '';

	test.beforeAll( () => {
		theme = wpCli( 'option get stylesheet' ).trim();
		startOfWeek = wpCli( 'option get start_of_week' ).trim();
		wpCli( `option update perfhours_week '${ WEEK }' --format=json` );
		wpCli( 'option update start_of_week 0' );
		testsCli(
			`rm -rf wp-content/themes/${ CLASSIC } && cp -r wp-content/plugins/performant-opening-hours/tests/e2e/fixtures/classic-theme wp-content/themes/${ CLASSIC }`
		);
	} );

	test.afterAll( () => {
		wpCli( `theme activate ${ theme }` );
		wpCli( `option update start_of_week ${ startOfWeek }` );
		wpCli( 'option delete perfhours_week' );
		testsCli( `rm -rf wp-content/themes/${ CLASSIC }` );
		// Switching away from the test theme stores its theme mods under our prefix: the lifecycle spec's leftover scan finds them.
		wpCli( `option delete theme_mods_${ CLASSIC }` );
	} );

	test( 'previews in the editor and prints the week on block and classic themes', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page', title: 'Hours block page' } );
		await editor.insertBlock( { name: 'performant-opening-hours/hours' } );

		const preview = editor.canvas.locator( '[data-type="performant-opening-hours/hours"] .perfhours table' );
		await expect( preview ).toBeVisible();
		await expect( preview.locator( 'tr' ) ).toHaveCount( 7 );
		await expect( preview ).toContainText( 'Monday' );

		const id = await editor.publishPost();
		expect( id ).toBeTruthy();

		for ( const slug of [ 'twentytwentyfive', CLASSIC ] ) {
			expect( wpCli( `theme activate ${ slug }` ) ).toContain( 'Success' );
			await page.goto( `/?page_id=${ id }` );
			const rows = page.locator( '.perfhours table tr th' );
			await expect( rows, `seven rows on ${ slug }` ).toHaveCount( 7 );
			await expect( rows ).toHaveText( DAYS );
		}
	} );
} );
