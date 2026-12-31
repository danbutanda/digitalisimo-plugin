<?php
defined( 'ABSPATH' ) || exit;

/**
 * «Abrir el Asistente IA» como función del MCP (docs/ASSISTANT.md): la Ability `digitalisimo-ia/open-assistant`.
 *
 * Devuelve la URL del Asistente en este sitio (en una red, la del sitio del MCP), opcionalmente con una conversación
 * nueva y un mensaje inicial que queda escrito en el cuadro, nunca enviado: abrir un enlace no puede hacer nada por la
 * persona. Sólo lee, con el permiso de quien usa el Asistente (`edit_posts`).
 *
 * Se expone igual que las demás herramientas de los plugins: pública para MCP (`meta.mcp.public`, el servidor genérico
 * del adaptador) y, con el MCP de DIGITALÍSIMO Elements activo, en su servidor `/wp-json/digitalisimo/mcp` por el filtro
 * `elementor/mcp/server/tools` (allí se llama `digitalisimo-ia-open-assistant`). Sin la Abilities API (WordPress 6.9)
 * no se registra nada. Con ella se registran también las de lectura del sitio (Digitalisimo_AI_Site_Reader:
 * `digitalisimo-ia/read-page-text` y `digitalisimo-ia/site-contact`) y la de autor, categorías y etiquetas
 * (Digitalisimo_AI_Post_Terms: `digitalisimo-ia/post-terms`), la de comentarios (Digitalisimo_AI_Comments:
 * `digitalisimo-ia/comments`) y la de los ajustes generales del sitio (Digitalisimo_AI_Site_Settings:
 * `digitalisimo-ia/site-settings`), con la misma exposición. También las de usuarios (Digitalisimo_AI_Users) y de
 * complementos y temas (Digitalisimo_AI_Plugins), y la de las conversaciones del Asistente de todo el sitio, sólo para el MCP
 * (Digitalisimo_AI_Assistant_Review). Y las de CHANGE_TOOLS (menús, widgets, logo e ícono, formularios de
 * contacto y el contenido de los widgets clásicos del constructor; Digitalisimo_AI_Change_Tool).
 */
final class Digitalisimo_AI_Assistant_Ability {
	const NAME     = 'digitalisimo-ia/open-assistant';
	const CATEGORY = 'digitalisimo-ia';
	/** Herramientas que cambian una parte del sitio con tarjeta en llano y deshacer (Digitalisimo_AI_Change_Tool). */
	const CHANGE_TOOLS = array( 'Digitalisimo_AI_Menus', 'Digitalisimo_AI_Widgets', 'Digitalisimo_AI_Site_Identity', 'Digitalisimo_AI_Contact_Forms', 'Digitalisimo_AI_Classic_Content', 'Digitalisimo_AI_Page_Widgets' );
	/**
	 * La administración de WordPress (Digitalisimo_AI_Admin_Tool, D-0072): los demás ajustes, el perfil y las contraseñas
	 * de aplicación, borrar complementos y temas y las actualizaciones, las herramientas, las opciones del tema y la red.
	 * Van en grupos a pedido (Digitalisimo_AI_Assistant_Tools::GROUPS).
	 */
	const ADMIN_TOOLS = array( 'Digitalisimo_AI_Admin_Settings', 'Digitalisimo_AI_Admin_Profile', 'Digitalisimo_AI_Admin_System', 'Digitalisimo_AI_Admin_Site_Tools', 'Digitalisimo_AI_Admin_Theme', 'Digitalisimo_AI_Admin_Network' );
	/** Las de contenido y las plantillas, a pedido en sus grupos (Digitalisimo_AI_Content_Tool): mismas reglas que las de arriba. */
	const CONTENT_TOOLS = array( 'Digitalisimo_AI_Content_Edit', 'Digitalisimo_AI_Content_Blocks', 'Digitalisimo_AI_Content_Media', 'Digitalisimo_AI_Site_Templates' );

	/** Las del diseño general del constructor, a pedido en el grupo `estilo` (Digitalisimo_AI_Builder_Tool). */
	const BUILDER_TOOLS = array( 'Digitalisimo_AI_Builder_Design', 'Digitalisimo_AI_Builder_Code', 'Digitalisimo_AI_Builder_Assets' );

