<?php
namespace Digitalisimo\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * ¿Responde igual el sitio? Antes de tocar nada, Migrar guarda la huella de la portada y de unas pocas páginas y
 * entradas publicadas (código HTTP y palabras visibles del cuerpo); al final las vuelve a pedir y las compara. Es la
 * última barrera antes de borrar: si una no responde, muestra un error de PHP o pierde contenido visible, no se borra
 * nada. No compara el marcado (cambia, a propósito, al convertir widgets o cambiar de tema) sino lo que se lee.
 *
 * Donde Migrar cambia el tema, además, la huella de estilo (`styles`: las hojas enlazadas, los bloques de estilo con
 * id, el CSS adicional y la clase del kit del constructor) se toma justo antes del cambio y se compara después: si falta
 * una hoja que no era del tema anterior (o la equivalente del tema propio a una de Hello), un bloque de estilo, el CSS
 * adicional o el kit, lo que se ve cambió aunque el texto siga, y se vuelve al tema anterior. Sin un navegador en el
 * servidor no se calculan estilos: lo que falta es lo que deja de pintar.
 */
final class Front {
	/** Páginas y entradas además de la portada. */
	const PAGES = 3;
	/** Palabras guardadas por URL y fracción que debe seguir apareciendo. */
	const WORDS   = 400;
	const OVERLAP = 0.8;
	/** Textos de un error de PHP o de la pantalla de error crítico de WordPress. */
	const FATAL = array( 'Fatal error', 'Parse error', 'There has been a critical error', 'Ha habido un error crítico', 'Ha ocurrido un error crítico' );

	/** @var callable|null pruebas: sustituye la petición (url) y devuelve array( status, body ) o WP_Error. */
	public static $fetcher = null;
	/** @var callable|null pruebas: sustituye la petición sin seguir redirecciones (url) y devuelve array( status, location ). */
	public static $redirector = null;

