/**
 * Mobile to You admin screens: settings rows, Google address picker,
 * rescheduling, and the Google drive time test.
 */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var cfg = window.mtyouAdmin || {};

	function qs( sel, root ) {
		return ( root || document ).querySelector( sel );
	}

	function qsa( sel, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) );
	}

	/* ---------- Repeating rows (services, area days) ---------- */

	document.addEventListener( 'click', function ( ev ) {
		var add = ev.target.closest( '.mtyou-add-row' );
		if ( add ) {
			var tpl = document.getElementById( add.getAttribute( 'data-template' ) );
			var body = qs( add.getAttribute( 'data-target' ) );
			if ( tpl && body ) {
				var html = tpl.innerHTML.replace( /__i__/g, 'n' + Date.now() );
				body.insertAdjacentHTML( 'beforeend', html );
				var first = body.lastElementChild && body.lastElementChild.querySelector( 'input[type="text"]' );
				if ( first ) {
					first.focus();
				}
			}
			return;
		}
		var remove = ev.target.closest( '.mtyou-remove-row' );
		if ( remove ) {
			var row = remove.closest( '.mtyou-repeat-item' );
			if ( row ) {
				row.parentNode.removeChild( row );
			}
		}
	} );

	/* ---------- Google address picker in settings ---------- */

	function setupPlaces() {
		var boxes = qsa( '.mtyou-places' );
		if ( ! boxes.length || ! window.google || ! google.maps || ! google.maps.importLibrary ) {
			return;
		}
		google.maps.importLibrary( 'places' ).then( function ( lib ) {
			boxes.forEach( function ( box ) {
				var prefix = box.getAttribute( 'data-prefix' );
				var text = qs( '.mtyou-place-text[data-prefix="' + prefix + '"]' );
				var lat = qs( '.mtyou-lat[data-prefix="' + prefix + '"]' );
				var lng = qs( '.mtyou-lng[data-prefix="' + prefix + '"]' );
				var zip = qs( '#' + prefix + '_zip' );
				var ac = new lib.PlaceAutocompleteElement( { includedRegionCodes: [ 'us' ] } );
				ac.setAttribute( 'aria-label', __( 'Search for the address', 'mobile-to-you-booking' ) );
				box.appendChild( ac );

				var use = function ( place ) {
					place.fetchFields( { fields: [ 'formattedAddress', 'location', 'addressComponents' ] } ).then( function () {
						if ( text ) {
							text.value = String( place.formattedAddress || '' ).replace( /,\s*USA$/, '' );
						}
						if ( place.location ) {
							lat.value = place.location.lat();
							lng.value = place.location.lng();
						}
						( place.addressComponents || [] ).forEach( function ( c ) {
							if ( zip && c.types && c.types.indexOf( 'postal_code' ) !== -1 ) {
								zip.value = String( c.longText || c.shortText || '' ).slice( 0, 5 );
							}
						} );
					} );
				};
				ac.addEventListener( 'gmp-select', function ( e ) {
					if ( e.placePrediction ) {
						use( e.placePrediction.toPlace() );
					}
				} );
				ac.addEventListener( 'gmp-placeselect', function ( e ) {
					if ( e.place ) {
						use( e.place );
					}
				} );
				// Typing the address by hand means the saved map point no longer matches.
				if ( text ) {
					text.addEventListener( 'input', function () {
						lat.value = '';
						lng.value = '';
					} );
				}
			} );
		} );
	}

	window.mtyouGoogleReady = function () {
		setupPlaces();
		if ( window.mtyouRouteMapGoogle ) {
			window.mtyouRouteMapGoogle();
		}
	};

	/* ---------- Reschedule from the bookings list ---------- */

	document.addEventListener( 'click', function ( ev ) {
		var toggle = ev.target.closest( '.mtyou-reschedule-toggle' );
		if ( toggle ) {
			var row = document.getElementById( toggle.getAttribute( 'aria-controls' ) );
			var open = row.hasAttribute( 'hidden' );
			if ( open ) {
				row.removeAttribute( 'hidden' );
			} else {
				row.setAttribute( 'hidden', '' );
			}
			toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			return;
		}

		var load = ev.target.closest( '.mtyou-rs-load' );
		if ( load ) {
			loadSlots( load.closest( '.mtyou-rs' ) );
			return;
		}

		var pick = ev.target.closest( '.mtyou-rs-slot' );
		if ( pick ) {
			var wrap = pick.closest( '.mtyou-rs' );
			qsa( '.mtyou-rs-slot', wrap ).forEach( function ( b ) {
				b.classList.remove( 'is-on' );
				b.setAttribute( 'aria-pressed', 'false' );
			} );
			pick.classList.add( 'is-on' );
			pick.setAttribute( 'aria-pressed', 'true' );
			wrap.setAttribute( 'data-time', pick.getAttribute( 'data-time' ) );
			return;
		}

		var save = ev.target.closest( '.mtyou-rs-save' );
		if ( save ) {
			saveReschedule( save.closest( '.mtyou-rs' ) );
		}
	} );

	document.addEventListener( 'submit', function ( ev ) {
		if ( ev.target.classList && ev.target.classList.contains( 'mtyou-cancel-form' ) ) {
			// eslint-disable-next-line no-alert
			if ( ! window.confirm( __( 'Cancel this booking?', 'mobile-to-you-booking' ) ) ) {
				ev.preventDefault();
			}
		}
	} );

	function loadSlots( wrap ) {
		var box = qs( '.mtyou-rs-slots', wrap );
		var date = qs( '.mtyou-rs-date', wrap ).value;
		wrap.removeAttribute( 'data-time' );
		box.textContent = __( 'Finding times that fit the route...', 'mobile-to-you-booking' );
		wp.apiFetch( {
			path: '/mobile-to-you/v1/admin/slots',
			method: 'POST',
			data: { booking_id: wrap.getAttribute( 'data-booking' ), date: date }
		} ).then( function ( res ) {
			box.innerHTML = '';
			if ( ! res.working ) {
				box.textContent = __( 'That is not a working day. Use "Any time" to place the visit anyway.', 'mobile-to-you-booking' );
				return;
			}
			if ( ! res.slots.length ) {
				box.textContent = __( 'No times fit the route that day. Use "Any time" to place the visit anyway.', 'mobile-to-you-booking' );
				return;
			}
			res.slots.forEach( function ( slot ) {
				var b = document.createElement( 'button' );
				b.type = 'button';
				b.className = 'mtyou-rs-slot' + ( slot.best ? ' is-best' : '' );
				b.setAttribute( 'data-time', slot.time );
				b.setAttribute( 'aria-pressed', 'false' );
				/* translators: 1: time, 2: minutes of driving */
				b.title = sprintf( __( '%1$s, %2$d min drive in', 'mobile-to-you-booking' ), slot.label, slot.drive_in );
				b.textContent = slot.label + ( slot.best ? ' · ' + __( 'Best fit', 'mobile-to-you-booking' ) : '' );
				box.appendChild( b );
			} );
		} ).catch( function ( err ) {
			box.textContent = err.message || __( 'Something went wrong.', 'mobile-to-you-booking' );
		} );
	}

	function saveReschedule( wrap ) {
		var msg = qs( '.mtyou-rs-msg', wrap );
		var force = qs( '.mtyou-rs-force', wrap ).checked;
		var time = force ? qs( '.mtyou-rs-time', wrap ).value : wrap.getAttribute( 'data-time' );
		if ( ! time ) {
			msg.textContent = __( 'Pick a time first.', 'mobile-to-you-booking' );
			return;
		}
		msg.textContent = __( 'Saving...', 'mobile-to-you-booking' );
		wp.apiFetch( {
			path: '/mobile-to-you/v1/admin/reschedule',
			method: 'POST',
			data: {
				booking_id: wrap.getAttribute( 'data-booking' ),
				date: qs( '.mtyou-rs-date', wrap ).value,
				time: time.slice( 0, 5 ),
				force: force,
				notify: qs( '.mtyou-rs-notify', wrap ).checked
			}
		} ).then( function () {
			msg.textContent = __( 'Saved. Reloading...', 'mobile-to-you-booking' );
			window.location.reload();
		} ).catch( function ( err ) {
			msg.textContent = err.message || __( 'Something went wrong.', 'mobile-to-you-booking' );
		} );
	}

	/* ---------- Google test ---------- */

	var testBtn = document.getElementById( 'mtyou-test-btn' );
	if ( testBtn ) {
		testBtn.addEventListener( 'click', function () {
			var out = document.getElementById( 'mtyou-test-msg' );
			out.textContent = __( 'Asking Google...', 'mobile-to-you-booking' );
			wp.apiFetch( {
				path: '/mobile-to-you/v1/admin/test-google',
				method: 'POST',
				data: { zip: document.getElementById( 'mtyou-test-zip' ).value }
			} ).then( function ( res ) {
				out.textContent = res.message;
			} ).catch( function ( err ) {
				out.textContent = err.message || __( 'Something went wrong.', 'mobile-to-you-booking' );
			} );
		} );
	}

	if ( cfg.google && window.google && window.google.maps && window.google.maps.importLibrary ) {
		window.mtyouGoogleReady();
	}
}() );
