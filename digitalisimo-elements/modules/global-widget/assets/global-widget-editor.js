/**
 * DIGITALÍSIMO Elements · widget global en el editor (modules/global-widget/module.php, `enqueue_editor_script()`).
 *
 * - Textos del panel y del diálogo «Desvincular» en español, sin nombres de terceros (las cadenas del módulo que el
 *   paquete del editor pide con `__()`; el título del panel, que llega fijo, se cambia al abrirlo).
 * - Instancia cuya plantilla no carga (`digiGlobalMissing` y `digiGlobalState`, las marcas de
 *   `Global_Widget::get_raw_data()`): en lugar del panel «bloqueado», cuyo «Editar» y «Desvincular» no tienen plantilla
 *   que abrir, el panel dice por qué. Si la plantilla no existe, ofrece convertirla en widget normal con lo que guarda
 *   la instancia (se ve igual) o, si no se sabe qué widget era, quitarla (también si apunta a otra entrada que no es
 *   plantilla de widget, o si está vacía o dañada y no se sabe qué widget era); si está en la papelera, restaurarla; si
 *   su widget no está activo o no se puede leer, nada que hacer en la página: la instancia queda intacta.
 * - Plantilla que existe pero no se ve en el sitio (`digiGlobalHidden`: borrador, pendiente, privada o con contraseña):
 *   se edita como siempre, con un aviso arriba y, si se puede, «Publicar plantilla».
 */