	/** URLs del sitio en curso que se comparan: portada y las páginas y entradas publicadas más recientes. */
	public static function urls() {
		$urls = array( home_url( '/' ) );
		if ( function_exists( 'get_posts' ) ) {
			$ids = get_posts( array( 'post_type' => array( 'page', 'post' ), 'post_status' => 'publish', 'numberposts' => self::PAGES, 'orderby' => 'modified', 'order' => 'DESC', 'fields' => 'ids', 'has_password' => false, 'suppress_filters' => true ) );
			foreach ( (array) $ids as $id ) {
				$link = get_permalink( (int) $id );
				if ( is_string( $link ) && '' !== $link ) {
					$urls[] = $link;
				}
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * La tienda y una ficha de producto del sitio en curso (la publicada que cambió hace menos), sin contraseña. Migrar las
	 * compara además de la portada y las páginas cuando cambia desde Porto, que pinta las dos con plantillas propias.
	 */
	public static function store_urls() {
		// En una red, Migrar corre con el sitio conmutado (switch_to_blog()): los tipos de entrada y las reglas de enlaces
		// registrados en esta petición son los del sitio principal. Todo sale de las opciones del sitio en curso y, con el
		// sitio conmutado, las direcciones van por id (WordPress redirige a la buena y fetch() sigue la redirección).
		$switched = function_exists( 'ms_is_switched' ) && ms_is_switched();
		$active   = (array) get_option( 'active_plugins', array() );
		$network  = function_exists( 'is_multisite' ) && is_multisite() ? (array) get_site_option( 'active_sitewide_plugins', array() ) : array();
		$woo      = in_array( 'woocommerce/woocommerce.php', $active, true ) || isset( $network['woocommerce/woocommerce.php'] ) || ( ! $switched && class_exists( 'WooCommerce', false ) );
		if ( ! $woo ) {
			return array();
		}
		$urls = array();
		$shop = (int) get_option( 'woocommerce_shop_page_id' );
		if ( $shop > 0 && 'publish' === get_post_status( $shop ) ) {
			$urls[] = $switched ? add_query_arg( array( 'page_id' => $shop ), home_url( '/' ) ) : (string) get_permalink( $shop );
		}
		$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'modified', 'order' => 'DESC', 'fields' => 'ids', 'has_password' => false, 'suppress_filters' => true ) );
		foreach ( (array) $ids as $id ) {
			$link = $switched ? add_query_arg( array( 'post_type' => 'product', 'p' => (int) $id ), home_url( '/' ) ) : get_permalink( (int) $id );
			if ( is_string( $link ) && '' !== $link ) {
				$urls[] = $link;
			}
		}
		return array_values( array_unique( array_filter( $urls ) ) );
	}

	/**
	 * Pide una URL pública, sin sesión, saltando cachés de página (parámetro único, cabeceras y la cookie de un
	 * comentarista, que las cachés de página habituales no sirven desde caché) y siguiendo a mano hasta 3 redirecciones
	 * del mismo sitio. Una redirección al acceso (wp-login.php, wp-admin) no se sigue: devuelve [código, '', 'login'].
	 *
	 * @return array{0:int,1:string,2?:string}|\WP_Error
	 */
	public static function fetch( $url ) {
		if ( is_callable( self::$fetcher ) ) {
			return call_user_func( self::$fetcher, $url );
		}
		// La marca de esta petición: Migración la devuelve en una cabecera (Full::echo_check()); una respuesta sin ese eco
		// llegó de una caché de página y no dice cómo responde el sitio ahora (revisión crítica 3, H5).
		$mark = self::mark();
		$url  = add_query_arg( 'digitalisimo-migration-check', $mark, $url );
		// Las cookies que pone una redirección (consentimiento, idioma) viajan al salto siguiente, como en un navegador.
		$jar = array( 'comment_author_digitalisimo_migration' => '1' );
		for ( $hop = 0; $hop <= 3; $hop++ ) {
			$response = wp_remote_get( $url, array(
				'timeout'     => 20,
				'redirection' => 0,
				'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ),
				'headers'     => array( 'Cache-Control' => 'no-cache, no-store', 'Pragma' => 'no-cache' ),
				'cookies'     => $jar,
			) );
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			foreach ( (array) wp_remote_retrieve_cookies( $response ) as $cookie ) {
				if ( is_object( $cookie ) && isset( $cookie->name ) ) {
					$jar[ (string) $cookie->name ] = (string) $cookie->value;
				}
			}
			$code     = (int) wp_remote_retrieve_response_code( $response );
			$location = (string) wp_remote_retrieve_header( $response, 'location' );
			if ( $code < 300 || $code >= 400 || '' === $location ) {
				$echo = (string) wp_remote_retrieve_header( $response, 'x-digitalisimo-migration-check' );
				return $echo === $mark ? array( $code, (string) wp_remote_retrieve_body( $response ) ) : array( $code, (string) wp_remote_retrieve_body( $response ), 'stale' );
			}
			if ( preg_match( '#wp-login\.php|/wp-admin(/|$)#', $location ) ) {
				return array( $code, '', 'login' );
			}
			$url = add_query_arg( 'digitalisimo-migration-check', $mark, 0 === strpos( $location, '/' ) ? home_url( $location ) : $location );
		}
		return array( $code, '' );
	}

	/**
	 * Huella de una respuesta: código, si muestra un error de PHP, los temas cuyos archivos enlaza y las palabras visibles
	 * del cuerpo. Con $limit, una muestra de ese tamaño sin sesgo (por el hash de cada palabra, no por orden alfabético);
	 * con 0, todas. Pura.
	 */
	public static function fingerprint( $status, $body, $limit = self::WORDS, $format = self::FORMAT ) {
		$body  = (string) $body;
		$fatal = false;
		foreach ( self::FATAL as $needle ) {
			$fatal = $fatal || false !== stripos( $body, $needle );
		}
		$text   = preg_replace( '#<head\b.*?</head>#is', ' ', $body );
		$text   = preg_replace( '#<(script|style|noscript|svg|template)\b.*?</\1>#is', ' ', (string) $text );
		preg_match_all( '#/wp-content/themes/([A-Za-z0-9._-]+)/#', $body, $themes );
		if ( (int) $format < 2 ) {
			// La regla de las huellas sin `v` (hasta Migración 1.0.44): las etiquetas no separaban palabras, contaban los
			// relacionados y no había pie. Sólo para comparar con una referencia guardada con ella.
			$text  = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
			$text  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
			preg_match_all( '/[\p{L}\p{N}]{3,}/u', $text, $match );
			$words = array_values( array_unique( $match[0] ) );
			usort( $words, static function ( $a, $b ) {
				return strcmp( md5( $a ), md5( $b ) );
			} );
			return array( 'status' => (int) $status, 'fatal' => $fatal, 'themes' => array_values( array_unique( $themes[1] ) ), 'words' => $limit > 0 ? array_slice( $words, 0, (int) $limit ) : $words, 'styles' => self::styles( $body ) );
		}
		$footer = self::words( self::footer_html( (string) $text ) );
		// Los relacionados, las ventas dirigidas y las cruzadas cambian en cada visita (WooCommerce los elige al azar): no
		// cuentan, ni antes ni después (staging de una tienda con Porto, 2026-11-30: la ficha daba 79 % por ellos).
		$words  = self::words( self::drop_random( (string) $text ) );
		return array( 'v' => self::FORMAT, 'status' => (int) $status, 'fatal' => $fatal, 'themes' => array_values( array_unique( $themes[1] ) ), 'words' => $limit > 0 ? array_slice( $words, 0, (int) $limit ) : $words, 'styles' => self::styles( $body ), 'footer' => $limit > 0 ? array_slice( $footer, 0, (int) min( self::FOOTER_WORDS, $limit ) ) : $footer, 'head' => self::head( $body ) );
	}

	/** ¿Hay algo del <head> que comparar? (una página sin título, descripción, robots ni canonical no dice nada). Pura. */
	public static function has_head( array $snapshot ) {
		$head = (array) ( $snapshot['head'] ?? array() );
		return empty( $snapshot['stale'] ) && (int) ( $snapshot['status'] ?? 0 ) >= 200 && (int) ( $snapshot['status'] ?? 0 ) < 300 && empty( $snapshot['fatal'] ) && ( '' !== (string) ( $head['title'] ?? '' ) || '' !== (string) ( $head['description'] ?? '' ) || '' !== (string) ( $head['robots'] ?? '' ) || '' !== (string) ( $head['canonical'] ?? '' ) );
	}

	/**
	 * Lo que el <head> le dice a Google (revisión crítica de la fase 2b): título, descripción, robots, canonical y si hay
	 * JSON-LD. Pura.
	 *
	 * @return array{title:string,description:string,robots:string,canonical:string,jsonld:bool}
	 */
	public static function head( $body ) {
		$head = preg_match( '#<head\b[^>]*>(.*?)</head>#is', (string) $body, $m ) ? $m[1] : '';
		// Todas las metas con ese nombre (puede haber varias robots: la de WordPress y la de un plugin), unidas.
		$meta = static function ( $name ) use ( $head ) {
			$out = array();
			foreach ( (array) ( preg_match_all( '#<meta\b[^>]*>#i', $head, $tags ) ? $tags[0] : array() ) as $tag ) {
				// Con o sin comillas (HTML minificado).
				if ( preg_match( '#\bname\s*=\s*["\']?' . preg_quote( $name, '#' ) . '(?:["\'\s/>]|$)#i', $tag ) && preg_match( '#\bcontent\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#i', $tag, $c ) ) {
					$out[] = html_entity_decode( (string) ( '' !== (string) ( $c[1] ?? '' ) ? $c[1] : ( '' !== (string) ( $c[2] ?? '' ) ? $c[2] : ( $c[3] ?? '' ) ) ), ENT_QUOTES, 'UTF-8' );
				}
			}
			return implode( ', ', $out );
		};
		$canonical = '';
		if ( preg_match_all( '#<link\b[^>]*>#i', $head, $links ) ) {
			foreach ( $links[0] as $tag ) {
				if ( preg_match( '#\brel\s*=\s*["\']?canonical(?:["\'\s/>]|$)#i', $tag ) && preg_match( '#\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#i', $tag, $h ) ) {
					$canonical = html_entity_decode( (string) ( '' !== (string) ( $h[1] ?? '' ) ? $h[1] : ( '' !== (string) ( $h[2] ?? '' ) ? $h[2] : ( $h[3] ?? '' ) ) ), ENT_QUOTES, 'UTF-8' );
					break;
				}
			}
		}
		$robots = strtolower( trim( implode( ', ', array_filter( array( $meta( 'robots' ), $meta( 'googlebot' ), $meta( 'bingbot' ) ) ) ) ) );
		// «none» es «noindex, nofollow».
		if ( preg_match( '/(^|[\s,])none($|[\s,])/', $robots ) ) {
			$robots .= ', noindex, nofollow';
		}
		// Firmas de un plugin SEO en el HTML: si siguen después de retirarlo, la respuesta viene de una caché de antes.
		$signatures = array();
		// Sólo lo suyo: su comentario, su schema o sus archivos (no el nombre de un bloque compatible que registra DIGITALÍSIMO
		// SEO y sale en los estilos globales, ni una entrada que hable de ellos).
		foreach ( array( 'yoast' => '#optimized with the Yoast SEO|class=["\']?yoast-schema-graph|/plugins/wordpress-seo(-premium)?/#i', 'seopress' => '#/plugins/wp-seopress(-pro)?/|\bid=["\']?seopress-#i', 'rankmath' => '#Search Engine Optimization by Rank Math|class=["\']?rank-math-schema|/plugins/seo-by-rank-math(-pro)?/#i' ) as $plugin => $pattern ) {
			if ( preg_match( $pattern, (string) $body ) ) {
				$signatures[] = $plugin;
			}
		}
		return array(
			'signatures'  => $signatures,
			'title'       => preg_match( '#<title\b[^>]*>(.*?)</title>#is', $head, $t ) ? trim( html_entity_decode( wp_strip_all_tags( $t[1] ), ENT_QUOTES, 'UTF-8' ) ) : '',
			'description' => trim( $meta( 'description' ) ),
			'robots'      => $robots,
			'canonical'   => trim( $canonical ),
			'jsonld'      => (bool) preg_match( '#<script\b[^>]*application/ld\+json#i', (string) $body ),
		);
	}

	/**
	 * ¿Le dice lo mismo a Google? Pura. Falla si aparece o se pierde un noindex, si desaparecen el título, la descripción
	 * o el JSON-LD, o si el canonical cambia o desaparece (sin contar la barra final). Sin <head> guardado o sin respuesta sana, null. Devuelve [ok|null, motivo].
	 *
	 * @return array{0:?bool,1:string}
	 */
	public static function compare_head( array $before, array $after ) {
		// Sin <head> de antes, o una página que antes o ahora no responde bien: eso lo juzga compare() (y, si es del tema,
		// vuelve al anterior); aquí sólo cuenta lo que una página sana le dice a Google.
		foreach ( array( $before, $after ) as $snap ) {
			if ( ! isset( $snap['head'] ) || (int) ( $snap['status'] ?? 0 ) < 200 || (int) ( $snap['status'] ?? 0 ) >= 300 || ! empty( $snap['fatal'] ) ) {
				return array( null, '' );
			}
		}
		$was = (array) $before['head'];
		$now = (array) $after['head'];
		$was_noindex = false !== strpos( (string) ( $was['robots'] ?? '' ), 'noindex' );
		$now_noindex = false !== strpos( (string) ( $now['robots'] ?? '' ), 'noindex' );
		if ( ! $was_noindex && $now_noindex ) {
			return array( false, 'ahora pide a Google no indexarla (noindex)' );
		}
		if ( $was_noindex && ! $now_noindex ) {
			return array( false, 'ya no pide a Google no indexarla (antes tenía noindex)' );
		}
		if ( '' !== (string) ( $was['title'] ?? '' ) && '' === (string) ( $now['title'] ?? '' ) ) {
			return array( false, 'se quedó sin título' );
		}
		if ( '' !== (string) ( $was['description'] ?? '' ) && '' === (string) ( $now['description'] ?? '' ) ) {
			return array( false, 'se quedó sin meta descripción' );
		}
		if ( ! empty( $was['jsonld'] ) && empty( $now['jsonld'] ) ) {
			return array( false, 'se quedó sin datos estructurados (JSON-LD)' );
		}
		$canon = static function ( $url ) {
			return rtrim( strtolower( (string) preg_replace( '#^https?://#i', '', (string) $url ) ), '/' );
		};
		if ( '' !== (string) ( $was['canonical'] ?? '' ) && $canon( $was['canonical'] ) !== $canon( $now['canonical'] ?? '' ) ) {
			return array( false, '' === (string) ( $now['canonical'] ?? '' ) ? 'se quedó sin canonical' : sprintf( 'su canonical cambió de %s a %s', $was['canonical'], $now['canonical'] ) );
		}
		return array( true, '' );
	}

	/**
	 * Pide una URL sin seguir redirecciones: [código, Location]. Para comprobar que una redirección importada sigue
	 * funcionando al retirar el plugin que la servía.
	 *
	 * @return array{0:int,1:string}
	 */
	public static function redirect( $url ) {
		if ( is_callable( self::$redirector ) ) {
			return (array) call_user_func( self::$redirector, $url );
		}
		if ( ! function_exists( 'wp_remote_get' ) ) {
			return array( 0, '' );
		}
		$mark   = self::mark();
		$target = add_query_arg( 'digitalisimo-migration-check', $mark, $url );
		$jar    = array( 'comment_author_digitalisimo_migration' => '1' );
		$code   = 0;
		$where  = '';
		for ( $hop = 0; $hop <= 3; $hop++ ) {
			$response = wp_remote_get( $target, array( 'timeout' => 20, 'redirection' => 0, 'sslverify' => (bool) apply_filters( 'https_local_ssl_verify', false ), 'headers' => array( 'Cache-Control' => 'no-cache, no-store' ), 'cookies' => $jar ) );
			if ( is_wp_error( $response ) ) {
				return array( 0, '' );
			}
			foreach ( (array) wp_remote_retrieve_cookies( $response ) as $cookie ) {
				if ( is_object( $cookie ) && isset( $cookie->name ) ) {
					$jar[ (string) $cookie->name ] = (string) $cookie->value;
				}
			}
			$code  = (int) wp_remote_retrieve_response_code( $response );
			$where = (string) wp_remote_retrieve_header( $response, 'location' );
			$next  = 0 === strpos( $where, '/' ) ? home_url( $where ) : $where;
			// Una redirección a la misma dirección (la que pone una cookie de consentimiento o del servidor) no es la regla:
			// se sigue con sus cookies, como un navegador.
			if ( $code >= 300 && $code < 400 && '' !== $where && self::same_path( $next, $target ) ) {
				$target = add_query_arg( 'digitalisimo-migration-check', $mark, $next );
				continue;
			}
			// Sin el eco de Migración, la respuesta llegó de una caché (revisión crítica 4).
			if ( $mark !== (string) wp_remote_retrieve_header( $response, 'x-digitalisimo-migration-check' ) ) {
				return array( $code, $where, 'stale' );
			}
			break;
		}
		return array( $code, $where );
	}

	/** Marca de una comprobación: siempre con punto, sea cual sea la configuración regional (revisión crítica 4). */
	public static function mark() {
		return sprintf( '%.4F', microtime( true ) );
	}

	/** ¿La misma dirección, sin esquema, consulta, ancla ni barra final? Pura. */
	public static function same_path( $a, $b ) {
		$clean = static function ( $url ) {
			$url = (string) preg_replace( '#[?\#].*$#', '', (string) $url );
			return rtrim( strtolower( (string) preg_replace( '#^https?://#i', '', $url ) ), '/' );
		};
		return $clean( $a ) === $clean( $b );
	}

	/**
	 * Una categoría (o etiqueta) con entradas del sitio en curso: también se compara su <head> al retirar un plugin SEO.
	 * Con el sitio conmutado (red), por su id. '' si no hay.
	 */
	public static function term_url() {
		if ( ! function_exists( 'get_terms' ) ) {
			return '';
		}
		foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
			$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true, 'number' => 1, 'orderby' => 'count', 'order' => 'DESC' ) );
			if ( is_array( $terms ) && $terms && is_object( $terms[0] ) ) {
				if ( function_exists( 'ms_is_switched' ) && ms_is_switched() ) {
					return add_query_arg( array( 'category' === $taxonomy ? 'cat' : 'tag_id' => (int) $terms[0]->term_id ), home_url( '/' ) );
				}
				$link = get_term_link( $terms[0] );
				return is_string( $link ) ? $link : '';
			}
		}
		return '';
	}

	/**
	 * Formato de la huella de texto (`v`): 2 = cada etiqueta separa palabras, sin relacionados al azar y con el pie
	 * (Migración, segunda tanda de Porto); 3 = además el <head> que ve Google (fase 2b de SEO): el texto se compara igual
	 * que con 2. Una huella sin `v` es de la regla anterior (format() la reconoce).
	 */
	const FORMAT = 3;

	/** Formato de una huella guardada (1 si no lo lleva: la regla de antes). Pura. */
	public static function format( array $snapshot ) {
		return max( 1, (int) ( $snapshot['v'] ?? 1 ) );
	}

	/** Palabras guardadas del pie por URL. */
	const FOOTER_WORDS = 120;

	/** Palabras visibles (3 letras o más, en minúsculas, sin repetir) de un HTML, en un orden sin sesgo (hash). Pura. */
	public static function words( $html ) {
		// Cada etiqueta separa palabras: «días</p><p>Cita» son dos, se pinte el HTML con saltos de línea o sin ellos.
		$text = html_entity_decode( wp_strip_all_tags( (string) preg_replace( '#<[^>]*>#', ' ', (string) $html ) ), ENT_QUOTES, 'UTF-8' );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		preg_match_all( '/[\p{L}\p{N}]{3,}/u', $text, $match );
		$words = array_values( array_unique( $match[0] ) );
		usort( $words, static function ( $a, $b ) {
			return strcmp( md5( $a ), md5( $b ) );
		} );
		return $words;
	}

	/**
	 * El pie del sitio: el primer `<footer>` con id o clase `footer`, `site-footer` o `elementor-location-footer` (Hello,
	 * el tema propio, el constructor de Porto y el pie del Theme Builder) o `<div id="footer">` (el pie clásico de Porto,
	 * `footer/footer_N.php`) o un `<div>` del Theme Builder (`elementor-location-footer`); si no hay ninguno, el último
	 * `<footer>`; '' si no hay. Lo de dentro (el `<footer>` de una entrada o de una cita) no lo corta. Pura.
	 */
	public static function footer_html( $html ) {
		$html = (string) $html;
		if ( ! preg_match_all( '#<(footer|div)\b([^>]*)>#i', $html, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			return '';
		}
		$pick  = null;
		$plain = array();
		foreach ( $tags as $tag ) {
			$name  = strtolower( (string) $tag[1][0] );
			$attrs = (string) $tag[2][0];
			// `(?<![\w-])`: ni `data-id` ni `data-class` (revisión crítica, 2026-11-30).
			$id    = preg_match( '#(?<![\w-])id=(["\'])(.*?)\1#i', $attrs, $i ) ? strtolower( trim( $i[2] ) ) : '';
			$class = preg_match( '#(?<![\w-])class=(["\'])(.*?)\1#is', $attrs, $c ) ? preg_split( '/\s+/', strtolower( trim( $c[2] ) ) ) : array();
			if ( 'footer' === $name ? ( in_array( $id, array( 'footer', 'site-footer' ), true ) || array_intersect( $class, array( 'footer', 'site-footer', 'elementor-location-footer' ) ) ) : ( 'footer' === $id || in_array( 'elementor-location-footer', $class, true ) ) ) {
				$pick = $tag;
				break;
			}
			if ( 'footer' === $name ) {
				$plain[] = $tag;
			}
		}
		if ( null === $pick && $plain ) {
			// Sin marca: el último `<footer>` que no esté dentro de otro.
			$pick = end( $plain );
			foreach ( array_reverse( $plain ) as $tag ) {
				$before = strtolower( substr( $html, 0, (int) $tag[0][1] ) );
				if ( substr_count( $before, '<footer' ) === substr_count( $before, '</footer' ) ) {
					$pick = $tag;
					break;
				}
			}
		}
		if ( null === $pick ) {
			return '';
		}
		$start = (int) $pick[0][1] + strlen( (string) $pick[0][0] );
		$end   = self::close_of( $html, strtolower( (string) $pick[1][0] ), $start );
		return substr( $html, $start, max( 0, $end - $start ) );
	}

	/** Posición del cierre de la etiqueta `$tag` abierta justo antes de `$from` (contando las del mismo nombre de dentro). */
	private static function close_of( $html, $tag, $from, $to_end = true ) {
		$depth = 1;
		if ( preg_match_all( '#<(/?)' . preg_quote( (string) $tag, '#' ) . '\b[^>]*>#i', (string) $html, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER, (int) $from ) ) {
			foreach ( $m as $hit ) {
				$depth += '/' === $hit[1][0] ? -1 : 1;
				if ( 0 === $depth ) {
					return (int) $hit[0][1];
				}
			}
		}
		return $to_end ? strlen( (string) $html ) : -1;
	}

	/** Clases de los bloques que WooCommerce llena al azar en cada visita. */
	const RANDOM_BLOCKS = array( 'related', 'upsells', 'up-sells', 'cross-sells' );

	/** El HTML sin los bloques de relacionados, ventas dirigidas y ventas cruzadas (`<div|section class="related products">`…). Pura. */
	public static function drop_random( $html ) {
		$html = (string) $html;
		$at   = 0;
		$guard = 0;
		while ( $guard++ < 50 && preg_match( '#<(div|section|aside)\b[^>]*(?<![\w-])class=(["\'])([^"\']*)\2[^>]*>#i', $html, $m, PREG_OFFSET_CAPTURE, $at ) ) {
			$tokens = preg_split( '/\s+/', strtolower( trim( (string) $m[3][0] ) ) );
			$start  = (int) $m[0][1];
			$open   = $start + strlen( (string) $m[0][0] );
			if ( ! array_intersect( $tokens, self::RANDOM_BLOCKS ) || ( ! in_array( 'products', $tokens, true ) && ! in_array( 'cross-sells', $tokens, true ) ) ) {
				$at = $open;
				--$guard;
				continue;
			}
			$end = self::close_of( $html, strtolower( (string) $m[1][0] ), $open, false );
			if ( $end < 0 ) {
				// Sin su cierre (HTML cortado o mal formado): se deja tal cual, nunca se descarta el resto de la página.
				$at = $open;
				continue;
			}
			$html = substr( $html, 0, $start ) . ' ' . (string) substr( $html, $end );
			$at   = $start;
		}
		return $html;
	}

	/**
	 * ¿Conserva el pie su texto? Pura: compara las palabras del pie de antes (`footer` de fingerprint()) con las del pie de
	 * después. null si antes no había un pie con texto que comparar (menos de 3 palabras). [ok|null, motivo].
	 *
	 * @return array{0:?bool,1:string}
	 */
	public static function compare_footer( array $before, array $after ) {
		$old = (array) ( $before['footer'] ?? array() );
		if ( count( $old ) < 3 ) {
			return array( null, '' );
		}
		$kept  = count( array_intersect( $old, (array) ( $after['footer'] ?? array() ) ) );
		$share = $kept / count( $old );
		if ( $share < self::OVERLAP ) {
			return array( false, sprintf( 'El pie de página sólo conserva el %d %% del texto que tenía.', (int) floor( $share * 100 ) ) );
		}
		return array( true, '' );
	}

	/**
	 * Huella de estilo de una respuesta: hojas enlazadas (handle de WordPress y ruta sin dominio ni consulta), bloques
	 * de estilo con id, el hash del CSS adicional y la clase del kit del constructor. Pura.
	 *
	 * @return array{sheets:array<int,array{0:string,1:string}>,inline:string[],custom:string,kit:string}
	 */
	public static function styles( $body ) {
		$body = (string) $body;
		$out  = array( 'sheets' => array(), 'inline' => array(), 'custom' => '', 'kit' => '' );
		if ( preg_match_all( '#<link\b[^>]*>#i', $body, $links ) ) {
			foreach ( $links[0] as $tag ) {
				if ( ! preg_match( '#\brel=(["\']?)stylesheet\1#i', $tag ) || ! preg_match( '#\bhref=(["\'])(.*?)\1#i', $tag, $href ) ) {
					continue;
				}
				$id   = preg_match( '#\bid=(["\'])(.*?)\1#i', $tag, $m ) ? (string) preg_replace( '/-css$/', '', $m[2] ) : '';
				$path = (string) preg_replace( '#^(?:https?:)?//[^/]+#i', '', html_entity_decode( $href[2], ENT_QUOTES ) );
				$out['sheets'][] = array( $id, (string) preg_replace( '/[?#].*$/', '', $path ) );
			}
		}
		if ( preg_match_all( '#<style\b[^>]*\bid=(["\'])(.*?)\1[^>]*>(.*?)</style>#is', $body, $styles, PREG_SET_ORDER ) ) {
			foreach ( $styles as $style ) {
				$out['inline'][] = (string) $style[2];
				if ( 'wp-custom-css' === $style[2] ) {
					$out['custom'] = md5( trim( (string) $style[3] ) );
				}
			}
		}
		if ( preg_match( '#<body\b[^>]*\bclass=(["\'])(.*?)\1#is', $body, $class ) && preg_match( '/(?:^|\s)(elementor-kit-\d+)(?:\s|$)/', $class[2], $kit ) ) {
			$out['kit'] = $kit[1];
		}
		return $out;
	}

	/** Hojas de Hello y la equivalente del tema propio en paridad (mismo archivo, sin cambios). */
	const PARITY_SHEETS = array(
		'hello-elementor'               => 'digitalisimo-theme-parity-reset',
		'hello-elementor-theme-style'   => 'digitalisimo-theme-parity',
		'hello-elementor-header-footer' => 'digitalisimo-theme-parity-header-footer',
	);

	/**
	 * ¿Sigue pintándose lo mismo tras cambiar de tema? Pura: compara la huella de estilo de justo antes del cambio con la
	 * de después. Las hojas de Hello deben tener su equivalente del tema propio; todas las demás (también las del tema
	 * hijo, que el tema propio vuelve a cargar desde su carpeta), los bloques de estilo con id que no son de Hello, el
	 * CSS adicional y la clase del kit, seguir ahí. Devuelve [ok|null, motivo]; null si antes no había huella de estilo.
	 * Con `$from` = 'porto' o 'porto:<carpeta del hijo>' (cambio desde Porto o un hijo suyo), las hojas y los bloques de Porto, de su hijo, de
	 * porto-functionality y de sus estilos generados se esperan fuera: lo que pintaban ya lo pintan las plantillas, el
	 * kit y el CSS que dejó la conversión de Porto. Lo demás se compara igual.
	 *
	 * @return array{0:?bool,1:string}
	 */
	public static function compare_styles( array $before, array $after, $from = '' ) {
		$was = (array) ( $before['styles'] ?? array() );
		if ( ! $was || (int) ( $before['status'] ?? 0 ) < 200 || (int) ( $before['status'] ?? 0 ) >= 300 ) {
			return array( null, 'Justo antes de cambiar el tema no se pudo leer cómo se pintaba.' );
		}
		$now     = (array) ( $after['styles'] ?? array() );
		// `porto` o `porto:<carpeta del hijo>`.
		$porto   = 0 === strpos( (string) $from, 'porto' );
		$dirs    = $porto ? array_values( array_filter( array_slice( explode( ':', (string) $from ), 1 ) ) ) : array();
		$ids     = array();
		$paths   = array();
		$pairs   = array();
		$copies  = array();
		foreach ( (array) ( $now['sheets'] ?? array() ) as $sheet ) {
			if ( preg_match( '#/digitalisimo-theme/child/([^/]+)/(.+)$#', (string) $sheet[1], $m ) ) {
				// La copia del tema hijo que sirve el tema propio desde uploads (1.0.2): mismo archivo, verificado por sha256.
				$copies[ (string) $sheet[0] . '|' . $m[1] . '/' . $m[2] ] = true;
			}
			$ids[ (string) $sheet[0] ]                              = true;
			$paths[ (string) $sheet[1] ]                            = true;
			$pairs[ (string) $sheet[0] . '|' . (string) $sheet[1] ] = true;
		}
		$missing       = array();
		$missing_paths = array();
		foreach ( (array) ( $was['sheets'] ?? array() ) as $sheet ) {
			list( $id, $path ) = array( (string) $sheet[0], (string) $sheet[1] );
			if ( isset( self::PARITY_SHEETS[ $id ] ) ) {
				if ( ! isset( $ids[ self::PARITY_SHEETS[ $id ] ] ) ) {
					$missing[] = $id . ' (su equivalente ' . self::PARITY_SHEETS[ $id ] . ')';
				}
				continue;
			}
			if ( false !== strpos( $path, '/themes/hello-elementor/' ) ) {
				continue; // Otro archivo de Hello sin equivalente declarado: lo informa la paridad del tema.
			}
			if ( $porto && self::porto_sheet( $id, $path, $dirs ) ) {
				continue;
			}
			// El mismo handle con otra ruta (p. ej. una hoja del hijo que ahora apunta a la carpeta del tema propio) no es
			// la misma hoja: sólo valen el mismo par handle y ruta o, sin handle, la misma ruta.
			if ( isset( $pairs[ $id . '|' . $path ] ) || ( '' === $id && isset( $paths[ $path ] ) ) ) {
				continue;
			}
			// La misma hoja del hijo servida ahora desde su copia en uploads (mismo handle y mismo archivo dentro del hijo).
			if ( preg_match( '#/themes/([^/]+)/(.+)$#', $path, $m ) && isset( $copies[ $id . '|' . $m[1] . '/' . $m[2] ] ) ) {
				continue;
			}
			$missing[]       = '' !== $id ? $id : $path;
			$missing_paths[] = $path;
		}
		$combined = array_filter( $missing_paths, static function ( $sheet ) {
			return (bool) preg_match( '#/(cache|autoptimize|litespeed|wp-rocket|wpo-minify|w3tc|fvm)/#i', (string) $sheet );
		} );
		if ( $missing_paths && count( $combined ) === count( $missing_paths ) && count( $missing_paths ) === count( $missing ) ) {
			// Un plugin de caché combina las hojas con un nombre que cambia en cada regeneración: no se puede comparar.
			return array( false, sprintf( 'Después de cambiar el tema cambiaron las hojas combinadas por un plugin de caché u optimización (%s): con la combinación activa no se puede comprobar que se pinte igual. Desactiva la combinación de CSS mientras corre Migrar y vuelve a pulsarlo, o cambia el tema en Apariencia.', implode( ', ', array_slice( $missing, 0, 3 ) ) ) );
		}
		if ( $missing ) {
			return array( false, sprintf( 'Después de cambiar el tema faltan hojas de estilo que se cargaban antes: %s.', implode( ', ', array_slice( $missing, 0, 5 ) ) ) );
		}
		$hello_inline = array( 'hello-elementor-inline-css', 'hello-elementor-theme-style-inline-css', 'hello-elementor-header-footer-inline-css' );
		$gone         = array_values( array_diff( array_filter( (array) ( $was['inline'] ?? array() ), static function ( $id ) use ( $hello_inline, $porto ) {
			if ( $porto && 1 === preg_match( '/^(porto|styles-child|classic-theme-styles|wp-block-library-theme)/i', (string) $id ) ) {
				// Bloques de Porto (variables, estilos dinámicos, constructor), que sustituye la conversión, y los del núcleo que
				// dependen del tema: los de un tema clásico sin theme.json y los de `wp-block-styles`, que Porto declara.
				return false;
			}
			return ! in_array( (string) $id, $hello_inline, true ); // Sólo los de Hello: el bloque de un hijo sí cuenta.
		} ), (array) ( $now['inline'] ?? array() ) ) );
		if ( in_array( 'wp-custom-css', $gone, true ) ) {
			return array( false, 'Después de cambiar el tema falta el CSS adicional del sitio.' );
		}
		if ( $gone ) {
			return array( false, sprintf( 'Después de cambiar el tema faltan bloques de estilo: %s.', implode( ', ', array_slice( $gone, 0, 5 ) ) ) );
		}
		if ( '' !== (string) ( $was['custom'] ?? '' ) && (string) $was['custom'] !== (string) ( $now['custom'] ?? '' ) ) {
			return array( false, 'Después de cambiar el tema el CSS adicional no es el mismo.' );
		}
		if ( (string) ( $was['kit'] ?? '' ) !== (string) ( $now['kit'] ?? '' ) ) {
			return array( false, sprintf( 'Después de cambiar el tema el kit del constructor (colores y tipografías globales) no se aplica igual (%s → %s).', '' !== (string) ( $was['kit'] ?? '' ) ? $was['kit'] : 'ninguno', '' !== (string) ( $now['kit'] ?? '' ) ? $now['kit'] : 'ninguno' ) );
		}
		return array( true, '' );
	}

	/**
	 * ¿Es una hoja de Porto? Por su ruta (el tema, cualquier hijo cuyo `Template` sea porto en `$child_dirs`, los estilos
	 * que genera en uploads/porto_styles, sus fuentes propias de Redux, que la conversión lleva al kit, y el plugin
	 * porto-functionality, y las fuentes de Google del kit, que la conversión cambia por las de Porto al cambiar de tema) o
	 * por su handle (porto-*, styles-child, redux-custom-fonts, elementor-gf-*). Pura.
	 */
	public static function porto_sheet( $id, $path, array $child_dirs = array() ) {
		if ( 1 === preg_match( '#/themes/porto/|/uploads/porto_styles/|/uploads/redux/custom-fonts/|/uploads/elementor/google-fonts/|/plugins/porto-functionality/#i', (string) $path ) || 1 === preg_match( '/^(porto|styles-child|redux-custom-fonts|classic-theme-styles|wp-block-library-theme|elementor-gf-)/i', (string) $id ) ) {
			return true;
		}
		foreach ( $child_dirs as $dir ) {
			if ( '' !== (string) $dir && false !== strpos( (string) $path, '/themes/' . $dir . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/** Huella de una URL (con `error` si no respondió y `login` si redirige al acceso). Con $limit 0, todas las palabras. */
	public static function snapshot( $url, $limit = self::WORDS, $format = self::FORMAT ) {
		$result = self::fetch( $url );
		if ( is_wp_error( $result ) ) {
			return array( 'status' => 0, 'fatal' => false, 'words' => array(), 'error' => $result->get_error_message() );
		}
		return self::fingerprint( $result[0], $result[1], $limit, $format ) + ( 'login' === ( $result[2] ?? '' ) ? array( 'login' => true ) : array() ) + ( 'stale' === ( $result[2] ?? '' ) ? array( 'stale' => true ) : array() );
	}

	/**
	 * ¿Falló una respuesta de fetch()? '' si no; si sí, el final de una frase («respondió HTTP 500.», «mostró un error de
	 * PHP.»). Una petición que no llegó no cuenta aquí: la comparación de después la detecta. Pura.
	 *
	 * @param array|\WP_Error $result
	 */
	public static function broken( $result ) {
		if ( ! is_array( $result ) ) {
			return '';
		}
		if ( (int) ( $result[0] ?? 0 ) >= 500 ) {
			return sprintf( 'respondió HTTP %d.', (int) $result[0] );
		}
		return ! empty( self::fingerprint( (int) ( $result[0] ?? 0 ), (string) ( $result[1] ?? '' ), 1 )['fatal'] ) ? 'mostró un error de PHP.' : '';
	}

	/**
	 * Marca como no comparables las URL de un sitio que dan todas el mismo texto (una página de mantenimiento, de
	 * «próximamente», un muro de acceso o un reto de un cortafuegos): ahí no se ve el sitio. Con una sola URL no se puede
	 * saber. Pura: recibe y devuelve huellas.
	 *
	 * @param array<string,array> $snaps
	 * @return array<string,array>
	 */
	public static function mark_uniform( array $snaps ) {
		$seen = array();
		foreach ( $snaps as $key => $snap ) {
			$words = (array) ( $snap['words'] ?? array() );
			sort( $words );
			$seen[ $key ] = md5( implode( ' ', $words ) );
		}
		if ( count( $snaps ) >= 2 && 1 === count( array_unique( $seen ) ) ) {
			foreach ( array_keys( $snaps ) as $key ) {
				$snaps[ $key ]['uniform'] = true;
			}
		}
		return $snaps;
	}

	/**
	 * ¿Responde igual? Pura. Una URL que antes no respondía bien no se puede comparar (null). Devuelve [ok|null, motivo].
	 *
	 * @return array{0:?bool,1:string}
	 */
	public static function compare( array $before, array $after, $theme = '' ) {
		$was = (int) ( $before['status'] ?? 0 );
		if ( ! empty( $before['login'] ) ) {
			return array( null, 'Antes de migrar pedía iniciar sesión: no se ve el sitio.' );
		}
		if ( $was < 200 || $was >= 300 || ! empty( $before['fatal'] ) ) {
			return array( null, 'Antes de migrar no respondía bien' . ( ! empty( $before['error'] ) ? ' (' . $before['error'] . ')' : ' (HTTP ' . $was . ')' ) . '.' );
		}
		if ( ! empty( $before['uniform'] ) ) {
			return array( null, 'Antes de migrar todas sus páginas daban el mismo texto (mantenimiento, «próximamente», acceso o un cortafuegos): no se ve el sitio.' );
		}
		if ( ! (array) ( $before['words'] ?? array() ) ) {
			return array( null, 'Antes de migrar no tenía texto visible que comparar.' );
		}
		$now = (int) ( $after['status'] ?? 0 );
		if ( $now < 200 || $now >= 300 ) {
			return array( false, ! empty( $after['error'] ) ? 'No respondió: ' . $after['error'] : sprintf( 'Respondía HTTP %d y ahora HTTP %d.', $was, $now ) );
		}
		if ( ! empty( $after['fatal'] ) ) {
			return array( false, 'Muestra un error de PHP.' );
		}
		if ( '' !== (string) $theme && ! in_array( (string) $theme, (array) ( $after['themes'] ?? array() ), true ) ) {
			// Tras cambiar de tema, el HTML tiene que enlazar sus archivos: si no, llegó de una caché de antes.
			return array( false, 'No enlaza los archivos del tema nuevo: la respuesta parece venir de una caché de antes de migrar.' );
		}
		$old = (array) ( $before['words'] ?? array() );
		$kept  = count( array_intersect( $old, (array) ( $after['words'] ?? array() ) ) );
		$share = $kept / count( $old );
		if ( $share < self::OVERLAP ) {
			return array( false, sprintf( 'Sólo conserva el %d %% del texto visible que tenía.', (int) floor( $share * 100 ) ) );
		}
		return array( true, '' );
	}
}
