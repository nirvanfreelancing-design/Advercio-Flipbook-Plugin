/*!
 * Advercio Flipbook – adaptive viewer.
 * One engine for every screen: layout is derived from the real available
 * space (ResizeObserver), never from device/user-agent detection.
 */
( function ( global ) {
	'use strict';

	/* ------------------------------------------------------------------ *
	 * Layout engine (pure, unit-tested in tests/js/layout.test.js)
	 * ------------------------------------------------------------------ */
	const Layout = {
		MIN_DOUBLE_PAGE_W: 260,
		/** Below this width (px) a viewer is "narrow": one page, never cut at the sides. */
		NARROW_W: 560,
		MIN_FORCED_DOUBLE_PAGE_W: 200,
		DOUBLE_RATIO: 0.66,
		ZOOM_STEPS: [ 1, 1.25, 1.5, 2, 2.5, 3, 4 ],

		fitBox( boxW, boxH, aspect, cols ) {
			const w = Math.max( 1, Math.min( boxW / cols, boxH * aspect ) );
			return { w, h: w / aspect };
		},

		/**
		 * Double-page is used when each page keeps most of the size it would have
		 * in single mode (or is not smaller at all) and stays readable.
		 */
		chooseDouble( availW, availH, aspect, pref ) {
			if ( pref === 'single' ) {
				return false;
			}
			const s1 = this.fitBox( availW, availH, aspect, 1 );
			const s2 = this.fitBox( availW, availH, aspect, 2 );
			if ( pref === 'double' ) {
				// "Two-page spread" is honoured wherever two pages stay readable;
				// phones and narrow columns get one page at a time.
				return availW >= this.NARROW_W && s2.w >= this.MIN_FORCED_DOUBLE_PAGE_W;
			}
			if ( s2.w >= s1.w * 0.95 ) {
				return true;
			}
			return s2.w >= s1.w * this.DOUBLE_RATIO && s2.w >= this.MIN_DOUBLE_PAGE_W;
		},

		/**
		 * @param {Object} o availW, availH, aspect (w/h), fit, zoom, layout, pdfW (pt)
		 * @return {Object} double, pageW, pageH, bookW, bookH, overflowX, overflowY
		 */
		compute( o ) {
			const aspect = o.aspect > 0 && isFinite( o.aspect ) ? o.aspect : 0.7071;
			const availW = Math.max( 40, o.availW || 0 );
			const availH = Math.max( 40, o.availH || 0 );
			const double = this.chooseDouble( availW, availH, aspect, o.layout || 'auto' );
			const cols = double ? 2 : 1;
			let fit = o.fit;
			// On narrow screens "fit height" and "actual size" would push the page past
			// both sides; show the whole page width instead (zoom still enlarges).
			if ( ! o.fitChosen && availW < this.NARROW_W && ( fit === 'height' || fit === 'actual' ) ) {
				fit = 'container';
			}
			let pw;
			switch ( fit ) {
				case 'width':
					pw = availW / cols;
					break;
				case 'height':
					pw = availH * aspect;
					break;
				case 'actual':
					pw = ( ( o.pdfW || 595 ) * 96 ) / 72;
					break;
				default:
					pw = this.fitBox( availW, availH, aspect, cols ).w;
			}
			const zoom = Math.min( 5, Math.max( 0.25, o.zoom || 1 ) );
			pw = Math.max( 20, Math.floor( pw * zoom ) );
			const ph = Math.max( 20, Math.floor( pw / aspect ) );
			return {
				double,
				pageW: pw,
				pageH: ph,
				bookW: pw * cols,
				bookH: ph,
				overflowX: pw * cols > availW + 1,
				overflowY: ph > availH + 1,
			};
		},

		/** Spreads as StPageFlip shows them in landscape mode (0-based). */
		spreads( count, showCover ) {
			const out = [];
			let i = 0;
			if ( showCover && count > 0 ) {
				out.push( [ 0 ] );
				i = 1;
			}
			for ( ; i < count; i += 2 ) {
				out.push( i + 1 < count ? [ i, i + 1 ] : [ i ] );
			}
			return out;
		},

		/** Canvas resolution budget: device pixel ratio capped by a pixel budget. */
		renderScale( cssW, cssH, dpr, maxPixels ) {
			// At least 2x so small print stays crisp on standard screens; up to 3x on
			// high-density phones.
			let ratio = Math.min( Math.max( dpr || 1, 2 ), 3 );
			const px = cssW * cssH * ratio * ratio;
			if ( px > maxPixels ) {
				ratio = Math.sqrt( maxPixels / ( cssW * cssH ) );
			}
			return Math.max( 0.5, ratio );
		},
	};

	if ( typeof module === 'object' && module.exports ) {
		module.exports = { Layout };
	}
	if ( typeof document === 'undefined' ) {
		return;
	}

	/* ------------------------------------------------------------------ *
	 * Helpers
	 * ------------------------------------------------------------------ */
	const G = global.AdvercioFlipbookAssets || {};
	const T = G.i18n || {};
	const t = ( k, fb ) => T[ k ] || fb || k;
	const fmt = ( s, ...a ) => {
		let i = 0;
		return String( s ).replace( /%(\d\$)?[sd]/g, ( m, pos ) => {
			const idx = pos ? parseInt( pos, 10 ) - 1 : i++;
			return a[ idx ] !== undefined ? a[ idx ] : '';
		} );
	};
	const el = ( tag, attrs, children ) => {
		const n = document.createElement( tag );
		if ( attrs ) {
			for ( const k in attrs ) {
				if ( attrs[ k ] === null || attrs[ k ] === undefined || attrs[ k ] === false ) {
					continue;
				}
				if ( k === 'class' ) {
					n.className = attrs[ k ];
				} else if ( k === 'text' ) {
					n.textContent = attrs[ k ];
				} else if ( k === 'html' ) {
					n.innerHTML = attrs[ k ]; // Only used with static, trusted SVG markup.
				} else {
					n.setAttribute( k, attrs[ k ] === true ? '' : attrs[ k ] );
				}
			}
		}
		( children || [] ).forEach( ( c ) => c && n.appendChild( c ) );
		return n;
	};
	const ICONS = {
		prev: 'M15 18l-6-6 6-6',
		next: 'M9 18l6-6-6-6',
		first: 'M17 18l-6-6 6-6M7 6v12',
		last: 'M7 18l6-6-6-6M17 6v12',
		zoomIn: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-4.3-4.3M11 8v6M8 11h6',
		zoomOut: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-4.3-4.3M8 11h6',
		full: 'M8 3H5a2 2 0 0 0-2 2v3M21 8V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3M16 21h3a2 2 0 0 0 2-2v-3',
		exitFull: 'M8 3v3a2 2 0 0 1-2 2H3M21 8h-3a2 2 0 0 1-2-2V3M3 16h3a2 2 0 0 1 2 2v3M16 21v-3a2 2 0 0 1 2-2h3',
		thumbs: 'M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z',
		toc: 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
		search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-4.3-4.3',
		download: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3',
		print: 'M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v8H6z',
		share: 'M18 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM6 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM18 22a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM8.6 13.5l6.8 4M15.4 6.5l-6.8 4',
		sound: 'M11 5L6 9H2v6h4l5 4V5zM15.5 8.5a5 5 0 0 1 0 7M19 5a10 10 0 0 1 0 14',
		mute: 'M11 5L6 9H2v6h4l5 4V5zM23 9l-6 6M17 9l6 6',
		more: 'M12 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2zM19 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2zM5 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2z',
		close: 'M18 6L6 18M6 6l12 12',
		fit: 'M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5',
	};
	const icon = ( name ) =>
		'<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' +
		ICONS[ name ] +
		'"/></svg>';
	const raf = global.requestAnimationFrame ? global.requestAnimationFrame.bind( global ) : ( f ) => setTimeout( f, 16 );
	const safeUrl = ( u ) => {
		try {
			const url = new URL( u, global.location.href );
			return [ 'http:', 'https:', 'mailto:', 'tel:' ].indexOf( url.protocol ) >= 0 ? url.href : '';
		} catch ( e ) {
			return '';
		}
	};
	const store = {
		get( k ) {
			try {
				return global.localStorage.getItem( 'afb_' + k );
			} catch ( e ) {
				return null;
			}
		},
		set( k, v ) {
			try {
				global.localStorage.setItem( 'afb_' + k, v );
			} catch ( e ) {}
		},
	};

	let pdfjsPromise = null;
	function loadPdfjs() {
		if ( ! pdfjsPromise ) {
			pdfjsPromise = import( G.pdfjs ).then( ( lib ) => {
				lib.GlobalWorkerOptions.workerSrc = G.worker;
				return lib;
			} );
			pdfjsPromise.catch( () => {
				pdfjsPromise = null;
			} );
		}
		return pdfjsPromise;
	}

	/* Memory budget per canvas, from real device capability (not UA). */
	function pixelBudget() {
		const mem = navigator.deviceMemory || 4;
		const screenPx = ( global.screen ? global.screen.width * global.screen.height : 2e6 ) * Math.pow( global.devicePixelRatio || 1, 2 );
		const base = mem <= 2 ? 3e6 : mem <= 4 ? 6e6 : 10e6;
		return Math.max( 2.5e6, Math.min( base, screenPx * 2 ) );
	}

	/* Synthesised paper "swish" (no audio asset needed). */
	let audioCtx = null;
	function playFlipSound() {
		try {
			const Ctx = global.AudioContext || global.webkitAudioContext;
			if ( ! Ctx ) {
				return;
			}
			audioCtx = audioCtx || new Ctx();
			const dur = 0.32;
			const buf = audioCtx.createBuffer( 1, Math.floor( audioCtx.sampleRate * dur ), audioCtx.sampleRate );
			const d = buf.getChannelData( 0 );
			for ( let i = 0; i < d.length; i++ ) {
				const p = i / d.length;
				d[ i ] = ( Math.random() * 2 - 1 ) * Math.pow( Math.sin( Math.PI * p ), 2 ) * ( 1 - p * 0.6 );
			}
			const src = audioCtx.createBufferSource();
			src.buffer = buf;
			const bp = audioCtx.createBiquadFilter();
			bp.type = 'bandpass';
			bp.Q.value = 0.8;
			bp.frequency.setValueAtTime( 1800, audioCtx.currentTime );
			bp.frequency.exponentialRampToValueAtTime( 5200, audioCtx.currentTime + dur );
			const g = audioCtx.createGain();
			g.gain.value = 0.22;
			src.connect( bp ).connect( g ).connect( audioCtx.destination );
			src.start();
		} catch ( e ) {}
	}

	const instances = new Set();

	let sbWidth = -1;
	/** Width of classic (non-overlay) scrollbars; 0 on touch devices / overlay scrollbars. */
	function scrollbarWidth() {
		if ( sbWidth < 0 ) {
			const d = document.createElement( 'div' );
			d.style.cssText = 'position:absolute;top:-9999px;width:100px;height:100px;overflow:scroll';
			document.body.appendChild( d );
			sbWidth = d.offsetWidth - d.clientWidth;
			d.remove();
		}
		return sbWidth;
	}
	let activeViewer = null;

	/* ------------------------------------------------------------------ *
	 * Viewer
	 * ------------------------------------------------------------------ */
	class Viewer {
		constructor( root, overrideConfig ) {
			this.root = root;
			let cfg = overrideConfig;
			if ( ! cfg ) {
				try {
					cfg = JSON.parse( root.getAttribute( 'data-afb-config' ) || '{}' );
				} catch ( e ) {
					cfg = {};
				}
			}
			this.cfg = cfg;
			this.s = Object.assign( {}, cfg.settings || {} );
			this.pageCount = cfg.pages || 0;
			this.aspect = cfg.width && cfg.height ? cfg.width / cfg.height : 0.7071;
			this.zoom = 1;
			this.fit = this.s.fit_mode || 'container';
			this.current = 0;
			this.pages = [];
			this.rendered = new Map(); // index -> {scale, task}
			this.textCache = new Map();
			this.queue = [];
			this.rendering = false;
			this.layout = null;
			this.sound = store.get( 'sound' ) !== null ? store.get( 'sound' ) === '1' : !! this.s.sound;
			this.destroyed = false;
			this.lastW = 0;
			this.lastH = 0;
			this.lastHeightSetAt = 0;
			this.maxPixels = pixelBudget();
			this.onKey = this.onKey.bind( this );
			root.__afb = this;
			instances.add( this );
			this.build();
			this.observe();
			this.load();
		}

		/* -------------------------- DOM -------------------------- */
		build() {
			const r = this.root;
			const s = this.s;
			r.classList.add( 'afb-ready' );
			r.setAttribute( 'aria-roledescription', 'flipbook' );
			this.boot = r.querySelector( '.afb-boot' ) || el( 'div', { class: 'afb-boot' } );
			if ( ! this.boot.parentNode ) {
				r.appendChild( this.boot );
			}
			this.progress = el( 'div', { class: 'afb-progress', role: 'progressbar', 'aria-label': t( 'loading' ), 'aria-valuemin': '0', 'aria-valuemax': '100' }, [ el( 'span' ) ] );
			this.boot.appendChild( this.progress );
			if ( this.cfg.bgImage ) {
				r.style.setProperty( '--afb-bg-image', 'url("' + encodeURI( this.cfg.bgImage ) + '")' );
			}

			// Header (logo + title).
			if ( this.cfg.logo || s.show_title ) {
				const logoImg = this.cfg.logo ? el( 'img', { src: this.cfg.logo, alt: '', class: 'afb-logo' } ) : null;
				let logo = logoImg;
				if ( logoImg && s.logo_url && safeUrl( s.logo_url ) ) {
					logo = el( 'a', { href: safeUrl( s.logo_url ), target: '_blank', rel: 'noopener noreferrer' }, [ logoImg ] );
				}
				this.header = el( 'div', { class: 'afb-header' }, [ logo, s.show_title ? el( 'div', { class: 'afb-title', text: this.cfg.title || '' } ) : null ] );
				r.appendChild( this.header );
			}

			// Stage.
			this.book = el( 'div', { class: 'afb-book' } );
			this.scroller = el( 'div', { class: 'afb-scroller' }, [ this.book ] );
			this.panLayer = el( 'div', { class: 'afb-pan', 'aria-hidden': 'true' } );
			this.arrowPrev = el( 'button', { type: 'button', class: 'afb-arrow afb-arrow-prev', 'aria-label': t( 'prev' ), html: icon( 'prev' ) } );
			this.arrowNext = el( 'button', { type: 'button', class: 'afb-arrow afb-arrow-next', 'aria-label': t( 'next' ), html: icon( 'next' ) } );
			this.stage = el( 'div', { class: 'afb-stage' }, [ this.scroller, this.panLayer, this.arrowPrev, this.arrowNext ] );
			r.appendChild( this.stage );

			this.buildToolbar();
			this.panel = el( 'div', { class: 'afb-panel', 'aria-hidden': 'true' } );
			this.toast = el( 'div', { class: 'afb-toast', role: 'status', 'aria-live': 'polite' } );
			this.live = el( 'div', { class: 'afb-sr', 'aria-live': 'polite' } );
			r.appendChild( this.panel );
			r.appendChild( this.toast );
			r.appendChild( this.live );

			this.arrowPrev.addEventListener( 'click', () => this.prev() );
			this.arrowNext.addEventListener( 'click', () => this.next() );
			r.addEventListener( 'keydown', this.onKey );
			r.addEventListener( 'pointerdown', () => ( activeViewer = this ) );
			r.addEventListener( 'focusin', () => ( activeViewer = this ) );
			this.setupPan();
			this.setupPinch();
		}

		btn( name, label, onClick, cls ) {
			const b = el( 'button', { type: 'button', class: 'afb-btn afb-btn-' + name + ( cls ? ' ' + cls : '' ), 'aria-label': label, title: label, 'data-name': name, html: icon( name ) } );
			b.addEventListener( 'click', ( e ) => {
				e.stopPropagation();
				onClick( b, e );
			} );
			return b;
		}

		buildToolbar() {
			const s = this.s;
			const items = [];
			const add = ( b, prio ) => {
				b.dataset.prio = String( prio );
				items.push( b );
				return b;
			};

			add( this.btn( 'first', t( 'first' ), () => this.goTo( 0 ) ), 3 );
			add( this.btn( 'prev', t( 'prev' ), () => this.prev() ), 0 );
			this.pageInput = el( 'input', { type: 'text', inputmode: 'numeric', class: 'afb-page-input', 'aria-label': t( 'goToPage' ), value: '1' } );
			this.pageTotal = el( 'span', { class: 'afb-page-total', text: '/ ' + ( this.pageCount || '–' ) } );
			const pager = el( 'div', { class: 'afb-pager', 'data-prio': '0' }, [ this.pageInput, this.pageTotal ] );
			items.push( pager );
			this.pageInput.addEventListener( 'focus', () => this.pageInput.select() );
			this.pageInput.addEventListener( 'keydown', ( e ) => {
				e.stopPropagation();
				if ( e.key === 'Enter' ) {
					const n = parseInt( this.pageInput.value, 10 );
					if ( n > 0 ) {
						this.goTo( n - 1 );
					}
					this.pageInput.blur();
				}
			} );
			this.pageInput.addEventListener( 'blur', () => this.updatePager() );
			add( this.btn( 'next', t( 'next' ), () => this.next() ), 0 );
			add( this.btn( 'last', t( 'last' ), () => this.goTo( this.pageCount - 1 ) ), 3 );

			if ( s.tb_slider ) {
				this.slider = el( 'input', { type: 'range', class: 'afb-slider', min: '1', max: String( Math.max( 1, this.pageCount ) ), value: '1', 'aria-label': t( 'goToPage' ), 'data-prio': '4' } );
				this.slider.addEventListener( 'input', () => this.previewSlider() );
				this.slider.addEventListener( 'change', () => this.goTo( parseInt( this.slider.value, 10 ) - 1 ) );
				this.sliderTip = el( 'div', { class: 'afb-slider-tip' } );
				items.push( this.slider );
			}
			items.push( el( 'span', { class: 'afb-sep', 'data-prio': '4' } ) );
			if ( s.tb_thumbnails ) {
				add( this.btn( 'thumbs', t( 'thumbnails' ), () => this.togglePanel( 'thumbs' ) ), 2 );
			}
			if ( s.tb_toc ) {
				add( this.btn( 'toc', t( 'toc' ), () => this.togglePanel( 'toc' ) ), 5 );
			}
			if ( s.tb_search ) {
				add( this.btn( 'search', t( 'search' ), () => this.togglePanel( 'search' ) ), 2 );
			}
			if ( s.tb_zoom ) {
				add( this.btn( 'zoomOut', t( 'zoomOut' ), () => this.zoomStep( -1 ) ), 3 );
				add( this.btn( 'zoomIn', t( 'zoomIn' ), () => this.zoomStep( 1 ) ), 1 );
				add( this.btn( 'fit', t( 'fit' ), ( b ) => this.fitMenu( b ) ), 5 );
			}
			if ( s.tb_sound ) {
				this.soundBtn = add( this.btn( this.sound ? 'sound' : 'mute', t( 'sound' ), () => this.toggleSound() ), 6 );
				this.soundBtn.setAttribute( 'aria-pressed', this.sound ? 'true' : 'false' );
			}
			if ( s.tb_share && this.cfg.share ) {
				add( this.btn( 'share', t( 'share' ), () => this.share() ), 5 );
			}
			if ( this.cfg.download ) {
				add( this.btn( 'download', t( 'download' ), () => this.downloadPdf() ), 4 );
			}
			if ( this.cfg.print ) {
				add( this.btn( 'print', t( 'print' ), () => this.printPdf() ), 6 );
			}
			if ( s.tb_fullscreen ) {
				this.fsBtn = add( this.btn( 'full', t( 'fullscreen' ), () => this.toggleFullscreen() ), 1 );
			}
			this.moreBtn = this.btn( 'more', t( 'more' ), ( b ) => this.toggleMore( b ) );
			this.moreBtn.dataset.prio = '0';
			this.moreBtn.setAttribute( 'aria-haspopup', 'true' );
			this.moreBtn.setAttribute( 'aria-expanded', 'false' );
			this.menu = el( 'div', { class: 'afb-menu', role: 'menu', hidden: true } );

			this.tbItems = items;
			this.toolbarInner = el( 'div', { class: 'afb-toolbar-inner' }, items.concat( [ this.moreBtn ] ) );
			this.toolbar = el( 'div', { class: 'afb-toolbar', role: 'toolbar', 'aria-label': t( 'viewer' ) }, [ this.toolbarInner, this.menu ] );
			if ( this.sliderTip ) {
				this.toolbar.appendChild( this.sliderTip );
			}
			this.root.appendChild( this.toolbar );
			this.toolbar.addEventListener( 'pointerdown', ( e ) => e.stopPropagation() );
		}

		/* Priority-based overflow: lowest-priority items move into "More". */
		fitToolbar() {
			const inner = this.toolbarInner;
			this.closeMenu();
			this.tbItems.forEach( ( it ) => it.classList.remove( 'afb-hidden' ) );
			this.moreBtn.classList.add( 'afb-hidden' );
			const avail = this.toolbar.clientWidth - 12;
			if ( inner.scrollWidth <= avail ) {
				return;
			}
			this.moreBtn.classList.remove( 'afb-hidden' );
			const order = this.tbItems
				.map( ( it, i ) => ( { it, i, p: parseInt( it.dataset.prio || '9', 10 ) } ) )
				.filter( ( x ) => x.p > 0 )
				.sort( ( a, b ) => b.p - a.p || b.i - a.i );
			for ( const x of order ) {
				if ( inner.scrollWidth <= avail ) {
					break;
				}
				x.it.classList.add( 'afb-hidden' );
			}
		}

		toggleMore( b ) {
			if ( ! this.menu.hidden ) {
				this.closeMenu();
				return;
			}
			this.menu.innerHTML = '';
			this.tbItems
				.filter( ( it ) => it.classList.contains( 'afb-hidden' ) && it.tagName === 'BUTTON' )
				.forEach( ( it ) => {
					const mi = el( 'button', { type: 'button', role: 'menuitem', class: 'afb-menu-item', html: it.innerHTML } );
					mi.appendChild( el( 'span', { text: it.getAttribute( 'aria-label' ) } ) );
					mi.addEventListener( 'click', ( e ) => {
						e.stopPropagation();
						this.closeMenu();
						it.click();
					} );
					this.menu.appendChild( mi );
				} );
			this.openMenu( b );
		}

		openMenu( anchor ) {
			this.menu.hidden = false;
			anchor.setAttribute( 'aria-expanded', 'true' );
			this.menuAnchor = anchor;
			const tb = this.toolbar.getBoundingClientRect();
			const a = anchor.getBoundingClientRect();
			this.menu.style.right = Math.max( 4, tb.right - a.right ) + 'px';
			const first = this.menu.querySelector( 'button' );
			if ( first ) {
				first.focus();
			}
			this.menuCloser = ( e ) => {
				if ( ! this.menu.contains( e.target ) && e.target !== anchor ) {
					this.closeMenu();
				}
			};
			setTimeout( () => document.addEventListener( 'pointerdown', this.menuCloser ), 0 );
		}

		closeMenu() {
			if ( ! this.menu || this.menu.hidden ) {
				return;
			}
			this.menu.hidden = true;
			if ( this.menuAnchor ) {
				this.menuAnchor.setAttribute( 'aria-expanded', 'false' );
			}
			document.removeEventListener( 'pointerdown', this.menuCloser );
		}

		fitMenu( b ) {
			if ( ! this.menu.hidden ) {
				this.closeMenu();
				return;
			}
			this.menu.innerHTML = '';
			[
				[ 'container', t( 'fitContainer' ) ],
				[ 'width', t( 'fitWidth' ) ],
				[ 'height', t( 'fitHeight' ) ],
				[ 'actual', t( 'actualSize' ) ],
			].forEach( ( [ k, label ] ) => {
				const mi = el( 'button', { type: 'button', role: 'menuitemradio', 'aria-checked': this.fit === k ? 'true' : 'false', class: 'afb-menu-item', text: label } );
				mi.addEventListener( 'click', ( e ) => {
					e.stopPropagation();
					this.closeMenu();
					this.setFit( k );
				} );
				this.menu.appendChild( mi );
			} );
			this.openMenu( b.classList.contains( 'afb-hidden' ) ? this.moreBtn : b );
		}

		/* -------------------------- Loading -------------------------- */
		async load() {
			try {
				const lib = await loadPdfjs();
				if ( this.destroyed ) {
					return;
				}
				this.lib = lib;
				const task = lib.getDocument( {
					url: this.cfg.pdf,
					cMapUrl: G.cMapUrl,
					cMapPacked: true,
					standardFontDataUrl: G.fontUrl,
					isEvalSupported: false,
					enableXfa: false,
					disableAutoFetch: true,
					rangeChunkSize: 262144,
					withCredentials: true,
				} );
				this.loadingTask = task;
				task.onProgress = ( p ) => {
					if ( p.total ) {
						const pct = Math.min( 100, Math.round( ( p.loaded / p.total ) * 100 ) );
						this.progress.firstChild.style.width = pct + '%';
						this.progress.setAttribute( 'aria-valuenow', String( pct ) );
					}
				};
				const pdf = await task.promise;
				if ( this.destroyed ) {
					pdf.destroy();
					return;
				}
				this.pdf = pdf;
				this.pageCount = pdf.numPages;
				const first = await pdf.getPage( 1 );
				const vp = first.getViewport( { scale: 1 } );
				this.pdfW = vp.width;
				this.aspect = vp.width / vp.height;
				this.pageTotal.textContent = '/ ' + this.pageCount;
				if ( this.slider ) {
					this.slider.max = String( this.pageCount );
				}
				this.initBook();
			} catch ( err ) {
				this.fail( err );
			}
		}

		fail( err ) {
			if ( this.destroyed ) {
				return;
			}
			const isPwd = err && err.name === 'PasswordException';
			this.root.classList.add( 'afb-failed' );
			this.boot.innerHTML = '';
			this.boot.appendChild( el( 'div', { class: 'afb-error', role: 'alert', text: isPwd ? t( 'password' ) : t( 'error' ) } ) );
			if ( global.console && err ) {
				global.console.warn( '[Advercio Flipbook]', err );
			}
		}

		initBook() {
			const s = this.s;
			const PF = global.St && global.St.PageFlip;
			if ( ! PF ) {
				this.fail( new Error( 'StPageFlip missing' ) );
				return;
			}
			const frag = document.createDocumentFragment();
			for ( let i = 0; i < this.pageCount; i++ ) {
				const page = el( 'div', { class: 'afb-page ' + ( i % 2 ? 'afb-page-even' : 'afb-page-odd' ), 'data-index': String( i ) } );
				const inner = el( 'div', { class: 'afb-page-inner' } );
				page.appendChild( inner );
				frag.appendChild( page );
				this.pages.push( { el: page, inner, canvas: null, links: null, thumb: null } );
			}
			this.book.appendChild( frag );

			this.computeLayout( true );
			const L = this.layout;
			let start = Math.min( Math.max( 0, ( s.start_page || 1 ) - 1 ), this.pageCount - 1 );
			const hash = /[#&]page=(\d+)/.exec( global.location.hash || '' );
			if ( hash && document.querySelectorAll( '.afb-viewer' ).length === 1 ) {
				start = Math.min( Math.max( 0, parseInt( hash[ 1 ], 10 ) - 1 ), this.pageCount - 1 );
			}
			this.pf = new PF( this.book, {
				width: Math.round( this.aspect * 1000 ),
				height: 1000,
				size: 'stretch',
				minWidth: L.double ? 1 : 1e7,
				maxWidth: 1e7,
				minHeight: 1,
				maxHeight: 1e7,
				autoSize: false,
				usePortrait: true,
				showCover: !! s.show_cover,
				drawShadow: !! s.page_shadows,
				maxShadowOpacity: typeof s.shadow_opacity === 'number' ? s.shadow_opacity : 0.5,
				flippingTime: s.flip_speed || 800,
				mobileScrollSupport: true,
				showPageCorners: !! s.page_corners,
				startPage: start,
				swipeDistance: 30,
				clickEventForward: true,
				useMouseEvents: true,
			} );
			this.pf.loadFromHTML( this.pages.map( ( p ) => p.el ) );
			this.book.style.minWidth = '0';
			this.book.style.minHeight = '0';
			this.current = start;
			this.pf.on( 'flip', ( e ) => this.onFlip( e.data ) );
			this.pf.on( 'changeState', ( e ) => {
				this.root.classList.toggle( 'afb-flipping', e.data !== 'read' );
				if ( e.data === 'flipping' && this.book.style.transform ) {
					this.book.style.transform = '';
				}
				if ( e.data === 'flipping' && this.sound ) {
					playFlipSound();
				}
			} );
			this.pf.on( 'changeOrientation', () => this.afterLayout() );
			this.applyLayout();
			this.afterLayout();
			this.root.classList.add( 'afb-loaded' );
			this.updatePager();
			this.schedule();
			this.track( 'view' );
			if ( this.boot ) {
				this.boot.classList.add( 'afb-boot-done' );
				setTimeout( () => this.boot && this.boot.remove(), 450 );
			}
		}

		/* -------------------------- Layout -------------------------- */
		observe() {
			this.onResize = () => this.requestLayout();
			// Window size changes can move the column, so re-stretch full-width
			// viewers; the ResizeObserver alone only re-lays out the book.
			this.onWinResize = () => {
				this.breakout();
				this.requestLayout();
			};
			if ( global.ResizeObserver ) {
				this.ro = new ResizeObserver( this.onResize );
				this.ro.observe( this.root );
				// The column a full-width viewer breaks out of can move or resize
				// without a window resize (sidebars, late CSS, page builders).
				if ( this.isFullWidth() && this.root.parentElement ) {
					this.parentRo = new ResizeObserver( this.onWinResize );
					this.parentRo.observe( this.root.parentElement );
				}
			}
			this.breakout();
			global.addEventListener( 'resize', this.onWinResize );
			global.addEventListener( 'orientationchange', this.onWinResize );
			if ( global.visualViewport ) {
				global.visualViewport.addEventListener( 'resize', this.onResize );
			}
			this.onFsChange = () => {
				const fs = this.isFullscreen();
				this.root.classList.toggle( 'afb-fullscreen', fs );
				if ( this.fsBtn ) {
					this.fsBtn.innerHTML = icon( fs ? 'exitFull' : 'full' );
					this.fsBtn.setAttribute( 'aria-label', fs ? t( 'exitFull' ) : t( 'fullscreen' ) );
				}
				this.breakout();
				this.requestLayout();
			};
			document.addEventListener( 'fullscreenchange', this.onFsChange );
			document.addEventListener( 'webkitfullscreenchange', this.onFsChange );
			document.addEventListener( 'keydown', this.onKey );
		}

		/** "Full screen width": edge to edge across the browser window. */
		isFullWidth() {
			return this.s.width_mode === 'full' && ! document.body.classList.contains( 'wp-admin' );
		}

		/**
		 * Stretch a full-width viewer out of its (post/page) column to the window
		 * edges. Measured from the parent's content box, so it does not depend on
		 * our own size (no resize loops); runs on window resize only.
		 */
		breakout() {
			const r = this.root;
			const full = this.isFullWidth() && ! this.isFullscreen();
			r.classList.toggle( 'afb-w-full', full );
			const props = [ 'width', 'max-width', 'margin-left', 'margin-right' ];
			if ( ! full ) {
				if ( r.style.getPropertyValue( 'width' ) ) {
					props.forEach( ( k ) => r.style.removeProperty( k ) );
				}
				return;
			}
			const parent = r.parentElement;
			if ( ! parent ) {
				return;
			}
			const pr = parent.getBoundingClientRect();
			if ( pr.width < 1 ) {
				return; // Hidden: retried on the next window resize / layout.
			}
			const cs = global.getComputedStyle( parent );
			// Document coordinates: correct even when the page is scrolled sideways.
			const left = pr.left + ( global.scrollX || 0 ) + ( parseFloat( cs.borderLeftWidth ) || 0 ) + ( parseFloat( cs.paddingLeft ) || 0 );
			const vw = document.documentElement.clientWidth; // Excludes the page scrollbar.
			// "important": themes centre post content with !important margins.
			const set = ( k, v ) => r.style.setProperty( k, v, 'important' );
			set( 'max-width', 'none' );
			set( 'width', vw + 'px' );
			set( 'margin-left', Math.round( -left ) + 'px' );
			set( 'margin-right', '0' );
		}

		/** Fit used for layout: full-width viewers fill the width with their pages. */
		effectiveFit() {
			if ( ! this.fitChosen && this.fit === 'container' && this.isFullWidth() ) {
				return 'width';
			}
			return this.fit;
		}

		requestLayout() {
			if ( this.layoutPending || this.destroyed ) {
				return;
			}
			this.layoutPending = true;
			raf( () => {
				this.layoutPending = false;
				if ( this.computeLayout( false ) ) {
					this.applyLayout();
					this.afterLayout();
				}
				this.fitToolbar();
			} );
		}

		/** Returns true when the layout changed. */
		computeLayout( force ) {
			const r = this.root;
			const width = r.clientWidth;
			if ( width < 10 ) {
				return false; // Hidden (tab, collapsed accordion): wait for a real size.
			}
			const now = Date.now();
			const auto = this.s.height_mode === 'auto' && ! this.isFullscreen();
			// Scrollbar feedback guard: a width bounce right after we changed our own
			// height is caused by the page scrollbar appearing/disappearing.
			if ( ! force && auto && this.lastW && width > this.lastW && width - this.lastW <= 24 && now - this.lastHeightSetAt < 600 ) {
				return false;
			}
			const cs = global.getComputedStyle( r );
			const padX = parseFloat( cs.getPropertyValue( '--afb-pad' ) ) || ( width < 520 ? 8 : 20 );
			const tbH = this.toolbar ? this.toolbar.offsetHeight + ( this.s.toolbar_style === 'floating' ? 16 : 0 ) : 0;
			const hdH = this.header ? this.header.offsetHeight : 0;
			const chrome = tbH + hdH + padX * 2;
			let availH;
			if ( auto ) {
				const vh = global.visualViewport ? global.visualViewport.height : global.innerHeight;
				const capPct = Math.min( 100, Math.max( 30, this.s.height_vh || 85 ) ) / 100;
				availH = Math.max( 200, vh * capPct - chrome );
			} else {
				availH = r.clientHeight - chrome;
			}
			const fit = this.effectiveFit();
			const growWithBook = auto && fit === 'width';
			const opts = {
				availW: width - padX * 2,
				availH,
				aspect: this.aspect,
				fit,
				fitChosen: !! this.fitChosen,
				zoom: this.zoom,
				layout: this.s.layout,
				pdfW: this.pdfW,
			};
			let L = Layout.compute( opts );
			if ( growWithBook ) {
				// Fit width with automatic height: the viewer grows to the book's
				// height and the page scrolls, instead of scrollbars inside the viewer.
				const base = this.zoom === 1 ? L : Layout.compute( Object.assign( {}, opts, { zoom: 1 } ) );
				L.rootH = Math.ceil( base.bookH + chrome );
				L.overflowY = this.zoom > 1 && L.bookH > base.bookH + 1;
			} else if ( L.overflowY && ! L.overflowX && this.zoom === 1 ) {
				// A vertical scrollbar will take width: fit within what remains so no
				// horizontal scrollbar appears as well.
				const sb = scrollbarWidth();
				if ( sb ) {
					L = Layout.compute( Object.assign( {}, opts, { availW: opts.availW - sb } ) );
				}
			}
			L.chrome = chrome;
			L.auto = auto;
			if ( ! growWithBook ) {
				// Auto height: as tall as the book (capped), extra content scrolls inside the stage.
				L.rootH = auto ? Math.ceil( Math.min( L.bookH, availH ) + chrome ) : 0;
			}
			const prev = this.layout;
			const same = prev && prev.double === L.double && Math.abs( prev.pageW - L.pageW ) < 1 && Math.abs( prev.pageH - L.pageH ) < 1 && prev.rootH === L.rootH;
			this.lastW = width;
			this.layout = L;
			return force || ! same;
		}

		applyLayout() {
			const L = this.layout;
			if ( ! L ) {
				return;
			}
			const r = this.root;
			if ( L.auto ) {
				const h = L.rootH + 'px';
				if ( r.style.height !== h ) {
					r.style.height = h;
					this.lastHeightSetAt = Date.now();
				}
			} else if ( this.s.height_mode === 'auto' ) {
				r.style.height = '';
			}
			r.classList.toggle( 'afb-double', L.double );
			r.classList.toggle( 'afb-single', ! L.double );
			r.classList.toggle( 'afb-zoomed', this.zoom > 1 || L.overflowX || L.overflowY );
			r.classList.toggle( 'afb-narrow', r.clientWidth < 560 );
			r.classList.toggle( 'afb-tiny', r.clientWidth < 380 );
			this.book.style.width = L.bookW + 'px';
			this.book.style.height = L.bookH + 'px';
			if ( this.pf ) {
				const st = this.pf.getSettings();
				st.minWidth = L.double ? 1 : 1e7;
				try {
					this.pf.update();
				} catch ( e ) {}
			}
		}

		afterLayout() {
			if ( ! this.pf ) {
				return;
			}
			this.updatePager();
			this.schedule();
		}

		setFit( mode ) {
			this.fit = mode;
			this.fitChosen = true; // Chosen by the visitor: no small-screen override.
			this.zoom = 1;
			this.computeLayout( true );
			this.applyLayout();
			this.afterLayout();
			this.centerScroll();
		}

		zoomStep( dir ) {
			const steps = Layout.ZOOM_STEPS;
			let i = steps.findIndex( ( z ) => z >= this.zoom - 0.001 );
			i = Math.min( steps.length - 1, Math.max( 0, ( i < 0 ? 0 : i ) + dir ) );
			this.setZoom( steps[ i ] );
		}

		setZoom( z, focus ) {
			z = Math.min( 4, Math.max( 1, z ) );
			if ( Math.abs( z - this.zoom ) < 0.01 ) {
				return;
			}
			const st = this.stage;
			const fx = focus ? focus.x : st.clientWidth / 2;
			const fy = focus ? focus.y : st.clientHeight / 2;
			const relX = ( st.scrollLeft + fx ) / Math.max( 1, st.scrollWidth );
			const relY = ( st.scrollTop + fy ) / Math.max( 1, st.scrollHeight );
			this.zoom = z;
			this.computeLayout( true );
			this.applyLayout();
			this.afterLayout();
			st.scrollLeft = relX * st.scrollWidth - fx;
			st.scrollTop = relY * st.scrollHeight - fy;
		}

		centerScroll() {
			const st = this.stage;
			st.scrollLeft = ( st.scrollWidth - st.clientWidth ) / 2;
			st.scrollTop = 0;
		}

		/* Drag-to-pan when zoomed; taps fall through to PDF links. */
		setupPan() {
			let down = null;
			const p = this.panLayer;
			p.addEventListener( 'pointerdown', ( e ) => {
				down = { x: e.clientX, y: e.clientY, sl: this.stage.scrollLeft, st: this.stage.scrollTop, moved: false };
				p.setPointerCapture( e.pointerId );
			} );
			p.addEventListener( 'pointermove', ( e ) => {
				if ( ! down ) {
					return;
				}
				const dx = e.clientX - down.x;
				const dy = e.clientY - down.y;
				if ( Math.abs( dx ) + Math.abs( dy ) > 4 ) {
					down.moved = true;
				}
				this.stage.scrollLeft = down.sl - dx;
				this.stage.scrollTop = down.st - dy;
			} );
			const end = ( e ) => {
				if ( down && ! down.moved ) {
					p.style.pointerEvents = 'none';
					const under = document.elementFromPoint( e.clientX, e.clientY );
					p.style.pointerEvents = '';
					const a = under && under.closest ? under.closest( 'a' ) : null;
					if ( a && this.book.contains( a ) ) {
						a.click();
					}
				}
				down = null;
			};
			p.addEventListener( 'pointerup', end );
			p.addEventListener( 'pointercancel', () => ( down = null ) );
			this.stage.addEventListener(
				'wheel',
				( e ) => {
					if ( e.ctrlKey && this.s.tb_zoom ) {
						e.preventDefault();
						const rect = this.stage.getBoundingClientRect();
						this.setZoom( this.zoom * ( e.deltaY < 0 ? 1.1 : 0.9 ), { x: e.clientX - rect.left, y: e.clientY - rect.top } );
					}
				},
				{ passive: false }
			);
		}

		/* Two-finger pinch zoom; captured before StPageFlip sees the touches. */
		setupPinch() {
			let start = null;
			const dist = ( ts ) => Math.hypot( ts[ 0 ].clientX - ts[ 1 ].clientX, ts[ 0 ].clientY - ts[ 1 ].clientY );
			this.stage.addEventListener(
				'touchstart',
				( e ) => {
					if ( e.touches.length === 2 && this.s.tb_zoom ) {
						e.stopPropagation();
						start = { d: dist( e.touches ), z: this.zoom };
					}
				},
				{ capture: true, passive: true }
			);
			this.stage.addEventListener(
				'touchmove',
				( e ) => {
					if ( start && e.touches.length === 2 ) {
						e.stopPropagation();
						e.preventDefault();
						const z = start.z * ( dist( e.touches ) / start.d );
						if ( Math.abs( z - this.zoom ) > 0.05 ) {
							this.setZoom( z );
						}
					}
				},
				{ capture: true, passive: false }
			);
			this.stage.addEventListener( 'touchend', () => ( start = null ), { capture: true, passive: true } );
		}

		/* -------------------------- Navigation -------------------------- */
		visibleIndexes() {
			const i = this.current;
			if ( ! this.layout || ! this.layout.double ) {
				return [ i ];
			}
			const sp = Layout.spreads( this.pageCount, !! this.s.show_cover ).find( ( x ) => x.indexOf( i ) >= 0 );
			return sp || [ i ];
		}

		onFlip( index ) {
			this.current = index;
			this.updatePager();
			this.schedule();
			this.track( 'page' );
			this.highlightThumb();
		}

		updatePager() {
			const vis = this.visibleIndexes().map( ( i ) => i + 1 );
			const label = vis.length > 1 ? vis[ 0 ] + '-' + vis[ vis.length - 1 ] : String( vis[ 0 ] || 1 );
			if ( document.activeElement !== this.pageInput ) {
				this.pageInput.value = label;
			}
			this.pageInput.style.width = Math.max( 2, label.length ) + 1 + 'ch';
			if ( this.slider ) {
				this.slider.value = String( vis[ 0 ] || 1 );
			}
			const atStart = this.current <= 0;
			const atEnd = vis[ vis.length - 1 ] >= this.pageCount;
			this.root.classList.toggle( 'afb-at-start', atStart );
			this.root.classList.toggle( 'afb-at-end', atEnd );
			this.live.textContent = fmt( t( 'pageOf' ), label, this.pageCount );
			this.centerSpread();
		}

		/**
		 * In two-page mode a cover (or back cover) shown alone sits on one half
		 * of the spread; slide the book so that page is centred instead of
		 * leaving an empty half. StPageFlip measures the pointer with
		 * getBoundingClientRect(), so the transform does not affect dragging.
		 */
		centerSpread() {
			const L = this.layout;
			let x = 0;
			if ( L && L.double && this.pf && this.zoom === 1 && ! L.overflowX ) {
				const vis = this.visibleIndexes();
				if ( vis.length === 1 ) {
					const first = Layout.spreads( this.pageCount, !! this.s.show_cover )[ 0 ];
					// The first single page is on the right half, any other on the left.
					x = first && first.length === 1 && first[ 0 ] === vis[ 0 ] ? -L.pageW / 2 : L.pageW / 2;
				}
			}
			const tf = x ? 'translateX(' + Math.round( x ) + 'px)' : '';
			if ( this.book.style.transform !== tf ) {
				this.book.style.transform = tf;
			}
		}

		previewSlider() {
			const n = parseInt( this.slider.value, 10 );
			const tip = this.sliderTip;
			tip.textContent = '';
			const src = this.thumbUrl( n - 1 );
			if ( src ) {
				tip.appendChild( el( 'img', { src, alt: '' } ) );
			}
			tip.appendChild( el( 'span', { text: String( n ) } ) );
			const r = this.slider.getBoundingClientRect();
			const tr = this.toolbar.getBoundingClientRect();
			const pct = ( n - 1 ) / Math.max( 1, this.pageCount - 1 );
			tip.style.left = r.left - tr.left + pct * r.width + 'px';
			tip.classList.add( 'afb-show' );
			clearTimeout( this.tipTimer );
			this.tipTimer = setTimeout( () => tip.classList.remove( 'afb-show' ), 900 );
		}

		prev() {
			if ( this.pf ) {
				this.pf.flipPrev();
			}
		}

		next() {
			if ( this.pf ) {
				this.pf.flipNext();
			}
		}

		goTo( index ) {
			if ( ! this.pf ) {
				return;
			}
			index = Math.min( this.pageCount - 1, Math.max( 0, index | 0 ) );
			if ( this.visibleIndexes().indexOf( index ) >= 0 ) {
				return;
			}
			const dist = Math.abs( index - this.current );
			if ( dist <= 2 ) {
				this.pf.flip( index );
			} else {
				this.pf.turnToPage( index );
				this.onFlip( this.pf.getCurrentPageIndex() );
			}
		}

		onKey( e ) {
			if ( e.type === 'keydown' && e.currentTarget === document && activeViewer !== this ) {
				return;
			}
			if ( e.currentTarget === document && this.root.contains( e.target ) ) {
				return; // Already handled by the root listener.
			}
			const tag = ( e.target && e.target.tagName ) || '';
			if ( /INPUT|TEXTAREA|SELECT/.test( tag ) || ( e.target && e.target.isContentEditable ) ) {
				if ( e.key === 'Escape' ) {
					this.closePanel();
				}
				return;
			}
			if ( e.ctrlKey || e.metaKey || e.altKey ) {
				return;
			}
			let handled = true;
			switch ( e.key ) {
				case 'ArrowLeft':
				case 'PageUp':
					this.prev();
					break;
				case 'ArrowRight':
				case 'PageDown':
					this.next();
					break;
				case ' ':
					if ( e.target === this.root ) {
						if ( e.shiftKey ) {
							this.prev();
						} else {
							this.next();
						}
					} else {
						handled = false;
					}
					break;
				case 'Home':
					this.goTo( 0 );
					break;
				case 'End':
					this.goTo( this.pageCount - 1 );
					break;
				case '+':
				case '=':
					this.zoomStep( 1 );
					break;
				case '-':
					this.zoomStep( -1 );
					break;
				case '0':
					this.setZoom( 1 );
					break;
				case 'f':
				case 'F':
					if ( this.s.tb_fullscreen ) {
						this.toggleFullscreen();
					}
					break;
				case 'Escape':
					if ( this.panelOpen ) {
						this.closePanel();
					} else if ( this.root.classList.contains( 'afb-pseudo-fs' ) ) {
						this.toggleFullscreen();
					} else {
						handled = false;
					}
					break;
				default:
					handled = false;
			}
			if ( handled ) {
				e.preventDefault();
			}
		}

		/* -------------------------- Rendering -------------------------- */
		schedule() {
			if ( ! this.pdf || ! this.layout ) {
				return;
			}
			const vis = this.visibleIndexes();
			const want = [];
			const pushIdx = ( i ) => {
				if ( i >= 0 && i < this.pageCount && want.indexOf( i ) < 0 ) {
					want.push( i );
				}
			};
			vis.forEach( pushIdx );
			const lo = Math.min.apply( null, vis );
			const hi = Math.max.apply( null, vis );
			[ hi + 1, lo - 1, hi + 2, lo - 2, hi + 3, lo - 3 ].forEach( pushIdx );
			this.queue = want;
			// Free memory far away from the reader.
			const keep = 6;
			this.rendered.forEach( ( info, i ) => {
				if ( i < lo - keep || i > hi + keep ) {
					this.release( i );
				}
			} );
			want.slice( 0, 8 ).forEach( ( i ) => this.showThumbPlaceholder( i ) );
			this.pump();
		}

		release( i ) {
			const info = this.rendered.get( i );
			if ( info && info.task ) {
				info.task.cancel();
			}
			const p = this.pages[ i ];
			if ( p && p.canvas ) {
				p.canvas.width = 0;
				p.canvas.height = 0;
				p.canvas.remove();
				p.canvas = null;
			}
			this.rendered.delete( i );
		}

		thumbUrl( i ) {
			const th = this.cfg.thumbs || {};
			if ( th.base && th.pages && th.pages.indexOf( i + 1 ) >= 0 ) {
				return th.base + '/p-' + String( i + 1 ).padStart( 5, '0' ) + '.' + ( th.ext || 'jpg' ) + '?v=' + ( th.ver || 1 );
			}
			if ( i === 0 && this.cfg.cover ) {
				return this.cfg.cover;
			}
			return '';
		}

		showThumbPlaceholder( i ) {
			const p = this.pages[ i ];
			if ( ! p || p.thumb || p.canvas ) {
				return;
			}
			const src = this.thumbUrl( i );
			if ( src ) {
				p.thumb = el( 'img', { class: 'afb-page-thumb', src, alt: '', decoding: 'async' } );
				p.inner.appendChild( p.thumb );
			}
		}

		async pump() {
			if ( this.rendering ) {
				return;
			}
			this.rendering = true;
			try {
				while ( this.queue.length && ! this.destroyed ) {
					const i = this.queue.shift();
					await this.renderPage( i );
				}
			} finally {
				this.rendering = false;
			}
		}

		async renderPage( i ) {
			const L = this.layout;
			const p = this.pages[ i ];
			if ( ! p || ! L ) {
				return;
			}
			const cssW = L.pageW;
			const cssH = L.pageH;
			// Pages on screen while zoomed get a larger budget so zoomed text stays
			// sharp; pages off screen keep the normal budget to save memory.
			const onScreen = this.zoom > 1 && this.visibleIndexes().indexOf( i ) >= 0;
			const budget = onScreen ? Math.min( this.maxPixels * this.zoom * this.zoom, this.maxPixels * 2, 16e6 ) : this.maxPixels;
			let ratio = Layout.renderScale( cssW, cssH, global.devicePixelRatio || 1, budget );
			// Browsers limit a canvas side to about 8k pixels.
			ratio = Math.min( ratio, 8000 / Math.max( cssW, cssH ) );
			const prev = this.rendered.get( i );
			// Re-render only when the needed resolution grew by more than 10 %.
			if ( prev && prev.width >= cssW * ratio * 0.9 ) {
				return;
			}
			let page;
			try {
				page = await this.pdf.getPage( i + 1 );
				const base = page.getViewport( { scale: 1 } );
				// Fit page (may differ from the first page's size) inside the page box.
				const fitScale = Math.min( cssW / base.width, cssH / base.height );
				const vp = page.getViewport( { scale: fitScale * ratio } );
				const canvas = document.createElement( 'canvas' );
				canvas.className = 'afb-canvas';
				canvas.width = Math.floor( vp.width );
				canvas.height = Math.floor( vp.height );
				canvas.style.width = ( ( base.width * fitScale ) / cssW ) * 100 + '%';
				canvas.style.height = ( ( base.height * fitScale ) / cssH ) * 100 + '%';
				const ctx = canvas.getContext( '2d', { alpha: false } );
				ctx.fillStyle = '#fff';
				ctx.fillRect( 0, 0, canvas.width, canvas.height );
				const task = page.render( { canvasContext: ctx, viewport: vp, annotationMode: this.lib.AnnotationMode.ENABLE } );
				this.rendered.set( i, { width: 0, task } );
				await task.promise;
				if ( this.destroyed ) {
					return;
				}
				if ( p.canvas ) {
					p.canvas.width = 0;
					p.canvas.remove();
				}
				p.canvas = canvas;
				p.inner.insertBefore( canvas, p.inner.firstChild );
				if ( p.thumb ) {
					p.thumb.remove();
					p.thumb = null;
				}
				this.rendered.set( i, { width: canvas.width, task: null } );
				if ( ! p.links ) {
					await this.addLinks( page, i, base, fitScale, cssW, cssH );
				}
			} catch ( err ) {
				this.rendered.delete( i );
				if ( ! err || err.name !== 'RenderingCancelledException' ) {
					if ( global.console ) {
						global.console.warn( '[Advercio Flipbook] page ' + ( i + 1 ), err );
					}
				}
			} finally {
				if ( page ) {
					page.cleanup();
				}
			}
		}

		/* Link annotations as percentage-positioned anchors (resize-proof). */
		async addLinks( page, i, base, fitScale, cssW, cssH ) {
			const p = this.pages[ i ];
			const annots = await page.getAnnotations( { intent: 'display' } );
			const layer = el( 'div', { class: 'afb-links' } );
			const offX = ( 1 - ( base.width * fitScale ) / cssW ) / 2;
			const offY = ( 1 - ( base.height * fitScale ) / cssH ) / 2;
			const sw = ( base.width * fitScale ) / cssW;
			const sh = ( base.height * fitScale ) / cssH;
			annots.forEach( ( a ) => {
				if ( a.subtype !== 'Link' || ! a.rect ) {
					return;
				}
				const r = base.convertToViewportRectangle( a.rect );
				const x1 = Math.min( r[ 0 ], r[ 2 ] ) / base.width;
				const y1 = Math.min( r[ 1 ], r[ 3 ] ) / base.height;
				const x2 = Math.max( r[ 0 ], r[ 2 ] ) / base.width;
				const y2 = Math.max( r[ 1 ], r[ 3 ] ) / base.height;
				const style = 'left:' + ( offX + x1 * sw ) * 100 + '%;top:' + ( offY + y1 * sh ) * 100 + '%;width:' + ( x2 - x1 ) * sw * 100 + '%;height:' + ( y2 - y1 ) * sh * 100 + '%';
				let link = null;
				if ( a.url || a.unsafeUrl ) {
					const href = safeUrl( a.url || a.unsafeUrl );
					if ( href ) {
						link = el( 'a', { href, target: '_blank', rel: 'noopener noreferrer nofollow', class: 'afb-link', style, title: href } );
					}
				} else if ( a.dest ) {
					link = el( 'a', { href: '#', class: 'afb-link afb-link-internal', style } );
					link.addEventListener( 'click', ( ev ) => {
						ev.preventDefault();
						this.goToDest( a.dest );
					} );
				}
				if ( link ) {
					layer.appendChild( link );
				}
			} );
			if ( layer.childNodes.length ) {
				p.inner.appendChild( layer );
			}
			p.links = layer;
		}

		async goToDest( dest ) {
			try {
				const explicit = typeof dest === 'string' ? await this.pdf.getDestination( dest ) : dest;
				if ( ! explicit ) {
					return;
				}
				const ref = explicit[ 0 ];
				const idx = typeof ref === 'object' && ref !== null ? await this.pdf.getPageIndex( ref ) : ref;
				if ( typeof idx === 'number' ) {
					this.goTo( idx );
				}
			} catch ( e ) {}
		}

		/* -------------------------- Panels -------------------------- */
		togglePanel( name ) {
			if ( this.panelOpen === name ) {
				this.closePanel();
				return;
			}
			this.closeMenu();
			this.panelOpen = name;
			const titles = { thumbs: t( 'thumbnails' ), toc: t( 'toc' ), search: t( 'search' ) };
			const close = el( 'button', { type: 'button', class: 'afb-btn afb-panel-close', 'aria-label': t( 'close' ), html: icon( 'close' ) } );
			close.addEventListener( 'click', () => this.closePanel() );
			const body = el( 'div', { class: 'afb-panel-body' } );
			this.panel.innerHTML = '';
			this.panel.appendChild( el( 'div', { class: 'afb-panel-head' }, [ el( 'strong', { text: titles[ name ] } ), close ] ) );
			this.panel.appendChild( body );
			this.panel.setAttribute( 'aria-hidden', 'false' );
			this.panel.setAttribute( 'aria-label', titles[ name ] );
			this.root.classList.add( 'afb-panel-open' );
			this.tbItems.forEach( ( b ) => b.dataset && b.dataset.name && b.setAttribute( 'aria-pressed', b.dataset.name === name ? 'true' : 'false' ) );
			if ( name === 'thumbs' ) {
				this.buildThumbs( body );
			} else if ( name === 'toc' ) {
				this.buildToc( body );
			} else {
				this.buildSearch( body );
			}
		}

		closePanel() {
			if ( ! this.panelOpen ) {
				return;
			}
			this.panelOpen = null;
			if ( this.thumbIO ) {
				this.thumbIO.disconnect();
				this.thumbIO = null;
			}
			this.searchAbort = true;
			this.root.classList.remove( 'afb-panel-open' );
			this.panel.setAttribute( 'aria-hidden', 'true' );
			this.tbItems.forEach( ( b ) => b.removeAttribute && b.dataset && b.dataset.name && b.setAttribute( 'aria-pressed', 'false' ) );
			this.root.focus( { preventScroll: true } );
		}

		buildThumbs( body ) {
			const grid = el( 'div', { class: 'afb-thumbs' } );
			body.appendChild( grid );
			const queue = [];
			let busy = false;
			const work = async () => {
				if ( busy ) {
					return;
				}
				busy = true;
				while ( queue.length && this.panelOpen === 'thumbs' ) {
					const { i, holder } = queue.shift();
					try {
						const page = await this.pdf.getPage( i + 1 );
						const vp1 = page.getViewport( { scale: 1 } );
						const vp = page.getViewport( { scale: 220 / vp1.width } );
						const c = document.createElement( 'canvas' );
						c.width = Math.floor( vp.width );
						c.height = Math.floor( vp.height );
						await page.render( { canvasContext: c.getContext( '2d' ), viewport: vp } ).promise;
						page.cleanup();
						holder.textContent = '';
						holder.appendChild( c );
					} catch ( e ) {}
				}
				busy = false;
			};
			this.thumbIO = global.IntersectionObserver
				? new IntersectionObserver(
						( entries ) => {
							entries.forEach( ( en ) => {
								if ( en.isIntersecting ) {
									const holder = en.target.querySelector( '.afb-thumb-img' );
									const i = parseInt( en.target.dataset.index, 10 );
									this.thumbIO.unobserve( en.target );
									const src = this.thumbUrl( i );
									if ( src ) {
										holder.appendChild( el( 'img', { src, alt: '', loading: 'lazy', decoding: 'async' } ) );
									} else {
										queue.push( { i, holder } );
										work();
									}
								}
							} );
						},
						{ root: body, rootMargin: '200px' }
				  )
				: null;
			for ( let i = 0; i < this.pageCount; i++ ) {
				const b = el( 'button', { type: 'button', class: 'afb-thumb', 'data-index': String( i ), 'aria-label': t( 'page' ) + ' ' + ( i + 1 ) }, [
					el( 'span', { class: 'afb-thumb-img', style: 'aspect-ratio:' + this.aspect } ),
					el( 'span', { class: 'afb-thumb-num', text: String( i + 1 ) } ),
				] );
				b.addEventListener( 'click', () => {
					this.goTo( i );
					if ( this.root.classList.contains( 'afb-narrow' ) ) {
						this.closePanel();
					}
				} );
				grid.appendChild( b );
				if ( this.thumbIO ) {
					this.thumbIO.observe( b );
				}
			}
			this.highlightThumb( true );
		}

		highlightThumb( scroll ) {
			if ( this.panelOpen !== 'thumbs' ) {
				return;
			}
			const vis = this.visibleIndexes();
			this.panel.querySelectorAll( '.afb-thumb' ).forEach( ( b ) => {
				const on = vis.indexOf( parseInt( b.dataset.index, 10 ) ) >= 0;
				b.classList.toggle( 'afb-active', on );
				if ( on ) {
					b.setAttribute( 'aria-current', 'page' );
				} else {
					b.removeAttribute( 'aria-current' );
				}
			} );
			const act = this.panel.querySelector( '.afb-thumb.afb-active' );
			if ( act && scroll !== false ) {
				act.scrollIntoView( { block: 'nearest' } );
			}
		}

		async buildToc( body ) {
			body.appendChild( el( 'div', { class: 'afb-muted', text: t( 'loading' ) } ) );
			let outline = null;
			try {
				outline = await this.pdf.getOutline();
			} catch ( e ) {}
			body.textContent = '';
			if ( ! outline || ! outline.length ) {
				body.appendChild( el( 'div', { class: 'afb-muted', text: t( 'noToc' ) } ) );
				return;
			}
			const mk = ( items, depth ) => {
				const ul = el( 'ul', { class: 'afb-toc afb-toc-d' + depth } );
				items.forEach( ( it ) => {
					const b = el( 'button', { type: 'button', class: 'afb-toc-item', text: it.title || '–' } );
					b.addEventListener( 'click', () => {
						if ( it.dest ) {
							this.goToDest( it.dest );
						} else if ( it.url && safeUrl( it.url ) ) {
							global.open( safeUrl( it.url ), '_blank', 'noopener' );
						}
						if ( this.root.classList.contains( 'afb-narrow' ) ) {
							this.closePanel();
						}
					} );
					const li = el( 'li', null, [ b ] );
					if ( it.items && it.items.length && depth < 6 ) {
						li.appendChild( mk( it.items, depth + 1 ) );
					}
					ul.appendChild( li );
				} );
				return ul;
			};
			body.appendChild( mk( outline, 0 ) );
		}

		buildSearch( body ) {
			const input = el( 'input', { type: 'search', class: 'afb-search-input', placeholder: t( 'searchPh' ), 'aria-label': t( 'search' ) } );
			const status = el( 'div', { class: 'afb-muted afb-search-status', 'aria-live': 'polite' } );
			const list = el( 'ol', { class: 'afb-results' } );
			const form = el( 'form', { class: 'afb-search-form', role: 'search' }, [ input ] );
			body.appendChild( form );
			body.appendChild( status );
			body.appendChild( list );
			form.addEventListener( 'submit', ( e ) => {
				e.preventDefault();
				this.runSearch( input.value, status, list );
			} );
			input.addEventListener( 'keydown', ( e ) => e.stopPropagation() );
			setTimeout( () => input.focus(), 50 );
		}

		async pageText( i ) {
			if ( this.textCache.has( i ) ) {
				return this.textCache.get( i );
			}
			const page = await this.pdf.getPage( i + 1 );
			const tc = await page.getTextContent();
			const text = tc.items
				.map( ( it ) => ( it.str || '' ) + ( it.hasEOL ? ' ' : '' ) )
				.join( '' )
				.replace( /\s+/g, ' ' );
			page.cleanup();
			if ( this.textCache.size > 400 ) {
				this.textCache.delete( this.textCache.keys().next().value );
			}
			this.textCache.set( i, text );
			return text;
		}

		async runSearch( q, status, list ) {
			q = ( q || '' ).trim();
			list.textContent = '';
			if ( q.length < 2 ) {
				return;
			}
			this.track( 'search' );
			this.searchAbort = false;
			const token = ( this.searchToken = ( this.searchToken || 0 ) + 1 );
			const needle = q.toLocaleLowerCase();
			let found = 0;
			for ( let i = 0; i < this.pageCount; i++ ) {
				if ( this.searchAbort || token !== this.searchToken ) {
					return;
				}
				status.textContent = fmt( t( 'searching' ), i + 1, this.pageCount );
				let text = '';
				try {
					text = await this.pageText( i );
				} catch ( e ) {
					continue;
				}
				const hay = text.toLocaleLowerCase();
				let pos = hay.indexOf( needle );
				let perPage = 0;
				while ( pos >= 0 && perPage < 3 ) {
					found++;
					perPage++;
					const startAt = Math.max( 0, pos - 40 );
					const snippet = el( 'span', { class: 'afb-snippet' }, [
						document.createTextNode( ( startAt > 0 ? '…' : '' ) + text.slice( startAt, pos ) ),
						el( 'mark', { text: text.slice( pos, pos + q.length ) } ),
						document.createTextNode( text.slice( pos + q.length, pos + q.length + 60 ) + '…' ),
					] );
					const b = el( 'button', { type: 'button', class: 'afb-result' }, [ el( 'span', { class: 'afb-result-page', text: t( 'page' ) + ' ' + ( i + 1 ) } ), snippet ] );
					b.addEventListener( 'click', () => {
						this.goTo( i );
						if ( this.root.classList.contains( 'afb-narrow' ) ) {
							this.closePanel();
						}
					} );
					list.appendChild( el( 'li', null, [ b ] ) );
					pos = hay.indexOf( needle, pos + needle.length );
				}
				if ( i % 8 === 7 ) {
					await new Promise( ( res ) => setTimeout( res, 0 ) );
				}
			}
			status.textContent = found ? fmt( t( 'results' ), found ) : t( 'noResults' );
		}

		/* -------------------------- Actions -------------------------- */
		isFullscreen() {
			const fe = document.fullscreenElement || document.webkitFullscreenElement;
			return fe === this.root || this.root.classList.contains( 'afb-pseudo-fs' );
		}

		toggleFullscreen() {
			const r = this.root;
			const fe = document.fullscreenElement || document.webkitFullscreenElement;
			if ( fe === r ) {
				( document.exitFullscreen || document.webkitExitFullscreen ).call( document );
				return;
			}
			if ( r.classList.contains( 'afb-pseudo-fs' ) ) {
				r.classList.remove( 'afb-pseudo-fs' );
				document.documentElement.classList.remove( 'afb-noscroll' );
				this.onFsChange();
				return;
			}
			const req = r.requestFullscreen || r.webkitRequestFullscreen;
			const pseudo = () => {
				r.classList.add( 'afb-pseudo-fs' );
				document.documentElement.classList.add( 'afb-noscroll' );
				this.onFsChange();
			};
			if ( req ) {
				try {
					const res = req.call( r );
					if ( res && res.catch ) {
						res.catch( pseudo );
					}
				} catch ( e ) {
					pseudo();
				}
			} else {
				pseudo(); // e.g. iPhone Safari has no element fullscreen.
			}
			this.track( 'fullscreen' );
		}

		toggleSound() {
			this.sound = ! this.sound;
			store.set( 'sound', this.sound ? '1' : '0' );
			this.soundBtn.innerHTML = icon( this.sound ? 'sound' : 'mute' );
			this.soundBtn.setAttribute( 'aria-pressed', this.sound ? 'true' : 'false' );
			if ( this.sound ) {
				playFlipSound();
			}
		}

		async share() {
			const url = this.cfg.share + ( this.current > 0 ? '#page=' + ( this.current + 1 ) : '' );
			this.track( 'share' );
			if ( navigator.share ) {
				try {
					await navigator.share( { title: this.cfg.title, url } );
					return;
				} catch ( e ) {
					if ( e && e.name === 'AbortError' ) {
						return;
					}
				}
			}
			try {
				await navigator.clipboard.writeText( url );
				this.notify( t( 'copied' ) );
			} catch ( e ) {
				global.prompt( t( 'share' ), url );
			}
		}

		downloadPdf() {
			const a = el( 'a', { href: this.cfg.download, download: '', rel: 'noopener' } );
			document.body.appendChild( a );
			a.click();
			a.remove();
		}

		printPdf() {
			this.track( 'print' );
			const old = document.getElementById( 'afb-print-frame' );
			if ( old ) {
				old.remove();
			}
			const frame = el( 'iframe', { id: 'afb-print-frame', title: 'print', style: 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0', src: this.cfg.pdf } );
			let done = false;
			const fallback = () => {
				if ( ! done ) {
					done = true;
					global.open( this.cfg.pdf, '_blank', 'noopener' );
				}
			};
			frame.addEventListener( 'load', () => {
				setTimeout( () => {
					try {
						frame.contentWindow.focus();
						frame.contentWindow.print();
						done = true;
					} catch ( e ) {
						fallback();
					}
				}, 400 );
			} );
			setTimeout( fallback, 8000 );
			document.body.appendChild( frame );
		}

		notify( msg ) {
			this.toast.textContent = msg;
			this.toast.classList.add( 'afb-show' );
			clearTimeout( this.toastTimer );
			this.toastTimer = setTimeout( () => this.toast.classList.remove( 'afb-show' ), 2200 );
		}

		track( event ) {
			if ( ! this.cfg.track ) {
				return;
			}
			const url = this.cfg.track + ( this.cfg.track.indexOf( '?' ) >= 0 ? '&' : '?' ) + 'event=' + encodeURIComponent( event );
			try {
				if ( navigator.sendBeacon && navigator.sendBeacon( url ) ) {
					return;
				}
			} catch ( e ) {}
			try {
				fetch( url, { method: 'POST', credentials: 'omit', keepalive: true } );
			} catch ( e ) {}
		}

		/* -------------------------- Live config (editor) -------------------------- */
		update( settings ) {
			const needsRebuild = [ 'show_cover', 'page_shadows', 'shadow_opacity', 'flip_speed', 'page_corners', 'toolbar_position', 'toolbar_style', 'show_title', 'logo' ].some(
				( k ) => k in settings && settings[ k ] !== this.s[ k ]
			);
			Object.assign( this.s, settings );
			if ( 'fit_mode' in settings ) {
				this.fit = settings.fit_mode;
			}
			return needsRebuild;
		}

		destroy() {
			this.destroyed = true;
			instances.delete( this );
			if ( activeViewer === this ) {
				activeViewer = null;
			}
			if ( this.ro ) {
				this.ro.disconnect();
			}
			if ( this.parentRo ) {
				this.parentRo.disconnect();
			}
			global.removeEventListener( 'resize', this.onWinResize );
			global.removeEventListener( 'orientationchange', this.onWinResize );
			if ( global.visualViewport ) {
				global.visualViewport.removeEventListener( 'resize', this.onResize );
			}
			document.removeEventListener( 'fullscreenchange', this.onFsChange );
			document.removeEventListener( 'webkitfullscreenchange', this.onFsChange );
			document.removeEventListener( 'keydown', this.onKey );
			this.closeMenu();
			this.rendered.forEach( ( v, i ) => this.release( i ) );
			try {
				if ( this.pf ) {
					this.pf.destroy();
				}
			} catch ( e ) {}
			if ( this.loadingTask ) {
				this.loadingTask.destroy();
			}
			this.root.__afb = null;
		}
	}

	/* ------------------------------------------------------------------ *
	 * Boot: lazy-init viewers when they approach the viewport.
	 * ------------------------------------------------------------------ */
	const io = global.IntersectionObserver
		? new IntersectionObserver(
				( entries ) => {
					entries.forEach( ( e ) => {
						if ( e.isIntersecting ) {
							io.unobserve( e.target );
							start( e.target );
						}
					} );
				},
				{ rootMargin: '400px 0px' }
		  )
		: null;

	function start( root ) {
		if ( root.__afb || ! root.isConnected ) {
			return root.__afb;
		}
		return new Viewer( root );
	}

	function scan( ctx ) {
		( ctx || document ).querySelectorAll( '.afb-viewer[data-afb-config]' ).forEach( ( root ) => {
			if ( root.__afb || root.__afbQueued ) {
				return;
			}
			root.__afbQueued = true;
			if ( io ) {
				io.observe( root );
			} else {
				start( root );
			}
		} );
	}

	const api = {
		Layout,
		Viewer,
		scan,
		start,
		instances,
		loadPdfjs,
		create( root, config ) {
			if ( root.__afb ) {
				root.__afb.destroy();
			}
			return new Viewer( root, config );
		},
	};
	global.AdvercioFlipbook = api;

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', () => scan() );
	} else {
		scan();
	}
	// Viewers injected or removed later (page builders, AJAX content). Page
	// builders such as Elementor re-render a widget on every setting change, so
	// viewers whose element left the document are destroyed (frees the PDF
	// document, worker and canvases). The delay tolerates drag-and-drop moves.
	let gcTimer = 0;
	const gc = () => {
		gcTimer = 0;
		instances.forEach( ( v ) => {
			if ( ! v.root.isConnected ) {
				v.destroy();
			}
		} );
	};
	const hasViewer = ( n ) => n.nodeType === 1 && ( n.matches( '.afb-viewer' ) || !! n.querySelector( '.afb-viewer' ) );
	if ( global.MutationObserver ) {
		let pending = false;
		new MutationObserver( ( muts ) => {
			let added = false;
			let removed = false;
			for ( const m of muts ) {
				for ( const n of m.addedNodes ) {
					added = added || hasViewer( n );
				}
				for ( const n of m.removedNodes ) {
					removed = removed || hasViewer( n );
				}
			}
			if ( added && ! pending ) {
				pending = true;
				raf( () => {
					pending = false;
					scan();
				} );
			}
			if ( removed && instances.size && ! gcTimer ) {
				gcTimer = setTimeout( gc, 1500 );
			}
		} ).observe( document.documentElement, { childList: true, subtree: true } );
	}

	// Elementor: start immediately when a widget is rendered (editor preview,
	// popups, AJAX-loaded templates).
	const hookElementor = () => {
		const ef = global.elementorFrontend;
		if ( ef && ef.hooks && ! hookElementor.done ) {
			hookElementor.done = true;
			ef.hooks.addAction( 'frontend/element_ready/advercio_flipbook.default', ( $scope ) => {
				const el = $scope && $scope[ 0 ] ? $scope[ 0 ] : null;
				if ( el ) {
					scan( el );
				}
			} );
		}
	};
	hookElementor();
	if ( global.jQuery ) {
		global.jQuery( global ).on( 'elementor/frontend/init', hookElementor );
	}
} )( typeof window !== 'undefined' ? window : globalThis );
