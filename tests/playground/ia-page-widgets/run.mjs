// Conductor del barrido de «cualquier widget» (ia-page-widgets.sh): node run.mjs <puerto> <host> <carpeta de resultados>
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';
const [ , , port, host, out ] = process.argv;
const modes = ( process.env.MODE || 'medir menu barrido' ).split( /\s+/ );
const token = modes.includes( 'unir' ) ? '' : fs.readFileSync( `${ out }/probe/token.txt`, 'utf8' ).trim();
const base = `http://127.0.0.1:${ port }`;
const sleep = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );
// Una petición a la sonda. Si el servidor no contesta (el guardián de recursos de la máquina puede pausar el sitio o
// este conductor a media petición), devuelve { code: 'sin_respuesta' } en vez de tumbar el barrido.
async function api( route, body ) {
	let res, text;
	try {
		res = await fetch( `${ base }/?rest_route=${ encodeURIComponent( '/digi-pw/v1' + route.split( '?' )[ 0 ] ) }${ route.includes( '?' ) ? '&' + route.split( '?' )[ 1 ] : '' }`, {
			method: body ? 'POST' : 'GET',
			headers: { Host: host, 'X-Digi-PW': token, ...( body ? { 'Content-Type': 'application/json' } : {} ) },
			body: body ? JSON.stringify( body ) : undefined,
			signal: AbortSignal.timeout( 600000 ),
		} );
		text = await res.text();
	} catch ( e ) {
		return { code: 'sin_respuesta', text: String( e ) };
	}
	try {
		return JSON.parse( text );
	} catch ( e ) {
		return { code: 'not_json', status: res.status, text: text.slice( 0, 2000 ) };
	}
}
let failed = 0;
// La tabla del barrido, de una corrida o de varias partes juntas (MODE=unir, sin sitio).
function report( rows, total, kind, suffix ) {
	const ok = rows.filter( ( x ) => ! x.fail && ! x.niega );
	const no = rows.filter( ( x ) => ! x.fail && x.niega );
	// Todo sale bien con la herramienta, pero ni con su contenido ni en su lugar se vio nada. Avisado no es lo mismo que callado.
	const blind = rows.filter( ( x ) => /^no pinta nada.*lo avisó/.test( x.fail || '' ) );
	const bad = rows.filter( ( x ) => x.fail && ! blind.includes( x ) );
	const reason = ( x ) => x.fail.split( /[:(]/ )[ 0 ].trim() + ( /SIN aviso/.test( x.fail ) ? ' (sin aviso)' : /lo avisó/.test( x.fail ) ? ' (avisado)' : '' );
	const groups = {};
	for ( const x of bad ) {
		( groups[ reason( x ) ] = groups[ reason( x ) ] || [] ).push( x );
	}
	const types = {};
	const untested = {};
	for ( const x of ok ) {
		for ( const t of x.tipos || [] ) {
			types[ t ] = ( types[ t ] || 0 ) + 1;
		}
		for ( const t of x.sin_valor || [] ) {
			untested[ t ] = ( untested[ t ] || 0 ) + 1;
		}
	}
	const md = [];
	md.push( `# Barrido de «cualquier widget» (${ kind })`, '' );
	md.push( `Widgets registrados: ${ total.registrados } (${ total.atomicos } atómicos, ${ total.registrados - total.atomicos - rows.length } fuera de este barrido, ${ rows.length } probados).`, '' );
	md.push( '| Resultado | Widgets |', '|---|---|' );
	md.push( `| Pasan todo (esquema, crear, deshacer idéntico, un ajuste de cada tipo, duplicar, mover, quitar, página pública sin errores de PHP y con la pieza) | ${ ok.length } |` );
	md.push( `| … de ellos, se ven en una página corriente con un ajuste cambiado de cada tipo | ${ ok.filter( ( x ) => ! x.lugar && ! x.empty ).length } |` );
	md.push( `| … de ellos, se ven sólo con su contenido puesto o en el lugar donde van (segunda vuelta) | ${ ok.filter( ( x ) => x.lugar ).length } |` );
	md.push( `| … de ellos, sale su caja pero sin nada visible tampoco en la segunda vuelta | ${ ok.filter( ( x ) => x.empty ).length } |` );
	md.push( `| … de ellos, con avisos «Deprecated» de PHP (no cuentan como falla) | ${ ok.filter( ( x ) => x.deprecated ).length } |` );
	md.push( `| … de ellos, ocultos en el panel del editor | ${ ok.filter( ( x ) => x.hidden ).length } |` );
	md.push( `| … recién puestos con sus valores de fábrica: se ven / sale su caja vacía / no pintan nada | ${ rows.filter( ( x ) => x.de_fabrica === 'visible' ).length } / ${ rows.filter( ( x ) => x.de_fabrica === 'vacia' ).length } / ${ rows.filter( ( x ) => x.de_fabrica === 'no_sale' ).length } |` );
	md.push( `| No se ponen, y la herramienta dice qué falta (otro complemento) o que no son una pieza | ${ no.length } |` );
	md.push( `| … de ellos, versiones anteriores con algún ajuste que el constructor no conserva y la herramienta rechaza diciéndolo | ${ ok.filter( ( x ) => x.no_conserva ).length } |` );
	md.push( `| Se ponen, configuran, mueven y deshacen bien, pero no se vieron en ningún lugar de este ensayo; la herramienta lo avisa al ponerlos | ${ blind.length } |` );
	md.push( `| Fallan | ${ bad.length } |`, '' );
	md.push( '## Fallas, por motivo', '' );
	for ( const [ why, list ] of Object.entries( groups ).sort( ( a, b ) => b[ 1 ].length - a[ 1 ].length ) ) {
		md.push( `### ${ why } (${ list.length })`, '' );
		for ( const x of list ) {
			md.push( `- \`${ x.name }\`: ${ x.fail.replace( /\s+/g, ' ' ).slice( 0, 400 ) }` );
		}
		md.push( '' );
	}
	md.push( '## Los que se ven con su contenido o en su lugar', '' );
	for ( const [ where ] of Object.entries( Object.groupBy( ok.filter( ( x ) => x.lugar ), ( x ) => x.lugar ) ) ) {
		const list = ok.filter( ( x ) => x.lugar === where );
		md.push( `- ${ where } (${ list.length }): ${ list.map( ( x ) => x.name ).join( ', ' ) }` );
	}
	md.push( '', '## No se vieron en ningún lugar de este ensayo (avisado)', '', ...blind.map( ( x ) => `- \`${ x.name }\`: ${ ( ( x.dice || [] )[ 0 ] || ( x.avisos || [] ).find( ( a ) => /vacío/.test( a ) ) || '' ).replace( /\s+/g, ' ' ).slice( 0, 320 ) }` ) );
	md.push( '', '## Sale su caja, sin nada visible', '', ok.filter( ( x ) => x.empty ).map( ( x ) => x.name ).join( ', ' ) || 'ninguno', '' );
	md.push( '## No se ponen, y se dice por qué', '' );
	for ( const [ why, list ] of Object.entries( Object.groupBy( no, ( x ) => x.niega.replace( /^No lo puse: /, '' ).slice( 0, 160 ) ) ) ) {
		md.push( `- ${ why } (${ list.length }): ${ list.map( ( x ) => x.name ).join( ', ' ) }` );
	}
	md.push( '' );
	md.push( '## Tipos de control cambiados (en cuántos widgets)', '', Object.entries( types ).sort( ( a, b ) => b[ 1 ] - a[ 1 ] ).map( ( [ k, n ] ) => `${ k } ${ n }` ).join( ', ' ), '' );
	md.push( '## Tipos de control que el barrido no supo cambiar (en cuántos widgets)', '', Object.entries( untested ).sort( ( a, b ) => b[ 1 ] - a[ 1 ] ).map( ( [ k, n ] ) => `${ k } ${ n }` ).join( ', ' ) || 'ninguno', '' );
	md.push( `Esquema más pesado: ${ Math.max( 0, ...rows.map( ( x ) => x.schema?.max_bytes || 0 ) ) } bytes por parte; el widget con más ajustes: ${ Math.max( 0, ...rows.map( ( x ) => x.schema?.reales || 0 ) ) }. Cambios delicados que pidieron el segundo paso: ${ rows.filter( ( x ) => x.two_step ).length }. Páginas pedidas también por su dirección pública, con el tema: ${ rows.filter( ( x ) => x.single ).length } (las demás se pintan por lotes con el mismo método del constructor). Avisos de PHP del entorno, iguales en casi todas las páginas y no contados: ${ total.ruido.length }. Tiempo: ${ total.segundos } s.` );
	if ( total.ruido.length ) {
		md.push( '', '## Avisos de PHP del entorno (no son de un widget)', '', ...total.ruido.map( ( e ) => `- ${ e.slice( 0, 300 ) }` ) );
	}
	fs.writeFileSync( `${ out }/barrido-${ suffix }.json`, JSON.stringify( { total, rows }, null, 1 ) );
	fs.writeFileSync( `${ out }/barrido-${ suffix }.md`, md.join( '\n' ) + '\n' );
	console.log( `barrido (${ suffix }): ${ ok.length } de ${ rows.length } pasan; ${ no.length } no se ponen y se dice por qué; ${ blind.length } no se vieron en este ensayo, avisado; ${ bad.length } fallan. Tabla: ${ out }/barrido-${ suffix }.md` );
	for ( const [ why, list ] of Object.entries( groups ) ) {
		console.log( `  ${ why }: ${ list.length } (p. ej. ${ list.slice( 0, 3 ).map( ( x ) => x.name ).join( ', ' ) })` );
	}
}
if ( modes.includes( 'unir' ) ) {
	// Todas las partes que haya en la carpeta; de un widget que sale en dos, vale la última que se escribió.
	const kind = process.env.ESTRUCTURA || 'container';
	const files = fs.readdirSync( out ).filter( ( f ) => f.startsWith( `barrido-${ kind }.` ) && /\.json$/.test( f ) && ! /parcial/.test( f ) && f !== `barrido-${ kind }.json` ).sort( ( a, b ) => fs.statSync( `${ out }/${ a }` ).mtimeMs - fs.statSync( `${ out }/${ b }` ).mtimeMs );
	const got = files.map( ( f ) => JSON.parse( fs.readFileSync( `${ out }/${ f }`, 'utf8' ) ) );
	const byName = new Map( got.flatMap( ( x ) => x.rows ).map( ( row ) => [ row.name, row ] ) );
	console.log( `unir: ${ files.join( ', ' ) }` );
	report( [ ...byName.values() ], { ...got[ 0 ].total, segundos: got.reduce( ( n, x ) => n + x.total.segundos, 0 ), ruido: [ ...new Set( got.flatMap( ( x ) => x.total.ruido ) ) ] }, kind, kind );
}
if ( modes.includes( 'medir' ) ) {
	const t = await api( '/tools' );
	// Por partes: los controles de cientos de widgets no caben en la memoria de una sola petición.
	let w = { widgets: [] };
	const crashed = [];
	for ( let from = 0; ; ) {
		const part = await api( `/widgets?desde=${ from }&cuantos=25` );
		if ( ! part.widgets ) {
			// Uno tumbó PHP: se anota y se sigue con el siguiente.
			const last = fs.existsSync( `${ out }/probe/ultimo-widget.txt` ) ? fs.readFileSync( `${ out }/probe/ultimo-widget.txt`, 'utf8' ) : '';
			const done = w.widgets.length + crashed.length;
			if ( ! last || crashed.includes( last ) || crashed.length > 20 ) {
				w = { ...part, widgets: null };
				break;
			}
			crashed.push( last );
			let one = from;
			// Avanza de uno en uno hasta pasar el que falla.
			for ( ; ; one++ ) {
				const single = await api( `/widgets?desde=${ one }&cuantos=1` );
				if ( ! single.widgets ) {
					w.widgets.push( { name: last, error: 'tumba PHP al pedir sus controles', atomic: false, types: {}, categories: [] } );
					one++;
					break;
				}
				w.widgets.push( ...single.widgets );
			}
			from = one;
			continue;
		}
		w = { ...part, widgets: w.widgets.concat( part.widgets ) };
		from += 25;
		if ( from >= part.total ) {
			break;
		}
	}
	fs.writeFileSync( `${ out }/medir.json`, JSON.stringify( { tools: t, widgets: w }, null, 1 ) );
	if ( ! t.tools || ! w.widgets ) {
		console.log( 'medir: la sonda no contestó', JSON.stringify( t ).slice( 0, 400 ), JSON.stringify( w ).slice( 0, 400 ) );
		failed++;
	} else {
		const by = {};
		for ( const row of t.tools ) {
			const g = row.group || '(siempre)';
			by[ g ] = by[ g ] || { n: 0, chars: 0 };
			by[ g ].n++;
			by[ g ].chars += row.chars;
		}
		console.log( `medir: ${ t.tools.length } herramientas, ${ t.all_chars } caracteres con todos los grupos; sin grupos ${ t.base_chars } (+ ${ t.more_tool } de la que los pide). Instrucciones: ${ JSON.stringify( t.system ) }` );
		for ( const [ g, v ] of Object.entries( by ) ) {
			console.log( `  ${ g }: ${ v.n } herramientas, ${ v.chars } caracteres (~${ Math.round( v.chars / 2.5 ) } tokens)` );
		}
		const classic = w.widgets.filter( ( x ) => ! x.atomic );
		const types = {};
		for ( const x of classic ) {
			for ( const [ k, n ] of Object.entries( x.types ) ) {
				types[ k ] = ( types[ k ] || 0 ) + n;
			}
		}
		console.log( `medir: ${ w.widgets.length } widgets registrados (${ classic.length } no atómicos, ${ w.widgets.length - classic.length } atómicos); WooCommerce ${ w.woocommerce ? 'sí' : 'no' }; contenedores ${ w.container ? 'sí' : 'no' }; editor atómico ${ w.atomic ? 'sí' : 'no' }` );
		console.log( '  tipos de control: ' + Object.entries( types ).sort( ( a, b ) => b[ 1 ] - a[ 1 ] ).map( ( [ k, n ] ) => `${ k }×${ n }` ).join( ' ' ) );
	}
}
// «El menú del encabezado en una sola línea»: 11 enlaces en la plantilla del encabezado, con los ajustes del widget y sin
// CSS a mano; en Chrome (CHROME_PATH), cuántas filas ocupa antes, después y al deshacer.
if ( modes.includes( 'menu' ) ) {
	const bad = [];
	const expect = ( ok, what ) => {
		console.log( `  ${ ok ? 'ok' : 'FALLA' }: ${ what }` );
		if ( ! ok ) {
			bad.push( what );
		}
	};
	const put = await api( '/encabezado', {} );
	const measure = ( width ) => {
		if ( ! process.env.CHROME_PATH ) {
			return null;
		}
		const dir = fs.mkdtempSync( `${ out }/chrome-` );
		try {
			const html = execFileSync( process.env.CHROME_PATH, [ '--headless=new', '--no-sandbox', '--disable-gpu', '--hide-scrollbars', `--user-data-dir=${ dir }`, `--window-size=${ width },900`, '--virtual-time-budget=20000', '--dump-dom', `${ base }/?page_id=${ put.page }&digi_pw_medir=1` ], { encoding: 'utf8', timeout: 180000, maxBuffer: 5e7, stdio: [ 'ignore', 'pipe', 'ignore' ] } );
			fs.writeFileSync( `${ out }/menu-${ width }.html`, html );
			const got = html.match( /data-digi-pw="([^"]*)"/ );
			return got ? JSON.parse( got[ 1 ].replaceAll( '&quot;', '"' ).replaceAll( '&amp;', '&' ) ) : { sin_medida: html.length };
		} finally {
			fs.rmSync( dir, { recursive: true, force: true } );
		}
	};
	const call = ( input ) => api( '/call', { input, tree: put.post } );
	if ( ! put.post ) {
		expect( false, 'no se armó el encabezado: ' + JSON.stringify( put ).slice( 0, 300 ) );
	} else {
		const size = ( n ) => ( { size: n, unit: 'px' } );
		const before = measure( 1280 );
		const read = await call( { action: 'get', post_id: put.post, element_id: put.el, control: 'menu_nowrap' } );
		expect( /los 11 enlaces/.test( read.result?.menu || '' ), 'get en el encabezado dice cuánto ocupan los 11 enlaces: ' + ( read.result?.menu || JSON.stringify( read ).slice( 0, 300 ) ) );
		const done = await call( { action: 'configure', post_id: put.post, element_id: put.el, settings: { menu_nowrap: 'nowrap', menu_typography_font_size: size( 13 ), padding_horizontal_menu_item: size( 8 ), menu_space_between: size( 4 ), menu_typography_font_size_mobile: size( 16 ) } } );
		expect( done.result?.ok && done.result.se_ve_en_todo_el_sitio && ! /custom_css/.test( JSON.stringify( done.tree ) ), 'configure en la plantilla del encabezado, sin CSS a mano: ' + JSON.stringify( done.result || done ).slice( 0, 700 ) );
		// En una plantilla publicada el cambio queda en su borrador: los visitantes lo ven al publicarla.
		const publish = async () => {
			const got = await api( '/call', { ability: 'elementor/publish-document', input: { post_id: put.post }, confirm: 1 } );
			expect( ! got.error, 'publicar el encabezado' + ( got.error ? ': ' + JSON.stringify( got ).slice( 0, 300 ) : '' ) );
		};
		await publish();
		const after = measure( 1280 );
		const phone = measure( 500 );
		const undo = await call( { action: 'undo', change_id: done.result?.change_id } );
		await publish();
		const back = measure( 1280 );
		console.log( '  medidas:', JSON.stringify( { antes: before, despues: after, celular: phone, deshecho: back } ) );
		if ( before ) {
			expect( before.enlaces === 11 && before.filas > 1, `antes, los 11 enlaces ocupan ${ before.filas } filas` );
			expect( before.clase_menu === 0, 'el HTML del encabezado no tiene ninguna clase «menu»: una regla para .menu no haría nada' );
			expect( after.enlaces === 11 && after.filas === 1 && after.letra === '13px' && ! after.se_sale, 'después, una sola fila, con letra de 13 px y sin salirse' );
			expect( after.familia === before.familia, 'con la misma familia de letra que tenía' );
			expect( back.filas === before.filas && back.letra === before.letra, 'al deshacer, como estaba' );
		} else {
			console.log( '  sin Chrome (CHROME_PATH): no se midieron las filas' );
		}
		expect( undo.result?.ok, 'deshacer: ' + JSON.stringify( undo.result || undo ).slice( 0, 200 ) );
	}
	console.log( `menu: ${ bad.length ? bad.length + ' comprobaciones fallan' : 'todo bien' }` );
	failed += bad.length;
}
// El chat completo por sus rutas REST: el modelo propone, sale la tarjeta, la persona dice que sí y se deshace. Es el camino
// de la persona; el barrido va por el MCP y no lo cubre (así pasó inadvertido que WordPress rechazaba todo cambio sin casilla).
if ( modes.includes( 'chat' ) ) {
	const bad = [];
	const expect = ( ok, what, more ) => {
		console.log( `  ${ ok ? 'ok' : 'FALLA' }: ${ what }${ ok || more === undefined ? '' : ' · ' + JSON.stringify( more ).slice( 0, 700 ) }` );
		if ( ! ok ) {
			bad.push( what );
		}
	};
	const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );
	const PW = 'digitalisimo-ia-page-widgets';
	const ask = ( post, input, name = PW, more = {} ) => api( '/chat', { paso: 'mensaje', post, llamada: { name, input }, ...more } );
	const answer = ( post, asked, decision = 'approve', more = {} ) => api( '/chat', { paso: 'respuesta', post, conversacion: asked.conversacion, accion: asked.tarjeta?.id, decision, casilla: asked.tarjeta?.ack ? '1' : '', ...more } );
	const mcp = ( post, herramienta, entrada, more = {} ) => api( '/chat', { paso: 'mcp', post, herramienta, entrada, ...more } );
	const { post, arbol: start } = await api( '/chat', { paso: 'pagina' } );
	const flat = ( list ) => list.flatMap( ( el ) => [ el, ...flat( el.elements || [] ) ] );
	const find = ( tree, id ) => flat( tree ).find( ( el ) => el.id === id );
	const cases = {
		agregar: [ { action: 'add', post_id: post, widget_type: 'heading', settings: { title: 'Nuevo' }, place: { after: 'cha0001' } }, ( t ) => flat( t ).some( ( el ) => el.settings?.title === 'Nuevo' ) ],
		configurar: [ { action: 'configure', post_id: post, element_id: 'cha0001', settings: { title: 'Adiós' } }, ( t ) => find( t, 'cha0001' ).settings.title === 'Adiós' ],
		mover: [ { action: 'move', post_id: post, element_id: 'cha0001', place: { inside: 'chk0002', at: 'start' } }, ( t ) => find( t, 'chk0002' ).elements[ 0 ].id === 'cha0001' ],
		duplicar: [ { action: 'duplicate', post_id: post, element_id: 'cht0001' }, ( t ) => flat( t ).filter( ( el ) => el.widgetType === 'nested-tabs' ).length === 2 ],
		quitar: [ { action: 'remove', post_id: post, element_id: 'chb0001' }, ( t ) => ! find( t, 'chb0001' ) ],
		'quitar uno de una lista (casilla)': [ { action: 'configure', post_id: post, element_id: 'chl0001', settings: { icon_list: [ { _id: 'l2' } ] } }, ( t ) => find( t, 'chl0001' ).settings.icon_list.length === 1, true ],
		'agregar código (casilla)': [ { action: 'add', post_id: post, widget_type: 'html', settings: { html: '<script>x()</script>' } }, ( t ) => flat( t ).filter( ( el ) => el.widgetType === 'html' ).length === 2, true ],
	};
	for ( const [ what, [ input, done, ack ] ] of Object.entries( cases ) ) {
		const asked = await ask( post, input );
		expect( asked.tarjeta && !! asked.tarjeta.ack === !! ack && same( asked.arbol, start ), `${ what }: sale la tarjeta y todavía no se escribe nada`, asked.tarjeta || asked.resultado || asked );
		const yes = await answer( post, asked );
		expect( yes.resultado?.estado === 'ok' && done( yes.arbol ) && same( yes.publica, start ), `${ what }: con el sí se hace, sin publicar`, yes.resultado || yes );
		const back = await answer( post, await ask( post, { action: 'undo', change_id: yes.resultado?.datos?.change_id || '' } ) );
		expect( back.resultado?.estado === 'ok' && same( back.arbol, start ), `${ what }: deshacer por el chat deja la página idéntica`, back.resultado || back );
	}
	let asked = await ask( post, cases.configurar[ 0 ] );
	let no = await answer( post, asked, 'reject' );
	expect( same( no.arbol, start ), 'con un no, nada cambia', no.resultado );
	asked = await ask( post, cases.configurar[ 0 ] );
	const other = await mcp( post, 'digitalisimo-ia/page-widgets', { action: 'configure', post_id: post, element_id: 'chb0001', settings: { title: 'De otra conversación' } } );
	no = await answer( post, asked );
	expect( no.resultado?.estado !== 'ok' && find( no.arbol, 'cha0001' ).settings.title === 'Uno' && find( no.arbol, 'chb0001' ).settings.title === 'De otra conversación', 'si la página cambió entre la tarjeta y el sí, no se escribe y lo otro sigue', no.resultado );
	await mcp( post, 'digitalisimo-ia/page-widgets', { action: 'undo', change_id: other.ok?.change_id || '' } );
	asked = await ask( post, { action: 'move', post_id: post, element_id: 'cha0001', place: { after: 'chk0001' } } );
	expect( ! asked.tarjeta && /inside/.test( asked.resultado?.detalle || '' ) && same( asked.arbol, start ), 'junto al contenido de una pestaña: se rechaza antes de la tarjeta', asked.resultado );
	asked = await ask( post, { action: 'add', post_id: post, widget_type: 'text-editor', settings: { editor: 'Hola [digi_pw_rastro]' } } );
	expect( asked.tarjeta?.ack && asked.rastro === 0 && asked.editor === null && asked.php.length === 0, 'un código corto pide casilla, no corre antes del sí y el modo del editor queda como estaba', [ asked.tarjeta, asked.rastro, asked.editor, asked.php ] );
	asked = await ask( post, { action: 'configure', post_id: post, element_id: 'cha0001', settings: { __dynamic__: { title: { name: 'shortcode', settings: { shortcode: '[digi_pw_rastro]' } } } } } );
	expect( asked.tarjeta?.ack && asked.rastro === 0, 'y una etiqueta dinámica que lo lleva, igual', [ asked.tarjeta, asked.rastro ] );
	// Sin permiso de HTML libre, en una página con el código de otra persona: se hace, se publica y se deshace, y lo de al lado queda idéntico.
	const free0 = await api( '/chat', { paso: 'pagina' } );
	await sleep( 1500 );
	const hisIn = ( input ) => ( { ...input, post_id: free0.post } );
	const others = ( tree ) => flat( tree ).filter( ( el ) => el.elType === 'widget' && el.id !== 'cha0001' );
	asked = await ask( free0.post, hisIn( cases.configurar[ 0 ] ), PW, { como: 1 } );
	const his = await answer( free0.post, asked, 'approve', { como: 1 } );
	expect( his.resultado?.estado === 'ok' && find( his.arbol, 'cha0001' ).settings.title === 'Adiós' && same( others( his.arbol ), others( free0.arbol ) ), 'sin permiso de HTML libre se cambia un título y el código de otra pieza queda idéntico', his.resultado || asked );
	const hisBack = await answer( free0.post, await ask( free0.post, { action: 'undo', change_id: his.resultado?.datos?.change_id || '' }, PW, { como: 1 } ), 'approve', { como: 1 } );
	expect( hisBack.resultado?.estado === 'ok' && same( hisBack.arbol, free0.arbol ), 'y deshacer lo deja idéntico', hisBack.resultado || hisBack );
	await answer( free0.post, await ask( free0.post, hisIn( cases.configurar[ 0 ] ), PW, { como: 1 } ), 'approve', { como: 1 } );
	const hisLive = await mcp( free0.post, 'elementor/publish-document', { post_id: free0.post }, { como: 1 } );
	expect( ! hisLive.error && find( hisLive.publica, 'cha0001' ).settings.title === 'Adiós' && same( others( hisLive.publica ), others( free0.publica ) ), 'y publicarlo tampoco le quita nada a la página', hisLive.error || hisLive.ok );
	const hisNo = [];
	for ( const input of [ { action: 'add', post_id: free0.post, widget_type: 'html', settings: { html: '<script>x()</script>' } }, { action: 'duplicate', post_id: free0.post, element_id: 'chh0001' }, { action: 'configure', post_id: free0.post, element_id: 'chh0001', settings: { html: '<script>otro()</script>' } } ] ) {
		const got = await mcp( free0.post, 'digitalisimo-ia/page-widgets', input, { como: 1 } );
		hisNo.push( /HTML libre/.test( got.error || '' ) && same( got.arbol, hisLive.arbol ) );
	}
	expect( hisNo.every( Boolean ), 'poner, copiar o cambiar código sigue sin poder', hisNo );
	asked = await ask( post, cases.configurar[ 0 ] );
	let yes = await answer( post, asked, 'approve', { falla: 1 } );
	expect( yes.resultado?.estado === 'ok' && /sí quedó guardado/.test( yes.resultado.detalle ) && find( yes.arbol, 'cha0001' ).settings.title === 'Adiós', 'si otro complemento falla después de guardar, se dice que sí quedó', yes.resultado );
	const classic = { action: 'update', post_id: post, element_id: 'chb0001', changes: [ { key: 'title', value: 'Directo' } ] };
	const held = await mcp( post, 'digitalisimo-ia/classic-content', classic );
	expect( /sin publicar/.test( held.error || '' ) && same( held.publica, start ), 'con cambios sin publicar, classic-content no escribe en la página', held.error || held.ok );
	yes = await answer( post, await ask( post, { action: 'undo', change_id: yes.resultado?.datos?.change_id || '' } ) );
	expect( same( yes.arbol, start ), 'y se deshace', yes.resultado );
	// El contenido de la página dentro de ella misma sale vacío: se avisa antes; y de verdad no sale nada.
	const own = await api( '/chat', { paso: 'pagina' } );
	for ( const widget_type of [ 'digitalisimo-post-content', 'digitalisimo-woo-product-content' ] ) {
		asked = await ask( own.post, { action: 'add', post_id: own.post, widget_type, place: { after: 'cha0001' } } );
		expect( /sale vacío/.test( asked.tarjeta?.text || '' ), `${ widget_type } en una página corriente: la tarjeta avisa que saldrá vacío`, asked.tarjeta || asked.resultado );
	}
	// La dirección de un webhook nuevo, sin su clave: ni en la tarjeta ni en sus detalles.
	const formed = await mcp( own.post, 'digitalisimo-ia/page-widgets', { action: 'add', post_id: own.post, widget_type: 'form', settings: { form_name: 'C' }, place: { after: 'cha0001' } } );
	asked = await ask( own.post, { action: 'configure', post_id: own.post, element_id: formed.ok?.element_id || '', settings: { webhooks: 'https://hooks.test/T0/B0/secreto-xyz' } } );
	expect( /hooks\.test\/…/.test( JSON.stringify( asked.tarjeta || '' ) ) && ! /secreto-xyz/.test( JSON.stringify( asked.tarjeta || '' ) ), 'de un webhook nuevo la tarjeta dice a qué servidor va y no enseña su clave', asked.tarjeta || asked.resultado || formed );
	// La sección que se actualiza sola, con otro complemento que falla después de guardar: se dice que sí quedó, y se deshace.
	const lista = await api( '/chat', { paso: 'pagina' } );
	const self = await mcp( lista.post, 'digitalisimo-ia/dynamic-list', { action: 'add', post_id: lista.post, type: 'post', count: 1 }, { falla: 1 } );
	expect( self.ok?.ok && /sí quedó guardado/.test( self.ok.nota || '' ) && self.arbol.length === lista.arbol.length + 1, 'dynamic-list: si otro complemento falla después de guardar, se dice que sí quedó', self.error || self.ok );
	const selfBack = await mcp( lista.post, 'digitalisimo-ia/dynamic-list', { action: 'undo', change_id: self.ok?.change_id || '' }, { falla: 1 } );
	expect( selfBack.ok?.ok && same( selfBack.arbol, lista.arbol ), 'y se deshace', selfBack.error || selfBack.ok );
	const selfFree = await mcp( lista.post, 'digitalisimo-ia/dynamic-list', { action: 'add', post_id: lista.post, type: 'post', count: 1 }, { como: 1 } );
	expect( selfFree.ok?.ok && same( selfFree.arbol.filter( ( el ) => lista.arbol.some( ( x ) => x.id === el.id ) ), lista.arbol ), 'y sin HTML libre, lo demás de la página queda idéntico', selfFree.error || selfFree.ok );
	// Una página con un listado de entradas, sin HTML libre: se guarda entero (también lo que corre después de guardar) y sale con su CSS.
	const publicCss = async ( id ) => {
		const get = async ( path ) => ( await fetch( base + path, { headers: { Host: host } } ) ).text();
		const html = await get( `/?page_id=${ id }` );
		const href = ( html.match( new RegExp( `href=["']([^"']*/post-${ id }\\.css[^"']*)` ) ) || [] )[ 1 ];
		return ( href ? await get( new URL( href, 'http://x' ).pathname ) : '' ) + ( html.match( new RegExp( `<style id=["']elementor-post-${ id }["'][^>]*>([\\s\\S]*?)</style>` ) ) || [ '', '' ] )[ 1 ];
	};
	const skins = await api( '/chat', { paso: 'pieles', post } );
	expect( skins.mirados > 100 && Object.keys( skins.mal ).length === 0, `leer los controles de un widget no hace reventar lo que se guarda después (${ skins.mirados } widgets)`, skins.mal || skins );
	const failedAfter = ( got ) => /sí quedó guardado|falló|null given/.test( JSON.stringify( got.ok || got.error || '' ) + JSON.stringify( got.php ) );
	for ( const [ estado, tipo ] of [ [ 'publish', 'digitalisimo-posts' ], [ 'draft', 'digitalisimo-posts' ], [ 'publish', 'posts' ] ] ) {
		const list = await api( '/chat', { paso: 'entradas', estado, tipo, como: 1 } );
		const name = `página ${ estado === 'draft' ? 'en borrador' : 'publicada' } con ${ tipo }`;
		if ( estado === 'publish' ) {
			await publicCss( list.post );
		}
		const tint = await mcp( list.post, 'digitalisimo-ia/page-widgets', { action: 'configure', post_id: list.post, element_id: 'cha0001', settings: { title_color: '#1a2b3c' } }, { como: 1 } );
		expect( tint.ok?.ok && ! failedAfter( tint ), `${ name }: cambiar otra pieza se guarda sin que nada falle después`, [ tint.ok || tint.error || tint, tint.php ] );
		const more = await mcp( list.post, 'digitalisimo-ia/page-widgets', { action: 'add', post_id: list.post, widget_type: 'digitalisimo-posts', settings: { classic_posts_per_page: 3, _background_background: 'classic', _background_color: '#3c2b1a' }, place: { after: 'cha0001' } }, { como: 1 } );
		expect( more.ok?.ok && ! failedAfter( more ), `${ name }: agregar otro listado, igual`, [ more.ok || more.error || more, more.php ] );
		const out = await mcp( list.post, 'elementor/publish-document', { post_id: list.post }, { como: 1 } );
		const css = await publicCss( list.post );
		expect( ! out.error && /#1a2b3c/i.test( css ) && /#3c2b1a/i.test( css ) && css.includes( `.elementor-element-${ more.ok?.element_id }` ), `${ name }: publicada, el CSS que recibe el visitante trae las dos reglas nuevas`, [ out.error, css.length, more.ok?.element_id ] );
	}
	// Dos personas: la editora deja algo sin publicar en una página sin código; quien administra la cambia después; ella publica.
	const two = await api( '/chat', { paso: 'pagina' } );
	await mcp( two.post, 'digitalisimo-ia/page-widgets', { action: 'remove', post_id: two.post, element_id: 'chh0001' } );
	await mcp( two.post, 'elementor/publish-document', { post_id: two.post } );
	await sleep( 1500 );
	const hers = await mcp( two.post, 'digitalisimo-ia/page-widgets', { action: 'configure', post_id: two.post, element_id: 'cha0001', settings: { title: 'De la editora' } }, { como: 1 } );
	const seen = await mcp( two.post, 'digitalisimo-ia/page-widgets', { action: 'configure', post_id: two.post, element_id: 'chb0001', settings: { title: 'De quien administra' } } );
	expect( hers.ok?.ok && /Sin HTML tiene cambios sin publicar/.test( JSON.stringify( seen.ok ) ), 'a la segunda persona se le dice que la otra tiene cambios sin publicar', [ hers.error, seen.ok || seen.error ] );
	await sleep( 1500 );
	await mcp( two.post, 'elementor/publish-document', { post_id: two.post } );
	const late = await mcp( two.post, 'elementor/publish-document', { post_id: two.post }, { como: 1 } );
	expect( find( late.publica, 'chb0001' ).settings.title === 'De quien administra' && late.ok?.old_changes, 'publicar un autoguardado más viejo que la página no borra lo de ahora, y se dice', late.ok || late.error );
	// Sólo para quien inició sesión: quitar la pieza y deshacer no puede dejarla a la vista de todos.
	const club = await api( '/chat', { paso: 'pagina' } );
	const rule = { digitalisimo_visibility_enable: true, digitalisimo_visibility_to: 'show', digitalisimo_visibility_relation: 'all', digitalisimo_visibility_rules: [ { _id: 'r1', rule_key: 'authentication', rule_operator: 'is', rule_authentication_value: 'authenticated' } ] };
	const put = await mcp( club.post, 'digitalisimo-ia/page-widgets', { action: 'configure', post_id: club.post, element_id: 'cha0001', settings: rule } );
	const was = await api( '/chat', { paso: 'socios', post: club.post } );
	const gone = await answer( club.post, await ask( club.post, { action: 'remove', post_id: club.post, element_id: 'cha0001' } ) );
	const again = await answer( club.post, await ask( club.post, { action: 'undo', change_id: gone.resultado?.datos?.change_id || '' } ) );
	const now = await api( '/chat', { paso: 'socios', post: club.post } );
	expect( put.ok?.ok && ! /contraseñas|se mandan datos/.test( JSON.stringify( put.ok ) ) && ! was.visitante && was.socio && ! now.visitante && now.socio && same( again.arbol, was.arbol ), 'una pieza sólo para socios sigue siéndolo tras quitarla y deshacer', [ put.error || put.ok, was.visitante, was.socio, now.visitante, now.socio ] );
	// Confirmado, y después cambia la contraseña o el título: publicar publica lo confirmado.
	const flow = await api( '/chat', { paso: 'pagina' } );
	await sleep( 1500 );
	await answer( flow.post, await ask( flow.post, { action: 'configure', post_id: flow.post, element_id: 'cha0001', settings: { title: 'CONFIRMADO' } } ) );
	await sleep( 1500 );
	const pass = await mcp( flow.post, 'digitalisimo-ia/post-manage', { action: 'password', post: String( flow.post ), post_id: flow.post, password: 'abc' } );
	const named = await api( '/chat', { paso: 'editar', post: flow.post, titulo: 'Otro título' } );
	// El constructor ya no lo ve (la página quedó más nueva): esta herramienta sí, se dice, y nadie escribe encima.
	const look = await mcp( flow.post, 'digitalisimo-ia/page-widgets', { action: 'get', post_id: flow.post, element_id: 'cha0001', control: 'title' } );
	expect( ! pass.error && ! named.error && /CONFIRMADO/.test( JSON.stringify( look.ok ) ), 'tras cambiar la contraseña y el título, lo confirmado sigue pendiente y la herramienta lo ve', [ pass.error, look ] );
	const shape = await mcp( flow.post, 'elementor/get-page-structure', { post_id: flow.post } );
	const over = await mcp( flow.post, 'elementor/manage-elements', { post_id: flow.post, operations: [ { action: 'delete', element_id: 'chb0001' } ] } );
	expect( /siguen sin publicar/.test( shape.ok?.pending_note || '' ) && /siguen sin publicar/.test( over.error || '' ), 'y las herramientas del constructor lo dicen y no escriben encima', [ shape.error || shape.ok?.pending_note, over ] );
	const plus = await mcp( flow.post, 'digitalisimo-ia/page-widgets', { action: 'configure', post_id: flow.post, element_id: 'chb0001', settings: { title: 'Y ESTO' } } );
	expect( plus.ok?.ok && find( plus.arbol, 'cha0001' ).settings.title === 'CONFIRMADO' && find( plus.arbol, 'chb0001' ).settings.title === 'Y ESTO', 'otro cambio se suma a lo confirmado', plus.error || plus.ok );
	let out1 = await mcp( flow.post, 'elementor/publish-document', { post_id: flow.post } );
	expect( find( out1.publica, 'cha0001' ).settings.title === 'CONFIRMADO' && find( out1.publica, 'chb0001' ).settings.title === 'Y ESTO' && ! out1.ok?.old_changes, 'y publicar lo publica', out1.ok || out1.error );
	// Lo que dejó otra herramienta, sin huella: como la versión publicada.
	const plain = await api( '/chat', { paso: 'pagina' } );
	await sleep( 1500 );
	await api( '/chat', { paso: 'editar', post: plain.post } );
	await sleep( 1500 );
	await api( '/chat', { paso: 'editar', post: plain.post, titulo: 'Renombrada' } );
	out1 = await mcp( plain.post, 'elementor/publish-document', { post_id: plain.post } );
	expect( find( out1.publica, 'chb0001' ).settings.title === 'Del constructor', 'lo pendiente de otra herramienta se publica como siempre', out1.ok || out1.error );
	// Deshecho lo pendiente, classic-content ya no se niega; y un código corto pide segundo paso ahí también.
	const free = await mcp( plain.post, 'digitalisimo-ia/page-widgets', { action: 'configure', post_id: plain.post, element_id: 'cha0001', settings: { title: 'x' } } );
	await mcp( plain.post, 'digitalisimo-ia/page-widgets', { action: 'undo', change_id: free.ok?.change_id || '' } );
	const direct = ( value ) => mcp( plain.post, 'digitalisimo-ia/classic-content', { action: 'update', post_id: plain.post, element_id: 'chb0001', changes: [ { key: 'title', value } ] } );
	const okay = await direct( 'Vacuna [COVID-19]' );
	expect( okay.ok?.ok, 'deshecho lo pendiente, classic-content escribe, y unos corchetes no son un código corto', okay.error || okay.ok );
	const code = await direct( 'Hola [digi_pw_rastro]' );
	expect( code.ok?.needs_confirmation && code.rastro === 0, 'y un código corto pide segundo paso', code.error || code.ok );
	// B publica por el editor, con autoguardado propio, y A abre la página después: el rediseño de B nunca se pierde.
	for ( const modo of [ 'mismo', 'cruce' ] ) {
		const runs = [];
		for ( let i = 0; i < 10; i++ ) {
			runs.push( await api( '/chat', { paso: 'cruce', modo } ) );
		}
		const lost = runs.filter( ( x ) => ! x.puso || ! /DISEÑO DE B/.test( x.final || '' ) );
		console.log( `  ${ modo === 'mismo' ? 'mismo segundo' : 'cruce de segundo' }: ${ runs.length - lost.length } de ${ runs.length } conservan lo de B` );
		expect( ! lost.length, `dos personas a la vez (${ modo }): lo que publicó la otra no se pierde`, lost[ 0 ] );
	}
	// Alguien sin HTML libre cambia un título: lo de al lado queda byte por byte, también al publicarlo.
	const next = {
		'un título con «<» y «&»': [ 'heading', { title: 'Precio < 100 & más' } ],
		'un texto con enlace': [ 'text-editor', { editor: '<p>Mira <a target="_blank" href="https://a.test/?a=1&b=2">aquí</a> & más</p>' } ],
		'un webhook con «&»': [ 'form', { form_name: 'C', webhooks: 'https://h.example.com/?a=1&b=2' } ],
		'una redirección con «&»': [ 'form', { form_name: 'C', redirect_to: 'https://a.test/?x=1&y=2' } ],
		'un asunto y un remitente con «&»': [ 'form', { form_name: 'C', email_subject: 'Ventas & Servicio', email_from_name: 'A & B' } ],
		'un campo oculto con «&»': [ 'form', { form_name: 'C', form_fields: [ { _id: 'h1', custom_id: 'origen', field_type: 'hidden', field_value: 'a&b' } ] } ],
		'un mapa con «&»': [ 'google_maps', { address: 'Juárez & Hidalgo' } ],
		'un video con «&t=»': [ 'video', { youtube_url: 'https://www.youtube.com/watch?v=abc&t=3' } ],
		'un código corto dentro de un texto': [ 'text-editor', { editor: '<p>[digi_pw_rastro a="b&c"]</p>' } ],
		'el mapa y el programa de otra persona': [ 'html', { html: '<script>mapa( 1 && 2 );</script><iframe src="https://m.test/?a=1&b=2"></iframe>' } ],
	};
	for ( const [ what, [ tipo, ajustes ] ] of Object.entries( next ) ) {
		const got = await api( '/chat', { paso: 'vecina', como: 1, tipo, ajustes } );
		expect( got.hecho && got.identica && got.publicada, `sin HTML libre, junto a ${ what }: se hace y se publica, y eso queda idéntico`, got );
	}
	const drawn = { casos: 0, claves: {}, distintos: [], no_salen: 0 };
	for ( let desde = 0, part = { vistos: 1 }; part.vistos; desde += 40 ) {
		part = await api( `/pinta?desde=${ desde }&cuantos=40` );
		drawn.casos += part.casos || 0;
		drawn.distintos.push( ...( part.distintos || [ `la petición desde ${ desde } no llegó` ] ) );
		drawn.no_salen += Object.values( part.no_salen || {} ).flat().length;
		for ( const [ k, n ] of Object.entries( part.claves || {} ) ) {
			drawn.claves[ k ] = ( drawn.claves[ k ] || 0 ) + n;
		}
	}
	console.log( `  textos que pintan HTML (${ drawn.casos } casos, ${ drawn.no_salen } no salen solos): ${ Object.entries( drawn.claves || {} ).map( ( [ k, n ] ) => `${ k }×${ n }` ).join( ', ' ) }` );
	expect( drawn.casos > 300 && ! drawn.distintos.length, 'cada texto que se da por «se ve igual» se pinta igual con y sin entidades, en todos los widgets', drawn.distintos || drawn );
	const keys = await api( '/claves' );
	console.log( `  claves (${ keys.widgets } widgets): ${ Object.entries( keys.claves || {} ).map( ( [ k, n ] ) => `${ k }×${ n }` ).join( ', ' ) }` );
	expect( keys.widgets > 500 && keys.opciones_tapadas.length === 0 && ! Object.keys( keys.claves ).some( ( k ) => ! /\((text|textarea|password|hidden|url)\)$/.test( k ) || /label|placeholder|css|rule|condition|source/.test( k ) ), 'sólo cuentan como clave campos de texto de servicios; ninguna opción ni valor de fábrica', keys );
	console.log( `chat: ${ bad.length ? bad.length + ' comprobaciones fallan' : 'todo bien' }` );
	failed += bad.length;
}
if ( modes.includes( 'barrido' ) ) {
	const kind = process.env.ESTRUCTURA || 'container';
	const only = process.env.ONLY ? new RegExp( process.env.ONLY ) : null;
	const size = Number( process.env.LOTE || 10 );
	// El universo: todo widget registrado que no es atómico (los atómicos van por las herramientas del constructor).
	// Sin sus controles la lista entera cabe en una petición (cada arranque de WordPress aquí cuesta segundos).
	let listed = await api( '/widgets?desde=0&cuantos=5000&ligero=1' );
	for ( let tries = 0; ! listed.widgets && 'sin_respuesta' === listed.code && tries < 5; tries++ ) {
		await sleep( 30000 );
		listed = await api( '/widgets?desde=0&cuantos=5000&ligero=1' );
	}
	if ( ! listed.widgets ) {
		console.log( 'barrido: la sonda no dio la lista de widgets', JSON.stringify( listed ).slice( 0, 300 ) );
		process.exit( 1 );
	}
	const all = listed.widgets;
	// Lo que el constructor registra entre los widgets sin ser una pieza (la herramienta lo rechaza: Page_Widgets::PSEUDO).
	const pseudo = [ 'common', 'common-base', 'common-optimized', 'inner-section' ];
	const atomic = all.filter( ( x ) => x.atomic ).length;
	// PARTE=2/4: la segunda de cuatro partes, para correrlas a la vez en sitios distintos (MODE=unir junta sus resultados).
	const [ part, parts ] = ( process.env.PARTE || '1/1' ).split( '/' ).map( Number );
	const suffix = parts > 1 ? `${ kind }.${ part }de${ parts }` : kind;
	const names = all.filter( ( x ) => ! x.atomic && ! pseudo.includes( x.name ) && ( ! only || only.test( x.name ) ) ).map( ( x ) => x.name ).filter( ( x, i ) => i % parts === part - 1 );
	const page = async ( path, who ) => {
		let last = { status: 0, html: '' };
		for ( let tries = 0; tries < 4; tries++ ) {
			try {
				const res = await fetch( `${ base }${ path }${ path.includes( '?' ) ? '&' : '?' }digi_pw=${ encodeURIComponent( who ) }`, { headers: { Host: host }, signal: AbortSignal.timeout( 180000 ) } );
				return { status: res.status, html: await res.text() };
			} catch ( e ) {
				last = { status: 0, html: '', error: String( e ) };
				await sleep( 20000 );
			}
		}
		return last;
	};
	// Lo ya barrido se guarda tras cada lote: si la corrida se corta, la siguiente sigue donde iba (REANUDAR=0: de cero).
	const errors = `${ out }/probe/front-errors.log`;
	const partial = `${ out }/barrido-${ suffix }.parcial.json`;
	const rows = [];
	if ( ! only && process.env.REANUDAR !== '0' && fs.existsSync( partial ) ) {
		rows.push( ...JSON.parse( fs.readFileSync( partial, 'utf8' ) ).filter( ( row ) => names.includes( row.name ) ) );
		console.log( `barrido: sigue una corrida anterior con ${ rows.length } widgets ya barridos` );
	} else {
		fs.rmSync( errors, { force: true } );
	}
	await page( '/', '__base__' );
	const started = Date.now();
	const sweep = async ( list ) => {
		let res = await api( '/sweep', { widgets: list, estructura: kind } );
		// Sin respuesta no es una falla del widget: se espera y se repite el mismo lote (cada intento usa páginas nuevas).
		for ( let tries = 0; ! res.rows && 'sin_respuesta' === res.code && tries < 5; tries++ ) {
			console.log( `barrido: sin respuesta (${ res.text }); se repite el lote en 30 s` );
			await sleep( 30000 );
			res = await api( '/sweep', { widgets: list, estructura: kind } );
		}
		if ( res.rows ) {
			return res.rows;
		}
		if ( list.length === 1 ) {
			return [ { name: list[ 0 ], fail: 'tumba la petición: ' + String( res.text || res.message || JSON.stringify( res ) ).replace( /\s+/g, ' ' ).slice( 0, 300 ) } ];
		}
		let got = [];
		for ( const one of list ) {
			got = got.concat( ( await sweep( [ one ] ) ).map( ( row ) => ( { ...row, sola: true } ) ) );
		}
		return got;
	};
	// Lo que pinta la pieza dentro de un HTML: desde su envoltura hasta la siguiente pieza de la página (o el final).
	const look = ( row, html ) => {
		const at = html.indexOf( `data-id="${ row.el }"` );
		row.in_html = at >= 0;
		if ( at >= 0 ) {
			const open = html.indexOf( '>', at ) + 1;
			const next = html.slice( open ).search( /<(footer|\/main)\b|data-id="pw[a-z]\d{4}"|<!--digi-pw:/ );
			const inner = html.slice( open, next >= 0 ? open + next : open + 20000 ).replace( /<(script|style)\b[\s\S]*?<\/\1>/gi, '' );
			row.empty = ! inner.replace( /<[^>]+>/g, '' ).trim() && ! /<(img|svg|iframe|video|audio|form|input|canvas|button|select|textarea|picture|hr)\b/i.test( inner );
		}
		const boom = html.match( /<!--digi-pw-error:([^>]*)-->/ );
		if ( boom ) {
			row.fail = 'al pintarse revienta: ' + boom[ 1 ];
		} else if ( at < 0 ) {
			// El constructor no pinta ni la caja de una pieza que no saca nada. ¿La herramienta lo había avisado?
			const told = ( row.avisos || [] ).concat( row.necesita || [] ).some( ( a ) => /sale vacío|Sin eso sale vacío|puede salir vacío|No lo probé antes/.test( a ) );
			row.fail = `no pinta nada en la página pública (${ told ? 'la herramienta lo avisó' : 'SIN aviso de la herramienta' }; recién puesta: ${ row.de_fabrica || '?' })`;
		} else if ( /<b>(Fatal error|Warning|Notice|Deprecated)<\/b>:/.test( html ) ) {
			row.fail = 'la página pública muestra un error de PHP';
		}
	};
	const single = async ( row ) => {
		const got = await page( `/?page_id=${ row.post }`, row.name );
		row.http = got.status;
		if ( got.status !== 200 ) {
			row.fail = `la página pública responde ${ got.status }${ got.error ? ' (' + got.error + ')' : '' }`;
		} else {
			look( row, got.html );
		}
	};
	let singles = 0;
	const todo = names.filter( ( name ) => ! rows.some( ( row ) => row.name === name ) );
	for ( let i = 0; i < todo.length; i += size ) {
		const batch = await sweep( todo.slice( i, i + size ) );
		const live = batch.filter( ( row ) => ! row.fail && row.post );
		if ( live.length ) {
			// Todas las del lote en una petición del frente; si esa petición no llega entera, una por una.
			const got = await page( `/?digi_pw_pages=${ live.map( ( row ) => row.post ).join( ',' ) }&t=${ token }`, '__lote__' );
			if ( got.status === 200 && got.html.includes( '<!--digi-pw:end-->' ) ) {
				for ( const row of live ) {
					const from = got.html.indexOf( `<!--digi-pw:${ row.post }-->` );
					const to = got.html.indexOf( '<!--digi-pw:', from + 10 );
					row.http = 200;
					look( row, from >= 0 ? got.html.slice( from, to ) : '' );
				}
				// Y una del lote por su dirección pública de verdad, con el tema del sitio.
				const sample = live.find( ( row ) => ! row.fail );
				if ( sample ) {
					await single( sample );
					sample.single = true;
					singles++;
				}
			} else {
				for ( const row of live ) {
					await single( row );
					row.single = true;
					singles++;
				}
			}
		}
		rows.push( ...batch );
		if ( ! only ) {
			fs.writeFileSync( partial, JSON.stringify( rows ) );
		}
		console.log( `barrido: ${ rows.length }/${ names.length } (${ rows.filter( ( x ) => x.fail ).length } con falla) ${ Math.round( ( Date.now() - started ) / 1000 ) } s` );
	}
	// Lo que la herramienta se niega a poner diciendo qué falta (otro complemento, una plantilla…) no es un widget que
	// falle ni uno que pase: va aparte.
	for ( const row of rows ) {
		const no = String( row.fail || '' ).match( /^(?:crear|esquema): (needs|not_widget): (.*)$/s );
		if ( no ) {
			row.niega = no[ 2 ];
			row.fail = '';
		}
	}
	// Segunda vuelta, para los que en una página corriente no pintan nada (o sólo su caja): con el contenido que una
	// persona les pondría y, si hace falta, pintados donde van (ficha de producto, tienda, entrada, blog). Se dice aparte.
	const places = { '': 'página corriente', producto: 'ficha de producto', variantes: 'ficha de un producto con variantes', tienda: 'archivo de la tienda', categoria: 'categoría de la tienda, filtrada', marca: 'página de una marca', pedido: 'pedido recibido', entrada: 'entrada', blog: 'archivo del blog' };
	const blank = rows.filter( ( row ) => ! row.niega && ( /^no pinta nada/.test( row.fail || '' ) || ( ! row.fail && row.empty ) ) );
	// Todos los lugares en una sola petición (aquí cada arranque de WordPress cuesta segundos); si se cae, una por una.
	const drawn = async ( list ) => {
		const groups = [ list.filter( ( row ) => row.p2 && ! row.lugar ) ];
		while ( groups.length ) {
			const left = groups.shift();
			if ( ! left.length ) {
				continue;
			}
			const got = await page( `/?digi_pw_pages=${ left.map( ( row ) => row.p2.post ).join( ',' ) }&ctx=${ Object.keys( places ).join( ',' ) }&t=${ token }`, '__lugar__' );
			if ( got.status !== 200 || ! got.html.includes( '<!--digi-pw:end-->' ) ) {
				if ( left.length > 1 ) {
					groups.push( ...left.map( ( row ) => [ row ] ) );
				} else {
					left[ 0 ].lugar_error = `la petición no llegó entera (${ got.status })`;
				}
				continue;
			}
			for ( const row of left ) {
				for ( const ctx of Object.keys( places ) ) {
					const from = got.html.indexOf( `<!--digi-pw:${ row.p2.post }:${ ctx }-->` );
					const probe = { el: row.p2.el };
					look( probe, from >= 0 ? got.html.slice( from, got.html.indexOf( '<!--digi-pw:', from + 10 ) ) : '' );
					if ( ! probe.fail && ! probe.empty ) {
						row.lugar = places[ ctx ];
						break;
					} else if ( ! probe.fail ) {
						row.caja = row.caja || places[ ctx ];
					} else if ( ! /^no pinta nada/.test( probe.fail ) ) {
						row.lugar_error = `${ places[ ctx ] }: ${ probe.fail }`;
					}
				}
			}
		}
	};
	for ( const fabrica of [ 0, 1 ] ) {
		const list = blank.filter( ( row ) => ! row.lugar );
		for ( let i = 0; i < list.length; i += 10 ) {
			const part = list.slice( i, i + 10 );
			const ask = async ( which ) => {
				const res = await api( '/lugar', { widgets: which.map( ( row ) => row.name ), fabrica } );
				for ( const got of res.rows || [] ) {
					const row = which.find( ( x ) => x.name === got.name );
					row.p2 = got.post ? got : null;
					row.p2_error = got.error;
					row.dice = ( got.avisos || [] ).filter( ( a ) => /sale vacío|puede salir vacío/i.test( a ) );
					if ( ! fabrica ) {
						row.puse = got.puse;
					}
				}
				if ( ! res.rows && which.length > 1 ) {
					for ( const row of which ) {
						await ask( [ row ] );
					}
				}
			};
			await ask( part );
			await drawn( part );
			console.log( `segunda vuelta${ fabrica ? ' (de fábrica)' : ' (con contenido)' }: ${ Math.min( i + 10, list.length ) }/${ list.length }; se ven ${ blank.filter( ( row ) => row.lugar ).length }` );
		}
	}
	for ( const row of blank ) {
		if ( row.lugar ) {
			row.primera = row.fail || 'sólo su caja, sin nada visible';
			row.fail = '';
			row.empty = false;
		} else if ( row.caja && row.fail ) {
			// Con su contenido sí sale, pero sólo su caja: lo de dentro lo pone JavaScript (un vídeo) o falta un servicio.
			row.primera = row.fail;
			row.fail = '';
			row.empty = true;
		}
		delete row.p2;
	}
	// Los errores de PHP de cada página pública, sin los que ya salen en una página cualquiera del sitio.
	const front = {};
	const basic = new Set();
	for ( const line of fs.existsSync( errors ) ? fs.readFileSync( errors, 'utf8' ).split( '\n' ) : [] ) {
		const [ who, text ] = line.split( '\t' );
		if ( who === '__base__' || who === '__lote__' || who === '__lugar__' ) {
			basic.add( text );
		} else if ( who && text ) {
			( front[ who ] = front[ who ] || new Set() ).add( text );
		}
	}
	// Los de las llamadas a la herramienta: lo que sale en más de la mitad de los widgets es del entorno, no del widget.
	const count = {};
	for ( const row of rows ) {
		for ( const e of row.php || [] ) {
			count[ e ] = ( count[ e ] || 0 ) + 1;
		}
	}
	const noise = new Set( Object.keys( count ).filter( ( e ) => count[ e ] > rows.length / 2 ) );
	// Lo mismo en el frente: lo que sale en más de la mitad de las páginas no es de esa pieza.
	const heard = {};
	for ( const set of Object.values( front ) ) {
		for ( const e of set ) {
			heard[ e ] = ( heard[ e ] || 0 ) + 1;
		}
	}
	const loud = new Set( Object.keys( heard ).filter( ( e ) => heard[ e ] > Math.max( 3, Object.keys( front ).length / 2 ) ) );
	const serious = ( e ) => ! /^Deprecated:/.test( e );
	for ( const row of rows ) {
		row.php = ( row.php || [] ).filter( ( e ) => ! noise.has( e ) );
		row.front = [ ...( front[ row.name ] || [] ), ...( front[ 'page:' + row.post ] || [] ) ].filter( ( e ) => ! basic.has( e ) && ! loud.has( e ) );
		// Varios widgets pesados en una misma petición agotan la memoria del arnés; repetido solo, cuenta lo que hizo solo.
		const tight = ( e ) => row.sola && /Allowed memory size/.test( e );
		row.memoria_en_lote = [ ...row.php, ...row.front ].some( tight );
		const bad = [ ...row.php, ...row.front ].filter( ( e ) => ! tight( e ) );
		row.deprecated = bad.filter( ( e ) => ! serious( e ) ).length;
		if ( ! row.fail && ! row.niega && bad.some( serious ) ) {
			row.fail = 'aviso de PHP: ' + bad.filter( serious )[ 0 ].slice( 0, 220 );
		}
	}
	report( rows, { registrados: all.length, atomicos: atomic, segundos: Math.round( ( Date.now() - started ) / 1000 ), ruido: [ ...new Set( [ ...noise, ...loud, ...basic ] ) ] }, kind, suffix );
	fs.rmSync( partial, { force: true } );
	// El número es el que se reporta: el arnés no falla por él, sólo si no pudo barrer.
	failed += rows.length ? 0 : 1;
}
process.exit( failed ? 1 : 0 );
