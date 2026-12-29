<?php
defined( 'ABSPATH' ) || exit;

/**
 * El perfil del negocio (docs/ASSISTANT.md, «Sitio desde cero»): lo que la persona escribe en el asistente de sitio
 * —nombre, giro, ciudad, contacto, horario, redes, logo, colores, tipografías, imágenes, qué quiere y el tono— guardado
 * una sola vez por sitio para que lo usen el constructor del sitio, el Asistente IA (sus instrucciones) y DIGITALÍSIMO
 * SEO (nombre, logo, imagen social, negocio local y perfiles: seo_sync()).
 *
 * - Opción del sitio `digitalisimo_ai_site_profile`, sin carga automática; en una red, la tabla de cada sitio (nunca
 *   opciones de red: el sitio es de ese negocio).
 * - Todo se sanea al guardar: textos con sanitize_text_field(), correo con is_email(), teléfonos sólo con dígitos,
 *   redes sólo https a su propio dominio, colores #rrggbb, imágenes sólo adjuntos de imagen de ESTA biblioteca (nunca
 *   una URL de otro sitio).
 * - Lo único obligatorio para construir es el nombre y el giro (missing()); lo demás tiene valor sugerido o se omite.
 */
final class Digitalisimo_AI_Site_Profile {
	const OPTION = 'digitalisimo_ai_site_profile';

	const SITE_TYPES = array(
		'info'     => 'Sitio informativo',
		'store'    => 'Tienda en línea',
		'services' => 'Citas y servicios',
		'landing'  => 'Página de venta',
	);

	/**
	 * Qué tipo de sitio es (primer paso): cada uno con sus giros, preguntas, recetas, tono y tipo para Google.
	 * Empresa (negocios y comercios), Personal (una persona) e Institución (organizaciones, escuelas y entidades públicas).
	 */
	const CLASSES = array(
		'empresa'        => array( 'Empresa', 'Negocios y comercios: servicios o productos, equipo, sucursales y horario.' ),
		'personal'       => array( 'Personal', 'Una persona: profesional independiente, blog, portafolio o conferencias.' ),
		'institucion'    => array( 'Institución', 'Organizaciones sin fines de lucro, escuelas y entidades públicas.' ),
	);

	const TONES = array(
		'cercano'     => 'Cercano y amable',
		'profesional' => 'Profesional y serio',
		'alegre'      => 'Alegre y con energía',
		'elegante'    => 'Elegante',
	);

	/**
	 * Qué tan completo sale el sitio (`nivel`; en pantalla, «¿Qué tan completo quieres tu sitio?»). Nunca se dice
	 * «extensión» a la persona. Cada nivel: nombre, frase, qué incluye y el ícono de su tarjeta.
	 */
	const LEVELS = array(
		'esencial'  => array( 'Esencial', 'Lo indispensable para estar en línea rápido.', 'Unas 4 o 5 páginas (Inicio, Servicios, Conócenos y Contacto), 3 o 4 secciones por página y textos breves.', 'bolt' ),
		'completo'  => array( 'Completo', 'Un sitio que vende: cada página guía a tu cliente hasta contactarte.', 'De 6 a 9 páginas según tu giro y de 6 a 8 secciones por página. Inicio y Servicios como página de venta: promesa, para quién es, beneficios, cómo funciona, oferta, preguntas, llamados a la acción y contacto.', 'star' ),
		'detallado' => array( 'Detallado', 'Toda la información para resolver dudas y aparecer en los buscadores.', 'De 10 a 14 páginas: una por cada servicio, galería, preguntas amplias, aviso de privacidad y 3 artículos para tu blog; de 8 a 12 secciones por página y textos largos con subtítulos.', 'book' ),
	);
	const LEVEL_ORDER = array( 'esencial', 'completo', 'detallado' );

	/** El nivel del sitio (o de una página, si se amplió sólo ésa). */
	public static function level( array $p, $page = '' ) {
		$level = isset( self::LEVELS[ (string) ( $p['nivel'] ?? '' ) ] ) ? (string) $p['nivel'] : 'completo';
		if ( '' !== $page && isset( self::LEVELS[ (string) ( $p['page_levels'][ $page ] ?? '' ) ] ) && array_search( $p['page_levels'][ $page ], self::LEVEL_ORDER, true ) > array_search( $level, self::LEVEL_ORDER, true ) ) {
			return (string) $p['page_levels'][ $page ];
		}
		return $level;
	}

	/** El siguiente nivel («Ampliar sitio web»), o '' si ya es el más completo. */
	public static function next_level( $level ) {
		$i = array_search( $level, self::LEVEL_ORDER, true );
		return false !== $i && isset( self::LEVEL_ORDER[ $i + 1 ] ) ? self::LEVEL_ORDER[ $i + 1 ] : '';
	}

	/** El nombre que se ve de una página (las de cada servicio llevan el nombre del servicio). */
	public static function page_label( $key, array $p ) {
		if ( 0 === strpos( (string) $key, 'servicio-' ) ) {
			return (string) ( $p['offers'][ (int) substr( $key, 9 ) - 1 ] ?? 'Servicio' );
		}
		if ( 'nosotros' === $key && 'personal' === self::clase( $p ) ) {
			return 'Sobre mí';
		}
		return 'inicio' === $key ? 'Inicio' : ( self::PAGES[ $key ] ?? (string) $key );
	}

	/** Páginas que se pueden pedir (la portada siempre va). */
	const PAGES = array(
		'inicio'    => 'Inicio',
		'tienda'    => 'Tienda',
		'servicios' => 'Servicios',
		'nosotros'  => 'Conócenos',
		'precios'   => 'Precios',
		'galeria'   => 'Galería',
		'citas'     => 'Agenda tu cita',
		'preguntas' => 'Preguntas frecuentes',
		'tramites'  => 'Trámites y servicios',
		'programas' => 'Programas',
		'transparencia' => 'Transparencia',
		'noticias'  => 'Noticias y comunicados',
		'convocatorias' => 'Convocatorias',
		'agenda'    => 'Agenda',
		'blog'      => 'Blog',
		'proyectos' => 'Proyectos',
		'admisiones' => 'Admisiones',
		'donar'     => 'Cómo ayudar',
		'contacto'  => 'Contacto',
		'politicas' => 'Aviso de privacidad',
		'mapa'      => 'Mapa del sitio',
	);

	/** Redes con un campo cada una (como Social_Profiles de SEO) y el dominio que se acepta. */
	const SOCIAL = array(
		'facebook'        => array( 'Facebook', '/(^|\.)facebook\.com$|(^|\.)fb\.com$/' ),
		'instagram'       => array( 'Instagram', '/(^|\.)instagram\.com$/' ),
		'tiktok'          => array( 'TikTok', '/(^|\.)tiktok\.com$/' ),
		'youtube'         => array( 'YouTube', '/(^|\.)youtube\.com$|^youtu\.be$/' ),
		'x'               => array( 'X', '/(^|\.)x\.com$|(^|\.)twitter\.com$/' ),
		'linkedin'        => array( 'LinkedIn', '/(^|\.)linkedin\.com$/' ),
		'google_business' => array( 'Google (tu negocio)', '/^((maps|business)\.)?google\.(com|[a-z]{2}|com?\.[a-z]{2})$|^g\.page$|^maps\.app\.goo\.gl$|^goo\.gl$|^share\.google$/' ),
	);

	const DAYS = array( 'mon' => 'Lunes', 'tue' => 'Martes', 'wed' => 'Miércoles', 'thu' => 'Jueves', 'fri' => 'Viernes', 'sat' => 'Sábado', 'sun' => 'Domingo' );

	/** Lada por país (los que más se usan; el resto, sin lada propia). */
	const COUNTRIES = array(
		'MX' => array( 'México', '+52', 'MXN' ),
		'US' => array( 'Estados Unidos', '+1', 'USD' ),
		'CO' => array( 'Colombia', '+57', 'COP' ),
		'AR' => array( 'Argentina', '+54', 'ARS' ),
		'CL' => array( 'Chile', '+56', 'CLP' ),
		'PE' => array( 'Perú', '+51', 'PEN' ),
		'ES' => array( 'España', '+34', 'EUR' ),
		'GT' => array( 'Guatemala', '+502', 'GTQ' ),
		'EC' => array( 'Ecuador', '+593', 'USD' ),
		'DO' => array( 'República Dominicana', '+1', 'DOP' ),
		'CR' => array( 'Costa Rica', '+506', 'CRC' ),
	);

