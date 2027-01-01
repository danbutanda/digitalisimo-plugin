// Conductor del diseño general (ia-elements-diseno.sh): node run.mjs <puerto> <host> <carpeta de resultados>
// Todo por el camino de la persona (las rutas del Asistente: el modelo propone, tarjeta, sí, deshacer) y, lo delicado, también
// por el MCP con su segundo paso; y la página pública, como visitante.
import fs from 'node:fs';
const [ , , port, host, out ] = process.argv;
const token = fs.readFileSync( `${ out }/probe/token.txt`, 'utf8' ).trim();
const modes = ( process.env.MODE || 'pendiente contenedores globales kit variables codigo archivos sinpermiso' ).split( /\s+/ );
const sleep = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );
async function api( route, body ) {
	const res = await fetch( `http://127.0.0.1:${ port }/?rest_route=${ encodeURIComponent( '/digi-pw/v1' + route ) }`, { method: 'POST', headers: { Host: host, 'X-Digi-PW': token, 'Content-Type': 'application/json' }, body: JSON.stringify( body ), signal: AbortSignal.timeout( 600000 ) } );
	const text = await res.text();
	try {
		return JSON.parse( text );
	} catch ( e ) {
		return { code: 'not_json', status: res.status, text: text.slice( 0, 1500 ) };
	}
}
const bad = [];
let good = 0;
const expect = ( ok, what, more ) => {
	good += ok ? 1 : 0;
	console.log( `  ${ ok ? 'ok' : 'FALLA' }: ${ what }${ ok || more === undefined ? '' : ' · ' + JSON.stringify( more ).slice( 0, 1200 ) }` );
	if ( ! ok ) {
		bad.push( what );
	}
};
const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );
const flat = ( list ) => list.flatMap( ( el ) => [ el, ...flat( el.elements || [] ) ] );
const find = ( tree, id ) => flat( tree ).find( ( el ) => el.id === id );
const ask = ( name, input, more = {} ) => api( '/chat', { paso: 'mensaje', post: more.post || input.post_id || 0, llamada: { name, input }, ...more } );
const answer = ( asked, more = {} ) => api( '/chat', { paso: 'respuesta', post: asked.post, conversacion: asked.conversacion, accion: asked.tarjeta?.id, decision: 'approve', casilla: asked.tarjeta?.ack ? '1' : '', ...more } );
const mcp = ( herramienta, entrada, more = {} ) => api( '/chat', { paso: 'mcp', post: entrada.post_id || 0, herramienta, entrada, ...more } );
const probe = ( paso, more = {} ) => api( '/diseno', { paso, ...more } );
const state = () => probe( 'estado' );
const said = ( x ) => x.tarjeta || x.resultado || x;
const DESIGN = 'digitalisimo-ia-builder-design', CODE = 'digitalisimo-ia-builder-code', ASSETS = 'digitalisimo-ia-builder-assets', PW = 'digitalisimo-ia-page-widgets';

/** Proponer, tarjeta (sin escribir nada), sí, comprobar, deshacer por el chat e idéntico. */
async function round( what, name, input, { ack = false, text, done, after, post, keep = false, read = state } = {} ) {
	const before = await read();
	const asked = await ask( name, input, { post } );
	expect( asked.tarjeta && !! asked.tarjeta.ack === ack && ( ! text || text.test( JSON.stringify( asked.tarjeta ) ) ) && same( await read(), before ), `${ what }: la tarjeta lo dice, ${ ack ? 'con casilla' : 'sin casilla' }, y todavía no se escribe nada`, said( asked ) );
	const yes = await answer( asked );
	const now = await read();
	expect( yes.resultado?.estado === 'ok' && ( ! done || done( now, yes ) ), `${ what }: con el sí se hace`, [ yes.resultado, done ? '' : now ] );
	if ( after && yes.resultado?.estado === 'ok' ) {
		await after( now, yes );
	}
	const id = yes.resultado?.datos?.change_id || '';
	if ( keep ) {
		return yes.resultado?.datos;
	}
	const undo = await ask( name, { action: 'undo', change_id: id }, { post } );
	const back = await answer( undo );
	const last = await read();
	expect( back.resultado?.estado === 'ok' && same( last, before ), `${ what }: deshacer por el chat lo deja idéntico`, [ said( undo ), back.resultado, last.kit === before.kit ? '' : [ before.kit, last.kit ] ] );
	return yes.resultado?.datos;
}

