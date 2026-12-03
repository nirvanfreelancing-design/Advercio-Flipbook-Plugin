/**
 * Responsive viewer checks with Playwright against a running WordPress.
 * Usage: node tests/browser/responsive.test.js <page-url> [screenshot-dir]
 */
const { chromium } = require( 'playwright' );

const VIEWPORTS = [
	[ 'desktop', 1440, 900 ],
	[ 'laptop', 1280, 720 ],
	[ 'tablet-portrait', 820, 1180 ],
	[ 'tablet-landscape', 1180, 820 ],
	[ 'mobile-portrait', 390, 844 ],
	[ 'mobile-landscape', 844, 390 ],
	[ 'small-mobile', 320, 640 ],
];

( async () => {
	const url = process.argv[ 2 ];
	const shots = process.argv[ 3 ];
	const browser = await chromium.launch();
	let pass = 0;
	let fail = 0;
	const ok = ( c, name ) => {
		if ( c ) {
			pass++;
		} else {
			fail++;
			console.log( '  FAIL ' + name );
		}
	};
	for ( const [ name, w, h ] of VIEWPORTS ) {
		const page = await browser.newPage( { viewport: { width: w, height: h } } );
		const errors = [];
		page.on( 'pageerror', ( e ) => errors.push( e.message ) );
		await page.goto( url, { waitUntil: 'networkidle' } );
		// Lazy init: bring every viewer into view.
		const count = await page.locator( '.afb-viewer' ).count();
		for ( let i = 0; i < count; i++ ) {
			await page.locator( '.afb-viewer' ).nth( i ).scrollIntoViewIfNeeded();
			await page.waitForTimeout( 250 );
		}
		await page.waitForFunction( () => [ ...document.querySelectorAll( '.afb-viewer' ) ].every( ( v ) => v.classList.contains( 'afb-loaded' ) || v.classList.contains( 'afb-failed' ) ), null, { timeout: 30000 } );
		await page.waitForTimeout( 800 );

		// Stability (no resize loop): sample layouts for 1.5 s.
		const changes = await page.evaluate( async () => {
			const vs = [ ...document.querySelectorAll( '.afb-viewer' ) ].map( ( v ) => v.__afb );
			const snap = () => vs.map( ( v ) => v && v.layout && v.layout.pageW + 'x' + v.layout.pageH + ':' + v.root.style.height ).join( '|' );
			const first = snap();
			let n = 0;
			for ( let i = 0; i < 15; i++ ) {
				await new Promise( ( r ) => setTimeout( r, 100 ) );
				if ( snap() !== first ) {
					n++;
				}
			}
			return n;
		} );
		ok( changes === 0, `${ name }: layout stable (no resize loop)` );

		const res = await page.evaluate( () => {
			const docOverflow = document.documentElement.scrollWidth > window.innerWidth + 1;
			return {
				docOverflow,
				viewers: [ ...document.querySelectorAll( '.afb-viewer' ) ].map( ( root, i ) => {
					const v = root.__afb;
					const L = v.layout;
					const book = root.querySelector( '.afb-book' ).getBoundingClientRect();
					const stage = root.querySelector( '.afb-stage' ).getBoundingClientRect();
					const parent = root.parentElement.getBoundingClientRect();
					return {
						i,
						failed: root.classList.contains( 'afb-failed' ),
						rootW: root.getBoundingClientRect().width,
						rootH: root.getBoundingClientRect().height,
						parentW: parent.width,
						fit: v.fit,
						heightMode: v.s.height_mode,
						double: L.double,
						aspectErr: Math.abs( book.width / book.height - v.aspect * ( L.double ? 2 : 1 ) ) / ( v.aspect * ( L.double ? 2 : 1 ) ),
						fitsW: book.width <= stage.width + 1,
						fitsH: book.height <= stage.height + 1,
						canvases: root.querySelectorAll( 'canvas.afb-canvas' ).length,
						vh: window.innerHeight,
					};
				} ),
			};
		} );
		ok( ! res.docOverflow, `${ name }: no horizontal page overflow` );
		for ( const v of res.viewers ) {
			const tag = `${ name } #${ v.i }`;
			ok( ! v.failed, `${ tag }: loaded` );
			ok( v.rootW <= v.parentW + 1, `${ tag }: viewer within its container (${ v.rootW } <= ${ v.parentW })` );
			ok( v.aspectErr < 0.02, `${ tag }: page aspect ratio preserved (err ${ v.aspectErr.toFixed( 3 ) })` );
			ok( v.canvases > 0, `${ tag }: pages rendered` );
			if ( v.fit === 'container' ) {
				ok( v.fitsW && v.fitsH, `${ tag }: book fits stage` );
			}
			if ( v.heightMode === 'auto' ) {
				ok( v.rootH <= v.vh, `${ tag }: auto height within viewport (${ v.rootH } <= ${ v.vh })` );
			}
		}
		console.log( `${ name }: ${ res.viewers.map( ( v ) => ( v.double ? 'D' : 'S' ) + Math.round( v.rootW ) ).join( ' ' ) }` );

		// Resize/orientation changes must not reload the PDF.
		const before = await page.evaluate( () => [ ...document.querySelectorAll( '.afb-viewer' ) ].map( ( r ) => r.__afb.pdf ) && ( window.__afbPdfs = [ ...document.querySelectorAll( '.afb-viewer' ) ].map( ( r ) => r.__afb.pdf ) ).length );
		await page.setViewportSize( { width: h, height: w } );
		await page.waitForTimeout( 500 );
		await page.setViewportSize( { width: w, height: h } );
		await page.waitForTimeout( 500 );
		const same = await page.evaluate( () => [ ...document.querySelectorAll( '.afb-viewer' ) ].every( ( r, i ) => r.__afb.pdf === window.__afbPdfs[ i ] ) );
		ok( before > 0 && same, `${ name }: rotate/resize keeps the loaded PDF (no reload)` );

		// Fullscreen fills the screen.
		const fsOk = await page.evaluate( async () => {
			const v = document.querySelector( '.afb-viewer' ).__afb;
			v.toggleFullscreen();
			await new Promise( ( r ) => setTimeout( r, 700 ) );
			const r = v.root.getBoundingClientRect();
			const good = Math.abs( r.width - window.innerWidth ) < 2 && Math.abs( r.height - window.innerHeight ) < 2 && v.layout.bookH <= r.height;
			v.toggleFullscreen();
			await new Promise( ( res ) => setTimeout( res, 400 ) );
			return good;
		} );
		ok( fsOk, `${ name }: fullscreen fills viewport and book fits` );
		ok( errors.length === 0, `${ name }: no JS errors ${ errors.join( '; ' ) }` );
		if ( shots ) {
			await page.evaluate( () => window.scrollTo( 0, 0 ) );
			await page.screenshot( { path: `${ shots }/responsive-${ name }.png`, fullPage: false } );
		}
		await page.close();
	}
	await browser.close();
	console.log( `\nResponsive: ${ pass } passed, ${ fail } failed` );
	process.exit( fail ? 1 : 0 );
} )();
