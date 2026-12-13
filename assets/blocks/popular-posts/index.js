/**
 * Popular Posts block editor (no build step; the front end is rendered in PHP).
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var RangeControl = wp.components.RangeControl;
	var SelectControl = wp.components.SelectControl;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var ServerSideRender = wp.serverSideRender;
	var D = 'smarto-analytics';

	wp.blocks.registerBlockType( 'smarto-analytics/popular-posts', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			return el( 'div', useBlockProps(),
				el( InspectorControls, {},
					el( PanelBody, { title: __( 'Settings', D ) },
						el( TextControl, { label: __( 'Heading', D ), value: a.title, onChange: function ( v ) {
							set( { title: v } );
						} } ),
						el( RangeControl, { label: __( 'Number of posts', D ), min: 1, max: 20, value: a.count, onChange: function ( v ) {
							set( { count: v } );
						} } ),
						el( SelectControl, { label: __( 'Views counted over', D ), value: a.period, options: [
							{ label: __( 'Last 30 days', D ), value: '30d' },
							{ label: __( 'All time', D ), value: 'all' }
						], onChange: function ( v ) {
							set( { period: v } );
						} } ),
						el( TextControl, { label: __( 'Post type', D ), help: __( 'For example post, page or product.', D ), value: a.postType, onChange: function ( v ) {
							set( { postType: v } );
						} } ),
						el( ToggleControl, { label: __( 'Show view counts', D ), checked: a.showViews, onChange: function ( v ) {
							set( { showViews: v } );
						} } ),
						el( SelectControl, { label: __( 'Look', D ), value: a.display, options: [
							{ label: __( 'Numbered list', D ), value: 'list' },
							{ label: __( 'Cards with images', D ), value: 'cards' },
							{ label: __( 'Compact', D ), value: 'compact' }
						], help: __( 'Cards show the featured image, and the price for products.', D ), onChange: function ( v ) {
							set( { display: v } );
						} } )
					)
				),
				ServerSideRender ? el( ServerSideRender, { block: 'smarto-analytics/popular-posts', attributes: a } ) : el( 'p', {}, __( 'Popular Posts', D ) )
			);
		}
	} );
}( window.wp ) );
