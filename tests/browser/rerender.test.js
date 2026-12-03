/**
 * Page-builder re-render: replacing a viewer's markup (as Elementor's editor does
 * on every setting change) must start the new viewer and destroy the old one.
 * Usage: node tests/browser/rerender.test.js <page-url-with-a-viewer>
 */
const { chromium } = require( 'playwright' );
( async () => {
	const b = await chromium.launch();
	const p = await b.newPage( { viewport: { width: 1280, height: 900 } } );
	const errs = [];
	p.on( 'pageerror', ( e ) => errs.push( e.message ) );
	await p.goto( process.argv[ 2 ], { waitUntil: 'networkidle' } );
	await p.waitForSelector( '.afb-viewer.afb-loaded', { timeout: 30000 } );
	const r = await p.evaluate( async () => {
		const wait = ( ms ) => new Promise( ( res ) => setTimeout( res, ms ) );
		const html = document.querySelector( '.afb-viewer' ).outerHTML.replace( / afb-[a-z-]+(?=[ "])/g, ( m ) => ( /afb-(theme|bg|h|tb|tbs)-/.test( m ) ? m : '' ) );
		const host = document.createElement( 'div' );
		host.className = 'elementor-widget-container';
		document.body.prepend( host );
		const before = window.AdvercioFlipbook.instances.size;
		for ( let i = 0; i < 5; i++ ) {
			host.innerHTML = html.replace( /__afb/g, '' );
			await wait( 700 );
		}
		await wait( 2500 );
		const v = host.querySelector( '.afb-viewer' );
		return { before, after: window.AdvercioFlipbook.instances.size, loaded: v.classList.contains( 'afb-loaded' ) };
	} );
	const ok = r.loaded && r.after === r.before + 1;
	console.log( JSON.stringify( r ), errs );
	console.log( `Re-render: ${ ok && ! errs.length ? '2 passed, 0' : '0 passed, 2' } failed` );
	await b.close();
	process.exit( ok && ! errs.length ? 0 : 1 );
} )();
