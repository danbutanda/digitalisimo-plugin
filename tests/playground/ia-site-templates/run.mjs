// Conductor del ensayo de plantillas (ia-site-templates.sh): node run.mjs <puerto> <host> <carpeta de resultados>
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';
const [ , , port, host, out ] = process.argv;
const token = fs.readFileSync( `${ out }/probe/token.txt`, 'utf8' ).trim();
const base = `http://127.0.0.1:${ port }`;
const only = process.env.ONLY ? new RegExp( process.env.ONLY ) : null;
// WHO=restringida: todo el ensayo como quien administra el sitio pero no tiene HTML libre.
const WHO = process.env.WHO ? { como: process.env.WHO } : {};
let checks = 0;
const bad = [];
function expect( ok, what, extra ) {
	++checks;
	if ( ! ok ) {
		bad.push( what );
		const said = extra && extra.herramientas && ! /herramienta entra/.test( what ) ? { ...extra, herramientas: undefined } : extra;
		console.log( `  FALLA: ${ what }${ said === undefined ? '' : ' → ' + JSON.stringify( said ).slice( 0, 1500 ) }` );
	}
}
async function step( paso, more = {} ) {
	const res = await fetch( `${ base }/?rest_route=${ encodeURIComponent( '/digi-tpl/v1/paso' ) }`, { method: 'POST', headers: { Host: host, 'X-Digi-Tpl': token, 'Content-Type': 'application/json' }, body: JSON.stringify( { paso, ...more } ), signal: AbortSignal.timeout( 600000 ) } );
	const text = await res.text();
	let data;
	try {
		data = JSON.parse( text );
	} catch ( e ) {
		data = { roto: text.slice( 0, 1500 ), http: res.status };
	}
	expect( ! data.roto && ! data.code && ! ( data.php || [] ).length, `${ paso }: sin avisos ni errores de PHP`, data.roto || data.code ? data : data.php );
	return data;
}
const visit = async ( query ) => ( await fetch( `${ base }/${ query }`, { headers: { Host: host }, signal: AbortSignal.timeout( 300000 ) } ) ).text();
const photo = () => step( 'foto' );
const same = ( a, b ) => JSON.stringify( [ a.plantillas, a.registro ] ) === JSON.stringify( [ b.plantillas, b.registro ] );
const differ = ( a, b ) => Object.keys( { ...a.plantillas, ...b.plantillas } ).filter( ( id ) => JSON.stringify( a.plantillas[ id ] ) !== JSON.stringify( b.plantillas[ id ] ) ).map( ( id ) => {
	const x = a.plantillas[ id ] || {}, y = b.plantillas[ id ] || {};
	return [ id, Object.keys( { ...x, ...y } ).filter( ( k ) => JSON.stringify( x[ k ] ) !== JSON.stringify( y[ k ] ) ).map( ( k ) => ( 'meta' === k ? Object.keys( { ...x.meta, ...y.meta } ).filter( ( m ) => JSON.stringify( x.meta?.[ m ] ) !== JSON.stringify( y.meta?.[ m ] ) ).map( ( m ) => [ m, x.meta?.[ m ], y.meta?.[ m ] ] ) : [ k, x[ k ], y[ k ] ] ) ) ];
} );
const ask = ( input, more = {} ) => step( 'mensaje', { ...WHO, llamada: { input, ...( more.name ? { name: more.name } : {} ) }, ...more } );
const yes = ( asked, more = {} ) => step( 'respuesta', { ...WHO, conversacion: asked.conversacion, accion: asked.tarjeta?.id, decision: 'approve', casilla: asked.tarjeta?.ack ? '1' : '', ...more } );
const mcp = ( entrada, more = {} ) => step( 'mcp', { ...WHO, entrada, confirmar: 1, ...more } );
const tech = /include\/|exclude\/|template_id|turn_on|settings|triggers|rules|conditions|digitalisimo|elementor|widget/i;

/** El camino de la persona: proponer (nada cambia), sí, comprobar y deshacer (todo idéntico). */
async function round( what, input, { card, ack, after, back = true, public: look, como } = {} ) {
	const before = await photo();
	const who = como ? { como } : {};
	const asked = await ask( input, who );
	expect( asked.tarjeta, `${ what }: sale la tarjeta`, asked );
	if ( ! asked.tarjeta ) {
		return null;
	}
	if ( process.env.VER ) {
		console.log( `  · ${ asked.tarjeta.text }${ asked.tarjeta.ack ? ' [casilla]' : '' }` );
	}
	expect( same( before, await photo() ), `${ what }: antes del sí no cambia nada` );
	expect( ! tech.test( asked.tarjeta.text ), `${ what }: la tarjeta va en llano`, asked.tarjeta.text );
	for ( const re of [].concat( card || [] ) ) {
		expect( re.test( asked.tarjeta.text ), `${ what }: la tarjeta dice ${ re }`, asked.tarjeta.text );
	}
	expect( Boolean( asked.tarjeta.ack ) === Boolean( ack ), `${ what }: ${ ack ? 'pide' : 'no pide' } casilla`, asked.tarjeta );
	const done = await yes( asked, who );
	expect( done.resultado?.estado === 'ok', `${ what }: se hace`, done );
	if ( look ) {
		await look( 'hecho' );
	}
	if ( after ) {
		await after( done.resultado?.datos || {} );
	}
	if ( back ) {
		const undo = await ask( { action: 'undo', ...( done.resultado?.datos?.change_id ? { change_id: done.resultado.datos.change_id } : {} ) }, { conversacion: asked.conversacion, dice: 'Mejor no, deshazlo', ...who } );
		expect( undo.tarjeta, `${ what }: deshacer también sale en tarjeta`, undo );
		const undone = await yes( undo, who );
		expect( undone.resultado?.estado === 'ok', `${ what }: se deshace`, undone );
		const end = await photo();
		if ( back === true ) {
			expect( same( before, end ), `${ what }: deshacer deja todo idéntico`, [ differ( before, end ), before.registro, end.registro ] );
		}
		if ( look ) {
			await look( 'deshecho' );
		}
	}
	return done;
}

const parts = [];
const part = ( name, run ) => parts.push( [ name, run ] );
const P = await step( 'preparar' );
if ( ! P.principal ) {
	process.exit( 1 );
}
const HOME = '', CONTACT = `?page_id=${ P.contacto }`, NEWS = `?p=${ P.noticia }`, OTHER = `?p=${ P.otra }`, LOST = '?p=999999', FIND = '?s=noticia', CAT = `?cat=${ P.cat }`;
const shows = async ( where, text, yes, what ) => { const html = await visit( where ); expect( html.includes( text ) === yes, `${ what }: «${ text }» ${ yes ? 'sale' : 'no sale' } en ${ where || 'la portada' }`, html.length ); };

part( 'leer', async () => {
	const peso = await step( 'peso' );
	console.log( `  peso (caracteres): site-templates ${ peso.todas[ 'digitalisimo-ia-site-templates' ] }; las dos que sustituye en el chat, ${ ( peso.todas[ 'digitalisimo-manage-site-parts' ] || 0 ) + ( peso.todas[ 'digitalisimo-list-site-parts' ] || 0 ) }; todo lo del chat, ${ peso.chat }` );
	const list = ( await mcp( { action: 'list' } ) ).ok;
	const row = ( id ) => list.plantillas.find( ( r ) => r.template_id === id );
	expect( list.total === 5 && row( P.principal ).se_ve === 'en todo el sitio' && row( P.principal ).estado === 'encendida' && row( P.campana ).estado === 'apagada', 'list: cada plantilla con su estado y su lugar', list );
	for ( const [ type, want ] of [ [ 'header', 'singular/in_category' ], [ 'single-post', 'singular/post' ], [ 'archive', 'archive/category' ], [ 'error-404', 'singular/not_found404' ] ] ) {
		const all = ( await mcp( { action: 'list', what: 'conditions', type } ) ).ok;
		expect( all?.condiciones?.some( ( c ) => c.condicion === want ), `list conditions ${ type }: trae ${ want }`, all );
		expect( ! all?.condiciones?.some( ( c ) => /^«|ya no reconoce/.test( c.donde ) ), `list conditions ${ type }: todas se dicen en llano`, all?.condiciones?.filter( ( c ) => /^«|ya no reconoce/.test( c.donde ) ) );
	}
	const pop = ( await mcp( { action: 'list', what: 'popup' } ) ).ok;
	expect( Object.keys( pop.triggers ).length === 7 && Object.keys( pop.rules ).length === 9, 'list popup: los siete disparadores y las nueve reglas del constructor', [ Object.keys( pop.triggers ), Object.keys( pop.rules ) ] );
	expect( JSON.stringify( pop ).length < 11000, 'list popup: cabe', JSON.stringify( pop ).length );
	const one = ( await mcp( { action: 'get', template: 'Principal' } ) ).ok;
	expect( one.condiciones?.[ 0 ] === 'include/general' && one.piezas === 3 && ! JSON.stringify( one ).includes( '_nonce' ), 'get: la plantilla por su nombre, sin permisos de un solo uso', one );
	const chat = await ask( { action: 'list' }, { dice: '¿qué plantillas tengo?' } );
	expect( chat.resultado?.estado === 'ok' && ! chat.tarjeta && chat.herramientas.includes( 'digitalisimo-ia-site-templates' ) && ! chat.herramientas.includes( 'digitalisimo-manage-site-parts' ), 'chat: al hablar de plantillas la herramienta entra sola, y no la que borra para siempre', chat.herramientas );
} );

