/**
 * Regression checks for: share page covered by theme elements, fit-width embeds
 * cut off with inner scrollbars, and a lone cover sitting off-centre.
 * Usage: node tests/browser/layout-fixes.test.js <share-url> <post-url-with-fit-width-embed>
 */
const { chromium } = require( 'playwright' );

( async () => {
	const [ shareUrl, postUrl ] = process.argv.slice( 2 );
	const b = await chromium.launch();
	let pass = 0;
	let fail = 0;
	const ok = ( c, n ) => ( c ? pass++ : ( fail++, console.log( 'FAIL ' + n ) ) );
	const errs = [];
	const ready = async ( p ) => {
		await p.locator( '.afb-viewer' ).first().scrollIntoViewIfNeeded();
		await p.waitForSelector( '.afb-viewer.afb-loaded canvas.afb-canvas', { timeout: 30000 } );
		await p.waitForTimeout( 900 );
	};

	for ( const [ name, w, h ] of [ [ 'desktop', 1600, 830 ], [ 'mobile', 390, 844 ] ] ) {
		const p = await b.newPage( { viewport: { width: w, height: h } } );
		p.on( 'pageerror', ( e ) => errs.push( e.message ) );
		// 1. Share page: nothing from the theme on top of the book.
		await p.goto( shareUrl );
		await ready( p );
		const share = await p.evaluate( () => {
			const v = document.querySelector( '.afb-viewer' );
			const pts = [ [ 0.5, 0.5 ], [ 0.5, 0.1 ], [ 0.45, 0.38 ], [ 0.1, 0.1 ] ];
			const covered = pts.filter( ( [ x, y ] ) => ! v.contains( document.elementFromPoint( window.innerWidth * x, window.innerHeight * y ) ) ).length;
			const r = v.getBoundingClientRect();
			return { covered, full: Math.abs( r.width - window.innerWidth ) < 2 && Math.abs( r.height - window.innerHeight ) < 2, header: getComputedStyle( document.getElementById( 'mock-social' ) || document.body ).display };
		} );
		ok( share.covered === 0, `${ name } share page: no theme element over the book (${ share.covered } points covered)` );
		ok( share.full, `${ name } share page: viewer fills the screen` );
		await p.screenshot( { path: `/tmp/wpenv/shots/fix-share-${ name }.png` } );

		// 2. Post with fit="width": no inner scrollbars, nothing cut off.
		await p.goto( postUrl );
		await ready( p );
		const post = await p.evaluate( () => {
			const v = document.querySelector( '.afb-viewer' );
			const st = v.querySelector( '.afb-stage' );
			const L = v.__afb.layout;
			const book = v.querySelector( '.afb-book' ).getBoundingClientRect();
			const sr = st.getBoundingClientRect();
			return {
				hScroll: st.scrollWidth > st.clientWidth + 1,
				vScroll: st.scrollHeight > st.clientHeight + 1,
				zoomedClass: v.classList.contains( 'afb-zoomed' ),
				inside: book.top >= sr.top - 1 && book.bottom <= sr.bottom + 1,
				widthUsed: L.bookW / ( v.clientWidth ),
				double: L.double,
			};
		} );
		ok( ! post.hScroll && ! post.vScroll, `${ name } fit-width embed: no scrollbars inside the viewer` );
		ok( post.inside, `${ name } fit-width embed: whole page visible vertically` );
		ok( ! post.zoomedClass, `${ name } fit-width embed: page flipping not blocked by pan mode` );
		ok( post.widthUsed > 0.85, `${ name } fit-width embed: uses the width (${ post.widthUsed.toFixed( 2 ) })` );

		// 3. Cover centred when shown alone in two-page mode; spread centred after flipping.
		if ( post.double ) {
			const centre = () => p.evaluate( () => {
				const v = document.querySelector( '.afb-viewer' );
				const sr = v.querySelector( '.afb-stage' ).getBoundingClientRect();
				const pages = [ ...v.querySelectorAll( '.stf__item' ) ].filter( ( e ) => getComputedStyle( e ).display !== 'none' ).map( ( e ) => e.getBoundingClientRect() ).filter( ( r ) => r.width > 0 );
				const left = Math.min( ...pages.map( ( r ) => r.left ) );
				const right = Math.max( ...pages.map( ( r ) => r.right ) );
				return Math.abs( ( left + right ) / 2 - ( sr.left + sr.right ) / 2 );
			} );
			ok( ( await centre() ) < 3, `${ name }: lone cover centred` );
			await p.evaluate( () => document.querySelector( '.afb-viewer' ).__afb.pf.flipNext() );
			await p.waitForTimeout( 1800 );
			ok( ( await centre() ) < 3, `${ name }: two-page spread centred after flip` );
			await p.screenshot( { path: `/tmp/wpenv/shots/fix-post-${ name }.png` } );
		}
		await p.close();
	}
	ok( errs.length === 0, 'no JS errors ' + errs.join( '; ' ) );
	await b.close();
	console.log( `Layout fixes: ${ pass } passed, ${ fail } failed` );
	process.exit( fail ? 1 : 0 );
} )();
