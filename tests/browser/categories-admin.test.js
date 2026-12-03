/**
 * Admin UI for categories: pick categories in the flipbook editor, save, and the
 * share link becomes /category/name/; settings page shows the address options.
 * Usage: node tests/browser/categories-admin.test.js <base-url> <flipbook-id> [user] [pass]
 */
const { chromium } = require( 'playwright' );
( async () => {
	const [ base, id, user = 'admin', pass = 'admin' ] = process.argv.slice( 2 );
	const b = await chromium.launch();
	const p = await b.newPage( { viewport: { width: 1400, height: 900 } } );
	let pass_ = 0;
	let fail = 0;
	const ok = ( c, n ) => ( c ? pass_++ : ( fail++, console.log( 'FAIL ' + n ) ) );
	const errs = [];
	p.on( 'pageerror', ( e ) => errs.push( e.message ) );

	await p.goto( base + '/wp-login.php' );
	await p.fill( '#user_login', user );
	await p.fill( '#user_pass', pass );
	await p.click( '#wp-submit' );
	await p.waitForLoadState( 'networkidle' );

	await p.goto( base + '/wp-admin/admin.php?page=advercio-flipbook-edit&id=' + id );
	await p.waitForSelector( '.afb-cats' );
	const names = await p.$$eval( '.afb-cat', ( els ) => els.map( ( e ) => e.textContent.trim() ) );
	ok( names.includes( 'ई-पेपर' ), 'category list shows the site categories (incl. Hindi): ' + names.join( ', ' ) );
	// Untick everything, then tick ई-पेपर.
	for ( const cb of await p.$$( '.afb-cat input:checked' ) ) {
		await cb.uncheck();
	}
	await p.locator( '.afb-cat', { hasText: 'ई-पेपर' } ).locator( 'input' ).check();
	ok( ( await p.textContent( '.afb-cats + .afb-help' ) ).includes( '/ई-पेपर/' ), 'hint shows the new link' );
	await p.click( 'button:has-text("Save changes")' );
	await p.waitForSelector( '.afb-toast-item', { timeout: 10000 } );
	await p.waitForTimeout( 500 );
	const link = await p.$$eval( '.afb-embed code', ( els ) => els.map( ( e ) => e.textContent ).find( ( t ) => t.startsWith( 'http' ) ) || '' );
	ok( decodeURIComponent( link ).includes( '/ई-पेपर/' ) && ! link.includes( '/flipbook/' ), 'share link after save: ' + decodeURIComponent( link ) );
	const res = await p.request.get( link, { maxRedirects: 0 } );
	ok( res.status() === 200 && ( await res.text() ).includes( 'afb-viewer ' ), 'share link opens the flipbook' );
	// Reload: selection persisted.
	await p.reload();
	await p.waitForSelector( '.afb-cats' );
	const checked = await p.$$eval( '.afb-cat input:checked', ( els ) => els.map( ( e ) => e.parentElement.textContent.trim() ) );
	ok( checked.length === 1 && checked[ 0 ] === 'ई-पेपर', 'selection is saved' );
	// Remove the category again → /flipbook/ link.
	await p.locator( '.afb-cat', { hasText: 'ई-पेपर' } ).locator( 'input' ).uncheck();
	await p.click( 'button:has-text("Save changes")' );
	await p.waitForTimeout( 1500 );
	const link2 = await p.$$eval( '.afb-embed code', ( els ) => els.map( ( e ) => e.textContent ).find( ( t ) => t.startsWith( 'http' ) ) || '' );
	ok( link2.includes( '/flipbook/' ), 'no category → /flipbook/ link: ' + decodeURIComponent( link2 ) );

	// Settings page.
	await p.goto( base + '/wp-admin/admin.php?page=advercio-flipbook-settings' );
	await p.waitForSelector( '#afb-o-share_url' );
	ok( ( await p.inputValue( '#afb-o-share_url' ) ) === 'category', 'address setting defaults to /category/name/' );
	ok( await p.isChecked( '#afb-o-category_archives' ), '"List flipbooks on category pages" is on by default' );
	ok( errs.length === 0, 'no JS errors ' + errs.join( '; ' ) );
	await p.goto( base + '/wp-admin/admin.php?page=advercio-flipbook-edit&id=' + id );
	await p.waitForSelector( '.afb-cats' );
	await p.screenshot( { path: '/tmp/wpenv/shots/categories-editor.png' } );
	await b.close();
	console.log( `Categories admin: ${ pass_ } passed, ${ fail } failed` );
	process.exit( fail ? 1 : 0 );
} )();
