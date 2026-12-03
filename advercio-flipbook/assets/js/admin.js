/*!
 * Advercio Flipbook – admin app (vanilla JS, no build step).
 */
( function ( global ) {
	'use strict';

	const A = global.AdvercioFlipbookAdmin || {};
	const FB = global.AdvercioFlipbook || {};
	const i18n = global.wp && global.wp.i18n ? global.wp.i18n : { __: ( s ) => s, sprintf: ( s, ...a ) => s.replace( /%[sd]/g, () => a.shift() ) };
	const __ = ( s ) => i18n.__( s, 'advercio-flipbook' );
	const sprintf = i18n.sprintf;
	const main = document.getElementById( 'afb-main' );
	if ( ! main ) {
		return;
	}

	/* ------------------------------ helpers ------------------------------ */
	const h = ( tag, attrs, ...children ) => {
		const n = document.createElement( tag );
		for ( const k in attrs || {} ) {
			const v = attrs[ k ];
			if ( v === null || v === undefined || v === false ) {
				continue;
			}
			if ( k === 'class' ) {
				n.className = v;
			} else if ( k.startsWith( 'on' ) && typeof v === 'function' ) {
				n.addEventListener( k.slice( 2 ).toLowerCase(), v );
			} else if ( k === 'html' ) {
				n.innerHTML = v; // Static, trusted markup only (icons).
			} else if ( k === 'style' && typeof v === 'object' ) {
				Object.assign( n.style, v );
			} else {
				n.setAttribute( k, v === true ? '' : v );
			}
		}
		children.flat( 3 ).forEach( ( c ) => {
			if ( c === null || c === undefined || c === false ) {
				return;
			}
			n.appendChild( typeof c === 'string' || typeof c === 'number' ? document.createTextNode( String( c ) ) : c );
		} );
		return n;
	};
	const ICON = {
		upload: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12',
		book: 'M2 4h7a3 3 0 0 1 3 3v13a2 2 0 0 0-2-2H2zM22 4h-7a3 3 0 0 0-3 3v13a2 2 0 0 1 2-2h8z',
		eye: 'M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
		pages: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6',
		download: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3',
		edit: 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z',
		copy: 'M20 9h-9a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h9a2 2 0 0 0 2-2v-9a2 2 0 0 0-2-2zM5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1',
		trash: 'M3 6h18M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2',
		link: 'M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7',
		refresh: 'M23 4v6h-6M1 20v-6h6M3.5 9a9 9 0 0 1 14.8-3.4L23 10M1 14l4.7 4.4A9 9 0 0 0 20.5 15',
		replace: 'M17 1l4 4-4 4M3 11V9a4 4 0 0 1 4-4h14M7 23l-4-4 4-4M21 13v2a4 4 0 0 1-4 4H3',
		search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-4.3-4.3',
		desktop: 'M2 4h20v13H2zM8 21h8M12 17v4',
		tablet: 'M6 2h12a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM12 18h.01',
		mobile: 'M8 2h8a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM12 18h.01',
		rotate: 'M1 4v6h6M3.5 15a9 9 0 1 0 2.1-9.4L1 10',
		check: 'M20 6L9 17l-5-5',
		plus: 'M12 5v14M5 12h14',
		external: 'M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14L21 3',
		alert: 'M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',
	};
	const icon = ( name, size ) =>
		h( 'span', {
			class: 'afb-i',
			'aria-hidden': 'true',
			html:
				'<svg viewBox="0 0 24 24" width="' + ( size || 18 ) + '" height="' + ( size || 18 ) + '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="' + ICON[ name ] + '"/></svg>',
		} );
	const url = ( page, args ) => {
		const u = new URL( A.adminUrl, global.location.href );
		u.searchParams.set( 'page', page );
		Object.entries( args || {} ).forEach( ( [ k, v ] ) => u.searchParams.set( k, v ) );
		return u.toString();
	};
	const fmtNum = ( n ) => new Intl.NumberFormat().format( n || 0 );
	const fmtSize = ( b ) => ( b > 1048576 ? ( b / 1048576 ).toFixed( 1 ) + ' MB' : Math.max( 1, Math.round( ( b || 0 ) / 1024 ) ) + ' KB' );
	const fmtDate = ( iso ) => {
		try {
			return new Date( iso ).toLocaleDateString( undefined, { year: 'numeric', month: 'short', day: 'numeric' } );
		} catch ( e ) {
			return '';
		}
	};

	async function api( path, opts ) {
		opts = opts || {};
		const headers = Object.assign( { 'X-WP-Nonce': A.nonce }, opts.headers || {} );
		let body = opts.body;
		if ( body && ! ( body instanceof FormData ) && ! ( body instanceof Blob ) && typeof body === 'object' ) {
			body = JSON.stringify( body );
			headers[ 'Content-Type' ] = 'application/json';
		}
		// Works with pretty permalinks (/wp-json/…) and plain ones (?rest_route=…).
		const full = A.restUrl.indexOf( '?' ) >= 0 ? A.restUrl + path.replace( '?', '&' ) : A.restUrl + path;
		const res = await fetch( full, { method: opts.method || 'GET', headers, body, credentials: 'same-origin' } );
		let data = null;
		try {
			data = await res.json();
		} catch ( e ) {}
		if ( ! res.ok ) {
			const err = new Error( ( data && data.message ) || res.statusText || 'Request failed' );
			err.status = res.status;
			err.data = data;
			throw err;
		}
		if ( opts.withHeaders ) {
			return { data, headers: res.headers };
		}
		return data;
	}

	/* Toasts */
	const toasts = h( 'div', { class: 'afb-toasts', role: 'status', 'aria-live': 'polite' } );
	document.body.appendChild( toasts );
	function toast( msg, type ) {
		const tnode = h( 'div', { class: 'afb-toast-item is-' + ( type || 'ok' ) }, icon( type === 'error' ? 'alert' : 'check' ), h( 'span', null, msg ) );
		toasts.appendChild( tnode );
		setTimeout( () => tnode.classList.add( 'is-out' ), 3200 );
		setTimeout( () => tnode.remove(), 3600 );
	}
	async function copy( text ) {
		try {
			await navigator.clipboard.writeText( text );
		} catch ( e ) {
			const ta = h( 'textarea', { style: { position: 'fixed', opacity: '0' } } );
			ta.value = text;
			document.body.appendChild( ta );
			ta.select();
			document.execCommand( 'copy' );
			ta.remove();
		}
		toast( __( 'Copied to clipboard' ) );
	}

	/* Modal (accessible confirm) */
	function confirmModal( title, text, okLabel, danger ) {
		return new Promise( ( resolve ) => {
			const prev = document.activeElement;
			const close = ( v ) => {
				wrap.remove();
				document.removeEventListener( 'keydown', onKey );
				if ( prev ) {
					prev.focus();
				}
				resolve( v );
			};
			const onKey = ( e ) => e.key === 'Escape' && close( false );
			const ok = h( 'button', { type: 'button', class: 'afb-button ' + ( danger ? 'is-danger' : 'is-primary' ), onClick: () => close( true ) }, okLabel );
			const wrap = h(
				'div',
				{ class: 'afb-modal-wrap', onClick: ( e ) => e.target === wrap && close( false ) },
				h(
					'div',
					{ class: 'afb-modal', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'afb-modal-title' },
					h( 'h2', { id: 'afb-modal-title' }, title ),
					h( 'p', null, text ),
					h( 'div', { class: 'afb-modal-actions' }, h( 'button', { type: 'button', class: 'afb-button', onClick: () => close( false ) }, __( 'Cancel' ) ), ok )
				)
			);
			document.body.appendChild( wrap );
			document.addEventListener( 'keydown', onKey );
			ok.focus();
		} );
	}

	function header( title, sub, actions ) {
		return h( 'header', { class: 'afb-page-head' }, h( 'div', null, h( 'h2', { class: 'afb-h1' }, title ), sub ? h( 'p', { class: 'afb-sub' }, sub ) : null ), h( 'div', { class: 'afb-head-actions' }, actions || [] ) );
	}
	const btn = ( label, opts ) => {
		opts = opts || {};
		const tag = opts.href ? 'a' : 'button';
		return h( tag, { class: 'afb-button ' + ( opts.cls || '' ), href: opts.href, type: opts.href ? null : 'button', onClick: opts.onClick, target: opts.target, rel: opts.target ? 'noopener' : null, title: opts.title, 'aria-label': opts.aria }, opts.icon ? icon( opts.icon ) : null, label ? h( 'span', null, label ) : null );
	};
	const statusBadge = ( fb ) => {
		if ( fb.processing === 'error' ) {
			return h( 'span', { class: 'afb-badge is-error' }, __( 'Error' ) );
		}
		if ( fb.processing !== 'ready' ) {
			return h( 'span', { class: 'afb-badge is-warn' }, __( 'Processing' ) );
		}
		const map = { publish: [ __( 'Published' ), 'is-ok' ], draft: [ __( 'Draft' ), 'is-muted' ], private: [ __( 'Private' ), 'is-muted' ], pending: [ __( 'Pending' ), 'is-muted' ] };
		const m = map[ fb.status ] || [ fb.status, 'is-muted' ];
		return h( 'span', { class: 'afb-badge ' + m[ 1 ] }, m[ 0 ] );
	};
	const cover = ( fb ) =>
		h(
			'div',
			{ class: 'afb-cover', style: { aspectRatio: fb.width && fb.height ? fb.width + '/' + fb.height : '0.707' } },
			fb.cover ? h( 'img', { src: fb.cover, alt: '', loading: 'lazy', decoding: 'async' } ) : h( 'div', { class: 'afb-cover-ph' }, icon( 'book', 34 ), h( 'span', null, fb.title ) )
		);

	/* ------------------------------ PDF processing ------------------------------ */
	/**
	 * Browser-side processing with pdf.js: metadata, cover and page thumbnails.
	 * Resumable: pages that already have thumbnails are skipped.
	 */
	async function processFlipbook( fb, onProgress ) {
		const lib = await FB.loadPdfjs();
		const G = global.AdvercioFlipbookAssets || {};
		const pdf = await lib.getDocument( { url: fb.document, cMapUrl: G.cMapUrl, cMapPacked: true, standardFontDataUrl: G.fontUrl, isEvalSupported: false, enableXfa: false, withCredentials: true } ).promise;
		try {
			const meta = await pdf.getMetadata().catch( () => ( { info: {} } ) );
			const outline = await pdf.getOutline().catch( () => null );
			const p1 = await pdf.getPage( 1 );
			const vp = p1.getViewport( { scale: 1 } );
			const info = Object.assign( {}, meta.info || {} );
			const clean = {};
			[ 'Title', 'Author', 'Subject', 'Keywords', 'Creator', 'Producer' ].forEach( ( k ) => typeof info[ k ] === 'string' && ( clean[ k ] = info[ k ] ) );
			clean.hasOutline = !! ( outline && outline.length );
			await api( 'flipbooks/' + fb.id + '/processing', { method: 'POST', body: { state: 'processing', pages: pdf.numPages, width: vp.width, height: vp.height, info: clean } } );

			const renderBlob = async ( pageNo, width ) => {
				const page = pageNo === 1 ? p1 : await pdf.getPage( pageNo );
				const base = page.getViewport( { scale: 1 } );
				const v = page.getViewport( { scale: width / base.width } );
				const c = document.createElement( 'canvas' );
				c.width = Math.floor( v.width );
				c.height = Math.floor( v.height );
				const ctx = c.getContext( '2d', { alpha: false } );
				ctx.fillStyle = '#fff';
				ctx.fillRect( 0, 0, c.width, c.height );
				await page.render( { canvasContext: ctx, viewport: v } ).promise;
				if ( pageNo !== 1 ) {
					page.cleanup();
				}
				const blob = await new Promise( ( res ) => c.toBlob( res, 'image/jpeg', 0.82 ) );
				c.width = 0;
				c.height = 0;
				return blob;
			};
			const upload = ( pageNo, blob ) => {
				const fd = new FormData();
				fd.append( 'image', blob, 'thumb.jpg' );
				return api( 'flipbooks/' + fb.id + '/thumbnails?page=' + pageNo, { method: 'POST', body: fd } );
			};

			const tw = A.options.thumbWidth || 360;
			const have = new Set( fb.thumbs || [] );
			const todo = [];
			if ( A.options.generateAll ) {
				for ( let i = 1; i <= pdf.numPages; i++ ) {
					if ( ! have.has( i ) ) {
						todo.push( i );
					}
				}
			}
			const total = todo.length + 1;
			onProgress( 0, total );
			if ( ! fb.cover ) {
				await upload( 0, await renderBlob( 1, tw * 2 ) );
			}
			onProgress( 1, total );
			// Pipeline: render page n+1 while page n uploads.
			let pending = null;
			for ( let k = 0; k < todo.length; k++ ) {
				const blob = await renderBlob( todo[ k ], tw );
				if ( pending ) {
					await pending;
				}
				pending = upload( todo[ k ], blob ).then( () => onProgress( k + 2, total ) );
			}
			if ( pending ) {
				await pending;
			}
			return await api( 'flipbooks/' + fb.id + '/processing', { method: 'POST', body: { state: 'ready' } } );
		} finally {
			pdf.destroy();
		}
	}

	async function markError( id, err ) {
		try {
			await api( 'flipbooks/' + id + '/processing', { method: 'POST', body: { state: 'error', error: String( ( err && err.message ) || err ).slice( 0, 200 ) } } );
		} catch ( e ) {}
	}

	/* Chunked, resumable upload. */
	async function chunkedUpload( file, onProgress, signal ) {
		const init = await api( 'uploads', { method: 'POST', body: { size: file.size, filename: file.name } } );
		const size = init.chunk_size || 2097152;
		let offset = 0;
		let retries = 0;
		while ( offset < file.size ) {
			if ( signal && signal.aborted ) {
				api( 'uploads/' + init.upload_id, { method: 'DELETE' } ).catch( () => {} );
				throw new Error( __( 'Upload cancelled.' ) );
			}
			const chunk = file.slice( offset, offset + size );
			try {
				const r = await api( 'uploads/' + init.upload_id + '?offset=' + offset, { method: 'POST', body: chunk, headers: { 'Content-Type': 'application/octet-stream' } } );
				offset = r.received;
				retries = 0;
				onProgress( offset / file.size );
			} catch ( err ) {
				if ( err.status === 409 && err.data && err.data.data && typeof err.data.data.received === 'number' ) {
					offset = err.data.data.received; // Resume where the server is.
					continue;
				}
				if ( ( ! err.status || err.status >= 500 ) && retries < 4 ) {
					retries++;
					await new Promise( ( res ) => setTimeout( res, 800 * retries ) );
					continue;
				}
				throw err;
			}
		}
		return init.upload_id;
	}

	function pickPdf( onFile ) {
		const input = h( 'input', { type: 'file', accept: 'application/pdf,.pdf', style: { display: 'none' } } );
		input.addEventListener( 'change', () => input.files[ 0 ] && onFile( input.files[ 0 ] ) );
		document.body.appendChild( input );
		input.click();
		setTimeout( () => input.remove(), 60000 );
	}

	function mediaPdf( onPick ) {
		if ( ! global.wp || ! global.wp.media ) {
			return;
		}
		const frame = global.wp.media( { title: __( 'Select a PDF' ), library: { type: 'application/pdf' }, button: { text: __( 'Use this PDF' ) }, multiple: false } );
		frame.on( 'select', () => onPick( frame.state().get( 'selection' ).first().toJSON() ) );
		frame.open();
	}

	function validateFile( file ) {
		if ( ! file ) {
			return __( 'No file selected.' );
		}
		if ( ! /\.pdf$/i.test( file.name ) && file.type !== 'application/pdf' ) {
			return __( 'Only PDF files are allowed.' );
		}
		if ( file.size > A.options.maxUploadMb * 1048576 ) {
			return sprintf( __( 'The file is larger than the %d MB limit.' ), A.options.maxUploadMb );
		}
		return '';
	}

	/* Processing progress UI used by Create, Replace and Resume. */
	function progressCard( title ) {
		const bar = h( 'div', { class: 'afb-bar' }, h( 'span' ) );
		const label = h( 'div', { class: 'afb-progress-label' }, '' );
		const step = h( 'div', { class: 'afb-progress-step' }, title );
		const card = h( 'div', { class: 'afb-progress-card' }, step, bar, label );
		return {
			card,
			set( pct, text, stepText ) {
				bar.firstChild.style.width = Math.round( pct * 100 ) + '%';
				bar.setAttribute( 'aria-valuenow', String( Math.round( pct * 100 ) ) );
				if ( text !== undefined ) {
					label.textContent = text;
				}
				if ( stepText ) {
					step.textContent = stepText;
				}
			},
		};
	}

	async function runProcessing( fb, prog ) {
		prog.set( 0, __( 'Reading PDF…' ), __( 'Processing pages' ) );
		try {
			const res = await processFlipbook( fb, ( done, total ) => prog.set( done / total, sprintf( __( 'Generated %1$d of %2$d thumbnails' ), done, total ) ) );
			prog.set( 1, __( 'Done' ) );
			return res;
		} catch ( err ) {
			await markError( fb.id, err );
			throw err;
		}
	}

	/* ------------------------------ Pages ------------------------------ */
	const pages = {};

	pages.dashboard = async function () {
		main.textContent = '';
		const statsWrap = h( 'div', { class: 'afb-stats' } );
		const recent = h( 'div', { class: 'afb-grid afb-grid-sm' } );
		const chartBox = h( 'div', { class: 'afb-card afb-chart-card' } );
		main.append(
			header( sprintf( __( 'Welcome back, %s' ), A.user || '' ), __( 'Your flipbooks at a glance.' ), [ btn( __( 'Create flipbook' ), { href: url( 'advercio-flipbook-create' ), cls: 'is-primary', icon: 'plus' } ) ] ),
			statsWrap,
			h( 'div', { class: 'afb-two' }, chartBox, h( 'div', { class: 'afb-card afb-quick' }, h( 'h3', null, __( 'Quick upload' ) ), dropzone( true ) ) ),
			h( 'div', { class: 'afb-section-head' }, h( 'h3', null, __( 'Recent flipbooks' ) ), h( 'a', { href: url( 'advercio-flipbook-library' ) }, __( 'View all' ) ) ),
			recent
		);
		const [ list, stats ] = await Promise.all( [ api( 'flipbooks?per_page=8', { withHeaders: true } ), api( 'stats?days=30' ).catch( () => null ) ] );
		const total = parseInt( list.headers.get( 'X-WP-Total' ) || '0', 10 );
		const tot = ( stats && stats.totals ) || {};
		const card = ( label, value, ic, accent ) => h( 'div', { class: 'afb-stat' + ( accent ? ' is-accent' : '' ) }, h( 'div', { class: 'afb-stat-icon' }, icon( ic, 20 ) ), h( 'div', null, h( 'div', { class: 'afb-stat-value' }, fmtNum( value ) ), h( 'div', { class: 'afb-stat-label' }, label ) ) );
		statsWrap.append(
			card( __( 'Flipbooks' ), total, 'book', true ),
			card( __( 'Views (30 days)' ), tot.view, 'eye' ),
			card( __( 'Page turns (30 days)' ), tot.page, 'pages' ),
			card( __( 'Downloads (30 days)' ), tot.download, 'download' )
		);
		chartBox.append( h( 'h3', null, __( 'Views, last 30 days' ) ), stats && stats.series ? lineChart( stats.series.view, stats.series.page ) : h( 'p', { class: 'afb-muted' }, __( 'Analytics are available to editors who can see all flipbooks.' ) ) );
		if ( ! list.data.length ) {
			recent.replaceWith( emptyState() );
			return;
		}
		list.data.forEach( ( fb ) => recent.appendChild( fbCard( fb, () => pages.dashboard() ) ) );
	};

	function emptyState() {
		return h(
			'div',
			{ class: 'afb-empty' },
			h( 'div', { class: 'afb-empty-art' }, icon( 'book', 40 ) ),
			h( 'h3', null, __( 'No flipbooks yet' ) ),
			h( 'p', null, __( 'Upload a PDF and it becomes a realistic, responsive flipbook in seconds.' ) ),
			btn( __( 'Create your first flipbook' ), { href: url( 'advercio-flipbook-create' ), cls: 'is-primary', icon: 'plus' } )
		);
	}

	function lineChart( a, b ) {
		const keys = Object.keys( a || {} );
		const W = 640;
		const H = 200;
		const P = 28;
		const max = Math.max( 1, ...keys.map( ( k ) => Math.max( a[ k ] || 0, ( b && b[ k ] ) || 0 ) ) );
		const x = ( i ) => P + ( i * ( W - P * 2 ) ) / Math.max( 1, keys.length - 1 );
		const y = ( v ) => H - P - ( v / max ) * ( H - P * 2 );
		const path = ( s ) => keys.map( ( k, i ) => ( i ? 'L' : 'M' ) + x( i ).toFixed( 1 ) + ' ' + y( s[ k ] || 0 ).toFixed( 1 ) ).join( ' ' );
		const area = ( s ) => path( s ) + ' L' + x( keys.length - 1 ) + ' ' + ( H - P ) + ' L' + x( 0 ) + ' ' + ( H - P ) + ' Z';
		let svg = '<svg viewBox="0 0 ' + W + ' ' + H + '" class="afb-chart" role="img" aria-label="' + __( 'Views chart' ) + '" preserveAspectRatio="none">';
		svg += '<defs><linearGradient id="afbg" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#7047EB" stop-opacity=".28"/><stop offset="1" stop-color="#7047EB" stop-opacity="0"/></linearGradient></defs>';
		for ( let g = 0; g <= 4; g++ ) {
			const gy = P + ( g * ( H - P * 2 ) ) / 4;
			svg += '<line x1="' + P + '" x2="' + ( W - P ) + '" y1="' + gy + '" y2="' + gy + '" stroke="#ECEBF5"/>';
			svg += '<text x="' + ( P - 6 ) + '" y="' + ( gy + 4 ) + '" text-anchor="end" font-size="10" fill="#9a9db3">' + Math.round( max - ( g * max ) / 4 ) + '</text>';
		}
		if ( keys.length ) {
			svg += '<path d="' + area( a ) + '" fill="url(#afbg)"/>';
			if ( b ) {
				svg += '<path d="' + path( b ) + '" fill="none" stroke="#A78BFA" stroke-width="2" stroke-dasharray="4 4"/>';
			}
			svg += '<path d="' + path( a ) + '" fill="none" stroke="#7047EB" stroke-width="2.5" stroke-linejoin="round"/>';
			[ 0, Math.floor( keys.length / 2 ), keys.length - 1 ].forEach( ( i ) => {
				svg += '<text x="' + x( i ) + '" y="' + ( H - 8 ) + '" text-anchor="middle" font-size="10" fill="#9a9db3">' + keys[ i ].slice( 5 ) + '</text>';
			} );
		}
		svg += '</svg>';
		const legend = h( 'div', { class: 'afb-legend' }, h( 'span', { class: 'is-a' }, __( 'Views' ) ), b ? h( 'span', { class: 'is-b' }, __( 'Page turns' ) ) : null );
		return h( 'div', { class: 'afb-chart-wrap' }, h( 'div', { html: svg } ), legend );
	}

	function fbCard( fb, refresh ) {
		const edit = url( 'advercio-flipbook-edit', { id: fb.id } );
		const actions = h(
			'div',
			{ class: 'afb-card-actions' },
			btn( '', { href: edit, icon: 'edit', cls: 'is-icon', title: __( 'Customize' ), aria: __( 'Customize' ) } ),
			btn( '', { onClick: () => copy( fb.shortcode ), icon: 'copy', cls: 'is-icon', title: __( 'Copy shortcode' ), aria: __( 'Copy shortcode' ) } ),
			fb.link ? btn( '', { href: fb.link, target: '_blank', icon: 'external', cls: 'is-icon', title: __( 'View' ), aria: __( 'View' ) } ) : null,
			fb.can_delete
				? btn( '', {
						icon: 'trash',
						cls: 'is-icon is-danger-text',
						title: __( 'Delete' ),
						aria: __( 'Delete' ),
						onClick: async () => {
							if ( await confirmModal( __( 'Delete flipbook?' ), sprintf( __( '“%s”, its PDF, thumbnails and statistics will be permanently deleted.' ), fb.title ), __( 'Delete permanently' ), true ) ) {
								try {
									await api( 'flipbooks/' + fb.id, { method: 'DELETE' } );
									toast( __( 'Flipbook deleted' ) );
									refresh();
								} catch ( e ) {
									toast( e.message, 'error' );
								}
							}
						},
				  } )
				: null
		);
		const needsWork = fb.processing !== 'ready';
		const resume = needsWork
			? btn( fb.processing === 'error' ? __( 'Retry processing' ) : __( 'Resume processing' ), {
					cls: 'is-small',
					icon: 'refresh',
					onClick: async ( e ) => {
						const card = e.currentTarget.closest( '.afb-fb' );
						const prog = progressCard( __( 'Processing pages' ) );
						card.appendChild( prog.card );
						try {
							await runProcessing( fb, prog );
							toast( __( 'Processing complete' ) );
							refresh();
						} catch ( err ) {
							toast( err.message, 'error' );
						}
					},
			  } )
			: null;
		return h(
			'article',
			{ class: 'afb-fb' },
			h( 'a', { href: edit, class: 'afb-fb-cover', 'aria-label': fb.title }, cover( fb ) ),
			h(
				'div',
				{ class: 'afb-fb-body' },
				h( 'div', { class: 'afb-fb-top' }, h( 'h4', { class: 'afb-fb-title' }, h( 'a', { href: edit }, fb.title ) ), statusBadge( fb ) ),
				h( 'div', { class: 'afb-fb-meta' }, sprintf( __( '%d pages' ), fb.pages || 0 ), ' · ', fmtSize( fb.size ), ' · ', fmtDate( fb.modified ) ),
				resume,
				actions
			)
		);
	}

	pages.library = async function () {
		main.textContent = '';
		const grid = h( 'div', { class: 'afb-grid' } );
		const search = h( 'input', { type: 'search', class: 'afb-input', placeholder: __( 'Search flipbooks…' ), 'aria-label': __( 'Search flipbooks' ) } );
		const status = h(
			'select',
			{ class: 'afb-input', 'aria-label': __( 'Filter by status' ) },
			[ [ 'any', __( 'All statuses' ) ], [ 'publish', __( 'Published' ) ], [ 'draft', __( 'Draft' ) ], [ 'private', __( 'Private' ) ] ].map( ( [ v, l ] ) => h( 'option', { value: v }, l ) )
		);
		const pager = h( 'div', { class: 'afb-pager' } );
		main.append(
			header( __( 'Flipbook Library' ), __( 'All your flipbooks in one place.' ), [ btn( __( 'Create flipbook' ), { href: url( 'advercio-flipbook-create' ), cls: 'is-primary', icon: 'plus' } ) ] ),
			h( 'div', { class: 'afb-toolbar-row' }, h( 'div', { class: 'afb-search' }, icon( 'search' ), search ), status ),
			grid,
			pager
		);
		let page = 1;
		const load = async () => {
			grid.classList.add( 'is-loading' );
			const q = new URLSearchParams( { per_page: '24', page: String( page ), status: status.value } );
			if ( search.value.trim() ) {
				q.set( 'search', search.value.trim() );
			}
			try {
				const res = await api( 'flipbooks?' + q.toString(), { withHeaders: true } );
				grid.textContent = '';
				if ( ! res.data.length ) {
					grid.appendChild( search.value || status.value !== 'any' ? h( 'p', { class: 'afb-muted' }, __( 'No flipbooks match your filters.' ) ) : emptyState() );
				}
				res.data.forEach( ( fb ) => grid.appendChild( fbCard( fb, load ) ) );
				const pagesTotal = parseInt( res.headers.get( 'X-WP-TotalPages' ) || '1', 10 );
				pager.textContent = '';
				if ( pagesTotal > 1 ) {
					pager.append(
						btn( __( 'Previous' ), { cls: 'is-small', onClick: () => page > 1 && ( page--, load() ) } ),
						h( 'span', null, sprintf( __( 'Page %1$d of %2$d' ), page, pagesTotal ) ),
						btn( __( 'Next' ), { cls: 'is-small', onClick: () => page < pagesTotal && ( page++, load() ) } )
					);
				}
			} catch ( e ) {
				toast( e.message, 'error' );
			}
			grid.classList.remove( 'is-loading' );
		};
		let tmr;
		search.addEventListener( 'input', () => {
			clearTimeout( tmr );
			tmr = setTimeout( () => ( ( page = 1 ), load() ), 300 );
		} );
		status.addEventListener( 'change', () => ( ( page = 1 ), load() ) );
		load();
	};

	/* Dropzone; compact = dashboard version. */
	function dropzone( compact ) {
		const zone = h(
			'div',
			{ class: 'afb-drop' + ( compact ? ' is-compact' : '' ), tabindex: '0', role: 'button', 'aria-label': __( 'Upload a PDF: drop a file here or press Enter to browse' ) },
			h( 'div', { class: 'afb-drop-icon' }, icon( 'upload', compact ? 26 : 34 ) ),
			h( 'div', { class: 'afb-drop-title' }, __( 'Drop your PDF here' ) ),
			h( 'div', { class: 'afb-drop-sub' }, sprintf( __( 'or click to browse · up to %d MB' ), A.options.maxUploadMb ) )
		);
		const start = ( file ) => {
			const err = validateFile( file );
			if ( err ) {
				toast( err, 'error' );
				return;
			}
			if ( compact ) {
				pages.create( file );
				return;
			}
			createFlow( file );
		};
		zone.addEventListener( 'click', () => pickPdf( start ) );
		zone.addEventListener( 'keydown', ( e ) => {
			if ( e.key === 'Enter' || e.key === ' ' ) {
				e.preventDefault();
				pickPdf( start );
			}
		} );
		[ 'dragenter', 'dragover' ].forEach( ( ev ) =>
			zone.addEventListener( ev, ( e ) => {
				e.preventDefault();
				zone.classList.add( 'is-over' );
			} )
		);
		[ 'dragleave', 'drop' ].forEach( ( ev ) => zone.addEventListener( ev, () => zone.classList.remove( 'is-over' ) ) );
		zone.addEventListener( 'drop', ( e ) => {
			e.preventDefault();
			start( e.dataTransfer.files[ 0 ] );
		} );
		return zone;
	}

	let createBox = null;
	pages.create = function ( file ) {
		main.textContent = '';
		history.replaceState( null, '', url( 'advercio-flipbook-create' ) );
		createBox = h( 'div', { class: 'afb-create' } );
		const steps = h(
			'ol',
			{ class: 'afb-steps' },
			[ __( 'Upload' ), __( 'Process' ), __( 'Customize' ), __( 'Publish' ) ].map( ( s, i ) => h( 'li', { class: i === 0 ? 'is-active' : '' }, h( 'span', null, String( i + 1 ) ), s ) )
		);
		main.append( header( __( 'Create Flipbook' ), __( 'Upload a PDF – we validate it, process the pages and prepare a responsive flipbook.' ) ), steps, createBox );
		if ( ! A.caps.upload ) {
			createBox.append( h( 'div', { class: 'afb-notice-box is-error' }, __( 'Your account is not allowed to upload files.' ) ) );
			return;
		}
		createBox.append(
			h( 'div', { class: 'afb-card afb-upload-card' }, dropzone( false ), h( 'div', { class: 'afb-or' }, h( 'span', null, __( 'or' ) ) ), btn( __( 'Choose from Media Library' ), { icon: 'book', onClick: () => mediaPdf( ( att ) => createFlow( null, att ) ) } ) ),
			h(
				'ul',
				{ class: 'afb-hints' },
				h( 'li', null, icon( 'check' ), __( 'Large files are uploaded in small chunks and can exceed the server upload limit.' ) ),
				h( 'li', null, icon( 'check' ), __( 'PDFs are stored privately and delivered only through an access-checked endpoint.' ) ),
				h( 'li', null, icon( 'check' ), __( 'Keep this tab open while thumbnails are generated. Interrupted processing can be resumed from the Library.' ) )
			)
		);
		if ( file instanceof File ) {
			createFlow( file );
		}
	};

	function setStep( n ) {
		document.querySelectorAll( '.afb-steps li' ).forEach( ( li, i ) => {
			li.classList.toggle( 'is-active', i === n );
			li.classList.toggle( 'is-done', i < n );
		} );
	}

	async function createFlow( file, attachment ) {
		createBox.textContent = '';
		const prog = progressCard( file ? sprintf( __( 'Uploading %s' ), file.name ) : __( 'Importing from Media Library' ) );
		const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
		const cancel = btn( __( 'Cancel' ), { cls: 'is-small', onClick: () => ctrl && ctrl.abort() } );
		createBox.append( h( 'div', { class: 'afb-card' }, prog.card, cancel ) );
		setStep( 0 );
		let fb;
		try {
			const body = {};
			if ( file ) {
				body.upload_id = await chunkedUpload( file, ( p ) => prog.set( p, sprintf( __( '%1$s of %2$s' ), fmtSize( p * file.size ), fmtSize( file.size ) ) ), ctrl && ctrl.signal );
			} else {
				body.attachment_id = attachment.id;
				prog.set( 0.5, __( 'Copying file…' ) );
			}
			cancel.remove();
			prog.set( 1, __( 'Validating PDF…' ) );
			fb = await api( 'flipbooks', { method: 'POST', body } );
		} catch ( e ) {
			createBox.textContent = '';
			createBox.append( h( 'div', { class: 'afb-notice-box is-error' }, icon( 'alert' ), h( 'span', null, e.message ) ), btn( __( 'Try again' ), { cls: 'is-primary', onClick: () => pages.create() } ) );
			return;
		}
		setStep( 1 );
		try {
			await runProcessing( fb, prog );
		} catch ( e ) {
			createBox.append( h( 'div', { class: 'afb-notice-box is-warn' }, icon( 'alert' ), h( 'span', null, sprintf( __( 'The flipbook was created, but processing stopped: %s. You can resume it from the Library.' ), e.message ) ) ) );
		}
		setStep( 2 );
		const edit = url( 'advercio-flipbook-edit', { id: fb.id } );
		createBox.textContent = '';
		createBox.append(
			h(
				'div',
				{ class: 'afb-card afb-success' },
				h( 'div', { class: 'afb-success-icon' }, icon( 'check', 28 ) ),
				h( 'h3', null, __( 'Your flipbook is ready' ) ),
				h( 'p', null, __( 'Customize its look, then embed it anywhere with the shortcode, the block or the Elementor widget.' ) ),
				h( 'div', { class: 'afb-code' }, h( 'code', null, fb.shortcode ), btn( '', { icon: 'copy', cls: 'is-icon', aria: __( 'Copy shortcode' ), onClick: () => copy( fb.shortcode ) } ) ),
				h( 'div', { class: 'afb-row' }, btn( __( 'Customize' ), { href: edit, cls: 'is-primary', icon: 'edit' } ), fb.link ? btn( __( 'View flipbook' ), { href: fb.link, target: '_blank', icon: 'external' } ) : null, btn( __( 'Upload another' ), { onClick: () => pages.create() } ) )
			)
		);
	}

	/* ------------------------------ Settings fields ------------------------------ */
	const L = {
		opt: {
			light: __( 'Light' ),
			dark: __( 'Dark' ),
			auto: __( 'Automatic' ),
			color: __( 'Solid color' ),
			gradient: __( 'Gradient' ),
			image: __( 'Image' ),
			transparent: __( 'Transparent' ),
			single: __( 'Single page' ),
			double: __( 'Two-page spread' ),
			content: __( 'Content column' ),
			full: __( 'Full screen width (pages fill it)' ),
			container: __( 'Fit container' ),
			width: __( 'Fit width' ),
			height: __( 'Fit height' ),
			actual: __( 'Actual size' ),
			fixed: __( 'Fixed (px)' ),
			viewport: __( 'Viewport (vh)' ),
			bottom: __( 'Bottom' ),
			top: __( 'Top' ),
			floating: __( 'Floating' ),
			bar: __( 'Full-width bar' ),
		},
	};
	const SECTIONS = [
		{
			title: __( 'Layout' ),
			fields: [
				[ 'width_mode', 'select', __( 'Width' ), [ 'content', 'full' ], __( 'Full screen width stretches the flipbook edge to edge, out of the post column, and its pages fill that width.' ) ],
				[ 'layout', 'select', __( 'Page layout' ), [ 'auto', 'single', 'double' ], __( 'Adaptive picks single or double pages from the real available space.' ) ],
				[ 'fit_mode', 'select', __( 'Fit mode' ), [ 'container', 'width', 'height', 'actual' ] ],
				[ 'height_mode', 'select', __( 'Height' ), [ 'auto', 'fixed', 'viewport' ] ],
				[ 'height', 'number', __( 'Fixed height (px)' ), null, null, ( s ) => s.height_mode === 'fixed' ],
				[ 'height_vh', 'range', __( 'Max / viewport height (vh)' ), [ 30, 100, 1 ] ],
				[ 'max_width', 'number', __( 'Max width (px, 0 = none)' ) ],
				[ 'start_page', 'number', __( 'Start page' ) ],
			],
		},
		{
			title: __( 'Appearance' ),
			fields: [
				[ 'theme', 'select', __( 'Theme' ), [ 'light', 'dark', 'auto' ] ],
				[ 'accent_color', 'color', __( 'Accent color' ) ],
				[ 'background_type', 'select', __( 'Background' ), [ 'gradient', 'color', 'image', 'transparent' ] ],
				[ 'background_color', 'color', __( 'Background color' ), null, null, ( s ) => s.background_type !== 'transparent' ],
				[ 'background_color2', 'color', __( 'Gradient color' ), null, null, ( s ) => s.background_type === 'gradient' ],
				[ 'background_image', 'media', __( 'Background image' ), null, null, ( s ) => s.background_type === 'image' ],
			],
		},
		{
			title: __( 'Pages & animation' ),
			fields: [
				[ 'show_cover', 'toggle', __( 'Show cover as a single page' ) ],
				[ 'page_shadows', 'toggle', __( 'Page shadows' ) ],
				[ 'shadow_opacity', 'range', __( 'Shadow strength' ), [ 0, 1, 0.05 ], null, ( s ) => s.page_shadows ],
				[ 'flip_speed', 'range', __( 'Flip speed (ms)' ), [ 200, 2500, 50 ] ],
				[ 'page_corners', 'toggle', __( 'Animated page corners on hover' ) ],
				[ 'sound', 'toggle', __( 'Page-flip sound on by default' ) ],
			],
		},
		{
			title: __( 'Toolbar' ),
			fields: [
				[ 'toolbar_position', 'select', __( 'Position' ), [ 'bottom', 'top' ] ],
				[ 'toolbar_style', 'select', __( 'Style' ), [ 'floating', 'bar' ] ],
				[ 'tb_slider', 'toggle', __( 'Page slider' ) ],
				[ 'tb_thumbnails', 'toggle', __( 'Thumbnails' ) ],
				[ 'tb_toc', 'toggle', __( 'Table of contents' ) ],
				[ 'tb_search', 'toggle', __( 'Search' ) ],
				[ 'tb_zoom', 'toggle', __( 'Zoom & fit' ) ],
				[ 'tb_fullscreen', 'toggle', __( 'Fullscreen' ) ],
				[ 'tb_share', 'toggle', __( 'Share' ) ],
				[ 'tb_sound', 'toggle', __( 'Sound toggle' ) ],
				[ 'allow_download', 'toggle', __( 'Allow download' ) ],
				[ 'allow_print', 'toggle', __( 'Allow print' ) ],
			],
		},
		{
			title: __( 'Branding' ),
			fields: [
				[ 'show_title', 'toggle', __( 'Show title' ) ],
				[ 'logo', 'media', __( 'Logo' ) ],
				[ 'logo_url', 'url', __( 'Logo link' ), null, null, ( s ) => !! s.logo ],
			],
		},
	];

	function fieldsForm( values, onChange ) {
		const wrap = h( 'div', { class: 'afb-fields' } );
		const rows = [];
		const refreshVisibility = () => rows.forEach( ( r ) => ( r.row.hidden = r.cond ? ! r.cond( values ) : false ) );
		SECTIONS.forEach( ( sec, si ) => {
			const body = h( 'div', { class: 'afb-acc-body' } );
			const det = h( 'details', { class: 'afb-acc', open: si < 2 ? true : null }, h( 'summary', null, sec.title ), body );
			sec.fields.forEach( ( [ key, type, label, opts, help, cond ] ) => {
				const id = 'afb-f-' + key;
				let control;
				const set = ( v ) => {
					values[ key ] = v;
					refreshVisibility();
					onChange( key, v );
				};
				if ( type === 'select' ) {
					control = h( 'select', { id, class: 'afb-input' }, opts.map( ( o ) => h( 'option', { value: o, selected: values[ key ] === o ? true : null }, L.opt[ o ] || ( o === 'auto' ? __( 'Adaptive' ) : o ) ) ) );
					if ( key === 'theme' ) {
						control.querySelector( 'option[value=auto]' ).textContent = __( 'Follow system' );
					}
					if ( key === 'height_mode' ) {
						control.querySelector( 'option[value=auto]' ).textContent = __( 'Automatic' );
					}
					control.addEventListener( 'change', () => set( control.value ) );
				} else if ( type === 'toggle' ) {
					control = h( 'input', { id, type: 'checkbox', class: 'afb-switch', role: 'switch', checked: values[ key ] ? true : null } );
					control.addEventListener( 'change', () => set( control.checked ) );
				} else if ( type === 'color' ) {
					control = h( 'input', { id, type: 'color', class: 'afb-color', value: values[ key ] } );
					control.addEventListener( 'input', () => set( control.value ) );
				} else if ( type === 'range' ) {
					const out = h( 'output', { for: id }, String( values[ key ] ) );
					const r = h( 'input', { id, type: 'range', min: opts[ 0 ], max: opts[ 1 ], step: opts[ 2 ], value: values[ key ] } );
					r.addEventListener( 'input', () => {
						out.textContent = r.value;
						set( parseFloat( r.value ) );
					} );
					control = h( 'div', { class: 'afb-range' }, r, out );
				} else if ( type === 'number' ) {
					control = h( 'input', { id, type: 'number', class: 'afb-input afb-input-sm', value: values[ key ], min: '0' } );
					control.addEventListener( 'change', () => set( parseInt( control.value, 10 ) || 0 ) );
				} else if ( type === 'url' ) {
					control = h( 'input', { id, type: 'url', class: 'afb-input', value: values[ key ] || '', placeholder: 'https://' } );
					control.addEventListener( 'change', () => set( control.value ) );
				} else if ( type === 'media' ) {
					const preview = h( 'div', { class: 'afb-media-prev' } );
					const showPrev = ( src ) => {
						preview.textContent = '';
						if ( src ) {
							preview.append( h( 'img', { src, alt: '' } ) );
						}
					};
					if ( values[ key ] && global.wp && global.wp.media ) {
						const att = global.wp.media.attachment( values[ key ] );
						att.fetch().then( () => showPrev( att.get( 'sizes' ) && att.get( 'sizes' ).thumbnail ? att.get( 'sizes' ).thumbnail.url : att.get( 'url' ) ) );
					}
					const choose = btn( __( 'Choose' ), {
						cls: 'is-small',
						onClick: () => {
							const fr = global.wp.media( { title: label, library: { type: 'image' }, multiple: false } );
							fr.on( 'select', () => {
								const a = fr.state().get( 'selection' ).first().toJSON();
								showPrev( a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url );
								set( a.id );
								values.__urls = values.__urls || {};
								values.__urls[ key ] = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
							} );
							fr.open();
						},
					} );
					const remove = btn( __( 'Remove' ), {
						cls: 'is-small is-link',
						onClick: () => {
							showPrev( '' );
							set( 0 );
						},
					} );
					control = h( 'div', { class: 'afb-media' }, preview, choose, remove );
				}
				const row = h( 'div', { class: 'afb-field afb-field-' + type }, h( 'label', { for: id }, label ), control, help ? h( 'p', { class: 'afb-help' }, help ) : null );
				rows.push( { row, cond } );
				body.appendChild( row );
			} );
			wrap.appendChild( det );
		} );
		refreshVisibility();
		return wrap;
	}

	/* ------------------------------ Customize editor ------------------------------ */
	pages.edit = async function () {
		main.textContent = '';
		if ( ! A.id ) {
			main.append( h( 'div', { class: 'afb-notice-box is-error' }, __( 'Flipbook not found or you are not allowed to edit it.' ) ) );
			return;
		}
		let fb;
		try {
			fb = await api( 'flipbooks/' + A.id );
		} catch ( e ) {
			main.append( h( 'div', { class: 'afb-notice-box is-error' }, e.message ) );
			return;
		}
		const values = Object.assign( {}, fb.resolved );
		let dirty = false;
		const saveBtn = btn( __( 'Save changes' ), { cls: 'is-primary', icon: 'check' } );
		const title = h( 'input', { class: 'afb-title-input', value: fb.title, 'aria-label': __( 'Title' ) } );
		const status = h( 'select', { class: 'afb-input', 'aria-label': __( 'Status' ) }, [ [ 'publish', __( 'Published' ) ], [ 'draft', __( 'Draft' ) ], [ 'private', __( 'Private' ) ] ].filter( ( [ v ] ) => A.caps.publish || v === 'draft' || v === fb.status ).map( ( [ v, l ] ) => h( 'option', { value: v, selected: fb.status === v ? true : null }, l ) ) );
		const access = h( 'select', { class: 'afb-input', 'aria-label': __( 'Who can view' ) }, h( 'option', { value: 'public', selected: fb.access === 'public' ? true : null }, __( 'Everyone' ) ), h( 'option', { value: 'logged_in', selected: fb.access === 'logged_in' ? true : null }, __( 'Logged-in users only' ) ) );
		const password = h( 'input', { class: 'afb-input', type: 'text', value: fb.password || '', placeholder: __( 'No password' ), autocomplete: 'off', 'aria-label': __( 'Password' ) } );
		const markDirty = () => {
			dirty = true;
			saveBtn.classList.add( 'is-pulse' );
		};
		[ title, status, access, password ].forEach( ( n ) => n.addEventListener( 'input', markDirty ) );

		// WordPress categories (null: the user may not assign categories).
		const cats = new Set( fb.categories || [] );
		const catList = A.categories || null;
		const catHint = h( 'p', { class: 'afb-help' } );
		const updateCatHint = () => {
			const first = catList && catList.filter( ( c ) => cats.has( c.id ) ).sort( ( a, b ) => a.id - b.id )[ 0 ];
			catHint.textContent = first && A.options.catLinks ? sprintf( __( 'Link: /%s/ followed by the flipbook name. The category with the lowest ID is used when several are ticked.' ), decodeURIComponent( first.path ) ) : __( 'Shown on the category pages you tick. With a category the share link becomes /category/flipbook-name/.' );
		};
		const catBox = catList
			? h(
					'div',
					{ class: 'afb-cats', role: 'group', 'aria-label': __( 'Categories' ) },
					catList.length
						? catList.map( ( c ) => {
								const cb = h( 'input', { type: 'checkbox', value: c.id, checked: cats.has( c.id ) ? true : null } );
								cb.addEventListener( 'change', () => {
									if ( cb.checked ) {
										cats.add( c.id );
									} else {
										cats.delete( c.id );
									}
									updateCatHint();
									markDirty();
								} );
								return h( 'label', { class: 'afb-cat', style: 'padding-left:' + c.depth * 16 + 'px' }, cb, ' ', c.name );
						  } )
						: h( 'p', { class: 'afb-help' }, __( 'No categories yet. Create them in Posts → Categories.' ) )
			  )
			: null;
		updateCatHint();

		// Preview stage.
		const frame = h( 'div', { class: 'afb-device' } );
		const holder = h( 'div', { class: 'afb-device-screen' } );
		frame.appendChild( holder );
		const stage = h( 'div', { class: 'afb-preview-stage' }, frame );
		let device = 'desktop';
		let landscape = false;
		const DEV = { desktop: null, tablet: [ 820, 1180 ], mobile: [ 390, 844 ] };
		const devBtns = {};
		const sizeFrame = () => {
			const d = DEV[ device ];
			frame.className = 'afb-device is-' + device + ( landscape ? ' is-landscape' : '' );
			if ( ! d ) {
				frame.style.width = '100%';
				frame.style.height = '100%';
				frame.style.transform = '';
				holder.style.width = '';
				holder.style.height = '';
				return;
			}
			const w = landscape ? d[ 1 ] : d[ 0 ];
			const hh = landscape ? d[ 0 ] : d[ 1 ];
			holder.style.width = w + 'px';
			holder.style.height = hh + 'px';
			frame.style.width = w + 28 + 'px';
			frame.style.height = hh + 28 + 'px';
			const scale = Math.min( 1, ( stage.clientWidth - 40 ) / ( w + 28 ), ( stage.clientHeight - 40 ) / ( hh + 28 ) );
			frame.style.transform = 'scale(' + scale + ')';
		};
		const devBar = h(
			'div',
			{ class: 'afb-devices', role: 'group', 'aria-label': __( 'Preview device' ) },
			[ [ 'desktop', __( 'Desktop' ) ], [ 'tablet', __( 'Tablet' ) ], [ 'mobile', __( 'Mobile' ) ] ].map( ( [ k, l ] ) => {
				devBtns[ k ] = btn( '', {
					icon: k,
					cls: 'is-icon' + ( k === device ? ' is-active' : '' ),
					aria: l,
					title: l,
					onClick: () => {
						device = k;
						Object.values( devBtns ).forEach( ( b ) => b.classList.remove( 'is-active' ) );
						devBtns[ k ].classList.add( 'is-active' );
						sizeFrame();
						mount();
					},
				} );
				devBtns[ k ].setAttribute( 'aria-pressed', k === device ? 'true' : 'false' );
				return devBtns[ k ];
			} ),
			btn( '', {
				icon: 'rotate',
				cls: 'is-icon',
				aria: __( 'Rotate' ),
				title: __( 'Rotate' ),
				onClick: () => {
					landscape = ! landscape;
					sizeFrame();
				},
			} )
		);

		let viewerEl = null;
		const cfgBase = A.preview || {};
		const mount = () => {
			if ( viewerEl && viewerEl.__afb ) {
				viewerEl.__afb.destroy();
			}
			holder.textContent = '';
			const s = Object.assign( {}, values );
			delete s.__urls;
			const cfg = Object.assign( {}, cfgBase, { settings: s, track: '', title: title.value } );
			const urls = values.__urls || {};
			if ( 'logo' in urls ) {
				cfg.logo = s.logo ? urls.logo : '';
			} else if ( ! s.logo ) {
				cfg.logo = '';
			}
			if ( 'background_image' in urls ) {
				cfg.bgImage = s.background_image ? urls.background_image : '';
			}
			if ( s.background_type !== 'image' ) {
				cfg.bgImage = '';
			}
			cfg.download = s.allow_download ? cfgBase.download || '' : '';
			cfg.print = !! s.allow_print;
			viewerEl = h( 'div', {
				class: [ 'afb-viewer', 'afb-theme-' + s.theme, 'afb-bg-' + s.background_type, 'afb-h-' + ( device === 'desktop' ? s.height_mode : 'viewport' ), 'afb-tb-' + s.toolbar_position, 'afb-tbs-' + s.toolbar_style ].join( ' ' ),
				tabindex: '0',
				style: { '--afb-accent': s.accent_color },
			} );
			viewerEl.style.setProperty( '--afb-accent', s.accent_color );
			const dflt = A.schema;
			if ( s.background_color.toLowerCase() !== dflt.background_color.default.toLowerCase() ) {
				viewerEl.style.setProperty( '--afb-bg1', s.background_color );
			}
			if ( s.background_color2.toLowerCase() !== dflt.background_color2.default.toLowerCase() ) {
				viewerEl.style.setProperty( '--afb-bg2', s.background_color2 );
			}
			// In device frames the viewer fills the "screen" like on a real phone.
			if ( device !== 'desktop' ) {
				cfg.settings.height_mode = 'fixed';
				viewerEl.style.height = '100%';
				viewerEl.style.borderRadius = '0';
			} else if ( s.height_mode === 'fixed' ) {
				viewerEl.style.height = s.height + 'px';
			} else if ( s.height_mode === 'viewport' ) {
				viewerEl.style.height = s.height_vh + 'vh';
			}
			if ( s.max_width > 0 ) {
				viewerEl.style.maxWidth = s.max_width + 'px';
			}
			holder.appendChild( viewerEl );
			FB.create( viewerEl, cfg );
		};
		let tmr;
		const onChange = () => {
			markDirty();
			clearTimeout( tmr );
			tmr = setTimeout( mount, 250 );
		};

		const save = async () => {
			saveBtn.disabled = true;
			try {
				// Store only overrides, so later changes to global defaults still apply.
				const s = {};
				Object.keys( A.schema ).forEach( ( k ) => {
					if ( values[ k ] !== A.defaults[ k ] ) {
						s[ k ] = values[ k ];
					}
				} );
				const res = await api( 'flipbooks/' + fb.id, { method: 'POST', body: Object.assign( { title: title.value, status: status.value, access: access.value, password: password.value, settings: s }, catList ? { categories: Array.from( cats ) } : {} ) } );
				fb = res;
				dirty = false;
				saveBtn.classList.remove( 'is-pulse' );
				toast( __( 'Changes saved' ) );
				linkBox.replaceWith( ( linkBox = embedBox( res ) ) );
			} catch ( e ) {
				toast( e.message, 'error' );
			}
			saveBtn.disabled = false;
		};
		saveBtn.addEventListener( 'click', save );
		document.addEventListener( 'keydown', ( e ) => {
			if ( ( e.ctrlKey || e.metaKey ) && e.key === 's' ) {
				e.preventDefault();
				save();
			}
		} );
		global.addEventListener( 'beforeunload', ( e ) => {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );

		const replace = btn( __( 'Replace PDF' ), {
			icon: 'replace',
			cls: 'is-small',
			onClick: () =>
				pickPdf( async ( file ) => {
					const err = validateFile( file );
					if ( err ) {
						toast( err, 'error' );
						return;
					}
					if ( ! ( await confirmModal( __( 'Replace PDF?' ), __( 'The current PDF and its thumbnails will be replaced. Embeds keep working with the new document.' ), __( 'Replace' ) ) ) ) {
						return;
					}
					const prog = progressCard( sprintf( __( 'Uploading %s' ), file.name ) );
					const box = h( 'div', { class: 'afb-modal-wrap' }, h( 'div', { class: 'afb-modal' }, prog.card ) );
					document.body.appendChild( box );
					try {
						const upload_id = await chunkedUpload( file, ( p ) => prog.set( p ) );
						const nfb = await api( 'flipbooks/' + fb.id + '/replace', { method: 'POST', body: { upload_id } } );
						await runProcessing( nfb, prog );
						toast( __( 'PDF replaced' ) );
						dirty = false;
						global.location.reload();
					} catch ( e ) {
						toast( e.message, 'error' );
					}
					box.remove();
				} ),
		} );

		const embedBox = ( f ) =>
			h(
				'div',
				{ class: 'afb-embed' },
				h( 'div', { class: 'afb-code' }, h( 'code', null, f.shortcode ), btn( '', { icon: 'copy', cls: 'is-icon', aria: __( 'Copy shortcode' ), onClick: () => copy( f.shortcode ) } ) ),
				f.link ? h( 'div', { class: 'afb-code' }, h( 'code', null, f.link ), btn( '', { icon: 'link', cls: 'is-icon', aria: __( 'Copy share link' ), onClick: () => copy( f.link ) } ), btn( '', { icon: 'external', cls: 'is-icon', href: f.link, target: '_blank', aria: __( 'Open share page' ) } ) ) : null
			);
		let linkBox = embedBox( fb );

		const general = h(
			'details',
			{ class: 'afb-acc', open: true },
			h( 'summary', null, __( 'Publishing' ) ),
			h(
				'div',
				{ class: 'afb-acc-body' },
				h( 'div', { class: 'afb-field' }, h( 'label', null, __( 'Status' ) ), status ),
				catBox ? h( 'div', { class: 'afb-field' }, h( 'label', null, __( 'Categories' ) ), catBox, catHint ) : null,
				h( 'div', { class: 'afb-field' }, h( 'label', null, __( 'Who can view' ) ), access ),
				h( 'div', { class: 'afb-field' }, h( 'label', null, __( 'Password' ) ), password ),
				h( 'div', { class: 'afb-field' }, h( 'label', null, __( 'Embed' ) ), linkBox ),
				h( 'div', { class: 'afb-field afb-doc-info' }, h( 'label', null, __( 'Document' ) ), h( 'span', null, sprintf( __( '%d pages' ), fb.pages ), ' · ', fmtSize( fb.size ) ), replace )
			)
		);

		const panel = h( 'aside', { class: 'afb-editor-panel' }, general, fieldsForm( values, onChange ) );
		const top = h( 'div', { class: 'afb-editor-top' }, h( 'a', { class: 'afb-back', href: url( 'advercio-flipbook-library' ) }, '←', h( 'span', { class: 'screen-reader-text' }, __( 'Back to library' ) ) ), title, devBar, saveBtn );
		main.classList.add( 'is-editor' );
		main.append( top, h( 'div', { class: 'afb-editor' }, panel, stage ) );
		sizeFrame();
		mount();
		if ( global.ResizeObserver ) {
			new ResizeObserver( () => device !== 'desktop' && sizeFrame() ).observe( stage );
		}
		title.addEventListener( 'change', mount );
	};

	/* ------------------------------ Analytics ------------------------------ */
	pages.analytics = async function () {
		main.textContent = '';
		const days = h( 'select', { class: 'afb-input', 'aria-label': __( 'Period' ) }, [ 7, 30, 90, 365 ].map( ( d ) => h( 'option', { value: d, selected: d === 30 ? true : null }, sprintf( __( 'Last %d days' ), d ) ) ) );
		const which = h( 'select', { class: 'afb-input', 'aria-label': __( 'Flipbook' ) }, h( 'option', { value: '0' }, __( 'All flipbooks' ) ) );
		const body = h( 'div' );
		main.append( header( __( 'Analytics' ), A.options.analytics ? __( 'Privacy-friendly, aggregated statistics. No personal data is stored.' ) : __( 'Analytics are disabled in Settings.' ), [ which, days ] ), body );
		try {
			( await api( 'flipbooks?per_page=100' ) ).forEach( ( fb ) => which.appendChild( h( 'option', { value: fb.id }, fb.title ) ) );
		} catch ( e ) {}
		const load = async () => {
			body.textContent = '';
			let st;
			try {
				st = await api( 'stats?days=' + days.value + '&flipbook=' + which.value );
			} catch ( e ) {
				body.append( h( 'div', { class: 'afb-notice-box is-error' }, e.message ) );
				return;
			}
			const tot = st.totals || {};
			const stat = ( l, v, ic ) => h( 'div', { class: 'afb-stat' }, h( 'div', { class: 'afb-stat-icon' }, icon( ic, 20 ) ), h( 'div', null, h( 'div', { class: 'afb-stat-value' }, fmtNum( v ) ), h( 'div', { class: 'afb-stat-label' }, l ) ) );
			body.append(
				h( 'div', { class: 'afb-stats' }, stat( __( 'Views' ), tot.view, 'eye' ), stat( __( 'Page turns' ), tot.page, 'pages' ), stat( __( 'Downloads' ), tot.download, 'download' ), stat( __( 'Shares' ), tot.share, 'link' ) ),
				st.series && st.series.view ? h( 'div', { class: 'afb-card afb-chart-card' }, h( 'h3', null, __( 'Views & page turns' ) ), lineChart( st.series.view, st.series.page ) ) : null,
				h(
					'div',
					{ class: 'afb-card' },
					h( 'h3', null, __( 'Top flipbooks' ) ),
					st.top && st.top.length
						? h(
								'table',
								{ class: 'afb-table' },
								h( 'thead', null, h( 'tr', null, h( 'th', null, __( 'Flipbook' ) ), h( 'th', null, __( 'Views' ) ), h( 'th', null, __( 'Page turns' ) ), h( 'th', null, __( 'Downloads' ) ) ) ),
								h(
									'tbody',
									null,
									st.top.map( ( r ) =>
										h(
											'tr',
											null,
											h( 'td', null, h( 'a', { href: url( 'advercio-flipbook-edit', { id: r.id } ), class: 'afb-top-title' }, r.cover ? h( 'img', { src: r.cover, alt: '' } ) : null, r.title ) ),
											h( 'td', null, fmtNum( r.views ) ),
											h( 'td', null, fmtNum( r.pages ) ),
											h( 'td', null, fmtNum( r.downloads ) )
										)
									)
								)
						  )
						: h( 'p', { class: 'afb-muted' }, __( 'No data for this period yet.' ) )
				)
			);
		};
		days.addEventListener( 'change', load );
		which.addEventListener( 'change', load );
		load();
	};

	/* ------------------------------ Settings ------------------------------ */
	pages.settings = async function () {
		main.textContent = '';
		let data;
		try {
			data = await api( 'settings' );
		} catch ( e ) {
			main.append( h( 'div', { class: 'afb-notice-box is-error' }, e.message ) );
			return;
		}
		const o = data.options;
		const viewer = Object.assign( {}, data.viewer );
		const roles = {};
		Object.keys( data.roles ).forEach( ( r ) => ( roles[ r ] = data.roles[ r ].access ) );
		const num = ( key, label, help, min, max ) => {
			const i = h( 'input', { type: 'number', class: 'afb-input afb-input-sm', id: 'afb-o-' + key, value: o[ key ], min, max } );
			i.addEventListener( 'change', () => ( o[ key ] = parseInt( i.value, 10 ) ) );
			return h( 'div', { class: 'afb-field' }, h( 'label', { for: 'afb-o-' + key }, label ), i, help ? h( 'p', { class: 'afb-help' }, help ) : null );
		};
		const tog = ( key, label, help ) => {
			const i = h( 'input', { type: 'checkbox', class: 'afb-switch', role: 'switch', id: 'afb-o-' + key, checked: o[ key ] ? true : null } );
			i.addEventListener( 'change', () => ( o[ key ] = i.checked ) );
			return h( 'div', { class: 'afb-field afb-field-toggle' }, h( 'label', { for: 'afb-o-' + key }, label ), i, help ? h( 'p', { class: 'afb-help' }, help ) : null );
		};
		const shareUrl = () => {
			const sel = h( 'select', { class: 'afb-input', id: 'afb-o-share_url' }, [ [ 'category', __( '/category/flipbook-name/' ) ], [ 'flipbook', __( '/flipbook/flipbook-name/' ) ] ].map( ( [ v, l ] ) => h( 'option', { value: v, selected: o.share_url === v ? true : null }, l ) ) );
			sel.addEventListener( 'change', () => ( o.share_url = sel.value ) );
			return h( 'div', { class: 'afb-field' }, h( 'label', { for: 'afb-o-share_url' }, __( 'Share page address' ) ), sel, h( 'p', { class: 'afb-help' }, __( 'With the category address, flipbooks without a category keep /flipbook/flipbook-name/. Old links redirect automatically.' ) ) );
		};
		const roleRows = Object.keys( data.roles ).map( ( r ) => {
			const sel = h( 'select', { class: 'afb-input', id: 'afb-r-' + r }, [ [ 'none', __( 'No access' ) ], [ 'own', __( 'Own flipbooks' ) ], [ 'all', __( 'All flipbooks' ) ] ].map( ( [ v, l ] ) => h( 'option', { value: v, selected: roles[ r ] === v ? true : null }, l ) ) );
			sel.addEventListener( 'change', () => ( roles[ r ] = sel.value ) );
			return h( 'div', { class: 'afb-field' }, h( 'label', { for: 'afb-r-' + r }, data.roles[ r ].label ), sel );
		} );
		const save = btn( __( 'Save settings' ), {
			cls: 'is-primary',
			icon: 'check',
			onClick: async () => {
				save.disabled = true;
				try {
					const v = {};
					Object.keys( A.schema ).forEach( ( k ) => ( v[ k ] = viewer[ k ] ) );
					await api( 'settings', { method: 'POST', body: { options: o, viewer: v, roles } } );
					toast( __( 'Settings saved' ) );
				} catch ( e ) {
					toast( e.message, 'error' );
				}
				save.disabled = false;
			},
		} );
		main.append(
			header( __( 'Settings' ), __( 'Global defaults for every flipbook and plugin-wide options.' ), [ save ] ),
			h(
				'div',
				{ class: 'afb-settings' },
				h(
					'div',
					null,
					h( 'div', { class: 'afb-card' }, h( 'h3', null, __( 'Uploads & processing' ) ), num( 'max_upload_mb', __( 'Maximum PDF size (MB)' ), sprintf( __( 'Uploads are chunked, so this can exceed the server limit (%d MB). Disk space and memory still apply.' ), A.options.serverMaxMb ), 1, 4096 ), num( 'thumb_width', __( 'Thumbnail width (px)' ), null, 120, 800 ), tog( 'generate_all_thumbs', __( 'Generate thumbnails for every page' ), __( 'Faster thumbnail panel and slider previews. The cover is always generated.' ) ), tog( 'reject_active_pdf', __( 'Reject PDFs with active content' ), __( 'Blocks PDFs containing JavaScript, launch actions, embedded files or XFA forms.' ) ) ),
					h( 'div', { class: 'afb-card' }, h( 'h3', null, __( 'Sharing & privacy' ) ), tog( 'share_page', __( 'Enable share pages' ), __( 'Each published flipbook gets its own full-screen page.' ) ), shareUrl(), tog( 'category_archives', __( 'List flipbooks on category pages' ), __( 'Flipbooks appear with your posts on the category pages they belong to, with the cover as image.' ) ), tog( 'analytics', __( 'Collect anonymous statistics' ) ), tog( 'delete_data', __( 'Delete all data on uninstall' ), __( 'Removes flipbooks, PDFs, thumbnails, statistics and settings when the plugin is deleted.' ) ) ),
					roleRows.length && A.caps.settings ? h( 'div', { class: 'afb-card' }, h( 'h3', null, __( 'Role access' ) ), h( 'p', { class: 'afb-help' }, __( 'Administrators always have full access.' ) ), roleRows ) : null
				),
				h( 'div', { class: 'afb-card' }, h( 'h3', null, __( 'Default viewer settings' ) ), h( 'p', { class: 'afb-help' }, __( 'Used by every flipbook unless it overrides them in Customize.' ) ), fieldsForm( viewer, () => {} ) )
			)
		);
	};

	/* ------------------------------ boot ------------------------------ */
	const run = pages[ A.page ] || pages.dashboard;
	Promise.resolve( run() ).catch( ( e ) => {
		main.append( h( 'div', { class: 'afb-notice-box is-error' }, e.message || String( e ) ) );
	} );
} )( window );
