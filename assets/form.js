( function () {
	'use strict';

	const config = window.ezzbk;
	if ( ! config ) {
		return;
	}
	const texts = config.texts;

	// The REST address can already hold a query string when permalinks are off.
	function endpoint( path, args ) {
		const url = new URL( config.root + path, window.location.href );
		if ( url.searchParams.has( 'rest_route' ) ) {
			url.searchParams.set( 'rest_route', '/ezz-clinic-booking/v1/' + path );
		}
		Object.entries( args || {} ).forEach( ( [ key, value ] ) => url.searchParams.set( key, value ) );
		return url;
	}

	function label( time ) {
		const [ hours, minutes ] = time.split( ':' ).map( Number );
		return new Date( 2000, 0, 1, hours, minutes ).toLocaleTimeString( config.locale, { hour: 'numeric', minute: '2-digit' } );
	}

	document.querySelectorAll( 'form.ezzbk' ).forEach( ( form ) => {
		const times = form.querySelector( '.ezzbk__times' );
		const hint = form.querySelector( '.ezzbk__hint' );
		const slots = form.querySelector( '.ezzbk__slots' );
		const message = form.querySelector( '.ezzbk__message' );
		const button = form.querySelector( 'button[type="submit"]' );
		let latest = 0;

		function say( text, ok ) {
			message.textContent = text;
			message.classList.toggle( 'is-success', !! ok );
		}

		async function loadTimes() {
			const request = ++latest;
			slots.replaceChildren();
			times.hidden = ! form.elements.date.value;
			if ( times.hidden ) {
				return;
			}
			hint.textContent = texts.loading;
			try {
				const response = await fetch( endpoint( 'times', { date: form.elements.date.value } ), { credentials: 'omit' } );
				if ( ! response.ok ) {
					throw new Error( response.status );
				}
				const list = ( await response.json() ).times;
				if ( request !== latest ) {
					return;
				}
				hint.textContent = list.length ? '' : texts.none;
				list.forEach( ( time ) => {
					const item = document.createElement( 'label' );
					const input = document.createElement( 'input' );
					const text = document.createElement( 'span' );
					input.type = 'radio';
					input.name = 'time';
					input.value = time;
					text.textContent = label( time );
					item.append( input, text );
					slots.append( item );
				} );
			} catch ( error ) {
				if ( request === latest ) {
					hint.textContent = texts.error;
				}
			}
		}

		function firstProblem( data ) {
			if ( ! data.name.trim() ) {
				return 'name';
			}
			if ( ! data.phone.trim() ) {
				return 'phone';
			}
			if ( form.elements.service && ! data.service ) {
				return 'service';
			}
			return data.date && data.time ? '' : 'time';
		}

		function fail( code ) {
			say( texts[ code ] || texts.error );
			const field = 'time' === code || 'taken' === code ? form.elements.date : form.elements[ code ];
			if ( field && field.focus ) {
				field.focus();
			}
		}

		form.addEventListener( 'input', () => say( '' ) );
		form.elements.date.addEventListener( 'change', loadTimes );
		if ( form.elements.date.value ) {
			loadTimes();
		}

		form.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();
			const data = Object.fromEntries( new FormData( form ) );
			const problem = firstProblem( data );
			if ( problem ) {
				fail( problem );
				return;
			}

			button.disabled = true;
			say( texts.sending, true );
			try {
				const response = await fetch( endpoint( 'bookings' ), {
					method: 'POST',
					credentials: 'omit',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify( data ),
				} );
				if ( response.ok ) {
					form.reset();
					loadTimes();
					say( texts.success, true );
					message.focus();
				} else {
					const code = ( await response.json() ).code;
					fail( code );
					if ( 'taken' === code ) {
						loadTimes();
					}
				}
			} catch ( error ) {
				fail( 'error' );
			} finally {
				button.disabled = false;
			}
		} );
	} );
}() );
