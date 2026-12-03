/**
 * width="full": viewer stretches edge to edge out of the post column, pages fill
 * the width, no sideways page scroll, stable layout, survives resizes/fullscreen.
 * Usage: node tests/browser/fullwidth.test.js <post-url>
 */
const { chromium } = require( 'playwright' );
( async () => {
	const url = process.argv[ 2 ];
	const b = await chromium.launch();
	let pass = 0;
	let fail = 0;
	const ok = ( c, n ) => ( c ? pass++ : ( fail++, console.log( 'FAIL ' + n ) ) );
	const measure = ( p ) => p.evaluate( () => {
		const v = document.querySelector( '.afb-viewer' );
		const r = v.getBoundingClientRect();
		const st = v.querySelector( '.afb-stage' );
		const L = v.__afb.layout;
		const vw = document.documentElement.clientWidth;
		return {
			left: r.left,
			right: vw - r.right,
			pageOverflow: document.documentElement.scrollWidth > vw + 1,
			inner: st.scrollWidth > st.clientWidth + 1 || st.scrollHeight > st.clientHeight + 1,
			fill: L.bookW / st.clientWidth,
			snap: L.pageW + 'x' + L.pageH + ':' + v.style.height + ':' + v.style.width,
			parentW: v.parentElement.getBoundingClientRect().width,
			vw,
		};
	} );
	for ( const [ name, w, h, mobile ] of [ [ 'desktop', 1440, 900, false ], [ 'tablet', 820, 1180, true ], [ 'phone', 390, 844, true ] ] ) {
		const ctx = await b.newContext( { viewport: { width: w, height: h }, isMobile: mobile, hasTouch: mobile } );
		const p = await ctx.newPage();
		const errs = [];
		p.on( 'pageerror', ( e ) => errs.push( e.message ) );
		await p.goto( url );
		await p.locator( '.afb-viewer' ).scrollIntoViewIfNeeded();
		await p.waitForSelector( '.afb-viewer.afb-loaded canvas.afb-canvas', { timeout: 30000 } );
		await p.waitForTimeout( 1000 );
		const m = await measure( p );
		ok( Math.abs( m.left ) < 1.5 && Math.abs( m.right ) < 1.5, `${ name }: edge to edge (left ${ m.left.toFixed( 1 ) }, right ${ m.right.toFixed( 1 ) }; column ${ Math.round( m.parentW ) } of ${ m.vw })` );
		ok( ! m.pageOverflow, `${ name }: no sideways page scroll` );
		ok( ! m.inner, `${ name }: no scrollbars inside the viewer` );
		ok( m.fill > 0.9, `${ name }: pages fill the width (${ m.fill.toFixed( 2 ) })` );
		await p.waitForTimeout( 1500 );
		ok( ( await measure( p ) ).snap === m.snap, `${ name }: layout stable (no resize loop)` );
		// Resize the window: still edge to edge.
		await p.setViewportSize( { width: Math.round( w * 0.8 ), height: h } );
		await p.waitForTimeout( 900 );
		const m2 = await measure( p );
		ok( Math.abs( m2.left ) < 1.5 && Math.abs( m2.right ) < 1.5 && ! m2.pageOverflow, `${ name }: still edge to edge after resize` );
		// Fullscreen and back.
		const fs = await p.evaluate( async () => {
			const v = document.querySelector( '.afb-viewer' ).__afb;
			v.toggleFullscreen();
			await new Promise( ( res ) => setTimeout( res, 700 ) );
			const r = v.root.getBoundingClientRect();
			const good = Math.abs( r.width - window.innerWidth ) < 2 && Math.abs( r.left ) < 2;
			v.toggleFullscreen();
			await new Promise( ( res ) => setTimeout( res, 700 ) );
			return good;
		} );
		const m3 = await measure( p );
		ok( fs && Math.abs( m3.left ) < 1.5 && Math.abs( m3.right ) < 1.5, `${ name }: fullscreen works and returns to edge to edge` );
		ok( errs.length === 0, `${ name }: no JS errors ${ errs.join( '; ' ) }` );
		await p.setViewportSize( { width: w, height: h } );
		await p.waitForTimeout( 800 );
		await p.screenshot( { path: `/tmp/wpenv/shots/fullwidth-${ name }.png` } );
		await ctx.close();
	}
	// Narrow centred column with overflow visible (classic / Elementor themes).
	{
		const ctx = await b.newContext( { viewport: { width: 1280, height: 900 } } );
		const p = await ctx.newPage();
		await p.goto( url );
		await p.evaluate( () => {
			const v = document.querySelector( '.afb-viewer' );
			const box = document.createElement( 'div' );
			box.style.cssText = 'max-width:560px;margin:0 auto;padding:0 23px;border-left:3px solid #ccc';
			v.parentElement.insertBefore( box, v );
			box.appendChild( v );
		} );
		await p.locator( '.afb-viewer' ).scrollIntoViewIfNeeded();
		await p.waitForSelector( '.afb-viewer.afb-loaded canvas.afb-canvas', { timeout: 30000 } );
		await p.setViewportSize( { width: 1279, height: 900 } );
		await p.waitForTimeout( 1200 );
		const m = await measure( p );
		ok( Math.abs( m.left ) < 1.5 && Math.abs( m.right ) < 1.5 && ! m.pageOverflow, `narrow column: edge to edge (left ${ m.left.toFixed( 1 ) }, right ${ m.right.toFixed( 1 ) }, overflow ${ m.pageOverflow })` );
		ok( m.fill > 0.9, `narrow column: pages fill the width (${ m.fill.toFixed( 2 ) })` );
		await ctx.close();
	}
	await b.close();
	console.log( `Full width: ${ pass } passed, ${ fail } failed` );
	process.exit( fail ? 1 : 0 );
} )();