( function () {
	'use strict';

	var STRINGS = {
		'Unlink Widget': 'Desvincular widget',
		"This will make the widget stop being global. It'll be reverted into being just a regular widget.": 'El widget dejará de ser global y volverá a ser un widget normal, con el mismo contenido. Los demás lugares donde lo usas no cambian.',
		Unlink: 'Desvincular',
		Cancel: 'Cancelar',
		'Save your widget as a global widget': 'Guardar el widget como global',
		"You'll be able to add this global widget to multiple areas on your site, and edit it from one single place.": 'Podrás agregar este widget global en varios lugares del sitio y editarlo desde uno solo.',
		'Link Widget': 'Vincular widget',
	};
	var TITLE = 'Edición global';

	if ( window.wp && wp.i18n && wp.i18n.setLocaleData ) {
		var data = {};
		Object.keys( STRINGS ).forEach( function ( key ) {
			data[ key ] = [ STRINGS[ key ] ];
		} );
		wp.i18n.setLocaleData( data, 'elementor-pro' );
	}

	var GLOBAL_TYPES = [ 'global', 'digitalisimo-global' ];

	function knownType( type ) {
		return !! type && -1 === GLOBAL_TYPES.indexOf( type ) && !! ( window.elementor && elementor.widgetsCache && elementor.widgetsCache[ type ] );
	}

	function convert( container ) {
		var model = container.model;
		var parent = container.parent;
		var at = model.collection ? model.collection.indexOf( model ) : undefined;
		$e.run( 'document/elements/create', {
			container: parent,
			model: {
				id: elementorCommon.helpers.getUniqueId(),
				elType: 'widget',
				widgetType: model.get( 'widgetType' ),
				settings: elementorCommon.helpers.cloneObject( container.settings.toJSON( { remove: 'default' } ) ),
			},
			options: { at: at, edit: true },
		} );
		$e.run( 'document/elements/delete', { container: container } );
	}

	// Qué dice el panel según por qué no cargó la plantilla (`digiGlobalState`, `Global_Widget::get_raw_data()`). Sólo
	// cuando no existe se ofrece convertir o quitar; en la papelera, con el widget apagado o sin permiso para leerla, la
	// instancia queda intacta: vuelve sola al restaurar la plantilla, activar el widget o recibir el permiso.
	var STATES = {
		trash: {
			title: 'La plantilla está en la papelera',
			message: 'La plantilla de este bloque está en la papelera; restáurala y vuelve a funcionar. Mientras tanto no se muestra en el sitio, pero no se pierde nada.',
		},
		unavailable: {
			title: 'El tipo de bloque no está activo',
			message: 'El tipo de bloque no está activo; al activarlo vuelve solo. Mientras tanto no cambia nada en la página.',
		},
		forbidden: {
			title: 'No puedes ver esta plantilla',
			message: 'La plantilla de este bloque es privada o es un borrador y tu usuario no tiene permiso para verla. Pide a quien administra el sitio que la publique o te dé acceso; mientras tanto no cambia nada en la página.',
		},
		unpublished: {
			title: 'La plantilla no está publicada',
			message: '',
		},
		broken: {
			title: 'La plantilla está vacía o dañada',
			message: 'La plantilla de este bloque existe, pero está vacía o dañada y no se puede leer, así que no se muestra en el sitio. Puedes convertirlo en un widget normal con lo que tiene guardado.',
		},
	};

	// La plantilla existe pero no se ve en el sitio (`digiGlobalHidden`): en borrador, pendiente o privada, o con
	// contraseña. Nunca se presenta como «ya no existe» ni se ofrece quitarla.
	var HIDDEN = {
		unpublished: 'Este bloque global no se muestra en el sitio porque su plantilla no está publicada; publícala para que vuelva a verse.',
		password: 'Este bloque global no se muestra en el sitio porque su plantilla tiene contraseña; quítasela para que vuelva a verse.',
	};
	// Plantilla vacía o dañada y la instancia no guarda qué widget era: no hay qué convertir; se ofrece quitarlo (el panel
	// nunca queda sin salida ni promete «Convertir» sin el botón).
	var BROKEN_NO_TYPE = 'La plantilla de este bloque existe, pero está vacía o dañada y no se puede leer, y la instancia no guarda qué widget era, así que no se muestra en el sitio ni se puede recuperar. Puedes quitarlo de la página.';
	var PUBLISHED = 'Listo: la plantilla ya está publicada y este bloque vuelve a verse en el sitio.';
	var PUBLISHED_RELOAD = 'Listo: la plantilla ya está publicada. Vuelve a abrir la página en el editor para editar este bloque.';
	var PUBLISH_FAILED = 'No se pudo publicar la plantilla. Vuelve a intentarlo o publícala desde la lista de plantillas.';

	// «Publicar plantilla»: la acción `digitalisimo_global_publish` (con el nonce de esa plantilla) la publica; las demás
	// instancias de la misma plantilla en la página dejan de marcarse.
	function bindPublish( $root, model, $message, doneText ) {
		var info = model.get( 'digiGlobalPublish' );
		var $tool = $root.find( '#digi-global-widget-publish' );
		$tool.toggle( !! ( info && info.url && info.nonce ) );
		$tool.find( '.elementor-button' ).on( 'click', function () {
			var $button = jQuery( this ).prop( 'disabled', true );
			jQuery.post( info.url, { action: 'digitalisimo_global_publish', post: model.get( 'templateID' ), nonce: info.nonce } )
				.done( function ( response ) {
					if ( ! response || ! response.success ) {
						$message.text( PUBLISH_FAILED );
						$button.prop( 'disabled', false );
						return;
					}
					$message.text( doneText );
					$tool.hide();
					var templateID = String( model.get( 'templateID' ) );
					elementor.getPreviewContainer().forEachChildrenRecursive( function ( child ) {
						if ( child.model && String( child.model.get( 'templateID' ) ) === templateID ) {
							child.model.set( { digiGlobalHidden: '', digiGlobalPublish: null } );
						}
					} );
				} )
				.fail( function () {
					$message.text( PUBLISH_FAILED );
					$button.prop( 'disabled', false );
				} );
		} );
	}

	// Plantilla que se pudo leer pero no se ve en el sitio: el panel «bloqueado» de siempre («Editar», «Desvincular»)
	// con un aviso arriba y, si se puede, «Publicar plantilla».
	function showHidden( view, editedView ) {
		var model = editedView.getContainer().model;
		var hidden = model.get( 'digiGlobalHidden' );
		if ( ! HIDDEN[ hidden ] || view.$el.find( '.digi-global-hidden' ).length ) {
			return;
		}
		var template = Marionette.TemplateCache.get( '#tmpl-digitalisimo-global-widget-hidden' );
		var $box = jQuery( template( {} ) );
		var $message = $box.find( '.digi-global-hidden-message' ).text( HIDDEN[ hidden ] );
		view.$el.prepend( $box );
		bindPublish( $box, model, $message, PUBLISHED );
	}

	function showMissing( view, editedView ) {
		var container = editedView.getContainer();
		var model = container.model;
		var state = model.get( 'digiGlobalState' ) || 'missing';
		var type = model.get( 'widgetType' );
		var canConvert = ( 'missing' === state || 'broken' === state ) && knownType( type );
		var template = Marionette.TemplateCache.get( '#tmpl-digitalisimo-global-widget-missing' );
		view.$el.html( template( {} ) );
		var title = canConvert && elementor.widgetsCache[ type ].title ? elementor.widgetsCache[ type ].title : '';
		var info = STATES[ state ];
		if ( info ) {
			view.$el.find( '.digi-global-missing-title' ).text( info.title );
		}
		var brokenNoType = 'broken' === state && ! canConvert;
		var message = info && 'unpublished' === state ? ( HIDDEN[ model.get( 'digiGlobalHidden' ) ] || HIDDEN.unpublished ) : ( brokenNoType ? BROKEN_NO_TYPE : ( info ? info.message : '' ) );
		view.$el.find( '.digi-global-missing-message' ).text( info ? message : ( canConvert
			? 'No se puede editar como global porque su plantilla se borró o no llegó con la migración. Conviértelo en un widget normal' + ( title ? ' (' + title + ')' : '' ) + ': conserva el contenido y el diseño que tiene guardados y ya podrás editarlo.'
			: 'Su plantilla se borró o no llegó con la migración, y la instancia no guarda qué widget era, así que no se puede recuperar ni se muestra en el sitio. Puedes quitarlo de la página.' ) );
		var restoreUrl = 'trash' === state ? model.get( 'digiGlobalRestoreUrl' ) : '';
		view.$el.find( '#digi-global-widget-restore' ).toggle( !! restoreUrl );
		if ( restoreUrl ) {
			view.$el.find( '#digi-global-widget-restore a' ).attr( 'href', restoreUrl );
		}
		view.$el.find( '#digi-global-widget-convert' ).toggle( canConvert );
		view.$el.find( '#digi-global-widget-remove' ).toggle( 'missing' === state || brokenNoType );
		if ( 'unpublished' === state ) {
			bindPublish( view.$el, model, view.$el.find( '.digi-global-missing-message' ), PUBLISHED_RELOAD );
		} else {
			view.$el.find( '#digi-global-widget-publish' ).hide();
		}
		view.$el.find( '#digi-global-widget-convert .elementor-button' ).on( 'click', function () {
			convert( container );
		} );
		view.$el.find( '#digi-global-widget-remove .elementor-button' ).on( 'click', function () {
			$e.run( 'document/elements/delete', { container: container } );
		} );
	}

	function onPage( view ) {
		var panel = elementor.getPanelView();
		panel.getHeaderView().setTitle( TITLE );
		var editedView = view && view.getOption ? view.getOption( 'editedView' ) : null;
		if ( editedView && editedView.model && editedView.model.get( 'digiGlobalMissing' ) ) {
			showMissing( view, editedView );
		} else if ( editedView && editedView.model && editedView.model.get( 'digiGlobalHidden' ) ) {
			showHidden( view, editedView );
		}
	}

	var bound = false;
	function panelView() {
		try {
			return window.elementor && elementor.getPanelView ? elementor.getPanelView() : null;
		} catch ( e ) {
			return null; // El panel aún no existe: se vuelve a intentar con `panel:init` o `preview:loaded`.
		}
	}

	function bind() {
		var panel = bound ? null : panelView();
		if ( ! panel ) {
			return;
		}
		bound = true;
		panel.on( 'set:page:globalWidget', onPage );
	}

	var listening = false;
	function listen() {
		if ( listening || ! window.elementor || ! elementor.on ) {
			return;
		}
		listening = true;
		elementor.on( 'panel:init', bind );
		elementor.on( 'preview:loaded', bind );
		bind();
	}

	listen();
	jQuery( window ).on( 'elementor:init', listen );
}() );
