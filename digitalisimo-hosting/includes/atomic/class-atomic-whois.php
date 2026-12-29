<?php
namespace Digitalisimo\Hosting;

use Elementor\Modules\AtomicWidgets\Controls\Section;
use Elementor\Modules\AtomicWidgets\Controls\Types\Text_Control;
use Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Widget_Base;
use Elementor\Modules\AtomicWidgets\Elements\Base\Has_Template;
use Elementor\Modules\AtomicWidgets\PropTypes\Attributes_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Classes_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Primitives\String_Prop_Type;

defined( 'ABSPATH' ) || exit;

/**
 * «Consulta WHOIS» del editor atómico (y del servidor MCP, que sólo acepta elementos atómicos): el mismo marcado, hoja y
 * script que [digitalisimo_whois] (Digitalisimo_Hosting_Whois::html()). Lo registra DIGITALÍSIMO Hosting sólo con el
 * núcleo de DIGITALÍSIMO Elements y los elementos atómicos activos.
 */
class Atomic_Whois extends Atomic_Widget_Base {
	use Has_Template;

	public static $widget_description = 'Public WHOIS lookup: the visitor types a full domain (example.com) and sees, on the same page and in plain Spanish, whether it is registered, its registrar, creation, expiry (days left) and last change dates, DNS servers, DNSSEC and statuses, with technical details folded and never any owner data. Offers registration (domain finder) or transfer only when those products exist. Accepts ?dominio=example.com links. Optional texts: "title", "placeholder", "button". Style it with the element CSS; colors and fonts come from the site kit.';

	public static function get_element_type(): string {
		return 'e-digitalisimo-whois';
	}

	public function get_title() {
		return 'Consulta WHOIS';
	}

	public function get_icon() {
		return 'eicon-search';
	}

	public function get_keywords() {
		return array( 'whois', 'dominio', 'dominios', 'domain', 'vencimiento', 'registrador', 'hosting', 'atomic' );
	}

	public static function get_computed_html_tag( array $settings ): string {
		return 'div';
	}

	public function get_style_depends() {
		return array_merge( parent::get_style_depends(), array( \Digitalisimo_Hosting_Whois::HANDLE ) );
	}

	public function get_script_depends() {
		return array_merge( parent::get_script_depends(), array( \Digitalisimo_Hosting_Whois::HANDLE ) );
	}

	protected static function define_props_schema(): array {
		return array(
			'classes'     => Classes_Prop_Type::make()->default( array() ),
			'title'       => String_Prop_Type::make()->default( '¿Qué dominio quieres consultar?' )->description( 'Visible label of the domain field.' ),
			'placeholder' => String_Prop_Type::make()->default( 'ejemplo.com' )->description( 'Example text inside the field.' ),
			'button'      => String_Prop_Type::make()->default( 'Consultar' )->description( 'Text of the lookup button.' ),
			'attributes'  => Attributes_Prop_Type::make(),
		);
	}

	protected function define_atomic_controls(): array {
		return array(
			Section::make()
				->set_label( 'Contenido' )
				->set_id( 'content' )
				->set_items(
					array(
						Text_Control::bind_to( 'title' )->set_label( 'Título del campo' ),
						Text_Control::bind_to( 'placeholder' )->set_label( 'Texto de ejemplo' ),
						Text_Control::bind_to( 'button' )->set_label( 'Texto del botón' ),
					)
				),
			Section::make()
				->set_label( 'Ajustes' )
				->set_id( 'settings' )
				->set_items(
					array(
						Text_Control::bind_to( '_cssid' )->set_label( 'ID' ),
					)
				),
		);
	}

	protected function get_templates(): array {
		return array(
			'digitalisimo/hosting/whois' => __DIR__ . '/atomic-whois.html.twig',
		);
	}
}
