/**
 * Phone checks: whole page visible (no two-page spread or sides cut off even when
 * the flipbook is set to "Two-page spread" / "Fit height"), and sharp text,
 * including after zooming in.
 * Usage: node tests/browser/mobile.test.js <url-with-viewer>
 */
const { chromium } = require( 'playwright' );

( async () => {
	const url = process.argv[ 2 ];
	const b = await chromium.launch();
	let pass = 0;
	let fail = 0;
	const ok = ( c, n ) => ( c ? pass++ : ( fail++, console.log( 'FAIL ' + n ) ) );
	for ( const [ name, w, h, dpr ] of [ [ 'phone 360', 360, 740, 3 ], [ 'phone 412', 412, 915, 2.625 ], [ 'phone landscape', 740, 360, 3 ] ] ) {
		const ctx = await b.newContext( { viewport: { width: w, height: h }, deviceScaleFactor: dpr, isMobile: true, hasTouch: true } );
		const p = await ctx.newPage();
		const errs = [];
		p.on( 'pageerror', ( e ) => errs.push( e.message ) );
		await p.goto( url );
		await p.locator( '.afb-viewer' ).first().scrollIntoViewIfNeeded();
		await p.waitForSelector( '.afb-viewer.afb-loaded canvas.afb-canvas', { timeout: 30000 } );
		await p.waitForTimeout( 1500 );
		const r = await p.evaluate( () => {
			const v = document.querySelector( '.afb-viewer' );
			const st = v.querySelector( '.afb-stage' ).getBoundingClientRect();
			const pages = [ ...v.querySelectorAll( '.stf__item' ) ].filter( ( e ) => getComputedStyle( e ).display !== 'none' ).map( ( e ) => e.getBoundingClientRect() ).filter( ( x ) => x.width > 0 );
			const c = [ ...v.querySelectorAll( 'canvas.afb-canvas' ) ].find( ( x ) => x.getBoundingClientRect().width > 0 && x.getBoundingClientRect().left >= -1 && x.getBoundingClientRect().left < window.innerWidth );
			return {
				label: v.querySelector( '.afb-page-input' ).value,
				left: Math.min( ...pages.map( ( x ) => x.left ) ) - st.left,
				right: st.right - Math.max( ...pages.map( ( x ) => x.right ) ),
				hScroll: v.querySelector( '.afb-stage' ).scrollWidth > v.querySelector( '.afb-stage' ).clientWidth + 1,
				density: c ? c.width / c.getBoundingClientRect().width : 0,
				landscape: window.innerWidth > window.innerHeight,
			};
		} );
		if ( ! r.landscape ) {
			ok( ! /-/.test( r.label ), `${ name }: one page at a time (shows "${ r.label }")` );
			ok( r.left >= -1 && r.right >= -1 && ! r.hScroll, `${ name }: page not cut at the sides (${ r.left.toFixed( 0 ) } / ${ r.right.toFixed( 0 ) })` );
		} else {
			ok( ! r.hScroll, `${ name }: no sideways scrolling` );
		}
		ok( r.density >= Math.min( dpr, 3 ) - 0.05, `${ name }: rendered at full screen sharpness (${ r.density.toFixed( 2 ) }x, screen ${ dpr }x)` );
		// Zoom in twice: on-screen page must be re-rendered sharper.
		await p.evaluate( () => {
			const v = document.querySelector( '.afb-viewer' ).__afb;
			v.zoomStep( 1 );
			v.zoomStep( 1 );
		} );
		await p.waitForTimeout( 2500 );
		const z = await p.evaluate( () => {
			const v = document.querySelector( '.afb-viewer' );
			const vis = v.__afb.visibleIndexes();
			const c = v.__afb.pages[ vis[ 0 ] ].canvas;
			return { zoom: v.__afb.zoom, perCss: c.width / v.__afb.layout.pageW };
		} );
		ok( z.zoom > 1 && z.perCss >= Math.min( dpr, 3 ) * 0.9 - 0.05, `${ name }: zoomed page sharp (${ z.perCss.toFixed( 2 ) }x at zoom ${ z.zoom })` );
		ok( errs.length === 0, `${ name }: no JS errors ${ errs.join( '; ' ) }` );
		// Zoom back out: the whole page must fit the width again.
		await p.evaluate( () => {
			const v = document.querySelector( '.afb-viewer' ).__afb;
			v.zoomStep( -1 );
			v.zoomStep( -1 );
		} );
		await p.waitForTimeout( 1200 );
		const back = await p.evaluate( () => {
			const v = document.querySelector( '.afb-viewer' );
			const st = v.querySelector( '.afb-stage' );
			return { zoom: v.__afb.zoom, hScroll: st.scrollWidth > st.clientWidth + 1 };
		} );
		ok( back.zoom === 1 && ! back.hScroll, `${ name }: zooming out restores the whole page` );
		await p.screenshot( { path: `/tmp/wpenv/shots/mobile-${ name.replace( / /g, '-' ) }.png` } );
		await ctx.close();
	}
	await b.close();
	console.log( `Mobile: ${ pass } passed, ${ fail } failed` );
	process.exit( fail ? 1 : 0 );
} )();
