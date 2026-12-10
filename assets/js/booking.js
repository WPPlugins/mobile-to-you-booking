/**
 * Mobile to You booking form.
 *
 * Builds the customer booking flow inside each .mtyou container:
 * address or ZIP first, then service, then a drive-time-safe time, then details.
 * Also handles the private "change or cancel" link from the confirmation email.
 */
( function () {
	'use strict';

	var __ = window.wp && window.wp.i18n ? window.wp.i18n.__ : function ( s ) { return s; };
	var sprintf = window.wp && window.wp.i18n ? window.wp.i18n.sprintf : function ( s ) { return s; };

	var googleState = 'waiting';
	var googleWaiters = [];

	window.mtyouGoogleReady = function () {
		googleState = 'ready';
		googleWaiters.splice( 0 ).forEach( function ( fn ) { fn(); } );
	};
	// Google calls this when the key is rejected. Fall back to ZIP entry.
	window.gm_authFailure = function () {
		googleState = 'failed';
		googleWaiters.splice( 0 ).forEach( function ( fn ) { fn(); } );
	};

	function whenGoogle( fn ) {
		if ( 'waiting' !== googleState ) {
			fn();
		} else {
			googleWaiters.push( fn );
		}
	}

	/* ---------- Small DOM helper ---------- */

	function h( tag, attrs ) {
		var node = document.createElement( tag );
		var children = Array.prototype.slice.call( arguments, 2 );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			var val = attrs[ key ];
			if ( null === val || undefined === val || false === val ) {
				return;
			}
			if ( 'on' === key.slice( 0, 2 ) ) {
				node.addEventListener( key.slice( 2 ).toLowerCase(), val );
			} else if ( 'class' === key ) {
				node.className = val;
			} else if ( 'value' === key ) {
				node.value = val;
			} else {
				node.setAttribute( key, true === val ? '' : val );
			}
		} );
		append( node, children );
		return node;
	}

	function append( node, children ) {
		children.forEach( function ( child ) {
			if ( null === child || undefined === child || false === child ) {
				return;
			}
			if ( Array.isArray( child ) ) {
				append( node, child );
			} else if ( 'object' === typeof child ) {
				node.appendChild( child );
			} else {
				node.appendChild( document.createTextNode( String( child ) ) );
			}
		} );
	}

	function minutesLabel( n ) {
		/* translators: %d: number of minutes */
		return sprintf( __( '%d min', 'mobile-to-you-booking' ), n );
	}

	/* ---------- One booking widget ---------- */

	function Widget( root ) {
		this.root = root;
		this.cfg = JSON.parse( root.getAttribute( 'data-mtyou' ) || '{}' );
		this.seq = 0;
		this.acNode = null;
		this.useGoogle = !! this.cfg.google;
		this.state = {
			mode: this.cfg.house ? ( this.cfg.shop ? null : 'house' ) : 'shop',
			zip: '',
			address: '',
			lat: null,
			lng: null,
			fullAddress: false,
			checking: false,
			area: null,
			service: null,
			dateIndex: -1,
			dateLimit: 14,
			slots: null,
			loadingSlots: false,
			time: null,
			name: '',
			phone: '',
			email: '',
			street: '',
			website: '',
			sending: false,
			error: '',
			done: null,
			manage: null,
			manageView: 'summary'
		};

		this.live = h( 'div', { class: 'mtyou-live', 'aria-live': 'polite', role: 'status' } );
		this.body = h( 'div', { class: 'mtyou-body' } );
		root.innerHTML = '';
		root.appendChild( this.body );
		root.appendChild( this.live );

		if ( this.cfg.token ) {
			this.loadManage();
		} else {
			if ( 'shop' === this.state.mode ) {
				this.check();
			}
			this.render();
		}
	}

	Widget.prototype.set = function ( patch, focusSel ) {
		var self = this;
		Object.keys( patch ).forEach( function ( k ) { self.state[ k ] = patch[ k ]; } );
		this.render();
		if ( focusSel ) {
			var el = this.body.querySelector( focusSel );
			if ( el ) {
				el.focus();
			}
		}
	};

	Widget.prototype.say = function ( text ) {
		this.live.textContent = text;
	};

	Widget.prototype.api = function ( path, data ) {
		return fetch( this.cfg.rest + path, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( data || {} ),
			credentials: 'same-origin'
		} ).then( function ( res ) {
			return res.json().catch( function () { return {}; } ).then( function ( json ) {
				if ( ! res.ok ) {
					throw new Error( json && json.message ? json.message : __( 'Something went wrong. Please try again.', 'mobile-to-you-booking' ) );
				}
				return json;
			} );
		} );
	};

	Widget.prototype.locationData = function () {
		var s = this.state;
		return {
			mode: s.mode,
			zip: s.zip,
			lat: s.lat,
			lng: s.lng,
			address: s.fullAddress ? s.address : s.street
		};
	};

	/* ---------- Actions ---------- */

	Widget.prototype.pickMode = function ( mode ) {
		this.seq++;
		this.set( {
			mode: mode, area: null, service: null, dateIndex: -1, slots: null, time: null, error: ''
		} );
		if ( 'shop' === mode ) {
			this.check();
		}
	};

	Widget.prototype.check = function () {
		var self = this;
		var s = this.state;
		if ( 'house' === s.mode && ! /^\d{5}$/.test( s.zip ) ) {
			this.set( { error: __( 'Please enter a 5 digit ZIP code.', 'mobile-to-you-booking' ) } );
			return;
		}
		var seq = ++this.seq;
		this.set( { checking: true, error: '', area: null, service: null, dateIndex: -1, slots: null, time: null } );
		this.api( 'check', this.locationData() ).then( function ( res ) {
			if ( seq !== self.seq ) {
				return;
			}
			self.set( { checking: false, area: res }, res.ok ? '#mtyou-h-service' : '.mtyou-outside' );
			self.say( res.ok ? __( 'Good news, we come to your area. Pick a service.', 'mobile-to-you-booking' ) : res.message );
		} ).catch( function ( err ) {
			if ( seq === self.seq ) {
				self.set( { checking: false, error: err.message } );
			}
		} );
	};

	Widget.prototype.pickService = function ( service ) {
		this.seq++;
		var first = this.state.area && this.state.area.dates.length ? 0 : -1;
		this.set( { service: service, dateIndex: first, slots: null, time: null, error: '' }, '#mtyou-h-time' );
		if ( first >= 0 ) {
			this.loadSlots();
		}
	};

	Widget.prototype.pickDate = function ( index ) {
		this.set( { dateIndex: index, slots: null, time: null, error: '' } );
		this.loadSlots();
	};

	Widget.prototype.currentDates = function () {
		if ( this.state.manage ) {
			return this.state.manage.dates || [];
		}
		return this.state.area ? this.state.area.dates : [];
	};

	Widget.prototype.loadSlots = function () {
		var self = this;
		var s = this.state;
		var dates = this.currentDates();
		var date = dates[ s.dateIndex ] ? dates[ s.dateIndex ].date : '';
		if ( ! date ) {
			return;
		}
		var seq = ++this.seq;
		var req;
		if ( s.manage ) {
			req = this.api( 'manage/slots', { token: this.cfg.token, date: date } );
		} else {
			var data = this.locationData();
			data.service_id = s.service.id;
			data.date = date;
			req = this.api( 'slots', data );
		}
		this.set( { loadingSlots: true } );
		req.then( function ( res ) {
			if ( seq !== self.seq ) {
				return;
			}
			self.set( { loadingSlots: false, slots: res.slots } );
			self.say( res.slots.length
				/* translators: %d: number of times */
				? sprintf( __( '%d times available.', 'mobile-to-you-booking' ), res.slots.length )
				: __( 'No open times this day. Please try another day.', 'mobile-to-you-booking' ) );
		} ).catch( function ( err ) {
			if ( seq === self.seq ) {
				self.set( { loadingSlots: false, slots: [], error: err.message } );
			}
		} );
	};

	Widget.prototype.pickTime = function ( slot ) {
		if ( this.state.manage ) {
			this.set( { time: slot, error: '' }, '#mtyou-confirm-move' );
		} else {
			this.set( { time: slot, error: '' }, '#mtyou-h-details' );
		}
	};

	Widget.prototype.book = function ( ev ) {
		ev.preventDefault();
		var self = this;
		var s = this.state;
		if ( s.sending ) {
			return;
		}
		var dates = this.currentDates();
		var data = this.locationData();
		data.service_id = s.service.id;
		data.date = dates[ s.dateIndex ].date;
		data.time = s.time.time;
		data.name = s.name;
		data.phone = s.phone;
		data.email = s.email;
		data.website = s.website;
		data.page_id = this.cfg.pageId;
		this.set( { sending: true, error: '' } );
		this.api( 'book', data ).then( function ( res ) {
			self.set( { sending: false, done: res.summary }, '#mtyou-h-done' );
			self.say( __( 'You are booked.', 'mobile-to-you-booking' ) );
		} ).catch( function ( err ) {
			self.set( { sending: false, error: err.message }, '.mtyou-error' );
			if ( /taken/i.test( err.message ) ) {
				self.set( { time: null } );
				self.loadSlots();
			}
		} );
	};

	/* ---------- Manage (change or cancel) ---------- */

	Widget.prototype.loadManage = function () {
		var self = this;
		this.body.innerHTML = '';
		this.body.appendChild( h( 'p', { class: 'mtyou-muted' }, __( 'Loading your booking...', 'mobile-to-you-booking' ) ) );
		this.api( 'manage', { token: this.cfg.token } ).then( function ( res ) {
			self.set( { manage: res, manageView: 'summary' } );
		} ).catch( function ( err ) {
			self.set( { manage: { error: err.message } } );
		} );
	};

	Widget.prototype.cancelVisit = function () {
		var self = this;
		this.set( { sending: true, error: '' } );
		this.api( 'manage/cancel', { token: this.cfg.token } ).then( function ( res ) {
			self.state.manage.summary = res.summary;
			self.state.manage.can_change = false;
			self.set( { sending: false, manageView: 'cancelled' }, '#mtyou-h-done' );
			self.say( __( 'Your visit is cancelled.', 'mobile-to-you-booking' ) );
		} ).catch( function ( err ) {
			self.set( { sending: false, error: err.message } );
		} );
	};

	Widget.prototype.moveVisit = function () {
		var self = this;
		var s = this.state;
		var date = this.currentDates()[ s.dateIndex ].date;
		this.set( { sending: true, error: '' } );
		this.api( 'manage/reschedule', { token: this.cfg.token, date: date, time: s.time.time } ).then( function ( res ) {
			self.state.manage.summary = res.summary;
			self.set( { sending: false, manageView: 'moved', time: null, slots: null, dateIndex: -1 }, '#mtyou-h-done' );
			self.say( __( 'Your visit has a new time.', 'mobile-to-you-booking' ) );
		} ).catch( function ( err ) {
			self.set( { sending: false, error: err.message } );
			if ( /taken/i.test( err.message ) ) {
				self.set( { time: null } );
				self.loadSlots();
			}
		} );
	};

	/* ---------- Rendering ---------- */

	Widget.prototype.render = function () {
		var s = this.state;
		this.body.innerHTML = '';
		var card = h( 'div', { class: 'mtyou-card' } );
		this.body.appendChild( card );

		if ( s.manage ) {
			this.renderManage( card );
			return;
		}
		if ( s.done ) {
			this.renderDone( card );
			return;
		}

		var step = 1;
		if ( this.cfg.business ) {
			card.appendChild( h( 'p', { class: 'mtyou-eyebrow' }, this.cfg.business ) );
		}

		card.appendChild( this.renderWhere( step++ ) );

		if ( s.area && s.area.ok ) {
			card.appendChild( this.renderServices( step++ ) );
		}
		if ( s.service ) {
			card.appendChild( this.renderTimes( step++ ) );
		}
		if ( s.time ) {
			card.appendChild( this.renderDetails( step++ ) );
		}
		if ( s.error ) {
			card.appendChild( h( 'div', { class: 'mtyou-error', role: 'alert', tabindex: '-1' }, s.error ) );
		}
	};

	Widget.prototype.renderWhere = function ( n ) {
		var self = this;
		var s = this.state;
		var sec = h( 'section', { class: 'mtyou-step' } );
		/* translators: %d: step number */
		sec.appendChild( h( 'h2', { class: 'mtyou-h' }, sprintf( __( '%d. Where should we meet?', 'mobile-to-you-booking' ), n ) ) );

		if ( this.cfg.house && this.cfg.shop ) {
			sec.appendChild( h( 'div', { class: 'mtyou-choices', role: 'group', 'aria-label': __( 'Where the visit happens', 'mobile-to-you-booking' ) },
				h( 'button', { type: 'button', class: 'mtyou-choice' + ( 'house' === s.mode ? ' is-on' : '' ), 'aria-pressed': 'house' === s.mode ? 'true' : 'false', onClick: function () { self.pickMode( 'house' ); } },
					h( 'strong', null, __( 'Come to me', 'mobile-to-you-booking' ) ),
					h( 'span', null, __( 'We visit your home or workplace', 'mobile-to-you-booking' ) )
				),
				h( 'button', { type: 'button', class: 'mtyou-choice' + ( 'shop' === s.mode ? ' is-on' : '' ), 'aria-pressed': 'shop' === s.mode ? 'true' : 'false', onClick: function () { self.pickMode( 'shop' ); } },
					h( 'strong', null, __( 'I\'ll come to the shop', 'mobile-to-you-booking' ) ),
					h( 'span', null, this.cfg.shopText || __( 'Visit our shop', 'mobile-to-you-booking' ) )
				)
			) );
		}

		if ( 'house' === s.mode ) {
			sec.appendChild( this.renderAddressInput() );
		} else if ( 'shop' === s.mode && s.checking ) {
			sec.appendChild( h( 'p', { class: 'mtyou-muted' }, __( 'Loading...', 'mobile-to-you-booking' ) ) );
		}

		if ( s.area && ! s.area.ok ) {
			var box = h( 'div', { class: 'mtyou-outside', tabindex: '-1' },
				h( 'strong', null, s.area.message )
			);
			if ( s.area.shop && 'shop' !== s.mode ) {
				box.appendChild( h( 'p', null, __( 'You are welcome to visit our shop instead.', 'mobile-to-you-booking' ) ) );
				box.appendChild( h( 'button', { type: 'button', class: 'mtyou-btn mtyou-btn-secondary', onClick: function () { self.pickMode( 'shop' ); } }, __( 'Book at the shop', 'mobile-to-you-booking' ) ) );
			}
			sec.appendChild( box );
		}
		if ( s.area && s.area.ok && s.area.note ) {
			sec.appendChild( h( 'p', { class: 'mtyou-note' }, s.area.note ) );
		}
		return sec;
	};

	Widget.prototype.renderAddressInput = function () {
		var self = this;
		var s = this.state;
		var wrap = h( 'div', { class: 'mtyou-where' } );

		if ( this.useGoogle && 'failed' !== googleState ) {
			wrap.appendChild( h( 'label', { class: 'mtyou-label', for: 'mtyou-ac' }, __( 'Your street address', 'mobile-to-you-booking' ) ) );
			if ( ! this.acNode ) {
				this.acNode = h( 'div', { class: 'mtyou-ac', id: 'mtyou-ac-wrap' }, h( 'p', { class: 'mtyou-muted' }, __( 'Loading address search...', 'mobile-to-you-booking' ) ) );
				whenGoogle( function () { self.buildAutocomplete(); } );
			}
			wrap.appendChild( this.acNode );
			if ( s.fullAddress && s.address ) {
				/* translators: %s: street address */
				wrap.appendChild( h( 'p', { class: 'mtyou-muted' }, sprintf( __( 'Checking: %s', 'mobile-to-you-booking' ), s.address ) ) );
			}
			if ( s.checking ) {
				wrap.appendChild( h( 'p', { class: 'mtyou-muted' }, __( 'Checking your address...', 'mobile-to-you-booking' ) ) );
			}
			return wrap;
		}

		var form = h( 'form', { class: 'mtyou-zip-row', onSubmit: function ( ev ) { ev.preventDefault(); self.check(); } },
			h( 'div', { class: 'mtyou-field' },
				h( 'label', { class: 'mtyou-label', for: 'mtyou-zip' }, __( 'Your ZIP code', 'mobile-to-you-booking' ) ),
				h( 'input', {
					id: 'mtyou-zip', type: 'text', inputmode: 'numeric', autocomplete: 'postal-code', maxlength: '5', pattern: '[0-9]{5}', required: true,
					class: 'mtyou-input', value: s.zip,
					onInput: function ( ev ) { self.state.zip = ev.target.value.replace( /\D/g, '' ).slice( 0, 5 ); }
				} )
			),
			h( 'button', { type: 'submit', class: 'mtyou-btn', disabled: s.checking }, s.checking ? __( 'Checking...', 'mobile-to-you-booking' ) : __( 'Check my area', 'mobile-to-you-booking' ) )
		);
		wrap.appendChild( form );
		return wrap;
	};

	Widget.prototype.buildAutocomplete = function () {
		var self = this;
		if ( 'ready' !== googleState || ! window.google || ! google.maps || ! google.maps.importLibrary ) {
			this.useGoogle = false;
			this.acNode = null;
			this.render();
			return;
		}
		google.maps.importLibrary( 'places' ).then( function ( lib ) {
			var ac = new lib.PlaceAutocompleteElement( { includedRegionCodes: [ 'us' ] } );
			ac.id = 'mtyou-ac';
			ac.setAttribute( 'aria-label', __( 'Your street address', 'mobile-to-you-booking' ) );
			var handle = function ( place ) {
				place.fetchFields( { fields: [ 'formattedAddress', 'location', 'addressComponents' ] } ).then( function () {
					var zip = '';
					( place.addressComponents || [] ).forEach( function ( c ) {
						if ( c.types && c.types.indexOf( 'postal_code' ) !== -1 ) {
							zip = c.longText || c.shortText || '';
						}
					} );
					if ( ! /^\d{5}/.test( zip ) || ! place.location ) {
						self.set( { error: __( 'Please pick a full street address from the list.', 'mobile-to-you-booking' ) } );
						return;
					}
					self.state.zip = zip.slice( 0, 5 );
					self.state.address = String( place.formattedAddress || '' ).replace( /,\s*USA$/, '' );
					self.state.lat = place.location.lat();
					self.state.lng = place.location.lng();
					self.state.fullAddress = true;
					self.check();
				} );
			};
			ac.addEventListener( 'gmp-select', function ( ev ) {
				if ( ev.placePrediction ) {
					handle( ev.placePrediction.toPlace() );
				}
			} );
			ac.addEventListener( 'gmp-placeselect', function ( ev ) {
				if ( ev.place ) {
					handle( ev.place );
				}
			} );
			self.acNode.innerHTML = '';
			self.acNode.appendChild( ac );
		} ).catch( function () {
			self.useGoogle = false;
			self.acNode = null;
			self.render();
		} );
	};

	Widget.prototype.renderServices = function ( n ) {
		var self = this;
		var s = this.state;
		var sec = h( 'section', { class: 'mtyou-step' } );
		/* translators: %d: step number */
		sec.appendChild( h( 'h2', { class: 'mtyou-h', id: 'mtyou-h-service', tabindex: '-1' }, sprintf( __( '%d. Pick a service', 'mobile-to-you-booking' ), n ) ) );
		var list = h( 'div', { class: 'mtyou-services' } );
		( s.area.services || [] ).forEach( function ( svc ) {
			var on = s.service && s.service.id === svc.id;
			list.appendChild( h( 'button', {
				type: 'button', class: 'mtyou-service' + ( on ? ' is-on' : '' ), 'aria-pressed': on ? 'true' : 'false',
				onClick: function () { self.pickService( svc ); }
			},
				h( 'strong', null, svc.name ),
				h( 'span', null, minutesLabel( svc.duration ) + ( svc.price ? ' · ' + svc.price : '' ) )
			) );
		} );
		sec.appendChild( list );
		return sec;
	};

	Widget.prototype.renderDateStrip = function () {
		var self = this;
		var s = this.state;
		var dates = this.currentDates();
		var strip = h( 'div', { class: 'mtyou-dates', role: 'group', 'aria-label': __( 'Pick a day', 'mobile-to-you-booking' ) } );
		dates.slice( 0, s.dateLimit ).forEach( function ( d, i ) {
			var on = i === s.dateIndex;
			strip.appendChild( h( 'button', {
				type: 'button', class: 'mtyou-date' + ( on ? ' is-on' : '' ), 'aria-pressed': on ? 'true' : 'false', 'aria-label': d.label,
				onClick: function () { self.pickDate( i ); }
			},
				h( 'span', { class: 'mtyou-date-wd' }, d.weekday ),
				h( 'strong', null, d.day ),
				h( 'span', { class: 'mtyou-date-m' }, d.month )
			) );
		} );
		if ( dates.length > s.dateLimit ) {
			strip.appendChild( h( 'button', { type: 'button', class: 'mtyou-date mtyou-date-more', onClick: function () { self.set( { dateLimit: s.dateLimit + 14 } ); } }, __( 'More days', 'mobile-to-you-booking' ) ) );
		}
		return strip;
	};

	Widget.prototype.renderSlots = function () {
		var self = this;
		var s = this.state;
		if ( s.loadingSlots ) {
			return h( 'p', { class: 'mtyou-muted' }, __( 'Finding times that fit the route...', 'mobile-to-you-booking' ) );
		}
		if ( ! s.slots ) {
			return null;
		}
		if ( ! s.slots.length ) {
			return h( 'div', { class: 'mtyou-info' }, __( 'No open times this day. Please try another day.', 'mobile-to-you-booking' ) );
		}
		var grid = h( 'div', { class: 'mtyou-slots' } );
		s.slots.forEach( function ( slot ) {
			var on = s.time && s.time.time === slot.time;
			var cls = 'mtyou-slot' + ( slot.best ? ' is-best' : '' ) + ( on ? ' is-on' : '' );
			grid.appendChild( h( 'button', {
				type: 'button', class: cls, 'aria-pressed': on ? 'true' : 'false',
				'aria-label': slot.best ? slot.label + ', ' + __( 'best fit', 'mobile-to-you-booking' ) : slot.label,
				onClick: function () { self.pickTime( slot ); }
			},
				h( 'span', null, slot.label ),
				slot.best ? h( 'small', null, __( 'Best fit', 'mobile-to-you-booking' ) ) : null
			) );
		} );
		var wrap = h( 'div', null, grid );
		if ( s.slots.some( function ( x ) { return x.best; } ) ) {
			wrap.appendChild( h( 'p', { class: 'mtyou-muted mtyou-small' }, __( 'Best fit is the time that fits our route most smoothly. Any time shown works.', 'mobile-to-you-booking' ) ) );
		}
		return wrap;
	};

	Widget.prototype.renderTimes = function ( n ) {
		var s = this.state;
		var sec = h( 'section', { class: 'mtyou-step' } );
		/* translators: %d: step number */
		sec.appendChild( h( 'h2', { class: 'mtyou-h', id: 'mtyou-h-time', tabindex: '-1' }, sprintf( __( '%d. Pick a day and time', 'mobile-to-you-booking' ), n ) ) );
		if ( ! this.currentDates().length ) {
			sec.appendChild( h( 'div', { class: 'mtyou-info' }, __( 'There are no open days to book right now. Please check back soon.', 'mobile-to-you-booking' ) ) );
			return sec;
		}
		sec.appendChild( h( 'p', { class: 'mtyou-muted' }, 'shop' === s.mode
			? __( 'Times at our shop.', 'mobile-to-you-booking' )
			: __( 'Only times we can get to you on time are shown.', 'mobile-to-you-booking' ) ) );
		sec.appendChild( this.renderDateStrip() );
		append( sec, [ this.renderSlots() ] );
		return sec;
	};

	Widget.prototype.renderDetails = function ( n ) {
		var self = this;
		var s = this.state;
		var dates = this.currentDates();
		var sec = h( 'section', { class: 'mtyou-step' } );
		/* translators: %d: step number */
		sec.appendChild( h( 'h2', { class: 'mtyou-h', id: 'mtyou-h-details', tabindex: '-1' }, sprintf( __( '%d. Your details', 'mobile-to-you-booking' ), n ) ) );

		var where = 'shop' === s.mode ? ( this.cfg.shopText || __( 'Our shop', 'mobile-to-you-booking' ) ) : ( s.fullAddress ? s.address : '' );
		sec.appendChild( h( 'div', { class: 'mtyou-summary' },
			h( 'strong', null, s.service.name ),
			h( 'span', null, dates[ s.dateIndex ].label + ', ' + s.time.label ),
			where ? h( 'span', null, where ) : null
		) );

		function field( id, label, type, key, auto, extra ) {
			var attrs = {
				id: id, type: type, class: 'mtyou-input', required: true, autocomplete: auto, value: s[ key ],
				onInput: function ( ev ) { self.state[ key ] = ev.target.value; }
			};
			Object.keys( extra || {} ).forEach( function ( k ) { attrs[ k ] = extra[ k ]; } );
			return h( 'div', { class: 'mtyou-field' },
				h( 'label', { class: 'mtyou-label', for: id }, label ),
				h( 'input', attrs )
			);
		}

		var form = h( 'form', { class: 'mtyou-form', onSubmit: function ( ev ) { self.book( ev ); } },
			field( 'mtyou-name', __( 'Name', 'mobile-to-you-booking' ), 'text', 'name', 'name' ),
			field( 'mtyou-phone', __( 'Phone', 'mobile-to-you-booking' ), 'tel', 'phone', 'tel' ),
			field( 'mtyou-email', __( 'Email', 'mobile-to-you-booking' ), 'email', 'email', 'email' ),
			'house' === s.mode && ! s.fullAddress
				/* translators: %s: ZIP code */
				? field( 'mtyou-street', sprintf( __( 'Street address (ZIP %s)', 'mobile-to-you-booking' ), s.zip ), 'text', 'street', 'street-address' )
				: null,
			h( 'div', { class: 'mtyou-hp', 'aria-hidden': 'true' },
				h( 'label', { for: 'mtyou-website' }, 'Website' ),
				h( 'input', { id: 'mtyou-website', type: 'text', tabindex: '-1', autocomplete: 'off', onInput: function ( ev ) { self.state.website = ev.target.value; } } )
			),
			h( 'button', { type: 'submit', class: 'mtyou-btn mtyou-btn-wide', disabled: s.sending }, s.sending ? __( 'Booking...', 'mobile-to-you-booking' ) : __( 'Confirm booking', 'mobile-to-you-booking' ) )
		);
		sec.appendChild( form );
		return sec;
	};

	Widget.prototype.renderSummaryBox = function ( sum ) {
		return h( 'div', { class: 'mtyou-summary is-good' },
			h( 'strong', null, sum.service + ( sum.price ? ' · ' + sum.price : '' ) ),
			h( 'span', null, sum.date + ', ' + sum.time ),
			h( 'span', null, sum.where )
		);
	};

	Widget.prototype.renderDone = function ( card ) {
		var s = this.state;
		card.appendChild( h( 'h2', { class: 'mtyou-h', id: 'mtyou-h-done', tabindex: '-1' }, __( 'You\'re booked!', 'mobile-to-you-booking' ) ) );
		card.appendChild( this.renderSummaryBox( s.done ) );
		/* translators: %s: email address */
		card.appendChild( h( 'p', null, sprintf( __( 'We sent a confirmation to %s with a calendar file and a link to change or cancel.', 'mobile-to-you-booking' ), s.email ) ) );
	};

	Widget.prototype.renderManage = function ( card ) {
		var self = this;
		var s = this.state;
		var m = s.manage;

		if ( m.error ) {
			card.appendChild( h( 'div', { class: 'mtyou-error', role: 'alert' }, m.error ) );
			return;
		}

		if ( 'cancelled' === s.manageView || 'cancelled' === m.summary.status ) {
			card.appendChild( h( 'h2', { class: 'mtyou-h', id: 'mtyou-h-done', tabindex: '-1' }, __( 'This visit is cancelled', 'mobile-to-you-booking' ) ) );
			card.appendChild( h( 'p', null, m.summary.service + ', ' + m.summary.date + ', ' + m.summary.time ) );
			if ( 'cancelled' === s.manageView ) {
				card.appendChild( h( 'p', { class: 'mtyou-muted' }, __( 'We emailed you a confirmation.', 'mobile-to-you-booking' ) ) );
			}
			return;
		}

		var title = 'moved' === s.manageView ? __( 'Your visit has a new time', 'mobile-to-you-booking' ) : __( 'Your visit', 'mobile-to-you-booking' );
		card.appendChild( h( 'h2', { class: 'mtyou-h', id: 'mtyou-h-done', tabindex: '-1' }, title ) );
		card.appendChild( this.renderSummaryBox( m.summary ) );

		if ( ! m.can_change ) {
			card.appendChild( h( 'p', null, __( 'It\'s too close to your visit to change it online. Please reply to your confirmation email.', 'mobile-to-you-booking' ) ) );
			return;
		}

		if ( 'summary' === s.manageView || 'moved' === s.manageView ) {
			card.appendChild( h( 'div', { class: 'mtyou-actions' },
				h( 'button', { type: 'button', class: 'mtyou-btn', onClick: function () {
					self.set( { manageView: 'move', dateIndex: m.dates.length ? 0 : -1, slots: null, time: null, error: '' }, '#mtyou-h-time' );
					if ( m.dates.length ) {
						self.loadSlots();
					}
				} }, __( 'Pick a new time', 'mobile-to-you-booking' ) ),
				h( 'button', { type: 'button', class: 'mtyou-btn mtyou-btn-secondary', onClick: function () { self.set( { manageView: 'confirmCancel', error: '' }, '#mtyou-yes-cancel' ); } }, __( 'Cancel visit', 'mobile-to-you-booking' ) )
			) );
		}

		if ( 'confirmCancel' === s.manageView ) {
			card.appendChild( h( 'div', { class: 'mtyou-outside' },
				h( 'strong', null, __( 'Cancel this visit?', 'mobile-to-you-booking' ) ),
				h( 'div', { class: 'mtyou-actions' },
					h( 'button', { type: 'button', id: 'mtyou-yes-cancel', class: 'mtyou-btn mtyou-btn-danger', disabled: s.sending, onClick: function () { self.cancelVisit(); } }, __( 'Yes, cancel my visit', 'mobile-to-you-booking' ) ),
					h( 'button', { type: 'button', class: 'mtyou-btn mtyou-btn-secondary', onClick: function () { self.set( { manageView: 'summary' } ); } }, __( 'Keep it', 'mobile-to-you-booking' ) )
				)
			) );
		}

		if ( 'move' === s.manageView ) {
			var sec = h( 'section', { class: 'mtyou-step' } );
			sec.appendChild( h( 'h3', { class: 'mtyou-h', id: 'mtyou-h-time', tabindex: '-1' }, __( 'Pick a new day and time', 'mobile-to-you-booking' ) ) );
			if ( ! m.dates.length ) {
				sec.appendChild( h( 'div', { class: 'mtyou-info' }, __( 'There are no open days right now. Please reply to your confirmation email.', 'mobile-to-you-booking' ) ) );
			} else {
				sec.appendChild( this.renderDateStrip() );
				append( sec, [ this.renderSlots() ] );
			}
			if ( s.time ) {
				var date = this.currentDates()[ s.dateIndex ];
				sec.appendChild( h( 'div', { class: 'mtyou-actions' },
					h( 'button', { type: 'button', id: 'mtyou-confirm-move', class: 'mtyou-btn', disabled: s.sending, onClick: function () { self.moveVisit(); } },
						/* translators: 1: date, 2: time */
						sprintf( __( 'Move my visit to %1$s, %2$s', 'mobile-to-you-booking' ), date.label, s.time.label ) )
				) );
			}
			sec.appendChild( h( 'button', { type: 'button', class: 'mtyou-link', onClick: function () { self.set( { manageView: 'summary', time: null } ); } }, __( 'Never mind, keep my time', 'mobile-to-you-booking' ) ) );
			card.appendChild( sec );
		}

		if ( s.error ) {
			card.appendChild( h( 'div', { class: 'mtyou-error', role: 'alert' }, s.error ) );
		}
	};

	function boot() {
		// If Google's script is blocked or slow, fall back to ZIP entry.
		setTimeout( function () {
			if ( 'waiting' === googleState ) {
				window.gm_authFailure();
			}
		}, 8000 );
		Array.prototype.forEach.call( document.querySelectorAll( '.mtyou[data-mtyou]' ), function ( root ) {
			if ( ! root.mtyouWidget ) {
				root.mtyouWidget = new Widget( root );
			}
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
