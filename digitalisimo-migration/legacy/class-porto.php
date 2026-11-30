<?php
namespace Digitalisimo\Elements\Legacy;

defined( 'ABSPATH' ) || exit;

/**
 * Tema Porto (con porto-functionality) → DIGITALÍSIMO Elements (caso real: ferrealberca, staging del 2026-11-27).
 *
 * Porto pinta su cabecera con su propio constructor (opción `porto_header_builder_layouts`), el pie con las áreas de
 * widgets `footer-column-1…4` y el texto de copyright de sus opciones (`porto_settings`), y registra en el editor sus
 * widgets `porto_*`. Al quitar Porto, todo eso desaparece. Esta clase lo traduce a piezas que DIGITALÍSIMO Elements ya
 * pinta: widgets del núcleo (`heading`, `button`, `image-box`, `icon-box`, `text-editor`) y widgets de PRO
 * (`woocommerce-products`, `wc-categories`, `theme-site-logo`, `nav-menu`, `woocommerce-menu-cart`), que la etapa de PRO
 * de Migrar pasa después a los widgets propios con sus mapas de siempre.
 *
 * Lo puro (sin WordPress) son `convert_elements()`, `kit_settings()`, `header_document()` y `footer_document()`: reciben
 * los datos ya leídos y devuelven el resultado más un informe de lo que no tiene equivalente (nunca se pierde en
 * silencio: el informe lo nombra). `apply()` es la parte con WordPress: guarda la copia de cada documento antes de
 * escribir (`BACKUP`), crea las plantillas de cabecera y pie con condición «todo el sitio» y pasa colores, fuentes y
 * ancho al kit activo. Nunca lee ni escribe datos de otro sitio: todo sale de las opciones del sitio en curso.
 */
final class Porto {
	/** Copia del `_elementor_data` original de cada documento convertido (para volver atrás). */
	const BACKUP = '_digitalisimo_porto_backup';
	/** Marca de las plantillas creadas por esta conversión (cabecera y pie). */
	const MADE = '_digitalisimo_porto_made';
	/** Widgets con conversión. */
	const WIDGETS = array( 'porto_button', 'porto_info_box', 'porto_ultimate_heading', 'porto_products', 'porto_product_categories' );
	/** Colores de Porto por nombre de piel (`porto_vc_commons( 'colors' )`) => clave de `porto_settings`. */
	const SKINS = array(
		'primary'    => 'skin-color',
		'secondary'  => 'secondary-color',
		'tertiary'   => 'tertiary-color',
		'quaternary' => 'quaternary-color',
		'dark'       => 'dark-color',
		'light'      => 'light-color',
	);
	/** Orden de Porto → orden de los productos de PRO. */
	const ORDERBY = array( 'date' => 'date', 'title' => 'title', 'price' => 'price', 'popularity' => 'popularity', 'rating' => 'rating', 'rand' => 'rand', 'menu_order' => 'menu_order', 'id' => 'date' );

	/* ------------------------------------------------------------------ Widgets (puro) */

	/** ¿Es un widget de Porto? */
	public static function is_porto( $type ) {
		return 0 === strpos( (string) $type, 'porto_' );
	}

	/**
	 * Recorre un árbol de Elementor y convierte los widgets de Porto con equivalente. `$ctx`: `palette` (clave de
	 * `porto_settings` => color), `terms` (slug de categoría de producto => id).
	 *
	 * @return array{0:array,1:array} elementos y informe (`converted` tipo => n, `kept` tipo => n, `notes` textos).
	 */
	public static function convert_elements( array $elements, array $ctx = array() ) {
		$report = array( 'converted' => array(), 'kept' => array(), 'notes' => array() );
		$out    = self::walk( $elements, $ctx, $report );
		return array( $out, $report );
	}

	private static function walk( array $elements, array $ctx, array &$report ) {
		$out = array();
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$type = (string) ( $el['widgetType'] ?? '' );
			if ( 'widget' === ( $el['elType'] ?? '' ) && self::is_porto( $type ) ) {
				$new = in_array( $type, self::WIDGETS, true ) ? self::widget( $el, $ctx, $report ) : null;
				if ( null === $new ) {
					$report['kept'][ $type ] = ( $report['kept'][ $type ] ?? 0 ) + 1;
					$out[]                   = $el;
					continue;
				}
				$report['converted'][ $type ] = ( $report['converted'][ $type ] ?? 0 ) + 1;
				foreach ( $new as $piece ) {
					$out[] = $piece;
				}
				continue;
			}
			if ( 'section' === ( $el['elType'] ?? '' ) && 'carousel' === ( $el['settings']['as_param'] ?? '' ) ) {
				$el = self::carousel_section( $el, $report );
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::walk( $el['elements'], $ctx, $report );
			}
			$out[] = $el;
		}
		return $out;
	}

	/**
	 * JS mínimo que reemplaza el de Porto (fragmento de Código propio de Elements, al final del body): flechas, puntos y
	 * paso automático de los carruseles de sección, el buscador de la cabecera como icono que se abre, las subcategorías
	 * plegables de la barra de la tienda y, en móvil, el botón «Filtrar» que abre esa barra como panel lateral.
	 */
	const PORTO_JS = '<script>/* DIGITALÍSIMO Migración: carruseles de Porto, buscador como icono, barra de la tienda */
