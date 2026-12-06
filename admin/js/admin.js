/* LDS SEO admin: character counts, live snippet preview, share image picker. */
( function ( $ ) {
	function count( $el ) {
		var $input = $( '#' + $el.data( 'for' ) );
		var max = parseInt( $el.data( 'max' ), 10 );
		var len = ( $input.val() || $input.attr( 'placeholder' ) || '' ).length;
		$el.text( len + ' / ' + max ).toggleClass( 'is-long', len > max );
	}
	$( function () {
		$( '.lds-count' ).each( function () {
			var $c = $( this );
			count( $c );
			$( '#' + $c.data( 'for' ) ).on( 'input', function () {
				count( $c );
			} );
		} );
		$( '#lds-seo-title' ).on( 'input', function () {
			var $t = $( '.lds-preview-title' );
			$t.text( $( this ).val() || $t.data( 'default' ) );
		} );
		$( '#lds-seo-desc' ).on( 'input', function () {
			var $d = $( '.lds-preview-desc' );
			$d.text( $( this ).val() || $d.data( 'default' ) );
		} );

		var frame;
		$( '.lds-pick-image' ).on( 'click', function ( e ) {
			e.preventDefault();
			if ( ! frame ) {
				frame = wp.media( { library: { type: 'image' }, multiple: false } );
				frame.on( 'select', function () {
					var a = frame.state().get( 'selection' ).first().toJSON();
					var src = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
					$( '#lds-seo-og-image' ).val( a.id );
					$( '.lds-og-thumb' ).attr( 'src', src ).prop( 'hidden', false );
					$( '.lds-clear-image' ).prop( 'hidden', false );
				} );
			}
			frame.open();
		} );
		$( '.lds-clear-image' ).on( 'click', function ( e ) {
			e.preventDefault();
			$( '#lds-seo-og-image' ).val( '' );
			$( '.lds-og-thumb' ).prop( 'hidden', true ).attr( 'src', '' );
			$( this ).prop( 'hidden', true );
		} );
	} );
}( jQuery ) );