part( 'encender', async () => {
	await round( 'condiciones de una apagada', { action: 'conditions', template_id: P.campana, conditions: [ 'include/singular/page/Contacto' ] }, { card: [ /la cabecera «Campaña»/, /la página «Contacto»/, /apagada/ ] } );
	const set = await yes( await ask( { action: 'conditions', template_id: P.campana, conditions: [ 'include/singular/page/Contacto' ] } ) );
	expect( set.resultado?.estado === 'ok', 'condiciones puestas', set );
	await round( 'encender en una página', { action: 'turn_on', template: 'Campaña' }, {
		card: [ /Voy a encender/, /En la página «Contacto» deja de verse la cabecera «Principal»/ ],
		public: async ( when ) => {
			await shows( CONTACT, 'CABECERA CAMPANA', when === 'hecho', `encender, ${ when }` );
			await shows( CONTACT, 'CABECERA PRINCIPAL', when !== 'hecho', `encender, ${ when }` );
			await shows( HOME, 'CABECERA PRINCIPAL', true, `encender, ${ when }` );
			await shows( HOME, 'CABECERA CAMPANA', false, `encender, ${ when }` );
		},
	} );
	await yes( await ask( { action: 'conditions', template_id: P.campana, conditions: [ 'include/general', 'exclude/singular/post' ] } ) );
	await round( 'encender en todo el sitio, menos las entradas', { action: 'turn_on', template_id: P.campana }, {
		card: [ /En todo el sitio \(salvo en todas las entradas\) deja de verse la cabecera «Principal»/, /menos en todas las entradas/, /todo tu sitio/ ],
		public: async ( when ) => {
			for ( const where of [ HOME, CONTACT, LOST, FIND, CAT ] ) {
				await shows( where, 'CABECERA CAMPANA', when === 'hecho', `todo el sitio, ${ when }` );
			}
			await shows( NEWS, 'CABECERA PRINCIPAL', true, `todo el sitio, ${ when }` );
			await shows( NEWS, 'CABECERA CAMPANA', false, `todo el sitio, ${ when }` );
		},
	} );
	await yes( await ask( { action: 'conditions', template_id: P.campana, conditions: [] } ) );
	expect( ! ( await photo() ).plantillas[ P.campana ].meta._elementor_conditions, 'una lista vacía es en ningún lado, no en todo el sitio' );
} );

part( 'lugares', async () => {
	// Quién se ve en cada tipo de página, dicho por la herramienta y comprobado como visitante.
	const cases = [
		[ [ 'include/singular/post' ], { [ NEWS ]: 1, [ OTHER ]: 1, [ HOME ]: 0, [ CAT ]: 0 } ],
		[ [ 'include/singular/in_category/Noticias' ], { [ NEWS ]: 1, [ OTHER ]: 0, [ CAT ]: 0 } ],
		[ [ 'include/archive/category/Noticias' ], { [ CAT ]: 1, [ NEWS ]: 0, [ FIND ]: 0 } ],
		[ [ 'include/front_page' ], { [ HOME ]: 1, [ CONTACT ]: 0 } ],
		[ [ 'include/not_found404' ], { [ LOST ]: 1, [ HOME ]: 0 } ],
		[ [ 'include/archive/search' ], { [ FIND ]: 1, [ CAT ]: 0 } ],
		[ [ 'include/singular', 'exclude/singular/front_page' ], { [ HOME ]: 0, [ CONTACT ]: 1, [ NEWS ]: 1, [ CAT ]: 0 } ],
		[ [ 'include/by_author/admin' ], { [ NEWS ]: 1, [ CONTACT ]: 1, [ CAT ]: 0 } ],
	];
	await yes( await ask( { action: 'conditions', template_id: P.campana, conditions: [ 'include/singular/post' ] } ) );
	const on = await yes( await ask( { action: 'turn_on', template_id: P.campana } ) );
	expect( on.resultado?.estado === 'ok', 'lugares: encendida', on );
	for ( const [ conditions, want ] of cases ) {
		const asked = await ask( { action: 'conditions', template_id: P.campana, conditions } );
		if ( asked.tarjeta ) {
			const done = await yes( asked );
			expect( done.resultado?.estado === 'ok', `lugares ${ conditions }: se hace`, done );
		} else {
			expect( asked.resultado?.datos?.sin_cambios, `lugares ${ conditions }: propone o ya está`, asked );
		}
		for ( const [ where, sees ] of Object.entries( want ) ) {
			await shows( where, 'CABECERA CAMPANA', Boolean( sees ), `lugares ${ conditions }` );
		}
	}
	const off = await ask( { action: 'turn_off', template_id: P.campana } );
	expect( off.tarjeta?.text.includes( 'Principal' ) && ! off.tarjeta.ack, 'apagar dice cuál se verá', off.tarjeta );
	await yes( off );
	await yes( await ask( { action: 'conditions', template_id: P.campana, conditions: [] } ) );
	for ( const [ conditions, re ] of [ [ [ 'include/singular/page/No existe' ], /No encontré/ ], [ [ 'include/marte' ], /no vale/ ], [ [ 'general' ], /empieza con include/ ], [ [ 'exclude/singular/post' ], /al menos un include/ ], [ [ 'include/general', 'exclude/general' ], /se vea y que no se vea/ ], [ [ 'include/singular/by_author' ], /falta de cuál/ ], [ [ 'include/singular/front_page/3' ], /sobra/ ], [ [ 'include/singular/page/999999' ], /No encontré/ ] ] ) {
		const before = await photo();
		const no = await ask( { action: 'conditions', template_id: P.campana, conditions } );
		expect( ! no.tarjeta && re.test( no.resultado?.detalle || '' ) && same( before, await photo() ), `lugares: ${ conditions } se rechaza sin tarjeta y diciendo por qué`, no.resultado );
	}
} );

part( 'cabecera', async () => {
	const pelona = await ask( { action: 'turn_on', template_id: P.pelona } );
	expect( ! pelona.tarjeta && /no lleva el logo/.test( pelona.resultado?.detalle || '' ), 'una cabecera sin logo no quita la que lo lleva', pelona.resultado );
	const sin = await mcp( { action: 'turn_on', template_id: P.pelona } );
	expect( /no lleva el logo/.test( sin.error || '' ), 'tampoco por el MCP, y dice por qué', sin );
	await round( 'apagar la única cabecera', { action: 'turn_off', template_id: P.principal }, {
		ack: true, card: [ /no quedará ninguna cabecera/, /logo/, /todo tu sitio/ ],
		public: async ( when ) => { await shows( HOME, 'CABECERA PRINCIPAL', when !== 'hecho', `sin cabecera, ${ when }` ); },
	} );
	await round( 'papelera del único pie', { action: 'trash', template_id: P.pie }, {
		ack: true, card: [ /papelera/, /ningún pie/ ],
		after: async () => { const p = await photo(); expect( p.plantillas[ P.pie ].post_status === 'trash', 'el pie está en la papelera, no borrado' ); },
		public: async ( when ) => { await shows( HOME, 'PIE GENERAL', when !== 'hecho', `papelera, ${ when }` ); },
	} );
	const two = await mcp( { action: 'turn_off', template_id: P.principal }, { confirmar: 0 } );
	expect( two.primera && ( await photo() ).plantillas[ P.principal ].post_status === 'publish', 'por el MCP, quedarse sin cabecera pide el segundo paso y la primera llamada no hace nada', two );
	const old = await mcp( { operations: [ { action: 'delete', post_id: P.principal } ] }, { herramienta: 'elementor/manage-site-parts' } );
	expect( /papelera/.test( old.error || '' ) && ( await photo() ).plantillas[ P.principal ], 'manage-site-parts ya no borra para siempre', old );
	const odd = await mcp( { operations: [ { action: 'update', post_id: P.principal, conditions: [] } ] }, { herramienta: 'elementor/manage-site-parts' } );
	expect( /TODO el sitio/.test( odd.error || '' ), 'ni pone en todo el sitio una lista vacía', odd );
	const chat = await ask( { post_id: P.campana }, { name: 'digitalisimo-publish-document' } );
	expect( ! chat.tarjeta && /turn_on/.test( chat.resultado?.detalle || '' ), 'en el chat, una plantilla se enciende por aquí, que dice cuál deja de verse', chat.resultado );
} );