const made = await probe( 'preparar' );
expect( made.kit && made.pagina && made.archivos, 'el sitio de prueba está listo', made );
/** Una página como visitante, sin sesión (desde fuera del sitio: con un solo proceso no puede pedirse a sí mismo). */
const visit = async ( url ) => {
	const at = new URL( url, `http://${ host }/` );
	const res = await fetch( `http://127.0.0.1:${ port }${ at.pathname }${ at.search }`, { headers: { Host: host }, signal: AbortSignal.timeout( 300000 ) } );
	return { codigo: res.status, html: await res.text() };
};
/** El CSS que carga una página pública. */
const css = async ( url ) => {
	const page = await visit( url );
	const links = [ ...( page.html || '' ).matchAll( /<link[^>]+href=['"]([^'"]+\.css[^'"]*)['"]/g ) ].map( ( m ) => m[ 1 ].replace( /&#038;|&amp;/g, '&' ) ).filter( ( u ) => /elementor\/css\/|digitalisimo.*\/css\/|uploads/.test( u ) );
	const sheets = await Promise.all( links.map( async ( u ) => ( await visit( u ) ).html || '' ) );
	return { page, text: ( page.html || '' ) + sheets.join( '\n' ) };
};

if ( modes.includes( 'pendiente' ) ) {
	console.log( 'Lo confirmado sin publicar, cuando alguien guarda la página' );
	const post = made.pagina;
	const fix = { action: 'configure', post_id: post, element_id: 'dih0002', settings: { title: 'CONFIRMADO' } };
	const pend = await mcp( 'digitalisimo-ia/page-widgets', fix );
	expect( pend.ok?.ok, 'queda un cambio confirmado sin publicar', pend.error );
	await sleep( 1200 );
	const page = await mcp( 'elementor/update-page-settings', { post_id: post, settings: { hide_title: 'yes' } } );
	expect( /siguen guardados sin publicar/.test( page.ok?.pending_note || '' ) && find( page.arbol, 'dih0002' )?.settings.title !== undefined, 'update-page-settings no lo borra, y lo dice', page.ok || page.error );
	let seen = await mcp( 'digitalisimo-ia/page-widgets', { action: 'get', post_id: post, element_id: 'dih0002', control: 'title' } );
	expect( /CONFIRMADO/.test( JSON.stringify( seen.ok ) ), 'y el Asistente lo sigue viendo', seen.ok || seen.error );
	const added = await mcp( 'digitalisimo-ia/dynamic-list', { action: 'add', post_id: post } );
	seen = await mcp( 'digitalisimo-ia/page-widgets', { action: 'get', post_id: post, element_id: 'dih0002', control: 'title' } );
	expect( added.ok?.ok && /CONFIRMADO/.test( JSON.stringify( seen.ok ) ), 'mientras el constructor lo ve, dynamic-list se suma y no lo quita', [ added.ok || added.error, seen.ok || seen.error ] );
	await sleep( 1200 );
	let up = await probe( 'actualizar', { post, otra: 1, ajustes: { hide_title: '' } } );
	expect( up.ok && ! /CONFIRMADO/.test( up.publica ) && up.revisiones.some( ( r ) => /autosave/.test( r[ 1 ] ) && r[ 4 ] ) && ! up.aviso, 'otra persona pulsa «Actualizar» sin cambiar el diseño: sigue pendiente', up );
	const list0 = await mcp( 'digitalisimo-ia/dynamic-list', { action: 'add', post_id: post } );
	expect( /siguen sin publicar/.test( list0.error || '' ), 'dynamic-list, por el MCP, dice por qué no escribe encima', list0.error || list0.ok );
	up = await probe( 'actualizar', { post, otra: 1, cambia: { 'Diseño': 'Rediseñado' } } );
	expect( up.ok && /Redise/.test( up.publica ) && ! /CONFIRMADO/.test( up.publica ) && up.revisiones.some( ( r ) => /revision-v1/.test( r[ 1 ] ) && r[ 4 ] && r[ 2 ] === 1 ) && /No se perdieron/.test( up.aviso?.texto || '' ) && /ia-archivado/.test( up.escritorio ), 'con otro diseño: pasa al historial y se le avisa a su dueño', up );
	const list = await mcp( 'digitalisimo-ia/page-widgets', { action: 'list', what: 'revisions', post_id: post } );
	expect( list.ok?.versiones?.some( ( v ) => v.revision_id === up.aviso?.revision_id ) && /No se perdieron/.test( list.ok.aviso || '' ), 'las versiones guardadas la traen, y se dice', list.ok || list.error );
	const read = async () => { const x = await api( '/chat', { paso: 'ver', post } ); return { arbol: x.arbol, publica: x.publica }; };
	await round( 'recuperar esa versión', PW, { action: 'restore', post_id: post, revision_id: up.aviso?.revision_id }, { post, ack: true, text: /al diseño que tenía/, read, done: ( now ) => find( now.arbol, 'dih0002' ).settings.title === 'CONFIRMADO' && find( now.publica, 'dih0002' ).settings.title !== 'CONFIRMADO' } );
	await mcp( 'digitalisimo-ia/page-widgets', fix );
	up = await probe( 'actualizar', { post, pendiente: 1 } );
	expect( up.ok && /CONFIRMADO/.test( up.publica ) && ! up.revisiones.some( ( r ) => /autosave/.test( r[ 1 ] ) && r[ 2 ] === 1 ) , 'si se publica justo eso, no queda nada pendiente', up );
	await sleep( 1200 );
	up = await probe( 'editor_ajeno', { post } );
	expect( up.antes === 1 && up.ok && up.guardado === 1 && /No se perdieron/.test( up.aviso?.texto || '' ), 'lo que otra persona dejó sin publicar en su editor tampoco se pierde, y a ella se le avisa', up );
	await sleep( 1200 );
	const text = ( x ) => find( x.publica, 'dih0002' ).settings.title;
	const old = text( await read() );
	await mcp( 'digitalisimo-ia/page-widgets', { ...fix, settings: { title: 'POR DESCARTAR' } } );
	await sleep( 1200 );
	up = await probe( 'descarta', { post, antes: old } );
	await sleep( 1200 );
	await mcp( 'digitalisimo-ia/page-widgets', { action: 'configure', post_id: post, element_id: 'dih0001', settings: { title: 'Lo siguiente' } } );
	await mcp( 'elementor/publish-document', { post_id: post } );
	const end = await read();
	expect( up.veia && up.ok && /Guardaste/.test( up.aviso?.texto || '' ) && text( end ) === old && find( end.publica, 'dih0001' ).settings.title === 'Lo siguiente', 'lo que la dueña regresó en el editor no revive con la siguiente publicación', [ up, text( end ), old ] );
	await sleep( 1200 );
}

if ( modes.includes( 'contenedores' ) ) {
	console.log( 'Contenedores, secciones y columnas' );
	const { post, arbol: start } = await api( '/chat', { paso: 'pagina' } );
	const read = async () => { const x = await api( '/chat', { paso: 'ver', post } ); return { arbol: x.arbol, publica: x.publica }; };
	const all = { post, read };
	await round( 'poner un contenedor', PW, { action: 'add', post_id: post, widget_type: 'container', settings: { flex_direction: 'row', flex_direction_mobile: 'column', background_background: 'classic', background_color: '#fafafa' }, place: { after: 'chc0001' } }, { ...all, text: /contenedor vacío/, done: ( n ) => n.arbol[ 1 ].elType === 'container' && n.arbol[ 1 ].settings.flex_direction_mobile === 'column' && same( n.publica, start ) } );
	await round( 'configurar uno', PW, { action: 'configure', post_id: post, element_id: 'chc0001', settings: { padding: { top: 40, right: 0, bottom: 40, left: 0, unit: 'px' }, min_height_mobile: { size: 300, unit: 'px' } } }, { ...all, text: /el contenedor que empieza con «Uno»/, done: ( n ) => find( n.arbol, 'chc0001' ).settings.padding.top === '40' } );
	await round( 'meterlo en otro', PW, { action: 'move', post_id: post, element_id: 'chc0002', place: { inside: 'chc0001', at: 'end' } }, { ...all, done: ( n ) => n.arbol.length === 1 && find( n.arbol, 'chc0002' ).isInner === true } );
	await round( 'duplicarlo', PW, { action: 'duplicate', post_id: post, element_id: 'chc0001' }, { ...all, done: ( n ) => n.arbol.length === 3 } );
	await round( 'quitarlo con lo suyo', PW, { action: 'remove', post_id: post, element_id: 'chc0001' }, { ...all, ack: true, done: ( n ) => n.arbol.length === 1 } );
	const made2 = await round( 'poner una sección de dos columnas', PW, { action: 'add', post_id: post, widget_type: 'section', settings: { structure: '20' }, place: { at: 'end' } }, { ...all, keep: true, done: ( n ) => n.arbol.at( -1 ).elType === 'section' && n.arbol.at( -1 ).elements.length === 2 } );
	const cols = ( await read() ).arbol.at( -1 ).elements.map( ( c ) => c.id );
	await round( 'agregar una columna', PW, { action: 'add', post_id: post, widget_type: 'column', place: { after: cols[ 0 ] } }, { ...all, text: /mismo ancho/, done: ( n ) => n.arbol.at( -1 ).elements.length === 3 && n.arbol.at( -1 ).elements.every( ( c ) => Math.abs( c.settings._column_size - 33.333 ) < 0.01 ) } );
	await round( 'quitar una columna', PW, { action: 'remove', post_id: post, element_id: cols[ 1 ] }, { ...all, text: /mismo ancho/, done: ( n ) => n.arbol.at( -1 ).elements.length === 1 && n.arbol.at( -1 ).elements[ 0 ].settings._column_size === 100 } );
	await round( 'dejar una columna a 70 %', PW, { action: 'configure', post_id: post, element_id: cols[ 0 ], settings: { _inline_size: 70, _inline_size_tablet: 100 } }, { ...all, done: ( n ) => find( n.arbol, cols[ 0 ] ).settings._inline_size === 70 } );
	const box = await mcp( 'digitalisimo-ia/page-widgets', { action: 'add', post_id: post, widget_type: 'container', settings: { background_background: 'classic', background_color: '#0b5e2c' }, place: { at: 'start' } } );
	const pub = await mcp( 'elementor/publish-document', { post_id: post } );
	const seen = await css( `http://${ host }/?page_id=${ post }` );
	expect( pub.ok && seen.page.codigo === 200 && seen.text.includes( `elementor-element-${ box.ok?.element_id }` ) && /#0b5e2c/i.test( seen.text ), 'publicado, el contenedor se ve con su fondo en la página pública', [ pub.error, seen.page.codigo, box.error ] );
	void made2;
}

if ( modes.includes( 'globales' ) ) {
	console.log( 'Widgets globales' );
	const { post } = await api( '/chat', { paso: 'pagina' } );
	const read = async () => { const x = await api( '/chat', { paso: 'ver', post } ); return { arbol: x.arbol, publica: x.publica }; };
	const gone = await round( 'hacer global una pieza', PW, { action: 'save_global', post_id: post, element_id: 'cha0001', title: 'Saludo' }, { post, read, text: /hacer global la pieza/, done: ( n ) => [ 'digitalisimo-global', 'global' ].includes( find( n.arbol, 'cha0001' ).widgetType ) } );
	expect( gone?.global_id, 'y al deshacer, su plantilla va a la papelera', gone );
	const kept = await round( 'hacerla global', PW, { action: 'save_global', post_id: post, element_id: 'cha0001', title: 'Saludo' }, { post, read, keep: true } );
	await mcp( 'elementor/publish-document', { post_id: post } );
	let page = await visit( `http://${ host }/?page_id=${ post }` );
	expect( />\s*Uno\s*</.test( page.html ), 'publicada, se ve igual', page.codigo );
	const other = await api( '/chat', { paso: 'pagina' } );
	const oread = async () => { const x = await api( '/chat', { paso: 'ver', post: other.post } ); return { arbol: x.arbol, publica: x.publica }; };
	const put = await round( 'poner una copia en otra página', PW, { action: 'add', post_id: other.post, global_id: kept?.global_id, place: { at: 'start' } }, { post: other.post, read: oread, keep: true, text: /copia del widget global «Saludo»/, done: ( n ) => flat( n.arbol ).some( ( e ) => e.templateID === kept.global_id ) } );
	await mcp( 'elementor/publish-document', { post_id: other.post } );
	const list = await mcp( 'digitalisimo-ia/page-widgets', { action: 'list', what: 'globals' } );
	const row = list.ok?.globales?.find( ( g ) => g.global_id === kept?.global_id );
	expect( row?.paginas === 2, 'la lista dice en cuántas páginas está', list.ok || list.error );
	const no = await mcp( 'digitalisimo-ia/page-widgets', { action: 'configure', post_id: other.post, element_id: put?.element_id, settings: { title: 'X' } } );
	expect( /unlink/.test( no.error || '' ) && no.error.includes( String( kept?.global_id ) ), 'una copia no se configura sola: dice cómo cambiarlo en todas o sólo ahí', no.error || no.ok );
	const card = await ask( PW, { action: 'configure', post_id: kept.global_id, element_id: row?.element_id, settings: { title: 'Hola a todos' } } );
	expect( /Es un widget global\. Lo usan dos páginas/.test( card.tarjeta?.text || '' ), 'al cambiar el global, la tarjeta dice cuántas páginas cambian', said( card ) );
	await answer( card );
	const pub = await mcp( 'elementor/publish-document', { post_id: kept.global_id } );
	page = await visit( `http://${ host }/?page_id=${ other.post }` );
	const first = await visit( `http://${ host }/?page_id=${ post }` );
	expect( pub.ok && page.html.includes( 'Hola a todos' ) && first.html.includes( 'Hola a todos' ), 'publicado, cambia en las dos páginas', [ pub.error, page.codigo ] );
	const root = ( await api( '/chat', { paso: 'ver', post: kept.global_id } ) ).arbol;
	for ( const [ what, input ] of [ [ 'agregarle otra pieza', { action: 'add', widget_type: 'heading' } ], [ 'duplicar la suya', { action: 'duplicate', element_id: row?.element_id } ], [ 'quitarla', { action: 'remove', element_id: row?.element_id } ] ] ) {
		const r = await ask( PW, { ...input, post_id: kept.global_id } );
		expect( ! r.tarjeta && /widget global/.test( JSON.stringify( r.resultado ) ) && same( ( await api( '/chat', { paso: 'ver', post: kept.global_id } ) ).arbol, root ), `la plantilla de un global es una sola pieza: ${ what }, no`, said( r ) );
	}
	// Otra página lo tiene puesto y sin publicar: deshacerlo no se lo lleva.
	const from = await api( '/chat', { paso: 'pagina' } ), to = await api( '/chat', { paso: 'pagina' } );
	await sleep( 1200 );
	const fresh = await mcp( 'digitalisimo-ia/page-widgets', { action: 'save_global', post_id: from.post, element_id: 'cha0001', title: 'Compartido' } );
	await mcp( 'digitalisimo-ia/page-widgets', { action: 'add', post_id: to.post, global_id: fresh.ok?.global_id, place: { at: 'start' } } );
	const back = await ask( PW, { action: 'undo', change_id: fresh.ok?.change_id }, { post: from.post } );
	const done2 = await answer( back );
	await mcp( 'elementor/publish-document', { post_id: to.post } );
	expect( /se queda: lo usa/.test( back.tarjeta?.text || '' ) && done2.resultado?.estado === 'ok' && ( ( await visit( `http://${ host }/?page_id=${ to.post }` ) ).html.match( />\s*Uno\s*</g ) || [] ).length === 2, 'deshacer un global que otra página ya puso sin publicar lo deja, y lo dice', [ said( back ), done2.resultado ] );
	await round( 'separar una copia', PW, { action: 'unlink', post_id: other.post, element_id: put?.element_id }, { post: other.post, read: oread, text: /ya no cambiará/, done: ( n ) => find( n.arbol, put.element_id ).widgetType === 'heading' && find( n.arbol, put.element_id ).settings.title === 'Hola a todos' } );
}

if ( modes.includes( 'kit' ) ) {
	console.log( 'Ajustes generales y de página' );
	const look = await mcp( 'digitalisimo-ia/builder-design', { action: 'get' } );
	const green = look.ok?.colores?.find( ( c ) => c._id === 'verde01' );
	expect( green?.paginas >= 2 && look.ok.pestanas?.[ 'theme-style-buttons' ] && look.ok.mantenimiento?.mode === 'off', 'el resumen trae los colores con cuántas páginas los usan, las pestañas y el mantenimiento', look.ok || look.error );
	const tab = await mcp( 'digitalisimo-ia/builder-design', { action: 'get', tab: 'theme-style-buttons' } );
	expect( tab.ok?.controles?.length > 3 && JSON.stringify( tab.ok ).length < 14000, 'una pestaña trae sus ajustes, por partes', tab.ok ? JSON.stringify( tab.ok ).length : tab.error );
	const seek = await mcp( 'digitalisimo-ia/builder-design', { action: 'get', search: 'ancho' } );
	expect( seek.ok?.controles, 'y se buscan por su nombre', seek.ok || seek.error );
	const kitOf = ( s ) => s.kit || '';
	await round( 'cambiar un color global', DESIGN, { action: 'set', settings: { custom_colors: [ { _id: 'verde01', color: '#0B5E2C' } ] } }, { text: /«Verde marca»: de #0A7A3B a #0B5E2C \(lo usan .*(páginas|plantillas)/, done: ( n ) => /#0B5E2C/.test( kitOf( n ) ) && /button_background_color/.test( kitOf( n ) ), after: async () => {
		const seen = await css( made.url );
		expect( /--e-global-color-verde01:\s*#0B5E2C/i.test( seen.text ), 'el color nuevo ya está en la página pública', seen.page.codigo );
	} } );
	const seen = await css( made.url );
	expect( /--e-global-color-verde01:\s*#0A7A3B/i.test( seen.text ), 'y al deshacer, el de antes', seen.page.codigo );
	await round( 'cambiar uno del sistema que nunca se guardó', DESIGN, { action: 'set', settings: { system_colors: [ { _id: 'primary', color: '#111111' } ] } }, { text: /además de las piezas que lo toman de fábrica/, done: ( n ) => /#111111/.test( kitOf( n ) ) } );
	await round( 'agregar un color', DESIGN, { action: 'set', settings: { custom_colors: [ { title: 'Naranja', color: '#FF6600' } ] } }, { text: /se agrega el color «Naranja»/, done: ( n ) => /Naranja/.test( kitOf( n ) ) && /Verde marca/.test( kitOf( n ) ) } );
	await round( 'quitar un color en uso (casilla)', DESIGN, { action: 'set', settings: { custom_colors: [ { _id: 'verde01', _remove: true } ] } }, { ack: true, text: /se quedaría sin él/, done: ( n ) => ! /Verde marca/.test( kitOf( n ) ) } );
	// Los botones de todo el sitio siguen a ese color.
	const follow = await answer( await ask( DESIGN, { action: 'set', settings: { __globals__: { button_background_color: 'globals/colors?id=verde01' } } } ) );
	const kitcard = await ask( DESIGN, { action: 'set', settings: { custom_colors: [ { _id: 'verde01', _remove: true } ] } } );
	expect( kitcard.tarjeta?.ack && /lo usan? (el diseño general de todo tu sitio \(|.*el diseño general)/.test( kitcard.tarjeta.text ), 'un color que siguen los botones de todo el sitio: se dice, con casilla', said( kitcard ) );
	await answer( await ask( DESIGN, { action: 'undo', change_id: follow.resultado?.datos?.change_id || '' } ) );
	// Nombrado a mano en un CSS, sin que nada lo «siga».
	const byhand = await answer( await ask( DESIGN, { action: 'set', settings: { custom_colors: [ { title: 'Dorado', color: '#aa8800' } ] } } ) );
	const gold = ( await mcp( 'digitalisimo-ia/builder-design', { action: 'get' } ) ).ok?.colores?.find( ( c ) => c.title === 'Dorado' )?._id;
	const css1 = await answer( await ask( DESIGN, { action: 'set', settings: { custom_css: `.x{color:var(--e-global-color-${ gold })}` } } ) );
	const goldcard = await ask( DESIGN, { action: 'set', settings: { custom_colors: [ { _id: gold, _remove: true } ] } } );
	expect( goldcard.tarjeta?.ack && /el CSS de todo el sitio/.test( goldcard.tarjeta.text ), 'un color nombrado a mano en el CSS del sitio también cuenta', said( goldcard ) );
	await answer( await ask( DESIGN, { action: 'undo', change_id: css1.resultado?.datos?.change_id || '' } ) );
	await answer( await ask( DESIGN, { action: 'undo', change_id: byhand.resultado?.datos?.change_id || '' } ) );
	await round( 'cambiar la letra de los textos, por pantalla', DESIGN, { action: 'set', settings: { system_typography: [ { _id: 'text', typography_font_family: 'Lato', typography_font_size_mobile: { size: 15, unit: 'px' } } ] } }, { text: /letra de .* a Lato/, done: ( n ) => /Lato/.test( kitOf( n ) ) } );
	await round( 'botones, ancho y puntos de quiebre', DESIGN, { action: 'set', settings: { button_border_radius: { top: 8, right: 8, bottom: 8, left: 8, unit: 'px' }, container_width: { size: 1200, unit: 'px' }, viewport_mobile: 700 } }, { text: /Hasta qué ancho es celular/, done: ( n ) => /1200/.test( kitOf( n ) ) } );
	await round( 'CSS de todo el sitio (casilla)', DESIGN, { action: 'set', settings: { custom_css: '.digi-x > a { color: red; background: url(https://otro.test/a.png) }' } }, { ack: true, text: /otro\.test/, done: ( n ) => /digi-x > a/.test( kitOf( n ) ), after: async () => {
		const page = await css( made.url );
		expect( /\.digi-x\s*>\s*a/.test( page.text ), 'el CSS sale en la página pública', page.page.codigo );
		// Quitarlo y deshacer eso: regresa código, así que pide casilla.
		const off = await answer( await ask( DESIGN, { action: 'set', settings: { custom_css: '' } } ) );
		const back = await ask( DESIGN, { action: 'undo', change_id: off.resultado?.datos?.change_id || '' } );
		expect( back.tarjeta?.ack && /Regresa código/.test( back.tarjeta.final ), 'deshacer algo que regresa CSS también pide casilla', said( back ) );
		await answer( back );
	} } );
	for ( const [ what, settings, re ] of [ [ 'una clave que no existe', { boton_color: '#fff' }, /no existe aquí/ ], [ 'el nombre del sitio', { site_name: 'X' }, /site-settings/ ], [ 'puntos de quiebre al revés', { viewport_mobile: 1100 }, /menor a mayor/ ], [ 'un color del sistema que se quita', { system_colors: [ { _id: 'primary', _remove: true } ] }, /no se quitan/ ], [ 'CSS con etiquetas', { custom_css: '</style><script>x()</script>' }, /builder-code/ ], [ 'una letra que cierra la regla', { system_typography: [ { _id: 'primary', typography_font_family: 'Lato";}body{display:none}.x{a:"' } ] }, /nombre de una letra/ ], [ 'un selector con reglas', { page_title_selector: 'h1{}body' }, /selector/ ], [ 'una fila que no existe', { custom_colors: [ { _id: 'nada', color: '#fff' } ] }, /verde01/ ] ] ) {
		const was = await state();
		const r = await ask( DESIGN, { action: 'set', settings } );
		expect( ! r.tarjeta && re.test( JSON.stringify( r.resultado ) ) && same( await state(), was ), `${ what }: se rechaza antes de la tarjeta, diciendo por dónde`, said( r ) );
	}
	for ( const page_title_selector of [ '.page > h1.entry-title', 'h1:not(.x)', '[class*="entry-title"]' ] ) {
		await round( `el selector del título «${ page_title_selector }»`, DESIGN, { action: 'set', settings: { page_title_selector } }, { done: ( n ) => JSON.stringify( kitOf( n ) ).includes( JSON.stringify( page_title_selector ).slice( 1, -1 ) ) || kitOf( n ).includes( page_title_selector ), after: async () => {
			const page = await css( made.url );
			expect( page.text.replace( /\s+/g, '' ).includes( `${ page_title_selector.replace( /\s+/g, '' ) }{display:var(--page-title-display)` ), 'sale entero en el CSS del sitio', ( page.text.match( /[^}]*\{display:\s*var\(--page-title-display\)/ ) || [] )[ 0 ] );
		} } );
	}
	const step = await mcp( 'digitalisimo-ia/builder-design', { action: 'set', settings: { custom_css: 'a{color:red}' } } );
	expect( step.ok?.needs_confirmation && step.ok.confirm_code && ! /a\{color:red\}/.test( ( await state() ).kit ), 'por el MCP, el CSS va en dos pasos', step.ok || step.error );
	const twice = await mcp( 'digitalisimo-ia/builder-design', { action: 'set', settings: { custom_css: 'a{color:red}' }, confirm_code: step.ok?.confirm_code } );
	expect( twice.ok?.ok && /a\{color:red\}/.test( ( await state() ).kit ), 'y con el código se hace', twice.ok || twice.error );
	const undo1 = await mcp( 'digitalisimo-ia/builder-design', { action: 'undo', change_id: twice.ok?.change_id } );
	expect( undo1.ok?.ok, 'y se deshace', undo1.error );
	// Alguien cambia el mismo color entre la tarjeta y el sí.
	const asked = await ask( DESIGN, { action: 'set', settings: { custom_colors: [ { _id: 'verde01', color: '#000001' } ] } } );
	const mid = await mcp( 'digitalisimo-ia/builder-design', { action: 'set', settings: { custom_colors: [ { _id: 'verde01', color: '#000002' } ] } } );
	const late = await answer( asked );
	expect( late.resultado?.estado !== 'ok' && /#000002/.test( ( await state() ).kit ), 'si alguien lo cambió entre la tarjeta y el sí, no se escribe', late.resultado );
	await mcp( 'digitalisimo-ia/builder-design', { action: 'undo', change_id: mid.ok?.change_id } );
	const pageRead = async () => ( await probe( 'pagina', { post: made.pagina } ) ).da;
	await round( 'ajustes de una página', DESIGN, { action: 'set', post_id: made.pagina, settings: { hide_title: 'yes', template: 'elementor_canvas', background_background: 'classic', background_color: '#fefefe' } }, { read: pageRead, text: /ajustes de la página «Página del diseño»/, done: ( n ) => /elementor_canvas/.test( JSON.stringify( n ) ) && /fefefe/.test( JSON.stringify( n ) ) } );
	await round( 'poner el sitio en mantenimiento (casilla)', DESIGN, { action: 'maintenance', mode: 'maintenance', template: 'Volvemos pronto' }, { ack: true, text: /tus visitantes verán la plantilla «Volvemos pronto»/, done: ( n ) => n.mantenimiento.mode === 'maintenance', after: async () => {
		const page = await visit( made.url );
		expect( page.codigo === 503, 'los visitantes ven la página de mantenimiento', page.codigo );
	} } );
	const open = await visit( made.url );
	expect( open.codigo === 200, 'y al deshacer, otra vez el sitio', open.codigo );
}

if ( modes.includes( 'variables' ) ) {
	console.log( 'Variables, clases y estilos de fábrica (editor nuevo)' );
	const probeOf = async ( name, input ) => {
		const asked = await ask( name, input );
		if ( ! asked.tarjeta ) {
			return { asked };
		}
		return { asked, yes: await answer( asked ) };
	};
	const v = await probeOf( 'digitalisimo-manage-global-variable', { operations: [ { action: 'create', type: 'global-color-variable', label: 'marca', value: '#0A7A3B' } ] } );
	if ( ! v.asked.tarjeta && /no existe|no hay|unknown/i.test( JSON.stringify( v.asked.resultado || '' ) ) ) {
		console.log( '  (el editor nuevo está apagado en este sitio: ATOMIC=1)' );
	} else {
		const made3 = v.yes?.resultado?.datos;
		expect( made3?.change_id, 'crear una variable deja con qué deshacerla', said( v.yes || v.asked ) );
		const s1 = await state();
		const vid = Object.keys( JSON.parse( s1.variables ).data )[ 0 ];
		const ch = await probeOf( 'digitalisimo-manage-global-variable', { operations: [ { action: 'update', id: vid, label: 'marca', value: '#000000' } ] } );
		expect( /«marca»: de #0A7A3B a #000000 \(no encontré ninguna página que lo use\)/i.test( ch.asked.tarjeta?.text || '' ), 'la tarjeta dice cuántas páginas la usan', said( ch.asked ) );
		const back = await answer( await ask( DESIGN, { action: 'undo', change_id: ch.yes?.resultado?.datos?.change_id || '' } ) );
		expect( back.resultado?.estado === 'ok' && same( JSON.parse( ( await state() ).variables ).data, JSON.parse( s1.variables ).data ), 'y se deshace', back.resultado );
		const c1 = await probeOf( 'digitalisimo-manage-classes', { operations: [ { action: 'create', label: 'tarjeta', css: 'color: red; padding: 10px' } ] } );
		expect( c1.yes?.resultado?.datos?.change_id, 'crear una clase', said( c1.yes || c1.asked ) );
		const c2 = await probeOf( 'digitalisimo-manage-classes', { operations: [ { action: 'update', label: 'tarjeta', css: 'color: blue' } ] } );
		expect( /«tarjeta»/.test( c2.asked.tarjeta?.text || '' ), 'cambiarla la nombra', said( c2.asked ) );
		// Una variable dentro de una clase: se dice, y no se quita deshaciendo su creación.
		const label = JSON.parse( s1.variables ).data[ vid ].label;
		const c3 = await probeOf( 'digitalisimo-manage-classes', { operations: [ { action: 'create', label: 'conmarca', css: `color: var(--${ label })` } ] } );
		const gone = await ask( 'digitalisimo-manage-global-variable', { operations: [ { action: 'delete', id: vid } ] } );
		expect( /la clase «conmarca»/.test( gone.tarjeta?.text || '' ), 'quitar una variable que lleva una clase lo dice', [ said( gone ), said( c3.yes || c3.asked ) ] );
		const held = await ask( DESIGN, { action: 'undo', change_id: made3?.change_id || '' } );
		expect( ! held.tarjeta && /ya se usa|cambió eso mismo/.test( JSON.stringify( held.resultado ) ), 'y deshacer su creación se niega', said( held ) );
		await answer( await ask( DESIGN, { action: 'undo', change_id: c3.yes?.resultado?.datos?.change_id || '' } ) );
		const u2 = await answer( await ask( DESIGN, { action: 'undo', change_id: c2.yes?.resultado?.datos?.change_id || '' } ) );
		const u1 = await answer( await ask( DESIGN, { action: 'undo', change_id: c1.yes?.resultado?.datos?.change_id || '' } ) );
		expect( u2.resultado?.estado === 'ok' && u1.resultado?.estado === 'ok', 'deshacer el cambio y la creación', [ u2.resultado, u1.resultado ] );
		const d = await probeOf( 'digitalisimo-manage-default-styles', { operations: [ { action: 'update', tag: 'h2', css: 'color: green' } ] } );
		expect( /estilo de fábrica de todo el sitio/.test( d.asked.tarjeta?.text || '' ), 'un estilo de fábrica dice que es de todo el sitio', said( d.asked ) );
		const ud = await answer( await ask( DESIGN, { action: 'undo', change_id: d.yes?.resultado?.datos?.change_id || '' } ) );
		expect( ud.resultado?.estado === 'ok', 'y se deshace', ud.resultado );
	}
}

if ( modes.includes( 'codigo' ) ) {
	console.log( 'Código propio' );
	const js = '<script>window.digiPixel = 1; fetch("https://medidor.test/v?x=1&y=2");</script>';
	const has = async ( url ) => ( await visit( url ) ).html.includes( 'digiPixel' );
	await round( 'agregar código encendido en todo el sitio', CODE, { action: 'create', title: 'Pixel', code: js, location: 'head', on: true }, { ack: true, text: /medidor\.test/, done: ( n ) => n.piezas.some( ( p ) => p[ 3 ] === 'Pixel' && p[ 2 ] === 'publish' ), after: async ( n, yes ) => {
		expect( await has( made.url ) && await has( made.url_otra ), 'sale en las páginas públicas' );
		const id = yes.resultado.datos.id;
		await round( 'dejarlo sólo en una página', CODE, { action: 'update', id, where: [ made.pagina ] }, { ack: true, text: /sólo en «Página del diseño»/, after: async () => expect( await has( made.url ) && ! await has( made.url_otra ), 'corre sólo ahí' ) } );
		await round( 'cambiar una parte', CODE, { action: 'update', id, find: 'x=1&y=2', with: 'x=9&y=2' }, { ack: true, done: ( s ) => JSON.stringify( s.piezas ).includes( 'x=9&y=2' ) } );
		await round( 'apagarlo (sin casilla)', CODE, { action: 'switch', id, on: false }, { text: /deja de correr/, after: async () => {
			expect( ! await has( made.url ), 'apagado, no corre' );
		} } );
		expect( await has( made.url ), 'y al deshacer vuelve a correr' );
		await round( 'quitarlo', CODE, { action: 'delete', id }, { done: ( s ) => ! s.piezas.some( ( p ) => p[ 0 ] === id ) } );
	} } );
	expect( ! await has( made.url ), 'al deshacer la creación, ya no corre' );
	for ( const [ what, input, re ] of [ [ 'sin etiquetas', { action: 'create', title: 'X', code: 'alert(1)' }, /etiquetas/ ], [ 'PHP', { action: 'create', title: 'X', code: '<?php echo 1; ?>' }, /PHP/ ], [ 'una etiqueta sin cerrar', { action: 'create', title: 'X', code: '<script>x()' }, /cerrar/ ], [ 'una clave que no va', { action: 'create', title: 'X', code: '<b>x</b>', prioridad: 1 }, /prioridad|additional|válid/i ], [ 'una página que no existe', { action: 'create', title: 'X', code: '<b>x</b>', where: [ 999999 ] }, /No encontré la página/ ] ] ) {
		const was = await state();
		const r = await ask( CODE, input );
		expect( ! r.tarjeta && re.test( JSON.stringify( r.resultado ) ) && same( await state(), was ), `${ what }: se rechaza sin escribir`, said( r ) );
	}
	const long = await ask( CODE, { action: 'create', title: 'Largo', code: `<script>/*${ 'a'.repeat( 61000 ) }*/ location="x"</script>` } );
	expect( ! long.tarjeta && /no se podría ver entero/.test( JSON.stringify( long.resultado ) ), 'uno que no cabe en la tarjeta no se pone desde aquí', said( long ) );
	const event = await ask( CODE, { action: 'create', title: 'Img', code: '<img src=x onerror=alert(1)>' } );
	expect( event.tarjeta?.ack && /programa \(JavaScript\)/.test( event.tarjeta.final ), 'un onerror se dice como programa', said( event ) );
	const key = '<script>init({"api_key":"sk_live_abcdefghijklmnop123456"});</script>';
	const step = await mcp( 'digitalisimo-ia/builder-code', { action: 'create', title: 'Con clave', code: key, on: false } );
	expect( step.ok?.needs_confirmation && ! ( await state() ).piezas.some( ( p ) => p[ 3 ] === 'Con clave' ), 'por el MCP va en dos pasos', step.ok || step.error );
	const two = await mcp( 'digitalisimo-ia/builder-code', { action: 'create', title: 'Con clave', code: key, on: false, confirm_code: step.ok?.confirm_code } );
	const got = await mcp( 'digitalisimo-ia/builder-code', { action: 'get', id: two.ok?.id } );
	expect( two.ok?.ok && ! /sk_live_abc/.test( JSON.stringify( [ two, got, step ] ) ) && /clave oculta/.test( JSON.stringify( got.ok ) ), 'una clave dentro del código sale tapada', got.ok || got.error );
	const editor = await mcp( 'digitalisimo-ia/builder-code', { action: 'list' }, { como: 1 } );
	expect( ! editor.ok, 'una editora no lo ve', editor );
	await mcp( 'digitalisimo-ia/builder-code', { action: 'undo', change_id: two.ok?.change_id } );
}

if ( modes.includes( 'archivos' ) ) {
	console.log( 'Fuentes e íconos' );
	const f = made.archivos;
	await round( 'agregar una fuente', ASSETS, { action: 'add_font', family: 'Marca Propia', files: [ { file: f.woff, weight: 400 }, { file: f.ttf, weight: 400 }, { file: 'Marca-Bold.woff', weight: 700 } ] }, { text: /normal y negrita/, done: ( n ) => n.piezas.some( ( p ) => p[ 3 ] === 'Marca Propia' && p[ 2 ] === 'publish' ), after: async ( n, yes ) => {
		const id = yes.resultado.datos.id;
		const use = await answer( await ask( DESIGN, { action: 'set', settings: { system_typography: [ { _id: 'primary', typography_font_family: 'Marca Propia' } ] } } ) );
		const page = await css( made.url );
		expect( use.resultado?.estado === 'ok' && /font-family:\s*'Marca Propia'/.test( page.text ) && /Marca-Bold\.woff/.test( page.text ), 'se usa en todo el sitio y la página pública la carga', [ use.resultado, page.page.codigo ] );
		const undoFont = await ask( ASSETS, { action: 'undo', change_id: yes.resultado.datos.change_id } );
		expect( undoFont.tarjeta?.ack && /diseño general de todo tu sitio/.test( undoFont.tarjeta.text ), 'deshacerla en uso, también', said( undoFont ) );
		const del = await ask( ASSETS, { action: 'remove', id } );
		expect( del.tarjeta?.ack && /diseño general de todo tu sitio/.test( del.tarjeta.text ), 'quitarla en uso pide casilla y dice dónde se usa', said( del ) );
		await answer( await ask( DESIGN, { action: 'undo', change_id: use.resultado?.datos?.change_id || '' } ) );
		await round( 'quitarle un grosor', ASSETS, { action: 'update_font', id, drop: [ '700' ] }, { ack: true, text: /quito negrita/, done: ( s ) => ! /Marca-Bold/.test( JSON.stringify( s.piezas ) ) } );
		await round( 'quitarla', ASSETS, { action: 'remove', id }, { done: ( s ) => ! s.piezas.some( ( p ) => p[ 0 ] === id ) } );
	} } );
	// Sin espacio, el editor nuevo no le pone comillas en su CSS y un signo lo rompe: no se crea.
	for ( const family of [ 'A+B/C', "L'Amour", 'A(B' ] ) {
		const asked = await ask( ASSETS, { action: 'add_font', family, files: [ { file: f.woff, weight: 400 } ] } );
		expect( ! asked.tarjeta && /Usa uno con espacio/.test( JSON.stringify( asked ) ), `agregar «${ family }», con un signo y sin espacio: se niega diciendo cómo sí`, asked.tarjeta || asked );
	}
	// Un nombre con signos se llama igual en su @font-face y donde se usa (el constructor lo escribía como un título).
	for ( const family of [ "L'Encre & Co (Negra)", 'A+B C/D', 'हिन्दी लिपि' ] ) {
		await round( `agregar «${ family }»`, ASSETS, { action: 'add_font', family, files: [ { file: f.woff, weight: 400 } ] }, { done: ( n ) => n.piezas.some( ( p ) => p[ 3 ] === family && p[ 2 ] === 'publish' ), after: async () => {
			const use = await answer( await ask( DESIGN, { action: 'set', settings: { system_typography: [ { _id: 'primary', typography_font_family: family } ] } } ) );
			const page = await css( made.url );
			const face = [ `font-family: "${ family }";`, `font-family: '${ family }';` ].some( ( x ) => page.text.includes( x ) );
			expect( use.resultado?.estado === 'ok' && face && page.text.includes( `-font-family: "${ family }"` ) || page.text.includes( `-font-family:"${ family }"` ), `«${ family }» sale igual en su @font-face y en el diseño general`, [ use.resultado, ( page.text.match( /font-family:[^;}]*[;}]/g ) || [] ).slice( 0, 12 ) ] );
			await answer( await ask( DESIGN, { action: 'undo', change_id: use.resultado?.datos?.change_id || '' } ) );
		} } );
	}
	await round( 'agregar un conjunto de íconos', ASSETS, { action: 'add_icons', file: f.iconos }, { text: /3 íconos/, done: ( n ) => n.piezas.some( ( p ) => p[ 1 ] === 'elementor_icons' && p[ 2 ] === 'publish' ), after: async ( n, yes ) => {
		const got = await mcp( 'digitalisimo-ia/builder-assets', { action: 'get', id: yes.resultado.datos.id } );
		expect( got.ok?.como_se_usa?.value === 'ferre-martillo' && got.ok.library === 'ferreteria', 'dice cómo se usa cada uno', got.ok || got.error );
		const files = await probe( 'iconos' );
		expect( files.da.length >= 3 && ! files.da.some( ( x ) => /html|txt|\.js$|\.svg|\.eot|animation/.test( x ) ) , 'en su carpeta sólo hay fuente, estilos y su ficha (ni demostración ni programas)', files.da );
	} } );
	const tmp = await probe( 'sobras' );
	expect( tmp.da?.length === 0, 'no quedan carpetas temporales', tmp.da );
	for ( const [ what, input, re ] of [ [ 'una fuente falsa', { action: 'add_font', family: 'F', files: [ { file: f.falsa } ] }, /no es una fuente/ ], [ 'una cortada', { action: 'add_font', family: 'F', files: [ { file: f.cortada } ] }, /no es una fuente/ ], [ 'una dirección', { action: 'add_font', family: 'F', files: [ { file: 'http://169.254.169.254/x.woff2' } ] }, /No descargo/ ], [ 'un nombre con comillas', { action: 'add_font', family: "x'; } body{", files: [ { file: f.woff } ] }, /family/ ], ...[ 'programa', 'escapa', 'importa', 'todo el sitio', 'otro sitio', 'nombre', 'disfraz' ].map( ( k ) => [ `un .zip con ${ k }`, { action: 'add_icons', file: f[ 'zip_' + k ] }, /no se puede usar/ ] ) ] ) {
		const was = await state();
		const r = await ask( ASSETS, input );
		expect( ! r.tarjeta && re.test( JSON.stringify( r.resultado ) ) && same( await state(), was ), `${ what }: se rechaza sin escribir`, said( r ) );
	}
}
if ( modes.includes( 'sinpermiso' ) ) {
	console.log( 'Quien administra sin permiso de HTML libre (una red, o DISALLOW_UNFILTERED_HTML)' );
	const css0 = '.menu > li{color:red}';
	const seed = await probe( 'siembra', { css: css0, post: made.pagina } );
	const off = await probe( 'sin_html', { si: 1 } );
	expect( off.puede === false && seed.codigo, 'el usuario no lo tiene' );
	const pageRead = async () => ( await probe( 'pagina', { post: made.pagina } ) ).da;
	const all = async () => [ await state(), await pageRead() ];
	const refuse = async ( what, name, input, re = /permiso|no puede/i ) => {
		const was = await all();
		const r = await ask( name, input );
		expect( ! r.tarjeta && re.test( JSON.stringify( r.resultado || r ) ) && same( await all(), was ), `${ what }: se niega antes de escribir y todo sigue idéntico`, said( r ) );
	};
	const id = seed.codigo;
	const code0 = JSON.stringify( ( await state() ).piezas.find( ( p ) => p[ 0 ] === id )?.[ 4 ]._elementor_code );
	expect( /digiEtiqueta/.test( ( await visit( made.url ) ).html ), 'el código que ya estaba corre' );
	const cut = await answer( await ask( CODE, { action: 'switch', id, on: false } ) );
	const row = ( await state() ).piezas.find( ( p ) => p[ 0 ] === id );
	expect( cut.resultado?.estado === 'ok' && row[ 2 ] === 'draft' && JSON.stringify( row[ 4 ]._elementor_code ) === code0, 'apagarlo no toca el código', [ cut.resultado, row ] );
	await refuse( 'encenderlo', CODE, { action: 'switch', id, on: true } );
	await refuse( 'deshacer (volvería a correr)', CODE, { action: 'undo', change_id: cut.resultado?.datos?.change_id || '' } );
	await refuse( 'crear código', CODE, { action: 'create', title: 'X', code: '<b>x</b>' } );
	await round( 'quitarlo, apagado', CODE, { action: 'delete', id }, { done: ( s ) => ! s.piezas.some( ( p ) => p[ 0 ] === id ) } );
	await refuse( 'un color, con CSS ya puesto', DESIGN, { action: 'set', settings: { button_background_color: '#445566' } } );
	await refuse( 'ocultar el título de una página con CSS', DESIGN, { action: 'set', post_id: made.pagina, settings: { hide_title: 'yes' } } );
	await refuse( 'poner CSS', DESIGN, { action: 'set', settings: { custom_css: 'a{color:red}' } } );
	await probe( 'sin_html', { si: 0 } );
	const again = await answer( await ask( CODE, { action: 'undo', change_id: cut.resultado?.datos?.change_id || '' } ) );
	expect( again.resultado?.estado === 'ok' && /digiEtiqueta/.test( ( await visit( made.url ) ).html ), 'quien sí puede, lo vuelve a encender y corre', again.resultado );
	await probe( 'siembra', { css: '', post: made.pagina } );
	await probe( 'sin_html', { si: 1 } );
	await round( 'un color, sin CSS puesto', DESIGN, { action: 'set', settings: { custom_colors: [ { _id: 'verde01', color: '#0B5E2C' } ] } }, { done: ( n ) => /#0B5E2C/.test( n.kit ) } );
	await round( 'los ajustes de una página', DESIGN, { action: 'set', post_id: made.pagina, settings: { hide_title: 'yes' } }, { read: pageRead } );
	await round( 'agregar una fuente', ASSETS, { action: 'add_font', family: 'Sin Permiso', files: [ { file: made.archivos.woff } ] }, { done: ( n ) => n.piezas.some( ( p ) => p[ 3 ] === 'Sin Permiso' ) } );
	await round( 'agregar íconos', ASSETS, { action: 'add_icons', file: made.archivos.iconos }, { done: ( n ) => n.piezas.some( ( p ) => p[ 1 ] === 'elementor_icons' ) } );
	await round( 'el mantenimiento', DESIGN, { action: 'maintenance', mode: 'maintenance', template: 'Volvemos pronto' }, { ack: true } );
	const { post } = await api( '/chat', { paso: 'pagina' } );
	const read = async () => { const x = await api( '/chat', { paso: 'ver', post } ); return { arbol: x.arbol, publica: x.publica }; };
	const box = { post, read };
	await round( 'poner un contenedor', PW, { action: 'add', post_id: post, widget_type: 'container', place: { after: 'chc0001' } }, box );
	await round( 'configurarlo', PW, { action: 'configure', post_id: post, element_id: 'chc0001', settings: { min_height: { size: 300, unit: 'px' } } }, box );
	await round( 'moverlo', PW, { action: 'move', post_id: post, element_id: 'chc0002', place: { inside: 'chc0001', at: 'end' } }, box );
	await round( 'duplicarlo', PW, { action: 'duplicate', post_id: post, element_id: 'chc0001' }, box );
	await round( 'quitarlo con lo suyo', PW, { action: 'remove', post_id: post, element_id: 'chc0001' }, { ...box, ack: true } );
	await round( 'hacer global una pieza', PW, { action: 'save_global', post_id: post, element_id: 'cha0001', title: 'De quien no puede' }, box );
	await probe( 'sin_html', { si: 0 } );
}

const php = await probe( 'errores' );
expect( Array.isArray( php.da ) && php.da.length === 0, 'sin avisos ni errores de PHP nuestros', php.da );
console.log( `diseño: ${ good } comprobaciones bien, ${ bad.length } fallan` );
process.exit( bad.length ? 1 : 0 );
