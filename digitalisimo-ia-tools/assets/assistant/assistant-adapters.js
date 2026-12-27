/**
 * Adaptadores del Asistente IA (docs/ASSISTANT.md): lo único que sabe a dónde se habla. La pantalla
 * (assistant.js) sólo usa este contrato, así que puede pasar a @digitalisimo/core-sdk —o la pantalla a la versión
 * React de @digitalisimo/ui— sin reescribir la otra mitad.
 *
 *   window.digitalisimoAssistantAdapters.create( config ) → {
 *     history: { list(), get( id ), remove( id ), clear() },
 *     model:   { providers(), send( payload, onEvent ), confirm( payload, onEvent ), resume( payload, onEvent ),
 *                check( payload, onEvent ) },   (check es opcional: qué pasó con una petición que se cortó)
 *     tools:   { list(), log() },
 *     media:   { upload( file ) },   (opcional: sin él, la pantalla no ofrece subir archivos)
 *   }
 *
 * Una petición que se corta (el servidor murió a la mitad, un 5xx, sin red o demasiado tiempo en silencio) rechaza su
 * promesa con un error con `cut: true`, en cuanto se sabe: la pantalla lo dice y pregunta con `check` si el cambio quedó.
 *
 * Todo devuelve promesas. `send`, `confirm` y `resume` entregan eventos ({ type: conversation | status | message |
 * tool | confirm | running | check | continue | done }) a medida que llegan (`continue`: el turno sigue; la pantalla llama a `resume`): el servidor los manda en flujo (NDJSON) y, si algo en medio guarda la
 * respuesta entera, llegan juntos. Esta implementación habla con la REST de IA Tools (digitalisimo-ai/v1/assistant)
 * con la sesión de WordPress: nonce wp_rest y el nonce propio del Asistente. Otra implementación se registra
 * definiendo window.digitalisimoAssistantAdapters antes que este archivo (filtro PHP
 * digitalisimo_ai_assistant_adapters_handle).
 */