part( 'codigo', async () => {
	await round( 'encender un pie con código', { action: 'turn_on', template_id: P.guion }, {
		ack: true, card: [ /código/, /pie de página «Pie general»/ ],
		after: async () => { expect( ( await visit( CONTACT ) ).includes( 'window.medir=1' ), 'el código corre sólo después del sí' ); },
		public: async ( when ) => { await shows( CONTACT, 'PIE CON GUION', when === 'hecho', `código, ${ when }` ); await shows( NEWS, 'PIE CON GUION', false, `código, ${ when }` ); },
		back: 'aparte',
	} );
	const mudo = await mcp( { action: 'turn_on', template_id: P.guion }, { confirmar: 0 } );
	expect( mudo.primera, 'por el MCP, el código pide el segundo paso', mudo );
	const firme = await mcp( { action: 'turn_on', template_id: P.guion } );
	expect( firme.ok?.ok, 'y con el código de confirmación se hace', firme );
	const quita = await mcp( { action: 'undo' }, { confirmar: 0 } );
	expect( quita.primera && /código/.test( quita.primera.text ), 'al deshacer, lo que deja de correr también se dice', quita );
	await mcp( { action: 'undo' } );
} );

part( 'nombre', async () => {
	await round( 'renombrar', { action: 'rename', template_id: P.principal, title: 'Principal & «nueva»' }, { card: [ /se llamará/ ], after: async () => { const p = await photo(); expect( p.plantillas[ P.principal ].post_title === 'Principal & nueva' || /Principal/.test( p.plantillas[ P.principal ].post_title ), 'el nombre queda' ); } } );
	// Lo pendiente de una persona sigue a la vista después de cambiar el nombre: la fecha no se mueve.
	await step( 'hacer', { ...WHO, que: 'pendiente', id: P.principal } );
	await yes( await ask( { action: 'rename', template_id: P.principal, title: 'Otro nombre' } ) );
	expect( ( await step( 'hacer', { ...WHO, que: 've_pendiente', id: P.principal } ) ).ve, 'renombrar no esconde los cambios sin publicar' );
	await yes( await ask( { action: 'rename', template_id: P.principal, title: 'Principal' } ) );
	const set = await ask( { action: 'settings', template_id: P.principal, settings: { content_wrapper_html_tag: 'nav' } } );
	expect( ! set.tarjeta && /sin publicar/.test( set.resultado?.detalle || '' ), 'los ajustes no se cambian encima de cambios sin publicar', set.resultado );
	await shows( HOME, 'CABECERA PENDIENTE', false, 'lo pendiente no se publica solo' );
	const race = await ask( { action: 'rename', template_id: P.pie, title: 'Pie dos' } );
	await step( 'hacer', { que: 'renombrar', id: P.pie, valor: 'Pie de otra persona' } );
	const late = await yes( race );
	expect( late.resultado?.estado !== 'ok' && ( await photo() ).plantillas[ P.pie ].post_title === 'Pie de otra persona', 'si alguien la cambió entre la tarjeta y el sí, no se escribe', late.resultado );
	await step( 'hacer', { que: 'renombrar', id: P.pie, valor: 'Pie general' } );
	const con = await ask( { action: 'turn_off', template_id: P.campana } );
	expect( ! con.tarjeta && con.resultado?.datos?.sin_cambios, 'apagar una apagada: ya está así', con );
	await step( 'hacer', { que: 'abrir', id: P.campana } );
	const busy = await ask( { action: 'rename', template_id: P.campana, title: 'X' } );
	expect( ! busy.tarjeta && /Editora tiene/.test( busy.resultado?.detalle || '' ), 'si otra persona la tiene abierta en el editor, espera', busy.resultado );
	await step( 'hacer', { que: 'cerrar', id: P.campana } );
	const done = await yes( await ask( { action: 'rename', template_id: P.campana, title: 'Mía' } ) );
	await step( 'hacer', { que: 'renombrar', id: P.campana, valor: 'De otra' } );
	const no = await ask( { action: 'undo', change_id: done.resultado.datos.change_id }, { conversacion: 0 } );
	expect( ! no.tarjeta && /no lo deshago/.test( no.resultado?.detalle || '' ), 'no deshace encima de lo que cambió otra persona', no.resultado );
	await step( 'hacer', { que: 'renombrar', id: P.campana, valor: 'Campaña' } );
} );

part( 'copias', async () => {
	const w = ( id, type, settings ) => ( { id, elType: 'widget', widgetType: type, settings, elements: [] } );
	const box = ( id, elements ) => ( { id, elType: 'container', settings: {}, elements, isInner: false } );
	const from = ( await step( 'hacer', { que: 'pagina', valor: 'Origen', arbol: [ box( 'aaa0001', [ w( 'aaa0002', 'heading', { title: 'OFERTA GUARDADA' } ), box( 'aaa0003', [ w( 'aaa0004', 'button', { text: 'Comprar' } ) ] ) ] ), box( 'aaa0005', [ w( 'aaa0006', 'heading', { title: 'OTRA PARTE' } ) ] ) ] } ) ).id;
	await round( 'duplicar', { action: 'duplicate', template_id: P.principal }, { card: [ /copia/, /apagada/ ], back: 'aparte', after: async ( d ) => { const p = await photo(); const c = p.plantillas[ d.post_id ]; expect( c.post_status === 'draft' && ! c.meta._elementor_conditions && c.meta._elementor_data[ 0 ].includes( 'CABECERA PRINCIPAL' ) && c.post_title === 'Principal (copia)', 'la copia lleva lo mismo, apagada y sin su lugar', c ); } } );
	await round( 'guardar una sección', { action: 'save_section', post_id: from, element_id: 'aaa0001', title: 'Oferta' }, { card: [ /biblioteca/, /La página no cambia/ ], back: 'aparte' } );
	const saved = await yes( await ask( { action: 'save_section', post_id: from, element_id: 'aaa0001', title: 'Oferta' } ) );
	const oferta = saved.resultado.datos.post_id;
	const kept = ( await photo() ).plantillas[ oferta ];
	expect( kept.meta._elementor_data[ 0 ].includes( 'OFERTA GUARDADA' ) && ! kept.meta._elementor_data[ 0 ].includes( 'OTRA PARTE' ) && ! kept.meta._elementor_data[ 0 ].includes( 'aaa0002' ), 'la plantilla lleva sólo esa sección, con ids propios', kept.meta._elementor_data );
	expect( ! ( await visit( HOME ) ).includes( 'OFERTA GUARDADA' ), 'guardada en la biblioteca no se ve en el sitio' );
	const tree = async ( id ) => ( await step( 'hacer', { ...WHO, que: 'arbol', id } ) ).arbol;
	const was = await tree( P.contacto );
	const put = await ask( { action: 'insert', template: 'Oferta', post_id: P.contacto, place: { at: 'start' } } );
	expect( /al principio/.test( put.tarjeta?.text || '' ) && /copia/.test( put.tarjeta.text ) && ! put.tarjeta.ack, 'insertar dice dónde y que es una copia', put );
	const did = await yes( put );
	const now = await tree( P.contacto );
	expect( did.resultado?.estado === 'ok' && now.length === was.length + 1 && JSON.stringify( now[ 0 ] ).includes( 'OFERTA GUARDADA' ) && JSON.stringify( now.slice( 1 ) ) === JSON.stringify( was ), 'insertar pone la copia y deja lo demás igual', did.resultado );
	await shows( CONTACT, 'OFERTA GUARDADA', false, 'insertar no publica' );
	const pub = await yes( await ask( { post_id: P.contacto }, { name: 'digitalisimo-publish-document' } ) );
	expect( pub.resultado?.estado === 'ok', 'se publica la página', pub );
	await shows( CONTACT, 'OFERTA GUARDADA', true, 'insertar, ya publicado' );
	const undo = await yes( await ask( { action: 'undo', change_id: did.resultado.datos.change_id }, { conversacion: 0 } ) );
	expect( undo.resultado?.estado === 'ok' && JSON.stringify( await tree( P.contacto ) ) === JSON.stringify( was ), 'deshacer quita justo la copia', undo );
	await yes( await ask( { post_id: P.contacto }, { name: 'digitalisimo-publish-document' } ) );
	const ran = ( await photo() ).rastro;
	const code = await ask( { action: 'insert', template_id: P.guion, post_id: P.contacto } );
	expect( WHO.como ? ! code.tarjeta && /HTML libre/.test( code.resultado?.detalle || '' ) : code.tarjeta?.ack && /código/.test( code.tarjeta.text ), 'insertar algo con código pide casilla (o se niega sin HTML libre)', code );
	expect( ( await photo() ).rastro === ran, 'y nada corrió antes del sí' );
	const json = ( await step( 'hacer', { que: 'exportar', id: P.principal } ) ).json;
	await round( 'importar', { action: 'import', json }, { card: [ /Voy a traer la cabecera «Principal»/, /apagada/ ], ack: false, back: 'aparte', after: async ( d ) => { const c = ( await photo() ).plantillas[ d.post_id ]; expect( c.post_status === 'draft' && c.meta._elementor_template_type[ 0 ] === 'header' && c.meta._elementor_data[ 0 ].includes( 'CABECERA PRINCIPAL' ) && ! c.meta._elementor_conditions, 'lo importado queda apagado y sin lugar', c ); } } );
	const mal = await ask( { action: 'import', json: '{"content":[{"elType":"widget","widgetType":"no-existe","settings":{},"elements":[]}],"type":"header","title":"x"}' } );
	expect( ! mal.tarjeta && /no tiene/.test( mal.resultado?.detalle || '' ), 'importar piezas que el sitio no tiene se dice antes', mal.resultado );
	const guion = await ask( { action: 'import', json: ( await step( 'hacer', { que: 'exportar', id: P.guion } ) ).json } );
	expect( WHO.como ? ! guion.tarjeta && /HTML libre/.test( guion.resultado?.detalle || '' ) : guion.tarjeta?.ack && /código/.test( guion.tarjeta.text ), 'importar código pide casilla (o se niega sin HTML libre)', guion );
	const usada = await yes( await ask( { action: 'trash', template_id: oferta } ) );
	expect( usada.resultado?.estado === 'ok', 'a la papelera', usada );
	await round( 'restaurar', { action: 'restore', template_id: oferta }, { card: [ /apagada/ ] } );
} );