	/**
	 * Los giros: etiqueta, tipo de sitio sugerido, páginas sugeridas, lo que suele ofrecer (sólo como sugerencia que la
	 * persona elige; nada se publica si no lo elige), el tipo de negocio para Google (schema.org) y el botón principal.
	 */
	public static function giros() {
		$g = array(
			'restaurante' => array( 'Restaurante o cafetería', 'info', array( 'nosotros', 'servicios', 'galeria', 'contacto' ), array( 'Desayunos', 'Comida corrida', 'Servicio a domicilio', 'Eventos y reservaciones' ), 'Restaurant', 'Quiero reservar' ),
			'salud'       => array( 'Consultorio médico', 'services', array( 'nosotros', 'servicios', 'citas', 'preguntas', 'contacto' ), array( 'Consulta general', 'Control de peso', 'Chequeo preventivo', 'Atención a domicilio' ), 'MedicalClinic', 'Quiero mi cita' ),
			'dental'      => array( 'Dentista', 'services', array( 'nosotros', 'servicios', 'citas', 'preguntas', 'contacto' ), array( 'Limpieza dental', 'Ortodoncia', 'Blanqueamiento', 'Urgencias dentales' ), 'Dentist', 'Quiero mi cita' ),
			'hogar'       => array( 'Plomería y servicios del hogar', 'services', array( 'servicios', 'galeria', 'preguntas', 'contacto' ), array( 'Reparación de fugas', 'Instalaciones', 'Mantenimiento', 'Servicio de urgencia' ), 'Plumber', 'Quiero cotizar' ),
			'taller'      => array( 'Taller mecánico', 'services', array( 'nosotros', 'servicios', 'galeria', 'contacto' ), array( 'Afinación', 'Frenos', 'Diagnóstico por computadora', 'Cambio de aceite' ), 'AutoRepair', 'Quiero cotizar' ),
			'belleza'     => array( 'Estética o salón de belleza', 'services', array( 'servicios', 'precios', 'galeria', 'citas', 'contacto' ), array( 'Corte y peinado', 'Color', 'Uñas', 'Maquillaje' ), 'BeautySalon', 'Quiero mi cita' ),
			'ropa'        => array( 'Tienda de ropa y accesorios', 'store', array( 'tienda', 'nosotros', 'preguntas', 'contacto' ), array( 'Ropa de dama', 'Ropa de caballero', 'Accesorios', 'Calzado' ), 'ClothingStore', 'Quiero comprar' ),
			'ferreteria'  => array( 'Ferretería o materiales', 'store', array( 'tienda', 'nosotros', 'contacto' ), array( 'Herramientas', 'Material eléctrico', 'Plomería', 'Pinturas' ), 'HardwareStore', 'Quiero comprar' ),
			'escuela'     => array( 'Escuela o cursos', 'services', array( 'nosotros', 'servicios', 'precios', 'preguntas', 'contacto' ), array( 'Cursos presenciales', 'Cursos en línea', 'Clases particulares', 'Talleres' ), 'EducationalOrganization', 'Quiero inscribirme' ),
			'inmobiliaria' => array( 'Inmobiliaria', 'info', array( 'nosotros', 'servicios', 'galeria', 'contacto' ), array( 'Venta de casas', 'Renta', 'Avalúos', 'Asesoría de crédito' ), 'RealEstateAgent', 'Quiero más información' ),
			'gimnasio'    => array( 'Gimnasio', 'services', array( 'servicios', 'precios', 'galeria', 'contacto' ), array( 'Pesas', 'Clases grupales', 'Entrenamiento personal', 'Nutrición' ), 'ExerciseGym', 'Quiero inscribirme' ),
			'veterinaria' => array( 'Veterinaria', 'services', array( 'servicios', 'citas', 'preguntas', 'contacto' ), array( 'Consulta', 'Vacunas', 'Estética canina', 'Cirugía' ), 'VeterinaryCare', 'Quiero mi cita' ),
			'hotel'       => array( 'Hotel u hospedaje', 'info', array( 'nosotros', 'galeria', 'precios', 'contacto' ), array( 'Habitaciones', 'Desayuno incluido', 'Estacionamiento', 'Eventos' ), 'Hotel', 'Quiero reservar' ),
			'abogado'     => array( 'Abogado o despacho', 'services', array( 'nosotros', 'servicios', 'preguntas', 'contacto' ), array( 'Asesoría legal', 'Derecho familiar', 'Derecho laboral', 'Trámites' ), 'LegalService', 'Quiero asesoría' ),
			'agencia'     => array( 'Agencia o consultoría', 'info', array( 'nosotros', 'servicios', 'contacto' ), array( 'Asesoría', 'Diseño', 'Marketing', 'Capacitación' ), 'ProfessionalService', 'Quiero cotizar' ),
			'contable'    => array( 'Contador o despacho contable', 'services', array( 'nosotros', 'servicios', 'preguntas', 'contacto' ), array( 'Contabilidad mensual', 'Declaraciones', 'Nómina', 'Facturación' ), 'AccountingService', 'Quiero asesoría' ),
			'construccion' => array( 'Construcción o remodelación', 'services', array( 'nosotros', 'servicios', 'galeria', 'contacto' ), array( 'Construcción', 'Remodelación', 'Acabados', 'Impermeabilización' ), 'HomeAndConstructionBusiness', 'Quiero cotizar' ),
			'industria'   => array( 'Industria o manufactura', 'info', array( 'nosotros', 'servicios', 'galeria', 'contacto' ), array( 'Fabricación', 'Maquinados', 'Mantenimiento industrial', 'Venta a empresas' ), 'LocalBusiness', 'Quiero cotizar' ),
			'tienda'      => array( 'Tienda o comercio', 'store', array( 'tienda', 'nosotros', 'contacto' ), array( 'Productos de temporada', 'Ofertas', 'Envíos', 'Pedidos especiales' ), 'Store', 'Quiero comprar' ),
			'tecnologia'  => array( 'Tecnología o software', 'info', array( 'nosotros', 'servicios', 'preguntas', 'contacto' ), array( 'Desarrollo de software', 'Soporte técnico', 'Redes', 'Consultoría' ), 'ProfessionalService', 'Quiero cotizar' ),
			'turismo'     => array( 'Turismo o agencia de viajes', 'info', array( 'nosotros', 'servicios', 'galeria', 'contacto' ), array( 'Paquetes', 'Tours', 'Reservaciones', 'Viajes de grupo' ), 'TravelAgency', 'Quiero reservar' ),
			'otro'        => array( 'Otro', 'info', array( 'nosotros', 'servicios', 'contacto' ), array(), 'LocalBusiness', 'Quiero más información' ),
			// Personal.
			'independiente' => array( 'Profesional independiente', 'services', array( 'nosotros', 'servicios', 'citas', 'contacto' ), array( 'Consultoría', 'Asesoría', 'Sesiones en línea', 'Talleres' ), 'Person', 'Quiero agendar' ),
			'blog'        => array( 'Blog', 'info', array( 'nosotros', 'blog', 'contacto' ), array( 'Artículos', 'Guías', 'Recursos', 'Boletín' ), 'Person', 'Quiero leer más' ),
			'portafolio'  => array( 'Proyecto personal o portafolio', 'info', array( 'nosotros', 'proyectos', 'contacto' ), array( 'Proyectos', 'Diseño', 'Desarrollo', 'Colaboraciones' ), 'Person', 'Quiero colaborar' ),
			'conferencista' => array( 'Creador de contenido o conferencista', 'info', array( 'nosotros', 'servicios', 'galeria', 'contacto' ), array( 'Conferencias', 'Talleres', 'Colaboraciones con marcas', 'Entrevistas' ), 'Person', 'Quiero contratarte' ),
			// Institución.
			'entidad'     => array( 'Entidad pública (municipio, dependencia u organismo)', 'info', array( 'nosotros', 'tramites', 'transparencia', 'noticias', 'convocatorias', 'contacto' ), array( 'Pago de predial', 'Licencias', 'Constancias', 'Atención ciudadana' ), 'GovernmentOrganization', 'Quiero hacer un trámite' ),
			'ong'         => array( 'Asociación u organización sin fines de lucro', 'info', array( 'nosotros', 'servicios', 'donar', 'contacto' ), array( 'Programas', 'Voluntariado', 'Donaciones', 'Alianzas' ), 'NGO', 'Quiero ayudar' ),
		);
		// El tipo de sitio de cada giro (Empresa si no se dice otro).
		$class = array( 'independiente' => 'personal', 'blog' => 'personal', 'portafolio' => 'personal', 'conferencista' => 'personal', 'ong' => 'institucion', 'escuela' => 'institucion', 'entidad' => 'institucion' );
		$g['escuela'] = array( 'Escuela o institución educativa', 'services', array( 'nosotros', 'servicios', 'admisiones', 'galeria', 'contacto' ), array( 'Preescolar', 'Primaria', 'Secundaria', 'Cursos' ), 'EducationalOrganization', 'Quiero informes' );
		$out = array();
		foreach ( $g as $key => $row ) {
			$out[ $key ] = array( 'label' => $row[0], 'type' => $row[1], 'pages' => $row[2], 'offers' => $row[3], 'schema' => $row[4], 'cta' => $row[5], 'clase' => $class[ $key ] ?? 'empresa' );
		}
		return (array) apply_filters( 'digitalisimo_ai_site_giros', $out );
	}

	/** Los pares de tipografías que se ofrecen (títulos, texto), por tono. */
	const FONTS = array(
		'cercano'     => array( 'Poppins', 'Open Sans' ),
		'profesional' => array( 'Montserrat', 'Roboto' ),
		'alegre'      => array( 'Nunito', 'Nunito' ),
		'elegante'    => array( 'Playfair Display', 'Lato' ),
	);

	/** Paletas de respaldo (sin logo), por tono: primario, secundario, acento, texto. */
	const PALETTES = array(
		'cercano'     => array( '#1E6FD9', '#0F2D52', '#F2A20C', '#1F2933' ),
		'profesional' => array( '#0F3D5C', '#16222E', '#2A9D8F', '#1F2933' ),
		'alegre'      => array( '#E63E6D', '#2B2D42', '#FFB703', '#1F2933' ),
		'elegante'    => array( '#1C1C1C', '#5C4B3B', '#B08D57', '#1C1C1C' ),
	);

