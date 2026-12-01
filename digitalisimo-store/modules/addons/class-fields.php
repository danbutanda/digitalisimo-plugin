<?php
/**
 * Complementos de producto: el formato de cada campo y lo que vale lo que el cliente eligió (docs/TIENDA.md §2.1).
 * Escrito por DIGITALÍSIMO desde la idea de Product Add-Ons, con su mismo formato guardado (la meta `_product_addons` de
 * cada producto y de cada grupo `global_product_addon`) para que un sitio que venía del original conserve todo.
 *
 * Tipos: multiple_choice (lista, opción única o imágenes), checkbox (casillas), custom_text y custom_textarea (texto),
 * input_multiplier (número que multiplica el precio), custom_price (el cliente pone el monto), datepicker (fecha),
 * file_upload (archivo) y heading (título, sin valor).
 * Cobro: quantity_based (por pieza), flat_fee (una vez por renglón) o percentage_based (porcentaje del precio).
 *
 * Puro salvo las funciones de texto de WordPress: no lee ni escribe la base.
 */
namespace Digitalisimo\Store\Addons;

defined( 'ABSPATH' ) || exit;

final class Fields {
	const TYPES       = array( 'multiple_choice', 'checkbox', 'custom_text', 'custom_textarea', 'input_multiplier', 'custom_price', 'datepicker', 'file_upload', 'heading' );
	const PRICE_TYPES = array( 'quantity_based', 'flat_fee', 'percentage_based' );
	const DISPLAYS    = array( 'select', 'radiobutton', 'images' );
	const RESTRICT    = array( 'any_text', 'only_letters', 'only_numbers', 'only_letters_numbers', 'email' );
	/** Ningún monto de un complemento pasa de esto (ni negativo para lo que escribe el cliente). */
	const MAX_PRICE = 1000000000;
	const MAX_ADDONS  = 200;
	/** Opciones por campo al escribir desde la pantalla o el MCP (al leer lo guardado no hay tope). */
	const MAX_OPTIONS = 500;

	/** Etiquetas en español para el escritorio y el MCP. */
	const TYPE_LABELS = array(
		'multiple_choice'  => 'Elegir una opción',
		'checkbox'         => 'Casillas (una o varias)',
		'custom_text'      => 'Texto corto',
		'custom_textarea'  => 'Texto largo',
		'input_multiplier' => 'Cantidad (multiplica su precio)',
		'custom_price'     => 'Monto que pone el cliente',
		'datepicker'       => 'Fecha',
		'file_upload'      => 'Archivo',
		'heading'          => 'Título (sin valor)',
	);
	const PRICE_LABELS = array(
		'quantity_based'   => 'Por pieza',
		'flat_fee'         => 'Una vez por renglón',
		'percentage_based' => 'Porcentaje del precio',
	);

