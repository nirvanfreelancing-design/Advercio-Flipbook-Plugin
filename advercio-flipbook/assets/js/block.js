/*!
 * Advercio Flipbook – Gutenberg block (no build step).
 */
( function ( wp ) {
	'use strict';
	if ( ! wp || ! wp.blocks ) {
		return;
	}
	const el = wp.element.createElement;
	const { useState, useEffect } = wp.element;
	const { __ } = wp.i18n;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, TextControl, Placeholder, Spinner, Button } = wp.components;
	const cfg = window.AdvercioFlipbookBlock || {};

	function useFlipbooks() {
		const [ state, setState ] = useState( { loading: true, items: [], error: '' } );
		useEffect( () => {
			let alive = true;
			wp.apiFetch( { path: '/advercio-flipbook/v1/flipbooks?per_page=100' } )
				.then( ( items ) => alive && setState( { loading: false, items, error: '' } ) )
				.catch( ( e ) => alive && setState( { loading: false, items: [], error: e.message || 'Error' } ) );
			return () => {
				alive = false;
			};
		}, [] );
		return state;
	}

	const opts = ( pairs ) => pairs.map( ( [ value, label ] ) => ( { value, label } ) );

	wp.blocks.registerBlockType( 'advercio/flipbook', {
		edit( props ) {
			const { attributes: a, setAttributes } = props;
			const fbs = useFlipbooks();
			const blockProps = useBlockProps( { className: 'afb-block-editor' } );
			const choices = [ { value: 0, label: __( '— Select a flipbook —', 'advercio-flipbook' ) } ].concat( fbs.items.map( ( f ) => ( { value: f.id, label: f.title + ' (#' + f.id + ')' } ) ) );
			const current = fbs.items.find( ( f ) => f.id === a.id );
			const picker = el( SelectControl, { label: __( 'Flipbook', 'advercio-flipbook' ), value: a.id, options: choices, onChange: ( v ) => setAttributes( { id: parseInt( v, 10 ) || 0 } ) } );

			const inspector = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Flipbook', 'advercio-flipbook' ), initialOpen: true },
					picker,
					el( TextControl, { label: __( 'Height (auto, 600px or 80vh)', 'advercio-flipbook' ), value: a.height, onChange: ( v ) => setAttributes( { height: v } ), help: __( 'Leave empty to use the flipbook setting.', 'advercio-flipbook' ) } ),
					el( SelectControl, { label: __( 'Width', 'advercio-flipbook' ), value: a.width, options: opts( [ [ '', __( 'Flipbook default', 'advercio-flipbook' ) ], [ 'content', __( 'Content column', 'advercio-flipbook' ) ], [ 'full', __( 'Full screen width', 'advercio-flipbook' ) ] ] ), onChange: ( v ) => setAttributes( { width: v } ) } ),
					el( SelectControl, { label: __( 'Page layout', 'advercio-flipbook' ), value: a.layout, options: opts( [ [ '', __( 'Flipbook default', 'advercio-flipbook' ) ], [ 'auto', __( 'Adaptive', 'advercio-flipbook' ) ], [ 'single', __( 'Single page', 'advercio-flipbook' ) ], [ 'double', __( 'Two-page spread', 'advercio-flipbook' ) ] ] ), onChange: ( v ) => setAttributes( { layout: v } ) } ),
					el( SelectControl, { label: __( 'Fit mode', 'advercio-flipbook' ), value: a.fit, options: opts( [ [ '', __( 'Flipbook default', 'advercio-flipbook' ) ], [ 'container', __( 'Fit container', 'advercio-flipbook' ) ], [ 'width', __( 'Fit width', 'advercio-flipbook' ) ], [ 'height', __( 'Fit height', 'advercio-flipbook' ) ], [ 'actual', __( 'Actual size', 'advercio-flipbook' ) ] ] ), onChange: ( v ) => setAttributes( { fit: v } ) } ),
					el( SelectControl, { label: __( 'Theme', 'advercio-flipbook' ), value: a.theme, options: opts( [ [ '', __( 'Flipbook default', 'advercio-flipbook' ) ], [ 'light', __( 'Light', 'advercio-flipbook' ) ], [ 'dark', __( 'Dark', 'advercio-flipbook' ) ], [ 'auto', __( 'Follow system', 'advercio-flipbook' ) ] ] ), onChange: ( v ) => setAttributes( { theme: v } ) } )
				)
			);

			let body;
			if ( fbs.loading ) {
				body = el( Placeholder, { icon: 'book-alt', label: __( 'Advercio Flipbook', 'advercio-flipbook' ) }, el( Spinner ) );
			} else if ( ! current ) {
				body = el(
					Placeholder,
					{ icon: 'book-alt', label: __( 'Advercio Flipbook', 'advercio-flipbook' ), instructions: fbs.error ? fbs.error : __( 'Choose a flipbook to embed.', 'advercio-flipbook' ) },
					fbs.items.length ? picker : null,
					cfg.canEdit ? el( Button, { variant: 'secondary', href: cfg.adminUrl, target: '_blank' }, __( 'Create a flipbook', 'advercio-flipbook' ) ) : null
				);
			} else {
				body = el(
					'div',
					{ className: 'afb-block-card' },
					el( 'div', { className: 'afb-block-cover' }, current.cover ? el( 'img', { src: current.cover, alt: '' } ) : el( 'span', { className: 'dashicons dashicons-book-alt' } ) ),
					el( 'div', { className: 'afb-block-info' }, el( 'strong', null, current.title ), el( 'span', null, current.pages + ' ' + __( 'pages', 'advercio-flipbook' ) ), el( 'em', null, __( 'The interactive flipbook is shown on the published page.', 'advercio-flipbook' ) ) )
				);
			}
			return el( 'div', blockProps, inspector, body );
		},
		save() {
			return null;
		},
	} );
} )( window.wp );