part( 'permisos', async () => {
	const as = ( como ) => async ( entrada ) => step( 'mcp', { entrada, confirmar: 1, como } );
	const autora = as( 'autora' ), editora = as( 'editora' );
	const before = await photo();
	for ( const input of [ { action: 'turn_off', template_id: P.principal }, { action: 'conditions', template_id: P.principal, conditions: [] }, { action: 'trash', template_id: P.principal }, { action: 'rename', template_id: P.principal, title: 'x' }, { action: 'get', template_id: P.principal } ] ) {
		const no = await autora( input );
		expect( no.error && ! no.ok, `una autora no puede ${ input.action } la de otra persona`, no );
	}
	expect( same( before, await photo() ), 'y nada cambió' );
	const mine = await autora( { action: 'create', type: 'popup', title: 'De la autora' } );
	expect( mine.ok?.ok, 'sí crea la suya, como en el constructor', mine );
	await mcp( { action: 'trash', template_id: mine.ok.post_id } );
	expect( ( await editora( { action: 'get', template_id: P.principal } ) ).ok, 'una editora sí ve las del sitio' );
	const secret = JSON.stringify( await mcp( { action: 'get', template_id: P.principal } ) );
	expect( ! /@ejemplo\.test/.test( secret ), 'sin correos hacia el modelo' );
} );