	/**
	 * Limpia un campo (del original, de la pantalla o del MCP). Devuelve array( campo, '' ) o array( null, motivo ).
	 *
	 * Al leer lo guardado ($strict false) se acepta todo lo que el dueño puso (precios negativos, cualquier cantidad de
	 * opciones, textos largos): lo que se lee no se recorta. Lo que llega de la pantalla o del MCP ($strict true) tiene
	 * topes y no admite un precio negativo en «cantidad» (multiplicado por lo que escriba el cliente, dejaría gratis el
	 * producto). Sólo un tipo desconocido o un campo sin nombre no se pueden leer: Groups los conserva tal cual.
	 *
	 * @param mixed $raw         Campo.
	 * @param int   $fallback_id ID fijo si no trae uno (datos viejos del original).
	 * @param bool  $strict      Lo que llega para guardarse (con topes) o lo ya guardado (sin recortar).
	 * @return array
	 */
	public static function normalize( $raw, $fallback_id = 0, $strict = true ) {
		$raw = is_object( $raw ) ? json_decode( wp_json_encode( $raw ), true ) : $raw;
		if ( ! is_array( $raw ) ) {
			return array( null, 'Cada complemento debe ser un objeto con name y type.' );
		}
		$type = isset( $raw['type'] ) && is_string( $raw['type'] ) ? $raw['type'] : '';
		// Formatos viejos del original (antes de 3.0): «radiobutton» y «select» eran tipos.
		$display = isset( $raw['display'] ) && in_array( $raw['display'], self::DISPLAYS, true ) ? $raw['display'] : '';
		if ( 'radiobutton' === $type || 'select' === $type ) {
			$display = $type;
			$type    = 'multiple_choice';
		}
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return array( null, sprintf( 'Tipo de complemento no válido: «%s». Usa: %s.', $type, implode( ', ', self::TYPES ) ) );
		}
		$cut  = $strict ? 120 : 0;
		$name = isset( $raw['name'] ) && is_scalar( $raw['name'] ) ? self::text( (string) $raw['name'], $cut ) : '';
		if ( '' === $name ) {
			return array( null, 'Cada complemento necesita un nombre (name).' );
		}
		$price_type = isset( $raw['price_type'] ) && in_array( $raw['price_type'], self::PRICE_TYPES, true ) ? $raw['price_type'] : 'quantity_based';
		$addon      = array(
			// Sin ID (datos viejos del original): uno fijo por su lugar, para que el campo se llame igual en cada petición.
			'id'                 => isset( $raw['id'] ) && is_numeric( $raw['id'] ) && (float) $raw['id'] > 0 ? (int) $raw['id'] : ( $fallback_id > 0 ? (int) $fallback_id : self::new_id() ),
			'name'               => $name,
			'title_format'       => isset( $raw['title_format'] ) && in_array( $raw['title_format'], array( 'label', 'heading', 'hide' ), true ) ? $raw['title_format'] : 'label',
			'description_enable' => ! empty( $raw['description_enable'] ) || ( ! isset( $raw['description_enable'] ) && ! empty( $raw['description'] ) ) ? 1 : 0,
			'description'        => isset( $raw['description'] ) && is_scalar( $raw['description'] ) ? self::html( (string) $raw['description'] ) : '',
			'placeholder_enable' => ! empty( $raw['placeholder'] ) ? 1 : 0,
			'placeholder'        => isset( $raw['placeholder'] ) && is_scalar( $raw['placeholder'] ) ? self::text( (string) $raw['placeholder'], $cut ) : '',
			'type'               => $type,
			'display'            => 'multiple_choice' === $type ? ( '' !== $display ? $display : 'select' ) : '',
			'position'           => isset( $raw['position'] ) ? max( 0, (int) $raw['position'] ) : 0,
			'required'           => 'heading' !== $type && ! empty( $raw['required'] ) && 'no' !== $raw['required'] ? 1 : 0,
			// Si la clave existe (datos del original o de la pantalla), manda; si no, un mínimo o máximo la encienden.
			'restrictions'       => array_key_exists( 'restrictions', $raw ) ? ( ! empty( $raw['restrictions'] ) ? 1 : 0 ) : ( isset( $raw['min'] ) || isset( $raw['max'] ) ? 1 : 0 ),
			'restrictions_type'  => isset( $raw['restrictions_type'] ) && in_array( $raw['restrictions_type'], self::RESTRICT, true ) ? $raw['restrictions_type'] : 'any_text',
			'adjust_price'       => ! empty( $raw['adjust_price'] ) || ( ! isset( $raw['adjust_price'] ) && isset( $raw['price'] ) && (float) $raw['price'] ) ? 1 : 0,
			'price_type'         => 'custom_price' === $type ? 'quantity_based' : $price_type,
			'price'              => self::money( isset( $raw['price'] ) ? $raw['price'] : 0, ! $strict || 'input_multiplier' !== $type ),
			'min'                => isset( $raw['min'] ) && is_numeric( $raw['min'] ) ? max( 0, 0 + $raw['min'] ) : 0,
			'max'                => isset( $raw['max'] ) && is_numeric( $raw['max'] ) ? max( 0, 0 + $raw['max'] ) : 0,
			'default'            => isset( $raw['default'] ) && is_scalar( $raw['default'] ) ? (string) $raw['default'] : '',
		);
		if ( null === $addon['price'] ) {
			return array( null, 'input_multiplier' === $type ? sprintf( '«%s»: el precio de una cantidad no puede ser negativo (el cliente podría dejar gratis el producto).', $name ) : sprintf( '«%s»: el precio debe ser un número.', $name ) );
		}
		if ( in_array( $type, array( 'multiple_choice', 'checkbox' ), true ) ) {
			$options = array();
			$list    = isset( $raw['options'] ) && is_array( $raw['options'] ) ? array_values( $raw['options'] ) : array();
			if ( $strict && count( $list ) > self::MAX_OPTIONS ) {
				return array( null, sprintf( '«%s»: hasta %d opciones.', $name, self::MAX_OPTIONS ) );
			}
			foreach ( $list as $option ) {
				$option = is_object( $option ) ? (array) $option : $option;
				$option = is_scalar( $option ) ? array( 'label' => (string) $option ) : $option;
				$label  = is_array( $option ) && isset( $option['label'] ) && is_scalar( $option['label'] ) ? self::text( (string) $option['label'], $cut ) : '';
				if ( '' === $label ) {
					continue;
				}
				$price = self::money( isset( $option['price'] ) ? $option['price'] : 0, true );
				if ( null === $price ) {
					return array( null, sprintf( '«%s» / «%s»: el precio debe ser un número.', $name, $label ) );
				}
				$options[] = array(
					'label'      => $label,
					'price'      => $price,
					'image'      => isset( $option['image'] ) && is_numeric( $option['image'] ) ? (string) absint( $option['image'] ) : '',
					'price_type' => isset( $option['price_type'] ) && in_array( $option['price_type'], self::PRICE_TYPES, true ) ? $option['price_type'] : $addon['price_type'],
					'visibility' => isset( $option['visibility'] ) && ( 0 === $option['visibility'] || '0' === $option['visibility'] || false === $option['visibility'] ) ? 0 : 1,
				);
			}
			if ( ! $options ) {
				return array( null, sprintf( '«%s» necesita al menos una opción con nombre.', $name ) );
			}
			$addon['options'] = $options;
		}
		if ( 'file_upload' === $type ) {
			$addon['limit_file_types']   = 1;
			$addon['allowed_file_types'] = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf' );
		}
		return array( $addon, '' );
	}

	/**
	 * Limpia una lista de campos (descarta los que no tienen nombre, como el original).
	 *
	 * @param mixed $list Campos.
	 * @return array array( campos, '' ) o array( null, motivo ).
	 */
	public static function normalize_list( $list ) {
		$list = is_object( $list ) ? json_decode( wp_json_encode( $list ), true ) : $list;
		if ( ! is_array( $list ) ) {
			return array( null, 'Los complementos van en una lista.' );
		}
		if ( count( $list ) > self::MAX_ADDONS ) {
			return array( null, sprintf( 'Hasta %d complementos por producto o grupo.', self::MAX_ADDONS ) );
		}
		$out = array();
		$ids = array();
		foreach ( array_values( $list ) as $position => $raw ) {
			list( $addon, $error ) = self::normalize( $raw );
			if ( ! $addon ) {
				return array( null, $error );
			}
			while ( in_array( $addon['id'], $ids, true ) ) {
				$addon['id'] = self::new_id();
			}
			$ids[]             = $addon['id'];
			$addon['position'] = $position;
			$out[]             = $addon;
		}
		return array( $out, '' );
	}

	/** Un ID nuevo (exacto en JSON y JavaScript). */
	public static function new_id() {
		return random_int( 1, 9007199254740991 );
	}

	/**
	 * Un monto: número con punto o coma decimal, entre -MAX y MAX. null si no es número.
	 *
	 * @param mixed $value    Monto.
	 * @param bool  $negative ¿Se acepta negativo? (sólo lo que pone el dueño: un descuento en una opción).
	 * @return float|null
	 */
	public static function money( $value, $negative = false ) {
		if ( '' === $value || null === $value || false === $value ) {
			return 0.0;
		}
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$value = str_replace( array( ' ', '$' ), '', (string) $value );
		if ( preg_match( '/^-?\d+,\d{1,2}$/', $value ) ) {
			$value = str_replace( ',', '.', $value );
		}
		$value = str_replace( ',', '', $value );
		if ( ! is_numeric( $value ) ) {
			return null;
		}
		$value = (float) $value;
		if ( ! is_finite( $value ) || abs( $value ) > self::MAX_PRICE || ( $value < 0 && ! $negative ) ) {
			return null;
		}
		return round( $value, 6 );
	}

	/** Texto sin etiquetas; con $length > 0, recortado. */
	private static function text( $text, $length ) {
		$text = trim( wp_strip_all_tags( $text ) );
		if ( $length <= 0 ) {
			return $text;
		}
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
	}

	/** Descripción con el HTML que WordPress permite en una entrada (enlaces, negritas, listas). */
	private static function html( $text ) {
		return trim( function_exists( 'wp_kses_post' ) ? wp_kses_post( $text ) : wp_strip_all_tags( $text ) );
	}

	/** Clave corta de una opción para formularios viejos (la del original: su nombre en minúsculas y con guiones). */
	public static function slug( $label ) {
		$slug = function_exists( 'sanitize_title' ) ? sanitize_title( $label ) : strtolower( preg_replace( '/[^A-Za-z0-9]+/', '-', $label ) );
		return strtolower( trim( $slug, '-' ) );
	}

	/**
	 * La opción guardada (carrito, pedido): por su nombre exacto y, si no, por su clave. Nunca por su posición: una opción
	 * que se llama «2» es la que se llama «2».
	 *
	 * @return int|null Índice.
	 */
	public static function label_index( array $addon, $label ) {
		if ( ! isset( $addon['options'] ) || ! is_scalar( $label ) ) {
			return null;
		}
		foreach ( $addon['options'] as $i => $option ) {
			if ( (string) $label === $option['label'] ) {
				return (int) $i;
			}
		}
		foreach ( $addon['options'] as $i => $option ) {
			if ( strtolower( (string) $label ) === self::slug( $option['label'] ) ) {
				return (int) $i;
			}
		}
		return null;
	}

	/**
	 * La opción elegida: por su número (0, 1…), por su nombre, por su clave o por la clave con «-n» del original.
	 *
	 * @return int|null Índice.
	 */
	public static function option_index( array $addon, $value ) {
		if ( ! isset( $addon['options'] ) || ! is_scalar( $value ) ) {
			return null;
		}
		$value = (string) $value;
		if ( preg_match( '/^\d+$/', $value ) && isset( $addon['options'][ (int) $value ] ) ) {
			return (int) $value;
		}
		foreach ( $addon['options'] as $i => $option ) {
			$slug = self::slug( $option['label'] );
			if ( $value === $option['label'] || strtolower( $value ) === $slug || strtolower( $value ) === $slug . '-' . ( $i + 1 ) ) {
				return (int) $i;
			}
		}
		return null;
	}

	/**
	 * Lo que el cliente eligió en un campo, ya validado: los renglones del carrito (formato del original: name, value,
	 * price, field_name, field_type, id, price_type). Vacío si no eligió nada.
	 *
	 * @param array $addon Campo limpio (con field_name).
	 * @param mixed $value Lo enviado (número de opción, nombre, texto, número, fecha AAAA-MM-DD o la dirección del archivo
	 *                     ya subido).
	 * @return array|\WP_Error
	 */
	public static function entries( array $addon, $value ) {
		$name = $addon['name'];
		$base = array( 'name' => $name, 'field_name' => isset( $addon['field_name'] ) ? $addon['field_name'] : '', 'field_type' => $addon['type'], 'id' => $addon['id'], 'price_type' => $addon['price_type'] );
		if ( 'heading' === $addon['type'] ) {
			return array();
		}
		$values = is_array( $value ) ? array_values( array_filter( $value, static function ( $v ) { return null !== $v && '' !== $v && is_scalar( $v ); } ) ) : ( null === $value || '' === $value ? array() : array( $value ) );
		if ( is_array( $value ) && count( $values ) !== count( array_filter( $value, static function ( $v ) { return null !== $v && '' !== $v; } ) ) ) {
			return self::error( sprintf( '«%s» no tiene un valor válido.', $name ) );
		}
		if ( ! $values ) {
			return ! empty( $addon['required'] ) ? self::error( sprintf( '«%s» es obligatorio.', $name ) ) : array();
		}
		$adjust = ! empty( $addon['adjust_price'] );
		switch ( $addon['type'] ) {
			case 'multiple_choice':
			case 'checkbox':
				if ( 'multiple_choice' === $addon['type'] && count( $values ) > 1 ) {
					return self::error( sprintf( '«%s»: elige sólo una opción.', $name ) );
				}
				$out  = array();
				$seen = array();
				foreach ( $values as $v ) {
					$index = self::option_index( $addon, $v );
					if ( null === $index ) {
						return self::error( sprintf( '«%s» no tiene un valor válido.', $name ) );
					}
					$option = $addon['options'][ $index ];
					if ( empty( $option['visibility'] ) ) {
						return self::error( sprintf( '«%s» no está disponible.', $option['label'] ) );
					}
					if ( isset( $seen[ $index ] ) ) {
						continue;
					}
					$seen[ $index ] = true;
					$out[]          = array_merge( $base, array( 'value' => $option['label'], 'price' => (float) $option['price'], 'price_type' => $option['price_type'] ) );
				}
				return $out;
			case 'custom_text':
			case 'custom_textarea':
				$text = (string) $values[0];
				$text = 'custom_textarea' === $addon['type'] ? trim( sanitize_textarea_field( $text ) ) : trim( sanitize_text_field( $text ) );
				if ( '' === $text ) {
					return ! empty( $addon['required'] ) ? self::error( sprintf( '«%s» es obligatorio.', $name ) ) : array();
				}
				$length = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
				if ( $length > 5000 ) {
					return self::error( sprintf( '«%s» es demasiado largo.', $name ) );
				}
				if ( ! empty( $addon['restrictions'] ) ) {
					if ( $addon['min'] > 0 && $length < $addon['min'] ) {
						return self::error( sprintf( '«%1$s» necesita al menos %2$d caracteres.', $name, $addon['min'] ) );
					}
					if ( $addon['max'] > 0 && $length > $addon['max'] ) {
						return self::error( sprintf( '«%1$s» admite hasta %2$d caracteres.', $name, $addon['max'] ) );
					}
				}
				$patterns = array( 'only_letters' => '/^[\p{L}\s]+$/u', 'only_numbers' => '/^[0-9]+$/', 'only_letters_numbers' => '/^[\p{L}0-9\s]+$/u' );
				if ( isset( $patterns[ $addon['restrictions_type'] ] ) && ! preg_match( $patterns[ $addon['restrictions_type'] ], $text ) ) {
					return self::error( sprintf( '«%s»: usa sólo %s.', $name, array( 'only_letters' => 'letras', 'only_numbers' => 'números', 'only_letters_numbers' => 'letras y números' )[ $addon['restrictions_type'] ] ) );
				}
				if ( 'email' === $addon['restrictions_type'] && ! is_email( $text ) ) {
					return self::error( sprintf( '«%s» debe ser un correo válido.', $name ) );
				}
				return array( array_merge( $base, array( 'value' => $text, 'price' => $adjust ? (float) $addon['price'] : 0.0 ) ) );
			case 'input_multiplier':
				if ( ! preg_match( '/^\d{1,6}$/', trim( (string) $values[0] ) ) ) {
					return self::error( sprintf( '«%s» debe ser un número entero.', $name ) );
				}
				$number = (int) trim( (string) $values[0] );
				if ( ! empty( $addon['restrictions'] ) && ( ( $addon['min'] > 0 && $number < $addon['min'] ) || ( $addon['max'] > 0 && $number > $addon['max'] ) ) ) {
					return self::error( sprintf( '«%1$s» debe estar entre %2$s y %3$s.', $name, $addon['min'], $addon['max'] ) );
				}
				if ( 0 === $number ) {
					return ! empty( $addon['required'] ) ? self::error( sprintf( '«%s» es obligatorio.', $name ) ) : array();
				}
				// Un descuento por pieza guardado (datos viejos) sólo cuenta con un máximo: si no, se podría dejar gratis el producto.
				$per = $adjust && ( (float) $addon['price'] >= 0 || $addon['max'] > 0 ) ? (float) $addon['price'] : 0.0;
				return array( array_merge( $base, array( 'value' => $number, 'price' => round( $per * $number, 6 ) ) ) );
			case 'custom_price':
				$amount = self::money( $values[0], false );
				if ( null === $amount ) {
					return self::error( sprintf( '«%s»: escribe un monto válido (sin negativos).', $name ) );
				}
				if ( ! empty( $addon['restrictions'] ) && ( ( $addon['min'] > 0 && $amount < $addon['min'] ) || ( $addon['max'] > 0 && $amount > $addon['max'] ) ) ) {
					return self::error( sprintf( '«%1$s» debe estar entre %2$s y %3$s.', $name, $addon['min'], $addon['max'] ) );
				}
				if ( 0.0 === $amount ) {
					return ! empty( $addon['required'] ) ? self::error( sprintf( '«%s» es obligatorio.', $name ) ) : array();
				}
				return array( array_merge( $base, array( 'value' => '', 'price' => $amount, 'price_type' => 'quantity_based' ) ) );
			case 'datepicker':
				$date = trim( (string) $values[0] );
				if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
					return self::error( sprintf( '«%s»: elige una fecha válida.', $name ) );
				}
				$shown = function_exists( 'date_i18n' ) ? date_i18n( get_option( 'date_format', 'Y-m-d' ), (int) gmmktime( 12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1] ) ) : $date;
				return array( array_merge( $base, array( 'value' => $shown, 'raw' => $date, 'price' => $adjust ? (float) $addon['price'] : 0.0 ) ) );
			case 'file_upload':
				$url = (string) $values[0];
				if ( ! preg_match( '#^https?://#i', $url ) ) {
					return self::error( sprintf( '«%s»: sube el archivo desde la ficha del producto.', $name ) );
				}
				return array( array_merge( $base, array( 'value' => esc_url_raw( $url ), 'price' => $adjust ? (float) $addon['price'] : 0.0 ) ) );
		}
		return array();
	}

	/**
	 * Precio por pieza con los complementos.
	 *
	 * @param float $base     Precio del producto.
	 * @param array $entries  Renglones del carrito.
	 * @param int   $quantity Piezas del renglón (el cargo de una vez se reparte entre ellas).
	 * @return float Nunca negativo.
	 */
	public static function unit_price( $base, array $entries, $quantity ) {
		$price = (float) $base;
		foreach ( $entries as $entry ) {
			$amount = isset( $entry['price'] ) ? (float) $entry['price'] : 0.0;
			$type   = isset( $entry['price_type'] ) ? $entry['price_type'] : 'quantity_based';
			if ( 'percentage_based' === $type ) {
				$price += (float) $base * $amount / 100;
			} elseif ( 'flat_fee' === $type ) {
				$price += $quantity > 0 ? $amount / $quantity : 0;
			} else {
				$price += $amount;
			}
		}
		return max( 0.0, round( $price, 6 ) );
	}

	/**
	 * Lo que suma cada renglón en el renglón del pedido (por porcentaje: el monto ya calculado).
	 *
	 * @return float
	 */
	public static function line_amount( array $entry, $base, $quantity ) {
		$amount = isset( $entry['price'] ) ? (float) $entry['price'] : 0.0;
		$type   = isset( $entry['price_type'] ) ? $entry['price_type'] : 'quantity_based';
		if ( 'percentage_based' === $type ) {
			return round( (float) $base * $amount / 100 * $quantity, 6 );
		}
		return 'flat_fee' === $type ? $amount : round( $amount * $quantity, 6 );
	}

	private static function error( $message ) {
		return new \WP_Error( 'digitalisimo_store_addon_invalid', $message, array( 'status' => 400 ) );
	}
}