	/** Todas las herramientas de cambio con tarjeta y deshacer. */
	public static function change_tools() {
		// Sin el constructor, las suyas no se ofrecen.
		$builder = class_exists( '\Elementor\Plugin', false ) || defined( 'ELEMENTOR_VERSION' );
		return array_merge( self::CHANGE_TOOLS, self::CONTENT_TOOLS, $builder ? self::BUILDER_TOOLS : array() );
	}

	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'elementor/mcp/server/tools', array( __CLASS__, 'server_tools' ) );
		if ( class_exists( 'Digitalisimo_AI_Site_Settings' ) ) {
			// Su tarjeta y las reglas de direcciones pendientes se enganchan en cada petición, no sólo al registrar Abilities.
			Digitalisimo_AI_Site_Settings::init();
		}
		foreach ( self::change_tools() as $class ) {
			if ( class_exists( $class ) ) {
				// Su tarjeta y la clase de cada acción, en cada petición (no sólo cuando se registran las Abilities).
				$class::hooks();
			}
		}
		foreach ( self::ADMIN_TOOLS as $class ) {
			if ( class_exists( $class ) && $class::available() ) {
				$class::hooks();
			}
		}
	}

	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) || ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CATEGORY ) ) ) {
			return;
		}
		wp_register_ability_category( self::CATEGORY, array( 'label' => 'DIGITALÍSIMO IA Tools', 'description' => 'El Asistente IA del escritorio de WordPress de este sitio.' ) );
	}

	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		if ( ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( self::NAME ) ) {
			wp_register_ability( self::NAME, self::definition() );
		}
		if ( class_exists( 'Digitalisimo_AI_Site_Reader' ) ) {
			Digitalisimo_AI_Site_Reader::register();
		}
		if ( class_exists( 'Digitalisimo_AI_Post_Terms' ) ) {
			Digitalisimo_AI_Post_Terms::register();
		}
		if ( class_exists( 'Digitalisimo_AI_Site_Settings' ) ) {
			Digitalisimo_AI_Site_Settings::register();
		}
		if ( class_exists( 'Digitalisimo_AI_Comments' ) ) {
			Digitalisimo_AI_Comments::register();
		}
		foreach ( array( 'Digitalisimo_AI_Users', 'Digitalisimo_AI_Plugins', 'Digitalisimo_AI_Assistant_Review' ) as $class ) {
			if ( class_exists( $class ) ) {
				$class::register();
			}
		}
		foreach ( self::change_tools() as $class ) {
			if ( class_exists( $class ) ) {
				$class::register();
			}
		}
		foreach ( self::ADMIN_TOOLS as $class ) {
			if ( class_exists( $class ) && $class::available() ) {
				$class::register();
			}
		}
	}

	public static function definition() {
		return array(
			'label'               => 'Abrir el Asistente IA',
			'description'         => 'Devuelve el enlace del Asistente IA del escritorio de WordPress de este sitio para abrirlo en el navegador con la sesión de la persona. Con new_conversation empieza una conversación nueva; con message deja ese texto escrito en el cuadro del Asistente (la persona lo revisa y lo envía: nunca se envía solo). No cambia nada del sitio.',
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'default'              => array(),
				'properties'           => array(
					'new_conversation' => array( 'type' => 'boolean', 'description' => 'Abrir con una conversación nueva (por defecto, la última).' ),
					'message'          => array( 'type' => 'string', 'maxLength' => Digitalisimo_AI_Assistant::MAX_PREFILL, 'description' => 'Mensaje inicial que queda escrito, sin enviar (abre una conversación nueva).' ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'url'               => array( 'type' => 'string' ),
					'site'              => array( 'type' => 'string' ),
					'new_conversation'  => array( 'type' => 'boolean' ),
					'message_prefilled' => array( 'type' => 'boolean' ),
					'note'              => array( 'type' => 'string' ),
				),
			),
			'execute_callback'    => array( __CLASS__, 'execute' ),
			'permission_callback' => array( __CLASS__, 'permission' ),
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			),
		);
	}

	public static function permission( $input = null ) {
		return is_user_logged_in() && current_user_can( Digitalisimo_AI_Assistant::cap() );
	}

	public static function execute( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$message = Digitalisimo_AI_Assistant_Tools::clip( trim( sanitize_textarea_field( (string) ( $input['message'] ?? '' ) ) ), Digitalisimo_AI_Assistant::MAX_PREFILL );
		$new     = ! empty( $input['new_conversation'] ) || '' !== $message;
		$args    = array( 'page' => Digitalisimo_AI_Assistant::PAGE );
		if ( $new ) {
			$args['new'] = '1';
		}
		if ( '' !== $message ) {
			$args['prompt'] = rawurlencode( $message );
		}
		return array(
			'url'               => add_query_arg( $args, admin_url( 'admin.php' ) ),
			'site'              => home_url( '/' ),
			'new_conversation'  => $new,
			'message_prefilled' => '' !== $message,
			'note'              => '' !== $message ? 'Abre el enlace con tu sesión de WordPress: el mensaje queda escrito en el Asistente, sin enviarse.' : 'Abre el enlace con tu sesión de WordPress.',
		);
	}

	/** El servidor MCP de DIGITALÍSIMO Elements la ofrece junto a las suyas. */
	public static function server_tools( $tools ) {
		$tools = is_array( $tools ) ? $tools : array();
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return $tools;
		}
		$names = array( self::NAME );
		if ( class_exists( 'Digitalisimo_AI_Site_Reader' ) ) {
			$names[] = Digitalisimo_AI_Site_Reader::READ_TEXT;
			$names[] = Digitalisimo_AI_Site_Reader::CONTACT;
		}
		if ( class_exists( 'Digitalisimo_AI_Post_Terms' ) ) {
			$names[] = Digitalisimo_AI_Post_Terms::NAME;
		}
		if ( class_exists( 'Digitalisimo_AI_Site_Settings' ) ) {
			$names[] = Digitalisimo_AI_Site_Settings::NAME;
		}
		if ( class_exists( 'Digitalisimo_AI_Comments' ) ) {
			$names[] = Digitalisimo_AI_Comments::NAME;
		}
		foreach ( array( 'Digitalisimo_AI_Users', 'Digitalisimo_AI_Plugins', 'Digitalisimo_AI_Assistant_Review' ) as $class ) {
			if ( class_exists( $class ) ) {
				$names[] = $class::NAME;
			}
		}
		foreach ( self::change_tools() as $class ) {
			if ( class_exists( $class ) ) {
				$names[] = $class::NAME;
			}
		}
		foreach ( self::ADMIN_TOOLS as $class ) {
			if ( class_exists( $class ) && $class::available() ) {
				$names[] = $class::NAME;
			}
		}
		foreach ( $names as $name ) {
			if ( ! in_array( $name, $tools, true ) ) {
				$tools[] = $name;
			}
		}
		return $tools;
	}
}