	public static function defaults() {
		return array(
			'name'      => '',
			'site_name' => '',
			'tagline'   => '',
			'giro'      => '',
			'giro_text' => '',
			'clase'     => '',
			'sells_online' => 0,
			'portrait'  => 0,
			'achievements' => array(),
			'impact'    => array(),
			'donate_url' => '',
			'about'     => '',
			'offers'    => array(),
			'city'      => '',
			'region'    => '',
			'country'   => 'MX',
			'address'   => '',
			'postal'    => '',
			'phone'     => '',
			'whatsapp'  => '',
			'email'     => '',
			'hours'     => array(),
			'social'    => array(),
			'logo'      => 0,
			'logos'     => array(),
			'found_logos' => array(),
			'maps_url'  => '',
			'maps_place' => '',
			'colors'    => array(),
			'fonts'     => array(),
			'images'    => array(),
			'site_type' => '',
			'pages'     => array(),
			'tone'      => 'cercano',
			'testimonials' => array(),
			'guarantee' => '',
			'nivel'     => 'completo',
			'page_levels' => array(),
			'team'      => array(),
			'updated'   => 0,
		);
	}

	public static function get() {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/** Guarda (combinando con lo guardado: sólo cambia lo que llega) y devuelve el perfil saneado. */
	public static function save( array $input ) {
		$old = self::get();
		// La dirección de Maps se resuelve una sola vez, al cambiar (nunca al pintar el sitio).
		if ( array_key_exists( 'maps_url', $input ) && self::maps_url( $input['maps_url'] ) !== (string) $old['maps_url'] ) {
			$input['maps_place'] = self::resolve_maps( $input['maps_url'] );
		}
		$profile            = self::sanitize( array_merge( $old, $input ) );
		$profile['updated'] = time();
		// Con logo y sin colores elegidos, los colores del logo (regla «colores sólo de la paleta de la marca»), no los
		// de base del tono.
		// En un sitio que ya tiene colores propios mandan los del sitio (Site_Look), no los del logo recién subido.
		if ( $profile['logo'] && ! $profile['colors'] && ! ( class_exists( 'Digitalisimo_AI_Site_Look' ) && Digitalisimo_AI_Site_Look::brand_colors() ) ) {
			$palettes = self::palettes_from( self::logo_colors( $profile['logo'] ) );
			if ( $palettes ) {
				$profile['colors'] = array_intersect_key( $palettes[0], array_flip( array( 'primary', 'secondary', 'accent', 'text' ) ) );
			}
		}
		update_option( self::OPTION, $profile, false );
		do_action( 'digitalisimo_ai_site_profile_saved', $profile );
		return $profile;
	}

	/** Lo obligatorio que falta para construir (nombre y giro), en palabras de la persona. */
	public static function missing( array $p ) {
		$out = array();
		if ( '' === trim( (string) ( $p['name'] ?? '' ) ) ) {
			$out[] = 'el nombre de tu negocio';
		}
		if ( '' === (string) ( $p['giro'] ?? '' ) ) {
			$out[] = 'a qué se dedica';
		}
		return $out;
	}

	public static function sanitize( array $in ) {
		$p     = self::defaults();
		$text  = function ( $v, $max ) {
			$v = is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
			return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
		};
		$giros = self::giros();

		$p['name']      = $text( $in['name'] ?? '', 80 );
		$p['giro']      = isset( $giros[ (string) ( $in['giro'] ?? '' ) ] ) ? (string) $in['giro'] : '';
		$p['giro_text'] = $text( $in['giro_text'] ?? '', 80 );
		$p['site_name'] = $text( $in['site_name'] ?? '', 80 );
		$p['clase']     = isset( self::CLASSES[ (string) ( $in['clase'] ?? '' ) ] ) ? (string) $in['clase'] : (string) ( $giros[ $p['giro'] ]['clase'] ?? '' );
		$p['sells_online'] = ! empty( $in['sells_online'] ) ? 1 : 0;
		// La foto de la persona (sitio personal): SÍ va en secciones (el logo nunca).
		$p['portrait']  = self::image_id( $in['portrait'] ?? 0 );
		$ach            = $in['achievements'] ?? '';
		$lines          = is_array( $ach ) ? $ach : preg_split( '/[\r\n]+/', is_scalar( $ach ) ? (string) $ach : '' );
		foreach ( $lines as $line ) {
			$line = $text( $line, 120 );
			if ( '' !== $line && count( $p['achievements'] ) < 8 ) {
				$p['achievements'][] = $line;
			}
		}
		// Impacto (institución): «número — qué», sólo lo que escribió la persona.
		$p['impact']    = self::pairs( $in['impact'] ?? array(), 'number', 'text', 20, 80, 4 );
		$donate         = $in['donate_url'] ?? '';
		$donate         = trim( is_scalar( $donate ) ? (string) $donate : '' );
		$p['donate_url'] = 0 === stripos( $donate, 'https://' ) && wp_parse_url( $donate, PHP_URL_HOST ) ? esc_url_raw( $donate ) : '';
		$p['maps_url']  = self::maps_url( $in['maps_url'] ?? '' );
		// El lugar resuelto del enlace de Maps («lat,lng» o el nombre): sólo letras, números y lo de unas coordenadas.
		$place          = $in['maps_place'] ?? '';
		$place          = is_scalar( $place ) ? (string) $place : '';
		$p['maps_place'] = '' !== $p['maps_url'] ? mb_substr( (string) preg_replace( '/[^\p{L}\p{N} ,.\-#&\'+]/u', '', sanitize_text_field( $place ) ), 0, 160 ) : '';
		$p['tagline']   = $text( $in['tagline'] ?? '', 160 );
		$about          = $in['about'] ?? '';
		$about          = is_scalar( $about ) ? sanitize_textarea_field( (string) $about ) : '';
		$p['about']     = function_exists( 'mb_substr' ) ? mb_substr( $about, 0, 600 ) : substr( $about, 0, 600 );
		$offers         = $in['offers'] ?? array();
		$offers         = is_array( $offers ) ? $offers : preg_split( '/[\r\n]+/', is_scalar( $offers ) ? (string) $offers : '' );
		foreach ( $offers as $offer ) {
			$offer = $text( $offer, 60 );
			if ( '' !== $offer && ! in_array( $offer, $p['offers'], true ) && count( $p['offers'] ) < 8 ) {
				$p['offers'][] = $offer;
			}
		}
		$p['city']    = $text( $in['city'] ?? '', 60 );
		$p['region']  = $text( $in['region'] ?? '', 60 );
		$country      = strtoupper( (string) ( $in['country'] ?? 'MX' ) );
		$p['country'] = preg_match( '/^[A-Z]{2}$/', $country ) ? $country : 'MX';
		$p['address'] = $text( $in['address'] ?? '', 160 );
		$p['postal']  = preg_replace( '/[^0-9A-Za-z -]/', '', $text( $in['postal'] ?? '', 12 ) );
		$p['phone']   = self::digits( $in['phone'] ?? '' );
		$p['whatsapp'] = self::digits( $in['whatsapp'] ?? '' );
		$email        = $in['email'] ?? '';
		$email        = sanitize_text_field( is_scalar( $email ) ? (string) $email : '' );
		$p['email']   = '' !== $email && is_email( $email ) && ! ( class_exists( 'Digitalisimo_AI_Users' ) && Digitalisimo_AI_Users::is_masked( $email ) ) ? $email : '';
		$p['hours']   = self::sanitize_hours( $in['hours'] ?? array() );
		foreach ( self::SOCIAL as $key => $row ) {
			$url = self::social_url( $in['social'][ $key ] ?? '', $row[1] );
			if ( '' !== $url ) {
				$p['social'][ $key ] = $url;
			}
		}
		$p['logo'] = self::image_id( $in['logo'] ?? 0 );
		foreach ( array( 'primary', 'secondary', 'accent', 'text' ) as $role ) {
			$color = self::color( $in['colors'][ $role ] ?? '' );
			if ( '' !== $color ) {
				$p['colors'][ $role ] = $color;
			}
		}
		foreach ( array( 'headings', 'body' ) as $role ) {
			$font = $in['fonts'][ $role ] ?? '';
			$font = preg_replace( '/[^A-Za-z0-9 ]/', '', is_scalar( $font ) ? (string) $font : '' );
			if ( '' !== trim( $font ) ) {
				$p['fonts'][ $role ] = substr( trim( $font ), 0, 40 );
			}
		}
		// Logos (encabezado, pie, icono del sitio y datos para Google) aparte de las fotos y materiales del negocio (las
		// únicas que van en secciones). Un logo que llegó entre las fotos (el mismo archivo, «logo» o «icono» en el
		// nombre, SVG, o una imagen con transparencia de pocas dimensiones) pasa a los logos: nunca va en una sección.
		foreach ( array_merge( array( $p['logo'] ), (array) ( $in['logos'] ?? array() ) ) as $id ) {
			$id = self::image_id( $id );
			if ( $id && ! in_array( $id, $p['logos'], true ) && count( $p['logos'] ) < 6 ) {
				$p['logos'][] = $id;
			}
		}
		foreach ( (array) ( $in['images'] ?? array() ) as $id ) {
			$id = self::image_id( $id );
			if ( ! $id || in_array( $id, $p['images'], true ) || in_array( $id, $p['logos'], true ) ) {
				continue;
			}
			if ( self::looks_like_logo( $id, $p['logos'] ) ) {
				// Detectado entre las fotos: nunca va en secciones, pero tampoco se elige como logo (sólo lo que la
				// persona subió en el paso del logo).
				if ( ! in_array( $id, $p['found_logos'], true ) && count( $p['found_logos'] ) < 12 ) {
					$p['found_logos'][] = $id;
				}
				continue;
			}
			if ( count( $p['images'] ) < 24 ) {
				$p['images'][] = $id;
			}
		}
		// Sin logo, sólo se toma como logo uno que la persona subió como logo (nunca uno detectado entre las fotos).
		if ( ! $p['logo'] ) {
			foreach ( (array) ( $in['logos'] ?? array() ) as $given ) {
				$given = self::image_id( $given );
				if ( $given && in_array( $given, $p['logos'], true ) ) {
					$p['logo'] = $given;
					break;
				}
			}
		}
		$p['site_type'] = isset( self::SITE_TYPES[ (string) ( $in['site_type'] ?? '' ) ] ) ? (string) $in['site_type'] : '';
		foreach ( (array) ( $in['pages'] ?? array() ) as $page ) {
			if ( is_string( $page ) && isset( self::PAGES[ $page ] ) && 'inicio' !== $page && ! in_array( $page, $p['pages'], true ) ) {
				$p['pages'][] = $page;
			}
		}
		$p['tone']    = isset( self::TONES[ (string) ( $in['tone'] ?? '' ) ] ) ? (string) $in['tone'] : 'cercano';
		// Testimonios y equipo: sólo lo que escribió la persona (nunca los escribe la IA). Cada línea «texto — nombre» o
		// «nombre — puesto», o la lista ya armada.
		$p['testimonials'] = self::pairs( $in['testimonials'] ?? array(), 'text', 'name', 300, 60, 6 );
		$p['team']         = self::pairs( $in['team'] ?? array(), 'name', 'role', 60, 60, 8 );
		// La garantía o compromiso SÓLO si la persona la escribe (nunca la inventa la IA).
		$p['guarantee'] = $text( $in['guarantee'] ?? '', 300 );
		$p['nivel']     = isset( self::LEVELS[ (string) ( $in['nivel'] ?? '' ) ] ) ? (string) $in['nivel'] : 'completo';
		foreach ( (array) ( $in['page_levels'] ?? array() ) as $page => $lvl ) {
			if ( is_string( $page ) && preg_match( '/^[a-z0-9-]{2,20}$/', $page ) && isset( self::LEVELS[ (string) $lvl ] ) ) {
				$p['page_levels'][ $page ] = (string) $lvl;
			}
		}
		$p['updated'] = (int) ( $in['updated'] ?? 0 );
		return $p;
	}

	/** Pares escritos por la persona (testimonios o equipo): «primero — segundo» por línea, o una lista. */
	private static function pairs( $in, $a, $b, $max_a, $max_b, $limit ) {
		$rows = is_array( $in ) ? $in : preg_split( '/[\r\n]+/', is_scalar( $in ) ? (string) $in : '' );
		$out  = array();
		$cut  = function ( $v, $max ) {
			$v = sanitize_text_field( is_scalar( $v ) ? (string) $v : '' );
			$v = function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
			return trim( (string) preg_replace( '/^[\s\-—–|"“”«»]+|[\s\-—–|"“”«»]+$/u', '', $v ) );
		};
		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				$first  = $cut( $row[ $a ] ?? '', $max_a );
				$second = $cut( $row[ $b ] ?? '', $max_b );
			} else {
				$parts  = preg_split( '/\s+[—–-]\s+|\s*\|\s*/u', (string) $row, 2 );
				$first  = $cut( $parts[0] ?? '', $max_a );
				$second = $cut( $parts[1] ?? '', $max_b );
			}
			if ( '' !== $first && '' !== $second && count( $out ) < $limit ) {
				$out[] = array( $a => $first, $b => $second );
			}
		}
		return $out;
	}

	private static function digits( $v ) {
		$v = preg_replace( '/\D+/', '', is_scalar( $v ) ? (string) $v : '' );
		return strlen( $v ) >= 7 && strlen( $v ) <= 15 ? $v : '';
	}

	/** Sólo https al dominio de esa red; sin usuario ni contraseña en la dirección. */
	private static function social_url( $url, $pattern ) {
		$url = trim( is_scalar( $url ) ? (string) $url : '' );
		if ( '' === $url ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . $url;
		}
		$parts = wp_parse_url( $url );
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		if ( ! is_array( $parts ) || '' === $host || isset( $parts['user'] ) || isset( $parts['pass'] ) || ! preg_match( $pattern, preg_replace( '/^www\./', '', $host ) ) ) {
			return '';
		}
		return esc_url_raw( 'https://' . $host . ( $parts['path'] ?? '' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ) );
	}

	/**
	 * Un color en #RRGGBB, o '' si no es un color (o es transparente). Lee lo que guardan el kit y las páginas: #RGB,
	 * #RGBA, #RRGGBB, #RRGGBBAA, rgb()/rgba() y hsl()/hsla() (revisión del 2026-12-04: rgba y hsl daban «sin marca»).
	 */
	public static function color( $v ) {
		$v = strtolower( trim( is_scalar( $v ) ? (string) $v : '' ) );
		if ( preg_match( '/^#?([0-9a-f]{3,4})$/', $v, $m ) ) {
			$h = $m[1];
			$v = '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2] . ( isset( $h[3] ) ? $h[3] . $h[3] : '' );
		}
		if ( preg_match( '/^#?([0-9a-f]{6})([0-9a-f]{2})?$/', $v, $m ) ) {
			return isset( $m[2] ) && '00' === $m[2] ? '' : '#' . strtoupper( $m[1] );
		}
		$num = '\s*(-?[\d.]+)(%?)\s*';
		if ( preg_match( '/^rgba?\(' . $num . '[,\s]' . $num . '[,\s]' . $num . '(?:[,\/]' . $num . ')?\)$/', $v, $m ) ) {
			if ( isset( $m[7] ) && '' !== $m[7] && 0.0 === (float) $m[7] ) {
				return '';
			}
			$c = array();
			foreach ( array( 1, 3, 5 ) as $i ) {
				$c[] = (int) round( max( 0, min( 255, '%' === $m[ $i + 1 ] ? (float) $m[ $i ] * 2.55 : (float) $m[ $i ] ) ) );
			}
			return vsprintf( '#%02X%02X%02X', $c );
		}
		if ( preg_match( '/^hsla?\(' . $num . '(?:deg)?[,\s]' . $num . '[,\s]' . $num . '(?:[,\/]' . $num . ')?\)$/', $v, $m ) ) {
			if ( isset( $m[7] ) && '' !== $m[7] && 0.0 === (float) $m[7] ) {
				return '';
			}
			$h = fmod( fmod( (float) $m[1], 360 ) + 360, 360 ) / 360;
			$s = max( 0, min( 1, (float) $m[3] / 100 ) );
			$l = max( 0, min( 1, (float) $m[5] / 100 ) );
			$q = $l < 0.5 ? $l * ( 1 + $s ) : $l + $s - $l * $s;
			$p = 2 * $l - $q;
			$f = function ( $t ) use ( $p, $q ) {
				$t = $t < 0 ? $t + 1 : ( $t > 1 ? $t - 1 : $t );
				return $t < 1 / 6 ? $p + ( $q - $p ) * 6 * $t : ( $t < 1 / 2 ? $q : ( $t < 2 / 3 ? $p + ( $q - $p ) * ( 2 / 3 - $t ) * 6 : $p ) );
			};
			return sprintf( '#%02X%02X%02X', (int) round( $f( $h + 1 / 3 ) * 255 ), (int) round( $f( $h ) * 255 ), (int) round( $f( $h - 1 / 3 ) * 255 ) );
		}
		return '';
	}

	/** Un adjunto de imagen de ESTA biblioteca que la persona puede ver; 0 si no. */
	public static function image_id( $id ) {
		$id   = is_numeric( $id ) ? (int) $id : 0;
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || 'attachment' !== ( $post->post_type ?? '' ) || 0 !== strpos( (string) ( $post->post_mime_type ?? '' ), 'image/' ) ) {
			return 0;
		}
		return current_user_can( 'edit_post', $id ) || current_user_can( 'upload_files' ) ? $id : 0;
	}

	/**
	 * ¿Es un logo o un icono y no una foto? El mismo archivo que un logo, «logo», «icono», «isotipo» o «favicon» en el
	 * nombre, un SVG, o una imagen con transparencia de pocas dimensiones (una foto no trae fondo transparente).
	 */
	public static function looks_like_logo( $id, array $logos = array() ) {
		$post = get_post( (int) $id );
		if ( ! $post ) {
			return false;
		}
		$file = function_exists( 'get_attached_file' ) ? (string) get_attached_file( (int) $id ) : '';
		$name = strtolower( remove_accents( (string) $post->post_title . ' ' . basename( $file ) ) );
		$mime = (string) $post->post_mime_type;
		if ( 'image/svg+xml' === $mime ) {
			return true;
		}
		// Por el nombre sólo en formatos de logo (PNG, WebP, GIF): una foto JPG «fachada-con-logo» sigue siendo foto.
		if ( 'image/jpeg' !== $mime && preg_match( '/\b(logo|logotipo|isotipo|imagotipo|icono|icon|favicon|siteicon)\b/', str_replace( array( '_', '-', '.' ), ' ', $name ) ) ) {
			return true;
		}
		if ( '' !== $file && is_readable( $file ) ) {
			$hash = md5_file( $file );
			foreach ( $logos as $logo ) {
				$other = function_exists( 'get_attached_file' ) ? (string) get_attached_file( (int) $logo ) : '';
				if ( '' !== $other && is_readable( $other ) && md5_file( $other ) === $hash ) {
					return true;
				}
			}
			return self::transparent_small( $file );
		}
		return false;
	}

	/** Una imagen con transparencia y de pocas dimensiones (lo típico de un logo o un icono). */
	private static function transparent_small( $file ) {
		if ( ! function_exists( 'imagecreatefromstring' ) || filesize( $file ) > 4 * MB_IN_BYTES ) {
			return false;
		}
		$size = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $size || max( (int) $size[0], (int) $size[1] ) > 1600 ) {
			return false;
		}
		$img = @imagecreatefromstring( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! $img ) {
			return false;
		}
		$w      = imagesx( $img );
		$h      = imagesy( $img );
		$clear  = 0;
		$total  = 0;
		for ( $x = 0; $x < $w; $x += max( 1, (int) ( $w / 24 ) ) ) {
			for ( $y = 0; $y < $h; $y += max( 1, (int) ( $h / 24 ) ) ) {
				$total++;
				if ( ( ( imagecolorat( $img, $x, $y ) >> 24 ) & 0x7F ) > 100 ) {
					$clear++;
				}
			}
		}
		self::free( $img );
		return $total > 0 && $clear / $total > 0.15;
	}

	/** Lo claro de un logo (0 oscuro, 1 claro): la luminancia media de sus píxeles visibles; se guarda en el adjunto. */
	public static function logo_lightness( $id ) {
		$id    = (int) $id;
		$saved = get_post_meta( $id, '_digitalisimo_logo_light', true );
		if ( '' !== $saved && is_numeric( $saved ) ) {
			return (float) $saved;
		}
		$file = function_exists( 'get_attached_file' ) ? (string) get_attached_file( $id ) : '';
		$lum  = 0.2;
		if ( '' !== $file && is_readable( $file ) && function_exists( 'imagecreatefromstring' ) && filesize( $file ) < 8 * MB_IN_BYTES ) {
			$img = @imagecreatefromstring( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( $img ) {
				$sum = 0.0;
				$n   = 0;
				$w   = imagesx( $img );
				$h   = imagesy( $img );
				for ( $x = 0; $x < $w; $x += max( 1, (int) ( $w / 40 ) ) ) {
					for ( $y = 0; $y < $h; $y += max( 1, (int) ( $h / 40 ) ) ) {
						$c = imagecolorat( $img, $x, $y );
						if ( ( ( $c >> 24 ) & 0x7F ) > 80 ) {
							continue;
						}
						$hex = sprintf( '#%02X%02X%02X', ( $c >> 16 ) & 0xFF, ( $c >> 8 ) & 0xFF, $c & 0xFF );
						if ( '#FFFFFF' === $hex && ! imageistruecolor( $img ) ) {
							continue;
						}
						$sum += self::luminance( $hex );
						$n++;
					}
				}
				self::free( $img );
				$lum = $n ? $sum / $n : $lum;
			}
		}
		update_post_meta( $id, '_digitalisimo_logo_light', round( $lum, 3 ) );
		return $lum;
	}

	/**
	 * El logo para un fondo: el más ancho (horizontal) que contraste con ese fondo (oscuro sobre claro, claro sobre
	 * oscuro). `plate` dice si hace falta una placa blanca porque no hay versión clara para un fondo oscuro.
	 *
	 * @return array{id:int,plate:bool}
	 */
	public static function logo_for( array $p, $bg = '#FFFFFF' ) {
		$logos = array_values( array_unique( array_filter( array_map( 'intval', array_merge( array( (int) $p['logo'] ), (array) ( $p['logos'] ?? array() ) ) ) ) ) );
		if ( ! $logos ) {
			return array( 'id' => 0, 'plate' => false );
		}
		$dark_bg = self::luminance( self::color( $bg ) ? self::color( $bg ) : '#FFFFFF' ) < 0.4;
		$best    = 0;
		$score   = -INF;
		foreach ( $logos as $id ) {
			$meta  = function_exists( 'wp_get_attachment_metadata' ) ? (array) wp_get_attachment_metadata( $id ) : array();
			$wide  = ! empty( $meta['width'] ) && ! empty( $meta['height'] ) && $meta['width'] > $meta['height'] * 1.3 ? 1 : 0;
			$light = self::logo_lightness( $id );
			$fit   = $dark_bg ? $light : 1 - $light;
			$s     = $fit * 2 + $wide + ( $id === (int) $p['logo'] ? 0.1 : 0 );
			if ( $s > $score ) {
				$score = $s;
				$best  = $id;
			}
		}
		$light = self::logo_lightness( $best );
		return array( 'id' => $best, 'plate' => $dark_bg && $light < 0.5 );
	}

	/** Libera una imagen de GD (en PHP 8 se libera sola y imagedestroy() está obsoleta). */
	public static function free( $img ) {
		if ( PHP_VERSION_ID < 80000 && $img ) {
			imagedestroy( $img ); // phpcs:ignore PHPCompatibility
		}
	}

	/** El horario en el formato de DIGITALÍSIMO SEO Local: día => state (open|closed|always), from, to. */
	public static function sanitize_hours( $in ) {
		$out = array();
		if ( ! is_array( $in ) ) {
			return $out;
		}
		$time = function ( $t ) {
			return is_string( $t ) && preg_match( '/^([01][0-9]|2[0-3]):([0-5][0-9])$/', $t ) ? $t : '';
		};
		foreach ( self::DAYS as $day => $label ) {
			$row = is_array( $in[ $day ] ?? null ) ? $in[ $day ] : null;
			if ( ! $row ) {
				continue;
			}
			$state = in_array( $row['state'] ?? '', array( 'open', 'closed', 'always' ), true ) ? $row['state'] : 'closed';
			if ( 'open' === $state ) {
				$from = $time( $row['from'] ?? '' );
				$to   = $time( $row['to'] ?? '' );
				if ( '' === $from || '' === $to ) {
					continue;
				}
				$out[ $day ] = array( 'state' => 'open', 'from' => $from, 'to' => $to );
			} else {
				$out[ $day ] = array( 'state' => $state );
			}
		}
		return $out;
	}

	/** El horario en una o varias líneas llanas («Lunes a viernes: 9:00 a 18:00»), agrupando días seguidos iguales. */
	public static function hours_lines( array $hours ) {
		$lines = array();
		$keys  = array_keys( self::DAYS );
		$i     = 0;
		while ( $i < 7 ) {
			$day = $keys[ $i ];
			if ( ! isset( $hours[ $day ] ) ) {
				$i++;
				continue;
			}
			$sig = wp_json_encode( $hours[ $day ] );
			$j   = $i;
			while ( $j + 1 < 7 && isset( $hours[ $keys[ $j + 1 ] ] ) && wp_json_encode( $hours[ $keys[ $j + 1 ] ] ) === $sig ) {
				$j++;
			}
			$label = $i === $j ? self::DAYS[ $day ] : self::DAYS[ $day ] . ( $j === $i + 1 ? ' y ' : ' a ' ) . strtolower( self::DAYS[ $keys[ $j ] ] );
			$row   = $hours[ $day ];
			if ( 'always' === $row['state'] ) {
				$lines[] = $label . ': abierto las 24 horas';
			} elseif ( 'closed' === $row['state'] ) {
				$lines[] = $label . ': cerrado';
			} else {
				$lines[] = $label . ': ' . ltrim( $row['from'], '0' ) . ' a ' . ltrim( $row['to'], '0' );
			}
			$i = $j + 1;
		}
		return $lines;
	}

	/** Dominios de Google que se aceptan para la ficha del negocio en Maps. */
	const MAPS_HOSTS = '/^((maps|www)\.)?google\.(com|[a-z]{2}|com?\.[a-z]{2})$|^maps\.app\.goo\.gl$|^goo\.gl$|^g\.page$|^share\.google$/';

	/** La dirección de Google Maps del negocio: https y de Google (en google.* sólo /maps; en goo.gl sólo /maps); si no, ''. */
	public static function maps_url( $url ) {
		$url = trim( is_scalar( $url ) ? (string) $url : '' );
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		$path  = (string) ( $parts['path'] ?? '' );
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || ! preg_match( self::MAPS_HOSTS, $host ) ) {
			return '';
		}
		if ( preg_match( '/^(www\.)?google\./', $host ) && 0 !== strpos( $path, '/maps' ) ) {
			return '';
		}
		if ( 'goo.gl' === $host && 0 !== strpos( $path, '/maps' ) ) {
			return '';
		}
		return esc_url_raw( 'https://' . $host . $path . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ) );
	}

	/** El lugar dentro de una dirección larga de Maps: coordenadas (@lat,lng o !3d…!4d…) o el nombre de /place/. */
	public static function maps_place_of( $url ) {
		$url = rawurldecode( (string) $url );
		if ( preg_match( '/!3d(-?\d{1,3}\.\d+)!4d(-?\d{1,3}\.\d+)/', $url, $m ) || preg_match( '/@(-?\d{1,3}\.\d+),(-?\d{1,3}\.\d+)/', $url, $m ) ) {
			return $m[1] . ',' . $m[2];
		}
		if ( preg_match( '#/place/([^/@?]+)#', $url, $m ) ) {
			return trim( str_replace( '+', ' ', $m[1] ) );
		}
		$query = array();
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		return isset( $query['q'] ) && is_string( $query['q'] ) ? trim( $query['q'] ) : '';
	}

	/**
	 * Resuelve UNA vez en el servidor el enlace corto de Maps (maps.app.goo.gl, goo.gl/maps, g.page, share.google)
	 * siguiendo sus redirecciones (máximo 5 saltos, tiempo corto, sólo dominios de Google) y devuelve el lugar; '' si no
	 * se puede (el mapa usa entonces la dirección).
	 */
	public static function resolve_maps( $url ) {
		$url = self::maps_url( $url );
		for ( $i = 0; $i < 5 && '' !== $url; $i++ ) {
			$place = self::maps_place_of( $url );
			if ( '' !== $place ) {
				return $place;
			}
			if ( ! function_exists( 'wp_safe_remote_head' ) ) {
				return '';
			}
			$res = wp_safe_remote_head( $url, array( 'timeout' => 4, 'redirection' => 0 ) );
			if ( is_wp_error( $res ) ) {
				return '';
			}
			$next = function_exists( 'wp_remote_retrieve_header' ) ? (string) wp_remote_retrieve_header( $res, 'location' ) : (string) ( $res['headers']['location'] ?? '' );
			if ( '' === $next ) {
				return '';
			}
			$host = strtolower( (string) wp_parse_url( $next, PHP_URL_HOST ) );
			if ( 'https' !== strtolower( (string) wp_parse_url( $next, PHP_URL_SCHEME ) ) || ! preg_match( self::MAPS_HOSTS, $host ) ) {
				return '';
			}
			$url = $next;
		}
		return '';
	}

	/** Lo que se busca en el mapa: el lugar de su ficha o, si no, la dirección. */
	public static function map_query( array $p ) {
		if ( '' !== (string) ( $p['maps_place'] ?? '' ) ) {
			$place = (string) $p['maps_place'];
			return preg_match( '/^-?\d/', $place ) ? $place : trim( $place . ( '' !== $p['address'] ? ', ' . self::address_line( $p ) : '' ) );
		}
		return '' !== (string) $p['address'] ? self::address_line( $p ) : '';
	}

	/** El nombre del sitio (el que escribió la persona; si no, el del negocio). */
	public static function site_name( array $p ) {
		return '' !== trim( (string) ( $p['site_name'] ?? '' ) ) ? (string) $p['site_name'] : (string) $p['name'];
	}

	/** La descripción corta del sitio: la que escribió la persona o la sugerida por el giro («Dentista en Torreón»). */
	public static function tagline( array $p ) {
		if ( '' !== trim( (string) ( $p['tagline'] ?? '' ) ) ) {
			return (string) $p['tagline'];
		}
		return trim( self::giro_label( $p ) . ( '' !== (string) $p['city'] ? ' en ' . $p['city'] : '' ) );
	}

	/** La etiqueta del giro (la escrita por la persona si eligió «Otro»). */
	public static function giro_label( array $p ) {
		$giros = self::giros();
		if ( 'otro' === $p['giro'] && '' !== trim( (string) $p['giro_text'] ) ) {
			return (string) $p['giro_text'];
		}
		return isset( $giros[ $p['giro'] ] ) ? (string) $giros[ $p['giro'] ]['label'] : (string) $p['giro_text'];
	}

	/** El tipo de sitio (empresa, marca personal o institución): el elegido o el de su giro. */
	public static function clase( array $p ) {
		if ( isset( self::CLASSES[ (string) ( $p['clase'] ?? '' ) ] ) ) {
			return (string) $p['clase'];
		}
		$giros = self::giros();
		return (string) ( $giros[ (string) ( $p['giro'] ?? '' ) ]['clase'] ?? 'empresa' );
	}

	/** El tipo de sitio efectivo (el elegido o el sugerido por el giro). */
	public static function site_type( array $p ) {
		// Una empresa que vende en línea sale con tienda.
		if ( 'empresa' === self::clase( $p ) && ! empty( $p['sells_online'] ) ) {
			return 'store';
		}
		if ( '' !== (string) $p['site_type'] ) {
			return (string) $p['site_type'];
		}
		$giros = self::giros();
		return isset( $giros[ $p['giro'] ] ) ? (string) $giros[ $p['giro'] ]['type'] : 'info';
	}

	/**
	 * Las páginas que se van a construir, en orden: Inicio, las del nivel (las elegidas o las del giro, completadas con
	 * las que pide el nivel) y Contacto al final. Esencial: Inicio, Servicios, Conócenos y Contacto (y Tienda si vende).
	 * Completo: las del giro más Servicios, Conócenos, Preguntas y Contacto. Detallado: además Galería, Precios, Agenda
	 * (si da citas), una página por servicio (hasta 4) y el aviso de privacidad.
	 */
	public static function pages( array $p ) {
		$type = self::site_type( $p );
		if ( 'landing' === $type ) {
			return array( 'inicio' );
		}
		$level  = self::level( $p );
		$giros  = self::giros();
		$chosen = $p['pages'] ? $p['pages'] : (array) ( $giros[ $p['giro'] ]['pages'] ?? array( 'nosotros', 'contacto' ) );
		if ( $p['pages'] ) {
			// Las que la persona marcó a mano, tal cual (el nivel sólo agrega las páginas de cada servicio en Detallado).
			if ( 'services' === $type && ! in_array( 'servicios', $chosen, true ) && 'entidad' !== $p['giro'] ) {
				array_unshift( $chosen, 'servicios' );
			}
		} elseif ( 'esencial' === $level ) {
			$chosen = array( 'entidad' === $p['giro'] ? 'tramites' : 'servicios', 'nosotros', 'contacto' );
		} else {
			$chosen = array_merge( $chosen, array( 'entidad' === $p['giro'] ? 'tramites' : 'servicios', 'nosotros', 'preguntas', 'contacto' ) );
			if ( 'detallado' === $level ) {
				$clase  = self::clase( $p );
				$more   = 'entidad' === $p['giro'] ? array( 'programas', 'agenda', 'mapa', 'politicas' ) : ( 'institucion' === $clase ? array( 'galeria', 'politicas' ) : array( 'galeria', 'precios', 'politicas' ) );
				$chosen = array_merge( $chosen, $more, 'services' === $type && 'institucion' !== $clase ? array( 'citas' ) : array() );
			}
		}
		if ( 'store' === $type && ! in_array( 'tienda', $chosen, true ) ) {
			array_unshift( $chosen, 'tienda' );
		}
		$out = array( 'inicio' );
		foreach ( array_keys( self::PAGES ) as $key ) {
			if ( 'inicio' === $key || ! in_array( $key, $chosen, true ) ) {
				continue;
			}
			$out[] = $key;
			// Detallado: una página por servicio, justo después de Servicios.
			if ( 'servicios' === $key && 'detallado' === $level ) {
				foreach ( array_slice( (array) $p['offers'], 0, 4 ) as $i => $offer ) {
					$out[] = 'servicio-' . ( $i + 1 );
				}
			}
		}
		// Contacto al final y el aviso de privacidad después.
		foreach ( array( 'contacto', 'politicas', 'mapa' ) as $last ) {
			if ( in_array( $last, $out, true ) ) {
				$out   = array_values( array_diff( $out, array( $last ) ) );
				$out[] = $last;
			}
		}
		return $out;
	}

	/**
	 * La paleta efectiva: la elegida por la persona; si no eligió, la que el sitio YA tiene (Site_Look: su kit, sus
	 * variables, su logo o lo que usan sus páginas: un sitio que existe nunca cambia de colores sin pedirlo); y sólo en un
	 * sitio sin colores propios, una de su giro (Site_Design::FAMILY_PALETTES, con la semilla del negocio: nunca la misma
	 * para todos). Queja del dueño del 2026-12-04: «está metiendo los mismos colores a todos los sitios web».
	 */
	public static function palette( array $p ) {
		$out = self::base_palette( $p );
		foreach ( $out as $role => $value ) {
			if ( ! empty( $p['colors'][ $role ] ) ) {
				$out[ $role ] = $p['colors'][ $role ];
			}
		}
		return $out;
	}

	/** La paleta sin lo elegido: la del sitio actual o, si no tiene, la de su giro. */
	public static function base_palette( array $p ) {
		$site = class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::brand_colors() : array();
		$out  = self::giro_palette( $p );
		foreach ( $out as $role => $value ) {
			if ( ! empty( $site[ $role ] ) ) {
				$out[ $role ] = $site[ $role ];
			}
		}
		return $out;
	}

	/** La paleta de su giro (con la semilla del negocio): la que la pantalla sugiere y la que usa un sitio sin colores. */
	public static function giro_palette( array $p ) {
		$base = self::PALETTES[ $p['tone'] ?? '' ] ?? self::PALETTES['cercano'];
		if ( class_exists( 'Digitalisimo_AI_Site_Design' ) ) {
			// Toda familia tiene paletas propias (la general para las que no tienen): nunca la paleta fija vieja del tono.
			$list = Digitalisimo_AI_Site_Design::FAMILY_PALETTES[ Digitalisimo_AI_Site_Design::family( $p ) ] ?? Digitalisimo_AI_Site_Design::FAMILY_PALETTES['general'];
			$base = $list[ Digitalisimo_AI_Site_Design::pick( Digitalisimo_AI_Site_Design::seed( $p ), 'palette', count( $list ) ) ];
		}
		return array( 'primary' => $base[0], 'secondary' => $base[1], 'accent' => $base[2], 'text' => $base[3] );
	}

	/** Las letras efectivas: las elegidas; si no, las que el sitio YA usa; si no, las del tono. */
	public static function fonts( array $p ) {
		$base = self::FONTS[ $p['tone'] ] ?? self::FONTS['cercano'];
		$site = class_exists( 'Digitalisimo_AI_Site_Look' ) ? Digitalisimo_AI_Site_Look::fonts() : array();
		if ( $site ) {
			$base = array( $site['headings'], $site['body'] );
		}
		return array(
			'headings' => ! empty( $p['fonts']['headings'] ) ? $p['fonts']['headings'] : $base[0],
			'body'     => ! empty( $p['fonts']['body'] ) ? $p['fonts']['body'] : $base[1],
		);
	}

	/** El teléfono para mostrar y marcar: con la lada del país si no la trae. */
	public static function phone_full( array $p, $field = 'phone' ) {
		$digits = (string) ( $p[ $field ] ?? '' );
		if ( '' === $digits ) {
			return '';
		}
		$cc = ltrim( (string) ( self::COUNTRIES[ $p['country'] ][1] ?? '' ), '+' );
		if ( 'whatsapp' === $field && '52' === $cc && 10 === strlen( $digits ) ) {
			return '52' . $digits;
		}
		return '' !== $cc && strlen( $digits ) <= 10 ? $cc . $digits : $digits;
	}

	public static function whatsapp_url( array $p ) {
		$n = self::phone_full( $p, 'whatsapp' );
		return '' !== $n ? 'https://wa.me/' . $n : '';
	}

	/** La dirección en una línea. */
	public static function address_line( array $p ) {
		$parts = array_filter( array( $p['address'], trim( $p['postal'] . ' ' . $p['city'] ), $p['region'], self::COUNTRIES[ $p['country'] ][0] ?? '' ), 'strlen' );
		return implode( ', ', $parts );
	}

	/** El perfil como DATO para el modelo y para «Lo que sé de tu sitio» (sin IDs de adjuntos). */
	public static function as_data( array $p ) {
		return array_filter(
			array(
				'nombre'       => $p['name'],
				'tipo'         => self::CLASSES[ self::clase( $p ) ][0] ?? '',
				'que_tan_completo' => self::LEVELS[ self::level( $p ) ][0] ?? '',
				'nombre_del_sitio' => self::site_name( $p ),
				'giro'         => self::giro_label( $p ),
				'descripcion'  => $p['about'],
				'ofrece'       => $p['offers'],
				'ciudad'       => $p['city'],
				'estado'       => $p['region'],
				'pais'         => self::COUNTRIES[ $p['country'] ][0] ?? $p['country'],
				'direccion'    => self::address_line( $p ),
				'telefono'     => $p['phone'],
				'whatsapp'     => $p['whatsapp'],
				'correo'       => $p['email'],
				'horario'      => self::hours_lines( $p['hours'] ),
				'redes'        => array_keys( $p['social'] ),
				'tipo_de_sitio' => self::SITE_TYPES[ self::site_type( $p ) ] ?? '',
				'tono'         => self::TONES[ $p['tone'] ] ?? '',
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Colores del logo.                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Los colores reales del logo (sólo GD, sin servicios externos): hasta 4, del más presente al menos, sin blancos,
	 * casi blancos ni transparentes. Los grises sólo cuentan si no hay color.
	 *
	 * @return string[] #RRGGBB
	 */
	public static function logo_colors( $attachment_id ) {
		$id   = self::image_id( $attachment_id );
		$file = $id && function_exists( 'get_attached_file' ) ? (string) get_attached_file( $id ) : '';
		return '' !== $file ? self::file_colors( $file ) : array();
	}

	public static function file_colors( $file ) {
		// Un logo enorme no se abre (memoria): más de 4000 px por lado, sin colores del logo.
		$dims = is_readable( $file ) && function_exists( 'getimagesize' ) ? @getimagesize( $file ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- un archivo dañado no es un error.
		if ( is_array( $dims ) && ( (int) $dims[0] > 4000 || (int) $dims[1] > 4000 ) ) {
			return array();
		}
		if ( ! function_exists( 'imagecreatefromstring' ) || ! is_readable( $file ) || filesize( $file ) > 8 * MB_IN_BYTES ) {
			return array();
		}
		$img = @imagecreatefromstring( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! $img ) {
			return array();
		}
		$size  = 40;
		$small = imagecreatetruecolor( $size, $size );
		imagealphablending( $small, false );
		imagesavealpha( $small, true );
		imagefill( $small, 0, 0, imagecolorallocatealpha( $small, 255, 255, 255, 127 ) );
		imagecopyresampled( $small, $img, 0, 0, 0, 0, $size, $size, imagesx( $img ), imagesy( $img ) );
		$buckets = array();
		$grays   = array();
		for ( $x = 0; $x < $size; $x++ ) {
			for ( $y = 0; $y < $size; $y++ ) {
				$c = imagecolorat( $small, $x, $y );
				$a = ( $c >> 24 ) & 0x7F;
				if ( $a > 80 ) {
					continue;
				}
				$r = ( $c >> 16 ) & 0xFF;
				$g = ( $c >> 8 ) & 0xFF;
				$b = $c & 0xFF;
				if ( $r > 235 && $g > 235 && $b > 235 ) {
					continue;
				}
				$key = ( $r >> 5 ) . '-' . ( $g >> 5 ) . '-' . ( $b >> 5 );
				$sat = max( $r, $g, $b ) - min( $r, $g, $b );
				if ( $sat < 30 ) {
					$grays[ $key ][] = array( $r, $g, $b );
				} else {
					$buckets[ $key ][] = array( $r, $g, $b );
				}
			}
		}
		self::free( $small );
		self::free( $img );
		$pick = function ( array $groups ) {
			uasort(
				$groups,
				function ( $a, $b ) {
					return count( $b ) - count( $a );
				}
			);
			$out = array();
			foreach ( $groups as $pixels ) {
				$n   = count( $pixels );
				$sum = array( 0, 0, 0 );
				foreach ( $pixels as $px ) {
					$sum[0] += $px[0];
					$sum[1] += $px[1];
					$sum[2] += $px[2];
				}
				$out[ sprintf( '#%02X%02X%02X', (int) round( $sum[0] / $n ), (int) round( $sum[1] / $n ), (int) round( $sum[2] / $n ) ) ] = $n;
			}
			return $out;
		};
		$colors = array();
		$most   = 0;
		foreach ( $pick( $buckets ) + $pick( $grays ) as $hex => $n ) {
			$most = max( $most, $n );
			// Poco presente y en medio de otros dos: la orilla difuminada del dibujo, no un color de la marca.
			$near = $n < 0.15 * $most && self::blend( $hex, $colors );
			foreach ( $colors as $kept ) {
				if ( self::distance( $hex, $kept ) < 60 ) {
					$near = true;
					break;
				}
			}
			if ( ! $near ) {
				$colors[] = $hex;
			}
			if ( count( $colors ) >= 4 ) {
				break;
			}
		}
		return $colors;
	}

	private static function rgb( $hex ) {
		$hex = ltrim( $hex, '#' );
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	private static function distance( $a, $b ) {
		list( $r1, $g1, $b1 ) = self::rgb( $a );
		list( $r2, $g2, $b2 ) = self::rgb( $b );
		return sqrt( ( $r1 - $r2 ) ** 2 + ( $g1 - $g2 ) ** 2 + ( $b1 - $b2 ) ** 2 );
	}

	/** ¿Tiene tono? (ni blanco, ni negro, ni gris). */
	public static function colorful( $hex ) {
		list( $r, $g, $b ) = self::rgb( $hex );
		$max = max( $r, $g, $b ) / 255;
		$min = min( $r, $g, $b ) / 255;
		$l   = ( $max + $min ) / 2;
		return $max !== $min && $l >= 0.08 && $l <= 0.93 && ( $max - $min ) / ( 1 - abs( 2 * $l - 1 ) ) >= 0.15;
	}

	/**
	 * ¿Es la orilla difuminada de un color del logo contra el blanco o contra otro de sus colores? (está casi en la línea
	 * entre los dos). No es un color de la marca.
	 */
	private static function blend( $hex, array $kept ) {
		$c = self::rgb( $hex );
		foreach ( $kept as $i => $from ) {
			foreach ( array_merge( array( '#FFFFFF' ), array_slice( $kept, $i + 1 ) ) as $to ) {
				$a   = self::rgb( $from );
				$b   = self::rgb( $to );
				$ab  = array( $b[0] - $a[0], $b[1] - $a[1], $b[2] - $a[2] );
				$len = $ab[0] ** 2 + $ab[1] ** 2 + $ab[2] ** 2;
				if ( ! $len ) {
					continue;
				}
				$t = ( ( $c[0] - $a[0] ) * $ab[0] + ( $c[1] - $a[1] ) * $ab[1] + ( $c[2] - $a[2] ) * $ab[2] ) / $len;
				if ( $t > 0 && $t < 1 && self::distance( $hex, sprintf( '#%02X%02X%02X', (int) round( $a[0] + $t * $ab[0] ), (int) round( $a[1] + $t * $ab[1] ), (int) round( $a[2] + $t * $ab[2] ) ) ) < 24 ) {
					return true;
				}
			}
		}
		return false;
	}

	/** Luminancia relativa (WCAG). */
	public static function luminance( $hex ) {
		$c = array_map(
			function ( $v ) {
				$v /= 255;
				return $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
			},
			self::rgb( $hex )
		);
		return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
	}

	public static function contrast( $a, $b ) {
		$l1 = self::luminance( $a );
		$l2 = self::luminance( $b );
		return ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
	}

	/**
	 * Hasta tres paletas con los colores REALES del logo (regla «colores solo de la paleta de la marca»: nada de tonos
	 * derivados; sólo se suman neutros —casi negro para el texto— cuando el logo no trae un color oscuro legible).
	 *
	 * @return array<int,array{name:string,primary:string,secondary:string,accent:string,text:string}>
	 */
	public static function palettes_from( array $colors ) {
		$colors = array_values( array_filter( array_map( array( __CLASS__, 'color' ), $colors ) ) );
		if ( ! $colors ) {
			return array();
		}
		$dark = '';
		foreach ( $colors as $c ) {
			if ( self::contrast( $c, '#FFFFFF' ) >= 7 ) {
				$dark = $c;
				break;
			}
		}
		$text   = '' !== $dark ? $dark : '#1F2933';
		$first  = $colors[0];
		$second = $colors[1] ?? ( '' !== $dark && $dark !== $first ? $dark : $first );
		$third  = $colors[2] ?? $second;
		// El color más presente del logo siempre se ve: en los títulos si se lee sobre blanco y, si no (naranja, amarillo),
		// en los botones. Con el principal en los títulos, los botones llevan otro color con tono, nunca un gris.
		$accent = $first;
		if ( self::contrast( $first, '#FFFFFF' ) >= 4.5 ) {
			foreach ( array( $third, $second ) as $c ) {
				if ( self::colorful( $c ) ) {
					$accent = $c;
					break;
				}
			}
		}
		$out    = array(
			array( 'name' => 'Los colores de tu logo', 'primary' => $first, 'secondary' => $second, 'accent' => $accent, 'text' => $text ),
		);
		if ( $second !== $first ) {
			$out[] = array( 'name' => 'Tu logo, al revés', 'primary' => $second, 'secondary' => $first, 'accent' => $first, 'text' => $text );
		}
		if ( $third !== $first && $third !== $second ) {
			$out[] = array( 'name' => 'Con tu tercer color', 'primary' => $first, 'secondary' => $text, 'accent' => $third, 'text' => $text );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* DIGITALÍSIMO SEO.                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Pasa el perfil a los ajustes de DIGITALÍSIMO SEO (opción del sitio `digitalisimo_integrations_options`): nombre,
	 * logo, imagen social, plantillas de la portada, negocio local (NAP y horario) y perfiles. Sólo escribe una clave si
	 * está vacía o si sigue teniendo lo que este asistente escribió la vez anterior (`seo_written`): lo que la persona
	 * cambió en SEO nunca se pisa. Sin SEO instalado no escribe nada.
	 *
	 * @return string[] Las claves que cambió.
	 */
	public static function seo_sync( array $p, array $texts = array() ) {
		if ( ! class_exists( 'Digitalisimo_Integrations_Settings' ) ) {
			return array();
		}
		$option  = defined( 'Digitalisimo_Integrations_Settings::OPTION' ) ? Digitalisimo_Integrations_Settings::OPTION : 'digitalisimo_integrations_options';
		$current = get_option( $option, array() );
		$current = is_array( $current ) ? $current : array();
		$written = get_option( self::OPTION . '_seo', array() );
		$written = is_array( $written ) ? $written : array();
		$giros   = self::giros();
		$logo    = $p['logo'] && function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $p['logo'] ) : '';
		$image   = $p['images'] && function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $p['images'][0] ) : $logo;
		$cc      = (string) ( self::COUNTRIES[ $p['country'] ][1] ?? '' );
		$social  = is_array( $current['seo_social_profiles'] ?? null ) ? $current['seo_social_profiles'] : array();
		$want_social = $p['social'];
		// La ficha de Google Maps como perfil oficial de Google Business (sameAs), si la persona no tiene ya otro.
		if ( '' !== (string) $p['maps_url'] && empty( $want_social['google_business'] ) ) {
			$want_social['google_business'] = $p['maps_url'];
		}
		if ( '' !== self::whatsapp_url( $p ) ) {
			$want_social['whatsapp'] = self::whatsapp_url( $p );
		}
		$desc = (string) ( $texts['seo']['inicio']['descripcion'] ?? '' );
		$desc = '' !== $desc ? $desc : self::tagline( $p );
		$want = array(
			'seo_organization_name'  => $p['name'],
			'seo_site_name'          => self::site_name( $p ),
			'seo_organization_email' => $p['email'],
			'seo_logo'               => esc_url_raw( $logo ),
			'seo_default_image'      => esc_url_raw( $image ),
			'seo_default_image_alt'  => '' !== $image ? $p['name'] : '',
			'seo_title_home'         => '' !== $p['city'] ? '%sitename% %sep% ' . self::giro_label( $p ) . ' en ' . $p['city'] : '%sitename% %sep% ' . self::giro_label( $p ),
			'seo_description_home'   => $desc,
			'seo_local_enabled'      => ( '' !== $p['address'] || '' !== $p['phone'] ) ? 1 : 0,
			'seo_local_type'         => in_array( (string) ( $giros[ $p['giro'] ]['schema'] ?? '' ), array( 'Person', 'NGO', 'EducationalOrganization', 'GovernmentOrganization' ), true ) ? 'LocalBusiness' : ( 'store' === self::site_type( $p ) && 'LocalBusiness' === ( $giros[ $p['giro'] ]['schema'] ?? '' ) ? 'Store' : (string) ( $giros[ $p['giro'] ]['schema'] ?? 'LocalBusiness' ) ),
			// Quién está detrás para Google: una persona (sitio personal), una ONG, una escuela o una organización.
			'seo_organization_type'  => 'personal' === self::clase( $p ) ? 'Person' : ( in_array( (string) ( $giros[ $p['giro'] ]['schema'] ?? '' ), array( 'NGO', 'EducationalOrganization', 'GovernmentOrganization' ), true ) ? (string) $giros[ $p['giro'] ]['schema'] : 'Organization' ),
			'seo_local_name'         => $p['name'],
			'seo_local_address'      => $p['address'],
			'seo_local_city'         => $p['city'],
			'seo_local_region'       => $p['region'],
			'seo_local_postal'       => $p['postal'],
			'seo_local_country'      => $p['country'],
			'seo_local_phone_cc'     => '' !== $p['phone'] ? $cc : '',
			'seo_local_phone'        => $p['phone'],
			'seo_local_schedule'     => $p['hours'],
		);
		$changed = array();
		$defaults = array( 'seo_local_enabled' => 0, 'seo_local_type' => 'LocalBusiness', 'seo_local_country' => 'MX', 'seo_organization_type' => 'Organization' );
		foreach ( $want as $key => $value ) {
			$empty = '' === $value || array() === $value || 0 === $value;
			$now   = $current[ $key ] ?? '';
			$ours  = array_key_exists( $key, $written ) && md5( wp_json_encode( $now ) ) === $written[ $key ];
			// «Libre»: vacío, o con el valor de fábrica de SEO mientras este asistente nunca lo escribió (si la persona apagó
			// el negocio local o eligió el tipo a mano después, ya no es libre: no se vuelve a encender).
			$free = ( '' === $now || array() === $now || null === $now || ( array_key_exists( $key, $defaults ) && $defaults[ $key ] === $now ) ) && ! array_key_exists( $key, $written );
			if ( $empty && ! $ours ) {
				continue; // Lo vacío sólo borra lo que puso este asistente (p. ej. un teléfono que se quitó del perfil).
			}
			if ( ( $free || $ours ) && $now !== $value ) {
				$current[ $key ] = $value;
				$changed[]       = $key;
			}
			if ( $free || $ours ) {
				$written[ $key ] = md5( wp_json_encode( $current[ $key ] ) );
			}
		}
		$prev_social = is_array( $written['seo_social_profiles'] ?? null ) ? $written['seo_social_profiles'] : array();
		foreach ( $want_social as $net => $url ) {
			$now = (string) ( $social[ $net ] ?? '' );
			if ( ( '' === $now || ( isset( $prev_social[ $net ] ) && md5( $now ) === $prev_social[ $net ] ) ) && $now !== $url ) {
				$social[ $net ] = $url;
				$changed[]      = 'seo_social_profiles.' . $net;
			}
			if ( '' === $now || ( isset( $prev_social[ $net ] ) && md5( $now ) === $prev_social[ $net ] ) ) {
				$prev_social[ $net ] = md5( (string) $social[ $net ] );
			}
		}
		$current['seo_social_profiles'] = $social;
		$written['seo_social_profiles'] = $prev_social;
		if ( $changed ) {
			update_option( $option, $current );
		}
		update_option( self::OPTION . '_seo', $written, false );
		return $changed;
	}
}
