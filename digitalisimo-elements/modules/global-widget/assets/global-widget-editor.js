/**
 * DIGITALÍSIMO Elements · widget global en el editor (modules/global-widget/module.php, `enqueue_editor_script()`).
 *
 * - Textos del panel y del diálogo «Desvincular» en español, sin nombres de terceros (las cadenas del módulo que el
 *   paquete del editor pide con `__()`; el título del panel, que llega fijo, se cambia al abrirlo).
 * - Instancia cuya plantilla ya no existe en el sitio (`digiGlobalMissing`, la marca `Global_Widget::get_raw_data()`):
 *   en lugar del panel «bloqueado», cuyo «Editar» y «Desvincular» no tienen plantilla que abrir, el panel lo explica y
 *   ofrece convertirla en widget normal con lo que guarda la instancia (se ve igual) o, si no se sabe qué widget era,
 *   quitarla.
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

	function showMissing( view, editedView ) {
		var container = editedView.getContainer();
		var type = container.model.get( 'widgetType' );
		var canConvert = knownType( type );
		var template = Marionette.TemplateCache.get( '#tmpl-digitalisimo-global-widget-missing' );
		view.$el.html( template( {} ) );
		var title = canConvert && elementor.widgetsCache[ type ].title ? elementor.widgetsCache[ type ].title : '';
		view.$el.find( '.digi-global-missing-message' ).text( canConvert
			? 'No se puede editar como global porque su plantilla se borró o no llegó con la migración. Conviértelo en un widget normal' + ( title ? ' (' + title + ')' : '' ) + ': conserva el contenido y el diseño que tiene guardados y ya podrás editarlo.'
			: 'Su plantilla se borró o no llegó con la migración, y la instancia no guarda qué widget era, así que no se puede recuperar ni se muestra en el sitio. Puedes quitarlo de la página.' );
		view.$el.find( '#digi-global-widget-convert' ).toggle( canConvert );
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
