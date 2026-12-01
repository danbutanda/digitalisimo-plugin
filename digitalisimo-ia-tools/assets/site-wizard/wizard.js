/**
 * «Crear mi sitio» (docs/ASSISTANT.md, «Sitio desde cero»): el asistente paso a paso para hacer un sitio desde cero.
 * Sin compilación ni dependencias: `wp.element` (el React de WordPress) y el selector de medios de WordPress
 * (`wp.media`) para el logo y las fotos, que siempre son de la biblioteca del sitio. Todo el texto se pinta con nodos;
 * nunca HTML construido con cadenas.
 */
( function () {
	'use strict';
	const config = window.digitalisimoSiteWizard || {};
	const wpEl = window.wp && window.wp.element;
	const root = document.getElementById( 'digitalisimo-site-wizard-root' );
	if ( ! wpEl || ! root ) {
		return;
	}
	const h = wpEl.createElement;
	const { useState, useEffect, useRef } = wpEl;

	/* ---------------- Servidor ---------------- */
	const api = ( path, body ) => {
		const init = {
			method: body ? 'POST' : 'GET',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': config.restNonce || '', 'X-Digitalisimo-Wizard': config.nonce || '' },
		};
		if ( body ) {
			init.headers[ 'Content-Type' ] = 'application/json';
			init.body = JSON.stringify( body );
		}
		return window.fetch( ( config.rest || '' ) + path, init ).then( ( res ) => res.json().catch( () => ( {} ) ).then( ( data ) => {
			if ( ! res.ok ) {
				const err = new Error( data && data.message ? data.message : 'No se pudo completar. Inténtalo de nuevo.' );
				err.status = res.status;
				throw err;
			}
			return data;
		} ) );
	};

	const STEPS = [ 'Tu negocio', 'Contacto', 'Logo y colores', 'Fotos', 'Tu sitio', 'Crear' ];
	const HOURS_PRESETS = [
		[ 'weekdays', 'Lunes a viernes, 9 a 6' ],
		[ 'weekdays_sat', 'Lunes a viernes, 9 a 6, y sábado, 9 a 2' ],
		[ 'always', 'Abierto las 24 horas' ],
		[ 'custom', 'Otro horario' ],
		[ 'none', 'Prefiero no ponerlo' ],
	];
	const DAY_KEYS = [ 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ];
	const TIMES = ( () => {
		const out = [];
		for ( let i = 0; i < 48; i++ ) {
			out.push( String( Math.floor( i / 2 ) ).padStart( 2, '0' ) + ':' + ( i % 2 ? '30' : '00' ) );
		}
		out.push( '23:59' );
		return out;
	} )();

	const presetHours = ( key ) => {
		const open = ( from, to ) => ( { state: 'open', from, to } );
		const out = {};
		if ( 'always' === key ) {
			DAY_KEYS.forEach( ( d ) => { out[ d ] = { state: 'always' }; } );
		} else if ( 'weekdays' === key || 'weekdays_sat' === key ) {
			DAY_KEYS.forEach( ( d, i ) => { out[ d ] = i < 5 ? open( '09:00', '18:00' ) : { state: 'closed' }; } );
			if ( 'weekdays_sat' === key ) {
				out.sat = open( '09:00', '14:00' );
			}
		}
		return out;
	};
	const whichPreset = ( hours ) => {
		const json = JSON.stringify( hours || {} );
		if ( '{}' === json || '[]' === json ) {
			return 'none';
		}
		for ( const [ key ] of HOURS_PRESETS ) {
			if ( 'custom' !== key && 'none' !== key && JSON.stringify( presetHours( key ) ) === json ) {
				return key;
			}
		}
		return 'custom';
	};

	/* ---------------- Piezas ---------------- */
	function Field( props ) {
		const id = 'dsw-' + props.name;
		return h( 'div', { className: 'dsw-field' },
			h( 'label', { htmlFor: id }, props.label, props.required ? h( 'span', { className: 'dsw-required', 'aria-hidden': 'true' }, ' *' ) : null ),
			props.textarea
				? h( 'textarea', { id, rows: 3, value: props.value || '', placeholder: props.placeholder || '', onChange: ( e ) => props.onChange( e.target.value ) } )
				: h( 'input', { id, type: props.type || 'text', inputMode: props.inputMode, autoComplete: props.autoComplete || 'off', value: props.value || '', placeholder: props.placeholder || '', required: !! props.required, onChange: ( e ) => props.onChange( e.target.value ) } ),
			props.help ? h( 'p', { className: 'dsw-help' }, props.help ) : null );
	}

	function Choice( props ) {
		return h( 'button', { type: 'button', className: 'dsw-choice' + ( props.on ? ' is-on' : '' ), 'aria-pressed': props.on ? 'true' : 'false', onClick: props.onClick }, props.children );
	}

	/** El selector de medios de WordPress (subir o elegir de la biblioteca); sólo imágenes. */
	const pickMedia = ( multiple, onPick ) => {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		const frame = window.wp.media( { title: multiple ? 'Elige o sube tus fotos' : 'Elige o sube tu logo', button: { text: multiple ? 'Usar estas fotos' : 'Usar este logo' }, library: { type: 'image' }, multiple: multiple ? 'add' : false } );
		frame.on( 'select', () => {
			const picked = frame.state().get( 'selection' ).toJSON().filter( ( a ) => a && 'image' === a.type ).map( ( a ) => ( { id: a.id, url: ( a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url ), name: a.title || '' } ) );
			onPick( picked );
		} );
		frame.open();
	};

	function Thumb( props ) {
		return h( 'figure', { className: 'dsw-thumb' },
			props.url ? h( 'img', { src: props.url, alt: props.name || '' } ) : null,
			props.onRemove ? h( 'button', { type: 'button', className: 'dsw-thumb-remove', onClick: props.onRemove, 'aria-label': 'Quitar ' + ( props.name || 'esta foto' ) }, '×' ) : null );
	}

	function Swatches( props ) {
		return h( 'span', { className: 'dsw-swatches', 'aria-hidden': 'true' }, [ 'primary', 'secondary', 'accent', 'text' ].map( ( r ) => h( 'span', { key: r, className: 'dsw-swatch', style: { background: props.colors[ r ] } } ) ) );
	}

	/* ---------------- Pasos ---------------- */
	function StepBusiness( { p, set, s } ) {
		const giro = s.giros[ p.giro ] || null;
		const offers = Array.isArray( p.offers ) ? p.offers : [];
		const [ extra, setExtra ] = useState( '' );
		const toggleOffer = ( o ) => set( { offers: offers.includes( o ) ? offers.filter( ( x ) => x !== o ) : offers.concat( [ o ] ).slice( 0, 8 ) } );
		const addExtra = () => {
			const v = extra.trim();
			if ( v && ! offers.includes( v ) ) {
				set( { offers: offers.concat( [ v ] ).slice( 0, 8 ) } );
			}
			setExtra( '' );
		};
		return h( 'div', { className: 'dsw-step' },
			h( Field, { name: 'name', label: 'Nombre de tu negocio', required: true, value: p.name, onChange: ( v ) => set( { name: v } ), placeholder: 'Por ejemplo, Plomería Hidalgo', autoComplete: 'organization' } ),
			h( 'fieldset', { className: 'dsw-field' },
				h( 'legend', null, '¿A qué se dedica?', h( 'span', { className: 'dsw-required', 'aria-hidden': 'true' }, ' *' ) ),
				h( 'div', { className: 'dsw-choices' }, Object.keys( s.giros ).map( ( key ) => h( Choice, { key, on: p.giro === key, onClick: () => set( { giro: key, offers: p.giro === key ? offers : [], pages: [] } ) }, s.giros[ key ].label ) ) ) ),
			'otro' === p.giro ? h( Field, { name: 'giro_text', label: 'Escribe a qué se dedica', value: p.giro_text, onChange: ( v ) => set( { giro_text: v } ) } ) : null,
			p.giro ? h( 'fieldset', { className: 'dsw-field' },
				h( 'legend', null, '¿Qué ofreces? ', h( 'span', { className: 'dsw-optional' }, '(elige o escribe; hasta 8)' ) ),
				h( 'div', { className: 'dsw-choices' },
					( giro ? giro.offers : [] ).concat( offers.filter( ( o ) => ! giro || ! giro.offers.includes( o ) ) ).map( ( o ) => h( Choice, { key: o, on: offers.includes( o ), onClick: () => toggleOffer( o ) }, o ) ) ),
				h( 'div', { className: 'dsw-inline' },
					h( 'input', { type: 'text', 'aria-label': 'Otro servicio o producto', placeholder: 'Otro servicio o producto', value: extra, onChange: ( e ) => setExtra( e.target.value ), onKeyDown: ( e ) => { if ( 'Enter' === e.key ) { e.preventDefault(); addExtra(); } } } ),
					h( 'button', { type: 'button', className: 'dsw-button dsw-secondary', onClick: addExtra }, 'Agregar' ) ) ) : null,
			h( Field, { name: 'about', label: 'Cuéntanos en dos líneas qué haces', textarea: true, value: p.about, onChange: ( v ) => set( { about: v } ), help: 'Opcional. Lo usamos para los textos de tu sitio.' } ),
			h( 'div', { className: 'dsw-grid' },
				h( Field, { name: 'city', label: 'Ciudad', value: p.city, onChange: ( v ) => set( { city: v } ), autoComplete: 'address-level2' } ),
				h( Field, { name: 'region', label: 'Estado', value: p.region, onChange: ( v ) => set( { region: v } ), autoComplete: 'address-level1' } ),
				h( 'div', { className: 'dsw-field' },
					h( 'label', { htmlFor: 'dsw-country' }, 'País' ),
					h( 'select', { id: 'dsw-country', value: p.country || 'MX', onChange: ( e ) => set( { country: e.target.value } ) }, Object.keys( s.countries ).map( ( c ) => h( 'option', { key: c, value: c }, s.countries[ c ] ) ) ) ) ) );
	}

	function StepContact( { p, set, s } ) {
		const preset = whichPreset( p.hours );
		const [ custom, setCustom ] = useState( 'custom' === preset );
		const hours = p.hours && ! Array.isArray( p.hours ) ? p.hours : {};
		const setDay = ( d, patch ) => set( { hours: Object.assign( {}, hours, { [ d ]: Object.assign( { state: 'open', from: '09:00', to: '18:00' }, hours[ d ] || {}, patch ) } ) } );
		return h( 'div', { className: 'dsw-step' },
			h( 'div', { className: 'dsw-grid' },
				h( Field, { name: 'whatsapp', label: 'WhatsApp', type: 'tel', inputMode: 'tel', value: p.whatsapp, onChange: ( v ) => set( { whatsapp: v } ), placeholder: '871 123 4567', help: 'El botón principal de tu sitio abre este WhatsApp.' } ),
				h( Field, { name: 'phone', label: 'Teléfono', type: 'tel', inputMode: 'tel', value: p.phone, onChange: ( v ) => set( { phone: v } ), autoComplete: 'tel' } ),
				h( Field, { name: 'email', label: 'Correo', type: 'email', inputMode: 'email', value: p.email, onChange: ( v ) => set( { email: v } ), autoComplete: 'email' } ) ),
			h( 'div', { className: 'dsw-grid' },
				h( Field, { name: 'address', label: 'Dirección', value: p.address, onChange: ( v ) => set( { address: v } ), autoComplete: 'street-address', placeholder: 'Calle, número y colonia' } ),
				h( Field, { name: 'postal', label: 'Código postal', inputMode: 'numeric', value: p.postal, onChange: ( v ) => set( { postal: v } ), autoComplete: 'postal-code' } ) ),
			h( 'fieldset', { className: 'dsw-field' },
				h( 'legend', null, 'Horario' ),
				h( 'div', { className: 'dsw-choices' }, HOURS_PRESETS.map( ( [ key, label ] ) => h( Choice, { key, on: custom ? 'custom' === key : preset === key, onClick: () => { setCustom( 'custom' === key ); if ( 'custom' !== key ) { set( { hours: presetHours( key ) } ); } } }, label ) ) ),
				custom ? h( 'div', { className: 'dsw-days' }, DAY_KEYS.map( ( d ) => {
					const row = hours[ d ] || { state: 'closed' };
					return h( 'div', { key: d, className: 'dsw-day' },
						h( 'span', { className: 'dsw-day-name' }, s.days[ d ] ),
						h( 'select', { 'aria-label': s.days[ d ], value: row.state, onChange: ( e ) => setDay( d, { state: e.target.value } ) },
							h( 'option', { value: 'open' }, 'Abierto' ), h( 'option', { value: 'closed' }, 'Cerrado' ), h( 'option', { value: 'always' }, '24 horas' ) ),
						'open' === row.state ? [
							h( 'select', { key: 'f', 'aria-label': s.days[ d ] + ': abre', value: row.from || '09:00', onChange: ( e ) => setDay( d, { from: e.target.value } ) }, TIMES.map( ( t ) => h( 'option', { key: t, value: t }, t ) ) ),
							h( 'span', { key: 'a' }, 'a' ),
							h( 'select', { key: 't', 'aria-label': s.days[ d ] + ': cierra', value: row.to || '18:00', onChange: ( e ) => setDay( d, { to: e.target.value } ) }, TIMES.map( ( t ) => h( 'option', { key: t, value: t }, t ) ) ),
						] : null );
				} ) ) : null ),
			h( 'details', { className: 'dsw-more' },
				h( 'summary', null, 'Redes sociales (opcional)' ),
				h( 'div', { className: 'dsw-grid' }, Object.keys( s.social ).map( ( key ) => h( Field, { key, name: 'social-' + key, label: s.social[ key ], type: 'url', inputMode: 'url', value: ( p.social || {} )[ key ] || '', onChange: ( v ) => set( { social: Object.assign( {}, p.social || {}, { [ key ]: v } ) } ), placeholder: 'Dirección de tu perfil' } ) ) ) ) );
	}

	function StepBrand( { p, set, s, images, addImages } ) {
		const [ fromLogo, setFromLogo ] = useState( [] );
		const [ loading, setLoading ] = useState( false );
		const logo = p.logo ? images[ String( p.logo ) ] : null;
		useEffect( () => {
			if ( ! p.logo ) {
				setFromLogo( [] );
				return;
			}
			setLoading( true );
			api( 'palettes', { logo: p.logo } ).then( ( r ) => {
				const list = r.palettes || [];
				setFromLogo( list );
				// Sin colores elegidos, los del logo quedan elegidos de verdad (no sólo marcados en pantalla).
				if ( list[ 0 ] && ( ! p.colors || ! p.colors.primary ) ) {
					set( { colors: { primary: list[ 0 ].primary, secondary: list[ 0 ].secondary, accent: list[ 0 ].accent, text: list[ 0 ].text } } );
				}
			} ).catch( () => setFromLogo( [] ) ).then( () => setLoading( false ) );
		}, [ p.logo ] );
		const tonePalettes = Object.keys( s.palettes ).map( ( tone ) => ( { name: 'Sugerida (' + ( s.tones[ tone ] || tone ).toLowerCase() + ')', primary: s.palettes[ tone ][ 0 ], secondary: s.palettes[ tone ][ 1 ], accent: s.palettes[ tone ][ 2 ], text: s.palettes[ tone ][ 3 ] } ) );
		const all = fromLogo.length ? fromLogo : tonePalettes;
		const chosen = p.colors && ! Array.isArray( p.colors ) ? p.colors : {};
		const current = Object.assign( {}, all[ 0 ] || {}, chosen );
		// Marcada sólo la paleta que de verdad está guardada.
		const same = ( a ) => !! chosen.primary && [ 'primary', 'secondary', 'accent', 'text' ].every( ( r ) => ( a[ r ] || '' ).toUpperCase() === ( chosen[ r ] || '' ).toUpperCase() );
		const fonts = s.fonts;
		const fontsNow = Object.assign( { headings: ( fonts[ p.tone || 'cercano' ] || fonts.cercano )[ 0 ], body: ( fonts[ p.tone || 'cercano' ] || fonts.cercano )[ 1 ] }, p.fonts || {} );
		return h( 'div', { className: 'dsw-step' },
			h( 'div', { className: 'dsw-field' },
				h( 'span', { className: 'dsw-label' }, 'Tu logo' ),
				h( 'div', { className: 'dsw-logo-row' },
					logo ? h( Thumb, Object.assign( {}, logo, { onRemove: () => set( { logo: 0, colors: {} } ) } ) ) : null,
					h( 'button', { type: 'button', className: 'dsw-button dsw-secondary', onClick: () => pickMedia( false, ( list ) => { if ( list[ 0 ] ) { addImages( list ); set( { logo: list[ 0 ].id, colors: {} } ); } } ) }, logo ? 'Cambiar el logo' : 'Elegir o subir el logo' ) ),
				h( 'p', { className: 'dsw-help' }, 'Va siempre en el encabezado de tu sitio. Con tu logo, te proponemos colores sacados de él.' ) ),
			h( 'fieldset', { className: 'dsw-field' },
				h( 'legend', null, loading ? 'Buscando los colores de tu logo…' : ( fromLogo.length ? 'Colores de tu logo' : 'Colores' ) ),
				h( 'div', { className: 'dsw-palettes' }, all.map( ( pal, i ) => h( 'button', { key: i, type: 'button', className: 'dsw-palette' + ( same( pal ) ? ' is-on' : '' ), 'aria-pressed': same( pal ) ? 'true' : 'false', onClick: () => set( { colors: { primary: pal.primary, secondary: pal.secondary, accent: pal.accent, text: pal.text } } ) }, h( Swatches, { colors: pal } ), h( 'span', null, pal.name ) ) ) ),
				h( 'details', { className: 'dsw-more' },
					h( 'summary', null, 'Elegir cada color' ),
					h( 'div', { className: 'dsw-colors' }, [ [ 'primary', 'Principal' ], [ 'secondary', 'Secundario' ], [ 'accent', 'Botones' ], [ 'text', 'Texto' ] ].map( ( [ role, label ] ) => h( 'label', { key: role, className: 'dsw-color' }, h( 'input', { type: 'color', value: ( current[ role ] || '#000000' ).toLowerCase(), onChange: ( e ) => set( { colors: Object.assign( {}, current, { [ role ]: e.target.value } ) } ) } ), label ) ) ) ) ),
			h( 'div', { className: 'dsw-field' },
				h( 'label', { htmlFor: 'dsw-fonts' }, 'Letra' ),
				h( 'select', { id: 'dsw-fonts', value: fontsNow.headings + '|' + fontsNow.body, onChange: ( e ) => { const [ a, b ] = e.target.value.split( '|' ); set( { fonts: { headings: a, body: b } } ); } },
					Object.keys( fonts ).map( ( tone ) => h( 'option', { key: tone, value: fonts[ tone ][ 0 ] + '|' + fonts[ tone ][ 1 ] }, fonts[ tone ][ 0 ] + ( fonts[ tone ][ 0 ] !== fonts[ tone ][ 1 ] ? ' y ' + fonts[ tone ][ 1 ] : '' ) + ' · ' + ( s.tones[ tone ] || '' ).toLowerCase() ) ) ) ) );
	}

	function StepPhotos( { p, set, images, addImages } ) {
		const list = ( p.images || [] ).map( ( id ) => images[ String( id ) ] ).filter( Boolean );
		return h( 'div', { className: 'dsw-step' },
			h( 'p', { className: 'dsw-lead' }, 'Fotos de tu negocio, tu equipo, tus trabajos o tus productos. La primera va en la portada. Si no tienes ahora, puedes seguir y agregarlas después.' ),
			h( 'div', { className: 'dsw-thumbs' }, list.map( ( img ) => h( Thumb, Object.assign( { key: img.id }, img, { onRemove: () => set( { images: p.images.filter( ( x ) => x !== img.id ) } ) } ) ) ) ),
			h( 'button', { type: 'button', className: 'dsw-button dsw-secondary', onClick: () => pickMedia( true, ( picked ) => { addImages( picked ); set( { images: Array.from( new Set( ( p.images || [] ).concat( picked.map( ( x ) => x.id ) ) ) ).slice( 0, 24 ) } ); } ) }, list.length ? 'Agregar más fotos' : 'Subir o elegir fotos' ) );
	}

	function StepSite( { p, set, s, plan } ) {
		const giro = s.giros[ p.giro ] || {};
		const type = p.site_type || giro.type || 'info';
		const chosen = p.pages && p.pages.length ? p.pages : ( giro.pages || [] );
		const toggle = ( key ) => set( { pages: chosen.includes( key ) ? chosen.filter( ( x ) => x !== key ) : chosen.concat( [ key ] ) } );
		const desc = { info: 'Para que te encuentren y te contacten.', store: 'Para vender en línea.', services: 'Para que te pidan una cita o una cotización.', landing: 'Una sola página para vender algo.' };
		return h( 'div', { className: 'dsw-step' },
			h( 'fieldset', { className: 'dsw-field' },
				h( 'legend', null, '¿Qué tipo de sitio quieres?' ),
				h( 'div', { className: 'dsw-cards' }, Object.keys( s.siteTypes ).map( ( key ) => h( 'button', { key, type: 'button', className: 'dsw-card' + ( type === key ? ' is-on' : '' ), 'aria-pressed': type === key ? 'true' : 'false', onClick: () => set( { site_type: key } ) }, h( 'strong', null, s.siteTypes[ key ] ), h( 'span', null, desc[ key ] ) ) ) ),
				'store' === type && ! s.store ? h( 'p', { className: 'dsw-note' }, 'Para cobrar en línea hace falta activar WooCommerce. Tu sitio se crea igual y la tienda queda lista para cuando lo actives.' ) : null ),
			'landing' !== type ? h( 'fieldset', { className: 'dsw-field' },
				h( 'legend', null, 'Páginas' ),
				h( 'div', { className: 'dsw-checks' },
					h( 'label', { className: 'dsw-check is-fixed' }, h( 'input', { type: 'checkbox', checked: true, disabled: true } ), 'Inicio' ),
					Object.keys( s.pages ).filter( ( k ) => 'inicio' !== k ).map( ( key ) => h( 'label', { key, className: 'dsw-check' }, h( 'input', { type: 'checkbox', checked: chosen.includes( key ) || ( 'store' === type && 'tienda' === key ), disabled: 'store' === type && 'tienda' === key, onChange: () => toggle( key ) } ), s.pages[ key ] ) ) ),
				h( 'p', { className: 'dsw-help' }, 'Marcamos las que más sirven para tu giro. Después puedes pedirle al Asistente que agregue otra.' ) ) : null,
			h( 'fieldset', { className: 'dsw-field' },
				h( 'legend', null, '¿Cómo quieres que suene?' ),
				h( 'div', { className: 'dsw-choices' }, Object.keys( s.tones ).map( ( key ) => h( Choice, { key, on: ( p.tone || 'cercano' ) === key, onClick: () => set( { tone: key } ) }, s.tones[ key ] ) ) ) ) );
	}

	function StepCreate( { s, onBuild, busy } ) {
		const est = s.estimate || {};
		const n = ( s.plan || [] ).length;
		return h( 'div', { className: 'dsw-step' },
			h( 'p', { className: 'dsw-lead' }, 'Vamos a crear ' + n + ( 1 === n ? ' página' : ' páginas' ) + ', tu encabezado con tu logo y tu menú, y tu pie con tus datos de contacto. Todo queda en borrador: lo ves antes de publicarlo.' ),
			h( 'ul', { className: 'dsw-plan' }, ( s.plan || [] ).map( ( k ) => h( 'li', { key: k }, s.pages[ k ] ) ) ),
			est.available ? h( 'div', { className: 'dsw-option' },
				h( 'strong', null, 'Con textos escritos por la IA para tu negocio' ),
				h( 'span', null, false === est.known ? 'Es una sola consulta a la IA de DIGITALÍSIMO, pero ahora no puedo calcular cuánto cuesta.' : 'Cuesta ' + est.text + ' (una sola consulta a la IA de DIGITALÍSIMO).' ),
				h( 'button', { type: 'button', className: 'dsw-button dsw-primary', disabled: busy, onClick: () => onBuild( true ) }, 'Crear mi sitio con IA' ) ) : null,
			h( 'div', { className: 'dsw-option' },
				h( 'strong', null, est.available ? 'Sin IA' : 'Con textos hechos con tus datos' ),
				h( 'span', null, est.available ? 'Gratis: los textos se arman con tus datos y los puedes cambiar después.' : 'Gratis. Este sitio todavía no tiene la IA de DIGITALÍSIMO conectada; los textos se arman con tus datos.' ),
				h( 'button', { type: 'button', className: 'dsw-button ' + ( est.available ? 'dsw-secondary' : 'dsw-primary' ), disabled: busy, onClick: () => onBuild( false ) }, est.available ? 'Crear mi sitio sin IA' : 'Crear mi sitio' ) ) );
	}

	function Progress( { build } ) {
		return h( 'div', { className: 'dsw-step dsw-progress-step', role: 'status', 'aria-live': 'polite' },
			h( 'p', { className: 'dsw-lead' }, build.next ? build.next + '…' : 'Terminando…' ),
			h( 'div', { className: 'dsw-progress', 'aria-hidden': 'true' }, h( 'span', { style: { width: Math.max( 4, build.progress || 0 ) + '%' } } ) ),
			h( 'p', { className: 'dsw-help' }, build.progress + '%' ) );
	}

	function Done( { build, onPublish, onEdit, busy } ) {
		const [ ask, setAsk ] = useState( false );
		const published = !! build.published;
		const draft = build.pages.filter( ( x ) => 'borrador' === x.status ).length;
		const prompt = encodeURIComponent( 'Quiero cambiar algo de mi sitio: ' );
		return h( 'div', { className: 'dsw-step' },
			h( 'p', { className: 'dsw-lead' }, published ? ( draft ? 'Tu sitio está publicado. Tienes ' + draft + ( 1 === draft ? ' página' : ' páginas' ) + ' en borrador.' : 'Tu sitio está publicado.' ) : 'Tu sitio está listo en borrador. Revísalo y, cuando te guste, publícalo con un clic.' ),
			build.notes && build.notes.length ? h( 'p', { className: 'dsw-note' }, build.notes.join( ' ' ) ) : null,
			h( 'ul', { className: 'dsw-pages' }, build.pages.map( ( pg ) => h( 'li', { key: pg.key },
				h( 'span', { className: 'dsw-page-title' }, pg.title, h( 'small', null, ' · ' + pg.status ) ),
				h( 'a', { className: 'dsw-link', href: pg.preview, target: '_blank', rel: 'noopener' }, 'Ver' ),
				h( 'a', { className: 'dsw-link', href: pg.edit }, 'Editar' ) ) ) ),
			h( 'div', { className: 'dsw-actions' },
				! published || draft ? ( ask
					? h( 'div', { className: 'dsw-confirm', role: 'alertdialog', 'aria-label': 'Publicar' },
						h( 'span', null, '¿Publicar ' + ( published ? 'las páginas en borrador' : 'todo tu sitio' ) + '? Desde ese momento cualquiera lo puede ver.' ),
						h( 'button', { type: 'button', className: 'dsw-button dsw-primary', disabled: busy, onClick: () => { setAsk( false ); onPublish(); } }, 'Sí, publicar' ),
						h( 'button', { type: 'button', className: 'dsw-button dsw-secondary', onClick: () => setAsk( false ) }, 'No' ) )
					: h( 'button', { type: 'button', className: 'dsw-button dsw-primary', disabled: busy, onClick: () => setAsk( true ) }, published ? 'Publicar lo que está en borrador' : 'Publicar todo' ) ) : null,
				published ? h( 'a', { className: 'dsw-button dsw-secondary', href: config.home, target: '_blank', rel: 'noopener' }, 'Ver mi sitio' ) : null,
				h( 'a', { className: 'dsw-button dsw-secondary', href: ( config.assistant || '' ) + '&new=1&prompt=' + prompt }, 'Corregir con el Asistente' ),
				! published ? h( 'button', { type: 'button', className: 'dsw-button dsw-ghost', onClick: onEdit }, 'Cambiar mis datos y volver a crear' ) : h( 'button', { type: 'button', className: 'dsw-button dsw-ghost', onClick: onEdit }, 'Ver o cambiar mis datos' ) ),
			h( 'p', { className: 'dsw-help' }, 'Para cambiar algo («cambia el color», «agrega una página de precios», «otra foto en el inicio»), pídeselo al Asistente: corrige sobre lo que ya está hecho.' ) );
	}

	/* ---------------- La pantalla ---------------- */
	function App() {
		const [ s, setS ] = useState( null );
		const [ p, setP ] = useState( null );
		const [ images, setImages ] = useState( {} );
		const [ step, setStep ] = useState( 0 );
		const [ error, setError ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		const [ view, setView ] = useState( 'steps' );
		const [ notice, setNotice ] = useState( '' );
		const head = useRef( null );

		const load = ( data ) => {
			setS( data );
			setP( data.profile );
			setImages( ( prev ) => Object.assign( {}, prev, data.images || {} ) );
			return data;
		};
		useEffect( () => {
			api( 'state' ).then( ( data ) => {
				load( data );
				if ( data.build && 'building' === data.build.status ) {
					setView( 'build' );
					run();
				} else if ( data.build && data.build.done ) {
					setView( 'done' );
				}
			} ).catch( ( e ) => setError( e.message ) );
		}, [] );
		useEffect( () => {
			if ( head.current ) {
				head.current.focus();
			}
		}, [ step, view ] );

		const set = ( patch ) => setP( ( prev ) => Object.assign( {}, prev, patch ) );
		const addImages = ( list ) => setImages( ( prev ) => { const next = Object.assign( {}, prev ); list.forEach( ( img ) => { next[ String( img.id ) ] = img; } ); return next; } );
		const save = () => api( 'profile', { profile: p } ).then( load );

		const missing = () => {
			const out = [];
			if ( ! ( p.name || '' ).trim() ) {
				out.push( 'el nombre de tu negocio' );
			}
			if ( ! p.giro ) {
				out.push( 'a qué se dedica' );
			}
			return out;
		};
		const next = () => {
			if ( 0 === step && missing().length ) {
				setError( 'Falta ' + missing().join( ' y ' ) + '.' );
				return;
			}
			setError( '' );
			setBusy( true );
			save().then( () => setStep( Math.min( STEPS.length - 1, step + 1 ) ) ).catch( ( e ) => setError( e.message ) ).then( () => setBusy( false ) );
		};
		const back = () => { setError( '' ); setStep( Math.max( 0, step - 1 ) ); };

		const run = () => {
			const loop = () => api( 'step', {} ).then( ( b ) => {
				setS( ( prev ) => Object.assign( {}, prev, { build: b } ) );
				if ( b.done ) {
					setView( 'done' );
					return;
				}
				return loop();
			} );
			return loop().catch( ( e ) => { setError( e.message + ' Puedes volver a intentarlo: sigue donde se quedó.' ); } );
		};
		const build = ( ai ) => {
			setError( '' );
			setBusy( true );
			save().then( () => api( 'build', { ai } ) ).then( ( b ) => {
				setS( ( prev ) => Object.assign( {}, prev, { build: b } ) );
				setView( 'build' );
				return run();
			} ).catch( ( e ) => setError( e.message ) ).then( () => setBusy( false ) );
		};
		const publish = () => {
			setBusy( true );
			setError( '' );
			api( 'publish', {} ).then( ( b ) => setS( ( prev ) => Object.assign( {}, prev, { build: b } ) ) ).catch( ( e ) => setError( e.message ) ).then( () => setBusy( false ) );
		};

		if ( ! s || ! p ) {
			return h( 'div', { className: 'dsw-root' }, error ? h( 'p', { className: 'dsw-error', role: 'alert' }, error ) : h( 'p', { role: 'status' }, 'Cargando…' ) );
		}
		const title = 'build' === view ? 'Creando tu sitio' : ( 'done' === view ? 'Tu sitio' : STEPS[ step ] );
		let body;
		if ( 'build' === view ) {
			body = h( Progress, { build: s.build } );
		} else if ( 'done' === view ) {
			body = h( Done, { build: s.build, busy, onPublish: publish, onEdit: () => { setView( 'steps' ); setStep( 0 ); } } );
		} else {
			const props = { p, set, s, images, addImages, plan: s.plan };
			const last = s.build && s.build.published ? h( 'div', { className: 'dsw-step' }, h( 'p', { className: 'dsw-lead' }, 'Guarda tus datos y quedan al día en tu sitio y en lo que ve Google.' ) ) : h( StepCreate, { s, busy, onBuild: build } );
			body = [ h( StepBusiness, props ), h( StepContact, props ), h( StepBrand, props ), h( StepPhotos, props ), h( StepSite, props ), last ][ step ];
		}
		const published = !! ( s.build && s.build.published );
		return h( 'div', { className: 'dsw-root' },
			h( 'header', { className: 'dsw-head' },
				h( 'span', { className: 'dsw-badge', 'aria-hidden': 'true' }, 'D' ),
				h( 'div', null,
					h( 'p', { className: 'dsw-kicker' }, 'Crear mi sitio' ),
					h( 'h1', { tabIndex: -1, ref: head }, title ) ) ),
			'steps' === view ? h( 'ol', { className: 'dsw-steps', 'aria-label': 'Pasos' }, STEPS.map( ( name, i ) => h( 'li', { key: name, className: i === step ? 'is-current' : ( i < step ? 'is-done' : '' ), 'aria-current': i === step ? 'step' : undefined }, h( 'span', { className: 'dsw-step-num' }, i + 1 ), h( 'span', { className: 'dsw-step-name' }, name ) ) ) ) : null,
			error ? h( 'p', { className: 'dsw-error', role: 'alert' }, error ) : null,
			notice && 'done' === view ? h( 'p', { className: 'dsw-note', role: 'status' }, notice ) : null,
			published && 'steps' === view ? h( 'p', { className: 'dsw-note' }, 'Tu sitio ya está publicado: aquí guardas tus datos (también para Google). Para cambiar las páginas, pídeselo al Asistente.' ) : null,
			body,
			'steps' === view ? h( 'nav', { className: 'dsw-nav' },
				step > 0 ? h( 'button', { type: 'button', className: 'dsw-button dsw-ghost', onClick: back }, 'Atrás' ) : h( 'span' ),
				step < STEPS.length - 1 ? h( 'button', { type: 'button', className: 'dsw-button dsw-primary', disabled: busy, onClick: next }, step === 0 && ! published ? 'Empezar' : 'Siguiente' )
					: ( published ? h( 'button', { type: 'button', className: 'dsw-button dsw-primary', disabled: busy, onClick: () => { setBusy( true ); save().then( ( data ) => { setNotice( data && data.notice ? data.notice : '' ); setView( 'done' ); } ).catch( ( e ) => setError( e.message ) ).then( () => setBusy( false ) ); } }, 'Guardar mis datos' ) : h( 'span' ) ) ) : null );
	}

	if ( wpEl.createRoot ) {
		wpEl.createRoot( root ).render( h( App ) );
	} else {
		wpEl.render( h( App ), root );
	}
}() );
