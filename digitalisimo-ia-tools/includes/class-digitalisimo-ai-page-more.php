<?php
defined( 'ABSPATH' ) || exit;

/**
 * Widgets globales y versiones guardadas de una página, para `digitalisimo-ia/page-widgets` (Digitalisimo_AI_Page_Widgets):
 * lo mismo que el resto de sus acciones (plan sobre el árbol, diferencia exacta, tarjeta sellada, candado, deshacer).
 *
 * - Un widget global es una plantilla de tipo `widget`; cada copia lleva su `templateID` y pinta lo de la plantilla.
 *   `add` con `global_id` pone una copia; `save_global` hace global una pieza que ya está (crea su plantilla y la deja enlazada);
 *   `unlink` separa una copia: queda una pieza normal con los ajustes que tiene hoy la plantilla. Cambiar la plantilla es
 *   `configure` con su número: cambia en todas las páginas que la usan, y la tarjeta dice cuántas.
 * - `list` con `what: revisions` da las versiones guardadas, y `restore` deja el diseño de una como cambio sin publicar (nunca
 *   directo a la vista, y nunca el autoguardado de otra persona). Los ajustes de la página no se tocan.
 */
trait Digitalisimo_AI_Page_More {
	/** Hasta aquí se guarda el diseño de antes para deshacer un `restore` (bytes ya comprimidos). */
	private static $tree_copy = 200000;

