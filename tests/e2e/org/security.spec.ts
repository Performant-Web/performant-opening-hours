import { randomBytes } from 'node:crypto';
import type { APIRequestContext } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe, testsCli, wpCli } from '../utils/debug-log';
import { submitLoginForm } from '../utils/login';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. The entry points are the
// settings save (#43) and the exception Remove (#46), both admin-post actions. The first test fails
// when one is added (a REST route, an admin-ajax or admin-post action), until it is listed here with
// its refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a
// missing or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a
// user's own nonce for an action (`nonce_for`).
const SAVE = 'perfhours_save';
const REMOVE = 'perfhours_remove_exception';
const REST: string[] = [];
const AJAX: string[] = [];
const ADMIN_POST = [ `admin_post_${ REMOVE }`, `admin_post_${ SAVE }` ];
const NOT_ALLOWED = 'You are not allowed to change these settings.';
const EXPIRED = 'The link you followed has expired.';
// What a refused request would change if it got through: every field of each form.
const ATTEMPT = {
	'perfhours_week[mon][0][from]': '01:00',
	'perfhours_week[mon][0][to]': '02:00',
	'perfhours_texts[open]': 'Refused',
	perfhours_schema: '1',
	perfhours_keep_data: '1',
	from: '2099-12-25',
	to: '2099-12-25',
};

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

async function probe( request: APIRequestContext, nonceFor = '' ): Promise< Probe > {
	const response = await request.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ nonceFor }` );
	expect( response.status(), 'the security probe answers' ).toBe( 200 );
	return ( await response.json() ) as Probe;
}

/** POST to admin-post.php as the request's user, without following the redirect. No nonce when `nonce` is null. */
function adminPost( request: APIRequestContext, action: string, nonce: string | null ) {
	const form: Record< string, string > = { action, ...ATTEMPT };
	if ( null !== nonce ) {
		form._wpnonce = nonce;
	}
	return request.post( '/wp-admin/admin-post.php', { form, maxRedirects: 0 } );
}

/** Our stored options, names and values: what a refused request must leave as it was. */
function stored(): string {
	return wpCli( `option list --search='perfhours_*' --fields=option_name,option_value --format=json` ).trim();
}

/** A closed exception on 2099-12-25, the one ATTEMPT's Remove names, so a Remove that got through shows. */
function seedException(): void {
	wpCli(
		`option update perfhours_exceptions '[{"from":"2099-12-25","to":"2099-12-25","closed":true,"ranges":[],"note":"Seeded"}]' --format=json`
	);
}

test.describe( 'Org pain suite: our entry points', () => {
	let exceptions = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
		exceptions = wpCli( 'option get perfhours_exceptions --format=json 2>/dev/null' ).trim();
	} );

	test.beforeEach( () => seedException() );

	test.afterAll( () => {
		securityProbe( 'off' );
		wpCli( exceptions ? `option update perfhours_exceptions '${ exceptions.replace( /'/g, "'\\''" ) }' --format=json` : 'option delete perfhours_exceptions' );
	} );

	test.describe( 'as the administrator', () => {
		test( 'are the ones this spec checks', async ( { page } ) => {
			const found = await probe( page.request );
			expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
			expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
			expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
		} );

		for ( const action of [ SAVE, REMOVE ] ) {
			test( `${ action } without a nonce, or with a wrong one: 403, nothing changes`, async ( { page } ) => {
				const before = stored();
				expect( before ).toContain( 'Seeded' );
				for ( const nonce of [ null, '', 'a1b2c3d4e5' ] ) {
					const response = await adminPost( page.request, action, nonce );
					expect( response.status(), `nonce ${ JSON.stringify( nonce ) }` ).toBe( 403 );
					expect( await response.text() ).toContain( EXPIRED );
					expect( stored() ).toBe( before );
				}
			} );
		}

		test( 'Remove with the nonce does remove: the refusals above are the nonce\'s', async ( { page } ) => {
			const response = await adminPost( page.request, REMOVE, ( await probe( page.request, REMOVE ) ).nonce );
			expect( response.status() ).toBe( 302 );
			expect( stored() ).not.toContain( 'Seeded' );
		} );
	} );

	test.describe( 'as a subscriber', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );
		const login = 'perfhours_e2e_subscriber';
		const password = `E2e${ randomBytes( 16 ).toString( 'hex' ) }`;

		test.beforeAll( () => {
			wpCli( `user delete ${ login } --yes` );
			testsCli( `wp user create ${ login } ${ login }@example.com --role=subscriber --user_pass=${ password }` );
		} );

		test.afterAll( () => {
			wpCli( `user delete ${ login } --yes` );
		} );

		test.beforeEach( async ( { page } ) => {
			await submitLoginForm( page, login, password );
		} );

		for ( const action of [ SAVE, REMOVE ] ) {
			test( `${ action }, even with the subscriber's own valid nonce: 403, nothing changes`, async ( { page } ) => {
				const before = stored();
				const response = await adminPost( page.request, action, ( await probe( page.request, action ) ).nonce );
				expect( response.status() ).toBe( 403 );
				expect( await response.text() ).toContain( NOT_ALLOWED );
				expect( stored() ).toBe( before );
			} );
		}
	} );

	test.describe( 'anonymous', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );

		// We register no admin_post_nopriv_ action (the first test checks), so WordPress answers 400.
		for ( const action of [ SAVE, REMOVE ] ) {
			test( `${ action }: refused, nothing changes`, async ( { page } ) => {
				const before = stored();
				const response = await adminPost( page.request, action, null );
				expect( response.status() ).toBe( 400 );
				expect( stored() ).toBe( before );
			} );
		}
	} );
} );