( function ( window ) {
	'use strict';
	if ( window.digitalisimoAssistantAdapters && 'function' === typeof window.digitalisimoAssistantAdapters.create ) {
		return;
	}

	function createWpAdapters( config ) {
		var base = String( config.rest || '' );
		var headers = { 'X-WP-Nonce': String( config.restNonce || '' ), 'X-Digitalisimo-Assistant': String( config.nonce || '' ) };

		function url( path ) {
			return base + path;
		}

		function failure( response, data ) {
			var message = data && 'string' === typeof data.message ? data.message : 'Error ' + response.status;
			var error = new Error( message );
			error.status = response.status;
			// Un 5xx no dice si lo que se estaba haciendo quedó: es un corte, no una negativa.
			error.cut = response.status >= 500;
			return error;
		}

		function cutError() {
			var error = new Error( 'Se cortó la conexión con tu sitio.' );
			error.status = 0;
			error.cut = true;
			return error;
		}

		function parse( response ) {
			return response.json().catch( function () {
				return null;
			} ).then( function ( data ) {
				if ( ! response.ok ) {
					throw failure( response, data );
				}
				return data;
			} );
		}

		function request( path, method, body ) {
			var options = { method: method || 'GET', credentials: 'same-origin', headers: Object.assign( { Accept: 'application/json' }, headers ) };
			if ( undefined !== body ) {
				options.headers[ 'Content-Type' ] = 'application/json';
				options.body = JSON.stringify( body );
			}
			return window.fetch( url( path ), options ).then( parse );
		}

		/** Un archivo a la biblioteca (multipart; el navegador pone el Content-Type con su separador). */
		function upload( file ) {
			var form = new window.FormData();
			form.append( 'file', file, file.name );
			return window.fetch( url( 'upload' ), { method: 'POST', credentials: 'same-origin', headers: Object.assign( { Accept: 'application/json' }, headers ), body: form } ).then( parse );
		}

		function emitAll( data, onEvent ) {
			( data && Array.isArray( data.events ) ? data.events : [] ).forEach( function ( event ) {
				onEvent( event );
			} );
		}

		// Cuánto silencio se aguanta: mientras el modelo piensa, minutos; con un cambio ya empezado, mucho menos.
		var QUIET = Number( config.quiet ) || 480000;
		var QUIET_RUNNING = Number( config.quietRunning ) || 75000;

		function stream( path, payload, listener ) {
			var finished = false;
			var timer = null;
			var abort = 'function' === typeof window.AbortController ? new window.AbortController() : null;
			var giveUp = null;
			var expired = new Promise( function ( resolve, reject ) {
				giveUp = reject;
			} );
			function arm( ms ) {
				if ( 'function' !== typeof window.setTimeout ) {
					return;
				}
				window.clearTimeout( timer );
				timer = window.setTimeout( function () {
					giveUp( cutError() );
					if ( abort ) {
						abort.abort();
					}
				}, ms );
			}
			function onEvent( event ) {
				if ( event && 'done' === event.type ) {
					finished = true;
				}
				arm( event && 'running' === event.type ? QUIET_RUNNING : QUIET );
				listener( event );
			}
			var options = {
				method: 'POST',
				credentials: 'same-origin',
				headers: Object.assign( { 'Content-Type': 'application/json', Accept: 'application/x-ndjson, application/json' }, headers ),
				body: JSON.stringify( Object.assign( {}, payload, { stream: true } ) ),
			};
			if ( abort ) {
				options.signal = abort.signal;
			}
			arm( QUIET );
			var work = window.fetch( url( path ), options ).then( function ( response ) {
				var type = response.headers.get( 'Content-Type' ) || '';
				if ( ! response.ok || -1 === type.indexOf( 'ndjson' ) || ! response.body || ! response.body.getReader ) {
					return response.text().then( function ( text ) {
						var data = null;
						try {
							data = JSON.parse( text );
						} catch ( e ) {
							data = null;
						}
						if ( ! response.ok ) {
							throw failure( response, data );
						}
						if ( data && ( Array.isArray( data.events ) || ! data.type ) ) {
							emitAll( data, onEvent );
						} else {
							lines( text, onEvent );
						}
					} );
				}
				var reader = response.body.getReader();
				var decoder = new window.TextDecoder();
				var buffer = '';
				function pump() {
					return reader.read().then( function ( chunk ) {
						if ( chunk.done ) {
							lines( buffer, onEvent );
							return;
						}
						buffer += decoder.decode( chunk.value, { stream: true } );
						var cut = buffer.lastIndexOf( '\n' );
						if ( cut >= 0 ) {
							lines( buffer.slice( 0, cut ), onEvent );
							buffer = buffer.slice( cut + 1 );
						}
						return pump();
					} );
				}
				return pump();
			} ).then( function () {
				// El servidor siempre termina con «done»: sin él, el proceso murió a la mitad aunque la respuesta diga 200.
				if ( ! finished ) {
					throw cutError();
				}
			}, function ( error ) {
				if ( error && undefined !== error.status ) {
					throw error;
				}
				// fetch o la lectura fallaron: sin red o la conexión se cerró. Si ya había terminado, no importa.
				if ( ! finished ) {
					throw cutError();
				}
			} );
			var stop = function () {
				if ( 'function' === typeof window.clearTimeout ) {
					window.clearTimeout( timer );
				}
			};
			return Promise.race( [ work, expired ] ).then( stop, function ( error ) {
				stop();
				throw error;
			} );
		}

		function lines( text, onEvent ) {
			String( text ).split( '\n' ).forEach( function ( line ) {
				if ( ! line.trim() ) {
					return;
				}
				try {
					onEvent( JSON.parse( line ) );
				} catch ( e ) {
					// Una línea que no es JSON (un aviso de PHP impreso antes) no rompe el resto.
				}
			} );
		}

		return {
			history: {
				list: function () {
					return request( 'conversations' ).then( function ( data ) {
						return data && Array.isArray( data.conversations ) ? data.conversations : [];
					} );
				},
				get: function ( id ) {
					return request( 'conversations/' + encodeURIComponent( id ) );
				},
				remove: function ( id ) {
					return request( 'conversations/' + encodeURIComponent( id ) + '/delete', 'POST', {} );
				},
				clear: function () {
					return request( 'conversations/delete-all', 'POST', {} );
				},
			},
			model: {
				providers: function () {
					return Promise.resolve( Array.isArray( config.providers ) ? config.providers : [] );
				},
				send: function ( payload, onEvent ) {
					return stream( 'message', payload, onEvent );
				},
				confirm: function ( payload, onEvent ) {
					return stream( 'confirm', payload, onEvent );
				},
				resume: function ( payload, onEvent ) {
					return stream( 'continue', payload, onEvent );
				},
				check: function ( payload, onEvent ) {
					return stream( 'check', payload, onEvent );
				},
			},
			tools: {
				list: function () {
					return request( 'tools' );
				},
				log: function () {
					return request( 'log' ).then( function ( data ) {
						return data && Array.isArray( data.rows ) ? data.rows : [];
					} );
				},
			},
			media: {
				upload: upload,
			},
		};
	}

	window.digitalisimoAssistantAdapters = { create: createWpAdapters };
}( window ) );