	/** La plantilla de un widget global: su entrada y su pieza, o el error. */
	private static function global_template( $id ) {
		$post = is_numeric( $id ) && (int) $id > 0 ? get_post( (int) $id ) : null;
		if ( ! $post || 'elementor_library' !== $post->post_type || 'widget' !== (string) get_post_meta( $post->ID, '_elementor_template_type', true ) || 'trash' === $post->post_status ) {
			return self::error( 'no_global', 'No encontré ese widget global: los hay con action list y what globals.', 404 );
		}
		$tree = json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ), true );
		$node = is_array( $tree ) && 1 === count( $tree ) && is_array( $tree[0] ) ? $tree[0] : null;
		if ( ! $node || 'widget' !== ( $node['elType'] ?? '' ) || in_array( (string) ( $node['widgetType'] ?? '' ), self::GLOBALS, true ) || ! self::widget( $node['widgetType'] ?? '' ) ) {
			return self::error( 'no_global', 'El widget global «' . self::clip( $post->post_title, 60 ) . '» está vacío o es de un complemento que no está activo.', 409 );
		}
		return array( 'post' => $post, 'node' => self::loaded( array( $node ) )[0] );
	}

	/**
	 * En qué páginas está enlazado: [ cuántas, sus nombres ].
	 *
	 * @param bool $pending También donde alguien ya lo puso y todavía no lo publica (su autoguardado).
	 * @param int  $but     Sin contar esta página.
	 */
	private static function global_uses( $id, $pending = false, $but = 0 ) {
		$db = $GLOBALS['wpdb'] ?? null;
		if ( ! is_object( $db ) || ! method_exists( $db, 'get_results' ) || ! method_exists( $db, 'esc_like' ) ) {
			return array( 0, array() );
		}
		$id   = (int) $id;
		$want = array_map( function ( $n ) use ( $db ) { return '%' . $db->esc_like( $n ) . '%'; }, array( '"templateID":' . $id . ',', '"templateID":' . $id . '}', '"templateID":"' . $id . '"' ) );
		if ( $pending ) {
			// Los autoguardados se cuentan por su página: se resuelve aquí, no en la consulta.
			$rows = (array) $db->get_results( $db->prepare( "SELECT p.ID, p.post_title, p.post_type, p.post_name, p.post_parent, p.post_status FROM {$db->postmeta} m INNER JOIN {$db->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND p.post_status NOT IN ( 'trash', 'auto-draft' ) AND ( m.meta_value LIKE %s OR m.meta_value LIKE %s OR m.meta_value LIKE %s ) ORDER BY p.ID DESC LIMIT 5000", $want ) ); // phpcs:ignore WordPress.DB
			$out  = array();
			foreach ( $rows as $row ) {
				if ( 'revision' === (string) $row->post_type ) {
					$row = false !== strpos( (string) $row->post_name, '-autosave' ) ? get_post( (int) $row->post_parent ) : null; // Una versión del historial no cuenta.
				}
				if ( $row && ! in_array( (string) $row->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) && (int) $row->ID !== (int) $but ) {
					$out[ (int) $row->ID ] = '«' . self::clip( (string) $row->post_title, 50 ) . '»';
				}
			}
			return array( count( $out ), array_slice( array_values( $out ), 0, 3 ) );
		}
		$rows = (array) $db->get_results( $db->prepare( "SELECT DISTINCT p.ID, p.post_title FROM {$db->postmeta} m INNER JOIN {$db->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND p.post_type <> 'revision' AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND ( m.meta_value LIKE %s OR m.meta_value LIKE %s OR m.meta_value LIKE %s ) LIMIT 2000", $want ) ); // phpcs:ignore WordPress.DB
		return array( count( $rows ), array_map( function ( $row ) { return '«' . self::clip( (string) $row->post_title, 50 ) . '»'; }, array_slice( $rows, 0, 3 ) ) );
	}

	/** «Lo usan cinco páginas («Inicio», …)» o «No lo usa ninguna página». */
	private static function global_words( $id ) {
		list( $n, $names ) = self::global_uses( $id );
		return $n ? 'Lo ' . ( 1 === $n ? 'usa ' : 'usan ' ) . self::count_words( $n, 'página o plantilla', 'páginas o plantillas' ) . ' (' . ( $n > count( $names ) ? implode( ', ', $names ) . '…' : self::join( $names ) ) . ')' : 'Todavía no lo usa ninguna página';
	}

	/** ¿Es la plantilla de un widget global? */
	private static function is_global( $post ) {
		return is_object( $post ) && 'elementor_library' === $post->post_type && 'widget' === (string) get_post_meta( $post->ID, '_elementor_template_type', true );
	}

	/** Qué pasa con la plantilla al deshacer `save_global`: se dice antes, en la tarjeta. */
	private static function global_after_undo( $id, $page ) {
		if ( is_wp_error( self::global_template( $id ) ) ) {
			return '';
		}
		list( $n, $names ) = self::global_uses( $id, true, $page );
		return ' El widget global «' . self::clip( (string) get_the_title( $id ), 60 ) . '» ' . ( $n ? 'se queda: lo ' . ( 1 === $n ? 'usa ' : 'usan ' ) . self::count_words( $n, 'página o plantilla', 'páginas o plantillas' ) . ' (' . ( $n > count( $names ) ? implode( ', ', $names ) . '…' : self::join( $names ) ) . '), contando lo que está puesto sin publicar.' : ( in_array( (string) get_post_status( $page ), array( 'publish', 'private' ), true ) && self::global_uses( $id )[0] ? 'se queda: esta página todavía lo tiene publicado.' : 'se va a la papelera: no lo usa ninguna otra página.' ) );
	}

	/** Lo que lleva dentro una caja que se quita o se copia: una fila por pieza, y lo delicado por su nombre. @return array{0:array[],1:string} */
	private static function inside_list( array $node, $label ) {
		$rows  = array();
		$heavy = array();
		self::walk(
			(array) ( $node['elements'] ?? array() ),
			function ( array $el ) use ( &$rows, &$heavy, $label ) {
				$rows[] = array( $label, self::name_of( $el ) );
				$type   = (string) ( $el['widgetType'] ?? '' );
				$set    = is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
				if ( in_array( $type, array( 'form', 'digitalisimo-form' ), true ) ) {
					$heavy[] = 'el formulario «' . self::clip( (string) ( $set['form_name'] ?? '' ) ?: 'sin nombre', 40 ) . '»';
				} elseif ( in_array( $type, self::GLOBALS, true ) ) {
					$heavy[] = 'una copia del widget global «' . self::clip( (string) get_the_title( (int) ( $el['templateID'] ?? 0 ) ), 40 ) . '»';
				} elseif ( Digitalisimo_AI_Content_Parts::runs( $set ) ) {
					$heavy[] = 'código que corre (' . self::name_of( $el ) . ')';
				}
			}
		);
		$total = count( $rows );
		$rows  = array_slice( $rows, 0, 100 );
		if ( $total > 100 ) {
			$rows[] = array( 'Y además', self::count_words( $total - 100, 'pieza más', 'piezas más' ) );
		}
		$more = count( $heavy ) - 8;
		return array( $rows, $heavy ? 'Entre ' . ( 1 === $total ? 'ello' : 'ellas' ) . ', ' . self::join( array_merge( array_slice( $heavy, 0, 8 ), $more > 0 ? array( $more . ' más de ese tipo' ) : array() ) ) . '.' : '' );
	}

	private static function globals_list() {
		$rows = array();
		foreach ( get_posts( array( 'post_type' => 'elementor_library', 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => 100, 'orderby' => 'title', 'order' => 'ASC', 'meta_key' => '_elementor_template_type', 'meta_value' => 'widget' ) ) as $post ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			$one    = self::global_template( $post->ID );
			$rows[] = array( 'global_id' => (int) $post->ID, 'title' => self::clip( $post->post_title, 60 ), 'paginas' => self::global_uses( $post->ID )[0] ) + ( is_wp_error( $one ) ? array( 'aviso' => $one->get_error_message() ) : array( 'widget' => (string) Digitalisimo_AI_Assistant_Tools::marca_out( $one['node']['widgetType'] ), 'element_id' => (string) $one['node']['id'], 'dice' => self::clip( self::text_of( $one['node'] ), 60 ) ) ) + ( 'publish' === $post->post_status ? array() : array( 'publicado' => false ) );
		}
		return array( 'globales' => $rows, 'nota' => $rows ? 'Poner una copia: add con global_id y place. Cambiarlo en todas las páginas: configure con post_id = global_id y su element_id, y publicarlo.' : 'Este sitio no tiene widgets globales: una pieza se hace global con save_global.' );
	}

	/** Por qué una copia enlazada no se configura ahí, y cómo sí. */
	private static function global_hint( array $node ) {
		$one = self::global_template( $node['templateID'] ?? 0 );
		if ( is_wp_error( $one ) ) {
			return self::error( 'global', 'Esa pieza es la copia de un widget global que ya no existe: quítala (remove) o pon otra pieza en su lugar.', 409 );
		}
		return self::error( 'global', 'Esa pieza es una copia enlazada del widget global «' . self::clip( $one['post']->post_title, 60 ) . '». ' . self::global_words( $one['post']->ID ) . '. Para cambiarlo en todas: configure con post_id ' . (int) $one['post']->ID . ' y element_id ' . (string) $one['node']['id'] . '. Para cambiarlo sólo aquí: primero sepárala con unlink. No cambié nada.', 409 );
	}

	/** Una copia enlazada de una plantilla. */
	private static function global_copy( $id, $template, array $node ) {
		$own = self::widget( 'digitalisimo-global' ) ? 'digitalisimo-global' : 'global';
		return array( 'id' => (string) $id, 'elType' => 'widget', 'widgetType' => $own, 'originalWidgetType' => (string) $node['widgetType'], 'templateID' => (int) $template, 'settings' => $node['settings'] ?? array(), 'elements' => array(), 'isInner' => false );
	}

	private static function plan_global( array $plan, array $input ) {
		if ( ! empty( $input['widget_type'] ) || ! empty( $input['settings'] ) ) {
			return self::error( 'global', 'Con global_id no van widget_type ni settings: la copia toma todo del widget global. No cambié nada.' );
		}
		$one = self::global_template( $input['global_id'] );
		if ( is_wp_error( $one ) ) {
			return $one;
		}
		if ( 'publish' !== $one['post']->post_status || '' !== (string) $one['post']->post_password ) {
			return self::error( 'no_global', 'El widget global «' . self::clip( $one['post']->post_title, 60 ) . '» no está publicado: tus visitantes no lo verían. Publícalo primero.', 409 );
		}
		if ( ! self::widget( 'global' ) && ! self::widget( 'digitalisimo-global' ) ) {
			return self::error( 'off', 'Este sitio no tiene encendidos los widgets globales.', 409 );
		}
		if ( (int) $plan['post']->ID === (int) $one['post']->ID ) {
			return self::error( 'place', 'Un widget global no va dentro de sí mismo.' );
		}
		$place = self::place( $plan['tree'], $input['place'] ?? array() );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		$made = array();
		$id   = self::new_id( $plan['tree'] );
		$made[] = $id;
		$node   = self::global_copy( $id, $one['post']->ID, $one['node'] );
		$target = '' !== $place['parent'] ? self::locate( $plan['tree'], $place['parent'] ) : null;
		if ( '' !== $place['parent'] && ! self::allowed_child( $target ? $target['node'] : null, $node ) ) {
			return self::error( 'place', 'Ese contenedor no admite una pieza de ese tipo.' );
		}
		$piece = self::wrapped( $node, $place['wrap'], $plan['tree'], $made );
		$plan += array( 'element' => $id, 'node' => $node, 'piece' => (string) $piece['id'], 'place' => $place, 'after' => self::insert( $plan['tree'], $place['parent'], $place['index'], $piece ), 'widget' => $node['widgetType'], 'name' => '«' . self::clip( $one['post']->post_title, 40 ) . '»', 'changed' => array(), 'settings' => array(), 'before' => array(), 'controls' => array(), 'template' => (int) $one['post']->ID );
		$plan['expect'] = self::expect( array( 'added' => self::ids_of( $piece ) ) );
		$plan['says']   = 'Voy a poner una copia del widget global «' . self::clip( $one['post']->post_title, 60 ) . '» en ' . self::where( $plan['post'] ) . ( '' !== $place['words'] ? ', ' . $place['words'] : '' ) . '.' . ( '' !== $place['wrap'] ? ' Va dentro de un contenedor nuevo, como los demás de la página.' : '' ) . ' Queda enlazada: si cambias el global, cambia también aquí. ' . self::global_words( $one['post']->ID ) . '.';
		return $plan;
	}

	private static function plan_save_global( array $plan, array $input ) {
		$node = $plan['node'];
		if ( self::is_box( $node ) ) {
			return self::error( 'global', 'Sólo un widget puede ser global; un contenedor con lo suyo se guarda como plantilla. No cambié nada.' );
		}
		if ( in_array( $plan['widget'], self::GLOBALS, true ) ) {
			return self::error( 'global', 'Esa pieza ya es la copia de un widget global. No cambié nada.' );
		}
		if ( ! empty( $node['elements'] ) ) {
			return self::error( 'global', 'Una pieza con otras dentro (pestañas, acordeones) no puede ser global: guárdala como plantilla. No cambié nada.' );
		}
		if ( ! self::widget( 'global' ) && ! self::widget( 'digitalisimo-global' ) ) {
			return self::error( 'off', 'Este sitio no tiene encendidos los widgets globales.', 409 );
		}
		if ( self::is_global( $plan['post'] ) ) {
			return self::error( 'global', 'Eso ya es un widget global. No cambié nada.' );
		}
		if ( ! current_user_can( 'publish_posts' ) ) {
			return self::forbidden( 'Tu usuario no puede publicar un widget global.' );
		}
		$title = self::clean( $input['title'] ?? '', 200 );
		$title = '' !== $title ? $title : self::clip( '' !== self::text_of( $node ) ? self::text_of( $node ) : trim( $plan['name'], '«»' ), 60 );
		// El número de la plantilla se sabe al crearla: hasta entonces, cero.
		$copy  = array( 'settings' => $node['settings'] ?? array() ) + self::global_copy( $node['id'], 0, $node );
		$plan += array( 'title' => $title, 'piece' => (string) $node['id'], 'changed' => array(), 'settings' => array(), 'after' => self::put_node( $plan['tree'], $node['id'], $copy ), 'before' => array(), 'controls' => array() );
		$plan['expect'] = self::expect( array( 'other' => array( (string) $node['id'] ) ) );
		$plan['says']   = 'Voy a hacer global la pieza ' . $plan['name'] . ' de ' . self::where( $plan['post'] ) . ', con el nombre «' . $title . '». Se verá igual; desde ahí la puedes poner en otras páginas y, al cambiarla, cambia en todas.';
		return $plan;
	}

	private static function plan_unlink( array $plan ) {
		if ( ! in_array( $plan['widget'], self::GLOBALS, true ) ) {
			return self::error( 'global', 'Esa pieza no está enlazada a un widget global: ya se cambia sola, con configure. No cambié nada.' );
		}
		$one = self::global_template( $plan['node']['templateID'] ?? 0 );
		if ( is_wp_error( $one ) ) {
			return $one;
		}
		$node = array( 'id' => (string) $plan['node']['id'], 'elType' => 'widget', 'widgetType' => (string) $one['node']['widgetType'], 'settings' => $one['node']['settings'] ?? array(), 'elements' => array(), 'isInner' => false );
		$plan += array( 'piece' => $node['id'], 'changed' => array(), 'settings' => array(), 'after' => self::put_node( $plan['tree'], $node['id'], $node ), 'before' => array(), 'controls' => array(), 'template' => (int) $one['post']->ID );
		// Los ajustes que guardaba la copia pueden no ser los de la plantilla (que es la que se ve): cuentan sólo en esa pieza.
		$diff           = self::diff( $plan['tree'], $plan['after'] );
		$plan['expect'] = self::expect( array( 'other' => array( $node['id'] ), 'settings' => array_intersect_key( $diff['settings'], array( $node['id'] => 1 ) ) ) );
		$plan['says']   = 'Voy a separar la pieza «' . self::clip( $one['post']->post_title, 60 ) . '» de ' . self::where( $plan['post'] ) . ' de su widget global. Se verá igual, pero ya no cambiará cuando cambies el global. Las demás copias siguen enlazadas.';
		return $plan;
	}

	/** Crea la plantilla del widget global con esa pieza. @return int|WP_Error */
	private static function create_global( array $plan ) {
		try {
			$source = self::plugin()->templates_manager->get_source( 'local' );
			$id     = $source->save_item( array( 'type' => 'widget', 'title' => $plan['title'], 'content' => array( $plan['node'] ) ) );
		} catch ( \Throwable $e ) {
			$id = new WP_Error( 'x', $e->getMessage() );
		}
		if ( is_wp_error( $id ) || ! $id || is_wp_error( self::global_template( $id ) ) || 'publish' !== get_post_status( $id ) ) {
			if ( ! is_wp_error( $id ) && $id ) {
				wp_delete_post( (int) $id, true );
			}
			return self::error( 'save_failed', 'El sitio no dejó crear el widget global. No cambié nada.', 409 );
		}
		return (int) $id;
	}

	/* ------------------------------------------------------------------ */
	/* Versiones guardadas.                                                 */
	/* ------------------------------------------------------------------ */

	private static function revision_rows( $post_id ) {
		return array_values( array_filter( (array) wp_get_post_revisions( (int) $post_id, array( 'posts_per_page' => 60, 'check_enabled' => false ) ), function ( $r ) { return '' !== self::design_of( $r->ID ); } ) );
	}

	/** «el 12 de diciembre, 10:30». */
	private static function when( $post ) {
		return wp_date( 'j \d\e F, H:i', strtotime( (string) $post->post_modified_gmt . ' +0000' ) );
	}

	private static function revisions( array $input ) {
		$post = self::document( $input['post_id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$now  = self::design_of( $post->ID );
		$rows = array();
		foreach ( self::revision_rows( $post->ID ) as $one ) {
			$auto   = false !== strpos( (string) $one->post_name, 'autosave' );
			$who    = get_userdata( (int) $one->post_author );
			$tree   = json_decode( (string) get_metadata( 'post', $one->ID, '_elementor_data', true ), true );
			$rows[] = array( 'revision_id' => (int) $one->ID, 'cuando' => self::when( $one ), 'de' => $who ? self::clip( $who->display_name, 40 ) : '', 'piezas' => count( self::ids_of( array( 'elements' => is_array( $tree ) ? $tree : array() ) ) ) - 1 ) + ( $auto ? array( 'es' => (int) $one->post_author === (int) get_current_user_id() ? 'tus cambios sin publicar' : 'cambios sin publicar de otra persona: no se recuperan desde aquí' ) : array() ) + ( self::design_of( $one->ID ) === $now ? array( 'igual_a_la_de_hoy' => true ) : array() );
		}
		$told = self::archived_note( $post->ID );
		return array( 'donde' => self::where( $post ), 'versiones' => array_slice( $rows, 0, 40 ), 'nota' => $rows ? 'restore con revision_id deja ese diseño como cambio sin publicar.' : 'Esa página no tiene versiones guardadas.' ) + ( '' !== $told ? array( 'aviso' => $told ) : array() );
	}

	private static function plan_restore( array $plan, array $input ) {
		$post = $plan['post'];
		$one  = is_numeric( $input['revision_id'] ?? null ) ? get_post( (int) $input['revision_id'] ) : null;
		if ( ! $one || 'revision' !== $one->post_type || (int) $one->post_parent !== (int) $post->ID ) {
			return self::error( 'revision', 'No encontré esa versión de ' . self::where( $post ) . ': las hay con action list y what revisions.', 404 );
		}
		if ( false !== strpos( (string) $one->post_name, 'autosave' ) ) {
			return self::error( 'revision', (int) $one->post_author === (int) get_current_user_id() ? 'Ésos ya son tus cambios sin publicar: se publican con elementor/publish-document. No cambié nada.' : 'Ésos son los cambios sin publicar de otra persona: sólo ella los puede publicar. No cambié nada.', 409 );
		}
		$tree = json_decode( (string) get_metadata( 'post', $one->ID, '_elementor_data', true ), true );
		if ( ! is_array( $tree ) || ! $tree ) {
			return self::error( 'revision', 'Esa versión está vacía. No cambié nada.', 409 );
		}
		$after = self::loaded( array_values( $tree ) );
		$lost  = self::unregistered( $after );
		if ( $lost ) {
			return self::error( 'would_lose', 'Esa versión tiene piezas de un complemento que ya no está activo (' . self::join( array_slice( array_values( array_unique( $lost ) ), 0, 4 ) ) . '): al guardarla se borrarían. No cambié nada: activa ese complemento primero.', 409 );
		}
		if ( self::hash( $after ) === self::hash( $plan['tree'] ) ) {
			return self::error( 'nothing', 'La página ya tiene ese diseño: no hay nada que recuperar.' );
		}
		$diff = self::diff( $plan['tree'], $after );
		$code = false;
		foreach ( array_merge( $diff['added'], array_map( 'strval', array_keys( $diff['settings'] ) ) ) as $id ) {
			$hit  = self::locate( $after, $id );
			$was  = self::locate( $plan['tree'], $id );
			$code = $code || ( $hit && Digitalisimo_AI_Content_Parts::runs( $hit['node']['settings'] ?? array() ) && ! ( $was && Digitalisimo_AI_Content_Parts::runs( $was['node']['settings'] ?? array() ) ) );
		}
		$dirty = self::scrubbed( $after, array_merge( $diff['added'], array_map( 'strval', array_keys( $diff['settings'] ) ) ) );
		if ( '' !== $dirty ) {
			return self::error( 'sanitized', $dirty, 409 );
		}
		$who   = get_userdata( (int) $one->post_author );
		$copy  = self::pack( $plan['tree'] );
		$parts = array();
		foreach ( array( 'added' => array( 'vuelve', 'vuelven' ), 'removed' => array( 'se quita', 'se quitan' ), 'moved' => array( 'cambia de lugar', 'cambian de lugar' ) ) as $kind => $verbs ) {
			if ( $diff[ $kind ] ) {
				$n       = count( $diff[ $kind ] );
				$parts[] = $verbs[ 1 === $n ? 0 : 1 ] . ' ' . self::count_words( $n, 'pieza', 'piezas' );
			}
		}
		$n = count( array_unique( array_merge( $diff['other'], array_map( 'strval', array_keys( $diff['settings'] ) ) ) ) );
		if ( $n ) {
			$parts[] = ( 1 === $n ? 'cambia ' : 'cambian ' ) . self::count_words( $n, 'pieza', 'piezas' );
		}
		$parts = $parts ? $parts : array( 'cambia el orden de las piezas' );
		$names = function ( array $ids, array $from ) { $out = array(); foreach ( $ids as $id ) { $hit = self::locate( $from, $id ); if ( $hit ) { $out[] = self::name_of( $hit['node'] ); } } return $out; };
		$rows  = array();
		foreach ( array( 'Vuelve' => $names( $diff['added'], $after ), 'Se quita' => $names( $diff['removed'], $plan['tree'] ), 'Cambia' => $names( array_map( 'strval', array_keys( $diff['settings'] ) ), $after ) ) as $label => $list ) {
			foreach ( array_slice( $list, 0, 50 ) as $name ) {
				$rows[] = array( $label, $name );
			}
		}
		return array(
			'element'  => '',
			'widget'   => 'revision-' . (int) $one->ID,
			'name'     => 'el diseño de ' . self::when( $one ),
			'node'     => array(),
			'after'    => $after,
			'diff'     => $diff,
			'copy_of'  => $copy,
			'says'     => 'Voy a regresar ' . self::where( $post ) . ' al diseño que tenía el ' . self::when( $one ) . ( $who ? ' (guardado por ' . self::clip( $who->display_name, 40 ) . ')' : '' ) . ': ' . self::join( $parts ) . '. Reemplaza todo el diseño que tiene ahora' . ( self::own_pending( $post->ID ) ? ', también tus cambios sin publicar' : '' ) . '; los ajustes de la página no cambian.' . ( '' === $copy ? ' Por su tamaño, esto no se puede deshacer desde aquí.' : '' ),
			'says_ack' => 'Sí, quiero regresar a ese diseño.',
			'says_code' => $code,
			'rows'     => $rows,
		) + $plan;
	}

	/** Un diseño entero comprimido para el registro; '' si no cabe. */
	private static function pack( array $tree ) {
		$raw = function_exists( 'gzcompress' ) ? base64_encode( (string) gzcompress( (string) wp_json_encode( $tree ), 9 ) ) : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		return strlen( $raw ) <= self::$tree_copy ? $raw : '';
	}

	private static function unpack_tree( $raw ) {
		$text = '' !== (string) $raw ? @gzuncompress( (string) base64_decode( (string) $raw, true ) ) : false; // phpcs:ignore
		$tree = is_string( $text ) ? json_decode( $text, true ) : null;
		return is_array( $tree ) ? $tree : null;
	}
}
