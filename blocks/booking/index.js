( function ( blocks, element, blockEditor, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'mobile-to-you/booking', {
		edit: function () {
			var props = blockEditor.useBlockProps( {
				style: {
					padding: '24px',
					border: '1px dashed #8a95a1',
					borderRadius: '12px',
					background: '#F4F6F8',
					color: '#13212F'
				}
			} );
			return el(
				'div',
				props,
				el( 'strong', null, __( 'Mobile to You booking form', 'mobile-to-you-booking' ) ),
				el(
					'p',
					{ style: { margin: '8px 0 0' } },
					__( 'Customers enter their address or ZIP, pick a service, and see only the times you can drive to. Preview the page to see the live form.', 'mobile-to-you-booking' )
				)
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n );
