import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { ZONE, next, at } from './utils/site-clock';

// SPEC F9 and F10 in the browser: soon, countdown and until, picked from the visitor's clock (P5).
// Wednesday is closed and the weekend is two touching 24-hour days.
const WEEK = JSON.stringify( {
	mon: [ [ '09:00', '17:00' ] ],
	tue: [ [ '09:00', '17:00' ] ],
	thu: [ [ '09:00', '17:00' ] ],
	fri: [ [ '09:00', '17:00' ] ],
	sat: [ [ '00:00', '24:00' ] ],
	sun: [ [ '00:00', '24:00' ] ],
} );
const MON = 1;
const TUE = 2;
const SAT = 6;

const pages: Record< string, string > = {};
const saved = { zone: '', format: '' };

function create( title: string, content: string ): string {
	return wpCli(
		`post create --post_type=page --post_status=publish --post_title='${ title }' --post_content='${ content }' --porcelain`
	).trim();
}

/** Counts the script's minute timers, by the name of the function it schedules. */
async function countTimers( page: Page, when: Date ) {
	// After the fake clock, so the wrapper is around Playwright's setTimeout and not replaced by it.
	await page.clock.setFixedTime( when );
	await page.addInitScript( () => {
		const w = window as unknown as { perfhoursTimers: number; setTimeout: typeof setTimeout };
		const original = w.setTimeout;
		w.perfhoursTimers = 0;
		w.setTimeout = ( ( fn: TimerHandler, ...rest: unknown[] ) => {
			if ( typeof fn === 'function' && fn.name === 'perfhoursTick' ) {
				w.perfhoursTimers++;
			}
			return original( fn, ...( rest as [ number ] ) );
		} ) as typeof setTimeout;
	} );
}

async function visit( page: Page, key: string, when: Date ) {
	await page.clock.setFixedTime( when );
	await page.goto( `/?page_id=${ pages[ key ] }` );
}

test.beforeAll( () => {
	saved.zone = wpCli( 'option get timezone_string' ).trim();
	saved.format = wpCli( 'option get time_format' ).trim();
	wpCli( `option update timezone_string ${ ZONE }` );
	wpCli( 'option update time_format H:i' );
	wpCli( `option update perfhours_week '${ WEEK }' --format=json` );
	pages.soon = create( 'Soon page', '[performant_opening_hours soon="yes"]' );
	pages.countdown = create(
		'Countdown page',
		'[performant_opening_hours countdown="yes"][performant_opening_hours countdown="yes" exceptions="no"]'
	);
	pages.until = create( 'Until page', '[performant_opening_hours until="yes"]' );
} );

test.afterAll( () => {
	for ( const id of Object.values( pages ) ) {
		wpCli( `post delete ${ id } --force` );
	}
	wpCli( 'option delete perfhours_week' );
	wpCli( `option update timezone_string '${ saved.zone }'` );
	wpCli( `option update time_format '${ saved.format }'` );
} );

test( '20 minutes before the end reads closing soon and stays open', async ( { page } ) => {
	await visit( page, 'soon', at( next( MON ), '16:40' ) );
	const label = page.locator( '.perfhours-label' );
	await expect( label ).toHaveText( 'Closing soon' );
	await expect( label ).toHaveAttribute( 'data-perfhours-soon', 'closing' );
	await expect( label ).toHaveAttribute( 'data-perfhours-state', 'open' );
	await expect( label ).not.toHaveAttribute( 'aria-live', /.*/ );
} );

test( '20 minutes before the start reads opening soon and stays closed', async ( { page } ) => {
	await visit( page, 'soon', at( next( MON ), '08:40' ) );
	const label = page.locator( '.perfhours-label' );
	await expect( label ).toHaveText( 'Opening soon' );
	await expect( label ).toHaveAttribute( 'data-perfhours-soon', 'opening' );
	await expect( label ).toHaveAttribute( 'data-perfhours-state', 'closed' );
} );

test( '45 minutes before the end reads the plain open text', async ( { page } ) => {
	await visit( page, 'soon', at( next( MON ), '16:15' ) );
	const label = page.locator( '.perfhours-label' );
	await expect( label ).toHaveText( 'Open now' );
	await expect( label ).not.toHaveAttribute( 'data-perfhours-soon', /.*/ );
} );

test( 'two touching 24-hour days at 23:50 are not closing soon', async ( { page } ) => {
	await visit( page, 'soon', at( next( SAT ), '23:50' ) );
	const label = page.locator( '.perfhours-label' );
	await expect( label ).toHaveText( 'Open now' );
	await expect( label ).not.toHaveAttribute( 'data-perfhours-soon', /.*/ );
} );

test( 'the countdown reads the minutes left and one timer runs for the page', async ( { page } ) => {
	await countTimers( page, at( next( MON ), '16:48' ) );
	await page.goto( `/?page_id=${ pages.countdown }` );
	const labels = page.locator( '.perfhours-label' );
	await expect( labels ).toHaveCount( 2 );
	for ( const label of await labels.all() ) {
		await expect( label ).toHaveText( 'Closes in 12 min' );
		await expect( label ).not.toHaveAttribute( 'aria-live', /.*/ );
	}
	expect( await page.evaluate( () => ( window as unknown as { perfhoursTimers: number } ).perfhoursTimers ) ).toBe( 1 );
} );

test( 'outside the window the countdown shows the plain text and no timer runs', async ( { page } ) => {
	await countTimers( page, at( next( MON ), '14:00' ) );
	await page.goto( `/?page_id=${ pages.countdown }` );
	await expect( page.locator( '.perfhours-label' ).first() ).toHaveText( 'Open now' );
	expect( await page.evaluate( () => ( window as unknown as { perfhoursTimers: number } ).perfhoursTimers ) ).toBe( 0 );
} );

test( 'the countdown updates when the minute changes', async ( { page } ) => {
	const start = at( next( MON ), '16:48' );
	await page.clock.install( { time: new Date( start.getTime() - 10_000 ) } );
	await page.clock.pauseAt( start );
	await page.goto( `/?page_id=${ pages.countdown }` );
	const label = page.locator( '.perfhours-label' ).first();
	await expect( label ).toHaveText( 'Closes in 12 min' );
	await page.clock.fastForward( 60_000 );
	await expect( label ).toHaveText( 'Closes in 11 min' );
} );

test( 'until names the end while open and the next start while closed', async ( { page } ) => {
	const label = page.locator( '.perfhours-label' );
	await visit( page, 'until', at( next( MON ), '14:00' ) );
	await expect( label ).toHaveText( 'Open until 17:00' );

	// Tuesday 18:00: Wednesday is closed, so the next start is Thursday 09:00, more than 12 hours away.
	await visit( page, 'until', at( next( TUE ), '18:00' ) );
	await expect( label ).toHaveText( 'Opens Thu 09:00' );
} );
