const test = require( 'node:test' );
const assert = require( 'node:assert' );
const { Layout } = require( '../../advercio-flipbook/assets/js/viewer.js' );

const A4 = 595 / 842;

test( 'fitBox respects both box dimensions and aspect', () => {
	const r = Layout.fitBox( 1000, 500, A4, 1 );
	assert.ok( r.h <= 500.001 && r.w <= 1000 );
	assert.ok( Math.abs( r.w / r.h - A4 ) < 1e-9 );
	const d = Layout.fitBox( 400, 2000, A4, 2 );
	assert.strictEqual( d.w, 200 );
} );

test( 'wide container chooses double, narrow chooses single', () => {
	assert.strictEqual( Layout.chooseDouble( 1400, 800, A4, 'auto' ), true );
	assert.strictEqual( Layout.chooseDouble( 390, 700, A4, 'auto' ), false );
	assert.strictEqual( Layout.chooseDouble( 320, 600, A4, 'auto' ), false );
} );

test( 'forced layout overrides auto', () => {
	assert.strictEqual( Layout.chooseDouble( 1000, 600, A4, 'double' ), true );
	assert.strictEqual( Layout.chooseDouble( 700, 1200, A4, 'double' ), true );
	assert.strictEqual( Layout.chooseDouble( 2000, 800, A4, 'single' ), false );
} );

test( 'landscape pages stay single unless very wide', () => {
	const land = 842 / 595;
	assert.strictEqual( Layout.chooseDouble( 900, 700, land, 'auto' ), false );
} );

test( 'container fit never overflows', () => {
	for ( const [ w, h ] of [ [ 1440, 800 ], [ 820, 1100 ], [ 390, 760 ], [ 240, 400 ], [ 100, 100 ] ] ) {
		for ( const aspect of [ A4, 1, 842 / 595, 0.5 ] ) {
			const L = Layout.compute( { availW: w, availH: h, aspect, fit: 'container' } );
			assert.ok( ! L.overflowX && ! L.overflowY, `${ w }x${ h } a=${ aspect }` );
			assert.ok( Math.abs( L.pageW / L.pageH - aspect ) < 0.1 );
		}
	}
} );

test( 'fit width fills width, fit height fills height', () => {
	const w = Layout.compute( { availW: 600, availH: 300, aspect: A4, fit: 'width', layout: 'single' } );
	assert.strictEqual( w.bookW, 600 );
	assert.ok( w.overflowY );
	const h = Layout.compute( { availW: 2000, availH: 500, aspect: A4, fit: 'height', layout: 'single' } );
	assert.ok( Math.abs( h.pageH - 500 ) <= 1 );
} );

test( 'actual size uses 96/72 scaling and zoom is clamped', () => {
	const L = Layout.compute( { availW: 800, availH: 400, aspect: A4, fit: 'actual', pdfW: 72, layout: 'single' } );
	assert.strictEqual( L.pageW, 96 );
	const z = Layout.compute( { availW: 400, availH: 400, aspect: A4, fit: 'container', zoom: 99, layout: 'single' } );
	const z1 = Layout.compute( { availW: 400, availH: 400, aspect: A4, fit: 'container', zoom: 1, layout: 'single' } );
	assert.ok( Math.abs( z.pageW / z1.pageW - 5 ) < 0.05 );
} );

test( 'invalid inputs are sanitised', () => {
	const L = Layout.compute( { availW: 0, availH: NaN, aspect: Infinity, fit: 'container' } );
	assert.ok( L.pageW >= 20 && L.pageH >= 20 && isFinite( L.pageW ) );
} );

test( 'spreads with and without cover', () => {
	assert.deepStrictEqual( Layout.spreads( 5, true ), [ [ 0 ], [ 1, 2 ], [ 3, 4 ] ] );
	assert.deepStrictEqual( Layout.spreads( 4, true ), [ [ 0 ], [ 1, 2 ], [ 3 ] ] );
	assert.deepStrictEqual( Layout.spreads( 4, false ), [ [ 0, 1 ], [ 2, 3 ] ] );
	assert.deepStrictEqual( Layout.spreads( 0, true ), [] );
} );

test( 'renderScale honours DPR and pixel budget', () => {
	assert.strictEqual( Layout.renderScale( 100, 100, 2, 1e9 ), 2 );
	assert.strictEqual( Layout.renderScale( 100, 100, 9, 1e9 ), 3 );
	assert.strictEqual( Layout.renderScale( 100, 100, 1, 1e9 ), 2, 'standard screens are supersampled 2x' );
	const r = Layout.renderScale( 2000, 2000, 3, 4e6 );
	assert.ok( 2000 * 2000 * r * r <= 4e6 + 1 );
	assert.ok( Layout.renderScale( 10000, 10000, 1, 1e6 ) >= 0.5 );
} );

test( 'phones never get a forced two-page spread or pages cut at the sides', () => {
	assert.strictEqual( Layout.chooseDouble( 344, 570, A4, 'double' ), false );
	for ( const fit of [ 'height', 'actual', 'container', 'width' ] ) {
		const L = Layout.compute( { availW: 344, availH: 570, aspect: A4, fit, layout: 'double', pdfW: 842 } );
		assert.ok( ! L.double && ! L.overflowX, fit );
	}
	// A visitor choosing a fit mode from the toolbar is respected.
	const chosen = Layout.compute( { availW: 344, availH: 570, aspect: A4, fit: 'height', fitChosen: true } );
	assert.ok( chosen.overflowX );
	// Wide screens keep "fit height".
	const wide = Layout.compute( { availW: 1200, availH: 500, aspect: A4, fit: 'height', layout: 'single' } );
	assert.ok( Math.abs( wide.pageH - 500 ) <= 1 );
} );
