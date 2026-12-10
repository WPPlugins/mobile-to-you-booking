/**
 * Today's route map: Leaflet with OpenStreetMap tiles, or Google Maps when
 * the owner has added a Google key.
 */
( function () {
	'use strict';

	var el = document.getElementById( 'mtyou-route-map' );
	if ( ! el ) {
		return;
	}
	var stops = [];
	try {
		stops = JSON.parse( el.getAttribute( 'data-stops' ) || '[]' );
	} catch ( e ) {
		stops = [];
	}
	if ( ! stops.length ) {
		el.classList.add( 'is-empty' );
		return;
	}
	var cfg = window.mtyouAdmin || {};

	function leaflet() {
		if ( ! window.L ) {
			return;
		}
		var map = L.map( el, { scrollWheelZoom: false } );
		L.tileLayer( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
			maxZoom: 19,
			attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
		} ).addTo( map );

		var latlngs = [];
		stops.forEach( function ( s ) {
			var ll = [ s.lat, s.lng ];
			latlngs.push( ll );
			var icon = L.divIcon( {
				className: 'mtyou-pin' + ( 'H' === s.num ? ' is-home' : '' ),
				html: '<span>' + String( s.num ).replace( /[^0-9H]/g, '' ) + '</span>',
				iconSize: [ 28, 28 ],
				iconAnchor: [ 14, 14 ]
			} );
			L.marker( ll, { icon: icon, title: s.label, alt: s.label } ).addTo( map );
		} );
		if ( latlngs.length > 1 ) {
			L.polyline( latlngs, { color: '#0f766e', weight: 4, opacity: 0.85 } ).addTo( map );
			map.fitBounds( latlngs, { padding: [ 30, 30 ] } );
		} else {
			map.setView( latlngs[ 0 ], 12 );
		}
	}

	var drawn = false;
	function google() {
		if ( drawn || ! window.google || ! window.google.maps || ! window.google.maps.importLibrary ) {
			return;
		}
		drawn = true;
		Promise.all( [ window.google.maps.importLibrary( 'maps' ), window.google.maps.importLibrary( 'marker' ) ] ).then( function ( libs ) {
			var maps = libs[ 0 ];
			var markers = libs[ 1 ];
			var map = new maps.Map( el, { mapTypeControl: false, streetViewControl: false, fullscreenControl: true } );
			var bounds = new window.google.maps.LatLngBounds();
			var path = [];
			stops.forEach( function ( s ) {
				var pos = { lat: s.lat, lng: s.lng };
				path.push( pos );
				bounds.extend( pos );
				new markers.Marker( {
					position: pos,
					map: map,
					title: s.label,
					label: { text: String( s.num ), color: '#ffffff', fontWeight: '800', fontSize: '12px' },
					icon: {
						path: window.google.maps.SymbolPath.CIRCLE,
						scale: 13,
						fillColor: 'H' === s.num ? '#16232f' : '#e8681a',
						fillOpacity: 1,
						strokeColor: '#ffffff',
						strokeWeight: 2
					}
				} );
			} );
			if ( path.length > 1 ) {
				new maps.Polyline( { path: path, map: map, strokeColor: '#0f766e', strokeOpacity: 0.85, strokeWeight: 4 } );
				map.fitBounds( bounds, 40 );
			} else {
				map.setCenter( path[ 0 ] );
				map.setZoom( 12 );
			}
		} );
	}

	if ( cfg.google ) {
		window.mtyouRouteMapGoogle = google;
		google();
	} else {
		leaflet();
	}
}() );
