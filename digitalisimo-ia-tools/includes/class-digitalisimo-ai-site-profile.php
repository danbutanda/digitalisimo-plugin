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

	const TONES = array(
		'cercano'     => 'Cercano y amable',
		'profesional' => 'Profesional y serio',
		'alegre'      => 'Alegre y con energía',
		'elegante'    => 'Elegante',
	);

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
		'contacto'  => 'Contacto',
	);

	/** Redes con un campo cada una (como Social_Profiles de SEO) y el dominio que se acepta. */
	const SOCIAL = array(
		'facebook'        => array( 'Facebook', '/(^|\.)facebook\.com$|(^|\.)fb\.com$/' ),
		'instagram'       => array( 'Instagram', '/(^|\.)instagram\.com$/' ),
		'tiktok'          => array( 'TikTok', '/(^|\.)tiktok\.com$/' ),
		'youtube'         => array( 'YouTube', '/(^|\.)youtube\.com$|^youtu\.be$/' ),
		'x'               => array( 'X', '/(^|\.)x\.com$|(^|\.)twitter\.com$/' ),
		'linkedin'        => array( 'LinkedIn', '/(^|\.)linkedin\.com$/' ),
		'google_business' => array( 'Google (tu negocio)', '/(^|\.)google\.[a-z.]+$|^g\.page$|^maps\.app\.goo\.gl$|^goo\.gl$/' ),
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
			'otro'        => array( 'Otro', 'info', array( 'nosotros', 'servicios', 'contacto' ), array(), 'LocalBusiness', 'Quiero más información' ),
		);
		$out = array();
		foreach ( $g as $key => $row ) {
			$out[ $key ] = array( 'label' => $row[0], 'type' => $row[1], 'pages' => $row[2], 'offers' => $row[3], 'schema' => $row[4], 'cta' => $row[5] );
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
			'giro'      => '',
			'giro_text' => '',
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
			'colors'    => array(),
			'fonts'     => array(),
			'images'    => array(),
			'site_type' => '',
			'pages'     => array(),
			'tone'      => 'cercano',
			'updated'   => 0,
		);
	}

	public static function get() {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/** Guarda (combinando con lo guardado: sólo cambia lo que llega) y devuelve el perfil saneado. */
	public static function save( array $input ) {
		$profile            = self::sanitize( array_merge( self::get(), $input ) );
		$profile['updated'] = time();
		// Con logo y sin colores elegidos, los colores del logo (regla «colores sólo de la paleta de la marca»), no los
		// de base del tono.
		if ( $profile['logo'] && ! $profile['colors'] ) {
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
		$p['email']   = '' !== $email && is_email( $email ) ? $email : '';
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
		foreach ( (array) ( $in['images'] ?? array() ) as $id ) {
			$id = self::image_id( $id );
			if ( $id && ! in_array( $id, $p['images'], true ) && count( $p['images'] ) < 24 ) {
				$p['images'][] = $id;
			}
		}
		$p['site_type'] = isset( self::SITE_TYPES[ (string) ( $in['site_type'] ?? '' ) ] ) ? (string) $in['site_type'] : '';
		foreach ( (array) ( $in['pages'] ?? array() ) as $page ) {
			if ( is_string( $page ) && isset( self::PAGES[ $page ] ) && 'inicio' !== $page && ! in_array( $page, $p['pages'], true ) ) {
				$p['pages'][] = $page;
			}
		}
		$p['tone']    = isset( self::TONES[ (string) ( $in['tone'] ?? '' ) ] ) ? (string) $in['tone'] : 'cercano';
		$p['updated'] = (int) ( $in['updated'] ?? 0 );
		return $p;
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

	public static function color( $v ) {
		$v = strtolower( trim( is_scalar( $v ) ? (string) $v : '' ) );
		if ( preg_match( '/^#?([0-9a-f]{3})$/', $v, $m ) ) {
			$v = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
		}
		if ( preg_match( '/^#?([0-9a-f]{6})$/', $v, $m ) ) {
			return '#' . strtoupper( $m[1] );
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

	/** La etiqueta del giro (la escrita por la persona si eligió «Otro»). */
	public static function giro_label( array $p ) {
		$giros = self::giros();
		if ( 'otro' === $p['giro'] && '' !== trim( (string) $p['giro_text'] ) ) {
			return (string) $p['giro_text'];
		}
		return isset( $giros[ $p['giro'] ] ) ? (string) $giros[ $p['giro'] ]['label'] : (string) $p['giro_text'];
	}

	/** El tipo de sitio efectivo (el elegido o el sugerido por el giro). */
	public static function site_type( array $p ) {
		if ( '' !== (string) $p['site_type'] ) {
			return (string) $p['site_type'];
		}
		$giros = self::giros();
		return isset( $giros[ $p['giro'] ] ) ? (string) $giros[ $p['giro'] ]['type'] : 'info';
	}

	/** Las páginas que se van a construir, en orden: Inicio, las elegidas (o las sugeridas) y Contacto al final. */
	public static function pages( array $p ) {
		$type = self::site_type( $p );
		if ( 'landing' === $type ) {
			return array( 'inicio' );
		}
		$giros  = self::giros();
		$chosen = $p['pages'] ? $p['pages'] : (array) ( $giros[ $p['giro'] ]['pages'] ?? array( 'nosotros', 'contacto' ) );
		if ( 'store' === $type && ! in_array( 'tienda', $chosen, true ) ) {
			array_unshift( $chosen, 'tienda' );
		}
		if ( 'services' === $type && ! in_array( 'servicios', $chosen, true ) ) {
			array_unshift( $chosen, 'servicios' );
		}
		$order = array_keys( self::PAGES );
		$out   = array( 'inicio' );
		foreach ( $order as $key ) {
			if ( 'inicio' !== $key && in_array( $key, $chosen, true ) ) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/** La paleta efectiva: la elegida, completada con la sugerida por el tono. */
	public static function palette( array $p ) {
		$base = self::PALETTES[ $p['tone'] ] ?? self::PALETTES['cercano'];
		$out  = array( 'primary' => $base[0], 'secondary' => $base[1], 'accent' => $base[2], 'text' => $base[3] );
		foreach ( $out as $role => $value ) {
			if ( ! empty( $p['colors'][ $role ] ) ) {
				$out[ $role ] = $p['colors'][ $role ];
			}
		}
		return $out;
	}

	public static function fonts( array $p ) {
		$base = self::FONTS[ $p['tone'] ] ?? self::FONTS['cercano'];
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
		imagedestroy( $small );
		imagedestroy( $img );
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
				$out[] = sprintf( '#%02X%02X%02X', (int) round( $sum[0] / $n ), (int) round( $sum[1] / $n ), (int) round( $sum[2] / $n ) );
			}
			return $out;
		};
		$colors = array();
		foreach ( array_merge( $pick( $buckets ), $pick( $grays ) ) as $hex ) {
			$near = false;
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
		$out    = array(
			array( 'name' => 'Los colores de tu logo', 'primary' => $first, 'secondary' => $second, 'accent' => $third, 'text' => $text ),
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
		if ( '' !== self::whatsapp_url( $p ) ) {
			$want_social['whatsapp'] = self::whatsapp_url( $p );
		}
		$desc = (string) ( $texts['seo']['inicio']['descripcion'] ?? '' );
		$want = array(
			'seo_organization_name'  => $p['name'],
			'seo_site_name'          => $p['name'],
			'seo_organization_email' => $p['email'],
			'seo_logo'               => esc_url_raw( $logo ),
			'seo_default_image'      => esc_url_raw( $image ),
			'seo_default_image_alt'  => '' !== $image ? $p['name'] : '',
			'seo_title_home'         => '' !== $p['city'] ? '%sitename% %sep% ' . self::giro_label( $p ) . ' en ' . $p['city'] : '%sitename% %sep% ' . self::giro_label( $p ),
			'seo_description_home'   => $desc,
			'seo_local_enabled'      => ( '' !== $p['address'] || '' !== $p['phone'] ) ? 1 : 0,
			'seo_local_type'         => (string) ( $giros[ $p['giro'] ]['schema'] ?? 'LocalBusiness' ),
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
		$defaults = array( 'seo_local_enabled' => 0, 'seo_local_type' => 'LocalBusiness', 'seo_local_country' => 'MX' );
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
