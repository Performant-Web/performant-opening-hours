import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { ZONE, next, at } from './utils/site-clock';

// SPEC F7 in the browser: the if-open block's content is shown from the visitor's clock (P5),
// on a block theme and on a classic one.
const WEEK = JSON.stringify( { mon: [ [ '09:00', '17:00' ] ] } );
const CLASSIC = 'perfhours-classic-test';
const MON = 1;
const saved = { zone: '', theme: '' };
let pageId = '';

const BLOCKS = [ 'open', 'closed' ]
	.map(
		( s ) =>
			`<!-- wp:performant-opening-hours/if-open {"state":"${ s }"} --><div class="wp-block-performant-opening-hours-if-open"><!-- wp:paragraph --><p>${ s } content</p><!-- /wp:paragraph --></div><!-- /wp:performant-opening-hours/if-open -->`
	)
	.join( '' );

async function visit( page: Page, when: Date ) {
	await page.clock.setFixedTime( when );
	await page.goto( `/?page_id=${ pageId }` );
}

async function expectShown( page: Page, open: boolean, closed: boolean ) {
	const check = async ( text: string, shown: boolean ) =>
		shown ? expect( page.getByText( text ) ).toBeVisible() : expect( page.getByText( text ) ).toBeHidden();
	await check( 'open content', open );
	await check( 'closed content', closed );
}

test.beforeAll( () => {
	saved.zone = wpCli( 'option get timezone_string' ).trim();
	saved.theme = wpCli( 'option get stylesheet' ).trim();
	wpCli( `option update timezone_string ${ ZONE }` );
	wpCli( `option update perfhours_week '${ WEEK }' --format=json` );
	testsCli(
		`rm -rf wp-content/themes/${ CLASSIC } && cp -r wp-content/plugins/performant-opening-hours/tests/e2e/fixtures/classic-theme wp-content/themes/${ CLASSIC }`
	);
	const content = BLOCKS.replace( /'/g, '' );
	pageId = wpCli(
		`post create --post_type=page --post_status=publish --post_title='If page' --post_content='${ content }' --porcelain`
	).trim();
} );

// The editor test creates its page through the UI, so find it by title rather than by ID.
function deleteEditorPages() {
	const pages = JSON.parse(
		wpCli( 'post list --post_type=page --post_status=any --fields=ID,post_title --format=json' )
	) as { ID: number; post_title: string }[];
	for ( const page of pages.filter( ( p ) => p.post_title === 'If editor page' ) ) {
		wpCli( `post delete ${ page.ID } --force` );
	}
}

test.afterAll( () => {
	deleteEditorPages();
	wpCli( `post delete ${ pageId } --force` );
	wpCli( 'option delete perfhours_week' );
	wpCli( `option update timezone_string '${ saved.zone }'` );
	wpCli( `theme activate ${ saved.theme }` );
	testsCli( `rm -rf wp-content/themes/${ CLASSIC }` );
	// Switching away from the test theme stores its theme mods under our prefix: the lifecycle spec's leftover scan finds them.
	wpCli( `option delete theme_mods_${ CLASSIC }` );
} );

for ( const slug of [ 'twentytwentyfive', CLASSIC ] ) {
	test.describe( `on ${ slug }`, () => {
		test.beforeAll( () => {
			expect( wpCli( `theme activate ${ slug }` ) ).toContain( 'Success' );
		} );

		test( 'inside an interval open shows and closed hides', async ( { page } ) => {
			await visit( page, at( next( MON ), '12:00' ) );
			await expectShown( page, true, false );
		} );

		test( 'outside an interval the reverse', async ( { page } ) => {
			await visit( page, at( next( MON ), '18:00' ) );
			await expectShown( page, false, true );
		} );

		test( 'a theme rule div{display:block} does not show hidden content', async ( { page } ) => {
			await page.addInitScript( () => {
				document.addEventListener( 'DOMContentLoaded', () => {
					const style = document.createElement( 'style' );
					style.textContent = 'div{display:block}';
					document.head.appendChild( style );
				} );
			} );
			await visit( page, at( next( MON ), '12:00' ) );
			await expectShown( page, true, false );
		} );

		test( 'a page cached at 16:59 and viewed at 17:01 hides open and shows closed', async ( { page } ) => {
			// The cached HTML carries absolute intervals only, so the visit time alone decides.
			await visit( page, at( next( MON ), '16:59' ) );
			await expectShown( page, true, false );
			await visit( page, at( next( MON ), '17:01' ) );
			await expectShown( page, false, true );
		} );

		test( 'one script serves every wrapper', async ( { page } ) => {
			await visit( page, at( next( MON ), '12:00' ) );
			await expect( page.locator( '[data-perfhours-if]' ) ).toHaveCount( 2 );
			await expect( page.locator( 'script[src*="live"]' ) ).toHaveCount( 1 );
		} );

		test( 'after until both stay hidden', async ( { page } ) => {
			// The page carries 14 days of intervals; a visit 30 days on is past them.
			await visit( page, at( next( MON ), '12:00', 30 ) );
			await expectShown( page, false, false );
		} );
	} );
}

test( 'with every day closed the closed content shows', async ( { page } ) => {
	wpCli( `option update perfhours_week '${ JSON.stringify( { mon: [] } ) }' --format=json` );
	try {
		await visit( page, at( next( MON ), '12:00' ) );
		await expectShown( page, false, true );
	} finally {
		wpCli( `option update perfhours_week '${ WEEK }' --format=json` );
	}
} );

test( 'in the editor both states show with a label', async ( { admin, editor } ) => {
	await admin.createNewPost( { postType: 'page', title: 'If editor page' } );
	await editor.insertBlock( { name: 'performant-opening-hours/if-open' } );
	await expect( editor.canvas.getByText( 'Shown when open' ) ).toBeVisible();
	await editor.insertBlock( {
		name: 'performant-opening-hours/if-open',
		attributes: { state: 'closed' },
	} );
	await expect( editor.canvas.getByText( 'Shown when closed' ) ).toBeVisible();
} );