(function(){function car(s){var c=s.querySelector(".elementor-container");if(!c||s.getAttribute("data-digi-car"))return;s.setAttribute("data-digi-car","1");var m=s.className.match(/digi-porto-autoplay-(\\d+)/),ms=m?parseInt(m[1],10):5000;function to(x){c.scrollTo({left:x,behavior:"smooth"});setTimeout(function(){if(Math.abs(c.scrollLeft-x)>4)c.scrollLeft=x;},700);}function go(d){var w=c.clientWidth,max=c.scrollWidth-w;if(d>0&&c.scrollLeft>=max-2)to(0);else if(d<0&&c.scrollLeft<=2)to(max);else to(Math.min(max,Math.max(0,Math.round(c.scrollLeft/w+d)*w)));}
if(s.className.indexOf("digi-porto-nonav")<0){["prev","next"].forEach(function(k){var b=document.createElement("button");b.type="button";b.className="digi-porto-nav digi-porto-nav--"+k;b.setAttribute("aria-label",k==="prev"?"Anterior":"Siguiente");b.innerHTML=k==="prev"?"&#8249;":"&#8250;";b.addEventListener("click",function(){go(k==="prev"?-1:1);});s.appendChild(b);});}
if(s.className.indexOf("digi-porto-dots")>=0){var nav=document.createElement("div");nav.className="digi-porto-dots-nav";s.appendChild(nav);var dots=function(){var n=Math.max(1,Math.round(c.scrollWidth/Math.max(1,c.clientWidth))),i;if(nav.children.length!==n){nav.innerHTML="";for(i=0;i<n;i++){(function(i){var d=document.createElement("button");d.type="button";d.setAttribute("aria-label","Diapositiva "+(i+1));d.addEventListener("click",function(){to(Math.min(c.scrollWidth-c.clientWidth,i*c.clientWidth));});nav.appendChild(d);})(i);}}var a=Math.round(c.scrollLeft/Math.max(1,c.clientWidth));for(i=0;i<nav.children.length;i++)nav.children[i].className=i===a?"is-active":"";nav.style.display=n>1?"":"none";};c.addEventListener("scroll",function(){dots();},{passive:true});window.addEventListener("resize",dots);dots();setTimeout(dots,1500);}
var t=null,hold=false;s.addEventListener("mouseenter",function(){hold=true;});s.addEventListener("mouseleave",function(){hold=false;});if(ms>0)t=setInterval(function(){if(!hold&&!document.hidden&&c.scrollWidth>c.clientWidth+2)go(1);},ms);}
function srch(w){var f=w.querySelector("form"),i=w.querySelector(".search-field"),b=w.querySelector("button");if(!f||!i||!b)return;b.addEventListener("click",function(e){if(!w.classList.contains("is-open")||!i.value){e.preventDefault();w.classList.add("is-open");i.focus();}});document.addEventListener("click",function(e){if(!w.contains(e.target))w.classList.remove("is-open");});}
function cats(li){if(li.getAttribute("data-digi-tg"))return;li.setAttribute("data-digi-tg","1");var open=/(^|\\s)current-cat(-parent|-ancestor)?(\\s|$)/.test(li.className),t=document.createElement("span");if(!open)li.classList.add("digi-closed");t.className="digi-porto-toggle";t.setAttribute("role","button");t.setAttribute("tabindex","0");t.setAttribute("aria-label","Subcategorías");t.setAttribute("aria-expanded",open?"true":"false");var flip=function(e){e.preventDefault();var shut=li.classList.toggle("digi-closed");t.setAttribute("aria-expanded",shut?"false":"true");};t.addEventListener("click",flip);t.addEventListener("keydown",function(e){if(e.key==="Enter"||e.key===" ")flip(e);});var ul=li.querySelector("ul.children");li.insertBefore(t,ul);}
function filt(sh){var sb=sh.querySelector(".digi-porto-sidebar");if(!sb||sh.getAttribute("data-digi-f"))return;sh.setAttribute("data-digi-f","1");var b=document.createElement("button"),ov=document.createElement("div"),main=sb.nextElementSibling||sb.previousElementSibling,wrap=main&&main.querySelector(".elementor-widget-wrap");b.type="button";b.className="digi-porto-filter";b.textContent="Filtrar";b.setAttribute("aria-expanded","false");ov.className="digi-porto-filter-overlay";var set=function(o){document.body.classList.toggle("digi-porto-filter-open",o);b.setAttribute("aria-expanded",o?"true":"false");};b.addEventListener("click",function(){set(!document.body.classList.contains("digi-porto-filter-open"));});ov.addEventListener("click",function(){set(false);});document.addEventListener("keydown",function(e){if(e.key==="Escape")set(false);});(wrap||sh).insertBefore(b,(wrap||sh).firstChild);document.body.appendChild(ov);}
function ini(){document.querySelectorAll(".digi-porto-carousel").forEach(car);document.querySelectorAll(".digi-porto-header .widget_product_search").forEach(srch);document.querySelectorAll(".digi-porto-sidebar li.cat-parent").forEach(cats);document.querySelectorAll(".digi-porto-shop").forEach(filt);}
if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",ini);else ini();})();</script>';

	/** CSS de los carruseles de sección de Porto convertidos (se añade una vez al CSS del kit). */
	const CAROUSEL_CSS = '/* Carruseles de sección de Porto (DIGITALÍSIMO Migración). Sin el combinador de hijo, que el CSS del kit guarda escapado. */
.digi-porto-carousel .elementor-container{flex-wrap:nowrap!important;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;-webkit-overflow-scrolling:touch}
.digi-porto-carousel .elementor-container::-webkit-scrollbar{display:none}
.digi-porto-carousel .elementor-top-column{flex:0 0 var(--digi-porto-slide,100%);width:var(--digi-porto-slide,100%)!important;max-width:var(--digi-porto-slide,100%);scroll-snap-align:start}
.digi-porto-carousel .elementor-inner-section .elementor-container{overflow:visible;scroll-snap-type:none}
.digi-porto-carousel--2{--digi-porto-slide:50%}.digi-porto-carousel--3{--digi-porto-slide:33.333%}.digi-porto-carousel--4{--digi-porto-slide:25%}
@media (max-width:767px){.digi-porto-carousel{--digi-porto-slide:100%}.digi-porto-carousel .elementor-inner-section .elementor-container{flex-wrap:wrap!important}.digi-porto-carousel .elementor-inner-section .elementor-column{padding-left:12px;padding-right:12px}}
.digi-porto-carousel{position:relative}
.digi-porto-nav{position:absolute;top:50%;z-index:5;width:40px;height:40px;margin-top:-20px;border:0;border-radius:50%;background:rgba(255,255,255,.85);color:#222529;font-size:22px;line-height:40px;text-align:center;cursor:pointer;transition:opacity .2s;padding:0}
.digi-porto-nav--prev{left:10px}.digi-porto-nav--next{right:10px}
.digi-porto-dots-nav{position:absolute;left:0;right:0;bottom:15px;z-index:5;display:flex;justify-content:center;gap:8px}
.digi-porto-dots-nav button{width:10px;height:10px;min-height:0;padding:0;border:0;border-radius:50%;background:rgba(0,0,0,.25);cursor:pointer}.digi-porto-dots-nav button.is-active{background:#222529}
@media (hover:hover){.digi-porto-carousel .digi-porto-nav{opacity:0}.digi-porto-carousel:hover .digi-porto-nav{opacity:1}}';

	/** Utilidades de espaciado de Porto (Bootstrap) que usan las clases de Avanzado, y el mosaico de categorías de Porto. */
	const PORTO_CSS = '/* Utilidades de Porto y mosaico de categorías (DIGITALÍSIMO Migración) */
.mb-0{margin-bottom:0!important}.mb-1{margin-bottom:.25rem!important}.mb-2{margin-bottom:.5rem!important}.mb-3{margin-bottom:1rem!important}.mb-4{margin-bottom:1.5rem!important}.mb-5{margin-bottom:3rem!important}
.mt-0{margin-top:0!important}.mt-1{margin-top:.25rem!important}.mt-2{margin-top:.5rem!important}.mt-3{margin-top:1rem!important}.mt-4{margin-top:1.5rem!important}.mt-5{margin-top:3rem!important}
.pb-0{padding-bottom:0!important}.pb-1{padding-bottom:.25rem!important}.pb-2{padding-bottom:.5rem!important}.pb-3{padding-bottom:1rem!important}.pb-4{padding-bottom:1.5rem!important}.pb-5{padding-bottom:3rem!important}
.pt-0{padding-top:0!important}.pt-1{padding-top:.25rem!important}.pt-2{padding-top:.5rem!important}.pt-3{padding-top:1rem!important}.pt-4{padding-top:1.5rem!important}.pt-5{padding-top:3rem!important}
.m-b-xl{margin-bottom:40px!important}.m-b-lg{margin-bottom:30px!important}.m-b-md{margin-bottom:20px!important}
@media (min-width:992px){.mb-lg-0{margin-bottom:0!important}.mb-lg-3{margin-bottom:1rem!important}.mb-lg-4{margin-bottom:1.5rem!important}.mb-lg-5{margin-bottom:3rem!important}}
.elementor-heading-title{line-height:1.2}
.digi-porto-header .elementor-widget-wrap{display:flex!important;flex-wrap:nowrap!important;align-items:center}
.digi-porto-header .elementor-col-40:last-child .elementor-widget-wrap{justify-content:flex-end}
.digi-porto-header .elementor-widget-wrap .elementor-widget{width:auto;max-width:none}
@media (max-width:1024px){.digi-porto-header .elementor-widget-wrap .elementor-widget{margin-left:6px!important;margin-right:0!important}.digi-porto-header .elementor-column:first-child .elementor-widget{margin-left:0!important}}
.digi-porto-cats li.product-category img{mix-blend-mode:multiply}
.digi-porto-sidebar ul{list-style:none;margin:0;padding:0}.digi-porto-sidebar ul ul{padding-left:12px}
.digi-porto-sidebar li{padding:4px 0;font-size:12px;text-transform:uppercase}.digi-porto-sidebar li a{color:#777}
.digi-porto-sidebar .widget-title,.digi-porto-sidebar h5{font-size:14px;font-weight:700;color:#222529;padding-bottom:10px;border-bottom:1px solid #e7e7e7;margin-bottom:12px}
.digi-porto-sidebar .woocommerce-widget-layered-nav-list li{display:inline-block;margin:0 4px 6px 0;padding:0;text-transform:none}
.digi-porto-sidebar .woocommerce-widget-layered-nav-list li a{display:inline-block;padding:4px 8px;border:1px solid #e7e7e7;font-size:11px}.digi-porto-sidebar .woocommerce-widget-layered-nav-list .count{display:none}
.digi-porto-sidebar .product_list_widget li{text-transform:none;display:flex;gap:10px;align-items:center}.digi-porto-sidebar .product_list_widget img{width:60px!important;height:auto;margin:0!important}
.digi-porto-shop ul.products li.product{text-align:center;min-width:0;overflow:hidden}
.digi-porto-sidebar li.cat-parent{position:relative;padding-right:24px}
.digi-porto-toggle{position:absolute;right:0;top:2px;width:20px;height:20px;line-height:20px;text-align:center;cursor:pointer;color:#777;font-size:14px}
.digi-porto-toggle::before{content:"−"}.digi-closed .digi-porto-toggle::before{content:"+"}.digi-closed ul.children{display:none}
.digi-porto-filter{display:none}
@media (max-width:767px){.digi-porto-filter{display:inline-flex;align-items:center;margin:0 0 15px;padding:8px 14px;border:1px solid #e7e7e7;background:#fff;color:#222529;font-size:12px;font-weight:600;text-transform:uppercase;cursor:pointer}.digi-porto-shop .digi-porto-sidebar{position:fixed!important;top:0;left:0;bottom:0;z-index:9999;width:300px!important;max-width:85vw;background:#fff;overflow-y:auto;padding:20px!important;transform:translateX(-100%);transition:transform .25s;box-shadow:0 0 20px rgba(0,0,0,.15)}.digi-porto-filter-open .digi-porto-shop .digi-porto-sidebar{transform:none}.digi-porto-filter-open .digi-porto-filter-overlay{position:fixed;top:0;right:0;bottom:0;left:0;z-index:9998;background:rgba(0,0,0,.4)}}
.digi-porto-cat-list{display:block;margin-bottom:4px;font-size:10px;text-transform:uppercase;color:#777}.digi-porto-cat-list a{color:inherit}
.digi-porto-shop ul.products li.product .star-rating,.digi-porto-product ul.products li.product .star-rating{float:none;margin:4px auto!important;font-size:11px}
.digi-porto-summary{position:relative}.digi-porto-summary .product_title{padding-right:70px}
.digi-porto-product-nav{position:absolute!important;top:0;right:0;width:auto!important;z-index:2}.digi-porto-product-nav .elementor-post-navigation{gap:6px}
.digi-porto-shop ul.products li.product img{aspect-ratio:1/1;object-fit:contain;width:100%}
.digi-porto-shop ul.products li.product .woocommerce-loop-product__title{font-size:13px!important;font-weight:400;color:#222529;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.digi-porto-shop ul.products li.product .price,.digi-porto-product .price{color:#444!important;font-weight:600}
.digi-porto-shop ul.products li.product .button,.digi-porto-product ul.products li.product .button{background:#fff!important;color:#222529!important;border:1px solid #e7e7e7!important;font-size:11px!important;font-weight:600;text-transform:uppercase;border-radius:0!important}
.digi-porto-product .single_add_to_cart_button,.digi-porto-product button.single_add_to_cart_button{background:#6b6b6b!important;color:#fff!important;text-transform:uppercase;font-size:12px!important;font-weight:600;border-radius:0!important;padding:12px 24px!important}
.digi-porto-product .woocommerce-Tabs-panel--description h2:first-of-type{display:none}
.digi-porto-product .product_title{font-size:1.4rem;font-weight:700;text-transform:uppercase;color:#222529}
.elementor-widget.w-auto{width:auto!important;max-width:none;display:inline-block;vertical-align:middle}
.ml-1{margin-left:.25rem!important}.ml-2{margin-left:.5rem!important}.ml-3{margin-left:1rem!important}.ml-4{margin-left:1.5rem!important}.ml-5{margin-left:3rem!important}
.mr-1{margin-right:.25rem!important}.mr-2{margin-right:.5rem!important}.mr-3{margin-right:1rem!important}.mr-4{margin-right:1.5rem!important}.mr-5{margin-right:3rem!important}
@media (min-width:768px){.pl-md-1{padding-left:.25rem!important}.pl-md-3{padding-left:1rem!important}}
@media (min-width:992px){.mr-lg-4{margin-right:1.5rem!important}.ml-lg-4{margin-left:1.5rem!important}}
.digi-porto-top a,.digi-porto-top .digi-porto-login .elementor-heading-title,.digi-porto-top .digi-porto-login .elementor-heading-title a{color:#999!important;font-size:12px!important;font-weight:400!important;text-transform:uppercase;line-height:1.5}
.digi-porto-login .elementor-heading-title::before{content:"|";margin:0 10px;color:#ccc}
.digi-porto-header .widget_product_search form{position:relative}
.digi-porto-header .widget_product_search .search-field{position:absolute;right:0;top:calc(100% + 8px);width:0;opacity:0;pointer-events:none;z-index:20;background:#fff;transition:width .2s,opacity .2s}
.digi-porto-header .widget_product_search.is-open .search-field,.digi-porto-header .widget_product_search form:focus-within .search-field{width:220px;opacity:1;pointer-events:auto}
.digi-porto-header .widget_product_search button{display:block!important;width:26px;height:26px;padding:0!important;border:0!important;background:transparent url("data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 24 24%27 fill=%27none%27 stroke=%27%23222529%27 stroke-width=%272%27%3E%3Ccircle cx=%2711%27 cy=%2711%27 r=%277%27/%3E%3Cpath d=%27m20 20-4-4%27/%3E%3C/svg%3E") center/22px no-repeat!important;font-size:0!important;color:transparent!important}.digi-porto-footer ul{list-style:none;margin:0;padding:0}.digi-porto-footer li{padding:2px 0}
.digi-porto-footer a{color:inherit}.digi-porto-footer a:hover{text-decoration:underline}
.digi-porto-footer .elementor-widget-text-editor{font-size:12px;line-height:1.8}
.digi-porto-footer .elementor-heading-title{font-size:12px;font-weight:600;text-transform:uppercase}
.digi-porto-cats li.product-category{position:relative;background:#e9e9e9;overflow:hidden}
.digi-porto-cats li.product-category a{display:block;position:relative}
.digi-porto-cats li.product-category img{margin:0!important;width:100%;aspect-ratio:1/1;object-fit:contain;background:#e9e9e9}
.digi-porto-cats .woocommerce-loop-category__title{position:absolute;left:0;right:0;top:50%;transform:translateY(-50%);margin:0!important;padding:0 10px!important;text-align:center;color:#fff!important;font-size:.8125rem!important;font-weight:700;text-transform:uppercase;text-shadow:0 1px 3px rgba(0,0,0,.6)}
.digi-porto-cats .woocommerce-loop-category__title mark.count{display:block;background:none;color:#fff;font-size:.6875rem;font-weight:400;text-transform:none}';

	/**
	 * Sección marcada por Porto como carrusel (`as_param` = carousel, cada columna una diapositiva, `items` visibles):
	 * pasa a una fila con desplazamiento horizontal por CSS (se pinta sin Porto y sin la función de contenedores) y el
	 * mismo número de diapositivas visibles; flechas, puntos y paso automático los pone PORTO_JS.
	 */
	private static function carousel_section( array $el, array &$report ) {
		$s     = (array) $el['settings'];
		$items = (int) ( is_array( $s['items'] ?? null ) ? ( $s['items']['size'] ?? 1 ) : ( $s['items'] ?? 1 ) );
		$items = max( 1, min( 4, $items ) );
		foreach ( array( 'as_param', 'items', 'show_nav', 'show_nav_hover', 'nav_pos', 'nav_type', 'show_dots', 'dots_pos', 'dots_style', 'autoplay', 'autoplay_timeout', 'loop', 'center', 'stage_padding', 'effect' ) as $k ) {
			unset( $s[ $k ] );
		}
		$auto  = (int) ( $el['settings']['autoplay_timeout'] ?? 5000 );
		$extra = ' digi-porto-autoplay-' . ( 'no' === ( $el['settings']['autoplay'] ?? '' ) ? 0 : max( 1000, $auto ) ) . ( 'yes' === ( $el['settings']['show_nav'] ?? 'yes' ) ? '' : ' digi-porto-nonav' );
		// Porto pinta los puntos por defecto (el editor no guarda `show_dots` mientras siga en «sí»).
		$extra .= 'yes' === (string) ( $el['settings']['show_dots'] ?? 'yes' ) ? ' digi-porto-dots' : '';
		$s['css_classes']   = trim( (string) ( $s['css_classes'] ?? '' ) . ' digi-porto-carousel digi-porto-carousel--' . $items . $extra );
		$el['settings']     = $s;
		$report['carousel'] = true;
		$report['notes'][]  = 'Sección en carrusel de Porto: pasa a diapositivas con desplazamiento horizontal, flechas, puntos y paso automático (mismo número visible).';
		return $el;
	}

	/** Un widget de Porto → lista de elementos (uno, o dos para el título con subtítulo). */
	private static function widget( array $el, array $ctx, array &$report ) {
		$s    = (array) ( $el['settings'] ?? array() );
		$id   = (string) ( $el['id'] ?? substr( md5( wp_json_encode_safe( $el ) ), 0, 7 ) );
		$keep = self::common( $s );
		switch ( (string) $el['widgetType'] ) {
			case 'porto_button':
				return array( self::make( $id, 'button', $keep + self::button( $s, $ctx ) ) );
			case 'porto_info_box':
				return array( self::make( $id, ...self::info_box( $s, $keep ) ) );
			case 'porto_ultimate_heading':
				return self::ultimate_heading( $id, $s, $keep );
			case 'porto_products':
				// Porto pinta el título encima de la lista; con categorías que no existen no pinta ningún producto.
				$out   = array();
				$query = self::products( $s, $ctx, $report );
				if ( '' !== trim( (string) ( $s['title'] ?? '' ) ) ) {
					$out[] = self::make( substr( md5( $id . '-title' ), 0, 7 ), 'heading', array( 'title' => (string) $s['title'], 'header_size' => 'h2', 'align' => 'center' ) );
				}
				if ( null !== $query ) {
					$out[] = self::make( $id, 'woocommerce-products', $keep + $query );
				}
				return $out ? $out : array( self::make( $id, 'spacer', $keep + array( 'space' => array( 'unit' => 'px', 'size' => 0 ) ) ) );
			case 'porto_product_categories':
				$keep['_css_classes'] = trim( (string) ( $keep['_css_classes'] ?? '' ) . ' digi-porto-cats' );
				return array( self::make( $id, 'wc-categories', $keep + self::categories( $s ) ) );
		}
		return null;
	}

	/** Ajustes de la pestaña Avanzado (márgenes, rellenos, clases, fondo, visibilidad): son del núcleo y pasan tal cual. */
	private static function common( array $s ) {
		$out = array();
		foreach ( $s as $k => $v ) {
			if ( 0 === strpos( (string) $k, '_' ) || in_array( (string) $k, array( 'hide_desktop', 'hide_tablet', 'hide_mobile' ), true ) ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	private static function make( $id, $type, array $settings ) {
		return array( 'id' => (string) $id, 'elType' => 'widget', 'widgetType' => (string) $type, 'settings' => $settings, 'elements' => array() );
	}

	/**
	 * Sección y columna clásicas de Elementor: se pintan con o sin la función de contenedores (los sitios antiguos con
	 * Porto suelen tenerla apagada y un contenedor saldría vacío).
	 */
	private static function section( $seed, array $settings, array $columns ) {
		return array( 'id' => substr( md5( (string) $seed ), 0, 7 ), 'elType' => 'section', 'isInner' => false, 'settings' => $settings, 'elements' => $columns );
	}

	private static function column( $seed, $size, array $widgets, array $settings = array() ) {
		return array( 'id' => substr( md5( 'col-' . $seed ), 0, 7 ), 'elType' => 'column', 'isInner' => false, 'settings' => array( '_column_size' => (int) round( $size ), '_inline_size' => (float) $size ) + $settings, 'elements' => $widgets );
	}

	private static function button( array $s, array $ctx ) {
		$out  = array( 'text' => (string) ( $s['title'] ?? 'Click Here' ) );
		$link = self::link( $s['link'] ?? null );
		if ( $link ) {
			$out['link'] = $link;
		}
		$size        = (string) ( $s['size'] ?? 'md' );
		$out['size'] = in_array( $size, array( 'xs', 'sm', 'md', 'lg', 'xl' ), true ) ? $size : 'md';
		if ( 'yes' === ( $s['is_block'] ?? '' ) ) {
			$out['align'] = 'justify';
		} elseif ( in_array( (string) ( $s['align'] ?? '' ), array( 'left', 'center', 'right', 'justify' ), true ) ) {
			$out['align'] = (string) $s['align'];
		}
		$skin  = (string) ( $s['skin'] ?? 'primary' );
		$color = self::SKINS[ $skin ] ?? '';
		if ( '' !== $color && ! empty( $ctx['palette'][ $color ] ) ) {
			$out['background_color']  = (string) $ctx['palette'][ $color ];
			$out['button_text_color'] = (string) ( $ctx['palette'][ $color . '-inverse' ] ?? '#ffffff' );
		}
		foreach ( array( 'btn_color' => 'button_text_color', 'background_color' => 'background_color', 'btn_hover_color' => 'hover_color', 'background_hover_color' => 'button_background_hover_color', 'border_color' => 'border_color' ) as $from => $to ) {
			if ( ! empty( $s[ $from ] ) ) {
				$out[ $to ] = (string) $s[ $from ];
			}
		}
		if ( ! empty( $s['icon_cls'] ) && is_array( $s['icon_cls'] ) && ! empty( $s['icon_cls']['value'] ) ) {
			$out['selected_icon'] = $s['icon_cls'];
			$out['icon_align']    = 'right' === ( $s['icon_pos'] ?? '' ) ? 'row-reverse' : 'row';
		}
		if ( ! empty( $s['br_radius'] ) ) {
			$out['border_radius'] = $s['br_radius'];
		}
		return self::typography( $s, 'btn_typograhy', 'typography', $out );
	}

	/** Caja de información: con imagen → `image-box`; con icono → `icon-box`. Devuelve [tipo, ajustes]. */
	private static function info_box( array $s, array $keep ) {
		$out   = $keep;
		$image = 'custom' === ( $s['icon_type'] ?? 'icon' );
		$out['title_text']       = (string) ( $s['title'] ?? '' );
		$out['description_text'] = trim( (string) ( $s['subtitle'] ?? '' ) . ( '' !== (string) ( $s['subtitle'] ?? '' ) && '' !== (string) ( $s['content'] ?? '' ) ? "\n" : '' ) . (string) ( $s['content'] ?? '' ) );
		$link = self::link( $s['link'] ?? null );
		if ( $link && 'none' !== ( $s['read_more'] ?? 'none' ) ) {
			$out['link'] = $link;
		}
		$pos             = (string) ( $s['pos'] ?? 'default' );
		$out['position'] = in_array( $pos, array( 'left', 'default' ), true ) ? 'left' : ( in_array( $pos, array( 'right', 'heading-right' ), true ) ? 'right' : 'top' );
		$tag = (string) ( $s['heading_tag'] ?? 'h3' );
		$out['title_size'] = in_array( $tag, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p' ), true ) ? $tag : 'h3';
		if ( ! empty( $s['h_align'] ) ) {
			$out['text_align'] = (string) $s['h_align'];
		}
		if ( ! empty( $s['title_font_color1'] ) ) {
			$out['title_color'] = (string) $s['title_font_color1'];
		}
		if ( ! empty( $s['desc_font_color1'] ) ) {
			$out['description_color'] = (string) $s['desc_font_color1'];
		}
		$out = self::typography( $s, 'title_google_font_style', 'title_typography', $out );
		$out = self::typography( $s, 'desc_google_font_style', 'description_typography', $out );
		if ( $image ) {
			$out['image'] = is_array( $s['icon_img'] ?? null ) ? $s['icon_img'] : array( 'url' => (string) ( $s['icon_img_url'] ?? '' ) );
			if ( ! empty( $s['img_width'] ) && is_array( $s['img_width'] ) ) {
				// image-box mide la imagen en % de la caja; Porto en px: se pasa el ancho en px (unidad que el control admite).
				$out['image_size'] = $s['img_width'];
			}
			return array( 'image-box', $out );
		}
		$out['selected_icon'] = is_array( $s['icon_cl'] ?? null ) ? $s['icon_cl'] : array( 'value' => 'fas fa-star', 'library' => 'fa-solid' );
		if ( ! empty( $s['icon_color'] ) ) {
			$out['primary_color'] = (string) $s['icon_color'];
		}
		if ( ! empty( $s['icon_size'] ) ) {
			$out['icon_size'] = $s['icon_size'];
		}
		if ( ! empty( $s['icon_color_bg'] ) ) {
			$out['view']          = 'stacked';
			$out['primary_color'] = (string) $s['icon_color_bg'];
			if ( ! empty( $s['icon_color'] ) ) {
				$out['secondary_color'] = (string) $s['icon_color'];
			}
		}
		return array( 'icon-box', $out );
	}

	/** Título con subtítulo de Porto → `heading` y, si hay subtítulo, un `text-editor` justo debajo. */
	private static function ultimate_heading( $id, array $s, array $keep ) {
		$tag     = (string) ( $s['heading_tag'] ?? 'h2' );
		$align   = (string) ( $s['alignment'] ?? '' );
		$heading = $keep + array(
			'title'       => (string) ( $s['main_heading'] ?? '' ),
			'header_size' => in_array( $tag, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p' ), true ) ? $tag : 'h2',
		);
		if ( in_array( $align, array( 'left', 'center', 'right', 'justify' ), true ) ) {
			$heading['align'] = $align;
		}
		if ( ! empty( $s['main_heading_color1'] ) ) {
			$heading['title_color'] = (string) $s['main_heading_color1'];
		}
		if ( isset( $s['main_heading_margin_bottom'] ) && '' !== (string) $s['main_heading_margin_bottom'] ) {
			$heading['_margin'] = array( 'top' => '0', 'right' => '0', 'bottom' => self::css_number( $s['main_heading_margin_bottom'] ), 'left' => '0', 'unit' => self::css_unit( $s['main_heading_margin_bottom'] ), 'isLinked' => false );
		}
		$heading = self::typography( $s, 'main_heading_typography', 'typography', $heading );
		$out     = array( self::make( $id, 'heading', $heading ) );
		if ( '' !== trim( wp_strip_all_tags_safe( (string) ( $s['content'] ?? '' ) ) ) ) {
			$text = array( 'editor' => (string) $s['content'] );
			if ( isset( $heading['align'] ) ) {
				$text['align'] = $heading['align'];
			}
			if ( ! empty( $s['sub_heading_color1'] ) ) {
				$text['text_color'] = (string) $s['sub_heading_color1'];
			}
			$text  = self::typography( $s, 'sub_heading_typography', 'typography', $text );
			$out[] = self::make( substr( md5( $id . '-sub' ), 0, 7 ), 'text-editor', $text );
		}
		return $out;
	}

	/** Consulta de PRO para los productos de Porto, o null si Porto no mostraba ninguno (sólo categorías inexistentes). */
	private static function products( array $s, array $ctx, array &$report ) {
		$count   = (int) ( is_array( $s['count'] ?? null ) ? ( $s['count']['size'] ?? 0 ) : ( $s['count'] ?? 0 ) );
		$columns = max( 1, min( 12, (int) ( $s['columns'] ?? 4 ) ) );
		$count   = $count > 0 ? $count : $columns;
		$out     = array(
			'columns'        => (string) $columns,
			'rows'           => (string) max( 1, (int) ceil( $count / $columns ) ),
			'paginate'       => '',
			'query_post_type' => 'product',
		);
		$status = (string) ( $s['status'] ?? '' );
		if ( 'featured' === $status ) {
			$out['query_post_type'] = 'featured';
		} elseif ( 'on_sale' === $status ) {
			$out['query_post_type'] = 'sale';
		}
		$cats = array_filter( array_map( 'trim', explode( ',', (string) ( $s['category'] ?? '' ) ) ) );
		if ( $cats ) {
			$ids     = array();
			$missing = array();
			foreach ( $cats as $c ) {
				if ( ctype_digit( $c ) ) {
					$ids[] = $c;
				} elseif ( isset( $ctx['terms'][ $c ] ) ) {
					$ids[] = (string) $ctx['terms'][ $c ];
				} else {
					$missing[] = $c;
				}
			}
			if ( $missing ) {
				$report['notes'][] = sprintf( 'Productos de Porto: la categoría «%s» no existe en este sitio.', implode( ', ', $missing ) ) . ( $ids ? ' Se listan las que sí existen.' : ' Porto no mostraba ningún producto ahí: se conserva sólo el título.' );
			}
			if ( ! $ids ) {
				return null;
			}
			$out['query_include']          = array( 'terms' );
			$out['query_include_term_ids'] = $ids;
		}
		$orderby = (string) ( $s['orderby'] ?? 'date' );
		$out['query_orderby'] = self::ORDERBY[ $orderby ] ?? 'date';
		$out['query_order']   = 'ASC' === strtoupper( (string) ( $s['order'] ?? 'DESC' ) ) ? 'asc' : 'desc';
		if ( ! empty( $s['ids'] ) ) {
			$out['query_post_type'] = 'by_id';
			$out['query_posts_ids'] = array_values( array_filter( array_map( 'trim', explode( ',', (string) $s['ids'] ) ) ) );
		}
		if ( in_array( (string) ( $s['view'] ?? '' ), array( 'products-slider', 'slider' ), true ) ) {
			$report['notes'][] = 'Productos de Porto en carrusel: pasan a cuadrícula (mismo número de columnas y productos).';
		}
		return $out;
	}

	private static function categories( array $s ) {
		$out = array(
			// Porto guarda el número como deslizador; vacío = todas las categorías.
			'number'  => (string) ( (int) ( is_array( $s['number'] ?? null ) ? ( $s['number']['size'] ?? 0 ) : ( $s['number'] ?? 0 ) ) ?: 100 ),
			'columns' => (string) max( 1, min( 12, (int) ( $s['columns'] ?? 4 ) ) ),
			'orderby' => in_array( (string) ( $s['orderby'] ?? 'name' ), array( 'name', 'slug', 'description', 'count' ), true ) ? (string) $s['orderby'] : 'name',
			'order'   => 'DESC' === strtoupper( (string) ( $s['order'] ?? 'ASC' ) ) ? 'desc' : 'asc',
		);
		if ( ! empty( $s['ids'] ) ) {
			$out['source']     = 'by_id';
			$out['categories'] = array_values( array_filter( array_map( 'trim', explode( ',', (string) $s['ids'] ) ) ) );
		} elseif ( isset( $s['parent'] ) && '' !== (string) $s['parent'] ) {
			$out['source'] = 'by_parent';
			$out['parent'] = (string) $s['parent'];
		}
		$out['hide_empty'] = 'yes' === ( $s['hide_empty'] ?? '' ) ? 'yes' : '';
		return $out;
	}

	/** Grupo de tipografía de Porto (`<grupo>_typography`, `<grupo>_font_size`…) → el de Elementor con otro prefijo. */
	private static function typography( array $s, $from, $to, array $out ) {
		foreach ( $s as $k => $v ) {
			if ( 0 === strpos( (string) $k, $from . '_' ) ) {
				$out[ $to . substr( (string) $k, strlen( $from ) ) ] = $v;
			}
		}
		return $out;
	}

	private static function link( $link ) {
		if ( ! is_array( $link ) || '' === (string) ( $link['url'] ?? '' ) ) {
			return null;
		}
		return array( 'url' => (string) $link['url'], 'is_external' => (string) ( $link['is_external'] ?? '' ), 'nofollow' => (string) ( $link['nofollow'] ?? '' ), 'custom_attributes' => (string) ( $link['custom_attributes'] ?? '' ) );
	}

	private static function css_number( $v ) {
		return preg_match( '/^\s*(-?\d*\.?\d+)/', (string) $v, $m ) ? $m[1] : '0';
	}

	private static function css_unit( $v ) {
		return preg_match( '/(px|rem|em|%|vh|vw)\s*$/', (string) $v, $m ) ? $m[1] : 'px';
	}

	/**
	 * Regla «nunca mezclar sitios» para las imágenes que vienen de las opciones de Porto: con un adjunto de este sitio, su
	 * dirección de aquí; sin él, la dirección guardada sólo si es de este dominio. Si apunta a otro sitio (opciones
	 * copiadas de otra instalación o de una demo), null: no se copia. `$attachment_url` recibe el id y devuelve la
	 * dirección del adjunto ('' si no existe). Pura.
	 *
	 * @return array{id:int,url:string}|null
	 */
	public static function local_media( array $img, $home, $attachment_url = null ) {
		$id  = (int) ( $img['id'] ?? 0 );
		$url = (string) ( $img['url'] ?? '' );
		if ( $id > 0 && is_callable( $attachment_url ) ) {
			$here = (string) call_user_func( $attachment_url, $id );
			if ( '' !== $here ) {
				return array( 'id' => $id, 'url' => $here );
			}
		}
		$host = static function ( $u ) {
			$h = parse_url( (string) $u, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- también sin WordPress.
			return is_string( $h ) ? strtolower( $h ) : '';
		};
		if ( '' !== $url && '' !== $host( $home ) && $host( $url ) === $host( $home ) ) {
			// Sin forma de comprobar el adjunto (lo puro), el id se conserva; con ella y sin adjunto aquí, se descarta.
			return array( 'id' => is_callable( $attachment_url ) ? 0 : $id, 'url' => $url );
		}
		return null;
	}

	/* ------------------------------------------------------------------ Tarjetas de producto (front, con el tema propio) */

	/** Opción (con carga automática) que enciende las tarjetas de Porto con el tema propio: `rating`, `category`. */
	const FRONT = 'digitalisimo_porto_front';

	/** Lo que Porto pinta en cada tarjeta de producto, según sus opciones. Pura. */
	public static function front_settings( array $porto ) {
		return array(
			'rating'   => ! isset( $porto['woo-show-rating'] ) || ! empty( $porto['woo-show-rating'] ),
			'category' => true,
		);
	}

	/** Estrellas de la tarjeta: Porto las pinta vacías aunque nadie haya valorado el producto. Pura. */
	public static function rating_html( $html, $rating = 0, $count = 0 ) {
		if ( '' !== trim( (string) $html ) || (float) $rating > 0 ) {
			return $html;
		}
		return '<div class="star-rating" role="img" aria-label="Sin valoraciones"><span style="width:0%"></span></div>';
	}

	/** Categorías de la tarjeta (lista de [nombre, dirección]), arriba del título como en Porto. Pura. */
	public static function category_html( array $terms ) {
		$links = array();
		foreach ( $terms as $t ) {
			$links[] = '<a href="' . htmlspecialchars( (string) ( $t[1] ?? '' ), ENT_QUOTES, 'UTF-8' ) . '">' . htmlspecialchars( (string) ( $t[0] ?? '' ), ENT_QUOTES, 'UTF-8' ) . '</a>';
		}
		return $links ? '<span class="digi-porto-cat-list">' . implode( ', ', $links ) . '</span>' : '';
	}

	/**
	 * Engancha las tarjetas de Porto: sólo con la opción que deja la conversión y con un tema activo que ya no es Porto
	 * (Porto las pinta él). Lo llama el arranque de Migración con la opción ya en `alloptions` (sin consultas de más).
	 */
	public static function front_init( $settings ) {
		$settings = is_array( $settings ) ? $settings : array();
		if ( ! $settings || 'porto' === get_template() ) {
			return;
		}
		if ( ! empty( $settings['rating'] ) ) {
			add_filter( 'woocommerce_product_get_rating_html', array( __CLASS__, 'rating_html' ), 20, 3 );
		}
		if ( ! empty( $settings['category'] ) ) {
			add_action( 'woocommerce_shop_loop_item_title', array( __CLASS__, 'card_category' ), 5 );
		}
	}

	/** Imprime las categorías del producto en curso del bucle de WooCommerce. */
	public static function card_category() {
		global $product;
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return;
		}
		$terms = get_the_terms( (int) $product->get_id(), 'product_cat' );
		$out   = array();
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			$link = get_term_link( $t );
			if ( ! is_wp_error( $link ) ) {
				$out[] = array( (string) $t->name, (string) $link );
			}
		}
		echo self::category_html( $out ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en category_html().
	}

	/* ------------------------------------------------------------------ Kit (puro) */

	/**
	 * Colores, fuentes y ancho de Porto → ajustes del kit de Elementor (se fusionan con los del kit, sin borrar nada).
	 * `$porto` es `porto_settings` ya deserializado.
	 */
	public static function kit_settings( array $porto ) {
		$color = static function ( $key ) use ( $porto ) {
			$v = $porto[ $key ] ?? '';
			return is_string( $v ) && preg_match( '/^#[0-9a-f]{3,8}$/i', $v ) ? $v : '';
		};
		$font  = static function ( $key ) use ( $porto ) {
			return is_array( $porto[ $key ] ?? null ) ? $porto[ $key ] : array();
		};
		$out    = array();
		$system = array();
		// Elementor pinta los títulos con «Primario» y los botones con «Acento»; Porto pinta los títulos con el color de h1
		// (o el oscuro) y botones y enlaces con su color de piel.
		$h1      = $font( 'h1-font' );
		$heading = ! empty( $h1['color'] ) && preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $h1['color'] ) ? (string) $h1['color'] : ( '' !== $color( 'dark-color' ) ? $color( 'dark-color' ) : $color( 'skin-color' ) );
		foreach ( array( 'primary' => array( 'Primary', $heading ), 'secondary' => array( 'Secondary', $color( 'secondary-color' ) ), 'accent' => array( 'Accent', $color( 'skin-color' ) ) ) as $id => list( $title, $value ) ) {
			if ( '' !== $value ) {
				$system[] = array( '_id' => $id, 'title' => $title, 'color' => $value );
			}
		}
		$body = $font( 'body-font' );
		if ( ! empty( $body['color'] ) ) {
			$system[] = array( '_id' => 'text', 'title' => 'Text', 'color' => (string) $body['color'] );
		}
		if ( $system ) {
			$out['system_colors'] = $system;
		}
		$typo = array();
		foreach ( array( 'primary' => array( 'Primary', 'h1-font' ), 'secondary' => array( 'Secondary', 'h3-font' ), 'text' => array( 'Text', 'body-font' ), 'accent' => array( 'Accent', 'menu-font' ) ) as $id => list( $title, $key ) ) {
			$f = $font( $key );
			if ( empty( $f['font-family'] ) ) {
				continue;
			}
			$row = array( '_id' => $id, 'title' => $title, 'typography_typography' => 'custom', 'typography_font_family' => (string) $f['font-family'] );
			if ( ! empty( $f['font-weight'] ) ) {
				$row['typography_font_weight'] = (string) $f['font-weight'];
			}
			$typo[] = $row;
		}
		if ( $typo ) {
			$out['system_typography'] = $typo;
		}
		foreach ( array( 'body' => 'body-font', 'h1' => 'h1-font', 'h2' => 'h2-font', 'h3' => 'h3-font', 'h4' => 'h4-font', 'h5' => 'h5-font', 'h6' => 'h6-font' ) as $el => $key ) {
			$f = $font( $key );
			if ( ! empty( $f['font-family'] ) ) {
				$out[ $el . '_typography_typography' ]  = 'custom';
				$out[ $el . '_typography_font_family' ] = (string) $f['font-family'];
			}
			if ( ! empty( $f['font-weight'] ) ) {
				$out[ $el . '_typography_typography' ]  = 'custom';
				$out[ $el . '_typography_font_weight' ] = (string) $f['font-weight'];
			}
			if ( ! empty( $f['font-size'] ) && preg_match( '/^(\d*\.?\d+)(px|rem|em)$/', (string) $f['font-size'], $m ) ) {
				$out[ $el . '_typography_typography' ] = 'custom';
				$out[ $el . '_typography_font_size' ]  = array( 'unit' => $m[2], 'size' => (float) $m[1], 'sizes' => array() );
			}
			if ( ! empty( $f['line-height'] ) && preg_match( '/^(\d*\.?\d+)(px|em)?$/', (string) $f['line-height'], $m ) ) {
				// En px, Porto lo pensó para su tamaño de letra; el kit lo aplicaría también a títulos con otro tamaño
				// (un h4 de 69 px con interlineado de 27 px se pisa). Se pasa a em respecto de ese tamaño.
				$unit = $m[2] ?? '';
				$size = (float) $m[1];
				if ( 'px' === $unit && ! empty( $f['font-size'] ) && preg_match( '/^(\d*\.?\d+)px$/', (string) $f['font-size'], $fs ) && (float) $fs[1] > 0 ) {
					$size = round( $size / (float) $fs[1], 3 );
					$unit = 'em';
				}
				$out[ $el . '_typography_line_height' ] = array( 'unit' => '' === $unit ? 'em' : $unit, 'size' => $size, 'sizes' => array() );
			}
			if ( ! empty( $f['color'] ) && preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $f['color'] ) ) {
				$out[ $el . '_color' ] = (string) $f['color'];
			}
		}
		foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $el ) {
			if ( empty( $out[ $el . '_color' ] ) && '' !== $heading ) {
				$out[ $el . '_color' ] = $heading;
			}
		}
		if ( '' !== $color( 'skin-color' ) ) {
			$out['link_normal_color']       = $color( 'skin-color' );
			$out['button_background_color'] = $color( 'skin-color' );
			$out['button_text_color']       = $color( 'skin-color-inverse' ) ? $color( 'skin-color-inverse' ) : '#ffffff';
		}
		$width = (int) ( $porto['container-width'] ?? 0 );
		if ( $width >= 600 && $width <= 2400 ) {
			$out['container_width'] = array( 'unit' => 'px', 'size' => $width, 'sizes' => array() );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Cabecera y pie (puro) */

	/**
	 * Diseño del constructor de cabecera de Porto → `_elementor_data` de una plantilla de cabecera. `$layout`: las zonas
	 * (`top_left`, `main_right`, `mobile_main_left`…) con su JSON de elementos tal como lo guarda Porto. `$ctx`: `menus`
	 * (ubicación de Porto => id del menú), `porto` (opciones). Escritorio y móvil van en filas separadas con la
	 * visibilidad de Elementor; lo que no tiene equivalente se informa.
	 *
	 * @return array{0:array,1:array} datos y avisos.
	 */
	public static function header_document( array $layout, array $ctx = array() ) {
		$notes = array();
		$porto = (array) ( $ctx['porto'] ?? array() );
		$rows  = array();
		foreach ( array( 'top' => array( 'top', false ), 'main' => array( 'main', false ), 'bottom' => array( 'bottom', false ), 'mobile_top' => array( 'top', true ), 'mobile_main' => array( 'main', true ), 'mobile_bottom' => array( 'bottom', true ) ) as $zone => list( $band, $mobile ) ) {
			$cols  = array();
			$empty = true;
			foreach ( array( 'left', 'center', 'right' ) as $side ) {
				$items = json_decode( (string) ( $layout[ $zone . '_' . $side ] ?? '[]' ), true );
				$items = is_array( $items ) ? $items : array();
				$ws    = array();
				foreach ( $items as $n => $item ) {
					foreach ( (array) $item as $name => $value ) {
						$w = self::header_item( (string) $name, $value, $ctx, $zone . $side . $n, $notes );
						foreach ( $w ? ( isset( $w['elType'] ) ? array( $w ) : $w ) : array() as $piece ) {
							$ws[] = $piece;
						}
					}
				}
				$empty  = $empty && ! $ws;
				foreach ( $ws as $k => $w ) {
					// En una columna, los widgets van en línea (ancho automático) para formar la barra.
					$ws[ $k ]['settings'] += array( '_element_width' => 'auto', '_element_vertical_align' => 'center', '_margin' => array( 'unit' => 'px', 'top' => '0', 'right' => 'right' === $side ? '0' : '16', 'bottom' => '0', 'left' => 'right' === $side ? '16' : '0', 'isLinked' => false ) );
				}
				$empty  = $empty && ! $ws;
				$size   = 'center' === $side ? 20 : 40;
				$cols[] = self::column( 'hdr-' . $zone . $side, $size, $ws, array( 'content_position' => 'center', 'align' => 'left' === $side ? 'flex-start' : ( 'right' === $side ? 'flex-end' : 'center' ), '_inline_size_mobile' => $size, '_inline_size_tablet' => $size ) );
			}
			if ( $empty ) {
				continue;
			}
			$row = array( 'layout' => 'boxed', 'gap' => 'no', 'content_position' => 'middle', 'css_classes' => 'digi-porto-header' . ( 'top' === $band ? ' digi-porto-top' : '' ) );
			if ( 'top' === $band ) {
				$row['background_background'] = 'classic';
				$row['background_color']      = (string) ( $porto['header-top-bg-color'] ?? '#f4f4f4' );
				$row['height']                = 'min-height';
				$row['custom_height']         = array( 'unit' => 'px', 'size' => (int) ( $porto['header-top-height'] ?? 48 ) );
			} else {
				$bg = is_array( $porto['header-bg'] ?? null ) ? (string) ( $porto['header-bg']['background-color'] ?? '' ) : '';
				if ( '' !== $bg ) {
					$row['background_background'] = 'classic';
					$row['background_color']      = $bg;
				}
				$row['padding'] = array( 'unit' => 'px', 'top' => '12', 'right' => '0', 'bottom' => '12', 'left' => '0', 'isLinked' => false );
			}
			if ( $mobile ) {
				$row['hide_desktop'] = 'hidden-desktop';
			} else {
				$row['hide_tablet'] = 'hidden-tablet';
				$row['hide_mobile'] = 'hidden-mobile';
			}
			$rows[] = self::section( 'hdr-row-' . $zone, $row, $cols );
		}
		return array( $rows, array_values( array_unique( $notes ) ) );
	}

	private static function header_item( $name, $value, array $ctx, $seed, array &$notes ) {
		$porto = (array) ( $ctx['porto'] ?? array() );
		$id    = substr( md5( 'hdr-w-' . $seed . $name ), 0, 7 );
		$menu  = static function ( $location ) use ( $ctx ) {
			return isset( $ctx['menus'][ $location ] ) ? (string) $ctx['menus'][ $location ] : '';
		};
		switch ( $name ) {
			case 'logo':
				$logo = array( 'align' => 'left' );
				// El logo de Porto va explícito: el del widget de PRO sale de una etiqueta dinámica que el propio no hereda.
				if ( is_array( $porto['logo'] ?? null ) && ! empty( $porto['logo']['url'] ) ) {
					// Nunca mezclar sitios: sólo una imagen de este sitio (su adjunto o su dominio).
					$img = self::local_media( $porto['logo'], (string) ( $ctx['home'] ?? '' ), $ctx['attachment_url'] ?? null );
					if ( $img ) {
						$logo['image'] = $img;
					} else {
						$notes[] = sprintf( 'Cabecera de Porto: el logo de sus opciones apunta a otro sitio (%s) y no es un adjunto de éste; no se copió (el widget usa el logo del sitio).', (string) $porto['logo']['url'] );
					}
				}
				// Con contenedor ancho (≥ 1200 px) Porto usa «logo-width-wide» en escritorio.
				$desk = (int) ( $porto['container-width'] ?? 0 ) >= 1200 && (int) ( $porto['logo-width-wide'] ?? 0 ) > 0 ? 'logo-width-wide' : 'logo-width';
				foreach ( array( 'width' => $desk, 'width_tablet' => 'logo-width-tablet', 'width_mobile' => 'logo-width-mobile' ) as $k => $opt ) {
					if ( (int) ( $porto[ $opt ] ?? 0 ) > 0 ) {
						$logo[ $k ] = array( 'unit' => 'px', 'size' => (int) $porto[ $opt ] );
					}
				}
				return self::make( $id, 'theme-site-logo', $logo );
			case 'main-menu':
			case 'nav-top':
			case 'secondary-menu':
				$loc = array( 'main-menu' => 'main_menu', 'nav-top' => 'top_nav', 'secondary-menu' => 'secondary_menu' )[ $name ];
				if ( '' === $menu( $loc ) ) {
					$notes[] = sprintf( 'Cabecera de Porto: la ubicación de menú «%s» no tiene menú asignado; se omitió.', $loc );
					return null;
				}
				$nav = array( 'menu' => $menu( $loc ), 'layout' => 'horizontal', 'pointer' => 'none', 'dropdown' => 'nav-top' === $name ? 'none' : 'tablet', 'toggle' => 'burger' );
				if ( 'nav-top' === $name ) {
					$nav['menu_typography_typography']     = 'custom';
					$nav['menu_typography_font_size']      = array( 'unit' => 'px', 'size' => (int) ( $porto['header-top-font-size'] ?? 12 ) );
					$nav['menu_typography_text_transform'] = 'uppercase';
					$nav['color_menu_item']                = (string) ( $porto['header-top-link-color']['regular'] ?? ( $porto['header-top-text-color'] ?? '#999999' ) );
					// Porto pone «Entrar» en la barra superior (menu-login-pos = top_nav) aunque el menú no lo tenga.
					if ( 'top_nav' === ( $porto['menu-login-pos'] ?? '' ) && ! empty( $ctx['account_url'] ) ) {
						return array( self::make( $id, 'nav-menu', $nav ), self::make( substr( md5( $id . '-login' ), 0, 7 ), 'heading', array( 'title' => 'Entrar', 'header_size' => 'span', 'link' => array( 'url' => (string) $ctx['account_url'] ), '_css_classes' => 'digi-porto-login' ) ) );
					}
				} elseif ( ! empty( $porto['menu-text-transform'] ) ) {
					$nav['menu_typography_typography']     = 'custom';
					$nav['menu_typography_text_transform'] = (string) $porto['menu-text-transform'];
				}
				return self::make( $id, 'nav-menu', $nav );
			case 'menu-icon':
				// El botón de menú móvil de Porto: el menú principal en modo desplegable, sólo en tableta y móvil.
				if ( '' === $menu( 'main_menu' ) ) {
					return null;
				}
				return self::make( $id, 'nav-menu', array( 'menu' => $menu( 'main_menu' ), 'layout' => 'dropdown', 'toggle' => 'burger', 'hide_desktop' => 'hidden-desktop' ) );
			case 'search-form':
				// Porto busca productos («search-type» = product): el buscador de productos de WooCommerce hace lo mismo.
				if ( 'product' === ( $porto['search-type'] ?? '' ) ) {
					return self::make( $id, 'wp-widget-woocommerce_product_search', array( 'wp' => array( 'title' => '' ) ) );
				}
				return self::make( $id, 'search-form', array( 'skin' => 'classic', 'placeholder' => (string) ( $porto['search-placeholder'] ?? '' ) ) );
			case 'mini-cart':
				return self::make( $id, 'woocommerce-menu-cart', array( 'icon' => 'cart-solid', 'items_indicator' => 'bubble', 'hide_empty_indicator' => '', 'show_subtotal' => '' ) );
			case 'wishlist':
				$notes[] = 'Cabecera de Porto: el icono de lista de deseos depende de un plugin de favoritos (YITH) que no está activo; se omitió.';
				return null;
			case 'html':
			case 'custom-html':
				return self::make( $id, 'html', array( 'html' => is_string( $value ) ? $value : '' ) );
			case 'social':
				$notes[] = 'Cabecera de Porto: los iconos sociales se configuran en las opciones de Porto; añádelos con el widget de iconos sociales.';
				return null;
		}
		$notes[] = sprintf( 'Cabecera de Porto: el elemento «%s» no tiene equivalente automático; se omitió.', $name );
		return null;
	}

	/**
	 * Pie de Porto (áreas `footer-column-1…4`, copyright y logos de pago) → `_elementor_data` de una plantilla de pie.
	 * `$sidebars`: área => lista de ids de widget. `$widgets`: id_base => instancias (las opciones `widget_<id_base>`).
	 *
	 * @return array{0:array,1:array} datos y avisos.
	 */
	public static function footer_document( array $sidebars, array $widgets, array $porto, array $ctx = array() ) {
		$notes = array();
		$cols  = array();
		for ( $i = 1; $i <= 4; $i++ ) {
			$area = 'footer-column-' . $i;
			$ws   = array();
			foreach ( (array) ( $sidebars[ $area ] ?? array() ) as $wid ) {
				if ( ! preg_match( '/^(.+)-(\d+)$/', (string) $wid, $m ) ) {
					continue;
				}
				$inst = $widgets[ $m[1] ][ (int) $m[2] ] ?? null;
				if ( ! is_array( $inst ) ) {
					continue;
				}
				foreach ( self::footer_widget( $m[1], $inst, 'ftr-' . $wid, $notes ) as $w ) {
					$tc = (string) ( $porto['footer-text-color'] ?? '' );
					if ( '' !== $tc && 'text-editor' === $w['widgetType'] ) {
						$w['settings']['text_color'] = $tc;
					}
					$ws[] = $w;
				}
			}
			if ( $ws ) {
				$cols[] = self::column( 'ftr-col-' . $i, 25, $ws );
			}
		}
		$bg   = is_array( $porto['footer-bg'] ?? null ) ? (string) ( $porto['footer-bg']['background-color'] ?? '' ) : '';
		$main = array( 'layout' => 'boxed', 'gap' => 'extended', 'css_classes' => 'digi-porto-footer', 'padding' => array( 'unit' => 'px', 'top' => '50', 'right' => '0', 'bottom' => '30', 'left' => '0', 'isLinked' => false ) );
		if ( '' !== $bg ) {
			$main['background_background'] = 'classic';
			$main['background_color']      = $bg;
		}
		$color = (string) ( $porto['footer-text-color'] ?? '' );
		$rows  = array();
		if ( $cols ) {
			// Columnas repartidas en el ancho completo aunque haya menos de cuatro.
			foreach ( $cols as $k => $c ) {
				$cols[ $k ]['settings']['_column_size'] = (int) floor( 100 / count( $cols ) );
				$cols[ $k ]['settings']['_inline_size'] = round( 100 / count( $cols ), 3 );
			}
			$rows[] = self::section( 'ftr-main', $main, $cols );
		}
		$bottom = array();
		$copy   = (string) ( $porto['footer-copyright'] ?? '' );
		if ( '' !== trim( $copy ) ) {
			$text = array( 'editor' => '<p>' . html_entity_decode_safe( $copy ) . '</p>', 'align' => in_array( (string) ( $porto['footer-copyright-pos'] ?? 'center' ), array( 'left', 'right', 'center' ), true ) ? (string) ( $porto['footer-copyright-pos'] ?? 'center' ) : 'center' );
			$bc   = (string) ( $porto['footer-bottom-text-color'] ?? '' );
			if ( '' !== $bc ) {
				$text['text_color'] = $bc;
			}
			$bottom[] = self::make( substr( md5( 'ftr-copy' ), 0, 7 ), 'text-editor', $text );
		}
		if ( ! empty( $porto['footer-payments'] ) && is_array( $porto['footer-payments-image'] ?? null ) && ! empty( $porto['footer-payments-image']['url'] ) ) {
			$img = self::local_media( $porto['footer-payments-image'], (string) ( $ctx['home'] ?? '' ), $ctx['attachment_url'] ?? null );
			if ( $img ) {
				$bottom[] = self::make( substr( md5( 'ftr-pay' ), 0, 7 ), 'image', array( 'image' => $img, 'align' => 'center' ) );
			} else {
				$notes[] = sprintf( 'Pie de Porto: la imagen de los logos de pago apunta a otro sitio (%s) y no es un adjunto de éste; no se copió.', (string) $porto['footer-payments-image']['url'] );
			}
		}
		if ( $bottom ) {
			$bset = array( 'layout' => 'boxed', 'gap' => 'default', 'padding' => array( 'unit' => 'px', 'top' => '15', 'right' => '0', 'bottom' => '15', 'left' => '0', 'isLinked' => false ) );
			$bbg  = is_array( $porto['footer-bottom-bg'] ?? null ) ? (string) ( $porto['footer-bottom-bg']['background-color'] ?? '' ) : '';
			if ( '' !== $bbg ) {
				$bset['background_background'] = 'classic';
				$bset['background_color']      = $bbg;
			}
			$rows[] = self::section( 'ftr-bottom', $bset, array( self::column( 'ftr-bottom', 100, $bottom ) ) );
		}
		if ( '' !== $color ) {
			$notes[] = sprintf( 'Pie de Porto: el color de texto (%s) se aplica en cada texto; los enlaces toman el color del kit.', $color );
		}
		return array( $rows, array_values( array_unique( $notes ) ) );
	}

	private static function footer_widget( $base, array $inst, $seed, array &$notes ) {
		$out   = array();
		$title = trim( (string) ( $inst['title'] ?? '' ) );
		if ( '' !== $title && in_array( $base, array( 'text', 'custom_html', 'media_image', 'nav_menu' ), true ) ) {
			$out[] = self::make( substr( md5( $seed . '-t' ), 0, 7 ), 'heading', array( 'title' => $title, 'header_size' => 'h4' ) );
		}
		switch ( $base ) {
			case 'text':
				// WordPress pinta el widget de texto con wpautop cuando «filter» está activo (visual o heredado).
				$out[] = self::make( substr( md5( $seed ), 0, 7 ), 'text-editor', array( 'editor' => ! empty( $inst['filter'] ) ? wpautop_safe( (string) ( $inst['text'] ?? '' ) ) : (string) ( $inst['text'] ?? '' ) ) );
				break;
			case 'custom_html':
				$out[] = self::make( substr( md5( $seed ), 0, 7 ), 'html', array( 'html' => (string) ( $inst['content'] ?? '' ) ) );
				break;
			case 'media_image':
				$img = array( 'image' => array( 'id' => (int) ( $inst['attachment_id'] ?? 0 ), 'url' => (string) ( $inst['url'] ?? '' ) ), 'image_size' => (string) ( $inst['size'] ?? 'medium' ) );
				if ( 'custom' === ( $inst['link_type'] ?? '' ) && '' !== (string) ( $inst['link_url'] ?? '' ) ) {
					$img['link_to'] = 'custom';
					$img['link']    = array( 'url' => (string) $inst['link_url'], 'is_external' => ! empty( $inst['link_target_blank'] ) ? 'on' : '' );
				}
				$out[] = self::make( substr( md5( $seed ), 0, 7 ), 'image', $img );
				break;
			case 'nav_menu':
				if ( ! empty( $inst['nav_menu'] ) ) {
					$out[] = self::make( substr( md5( $seed ), 0, 7 ), 'nav-menu', array( 'menu' => (string) $inst['nav_menu'], 'layout' => 'vertical', 'pointer' => 'none', 'dropdown' => 'none' ) );
				}
				break;
			default:
				// Cualquier otro widget de WordPress: Elementor lo pinta tal cual con `wp-widget-<id_base>`.
				$out[] = self::make( substr( md5( $seed ), 0, 7 ), 'wp-widget-' . $base, array( 'wp' => $inst ) );
				$notes[] = sprintf( 'Pie de Porto: el widget «%s» pasa como widget de WordPress dentro del pie.', $base );
		}
		return $out;
	}

	/**
	 * Tienda y categorías de Porto con barra lateral (`product-archive-layout` left-sidebar o right-sidebar) → plantilla de
	 * archivo de producto: la barra con los widgets del área `woo-category-sidebar` (como widgets de WordPress, los mismos
	 * de WooCommerce) y la lista de productos con orden y recuento, en las columnas de Porto. Sin barra, null.
	 *
	 * @return array{0:array,1:array}|null datos y avisos.
	 */
	public static function shop_document( array $sidebars, array $widgets, array $porto ) {
		$layout = (string) ( $porto['product-archive-layout'] ?? '' );
		if ( ! in_array( $layout, array( 'left-sidebar', 'right-sidebar' ), true ) ) {
			return null;
		}
		$notes = array();
		$side  = array();
		foreach ( (array) ( $sidebars['woo-category-sidebar'] ?? array() ) as $wid ) {
			if ( ! preg_match( '/^(.+)-(\d+)$/', (string) $wid, $m ) || ! is_array( $widgets[ $m[1] ][ (int) $m[2] ] ?? null ) ) {
				continue;
			}
			$side[] = self::make( substr( md5( 'shop-' . $wid ), 0, 7 ), 'wp-widget-' . $m[1], array( 'wp' => $widgets[ $m[1] ][ (int) $m[2] ], '_margin' => array( 'unit' => 'px', 'top' => '0', 'right' => '0', 'bottom' => '30', 'left' => '0', 'isLinked' => false ) ) );
		}
		$cols = max( 1, min( 6, (int) ( $porto['shop-product-cols'] ?? 4 ) ) );
		$list = self::make( substr( md5( 'shop-products' ), 0, 7 ), 'wc-archive-products', array(
			'columns'           => (string) $cols,
			'columns_mobile'    => (string) max( 1, min( 3, (int) ( $porto['shop-product-cols-mobile'] ?? 2 ) ) ),
			'rows'              => (string) max( 1, (int) ceil( 20 / $cols ) ),
			'paginate'          => 'yes',
			'allow_order'       => 'yes',
			'show_result_count' => 'yes',
		) );
		$bar    = self::column( 'shop-side', 25, $side, array( 'css_classes' => 'digi-porto-sidebar', '_inline_size_mobile' => 100 ) );
		$main   = self::column( 'shop-main', 75, array( $list ), array( '_inline_size_mobile' => 100 ) );
		if ( ! $side ) {
			$notes[] = 'Tienda de Porto: el área de la barra lateral está vacía; la plantilla sale sin barra.';
			$main = self::column( 'shop-main', 100, array( $list ) );
		}
		// Porto no pinta migas ni título en la tienda: la plantilla empieza en la barra y la lista.
		$rows = array(
			self::section( 'shop-body', array( 'layout' => 'boxed', 'gap' => 'extended', 'css_classes' => 'digi-porto-shop', 'padding' => array( 'unit' => 'px', 'top' => '30', 'right' => '0', 'bottom' => '30', 'left' => '0', 'isLinked' => false ) ), $side ? ( 'right-sidebar' === $layout ? array( $main, $bar ) : array( $bar, $main ) ) : array( $main ) ),
		);
		return array( $rows, $notes );
	}

	/**
	 * Ficha de producto de Porto (galería a la izquierda; título, valoración, precio, descripción corta, carrito, datos y
	 * compartir a la derecha; pestañas; relacionados y ventas cruzadas en las columnas de Porto) → plantilla de producto.
	 */
	public static function product_document( array $porto ) {
		$w     = static function ( $seed, $type, array $set = array() ) {
			return self::make( substr( md5( 'prod-' . $seed ), 0, 7 ), $type, $set );
		};
		// El título va con su etiqueta dinámica explícita: la de PRO es un valor por defecto que el widget propio no hereda.
		$right = array();
		if ( ! isset( $porto['product-nav'] ) || ! empty( $porto['product-nav'] ) ) {
			// Anterior/siguiente de Porto: dos flechas arriba a la derecha del resumen, sin textos.
			$right[] = $w( 'nav', 'post-navigation', array( 'show_label' => '', 'show_title' => '', 'show_borders' => '', 'arrow' => 'fa fa-angle-left', '_css_classes' => 'digi-porto-product-nav' ) );
		}
		$right[] = $w( 'title', 'woocommerce-product-title', array( 'header_size' => 'h1', '__dynamic__' => array( 'title' => '[elementor-tag id="' . substr( md5( 'prod-title-tag' ), 0, 7 ) . '" name="woocommerce-product-title-tag" settings="%7B%7D"]' ) ) );
		if ( ! empty( $porto['product-review'] ) || ! isset( $porto['product-review'] ) ) {
			$right[] = $w( 'rating', 'woocommerce-product-rating' );
		}
		$right[] = $w( 'price', 'woocommerce-product-price' );
		if ( ! empty( $porto['product-short-desc'] ) || ! isset( $porto['product-short-desc'] ) ) {
			$right[] = $w( 'short', 'woocommerce-product-short-description' );
		}
		$right[] = $w( 'cart', 'woocommerce-product-add-to-cart' );
		$right[] = $w( 'meta', 'woocommerce-product-meta' );
		if ( ! empty( $porto['product-share'] ) ) {
			$right[] = $w( 'share', 'share-buttons', array( 'share_buttons' => array( array( '_id' => 'fb', 'button' => 'facebook' ), array( '_id' => 'tw', 'button' => 'twitter' ), array( '_id' => 'li', 'button' => 'linkedin' ), array( '_id' => 'em', 'button' => 'email' ) ), 'view' => 'icon', 'skin' => 'minimal', 'shape' => 'circle', 'columns' => '0', 'alignment' => 'left' ) );
		}
		$rows   = array();
		$rows[] = self::section( 'prod-main', array( 'layout' => 'boxed', 'gap' => 'extended', 'css_classes' => 'digi-porto-product', 'padding' => array( 'unit' => 'px', 'top' => '30', 'right' => '0', 'bottom' => '0', 'left' => '0', 'isLinked' => false ) ), array(
			self::column( 'prod-images', 50, array( $w( 'images', 'woocommerce-product-images' ) ), array( '_inline_size_mobile' => 100 ) ),
			self::column( 'prod-summary', 50, $right, array( '_inline_size_mobile' => 100, 'css_classes' => 'digi-porto-summary' ) ),
		) );
		$rows[] = self::section( 'prod-tabs', array( 'layout' => 'boxed', 'css_classes' => 'digi-porto-product', 'padding' => array( 'unit' => 'px', 'top' => '30', 'right' => '0', 'bottom' => '0', 'left' => '0', 'isLinked' => false ) ), array( self::column( 'prod-tabs', 100, array( $w( 'tabs', 'woocommerce-product-data-tabs' ) ) ) ) );
		$more = array();
		$rel  = max( 1, min( 6, (int) ( $porto['product-related-cols'] ?? 4 ) ) );
		if ( ! empty( $porto['product-upsells'] ) ) {
			$more[] = $w( 'upsell', 'woocommerce-product-upsell', array( 'columns' => (string) max( 1, min( 6, (int) ( $porto['product-upsells-cols'] ?? $rel ) ) ) ) );
		}
		if ( ! isset( $porto['product-related'] ) || ! empty( $porto['product-related'] ) ) {
			$more[] = $w( 'related', 'woocommerce-product-related', array( 'columns' => (string) $rel, 'posts_per_page' => (string) $rel ) );
		}
		if ( $more ) {
			$rows[] = self::section( 'prod-more', array( 'layout' => 'boxed', 'css_classes' => 'digi-porto-product', 'padding' => array( 'unit' => 'px', 'top' => '30', 'right' => '0', 'bottom' => '30', 'left' => '0', 'isLinked' => false ) ), array( self::column( 'prod-more', 100, $more ) ) );
		}
		return array( $rows, array() );
	}

	/* ------------------------------------------------------------------ Con WordPress */

	/** Opciones de Porto del sitio en curso (o array vacío). */
	public static function porto_settings() {
		$v = get_option( 'porto_settings' );
		return is_array( $v ) ? $v : array();
	}

	/** ¿Hay rastro de Porto en este sitio (tema activo, padre de un hijo, o sus opciones)? */
	public static function present() {
		$t = function_exists( 'wp_get_theme' ) ? wp_get_theme() : null;
		return ( $t && ( 'porto' === $t->get_template() ) ) || (bool) self::porto_settings();
	}

	/** Contexto de conversión del sitio en curso: paleta de Porto, categorías de producto y menús por ubicación. */
	public static function context() {
		$porto   = self::porto_settings();
		$palette = array();
		foreach ( $porto as $k => $v ) {
			if ( is_string( $v ) && preg_match( '/-color(-inverse)?$/', (string) $k ) ) {
				$palette[ $k ] = $v;
			}
		}
		$terms = array();
		if ( taxonomy_exists( 'product_cat' ) ) {
			foreach ( (array) get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) ) as $t ) {
				if ( is_object( $t ) ) {
					$terms[ $t->slug ] = (int) $t->term_id;
				}
			}
		}
		// Menús por ubicación de Porto: del tema activo si es Porto o su hijo; si ya se cambió de tema, de los ajustes que
		// guardó el hijo de Porto (o Porto) en este mismo sitio.
		$locs  = array();
		$names = array( (string) get_option( 'stylesheet' ) );
		if ( function_exists( 'wp_get_themes' ) ) {
			foreach ( wp_get_themes() as $slug => $theme ) {
				if ( 'porto' === $theme->get_template() ) {
					$names[] = (string) $slug;
				}
			}
		}
		$names[] = 'porto';
		foreach ( array_unique( $names ) as $name ) {
			$mods = get_option( 'theme_mods_' . $name );
			$try  = is_array( $mods ) && is_array( $mods['nav_menu_locations'] ?? null ) ? $mods['nav_menu_locations'] : array();
			if ( isset( $try['main_menu'] ) || isset( $try['top_nav'] ) ) {
				$locs = $try;
				break;
			}
		}
		// El widget de menú de PRO guarda el slug (su selector del editor se llena con slugs).
		foreach ( $locs as $loc => $menu_id ) {
			$menu = function_exists( 'wp_get_nav_menu_object' ) ? wp_get_nav_menu_object( (int) $menu_id ) : null;
			if ( $menu && ! empty( $menu->slug ) ) {
				$locs[ $loc ] = (string) $menu->slug;
			}
		}
		$account = function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'myaccount' ) > 0 ? (string) get_permalink( wc_get_page_id( 'myaccount' ) ) : '';
		// Nunca mezclar sitios: las imágenes de las opciones de Porto sólo valen si son adjuntos o direcciones de este sitio.
		$attachment = static function ( $id ) {
			return 'attachment' === get_post_type( (int) $id ) ? (string) wp_get_attachment_url( (int) $id ) : '';
		};
		return array( 'palette' => $palette, 'terms' => $terms, 'menus' => $locs, 'porto' => $porto, 'account_url' => $account, 'home' => (string) home_url( '/' ), 'attachment_url' => $attachment );
	}

	/**
	 * Convierte todos los documentos de Elementor (no revisiones) con widgets de Porto, crea la cabecera y el pie como
	 * plantillas del Theme Builder (condición «todo el sitio») y pasa colores, fuentes y ancho al kit activo. Con
	 * `$dry` no escribe nada. Idempotente: un documento ya convertido no se toca; las plantillas se crean una vez.
	 *
	 * @return array informe.
	 */
	public static function apply( $dry = false ) {
		global $wpdb;
		$ctx    = self::context();
		$report = array( 'documents' => array(), 'converted' => array(), 'kept' => array(), 'notes' => array(), 'header' => 0, 'footer' => 0, 'kit' => 0 );
		$ids    = $wpdb->get_col( "SELECT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_elementor_data' AND ( pm.meta_value LIKE '%\"widgetType\":\"porto\\_%' OR pm.meta_value LIKE '%\"as\\_param\":\"carousel\"%' ) AND p.post_type <> 'revision'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( array_map( 'intval', (array) $ids ) as $post_id ) {
			$raw  = (string) get_post_meta( $post_id, '_elementor_data', true );
			$data = json_decode( $raw, true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			list( $new, $r ) = self::convert_elements( $data, $ctx );
			foreach ( array( 'converted', 'kept' ) as $k ) {
				foreach ( $r[ $k ] as $t => $n ) {
					$report[ $k ][ $t ] = ( $report[ $k ][ $t ] ?? 0 ) + $n;
				}
			}
			$report['notes'] = array_merge( $report['notes'], $r['notes'] );
			$report['carousel'] = ! empty( $report['carousel'] ) || ! empty( $r['carousel'] );
			if ( ! $r['converted'] && empty( $r['carousel'] ) ) {
				continue;
			}
			$report['documents'][] = $post_id;
			if ( $dry ) {
				continue;
			}
			if ( '' === (string) get_post_meta( $post_id, self::BACKUP, true ) ) {
				update_post_meta( $post_id, self::BACKUP, wp_slash( $raw ) );
			}
			update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $new ) ) );
			delete_post_meta( $post_id, '_elementor_css' );
			delete_post_meta( $post_id, '_elementor_element_cache' );
		}
		// Un carrusel convertido en una pasada anterior también necesita su CSS (por si alguien lo quitó del kit).
		if ( empty( $report['carousel'] ) && $wpdb->get_var( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND meta_value LIKE '%digi-porto-carousel%' LIMIT 1" ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$report['carousel'] = true;
		}
		$porto   = $ctx['porto'];
		$layouts = get_option( 'porto_header_builder_layouts' );
		$builder = get_option( 'porto_header_builder' );
		$sel     = is_array( $builder ) ? (string) ( $builder['selected_layout'] ?? '' ) : '';
		if ( 'header_builder' === ( $porto['header-type-select'] ?? '' ) && is_array( $layouts ) && isset( $layouts[ $sel ]['elements'] ) ) {
			list( $doc, $notes ) = self::header_document( (array) $layouts[ $sel ]['elements'], $ctx );
			$report['notes']     = array_merge( $report['notes'], $notes );
			$report['header']    = $dry ? count( $doc ) : self::template( 'header', 'Cabecera (desde Porto)', $doc );
		} elseif ( $porto ) {
			$report['notes'][] = 'Cabecera de Porto: usa uno de sus diseños predefinidos (no el constructor); no se convirtió.';
		}
		if ( $porto ) {
			$widgets = array();
			foreach ( array( 'text', 'custom_html', 'media_image', 'nav_menu', 'block' ) as $base ) {
				$widgets[ $base ] = (array) get_option( 'widget_' . $base, array() );
			}
			$sidebars = (array) get_option( 'sidebars_widgets', array() );
			if ( empty( $sidebars['footer-column-1'] ) && empty( $sidebars['footer-column-2'] ) && empty( $sidebars['footer-column-3'] ) && empty( $sidebars['footer-column-4'] ) ) {
				// Tras cambiar de tema, WordPress guarda las áreas de widgets del tema anterior en sus theme_mods.
				foreach ( array_unique( array_merge( array( (string) get_option( 'stylesheet' ) ), array_keys( function_exists( 'wp_get_themes' ) ? wp_get_themes() : array() ), array( 'porto' ) ) ) as $name ) {
					$mods = get_option( 'theme_mods_' . $name );
					$old  = is_array( $mods ) && is_array( $mods['sidebars_widgets']['data'] ?? null ) ? $mods['sidebars_widgets']['data'] : array();
					if ( ! empty( $old['footer-column-1'] ) || ! empty( $old['footer-column-2'] ) || ! empty( $old['footer-column-3'] ) || ! empty( $old['footer-column-4'] ) ) {
						$sidebars = $old;
						break;
					}
				}
			}
			foreach ( $sidebars as $area => $list ) {
				foreach ( (array) $list as $wid ) {
					if ( preg_match( '/^(.+)-\d+$/', (string) $wid, $m ) && ! isset( $widgets[ $m[1] ] ) ) {
						$widgets[ $m[1] ] = (array) get_option( 'widget_' . $m[1], array() );
					}
				}
			}
			$shop = self::shop_document( $sidebars, $widgets, $porto );
			if ( $shop && class_exists( 'WooCommerce' ) ) {
				$report['notes'] = array_merge( $report['notes'], $shop[1] );
				$report['shop']  = $dry ? count( $shop[0] ) : self::template( 'product-archive', 'Tienda (desde Porto)', $shop[0], 'include/product_archive' );
			}
			if ( class_exists( 'WooCommerce' ) ) {
				$prod              = self::product_document( $porto );
				$report['product'] = $dry ? count( $prod[0] ) : self::template( 'product', 'Producto (desde Porto)', $prod[0], 'include/product' );
			}
			if ( ! $dry && post_type_exists( 'elementor_snippet' ) ) {
				$report['script'] = self::snippet();
			}
			list( $doc, $notes ) = self::footer_document( $sidebars, $widgets, $porto, $ctx );
			$report['notes']     = array_merge( $report['notes'], $notes );
			$report['footer']    = $dry ? count( $doc ) : self::template( 'footer', 'Pie (desde Porto)', $doc );
			$kit                 = self::kit_settings( $porto );
			$kit_id              = (int) get_option( 'elementor_active_kit' );
			if ( $kit && $kit_id ) {
				$report['kit'] = count( $kit );
				if ( ! $dry ) {
					$cur = get_post_meta( $kit_id, '_elementor_page_settings', true );
					$cur = is_array( $cur ) ? $cur : array();
					if ( ! get_post_meta( $kit_id, self::BACKUP, true ) ) {
						update_post_meta( $kit_id, self::BACKUP, wp_slash( wp_json_encode( $cur ) ) );
					}
					$css = (string) ( $cur['custom_css'] ?? '' );
					if ( false === strpos( $css, 'Utilidades de Porto' ) ) {
						$css .= "\n" . self::PORTO_CSS;
					}
					if ( ! empty( $report['carousel'] ) && false === strpos( $css, 'digi-porto-carousel' ) ) {
						$css .= "\n" . self::CAROUSEL_CSS;
					}
					$kit['custom_css'] = trim( $css );
					update_post_meta( $kit_id, '_elementor_page_settings', array_merge( $cur, $kit ) );
					delete_post_meta( $kit_id, '_elementor_css' );
				}
			}
			// El CSS adicional del Personalizador va por tema: el del hijo de Porto se pierde al cambiar de tema. Se copia
			// (una vez, con su marca) al tema activo si ya no es Porto.
			if ( ! $dry && function_exists( 'wp_get_custom_css' ) && 'porto' !== get_template() ) {
				foreach ( array_keys( function_exists( 'wp_get_themes' ) ? wp_get_themes() : array() ) as $slug ) {
					$theme = wp_get_theme( $slug );
					$prev  = wp_get_custom_css();
					if ( 'porto' === $theme->get_template() && '' !== trim( wp_get_custom_css( $slug ) ) && false === strpos( $prev, '/* CSS adicional de ' . $slug ) ) {
						wp_update_custom_css_post( $prev . "\n/* CSS adicional de " . $slug . " (Porto), copiado por DIGITALÍSIMO Migración */\n" . wp_get_custom_css( $slug ) );
						$report['notes'][] = sprintf( 'El CSS adicional de «%s» pasó al tema activo (las reglas con selectores de Porto ya no aplican).', $slug );
					}
				}
			}
			$logo = is_array( $porto['logo'] ?? null ) ? (int) ( $porto['logo']['id'] ?? 0 ) : 0;
			if ( $logo && ! $dry && ! get_theme_mod( 'custom_logo' ) ) {
				set_theme_mod( 'custom_logo', $logo );
			}
		}
		$report['notes'] = array_values( array_unique( $report['notes'] ) );
		return $report;
	}

	/** Crea (una sola vez) una plantilla del Theme Builder con su condición (por defecto «todo el sitio»). Devuelve su id. */
	private static function template( $type, $title, array $data, $condition = 'include/general' ) {
		$json  = wp_json_encode( $data );
		$found = get_posts( array( 'post_type' => 'elementor_library', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => self::MADE, 'meta_value' => $type ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( $found ) {
			// Se rehace sólo si nadie la editó después (su contenido sigue siendo el que escribió esta conversión).
			$id = (int) $found[0];
			if ( md5( (string) get_post_meta( $id, '_elementor_data', true ) ) === (string) get_post_meta( $id, self::MADE . '_hash', true ) ) {
				update_post_meta( $id, '_elementor_data', wp_slash( $json ) );
				update_post_meta( $id, self::MADE . '_hash', md5( $json ) );
				delete_post_meta( $id, '_elementor_css' );
			}
			self::conditions_cache( $type, $id, $condition );
			return $id;
		}
		$id = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => $title ), true );
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		update_post_meta( $id, '_elementor_template_type', $type );
		update_post_meta( $id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $id, '_elementor_conditions', array( $condition ) );
		update_post_meta( $id, '_elementor_data', wp_slash( $json ) );
		update_post_meta( $id, self::MADE, $type );
		update_post_meta( $id, self::MADE . '_hash', md5( $json ) );
		wp_set_object_terms( $id, $type, 'elementor_library_type' );
		self::conditions_cache( $type, (int) $id, $condition );
		return (int) $id;
	}

	/**
	 * Caché de condiciones del Theme Builder: va por ubicación (header, footer, archive, single), no por tipo de plantilla.
	 * Se regenera con la API de Elements; sin ella, se escribe con el mismo mapa de tipo → ubicación.
	 */
	private static function conditions_cache( $type, $id, $condition ) {
		if ( class_exists( '\\ElementorPro\\Modules\\ThemeBuilder\\Module' ) ) {
			$manager = \ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager();
			if ( method_exists( $manager, 'get_cache' ) && method_exists( $manager->get_cache(), 'regenerate' ) ) {
				$manager->get_cache()->regenerate();
				return;
			}
		}
		$location = array( 'product-archive' => 'archive', 'archive' => 'archive', 'product' => 'single', 'single-post' => 'single', 'single-page' => 'single', 'single' => 'single' )[ $type ] ?? $type;
		$conds    = get_option( 'elementor_pro_theme_builder_conditions' );
		$conds    = is_array( $conds ) ? $conds : array();
		unset( $conds[ $type ][ $id ] );
		$conds[ $location ][ $id ] = array( $condition );
		update_option( 'elementor_pro_theme_builder_conditions', array_filter( $conds ) );
	}

	/** Fragmento de Código propio de Elements con PORTO_JS (al final del body, todo el sitio); se crea o se actualiza. */
	private static function snippet() {
		$found = get_posts( array( 'post_type' => 'elementor_snippet', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => self::MADE, 'meta_value' => 'script' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$id    = $found ? (int) $found[0] : wp_insert_post( array( 'post_type' => 'elementor_snippet', 'post_status' => 'publish', 'post_title' => 'Carruseles y buscador (desde Porto)' ), true );
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		update_post_meta( $id, '_elementor_location', 'elementor_body_end' );
		update_post_meta( $id, '_elementor_priority', 10 );
		update_post_meta( $id, '_elementor_code', wp_slash( self::PORTO_JS ) );
		update_post_meta( $id, self::MADE, 'script' );
		return (int) $id;
	}

	/** Deshace la conversión de documentos y del kit (las plantillas creadas pasan a borrador). */
	public static function revert() {
		global $wpdb;
		$n = 0;
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::BACKUP ) ) as $post_id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$raw = (string) get_post_meta( (int) $post_id, self::BACKUP, true );
			if ( (int) get_option( 'elementor_active_kit' ) === (int) $post_id ) {
				$kit = json_decode( $raw, true );
				update_post_meta( (int) $post_id, '_elementor_page_settings', is_array( $kit ) ? $kit : array() );
			} else {
				update_post_meta( (int) $post_id, '_elementor_data', wp_slash( $raw ) );
			}
			delete_post_meta( (int) $post_id, self::BACKUP );
			delete_post_meta( (int) $post_id, '_elementor_css' );
			$n++;
		}
		foreach ( get_posts( array( 'post_type' => array( 'elementor_library', 'elementor_snippet' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => self::MADE ) ) as $id ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		}
		return $n;
	}
}

/* Ayudas que funcionan con y sin WordPress (las pruebas puras corren sin él). */
if ( ! function_exists( __NAMESPACE__ . '\\wp_json_encode_safe' ) ) {
	function wp_json_encode_safe( $v ) {
		return function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $v ) : (string) json_encode( $v );
	}
	function wp_strip_all_tags_safe( $v ) {
		return function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $v ) : trim( strip_tags( $v ) );
	}
	function html_entity_decode_safe( $v ) {
		return html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' );
	}
	function wpautop_safe( $v ) {
		return function_exists( 'wpautop' ) ? wpautop( $v ) : '<p>' . str_replace( "\n\n", '</p><p>', (string) $v ) . '</p>';
	}
}
