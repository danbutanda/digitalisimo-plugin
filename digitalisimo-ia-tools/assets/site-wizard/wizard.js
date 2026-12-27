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
		// `code` sin valor: no contestó WordPress, sino el servidor web o la red (se cortó la espera).
		const fail = ( status, data ) => {
			const err = new Error( data && data.message ? data.message : 'No se pudo completar. Inténtalo de nuevo.' );
			err.status = status;
			err.code = ( data && data.code ) || '';
			return err;
		};
		return window.fetch( ( config.rest || '' ) + path, init ).catch( () => { throw fail( 0 ); } ).then( ( res ) => res.json().catch( () => null ).then( ( data ) => {
			if ( ! res.ok || ! data ) {
				throw fail( res.status, data );
			}
			return data;
		} ) );
	};
	const wait = ( seconds ) => new Promise( ( done ) => { window.setTimeout( done, seconds * 1000 ); } );
	const BUSY = 'digitalisimo_site_busy';
	/** Lo más que se espera un paso que sigue en el servidor (el candado de un proceso muerto caduca antes). */
	const PATIENCE = 10 * 60;
	const price = ( est ) => ( false === est.known ? 'costo por confirmar' : est.text + ( est.max_text && est.max_text !== est.text ? '; como mucho ' + est.max_text : '' ) );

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

	/** Tarjetas que se eligen como un grupo de opciones (radio accesible con teclado y lector de pantalla). */
	function RadioCards( { name, legend, options, value, onChange } ) {
		return h( 'fieldset', { className: 'dsw-field' },
			h( 'legend', null, legend ),
			h( 'div', { className: 'dsw-cards', role: 'radiogroup' }, options.map( ( o ) => h( 'label', { key: o.key, className: 'dsw-card' + ( value === o.key ? ' is-on' : '' ) },
				h( 'input', { type: 'radio', name, value: o.key, checked: value === o.key, onChange: () => onChange( o.key ), className: 'dsw-radio' } ),
				h( 'strong', null, o.title, o.badge ? h( 'span', { className: 'dsw-badge-soft' }, ' · ' + o.badge ) : null ),
				h( 'span', null, o.text ),
				o.more ? h( 'small', null, o.more ) : null ) ) ) );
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
		const clase = p.clase || ( giro && giro.clase ) || 'empresa';
		const names = { empresa: 'Nombre de tu negocio', personal: 'Tu nombre', institucion: 'Nombre de la institución' };
		const defaults = [ '', 'Mi sitio', 'My WordPress Website', 'Mi sitio web' ];
		const siteName = undefined !== p.site_name && '' !== p.site_name ? p.site_name : ( s.site && ! defaults.includes( s.site.name ) ? s.site.name : p.name );
		const suggestion = ( giro ? giro.label : '' ) + ( p.city ? ' en ' + p.city : '' );
		return h( 'div', { className: 'dsw-step' },
			h( RadioCards, { name: 'clase', legend: '¿Qué tipo de sitio es?', value: clase, onChange: ( v ) => set( { clase: v, giro: giro && giro.clase === v ? p.giro : '', offers: [], pages: [] } ), options: Object.keys( s.classes || {} ).map( ( k ) => ( { key: k, title: s.classes[ k ][ 0 ], text: s.classes[ k ][ 1 ] } ) ) } ),
			h( Field, { name: 'name', label: names[ clase ] || names.empresa, required: true, value: p.name, onChange: ( v ) => set( { name: v } ), placeholder: 'personal' === clase ? 'Por ejemplo, Laura Fe' : 'Por ejemplo, Plomería Hidalgo', autoComplete: 'personal' === clase ? 'name' : 'organization' } ),
			h( Field, { name: 'site_name', label: 'Nombre del sitio', value: siteName, onChange: ( v ) => set( { site_name: v } ), help: 'El que se ve en la pestaña del navegador y en Google. Puede ser igual al de arriba.' } ),
			h( Field, { name: 'tagline', label: 'Descripción del sitio', value: p.tagline || '', placeholder: suggestion, onChange: ( v ) => set( { tagline: v } ), help: 'Una frase breve de lo que haces. Si la dejas vacía, usamos «' + ( suggestion || 'tu giro y tu ciudad' ) + '».' } ),
			'empresa' === clase ? h( RadioCards, { name: 'sells', legend: '¿Vendes productos en línea?', value: p.sells_online ? 'si' : 'no', onChange: ( v ) => set( { sells_online: 'si' === v ? 1 : 0 } ), options: [ { key: 'no', title: 'No', text: 'Que me encuentren y me contacten.' }, { key: 'si', title: 'Sí', text: 'Tu sitio sale con tienda: catálogo, carrito y envíos. Después subes tus productos (te recomendamos empezar con 3 a 5).' } ] } ) : null,
			h( 'fieldset', { className: 'dsw-field' },
				h( 'legend', null, '¿A qué se dedica?', h( 'span', { className: 'dsw-required', 'aria-hidden': 'true' }, ' *' ) ),
				h( 'div', { className: 'dsw-choices' }, Object.keys( s.giros ).filter( ( key ) => ( s.giros[ key ].clase || 'empresa' ) === clase ).map( ( key ) => h( Choice, { key, on: p.giro === key, onClick: () => set( { giro: key, offers: p.giro === key ? offers : [], pages: [] } ) }, s.giros[ key ].label ) ) ) ),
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
			h( Field, { name: 'maps_url', label: 'Tu ubicación en Google Maps', type: 'url', inputMode: 'url', value: p.maps_url || '', onChange: ( v ) => set( { maps_url: v } ), placeholder: 'maps.app.goo.gl/…', help: 'Opcional. En Google Maps abre tu negocio, toca «Compartir» y copia el enlace. Lo usamos para el mapa de tu sitio, el botón «Cómo llegar» y Google.' } ),
			h( 'details', { className: 'dsw-more' },
				h( 'summary', null, 'Redes sociales (opcional)' ),
				h( 'div', { className: 'dsw-grid' }, Object.keys( s.social ).map( ( key ) => h( Field, { key, name: 'social-' + key, label: s.social[ key ], type: 'url', inputMode: 'url', value: ( p.social || {} )[ key ] || '', onChange: ( v ) => set( { social: Object.assign( {}, p.social || {}, { [ key ]: v } ) } ), placeholder: 'Dirección de tu perfil' } ) ) ) ) );
	}

	function StepBrand( { p, set, s, images, addImages } ) {
		const [ fromLogo, setFromLogo ] = useState( [] );
		const [ loading, setLoading ] = useState( false );
		const logo = p.logo ? images[ String( p.logo ) ] : null;
		// Un sitio que ya existe conserva sus colores: van primero y el logo no los reemplaza solo (queja del 2026-12-04).
		const site = s.sitePalette && s.sitePalette.primary ? [ Object.assign( { name: 'Los de tu sitio (se conservan)' }, s.sitePalette ) ] : [];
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
				if ( list[ 0 ] && ! site.length && ( ! p.colors || ! p.colors.primary ) ) {
					set( { colors: { primary: list[ 0 ].primary, secondary: list[ 0 ].secondary, accent: list[ 0 ].accent, text: list[ 0 ].text } } );
				}
			} ).catch( () => setFromLogo( [] ) ).then( () => setLoading( false ) );
		}, [ p.logo ] );
		// La sugerida es la de su giro: la misma que el servidor usa si no elige otra (nunca las viejas fijas por tono).
		const tonePalettes = s.suggested && s.suggested.primary ? [ Object.assign( { name: 'Sugerida para tu giro' }, s.suggested ) ] : Object.keys( s.palettes ).map( ( tone ) => ( { name: 'Sugerida (' + ( s.tones[ tone ] || tone ).toLowerCase() + ')', primary: s.palettes[ tone ][ 0 ], secondary: s.palettes[ tone ][ 1 ], accent: s.palettes[ tone ][ 2 ], text: s.palettes[ tone ][ 3 ] } ) );
		const all = site.concat( fromLogo.length ? fromLogo : tonePalettes );
		const chosen = p.colors && ! Array.isArray( p.colors ) ? p.colors : {};
		const current = Object.assign( {}, all[ 0 ] || {}, chosen );
		// Marcada sólo la paleta que de verdad está guardada.
		const same = ( a ) => !! chosen.primary && [ 'primary', 'secondary', 'accent', 'text' ].every( ( r ) => ( a[ r ] || '' ).toUpperCase() === ( chosen[ r ] || '' ).toUpperCase() );
		const fonts = s.fonts;
		const fontsNow = Object.assign( s.siteFonts && s.siteFonts.headings ? { headings: s.siteFonts.headings, body: s.siteFonts.body } : { headings: ( fonts[ p.tone || 'cercano' ] || fonts.cercano )[ 0 ], body: ( fonts[ p.tone || 'cercano' ] || fonts.cercano )[ 1 ] }, p.fonts || {} );
		return h( 'div', { className: 'dsw-step' },
			h( 'div', { className: 'dsw-field' },
				h( 'span', { className: 'dsw-label' }, 'Tu logo' ),
				h( 'div', { className: 'dsw-logo-row' },
					logo ? h( Thumb, Object.assign( {}, logo, { onRemove: () => set( { logo: 0, colors: {} } ) } ) ) : null,
					h( 'button', { type: 'button', className: 'dsw-button dsw-secondary', onClick: () => pickMedia( false, ( list ) => { if ( list[ 0 ] ) { addImages( list ); set( { logo: list[ 0 ].id, colors: {} } ); } } ) }, logo ? 'Cambiar el logo' : 'Elegir o subir el logo' ) ),
				h( 'p', { className: 'dsw-help' }, 'Va siempre en el encabezado de tu sitio (sin logo, ponemos el nombre de tu sitio con tu letra y tus colores). Con tu logo, te proponemos colores sacados de él.' ),
				h( 'div', { className: 'dsw-thumbs' }, ( p.logos || [] ).filter( ( id ) => id !== p.logo ).map( ( id ) => images[ String( id ) ] ).filter( Boolean ).map( ( img ) => h( Thumb, Object.assign( { key: img.id }, img, { onRemove: () => set( { logos: ( p.logos || [] ).filter( ( x ) => x !== img.id ) } ) } ) ) ) ),
				h( 'button', { type: 'button', className: 'dsw-button dsw-ghost', onClick: () => pickMedia( true, ( list ) => { addImages( list ); set( { logos: Array.from( new Set( ( p.logos || [] ).concat( list.map( ( x ) => x.id ) ) ) ).slice( 0, 6 ) } ); } ) }, 'Agregar otras versiones de tu logo (clara, oscura o ícono)' ),
				h( 'p', { className: 'dsw-help' }, 'Usamos la que mejor se ve en cada fondo. Tus logos nunca se usan como fotos de tu sitio.' ) ),
			'personal' === ( p.clase || ( s.giros[ p.giro ] || {} ).clase ) ? h( 'div', { className: 'dsw-field' },
				h( 'span', { className: 'dsw-label' }, 'Tu foto' ),
				p.portrait && images[ String( p.portrait ) ] ? h( Thumb, Object.assign( {}, images[ String( p.portrait ) ], { onRemove: () => set( { portrait: 0 } ) } ) ) : null,
				h( 'button', { type: 'button', className: 'dsw-button dsw-secondary', onClick: () => pickMedia( false, ( list ) => { if ( list[ 0 ] ) { addImages( list ); set( { portrait: list[ 0 ].id } ); } } ) }, p.portrait ? 'Cambiar tu foto' : 'Elegir o subir tu foto' ),
				h( 'p', { className: 'dsw-help' }, 'Un retrato tuyo: va en la portada de tu sitio.' ) ) : null,
			h( 'fieldset', { className: 'dsw-field' },
				h( 'legend', null, loading ? 'Buscando los colores de tu logo…' : ( fromLogo.length ? 'Colores de tu logo' : 'Colores' ) ),
				h( 'div', { className: 'dsw-palettes' }, all.map( ( pal, i ) => h( 'button', { key: i, type: 'button', className: 'dsw-palette' + ( same( pal ) ? ' is-on' : '' ), 'aria-pressed': same( pal ) ? 'true' : 'false', onClick: () => set( { colors: { primary: pal.primary, secondary: pal.secondary, accent: pal.accent, text: pal.text } } ) }, h( Swatches, { colors: pal } ), h( 'span', null, pal.name ) ) ) ),
				h( 'details', { className: 'dsw-more' },
					h( 'summary', null, 'Elegir cada color' ),
					h( 'div', { className: 'dsw-colors' }, [ [ 'primary', 'Principal' ], [ 'secondary', 'Secundario' ], [ 'accent', 'Botones' ], [ 'text', 'Texto' ] ].map( ( [ role, label ] ) => h( 'label', { key: role, className: 'dsw-color' }, h( 'input', { type: 'color', value: ( current[ role ] || '#000000' ).toLowerCase(), onChange: ( e ) => set( { colors: Object.assign( {}, current, { [ role ]: e.target.value } ) } ) } ), label ) ) ) ) ),
			h( 'div', { className: 'dsw-field' },
				h( 'label', { htmlFor: 'dsw-fonts' }, 'Letra' ),
				h( 'select', { id: 'dsw-fonts', value: fontsNow.headings + '|' + fontsNow.body, onChange: ( e ) => { const [ a, b ] = e.target.value.split( '|' ); set( { fonts: { headings: a, body: b } } ); } },
					( s.siteFonts && s.siteFonts.headings ? [ h( 'option', { key: 'sitio', value: s.siteFonts.headings + '|' + s.siteFonts.body }, s.siteFonts.headings + ( s.siteFonts.headings !== s.siteFonts.body ? ' y ' + s.siteFonts.body : '' ) + ' · la de tu sitio' ) ] : [] ).concat( Object.keys( fonts ).map( ( tone ) => h( 'option', { key: tone, value: fonts[ tone ][ 0 ] + '|' + fonts[ tone ][ 1 ] }, fonts[ tone ][ 0 ] + ( fonts[ tone ][ 0 ] !== fonts[ tone ][ 1 ] ? ' y ' + fonts[ tone ][ 1 ] : '' ) + ' · ' + ( s.tones[ tone ] || '' ).toLowerCase() ) ) ) ) ) );
	}

	function StepPhotos( { p, set, s, images, addImages } ) {
		const list = ( p.images || [] ).map( ( id ) => images[ String( id ) ] ).filter( Boolean );
		const clase = p.clase || ( s.giros[ p.giro ] || {} ).clase || 'empresa';
		const ideas = { empresa: 'tu local por fuera y por dentro, tu equipo trabajando, tus productos, trabajos terminados, tus instalaciones o clientes (con su permiso)', personal: 'tú trabajando, en eventos o conferencias, tus proyectos terminados y tu espacio de trabajo', institucion: 'tus instalaciones, actividades, programas, eventos y equipo (personas con su permiso)' };
		const want = { esencial: [ 3, 5 ], completo: [ 6, 10 ], detallado: [ 10, 15 ] }[ p.nivel || 'completo' ];
		return h( 'div', { className: 'dsw-step' },
			h( 'p', { className: 'dsw-lead' }, 'Fotos y materiales de tu ' + ( 'personal' === clase ? 'trabajo' : ( 'institucion' === clase ? 'institución' : 'negocio' ) ) + ': ' + ideas[ clase ] + '. Para un sitio «' + ( ( s.levels || {} )[ p.nivel || 'completo' ] || [ 'Completo' ] )[ 0 ] + '» conviene subir de ' + want[ 0 ] + ' a ' + want[ 1 ] + '. Aquí no van logos: tu logo ya está en el paso anterior.' ),
			list.length < want[ 0 ] ? h( 'p', { className: 'dsw-note', role: 'status' }, list.length ? 'Tienes ' + list.length + ( 1 === list.length ? ' foto' : ' fotos' ) + '. Donde falten, tu sitio usará fondos e íconos con tus colores; nunca repetimos una foto.' : 'Sin fotos, tu sitio usará fondos e íconos con tus colores. Puedes agregarlas después.' ) : null,
			h( 'div', { className: 'dsw-thumbs' }, list.map( ( img ) => h( Thumb, Object.assign( { key: img.id }, img, { onRemove: () => set( { images: p.images.filter( ( x ) => x !== img.id ) } ) } ) ) ) ),
			h( 'button', { type: 'button', className: 'dsw-button dsw-secondary', onClick: () => pickMedia( true, ( picked ) => { addImages( picked ); set( { images: Array.from( new Set( ( p.images || [] ).concat( picked.map( ( x ) => x.id ) ) ) ).slice( 0, 24 ) } ); } ) }, list.length ? 'Agregar más fotos' : 'Subir o elegir fotos' ) );
	}

	function StepSite( { p, set, s, plan } ) {
		const giro = s.giros[ p.giro ] || {};
		const type = p.site_type || giro.type || 'info';
		const chosen = p.pages && p.pages.length ? p.pages : ( ( s.plans || {} )[ p.nivel || 'completo' ] || giro.pages || [] ).filter( ( k ) => 'inicio' !== k && s.pages[ k ] );
		const toggle = ( key ) => set( { pages: chosen.includes( key ) ? chosen.filter( ( x ) => x !== key ) : chosen.concat( [ key ] ) } );
		const desc = { info: 'Para que te encuentren y te contacten.', store: 'Para vender en línea.', services: 'Para que te pidan una cita o una cotización.', landing: 'Una sola página para vender algo.' };
		const clase = p.clase || giro.clase || 'empresa';
		const est = s.estimates || {};
		const price = ( l ) => est[ l ] && est[ l ].available ? ( false === est[ l ].known ? 'Con IA: costo por confirmar · gratis sin IA' : 'Con IA: ' + est[ l ].text + ' · gratis sin IA' ) : 'Gratis (textos con tus datos)';
		return h( 'div', { className: 'dsw-step' },
			h( RadioCards, { name: 'nivel', legend: '¿Qué tan completo quieres tu sitio?', value: p.nivel || 'completo', onChange: ( v ) => set( { nivel: v, pages: [] } ), options: Object.keys( s.levels || {} ).map( ( k ) => ( { key: k, title: s.levels[ k ][ 0 ], badge: 'completo' === k ? 'Recomendado' : '', text: s.levels[ k ][ 1 ], more: s.levels[ k ][ 2 ] + ' ' + price( k ) } ) ) } ),
			'personal' === clase ? h( Field, { name: 'achievements', label: 'Tu trayectoria y logros', textarea: true, value: Array.isArray( p.achievements ) ? p.achievements.join( '\n' ) : ( p.achievements || '' ), onChange: ( v ) => set( { achievements: v } ), help: 'Opcional. Uno por línea, sólo lo que puedas respaldar.' } ) : null,
			'institucion' === clase ? h( Field, { name: 'impact', label: 'Su impacto en cifras', textarea: true, value: asLines( p.impact, 'number', 'text' ), onChange: ( v ) => set( { impact: v } ), placeholder: '120 — familias apoyadas', help: 'Opcional. Una cifra real por línea: número, una raya y qué es.' } ) : null,
			'institucion' === clase ? h( Field, { name: 'donate_url', label: 'Enlace para donar', type: 'url', value: p.donate_url || '', onChange: ( v ) => set( { donate_url: v } ), help: 'Opcional. La página de pago donde reciben donativos (https).' } ) : null,
			'institucion' !== clase ? h( Field, { name: 'guarantee', label: 'Tu garantía o compromiso', value: p.guarantee || '', onChange: ( v ) => set( { guarantee: v } ), help: 'Opcional. Sólo si de verdad la das; si no, tu sitio no habla de garantías.' } ) : null,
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
				h( 'div', { className: 'dsw-choices' }, Object.keys( s.tones ).map( ( key ) => h( Choice, { key, on: ( p.tone || 'cercano' ) === key, onClick: () => set( { tone: key } ) }, s.tones[ key ] ) ) ) ),
			// Opcional y SÓLO lo que escribe la persona: la IA nunca inventa testimonios ni nombres.
			h( Field, { name: 'testimonials', label: 'Lo que dicen tus clientes', textarea: true, value: asLines( p.testimonials, 'text', 'name' ), onChange: ( v ) => set( { testimonials: v } ), placeholder: 'Me atendieron muy bien — Ana López', help: 'Opcional. Una opinión real por línea: lo que dijo, una raya y su nombre. Si no escribes ninguna, tu sitio no muestra testimonios.' } ),
			h( Field, { name: 'team', label: 'Tu equipo', textarea: true, value: asLines( p.team, 'name', 'role' ), onChange: ( v ) => set( { team: v } ), placeholder: 'Dra. Laura Fe — Medicina general', help: 'Opcional. Una persona por línea: nombre, una raya y lo que hace.' } ) );
	}

	/** Una lista de pares (testimonios, equipo) como líneas «primero — segundo» para editarla. */
	function asLines( v, a, b ) {
		return Array.isArray( v ) ? v.map( ( x ) => x[ a ] + ' — ' + x[ b ] ).join( '\n' ) : ( v || '' );
	}

	function StepCreate( { s, onBuild, busy } ) {
		const est = s.estimate || {};
		const n = ( s.plan || [] ).length;
		return h( 'div', { className: 'dsw-step' },
			h( 'p', { className: 'dsw-lead' }, 'Vamos a crear ' + n + ( 1 === n ? ' página' : ' páginas' ) + ', tu encabezado con tu logo y tu menú, y tu pie con tus datos de contacto. Todo queda en borrador: lo ves antes de publicarlo.' ),
			h( 'ul', { className: 'dsw-plan' }, ( s.plan || [] ).map( ( k ) => h( 'li', { key: k }, s.pages[ k ] ) ) ),
			est.available ? h( 'div', { className: 'dsw-option' },
				h( 'strong', null, 'Con textos escritos por la IA para tu negocio' ),
				h( 'span', null, false === est.known ? 'Es una consulta a la IA de DIGITALÍSIMO (o dos, si la respuesta llega cortada), pero ahora no puedo calcular cuánto cuesta.' : 'Cuesta ' + est.text + ' (una consulta a la IA de DIGITALÍSIMO). Si la respuesta llega cortada se hace otra, sólo por lo que falte' + ( est.max_text && est.max_text !== est.text ? '; en total, como mucho ' + est.max_text : '' ) + '.' ),
				h( 'button', { type: 'button', className: 'dsw-button dsw-primary', disabled: busy, onClick: () => onBuild( true ) }, 'Crear mi sitio con IA' ) ) : null,
			h( 'div', { className: 'dsw-option' },
				h( 'strong', null, est.available ? 'Sin IA' : 'Con textos hechos con tus datos' ),
				h( 'span', null, est.available ? 'Gratis: los textos se arman con tus datos y los puedes cambiar después.' : 'Gratis. Este sitio todavía no tiene la IA de DIGITALÍSIMO conectada; los textos se arman con tus datos.' ),
				h( 'button', { type: 'button', className: 'dsw-button ' + ( est.available ? 'dsw-secondary' : 'dsw-primary' ), disabled: busy, onClick: () => onBuild( false ) }, est.available ? 'Crear mi sitio sin IA' : 'Crear mi sitio' ) ) );
	}

	function Progress( { build, stopped, onResume } ) {
		return h( 'div', { className: 'dsw-step dsw-progress-step', role: 'status', 'aria-live': 'polite' },
			h( 'p', { className: 'dsw-lead' }, build.next ? build.next + '…' : 'Terminando…' ),
			h( 'div', { className: 'dsw-progress', 'aria-hidden': 'true' }, h( 'span', { style: { width: Math.max( 4, build.progress || 0 ) + '%' } } ) ),
			h( 'p', { className: 'dsw-help' }, build.progress + '%' ),
			stopped ? h( 'button', { type: 'button', className: 'dsw-button dsw-primary', onClick: onResume }, 'Seguir donde se quedó' ) : null );
	}

	function Done( { build, onPublish, onEdit, onRedesign, onRevert, onExpand, busy } ) {
		const [ ask, setAsk ] = useState( false );
		const published = !! build.published;
		const draft = build.pages.filter( ( x ) => 'borrador' === x.status ).length;
		const prompt = encodeURIComponent( 'Quiero cambiar algo de mi sitio: ' );
		const more = config.expand || ( build.expand || null );
		return h( 'div', { className: 'dsw-step' },
			h( 'p', { className: 'dsw-lead' }, published ? ( draft ? 'Tu sitio está publicado. Tienes ' + draft + ( 1 === draft ? ' página' : ' páginas' ) + ' en borrador.' : 'Tu sitio está publicado.' ) : 'Tu sitio está listo en borrador. Revísalo y, cuando te guste, publícalo con un clic.' ),
			build.notes && build.notes.length ? h( 'p', { className: 'dsw-note' }, build.notes.join( ' ' ) ) : null,
			build.design ? h( 'p', { className: 'dsw-help' }, 'Tu diseño: ' + build.design + ( build.has_logo ? ' Colores de tu logo, encabezado y pie nuevos, sólo para este sitio.' : ' Encabezado y pie nuevos, sólo para este sitio.' ) ) : null,
			build.pending ? h( 'p', { className: 'dsw-note' }, 'Lo nuevo de tu sitio está listo, pero todavía no se ve: quien visita tu sitio lo sigue viendo como antes. Pulsa «Publicar» para que aparezcan las páginas y secciones nuevas y se pongan al día Inicio, tu encabezado, tu pie y el menú.' ) : null,
			h( 'ul', { className: 'dsw-pages' }, build.pages.map( ( pg ) => h( 'li', { key: pg.key },
				h( 'span', { className: 'dsw-page-title' }, pg.title, h( 'small', null, ' · ' + pg.status ) ),
				h( 'a', { className: 'dsw-link', href: pg.preview, target: '_blank', rel: 'noopener' }, 'Ver' ),
				h( 'a', { className: 'dsw-link', href: pg.edit }, 'Editar' ) ) ) ),
			h( 'div', { className: 'dsw-actions' },
				! published || draft || build.pending ? ( ask
					? h( 'div', { className: 'dsw-confirm', role: 'alertdialog', 'aria-label': 'Publicar' },
						h( 'span', null, '¿Publicar ' + ( published ? 'las páginas en borrador' : 'todo tu sitio' ) + '? Desde ese momento cualquiera lo puede ver.' ),
						h( 'button', { type: 'button', className: 'dsw-button dsw-primary', disabled: busy, onClick: () => { setAsk( false ); onPublish(); } }, 'Sí, publicar' ),
						h( 'button', { type: 'button', className: 'dsw-button dsw-secondary', onClick: () => setAsk( false ) }, 'No' ) )
					: h( 'button', { type: 'button', className: 'dsw-button dsw-primary', disabled: busy, onClick: () => setAsk( true ) }, published ? 'Publicar lo que está en borrador' : 'Publicar todo' ) ) : null,
				published ? h( 'a', { className: 'dsw-button dsw-secondary', href: config.home, target: '_blank', rel: 'noopener' }, 'Ver mi sitio' ) : null,
				h( 'a', { className: 'dsw-button dsw-secondary', href: ( config.assistant || '' ) + '&new=1&prompt=' + prompt }, 'Corregir con el Asistente' ),
				! published ? h( 'button', { type: 'button', className: 'dsw-button dsw-secondary', disabled: busy, onClick: onRedesign }, 'Ver otro diseño (gratis)' ) : null,
				build.expand && build.expand.level ? h( 'button', { type: 'button', className: 'dsw-button dsw-secondary', disabled: busy, onClick: () => onExpand( false ), title: 'Agrega páginas y secciones sin rehacer lo que ya tienes' }, 'Ampliar sitio web a «' + build.expand.label + '» (gratis)' ) : null,
				build.expand && build.expand.level && build.expand.available ? h( 'button', { type: 'button', className: 'dsw-button dsw-ghost', disabled: busy, onClick: () => onExpand( true ) }, 'Ampliar con textos de IA (' + price( build.expand ) + ')' ) : null,
				published && build.reverted && ! build.active ? h( 'button', { type: 'button', className: 'dsw-button dsw-secondary', disabled: busy, onClick: () => { if ( window.confirm( '¿Volver al diseño nuevo? Tu sitio vuelve a usar los colores, la letra, el encabezado y el pie nuevos' + ( draft ? ' y se publican ' + draft + ( 1 === draft ? ' página que está' : ' páginas que están' ) + ' en borrador' : '' ) + '. Desde ese momento cualquiera lo puede ver.' ) ) { onPublish( true ); } } }, 'Volver al diseño nuevo' ) : null,
				build.can_revert ? h( 'button', { type: 'button', className: 'dsw-button dsw-ghost', disabled: busy, onClick: onRevert }, 'Volver al diseño anterior' ) : null,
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
		const [ stopped, setStopped ] = useState( false );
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

		// Paso a paso hasta terminar. Los textos de la IA pueden tardar más que la espera del servidor web (504, 524…): el paso
		// sigue vivo en el sitio, así que no es un error; se vuelve a preguntar hasta que termine, sin pedirlos otra vez.
		const run = () => {
			let waited = 0;
			setStopped( false );
			const loop = () => api( 'step', {} ).then( ( b ) => {
				waited = 0;
				setS( ( prev ) => Object.assign( {}, prev, { build: b } ) );
				if ( b.done ) {
					setView( 'done' );
					return;
				}
				return loop();
			}, ( e ) => {
				const alive = BUSY === e.code || ( ! e.code && ( ! e.status || e.status >= 500 || 408 === e.status || 200 === e.status ) );
				if ( ! alive || waited >= PATIENCE ) {
					throw e;
				}
				waited += 5;
				return wait( 5 ).then( loop );
			} );
			return loop().catch( ( e ) => { setStopped( true ); setError( e.message + ' Sigue donde se quedó, sin cobrarte otra vez lo ya escrito.' ); } );
		};
		const resume = () => { setError( '' ); run(); };
		const build = ( ai ) => {
			setError( '' );
			setBusy( true );
			let unsaved = true;
			save().then( () => { unsaved = false; return api( 'build', { ai } ); } ).then( ( b ) => {
				setS( ( prev ) => Object.assign( {}, prev, { build: b } ) );
				setView( 'build' );
				return run();
			} ).catch( ( e ) => {
				if ( BUSY !== e.code ) {
					setError( e.message );
					return;
				}
				// Ya hay una creación en curso (otra pestaña, o la que cortó el servidor web): se sigue esa. Si lo que no
				// se guardó fueron los datos, se dice.
				if ( unsaved ) {
					setError( e.message );
				}
				return api( 'state' ).then( load ).then( () => { setView( 'build' ); return run(); } );
			} ).catch( ( e ) => setError( e.message ) ).then( () => setBusy( false ) );
		};
		// «Ver otro diseño»: el mismo sitio con otras secciones, letra y forma (no vuelve a llamar a la IA).
		const redesign = () => {
			setError( '' );
			setBusy( true );
			api( 'redesign', {} ).then( ( b ) => {
				setS( ( prev ) => Object.assign( {}, prev, { build: b } ) );
				setView( 'build' );
				return run();
			} ).catch( ( e ) => setError( e.message ) ).then( () => setBusy( false ) );
		};
		// «Ampliar sitio web»: sube al siguiente nivel sin rehacer lo que ya existe (con su costo antes, o gratis).
		const expand = ( ai ) => {
			const b0 = s.build || {};
			if ( b0.published && ! window.confirm( 'Vamos a agregar páginas y secciones a tu sitio. Lo nuevo queda en borrador y tu sitio publicado no cambia: Inicio, tu encabezado, tu pie y el menú se ponen al día cuando pulses «Publicar». Lo que cambiaste a mano no se toca. ¿Seguimos?' ) ) {
				return;
			}
			setError( '' );
			setBusy( true );
			api( 'expand', { ai } ).then( ( b ) => {
				setS( ( prev ) => Object.assign( {}, prev, { build: b } ) );
				setView( 'build' );
				return run();
			} ).catch( ( e ) => setError( e.message ) ).then( () => setBusy( false ) );
		};
		const revert = () => {
			setBusy( true );
			setError( '' );
			api( 'revert', {} ).then( ( b ) => { setNotice( b.note || '' ); setS( ( prev ) => Object.assign( {}, prev, { build: b } ) ); } ).catch( ( e ) => setError( e.message ) ).then( () => setBusy( false ) );
		};
		const publish = ( design ) => {
			setBusy( true );
			setError( '' );
			api( 'publish', true === design ? { design: true } : {} ).then( ( b ) => setS( ( prev ) => Object.assign( {}, prev, { build: b } ) ) ).catch( ( e ) => setError( e.message ) ).then( () => setBusy( false ) );
		};

		if ( ! s || ! p ) {
			return h( 'div', { className: 'dsw-root' }, error ? h( 'p', { className: 'dsw-error', role: 'alert' }, error ) : h( 'p', { role: 'status' }, 'Cargando…' ) );
		}
		const title = 'build' === view ? 'Creando tu sitio' : ( 'done' === view ? 'Tu sitio' : STEPS[ step ] );
		let body;
		if ( 'build' === view ) {
			body = h( Progress, { build: s.build, stopped, onResume: resume } );
		} else if ( 'done' === view ) {
			body = h( Done, { build: s.build, busy, onPublish: publish, onRedesign: redesign, onRevert: revert, onExpand: expand, onEdit: () => { setView( 'steps' ); setStep( 0 ); } } );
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