const chrome = process.env.CHROME_PATH;
const wait = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );
let browser = null;
/** Un Chrome para todo el ensayo, por su protocolo; cada visitante va en su propio contexto (sin nada guardado). */
async function open() {
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'digi-tpl-chrome-' ) );
	// Sin salir a internet: las tipografías de fuera, si no contestan, dejan la página a medio cargar.
	const process_ = spawn( chrome, [ '--headless=new', '--no-sandbox', '--disable-gpu', '--host-resolver-rules=MAP * ~NOTFOUND , EXCLUDE 127.0.0.1', `--user-data-dir=${ dir }`, '--remote-debugging-port=0', 'about:blank' ], { stdio: [ 'ignore', 'ignore', 'pipe' ], env: { ...process.env, ...( os.tmpdir().length > 60 ? { TMPDIR: '/tmp' } : {} ) } } ); // Su socket no admite rutas largas.
	const address = await new Promise( ( done, fail ) => { let text = ''; process_.on( 'exit', ( code ) => fail( new Error( `Chrome se cerró (${ code }): ${ text.slice( -600 ) }` ) ) ); process_.on( 'error', fail ); process_.stderr.on( 'data', ( d ) => { text += d; const m = text.match( /ws:\/\/\S+/ ); if ( m ) { done( m[ 0 ] ); } } ); } );
	const socket = new WebSocket( address );
	await new Promise( ( done ) => { socket.onopen = done; } );
	const waiting = {};
	let n = 0;
	// Si Chrome se cae a medio ensayo, lo que se esperaba de él contesta vacío y la comprobación falla, en vez de colgarse.
	socket.onclose = () => Object.values( waiting ).forEach( ( answer ) => answer( { result: {} } ) );
	socket.onmessage = ( e ) => { const m = JSON.parse( e.data ); if ( m.id ) { waiting[ m.id ]( m ); } };
	const send = ( method, params = {}, sessionId ) => new Promise( ( done ) => { if ( 1 !== socket.readyState ) { done( { result: {} } ); return; } waiting[ ++n ] = ( m ) => done( m.result || m ); socket.send( JSON.stringify( { id: n, method, params, ...( sessionId ? { sessionId } : {} ) } ) ); } );
	return { send, visitor: async () => ( await send( 'Target.createBrowserContext' ) ).browserContextId, close: () => { socket.close(); process_.kill(); return dir; } };
}
/** ¿Sale una ventana en esa página? `gesture`: lo que hace el visitante cuando ya cargó; `stay`: cuánto se queda. */
async function popped( query, { gesture = '', width = 1280, who = null, stay = 5000, look: more = '' } = {} ) {
	const { send } = browser;
	const { targetId } = await send( 'Target.createTarget', { url: 'about:blank', browserContextId: who || await browser.visitor() } );
	const { sessionId } = await send( 'Target.attachToTarget', { targetId, flatten: true } );
	const look = async ( expression ) => ( await send( 'Runtime.evaluate', { expression, returnByValue: true }, sessionId ) ).result?.value;
	await send( 'Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false }, sessionId );
	await send( 'Page.navigate', { url: `http://${ host }/${ query }` }, sessionId );
	let ready = false;
	for ( let i = 0; i < 180 && ! ready; i++ ) {
		await wait( 500 );
		ready = await look( `location.href.includes( '${ host }' ) && document.readyState === 'complete' && typeof elementorProFrontend === 'object'` );
	}
	expect( ready, `navegador: ${ query || 'la portada' } carga completa` );
	await wait( 1500 );
	const mouse = ( type, x, y ) => send( 'Input.dispatchMouseEvent', { type, x, y, button: 'mouseMoved' === type ? 'none' : 'left', clickCount: 1 }, sessionId );
	const click = async ( x, y ) => { await mouse( 'mousePressed', x, y ); await mouse( 'mouseReleased', x, y ); };
	if ( 'bajar' === gesture ) {
		await look( 'document.body.style.minHeight = "6000px"; window.scrollTo( 0, 5000 )' );
	} else if ( 'clic' === gesture ) {
		// Sobre un texto de la página, no fuera de ella.
		const [ x, y ] = JSON.parse( await look( '( ( r ) => JSON.stringify( [ r.x + 5, r.y + r.height / 2 ] ) )( document.querySelector( "main, .elementor h2" ).getBoundingClientRect() )' ) );
		await click( x, y );
	} else if ( 'salir' === gesture ) {
		await mouse( 'mouseMoved', 400, 300 );
		// Lo que manda el navegador cuando el cursor sale por arriba.
		await look( 'document.documentElement.dispatchEvent( new MouseEvent( "mouseout", { bubbles: true, clientY: -5, relatedTarget: null } ) )' );
	} else if ( 'boton' === gesture ) {
		const [ x, y ] = JSON.parse( await look( '( ( e ) => { if ( ! e ) { return "[0,0]"; } e.scrollIntoView( { block: "center" } ); const r = e.getBoundingClientRect(); return JSON.stringify( [ r.x + r.width / 2, r.y + r.height / 2 ] ); } )( document.querySelector( "#abre a, a#abre, .abre a, a.abre" ) )' ) );
		await click( x, y );
	}
	let out = false;
	for ( let i = 0; i < stay / 250 && ! out; i++ ) {
		await wait( 250 );
		out = await look( '( ( e ) => Boolean( e && e.offsetHeight && e.textContent.includes( "VENTANA DE AVISO" ) ) )( document.querySelector( ".elementor-popup-modal" ) )' );
	}
	await wait( 500 );
	if ( out && more ) {
		out = await look( more );
	}
	await send( 'Target.closeTarget', { targetId } );
	return out;
}

part( 'ventana', async () => {
	const pop = await ask( { action: 'create', type: 'popup', title: 'Aviso', conditions: [ 'include/singular/page/Contacto' ], triggers: { page_load: { delay: 2 } } }, { dice: 'hazme una ventana emergente de aviso' } );
	expect( ! pop.tarjeta && pop.resultado?.estado === 'ok' && pop.resultado.clase === 'draft', 'crear una ventana no pide tarjeta: nace vacía y apagada', pop );
	const id = pop.resultado.datos.post_id;
	const empty = await ask( { action: 'turn_on', template_id: id }, { dice: 'enciéndela' } );
	expect( ! empty.tarjeta && /vacía/.test( empty.resultado?.detalle || '' ), 'vacía no se enciende', empty.resultado );
	const fill = await ask( { action: 'add', post_id: id, widget_type: 'heading', settings: { title: 'VENTANA DE AVISO' } }, { name: 'digitalisimo-ia-page-widgets', conversacion: pop.conversacion, dice: 'ponle el texto' } );
	expect( ! fill.tarjeta && fill.resultado?.estado === 'ok', 'llenarla tampoco: es un borrador suyo', fill );
	const twist = await ask( { action: 'settings', template_id: id, settings: { width: 420, close_button: true, horizontal_position: 'right' }, rules: { times: { times: 1 } } }, { conversacion: pop.conversacion, dice: 'más chica y una sola vez' } );
	expect( ! twist.tarjeta && twist.resultado?.estado === 'ok', 'ajustarla mientras está apagada, tampoco', twist );
	const saved = ( await photo() ).plantillas[ id ];
	expect( /"?width"?.*420/.test( saved.meta._elementor_page_settings?.[ 0 ] || '' ) && /page_load_delay/.test( saved.meta._elementor_popup_display_settings[ 0 ] ), 'queda guardado como lo guarda el editor', saved.meta );
	await shows( CONTACT, 'VENTANA DE AVISO', false, 'ventana apagada' );
	await round( 'encender la ventana', { action: 'turn_on', template_id: id }, {
		card: [ /la ventana emergente «Aviso»/, /la página «Contacto»/, /2 segundos/, /1 vez/ ],
		public: async ( when ) => { await shows( CONTACT, 'VENTANA DE AVISO', when === 'hecho', `ventana, ${ when }` ); await shows( HOME, 'VENTANA DE AVISO', false, `ventana, ${ when }` ); },
	} );
	await yes( await ask( { action: 'turn_on', template_id: id } ) );
	const wrong = [ [ { triggers: { al_volar: true } }, /no va en triggers/ ], [ { triggers: { page_load: { delay: 'mucho' } } }, /número/ ], [ { triggers: { scrolling_to: true } }, /falta selector/ ], [ { rules: { schedule: { end_date: '2020-01-01 10:00' } } }, /ya pasó/ ], [ { rules: { schedule: { start_date: '2031-02-30' } } }, /no es una fecha/ ], [ { rules: { devices: { devices: [ 'reloj' ] } } }, /opciones/ ], [ { settings: { anchura: 3 } }, /no existe/ ], [ { settings: { post_status: 'publish' } }, /no existe/ ] ];
	for ( const [ more, re ] of wrong ) {
		const no = await ask( { action: 'settings', template_id: id, ...more } );
		expect( ! no.tarjeta && re.test( no.resultado?.detalle || '' ), `ventana: ${ JSON.stringify( more ) } se rechaza diciendo por qué`, no.resultado );
	}
	await round( 'cambiar cuándo sale', { action: 'settings', template_id: id, triggers: { page_load: false, exit_intent: true }, rules: { schedule: { start_date: '2026-01-01 08:00', end_date: '2036-01-01 08:00' } } }, { card: [ /va a salir/, /2036-01-01/, /Se nota en tu sitio/ ] } );
	if ( ! chrome ) {
		console.log( '  sin Chrome (CHROME_PATH): no se abrió la ventana en un navegador' );
		return;
	}
	const set = async ( triggers, rules, settings ) => {
		const done = await yes( await ask( { action: 'settings', template_id: id, triggers: { page_load: false, scrolling: false, click: false, inactivity: false, exit_intent: false, ...triggers }, rules: { times: false, devices: false, schedule: false, logged_in: false, sources: false, page_views: false, ...rules }, ...( settings ? { settings } : {} ) } ) );
		expect( done.resultado?.estado === 'ok', `ventana: queda ${ JSON.stringify( [ triggers, rules ] ) }`, done );
	};
	browser = await open();
	const seen = async ( query, want, what, more ) => { const got = await popped( query, more ); expect( got === want, `navegador: ${ what }`, got ); };
	const me = await browser.visitor();
	await set( { page_load: { delay: 1 } }, { times: { times: 1 } } );
	await seen( CONTACT, true, 'sale al abrir la página donde va', { who: me } );
	await seen( CONTACT, false, 'a la misma persona, una sola vez', { who: me } );
	await seen( HOME, false, 'no sale en otra página' );
	await set( { page_load: { delay: 60 } }, {} );
	await seen( CONTACT, false, 'a los pocos segundos no sale la de 60' );
	await set( { scrolling: { offset: 30 } }, {} );
	await seen( CONTACT, false, 'sin bajar no sale' );
	await seen( CONTACT, true, 'sale al bajar', { gesture: 'bajar' } );
	await set( { click: { times: 1 } }, {} );
	await seen( CONTACT, false, 'sin clic no sale' );
	await seen( CONTACT, true, 'sale al hacer clic', { gesture: 'clic' } );
	await set( { exit_intent: true }, {} );
	await seen( CONTACT, false, 'sin irse no sale' );
	await seen( CONTACT, true, 'sale cuando va a salir', { gesture: 'salir' } );
	await set( { inactivity: { time: 3 } }, {} );
	await seen( CONTACT, true, 'sale tras un rato sin actividad' );
	await set( { page_load: { delay: 0 } }, { devices: { devices: [ 'mobile' ] } } );
	await seen( CONTACT, false, 'sólo en celular: en computadora no', { width: 1280 } );
	await seen( CONTACT, true, 'sólo en celular: en celular sí', { width: 500 } );
	await set( { page_load: true }, { schedule: { start_date: '2035-01-01 08:00' } } );
	await seen( CONTACT, false, 'antes de su fecha no sale' );
	await set( { page_load: true }, { schedule: { start_date: '2026-01-01 08:00', end_date: '2036-01-01 08:00' } } );
	await seen( CONTACT, true, 'dentro de sus fechas sí' );
	await set( {}, { schedule: false }, { open_selector: '.abre' } );
	await seen( CONTACT, false, 'sin disparador no sale sola' );
	const btn = await yes( await ask( { action: 'add', post_id: P.contacto, widget_type: 'button', settings: { text: 'Ver aviso', _css_classes: 'abre' }, place: { at: 'end' } }, { name: 'digitalisimo-ia-page-widgets' } ) );
	await yes( await ask( { post_id: P.contacto }, { name: 'digitalisimo-publish-document' } ) );
	expect( btn.resultado?.estado === 'ok', 'botón puesto', btn );
	await seen( CONTACT, true, 'sale con el botón que la abre', { gesture: 'boton' } );
	// Selectores con comillas, diagonales y signos escapados: el navegador los entiende tal como se guardan.
	await yes( await ask( { action: 'configure', post_id: P.contacto, element_id: btn.resultado.datos.element_id, settings: { _css_classes: 'abre md:x', link: { url: '#/oferta' } } }, { name: 'digitalisimo-ia-page-widgets' } ) );
	await yes( await ask( { post_id: P.contacto }, { name: 'digitalisimo-publish-document' } ) );
	for ( const selector of [ 'a[href="#/oferta"]', '.md\\:x' ] ) {
		await set( {}, {}, { open_selector: selector } );
		await seen( CONTACT, true, `se abre con ${ selector }`, { gesture: 'boton' } );
	}
	// Una barra de aviso, sin fondo ni botón para cerrar: se admite encendida, es baja y el sitio se usa debajo.
	await set( { page_load: { delay: 0 } }, {}, { open_selector: '', overlay: false, close_button: false, vertical_position: 'top', width: { size: 100, unit: 'vw' } } );
	for ( const width of [ 1280, 390 ] ) {
		const bar = await popped( CONTACT, { width, look: '( ( m ) => { const r = m.querySelector( ".dialog-widget-content" ).getBoundingClientRect(); const e = document.elementFromPoint( innerWidth / 2, innerHeight - 40 ); return JSON.stringify( { alto: Math.round( r.height ), arriba: Math.round( r.top ), libre: ! ( e && m.contains( e ) ) } ); } )( document.querySelector( ".elementor-popup-modal" ) )' } );
		const got = JSON.parse( bar || '{}' );
		expect( got.alto > 0 && got.alto < 250 && got.arriba < 40 && got.libre, `navegador: la barra a ${ width } px es baja y deja usar el sitio`, bar );
	}
	const trap = await ask( { action: 'settings', template_id: id, settings: { vertical_position: 'center' } } );
	expect( ! trap.tarjeta && /cómo cerrarla/.test( trap.resultado?.detalle || '' ), 'en medio y sin cómo cerrarla, no', trap.resultado );
	await set( {}, {}, { open_selector: '.abre', overlay: true, close_button: true, vertical_position: 'center', width: 420 } );
	const link = await yes( await ask( { action: 'add', post_id: P.inicio, widget_type: 'button', settings: { text: 'Aviso', _element_id: 'abre', __dynamic__: { link: { name: 'popup', settings: { action: 'open', popup: String( id ) } } } }, place: { at: 'end' } }, { name: 'digitalisimo-ia-page-widgets' } ) );
	await yes( await ask( { post_id: P.inicio }, { name: 'digitalisimo-publish-document' } ) );
	expect( link.resultado?.estado === 'ok', 'enlace puesto', link );
	await seen( HOME, true, 'y desde un enlace en una página donde no sale sola', { gesture: 'boton' } );
	const uses = ( await mcp( { action: 'get', template_id: id } ) ).ok;
	expect( uses.se_usa_en?.some( ( u ) => u.includes( 'Inicio' ) ), 'get dice desde dónde se abre', uses );
	const off = await ask( { action: 'turn_off', template_id: id } );
	expect( /Inicio/.test( off.tarjeta?.text || '' ), 'al apagarla se dice qué botón dejaría de abrirla', off.tarjeta );
} );

part( 'contenido', async () => {
	const made = await ask( { action: 'create', type: 'single-post', title: 'Entradas', conditions: [ 'include/singular/post' ] } );
	const id = made.resultado.datos.post_id;
	const conv = made.conversacion;
	await ask( { action: 'add', post_id: id, widget_type: 'heading', settings: { title: 'PLANTILLA DE ENTRADA' } }, { name: 'digitalisimo-ia-page-widgets', conversacion: conv } );
	const bare = await ask( { action: 'turn_on', template_id: id } );
	expect( bare.tarjeta?.ack && /lo escrito/.test( bare.tarjeta.text ), 'una plantilla de entradas sin el contenido lo avisa y pide casilla', bare );
	const add = await ask( { action: 'add', post_id: id, widget_type: 'theme-post-content', place: { at: 'end' } }, { name: 'digitalisimo-ia-page-widgets', conversacion: conv } );
	expect( add.resultado?.estado === 'ok', 'el contenido se agrega', add );
	await round( 'encender la de entradas', { action: 'turn_on', template_id: id }, {
		public: async ( when ) => { await shows( NEWS, 'PLANTILLA DE ENTRADA', when === 'hecho', `entradas, ${ when }` ); await shows( NEWS, 'TEXTO DE LA NOTICIA', true, `entradas, ${ when }` ); await shows( CONTACT, 'PLANTILLA DE ENTRADA', false, `entradas, ${ when }` ); },
	} );
	const four = await ask( { action: 'create', type: 'error-404', title: 'No está', conditions: [ 'include/not_found404' ] } );
	await ask( { action: 'add', post_id: four.resultado.datos.post_id, widget_type: 'heading', settings: { title: 'AQUI NO HAY NADA' } }, { name: 'digitalisimo-ia-page-widgets', conversacion: four.conversacion } );
	await round( 'encender la de error', { action: 'turn_on', template_id: four.resultado.datos.post_id }, { public: async ( when ) => { await shows( LOST, 'AQUI NO HAY NADA', when === 'hecho', `error, ${ when }` ); await shows( NEWS, 'AQUI NO HAY NADA', false, `error, ${ when }` ); } } );
	const loop = await ask( { action: 'create', type: 'loop-item', title: 'Tarjeta', source: 'post' } );
	expect( loop.resultado?.estado === 'ok', 'una pieza de listados', loop );
	// Dos cabeceras para todo el sitio: gana la de prioridad manual menor, y la tarjeta lo dice.
	await yes( await ask( { action: 'conditions', template_id: P.campana, conditions: [ 'include/general' ] } ) );
	await yes( await ask( { action: 'turn_on', template_id: P.campana } ) );
	await shows( HOME, 'CABECERA CAMPANA', true, 'empate: gana la más nueva' );
	const row = ( await mcp( { action: 'list', type: 'header' } ) ).ok.plantillas.find( ( r ) => r.template_id === P.principal );
	expect( /Campaña/.test( ( row.tapada || [] ).join() ), 'list dice cuál tapa a cuál', row );
	await step( 'hacer', { que: 'cerrar', id: P.principal } );
	const pub = await yes( await ask( { action: 'undo' } ) );
	expect( pub.resultado?.estado === 'ok', 'se apaga otra vez', pub );
} );

part( 'tienda', async () => {
	if ( ! P.producto ) {
		console.log( '  sin WooCommerce (WOO=1): no se probaron las plantillas de la tienda' );
		return;
	}
	const PRODUCT = `?p=${ P.producto }&post_type=product`, SHOP = `?page_id=${ P.tienda }`;
	const make = async ( type, title, text, conditions ) => {
		const made = await ask( { action: 'create', type, title, conditions } );
		expect( made.resultado?.estado === 'ok', `tienda: se crea ${ type }`, made );
		await ask( { action: 'add', post_id: made.resultado.datos.post_id, widget_type: 'heading', settings: { title: text } }, { name: 'digitalisimo-ia-page-widgets', conversacion: made.conversacion } );
		return made.resultado.datos.post_id;
	};
	const ficha = await make( 'product', 'Ficha', 'PLANTILLA DE FICHA', [ 'include/product' ] );
	await round( 'encender la ficha de producto', { action: 'turn_on', template_id: ficha }, { ack: true, card: [ /todas las fichas de producto/ ], public: async ( when ) => { await shows( PRODUCT, 'PLANTILLA DE FICHA', when === 'hecho', `ficha, ${ when }` ); await shows( SHOP, 'PLANTILLA DE FICHA', false, `ficha, ${ when }` ); await shows( NEWS, 'PLANTILLA DE FICHA', false, `ficha, ${ when }` ); } } );
	const lista = await make( 'product-archive', 'Catálogo', 'PLANTILLA DE CATALOGO', [ 'include/product_archive' ] );
	await round( 'encender el catálogo', { action: 'turn_on', template_id: lista }, { card: [ /los listados de productos/ ], public: async ( when ) => { await shows( SHOP, 'PLANTILLA DE CATALOGO', when === 'hecho', `catálogo, ${ when }` ); await shows( PRODUCT, 'PLANTILLA DE CATALOGO', false, `catálogo, ${ when }` ); await shows( CAT, 'PLANTILLA DE CATALOGO', false, `catálogo, ${ when }` ); } } );
	// La búsqueda de productos es de la tienda, no de «los resultados de búsqueda»: lo dice la tarjeta y así lo hace el constructor.
	const FIND = '?s=a', FINDP = '?s=zzz&post_type=product'; // Con un solo resultado la tienda manda a su ficha.
	await yes( await ask( { action: 'turn_on', template_id: lista } ) );
	const busca = await make( 'archive', 'Buscador', 'PLANTILLA DE BUSQUEDA', [ 'include/archive/search' ] );
	await round( 'encender el buscador', { action: 'turn_on', template_id: busca }, { card: [ /la búsqueda de productos no entra ahí/ ], public: async ( when ) => { await shows( FIND, 'PLANTILLA DE BUSQUEDA', when === 'hecho', `búsqueda, ${ when }` ); await shows( FINDP, 'PLANTILLA DE BUSQUEDA', false, `búsqueda de productos, ${ when }` ); await shows( FINDP, 'PLANTILLA DE CATALOGO', true, `búsqueda de productos, ${ when }` ); } } );
	await yes( await ask( { action: 'turn_off', template_id: lista } ) );
	await yes( await ask( { action: 'conditions', template_id: P.campana, conditions: [ 'include/woocommerce' ] } ) );
	await round( 'una cabecera sólo para la tienda', { action: 'turn_on', template_id: P.campana }, { card: [ /toda la tienda/ ], public: async ( when ) => { for ( const where of [ PRODUCT, SHOP ] ) { await shows( where, 'CABECERA CAMPANA', when === 'hecho', `tienda, ${ when }` ); } await shows( CONTACT, 'CABECERA CAMPANA', false, `tienda, ${ when }` ); } } );
} );

// Quien administra el sitio y no tiene HTML libre: cada escritura sobre algo que WordPress le limpiaría al guardar.
part( 'sinhtml', async () => {
	const como = 'restringida';
	const dirty = async ( valor, estado ) => ( await step( 'hacer', { que: 'sucia', valor, estado, pagina: P.contacto } ) ).id;
	const kept = async ( id, what ) => { const p = ( await photo() ).plantillas[ id ]; expect( /iframe/.test( p.post_content ) && /<script>/.test( p.post_excerpt ) && p.meta._elementor_page_settings[ 0 ].includes( '.menu > li' ) && p.meta._elementor_data[ 0 ].includes( 'iframe' ), `${ what }: lo que puso otra persona sigue entero`, p ); };
	const off = await dirty( 'Pie sucio', 'draft' );
	const steps = [
		[ 'renombrar', { action: 'rename', template_id: off, title: 'Pie con otro nombre' } ],
		[ 'condiciones', { action: 'conditions', template_id: off, conditions: [ 'include/singular/post' ] } ],
		[ 'encender', { action: 'turn_on', template_id: off }, { ack: true, card: [ /código/ ], public: async ( when ) => { await shows( CONTACT, 'PIE SUCIO', when === 'hecho', `sin HTML libre, ${ when }` ); await shows( CONTACT, 'mapa.test', when === 'hecho', `sin HTML libre, el mapa, ${ when }` ); } } ],
		[ 'papelera', { action: 'trash', template_id: off } ],
	];
	for ( const [ what, input, more = {} ] of steps ) {
		await round( `sin HTML libre, ${ what }`, input, { ...more, como, after: () => kept( off, what ) } );
		await kept( off, `${ what } y deshacer` );
	}
	const on = await dirty( 'Pie sucio encendido', 'publish' );
	await round( 'sin HTML libre, apagar', { action: 'turn_off', template_id: on }, { ack: true, como, after: () => kept( on, 'apagar' ) } );
	await yes( await ask( { action: 'trash', template_id: on }, { como } ), { como } );
	await round( 'sin HTML libre, restaurar', { action: 'restore', template_id: on }, { como, after: () => kept( on, 'restaurar' ) } );
	const before = await photo();
	for ( const [ what, input ] of [ [ 'un ajuste con el CSS de otra persona', { action: 'settings', template_id: off, settings: { digitalisimo_tb_priority: 7 } } ], [ 'su propio CSS', { action: 'settings', template_id: P.campana, settings: { custom_css: 'a > b{color:red}' } } ], [ 'duplicar', { action: 'duplicate', template_id: off } ] ] ) {
		const no = await ask( input, { como } );
		expect( ! no.tarjeta && no.resultado?.estado !== 'ok' && /HTML libre/.test( no.resultado?.detalle || '' ), `sin HTML libre, ${ what }: se niega antes de la tarjeta`, no );
		const mudo = await mcp( input, { como } );
		expect( /HTML libre/.test( mudo.error || '' ), `sin HTML libre, ${ what }: y por el MCP`, mudo );
	}
	expect( same( before, await photo() ), 'sin HTML libre: ninguna negativa escribió nada', differ( before, await photo() ) );
	await round( 'sin HTML libre, un ajuste limpio', { action: 'settings', template_id: P.campana, settings: { digitalisimo_tb_priority: 7 } }, { como } );
	await round( 'sin HTML libre, duplicar algo limpio', { action: 'duplicate', template_id: P.principal }, { como, back: 'aparte' } );
	// Con HTML libre alguien pone CSS; quien no lo tiene no puede deshacerlo, porque no lo dejaría igual.
	const css = await yes( await ask( { action: 'settings', template_id: off, settings: { custom_css: 'p{color:blue}' } }, { como: '' } ), { como: '' } );
	const back = await ask( { action: 'undo', change_id: css.resultado?.datos?.change_id }, { como } );
	expect( css.resultado?.estado === 'ok' && ! back.tarjeta && /HTML libre/.test( back.resultado?.detalle || '' ), 'sin HTML libre, deshacer lo que no quedaría idéntico se niega', back );
	const real = await yes( await ask( { action: 'undo', change_id: css.resultado?.datos?.change_id }, { como: '' } ), { como: '' } );
	expect( real.resultado?.estado === 'ok', 'y quien sí puede lo deshace', real );
	await kept( off, 'deshacer el CSS' );
	const json = ( await step( 'hacer', { que: 'exportar', id: off } ) ).json;
	const imp = await ask( { action: 'import', json }, { como } );
	expect( ! imp.tarjeta && /HTML libre/.test( imp.resultado?.detalle || '' ), 'sin HTML libre, traer algo que se dañaría se niega', imp );
	const only_css = JSON.parse( json );
	only_css.content = [ { id: 'b1b1b1b', elType: 'container', settings: {}, elements: [ { id: 'c1c1c1c', elType: 'widget', widgetType: 'heading', settings: { title: 'x' }, elements: [] } ] } ];
	const imp2 = await ask( { action: 'import', json: JSON.stringify( only_css ) }, { como } );
	expect( ! imp2.tarjeta && /HTML libre/.test( imp2.resultado?.detalle || '' ), 'y si lo que se dañaría son sus ajustes, también', imp2 );
} );

part( 'revision', async () => {
	const w = ( id, type, settings ) => ( { id, elType: 'widget', widgetType: type, settings, elements: [] } );
	const box = ( id, elements, settings = {} ) => ( { id, elType: 'container', settings, elements, isInner: false } );
	const plantilla = async ( tipo, valor, kids, more = {} ) => ( await step( 'hacer', { que: 'plantilla', tipo, valor, arbol: [ box( 'e' + Math.random().toString( 16 ).slice( 2, 8 ), kids ) ], ...more } ) ).id;
	const code = [ w( 'f000001', 'heading', { title: 'CON CODIGO' } ), w( 'f000002', 'html', { html: '<script>window.x=1</script>' } ) ];
	// Código sin lugar donde verse.
	for ( const tipo of [ 'popup', 'container' ] ) {
		const id = await plantilla( tipo, `Código ${ tipo }`, code );
		await round( `encender código sin lugar (${ tipo })`, { action: 'turn_on', template_id: id }, { ack: true, card: [ /código/ ] } );
		const mudo = await mcp( { action: 'turn_on', template_id: id }, { confirmar: 0 } );
		expect( mudo.primera && ( await photo() ).plantillas[ id ].post_status === 'draft', `por el MCP pide el segundo paso (${ tipo })`, mudo );
	}
	// El blog, y la tienda: listados, no páginas.
	const blog = ( await step( 'hacer', { que: 'blog' } ) ).id;
	const places = [ [ 'Novedades', `?page_id=${ blog }`, 'include/archive/post_archive' ] ].concat( P.tienda ? [ [ String( P.tienda ), `?page_id=${ P.tienda }`, 'include/woocommerce/shop_page' ] ] : [] );
	for ( const [ name, where, real ] of places ) {
		const set = await yes( await ask( { action: 'conditions', template_id: P.campana, conditions: [ `include/singular/page/${ name }` ] } ) );
		expect( set.resultado?.estado === 'ok' && JSON.stringify( ( await photo() ).plantillas[ P.campana ].meta._elementor_conditions ).includes( real ), `«${ name }» se guarda como ${ real }`, set );
		await round( `encender en «${ name }»`, { action: 'turn_on', template_id: P.campana }, { public: async ( when ) => { await shows( where, 'CABECERA CAMPANA', when === 'hecho', `listado, ${ when }` ); await shows( CONTACT, 'CABECERA CAMPANA', false, `listado, ${ when }` ); } } );
	}
	const wide = await ask( { action: 'conditions', template_id: P.campana, conditions: [ 'include/singular/page' ] } );
	expect( /Novedades/.test( wide.tarjeta?.text || '' ) && /no (se )?cuentan?/.test( wide.tarjeta.text ), '«todas las páginas» dice cuáles no cuentan', wide.tarjeta );
	// Una ventana sin salida.
	const trap = await plantilla( 'popup', 'Encierro', [ w( 'f000003', 'heading', { title: 'ENCIERRO' } ) ], { lugares: [ 'include/singular/page/' + P.contacto ], ajustes: { close_button: '', prevent_close_on_background_click: 'yes' } } );
	const shut = await ask( { action: 'turn_on', template_id: trap } );
	expect( ! shut.tarjeta && /cómo cerrarla/.test( shut.resultado?.detalle || '' ), 'una ventana que no se puede cerrar no se enciende', shut );
	const open_it = await ask( { action: 'settings', template_id: trap, settings: { close_button: 'yes' } } );
	expect( /Botón para cerrar/.test( open_it.tarjeta?.text || '' ), 'y dándole su botón sí, dicho en español', open_it.tarjeta );
	await yes( open_it );
	await yes( await ask( { action: 'turn_on', template_id: trap } ) );
	const again = await ask( { action: 'settings', template_id: trap, settings: { close_button: '', prevent_close_on_background_click: 'yes' } } );
	expect( ! again.tarjeta && /cómo cerrarla/.test( again.resultado?.detalle || '' ), 'ni se le quita la salida estando encendida', again );
	// Tocar fuera sólo cuenta si en un celular queda dónde; y un cierre escondido ahí no cuenta.
	const px = ( size, unit = 'px' ) => ( { unit, size } );
	const spot = { lugares: [ 'include/singular/page/' + P.contacto ] };
	const quit = { url: '#elementor-action%3Aaction%3Dpopup%3Aclose%26settings%3D' + encodeURIComponent( Buffer.from( '{"do_not_show_again":""}' ).toString( 'base64' ) ), is_external: '', nofollow: '' };
	let turn = 0;
	const window_of = async ( kids, ajustes ) => ask( { action: 'turn_on', template_id: await plantilla( 'popup', `Tocar fuera ${ ++turn }`, kids, { ...spot, ajustes: { close_button: '', overlay: 'yes', ...ajustes } } ) } );
	const title = w( 'f000011', 'heading', { title: 'PROMO' } ), space = ( n ) => w( 'f000012', 'spacer', { space: px( n ) } ), picture = w( 'f000013', 'image', { image: { url: `http://${ host }/foto.jpg`, id: '' } } );
	const closer = ( more = {} ) => w( 'f000014', 'button', { text: 'Cerrar', link: quit, ...more } );
	for ( const [ what, kids, ajustes ] of [
		[ 'más alta que un celular', [ title, space( 900 ) ], {} ],
		[ 'de alto a la medida más alto que un celular', [ title ], { height_type: 'custom', height: px( 900 ) } ],
		[ 'de toda la pantalla sólo en celular', [ title ], { width: px( 100, 'vw' ), height_type: 'custom', height: px( 300 ), height_mobile: px( 100, 'vh' ) } ],
		[ 'con su cierre escondido en celular', [ title, closer( { hide_mobile: 'hidden-mobile' } ), space( 900 ) ], {} ],
	] ) {
		const no = await window_of( kids, ajustes );
		expect( ! no.tarjeta && /cómo cerrarla/.test( no.resultado?.detalle || '' ), `una ventana ${ what }, que sólo se quita tocando fuera, no se enciende`, no.tarjeta || no.resultado );
	}
	for ( const [ what, kids, ack ] of [ [ 'baja', [ title, space( 50 ) ], false ], [ 'alta con su cierre a la vista', [ title, closer(), space( 900 ) ], false ], [ 'con una foto, que no se sabe cuánto mide', [ title, picture ], true ] ] ) {
		const si = await window_of( kids, {} );
		expect( si.tarjeta && !! si.tarjeta.ack === ack && /No pude saber cuánto ocupa/.test( si.tarjeta.text ) === ack, `una ventana ${ what }: ${ ack ? 'se pregunta con casilla' : 'sin preguntas' }`, si.tarjeta || si.resultado );
		const done = si.tarjeta ? await yes( si ) : si;
		expect( done.resultado?.estado === 'ok', `y se enciende (${ what })`, done.resultado );
	}
	// Ajustes sin publicar: los propios, y un autoguardado igual que taparía el cambio.
	await step( 'hacer', { ...WHO, que: 'recien', id: trap, ajustes: { close_button: 'yes', prevent_close_on_background_click: 'yes', width: { unit: 'px', size: 700 } } } );
	const mine = await ask( { action: 'settings', template_id: trap, settings: { width: 900 } } );
	expect( ! mine.tarjeta && /sin publicar/.test( mine.resultado?.detalle || '' ), 'unos ajustes propios sin publicar también cuentan', mine );
	await step( 'hacer', { como: 'editora', que: 'recien', id: P.campana, ajustes: { custom_css: 'p{}' } } );
	const theirs = await ask( { action: 'settings', template_id: P.campana, settings: { digitalisimo_tb_priority: 9 } } );
	expect( /Editora también tiene cambios sin publicar/.test( theirs.tarjeta?.text || '' ), 'los de otra persona se dicen', theirs );
	// Dónde se usa, por cada vía, y dónde sigue saliendo apagada: dicho y comprobado como visitante.
	const sec = await plantilla( 'container', 'Franja', [ w( 'f000004', 'heading', { title: 'FRANJA USADA' } ) ], { estado: 'publish' } );
	const pop = await plantilla( 'popup', 'Llamada', [ w( 'f000005', 'heading', { title: 'VENTANA LLAMADA' } ) ], { estado: 'publish' } );
	const U = await step( 'hacer', { que: 'usos', id: pop, seccion: sec } );
	for ( const where of [ U.widget, U.corto ] ) {
		await shows( `?page_id=${ where }`, 'FRANJA USADA', true, 'usos, encendida' );
	}
	const cut = await ask( { action: 'turn_off', template_id: sec } );
	const said = cut.tarjeta?.text || '';
	expect( /Con widget»[^.]*dejaría de salir/.test( said ) && /Con corto»[^.]*SIGUE saliendo/.test( said ) && /barra lateral/.test( said ) && ! /deja de verse en tu sitio/.test( said ), 'la tarjeta dice dónde deja de salir y dónde sigue', said );
	expect( ! U.carrito || /Con carrito»/.test( said ), 'también el carrito', said );
	const did = await yes( cut );
	await shows( `?page_id=${ U.widget }`, 'FRANJA USADA', false, 'usos, apagada' );
	await shows( `?page_id=${ U.corto }`, 'FRANJA USADA', true, 'usos, apagada: el código corto la sigue pintando, como se dijo' );
	await yes( await ask( { action: 'undo', change_id: did.resultado?.datos?.change_id }, { conversacion: 0 } ) );
	await shows( `?page_id=${ U.widget }`, 'FRANJA USADA', true, 'usos, otra vez encendida' );
	const pops = ( await ask( { action: 'turn_off', template_id: pop } ) ).tarjeta?.text || '';
	expect( /Con enlace»/.test( pops ) && /el menú «Arriba/.test( pops ), 'una ventana: el botón con su enlace pegado y el menú', pops );
	// Sin la pieza del contenido, también al ponerla en un lugar.
	const bare = await plantilla( 'single-post', 'Sin cuerpo', [ w( 'f000006', 'heading', { title: 'SIN CUERPO' } ) ], { estado: 'publish' } );
	const bodyless = await ask( { action: 'conditions', template_id: bare, conditions: [ 'include/singular/post' ] } );
	expect( bodyless.tarjeta?.ack && /lo escrito/.test( bodyless.tarjeta.text ), 'una de entradas sin el contenido, ya encendida: casilla al ponerle lugar', bodyless );
	// Las puertas de atrás del constructor.
	const names = await mcp( { operations: [ { action: 'update', post_id: P.pie, conditions: [ 'include/general', 'exclude/singular/page/Contacto', 'exclude/front_page' ] } ] }, { herramienta: 'elementor/manage-site-parts' } );
	expect( JSON.stringify( ( await photo() ).plantillas[ P.pie ].meta._elementor_conditions ).includes( `exclude/singular/page/${ P.contacto }` ), 'manage-site-parts guarda la lista resuelta', names );
	await shows( CONTACT, 'PIE GENERAL', false, 'y la excepción por nombre se cumple' );
	await mcp( { operations: [ { action: 'update', post_id: P.pie, conditions: [ 'include/general' ] } ] }, { herramienta: 'elementor/manage-site-parts' } );
	for ( const settings of [ { post_status: 'publish' }, { digitalisimo_tb_priority: 1 } ] ) {
		const door = await ask( { post_id: P.campana, settings }, { name: 'digitalisimo-update-page-settings' } );
		expect( ! door.tarjeta && /site-templates/.test( door.resultado?.detalle || '' ) && ( await photo() ).plantillas[ P.campana ].post_status === 'draft', `update-page-settings no ${ Object.keys( settings )[ 0 ] } una plantilla en el chat`, door );
	}
	// Vacío no es contenido, ni una imagen sin foto un logo.
	const hole = await plantilla( 'footer', 'Hueco', [ box( 'f000007', [] ) ], { lugares: [ 'include/general' ] } );
	const no_hole = await ask( { action: 'turn_on', template_id: hole } );
	expect( ! no_hole.tarjeta && /vacío|vacía/.test( no_hole.resultado?.detalle || '' ), 'un contenedor vacío no se enciende', no_hole );
	const blank = await plantilla( 'header', 'Foto vacía', [ w( 'f000008', 'image', { image: { id: '', url: '' } } ) ], { lugares: [ 'include/general' ] } );
	const no_logo = await ask( { action: 'turn_on', template_id: blank } );
	expect( ! no_logo.tarjeta && /no lleva el logo/.test( no_logo.resultado?.detalle || '' ), 'una imagen sin foto no cuenta como logo', no_logo );
	// Lo que trae un archivo: todos sus servidores, y nada sale antes del sí.
	const out_of = ( await photo() ).fuera;
	const file = JSON.stringify( { version: '0.4', type: 'footer', title: 'Traída', page_settings: { background_background: 'classic', background_image: { url: 'https://cuatro.test/a.png', id: '' } }, content: [ box( 'f000009', [ w( 'f00000a', 'image', { image: { url: 'https://uno.test/pixel?id=1', id: '' } } ), w( 'f00000b', 'image-gallery', { wp_gallery: [ { id: 1, url: 'https://dos.test/x' } ] } ), w( 'f00000c', 'image-carousel', { carousel: [ { id: 2, url: 'https://user:pw@tres.test:8443/f.jpg' } ] } ) ] ) ] } );
	const trae = await ask( { action: 'import', json: file } );
	expect( [ 'uno.test', 'dos.test', 'tres.test', 'cuatro.test' ].every( ( h ) => trae.tarjeta?.text.includes( h ) ) && ! /user|pw@/.test( trae.tarjeta.text ), 'importar nombra todos los servidores', trae );
	expect( ( await photo() ).fuera === out_of, 'y antes del sí no se le habla a ninguno' );
	const broken = await ask( { action: 'import', json: '{"type":"footer","title":"x","content":[{"elType":"container","settings":{},"elements":[{"elType":"widget","widgetType":"heading","settings":"x","elements":[]}]}]}' } );
	expect( ! broken.tarjeta && /no es una plantilla/.test( broken.resultado?.detalle || '' ), 'una pieza mal hecha se rechaza antes', broken );
} );

for ( const [ name, run ] of parts ) {
	if ( only && ! only.test( name ) ) {
		continue;
	}
	const had = bad.length;
	const start = Date.now();
	console.log( `${ name }…` );
	try {
		await run();
	} catch ( e ) {
		expect( false, `${ name }: se cortó`, String( e.stack || e ) );
	}
	console.log( `${ name }: ${ bad.length === had ? 'bien' : bad.length - had + ' fallan' } (${ Math.round( ( Date.now() - start ) / 1000 ) } s)` );
}
if ( browser ) {
	const dir = browser.close();
	await wait( 1500 );
	fs.rmSync( dir, { recursive: true, force: true, maxRetries: 10, retryDelay: 500 } );
}
const last = await photo();
expect( ! last.fuera, 'nada salió a internet', last.fuera );
console.log( `Plantillas: ${ checks } comprobaciones, ${ bad.length ? bad.length + ' fallan' : 'todo bien' }` );
process.exit( bad.length ? 1 : 0 );
