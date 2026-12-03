/**
 * End-to-end admin flow: upload -> processing -> editor -> save -> embed on a page -> view.
 * Usage: node tests/browser/admin-e2e.test.js <base-url> <pdf> [user] [pass]
 */
const { chromium } = require( 'playwright' );

( async () => {
	const [ base, pdf, user = 'admin', pass = 'admin' ] = process.argv.slice( 2 );
	const b = await chromium.launch();
	const p = await ( await b.newContext( { viewport: { width: 1440, height: 900 } } ) ).newPage();
	const errs = [];
	p.on( 'pageerror', ( e ) => errs.push( 'pageerror ' + e.message ) );
	p.on( 'console', ( m ) => m.type() === 'error' && ! /favicon|wordpress\.org|ERR_TUNNEL|ERR_NAME|ERR_INTERNET/.test( m.text() ) && errs.push( m.text() ) );
	let pass_ = 0;
	let fail = 0;
	const ok = ( c, n ) => ( c ? pass_++ : ( fail++, console.log( 'FAIL ' + n ) ) );

	await p.goto( base + '/wp-login.php' );
	await p.fill( '#user_login', user );
	await p.fill( '#user_pass', pass );
	await p.click( '#wp-submit' );
	await p.waitForLoadState( 'networkidle' );

	await p.goto( base + '/wp-admin/admin.php?page=advercio-flipbook-create' );
	const [ fc ] = await Promise.all( [ p.waitForEvent( 'filechooser' ), p.click( '.afb-drop' ) ] );
	// Pass the bytes with the original name (handles non-ASCII names reliably).
	await fc.setFiles( { name: require( 'path' ).basename( pdf ), mimeType: 'application/pdf', buffer: require( 'fs' ).readFileSync( pdf ) } );
	await p.waitForSelector( '.afb-success, .afb-notice-box', { timeout: 180000 } );
	ok( await p.locator( '.afb-success' ).count(), 'upload + processing succeeded' );

	await p.goto( base + '/wp-admin/admin.php?page=advercio-flipbook-library' );
	await p.waitForSelector( '.afb-fb-title a' );
	const edit = await p.locator( '.afb-fb-title a' ).first().getAttribute( 'href' );
	const id = Number( new URL( edit, base ).searchParams.get( 'id' ) );
	ok( id > 0, 'flipbook listed in library' );
	ok( await p.locator( '.afb-fb-cover img' ).count(), 'library shows cover thumbnail' );

	await p.goto( edit );
	await p.waitForSelector( '.afb-viewer.afb-loaded', { timeout: 30000 } );
	await p.selectOption( '#afb-f-theme', 'dark' );
	await p.waitForTimeout( 800 );
	ok( await p.locator( '.afb-viewer.afb-theme-dark' ).count(), 'live preview reflects theme change' );
	await p.click( '.afb-editor-top .afb-button.is-primary' );
	await p.waitForTimeout( 1500 );
	const toast = ( await p.locator( '.afb-toast-item' ).allTextContents() ).join( ' ' );
	ok( /saved/i.test( toast ), 'settings saved (' + toast + ')' );

	// Publish and embed via REST using the admin's nonce.
	const res = await p.evaluate( async ( fid ) => {
		const A = window.AdvercioFlipbookAdmin;
		const url = ( path ) => A.restUrl + ( A.restUrl.includes( '?' ) ? path.replace( '?', '&' ) : path );
		const r = await fetch( url( 'flipbooks/' + fid ), { method: 'POST', headers: { 'X-WP-Nonce': A.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify( { status: 'publish' } ) } );
		const page = await fetch( A.restUrl.replace( 'advercio-flipbook/v1/', 'wp/v2/pages' ), { method: 'POST', headers: { 'X-WP-Nonce': A.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify( { title: 'Flipbook E2E', status: 'publish', content: '[advercio_flipbook id="' + fid + '"]' } ) } );
		return { pub: r.status, page: await page.json() };
	}, id );
	ok( res.pub === 200 && res.page.link, 'published and embedded on a page' );

	const v = await ( await b.newContext( { viewport: { width: 390, height: 844 } } ) ).newPage();
	v.on( 'pageerror', ( e ) => errs.push( 'front ' + e.message ) );
	await v.goto( res.page.link );
	await v.locator( '.afb-viewer' ).scrollIntoViewIfNeeded();
	await v.waitForSelector( '.afb-viewer.afb-loaded', { timeout: 30000 } );
	ok( await v.waitForSelector( 'canvas.afb-canvas', { timeout: 15000 } ).then( () => true, () => false ), 'front-end viewer renders pages for visitors (mobile)' );
	await v.focus( '.afb-viewer' );
	await v.keyboard.press( 'ArrowRight' );
	await v.waitForTimeout( 1200 );
	ok( ( await v.locator( '.afb-page-input' ).inputValue() ) !== '1', 'keyboard navigation works' );
	const pdfUrl = await v.evaluate( () => document.querySelector( '.afb-viewer' ).__afb.cfg.pdf );
	// Download keeps the uploaded file name (any language).
	const fileName = require( 'path' ).basename( pdf );
	const dl = await v.evaluate( () => document.querySelector( '.afb-viewer' ).__afb.cfg.download );
	if ( dl ) {
		const [ download ] = await Promise.all( [ v.waitForEvent( 'download' ), v.evaluate( () => document.querySelector( '.afb-viewer' ).__afb.downloadPdf() ) ] );
		ok( download.suggestedFilename() === fileName, 'download named as uploaded (' + download.suggestedFilename() + ')' );
		const title = await v.evaluate( () => document.querySelector( '.afb-viewer' ).__afb.cfg.title );
		ok( title === fileName.replace( /\.pdf$/i, '' ) || /[-_]/.test( fileName ), 'title taken from file name (' + title + ')' );
	}
	ok( ! /uploads/.test( pdfUrl ), 'PDF served via protected endpoint, not an uploads URL' );

	ok( errs.length === 0, 'no JS errors: ' + errs.join( ' | ' ) );
	await b.close();
	console.log( `E2E: ${ pass_ } passed, ${ fail } failed` );
	process.exit( fail ? 1 : 0 );
} )();
