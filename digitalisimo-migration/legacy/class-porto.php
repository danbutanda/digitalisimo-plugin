<?php
namespace Digitalisimo\Elements\Legacy;

defined( 'ABSPATH' ) || exit;

/**
 * Tema Porto (con porto-functionality) → DIGITALÍSIMO Elements (caso real: una tienda con Porto en staging, 2026-11-27).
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
	/**
	 * Prefijo de las clases que pone la conversión (carruseles, cabecera, tienda…): neutro, sin el nombre del tema de
	 * origen (cero rastro, pedido del dueño del 2026-12-03).
	 */
	const CLS = 'digi-tema-';
	/**
	 * Prefijo de antes (Migración 1.0.48 o anterior). Un sitio que ya se convirtió con él lo conserva en todo lo que se
	 * vuelve a escribir y en lo que se imprime en el front: su contenido no se toca (compatibilidad de lectura).
	 */
	const LEGACY_CLS = 'digi-porto-';
	/** @var string|null prefijo de este sitio en esta petición (class_prefix()) */
	private static $cls = null;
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
	const PORTO_JS = '<script>/* DIGITALÍSIMO Migración: carruseles, buscador como icono, barra de la tienda */
(function(){function car(s){var c=s.querySelector(".elementor-container");if(!c||s.getAttribute("data-digi-car"))return;s.setAttribute("data-digi-car","1");var m=s.className.match(/digi-tema-autoplay-(\\d+)/),ms=m?parseInt(m[1],10):5000;function to(x){c.scrollTo({left:x,behavior:"smooth"});setTimeout(function(){if(Math.abs(c.scrollLeft-x)>4)c.scrollLeft=x;},700);}function go(d){var w=c.clientWidth,max=c.scrollWidth-w;if(d>0&&c.scrollLeft>=max-2)to(0);else if(d<0&&c.scrollLeft<=2)to(max);else to(Math.min(max,Math.max(0,Math.round(c.scrollLeft/w+d)*w)));}
if(s.className.indexOf("digi-tema-nonav")<0){["prev","next"].forEach(function(k){var b=document.createElement("button");b.type="button";b.className="digi-tema-nav digi-tema-nav--"+k;b.setAttribute("aria-label",k==="prev"?"Anterior":"Siguiente");b.innerHTML=k==="prev"?"&#8249;":"&#8250;";b.addEventListener("click",function(){go(k==="prev"?-1:1);});s.appendChild(b);});}
if(s.className.indexOf("digi-tema-dots")>=0){var nav=document.createElement("div");nav.className="digi-tema-dots-nav";s.appendChild(nav);var dots=function(){var n=Math.max(1,Math.round(c.scrollWidth/Math.max(1,c.clientWidth))),i;if(nav.children.length!==n){nav.innerHTML="";for(i=0;i<n;i++){(function(i){var d=document.createElement("button");d.type="button";d.setAttribute("aria-label","Diapositiva "+(i+1));d.addEventListener("click",function(){to(Math.min(c.scrollWidth-c.clientWidth,i*c.clientWidth));});nav.appendChild(d);})(i);}}var a=Math.round(c.scrollLeft/Math.max(1,c.clientWidth));for(i=0;i<nav.children.length;i++)nav.children[i].className=i===a?"is-active":"";nav.style.display=n>1?"":"none";};c.addEventListener("scroll",function(){dots();},{passive:true});window.addEventListener("resize",dots);dots();setTimeout(dots,1500);}
var t=null,hold=false;s.addEventListener("mouseenter",function(){hold=true;});s.addEventListener("mouseleave",function(){hold=false;});if(ms>0)t=setInterval(function(){if(!hold&&!document.hidden&&c.scrollWidth>c.clientWidth+2)go(1);},ms);}
function srch(w){var f=w.querySelector("form"),i=w.querySelector(".search-field"),b=w.querySelector("button");if(!f||!i||!b)return;b.addEventListener("click",function(e){if(!w.classList.contains("is-open")||!i.value){e.preventDefault();w.classList.add("is-open");i.focus();}});document.addEventListener("click",function(e){if(!w.contains(e.target))w.classList.remove("is-open");});}
function cats(li){if(li.getAttribute("data-digi-tg"))return;li.setAttribute("data-digi-tg","1");var open=/(^|\\s)current-cat(-parent|-ancestor)?(\\s|$)/.test(li.className),t=document.createElement("span");if(!open)li.classList.add("digi-closed");t.className="digi-tema-toggle";t.setAttribute("role","button");t.setAttribute("tabindex","0");t.setAttribute("aria-label","Subcategorías");t.setAttribute("aria-expanded",open?"true":"false");var flip=function(e){e.preventDefault();var shut=li.classList.toggle("digi-closed");t.setAttribute("aria-expanded",shut?"false":"true");};t.addEventListener("click",flip);t.addEventListener("keydown",function(e){if(e.key==="Enter"||e.key===" ")flip(e);});var ul=li.querySelector("ul.children");li.insertBefore(t,ul);}
function filt(sh){var sb=sh.querySelector(".digi-tema-sidebar");if(!sb||sh.getAttribute("data-digi-f"))return;sh.setAttribute("data-digi-f","1");var b=document.createElement("button"),ov=document.createElement("div"),main=sb.nextElementSibling||sb.previousElementSibling,wrap=main&&main.querySelector(".elementor-widget-wrap");b.type="button";b.className="digi-tema-filter";b.textContent="Filtrar";b.setAttribute("aria-expanded","false");ov.className="digi-tema-filter-overlay";var set=function(o){document.body.classList.toggle("digi-tema-filter-open",o);b.setAttribute("aria-expanded",o?"true":"false");};b.addEventListener("click",function(){set(!document.body.classList.contains("digi-tema-filter-open"));});ov.addEventListener("click",function(){set(false);});document.addEventListener("keydown",function(e){if(e.key==="Escape")set(false);});(wrap||sh).insertBefore(b,(wrap||sh).firstChild);document.body.appendChild(ov);}
function ini(){document.querySelectorAll(".digi-tema-carousel").forEach(car);document.querySelectorAll(".digi-tema-header .widget_product_search").forEach(srch);document.querySelectorAll(".digi-tema-sidebar li.cat-parent").forEach(cats);document.querySelectorAll(".digi-tema-shop").forEach(filt);}
if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",ini);else ini();})();</script>';

	/** CSS de los carruseles de sección de Porto convertidos (se añade una vez al CSS del kit). */
	const CAROUSEL_CSS = '/* Carruseles de sección (DIGITALÍSIMO Migración). Sin el combinador de hijo, que el CSS del kit guarda escapado. */
.digi-tema-carousel .elementor-container{flex-wrap:nowrap!important;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;-webkit-overflow-scrolling:touch}
.digi-tema-carousel .elementor-container::-webkit-scrollbar{display:none}
.digi-tema-carousel .elementor-top-column{flex:0 0 var(--digi-tema-slide,100%);width:var(--digi-tema-slide,100%)!important;max-width:var(--digi-tema-slide,100%);scroll-snap-align:start}
.digi-tema-carousel .elementor-inner-section .elementor-container{overflow:visible;scroll-snap-type:none}
.digi-tema-carousel--2{--digi-tema-slide:50%}.digi-tema-carousel--3{--digi-tema-slide:33.333%}.digi-tema-carousel--4{--digi-tema-slide:25%}
@media (max-width:767px){.digi-tema-carousel{--digi-tema-slide:100%}.digi-tema-carousel .elementor-inner-section .elementor-container{flex-wrap:wrap!important}.digi-tema-carousel .elementor-inner-section .elementor-column{padding-left:12px;padding-right:12px}}
.digi-tema-carousel{position:relative}
.digi-tema-nav{position:absolute;top:50%;z-index:5;width:40px;height:40px;margin-top:-20px;border:0;border-radius:50%;background:rgba(255,255,255,.85);color:#222529;font-size:22px;line-height:40px;text-align:center;cursor:pointer;transition:opacity .2s;padding:0}
.digi-tema-nav--prev{left:10px}.digi-tema-nav--next{right:10px}
.digi-tema-dots-nav{position:absolute;left:0;right:0;bottom:15px;z-index:5;display:flex;justify-content:center;gap:8px}
.digi-tema-dots-nav button{width:10px;height:10px;min-height:0;padding:0;border:0;border-radius:50%;background:rgba(0,0,0,.25);cursor:pointer}.digi-tema-dots-nav button.is-active{background:#222529}
@media (hover:hover){.digi-tema-carousel .digi-tema-nav{opacity:0}.digi-tema-carousel:hover .digi-tema-nav{opacity:1}}';

	/** Utilidades de espaciado de Porto (Bootstrap) que usan las clases de Avanzado, y el mosaico de categorías de Porto. */
	const PORTO_CSS = '/* Utilidades de espaciado y mosaico de categorías (DIGITALÍSIMO Migración) */
.mb-0{margin-bottom:0!important}.mb-1{margin-bottom:.25rem!important}.mb-2{margin-bottom:.5rem!important}.mb-3{margin-bottom:1rem!important}.mb-4{margin-bottom:1.5rem!important}.mb-5{margin-bottom:3rem!important}
.mt-0{margin-top:0!important}.mt-1{margin-top:.25rem!important}.mt-2{margin-top:.5rem!important}.mt-3{margin-top:1rem!important}.mt-4{margin-top:1.5rem!important}.mt-5{margin-top:3rem!important}
.pb-0{padding-bottom:0!important}.pb-1{padding-bottom:.25rem!important}.pb-2{padding-bottom:.5rem!important}.pb-3{padding-bottom:1rem!important}.pb-4{padding-bottom:1.5rem!important}.pb-5{padding-bottom:3rem!important}
.pt-0{padding-top:0!important}.pt-1{padding-top:.25rem!important}.pt-2{padding-top:.5rem!important}.pt-3{padding-top:1rem!important}.pt-4{padding-top:1.5rem!important}.pt-5{padding-top:3rem!important}
.m-b-xl{margin-bottom:40px!important}.m-b-lg{margin-bottom:30px!important}.m-b-md{margin-bottom:20px!important}
@media (min-width:992px){.mb-lg-0{margin-bottom:0!important}.mb-lg-3{margin-bottom:1rem!important}.mb-lg-4{margin-bottom:1.5rem!important}.mb-lg-5{margin-bottom:3rem!important}}
.elementor-heading-title{line-height:1.2}
.digi-tema-header .elementor-widget-wrap{display:flex!important;flex-wrap:nowrap!important;align-items:center}
.digi-tema-header .elementor-col-40:last-child .elementor-widget-wrap{justify-content:flex-end}
.digi-tema-header .elementor-widget-wrap .elementor-widget{width:auto;max-width:none}
@media (max-width:1024px){.digi-tema-header .elementor-widget-wrap .elementor-widget{margin-left:6px!important;margin-right:0!important}.digi-tema-header .elementor-column:first-child .elementor-widget{margin-left:0!important}}
.digi-tema-cats li.product-category img{mix-blend-mode:multiply}
.digi-tema-sidebar ul{list-style:none;margin:0;padding:0}.digi-tema-sidebar ul ul{padding-left:12px}
.digi-tema-sidebar li{padding:4px 0;font-size:12px;text-transform:uppercase}.digi-tema-sidebar li a{color:#777}
.digi-tema-sidebar .widget-title,.digi-tema-sidebar h5{font-size:14px;font-weight:700;color:#222529;padding-bottom:10px;border-bottom:1px solid #e7e7e7;margin-bottom:12px}
.digi-tema-sidebar .woocommerce-widget-layered-nav-list li{display:inline-block;margin:0 4px 6px 0;padding:0;text-transform:none}
.digi-tema-sidebar .woocommerce-widget-layered-nav-list li a{display:inline-block;padding:4px 8px;border:1px solid #e7e7e7;font-size:11px}.digi-tema-sidebar .woocommerce-widget-layered-nav-list .count{display:none}
.digi-tema-sidebar .product_list_widget li{display:block;overflow:hidden;padding:0 0 12px;text-transform:none;font-size:13px;line-height:1.4}.digi-tema-sidebar .product_list_widget li a{display:block;color:#222529}.digi-tema-sidebar .product_list_widget img{float:left!important;width:60px!important;height:auto;margin:0 12px 0 0!important}.digi-tema-sidebar .product_list_widget .product-title{display:block;overflow-wrap:normal;word-break:normal}.digi-tema-sidebar .product_list_widget .star-rating{margin:4px 0;font-size:11px}
.digi-tema-shop ul.products li.product{text-align:center;min-width:0;overflow:hidden}
.digi-tema-sidebar li.cat-parent{position:relative;padding-right:24px}
.digi-tema-toggle{position:absolute;right:0;top:2px;width:20px;height:20px;line-height:20px;text-align:center;cursor:pointer;color:#777;font-size:14px}
.digi-tema-toggle::before{content:"−"}.digi-closed .digi-tema-toggle::before{content:"+"}.digi-closed ul.children{display:none}
.digi-tema-filter{display:none}
@media (max-width:767px){.digi-tema-shop ul.products{grid-template-columns:repeat(2,minmax(0,1fr))!important}.digi-tema-filter{display:inline-flex;align-items:center;margin:0 0 15px;padding:8px 14px;border:1px solid #e7e7e7!important;background:#fff!important;color:#222529!important;border-radius:0!important;font-size:12px;font-weight:600;text-transform:uppercase;cursor:pointer}.digi-tema-shop .digi-tema-sidebar{position:fixed!important;top:0;left:0;bottom:0;z-index:9999;width:300px!important;max-width:85vw;background:#fff;overflow-y:auto;padding:20px!important;transform:translateX(-100%);transition:transform .25s;box-shadow:0 0 20px rgba(0,0,0,.15)}.digi-tema-filter-open .digi-tema-shop .digi-tema-sidebar{transform:none}.digi-tema-filter-open .digi-tema-filter-overlay{position:fixed;top:0;right:0;bottom:0;left:0;z-index:9998;background:rgba(0,0,0,.4)}}
.digi-tema-cat-list{display:block;margin-bottom:4px;font-size:10px!important;line-height:1.7;text-transform:uppercase;color:#777!important;opacity:.8;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.digi-tema-cat-list a,.digi-tema-cat-list a:visited{display:inline;margin:0;font-size:inherit!important;color:inherit!important}.digi-tema-cat-list a:hover{color:#222529!important}
.digi-tema-shop ul.products li.product,.digi-tema-product ul.products li.product{position:relative}
.digi-tema-shop li.product .digi-qv__open,.digi-tema-product li.product .digi-qv__open{position:absolute;top:0;left:0;right:0;z-index:3;margin-top:calc(100% - 30px);display:block;height:30px;line-height:30px;background:#2b2b2d;color:#fff!important;font-size:11px;font-weight:600;text-transform:uppercase;text-align:center;text-decoration:none;opacity:0;transition:opacity .2s}
.digi-tema-shop li.product:hover .digi-qv__open,.digi-tema-shop li.product .digi-qv__open:focus,.digi-tema-product li.product:hover .digi-qv__open,.digi-tema-product li.product .digi-qv__open:focus{opacity:.9}
@media (hover:none){.digi-tema-shop li.product .digi-qv__open,.digi-tema-product li.product .digi-qv__open{display:none}}
.digi-tema-shop ul.products li.product .star-rating,.digi-tema-product ul.products li.product .star-rating{float:none;margin:4px auto!important;font-size:11px}
.digi-tema-summary{position:relative}.digi-tema-summary .product_title{padding-right:70px}
.digi-tema-product-nav{position:absolute!important;top:0;right:0;width:auto!important;z-index:2}.digi-tema-product-nav .elementor-post-navigation{gap:6px}
.digi-tema-shop ul.products li.product img{aspect-ratio:1/1;object-fit:contain;width:100%}
.digi-tema-shop ul.products li.product .woocommerce-loop-product__title{font-size:13px!important;font-weight:400;color:#222529;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.digi-tema-shop ul.products li.product .price,.digi-tema-product .price{color:#444!important;font-weight:600}
.digi-tema-shop ul.products li.product .button,.digi-tema-product ul.products li.product .button{background:#fff!important;color:#222529!important;border:1px solid #e7e7e7!important;font-size:11px!important;font-weight:600;text-transform:uppercase;border-radius:0!important}
.digi-tema-product .single_add_to_cart_button,.digi-tema-product button.single_add_to_cart_button{background:#6b6b6b!important;color:#fff!important;text-transform:uppercase;font-size:12px!important;font-weight:600;border-radius:0!important;padding:12px 24px!important}
.digi-tema-product .woocommerce-Tabs-panel--description h2:first-of-type{display:none}
.digi-tema-product .product_title{font-size:1.4rem;font-weight:700;text-transform:uppercase;color:#222529}
.elementor-widget.w-auto{width:auto!important;max-width:none;display:inline-block;vertical-align:middle}
.ml-1{margin-left:.25rem!important}.ml-2{margin-left:.5rem!important}.ml-3{margin-left:1rem!important}.ml-4{margin-left:1.5rem!important}.ml-5{margin-left:3rem!important}
.mr-1{margin-right:.25rem!important}.mr-2{margin-right:.5rem!important}.mr-3{margin-right:1rem!important}.mr-4{margin-right:1.5rem!important}.mr-5{margin-right:3rem!important}
@media (min-width:768px){.pl-md-1{padding-left:.25rem!important}.pl-md-3{padding-left:1rem!important}}
@media (min-width:992px){.mr-lg-4{margin-right:1.5rem!important}.ml-lg-4{margin-left:1.5rem!important}}
.digi-tema-top a,.digi-tema-top .digi-tema-login .elementor-heading-title,.digi-tema-top .digi-tema-login .elementor-heading-title a{color:#999!important;font-size:12px!important;font-weight:400!important;text-transform:uppercase;line-height:1.5}
.digi-tema-login .elementor-heading-title::before{content:"|";margin:0 10px;color:#ccc}
.digi-tema-header .widget_product_search form{position:relative}
.digi-tema-header .widget_product_search .search-field{position:absolute;right:0;top:calc(100% + 8px);width:0;opacity:0;pointer-events:none;z-index:20;background:#fff;transition:width .2s,opacity .2s}
.digi-tema-header .widget_product_search.is-open .search-field,.digi-tema-header .widget_product_search form:focus-within .search-field{width:220px;opacity:1;pointer-events:auto}
.digi-tema-header .digi-tema-search-cat{position:absolute;right:0;top:calc(100% + 50px);width:0;opacity:0;pointer-events:none;z-index:20;background:#fff;transition:width .2s,opacity .2s}
.digi-tema-header .widget_product_search.is-open .digi-tema-search-cat,.digi-tema-header .widget_product_search form:focus-within .digi-tema-search-cat{width:220px;opacity:1;pointer-events:auto}
.digi-tema-header .widget_product_search button{display:block!important;width:26px;height:26px;padding:0!important;border:0!important;background:transparent url("data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 24 24%27 fill=%27none%27 stroke=%27%23222529%27 stroke-width=%272%27%3E%3Ccircle cx=%2711%27 cy=%2711%27 r=%277%27/%3E%3Cpath d=%27m20 20-4-4%27/%3E%3C/svg%3E") center/22px no-repeat!important;font-size:0!important;color:transparent!important}.digi-tema-footer ul{list-style:none;margin:0;padding:0}.digi-tema-footer li{padding:2px 0}
.digi-tema-footer a{color:inherit}.digi-tema-footer a:hover{text-decoration:underline}
.digi-tema-footer .elementor-widget-text-editor{font-size:12px;line-height:1.8}
.digi-tema-footer .elementor-heading-title{font-size:12px;font-weight:600;text-transform:uppercase}
.digi-tema-cats li.product-category{position:relative;background:#e9e9e9;overflow:hidden}
.digi-tema-cats li.product-category a{display:block;position:relative}
.digi-tema-cats li.product-category img{margin:0!important;width:100%;aspect-ratio:1/1;object-fit:contain;background:#e9e9e9}
.digi-tema-cats .woocommerce-loop-category__title{position:absolute;left:0;right:0;top:50%;transform:translateY(-50%);margin:0!important;padding:0 10px!important;text-align:center;color:#fff!important;font-size:.8125rem!important;font-weight:700;text-transform:uppercase;text-shadow:0 1px 3px rgba(0,0,0,.6)}
.digi-tema-cats .woocommerce-loop-category__title mark.count{display:block;background:none;color:#fff;font-size:.6875rem;font-weight:400;text-transform:none}';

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
		$extra = ' digi-tema-autoplay-' . ( 'no' === ( $el['settings']['autoplay'] ?? '' ) ? 0 : max( 1000, $auto ) ) . ( 'yes' === ( $el['settings']['show_nav'] ?? 'yes' ) ? '' : ' digi-tema-nonav' );
		// Porto pinta los puntos por defecto (el editor no guarda `show_dots` mientras siga en «sí»).
		$extra .= 'yes' === (string) ( $el['settings']['show_dots'] ?? 'yes' ) ? ' digi-tema-dots' : '';
		$s['css_classes']   = trim( (string) ( $s['css_classes'] ?? '' ) . ' digi-tema-carousel digi-tema-carousel--' . $items . $extra );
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
				$keep['_css_classes'] = trim( (string) ( $keep['_css_classes'] ?? '' ) . ' digi-tema-cats' );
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
		return $out + self::card_parts( (array) ( $ctx['porto'] ?? array() ) );
	}

	/**
	 * «Vista rápida» de Porto en las tarjetas (`product-quickview`, encendida por defecto) → la parte `quickview` de los
	 * Productos de DIGITALÍSIMO Elements (su diálogo con la ficha y el carrito), con las demás partes de siempre. Pura.
	 */
	public static function card_parts( array $porto ) {
		if ( isset( $porto['product-quickview'] ) && empty( $porto['product-quickview'] ) ) {
			return array();
		}
		return array( 'digitalisimo_wc_custom' => 'yes', 'digitalisimo_wc_parts' => array( 'image', 'title', 'rating', 'price', 'cart', 'badge', 'quickview' ) );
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
		$rel = static function ( $u ) {
			$at = strpos( (string) $u, '/uploads/' );
			return false === $at ? '' : (string) preg_replace( '/[?#].*$/', '', substr( (string) $u, $at + 9 ) );
		};
		if ( $id > 0 && is_callable( $attachment_url ) ) {
			$here = (string) call_user_func( $attachment_url, $id );
			// El id sólo vale si su archivo es el mismo que guardó Porto (unas opciones de una demo traen ids de otro sitio).
			if ( '' !== $here && ( '' === $rel( $url ) || $rel( $here ) === $rel( $url ) ) ) {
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

	/**
	 * Fuentes propias de Porto (Redux, `uploads/redux/custom-fonts/fonts.css`) → @font-face para el CSS del kit. Ese
	 * archivo guarda la dirección del sitio donde se subieron (en una copia, la de producción): cada fuente se reescribe con
	 * la dirección de los archivos de ESTE sitio (`$baseurl`) y sólo si el archivo está aquí (`$exists` recibe la ruta
	 * dentro de uploads); las que no, se quitan. Nunca queda una dirección de otro sitio. Pura.
	 */
	public static function redux_fonts_css( $css, $baseurl, $exists ) {
		$out = array();
		if ( ! preg_match_all( '/@font-face\s*\{[^}]*\}/i', (string) $css, $blocks ) ) {
			return '';
		}
		foreach ( $blocks[0] as $block ) {
			$ok    = true;
			$block = (string) preg_replace_callback( '/url\(\s*([\'"]?)([^\'")]+)\1\s*\)/i', static function ( $m ) use ( &$ok, $baseurl, $exists ) {
				$at = strpos( $m[2], '/uploads/' );
				$rel = false === $at ? '' : ltrim( substr( $m[2], $at + 9 ), '/' );
				$rel = (string) preg_replace( '/[?#].*$/', '', $rel );
				if ( '' === $rel || false !== strpos( $rel, '..' ) || ! call_user_func( $exists, $rel ) ) {
					$ok = false;
					return $m[0];
				}
				return "url('" . rtrim( (string) $baseurl, '/' ) . '/' . $rel . "')";
			}, $block );
			if ( $ok && false !== stripos( $block, 'url(' ) ) {
				$out[] = $block;
			}
		}
		return implode( "\n", $out );
	}

	/* ------------------------------------------------------------------ Tarjetas de producto (front, con el tema propio) */

	/** Opción (con carga automática) que enciende las tarjetas de Porto con el tema propio: `rating`, `category`. */
	const FRONT = 'digitalisimo_porto_front';

	/** Lo que Porto pinta en cada tarjeta de producto, según sus opciones. Pura. */
	public static function front_settings( array $porto ) {
		return array(
			'rating'   => ! isset( $porto['woo-show-rating'] ) || ! empty( $porto['woo-show-rating'] ),
			'category' => true,
		) + ( 'product' === ( $porto['search-type'] ?? '' ) && ! empty( $porto['search-cats'] ) ? array( 'search' => array( 'placeholder' => (string) ( $porto['search-placeholder'] ?? '' ) ) ) : array() );
	}

	/** Estrellas de la tarjeta: Porto las pinta vacías aunque nadie haya valorado el producto. Pura. */
	public static function rating_html( $html, $rating = 0, $count = 0 ) {
		if ( '' !== trim( (string) $html ) || (float) $rating > 0 ) {
			return $html;
		}
		return '<div class="star-rating" role="img" aria-label="Sin valoraciones"><span style="width:0%"></span></div>';
	}

	/**
	 * Buscador de productos de Porto con su desplegable de categorías (`$cats`: [slug, nombre, nivel]), con las clases del
	 * buscador de WooCommerce que usan el JS y el CSS del icono. Pura.
	 */
	public static function search_html( $home, $placeholder, array $cats ) {
		$e    = static function ( $v ) {
			return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' );
		};
		$html = '<div class="widget_product_search digi-tema-search"><form role="search" method="get" class="woocommerce-product-search" action="' . $e( $home ) . '">'
			. '<input type="search" class="search-field" name="s" value="" placeholder="' . $e( $placeholder ) . '" aria-label="Buscar productos" />';
		if ( $cats ) {
			$html .= '<select name="product_cat" class="digi-tema-search-cat" aria-label="Categoría"><option value="">Todas las categorías</option>';
			foreach ( $cats as $c ) {
				$html .= '<option value="' . $e( $c[0] ?? '' ) . '">' . str_repeat( '&nbsp;&nbsp;&nbsp;', max( 0, (int) ( $c[2] ?? 0 ) ) ) . htmlspecialchars( (string) ( $c[1] ?? '' ), ENT_QUOTES, 'UTF-8', false ) . '</option>';
			}
			$html .= '</select>';
		}
		return $html . '<button type="submit" value="Buscar">Buscar</button><input type="hidden" name="post_type" value="product" /></form></div>';
	}

	/** Shortcode `[digitalisimo_porto_search sub="1"]`: el buscador de Porto con las categorías de producto de ahora. */
	public static function search_shortcode( $atts ) {
		$atts     = is_array( $atts ) ? $atts : array();
		$settings = get_option( self::FRONT );
		$cats     = array();
		// Una sola consulta: el árbol se arma aquí.
		$terms    = taxonomy_exists( 'product_cat' ) ? get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'orderby' => 'name' ) ) : array();
		$children = array();
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			$children[ (int) $t->parent ][] = $t;
		}
		$sub  = '1' === (string) ( $atts['sub'] ?? '1' );
		$walk = static function ( $parent, $depth ) use ( &$walk, &$cats, $children, $sub ) {
			foreach ( $children[ $parent ] ?? array() as $t ) {
				$cats[] = array( (string) $t->slug, (string) $t->name, $depth );
				if ( $sub && $depth < 3 ) {
					$walk( (int) $t->term_id, $depth + 1 );
				}
			}
		};
		$walk( 0, 0 );
		return self::cls( self::search_html( home_url( '/' ), (string) ( $settings['search']['placeholder'] ?? '' ), $cats ) );
	}

	/** Categorías de la tarjeta (lista de [nombre, dirección]), arriba del título como en Porto. Pura. */
	public static function category_html( array $terms ) {
		$links = array();
		foreach ( $terms as $t ) {
			// Los nombres llegan como los guarda WordPress (`&amp;`): sin volver a escapar lo ya escapado.
			$links[] = '<a href="' . htmlspecialchars( (string) ( $t[1] ?? '' ), ENT_QUOTES, 'UTF-8' ) . '">' . htmlspecialchars( (string) ( $t[0] ?? '' ), ENT_QUOTES, 'UTF-8', false ) . '</a>';
		}
		return $links ? '<span class="digi-tema-cat-list">' . implode( ', ', $links ) . '</span>' : '';
	}

	/**
	 * Prefijo de clases de lo guardado (STATE o la opción del front). Pura: sin nada guardado, el neutro; guardado sin
	 * «clases» (una conversión de Migración 1.0.48 o anterior), el de antes; si no, el que diga.
	 */
	public static function prefix_for( array $saved ) {
		if ( ! $saved ) {
			return self::CLS;
		}
		return self::LEGACY_CLS === (string) ( $saved['clases'] ?? self::LEGACY_CLS ) ? self::LEGACY_CLS : self::CLS;
	}

	/** Prefijo de clases de este sitio (lo decide STATE una vez por petición). */
	public static function class_prefix() {
		if ( null === self::$cls ) {
			$state      = function_exists( 'get_option' ) ? get_option( self::STATE ) : false;
			self::$cls  = self::prefix_for( is_array( $state ) ? $state : array() );
		}
		return self::$cls;
	}

	/** Fija el prefijo de esta petición (el arranque del front y las pruebas); null vuelve a leerlo de STATE. */
	public static function use_prefix( $prefix ) {
		self::$cls = in_array( $prefix, array( self::CLS, self::LEGACY_CLS ), true ) ? $prefix : null;
	}

	/** Las clases de la conversión en `$text` (HTML, JSON, CSS o JS) con el prefijo de este sitio. */
	public static function cls( $text ) {
		return self::LEGACY_CLS === self::class_prefix() ? str_replace( self::CLS, self::LEGACY_CLS, (string) $text ) : (string) $text;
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
		self::use_prefix( self::prefix_for( $settings ) );
		if ( ! empty( $settings['rating'] ) ) {
			add_filter( 'woocommerce_product_get_rating_html', array( __CLASS__, 'rating_html' ), 20, 3 );
		}
		if ( ! empty( $settings['category'] ) ) {
			add_action( 'woocommerce_shop_loop_item_title', array( __CLASS__, 'card_category' ), 5 );
		}
		if ( ! empty( $settings['search'] ) ) {
			add_shortcode( 'digitalisimo_porto_search', array( __CLASS__, 'search_shortcode' ) );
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
		// El enlace del producto (WooCommerce lo abre en woocommerce_before_shop_loop_item y lo cierra en
		// woocommerce_after_shop_loop_item) sigue abierto aquí: un enlace dentro de otro no es HTML válido y el navegador
		// saca los de la categoría de su etiqueta (salían con el color de enlace del kit, no con el gris de Porto).
		$open = null;
		if ( function_exists( 'woocommerce_template_loop_product_link_open' ) && false !== has_action( 'woocommerce_before_shop_loop_item', 'woocommerce_template_loop_product_link_open' ) && false !== has_action( 'woocommerce_after_shop_loop_item', 'woocommerce_template_loop_product_link_close' ) ) {
			ob_start();
			woocommerce_template_loop_product_link_open();
			$open = (string) ob_get_clean();
		}
		echo self::cls( self::card_category_html( self::category_html( $out ), $open ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en category_html(); $open es el enlace de WooCommerce.
	}

	/**
	 * Las categorías de la tarjeta fuera del enlace del producto: con `$link_open` (el `<a>` que abre WooCommerce), lo
	 * cierra antes y lo vuelve a abrir después, así el título y lo demás siguen siendo enlace. Pura.
	 */
	public static function card_category_html( $html, $link_open = null ) {
		if ( '' === (string) $html ) {
			return '';
		}
		return null === $link_open || '' === trim( (string) $link_open ) ? (string) $html : '</a>' . $html . $link_open;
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
			$row = array( 'layout' => 'boxed', 'gap' => 'no', 'content_position' => 'middle', 'css_classes' => 'digi-tema-header' . ( 'top' === $band ? ' digi-tema-top' : '' ) );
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
						return array( self::make( $id, 'nav-menu', $nav ), self::make( substr( md5( $id . '-login' ), 0, 7 ), 'heading', array( 'title' => 'Entrar', 'header_size' => 'span', 'link' => array( 'url' => (string) $ctx['account_url'] ), '_css_classes' => 'digi-tema-login' ) ) );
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
				if ( 'product' === ( $porto['search-type'] ?? '' ) && ! empty( $porto['search-cats'] ) ) {
					// Con el desplegable de categorías de Porto: su shortcode (front_init()), que lee las categorías al pintar.
					return self::make( $id, 'shortcode', array( 'shortcode' => '[digitalisimo_porto_search sub="' . ( ! empty( $porto['search-sub-cats'] ) ? '1' : '0' ) . '"]' ) );
				}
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
		$main = array( 'layout' => 'boxed', 'gap' => 'extended', 'css_classes' => 'digi-tema-footer', 'padding' => array( 'unit' => 'px', 'top' => '50', 'right' => '0', 'bottom' => '30', 'left' => '0', 'isLinked' => false ) );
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

	/**
	 * Pie hecho con el constructor de plantillas de Porto (Porto Builder, tipo `footer`): Porto lo elige por condiciones
	 * (`builder_conditions['footer']` de los ajustes del tema; `all` = todo el sitio) o por página o categoría (metadatos
	 * `_porto_builder_footer` / `_porto_builder_single_footer`), y entonces no pinta sus áreas de widgets. Pura: recibe las
	 * condiciones de pie con valor, si hay alguna por página o categoría (`$overrides`), el `_elementor_data` ya
	 * decodificado de la plantilla de `all` y su estado. null si Porto no usa su constructor para el pie. Si sí, sólo con
	 * una plantilla para todo el sitio, publicada, hecha con el editor y sin widgets de Porto sin equivalente, sus
	 * elementos pasan tal cual (con los de Porto convertidos); si no, el pie queda vacío (el tema se queda en Porto) y el
	 * aviso dice por qué.
	 *
	 * @return array{0:array,1:array}|null datos y avisos.
	 */
	public static function builder_footer( array $conditions, $overrides, $data, $status, array $ctx = array() ) {
		$conditions = array_filter( $conditions );
		if ( ! $conditions && ! $overrides ) {
			return null;
		}
		$id = (int) ( $conditions['all'] ?? 0 );
		if ( $overrides || array_diff( array_keys( $conditions ), array( 'all' ) ) ) {
			return array( array(), array( 'Pie de Porto hecho con su constructor de plantillas y con un pie distinto por página o por categoría: no hay un solo pie que pasar a la plantilla y el tema se queda en Porto.' ) );
		}
		if ( 'publish' !== (string) $status || ! is_array( $data ) || ! $data ) {
			return array( array(), array( sprintf( 'Pie de Porto hecho con su constructor de plantillas (plantilla %d), sin contenido del editor que pasar: el tema se queda en Porto.', $id ) ) );
		}
		list( $out, $rep ) = self::convert_elements( $data, $ctx );
		if ( ! empty( $rep['kept'] ) ) {
			return array( array(), array( sprintf( 'Pie de Porto hecho con su constructor de plantillas (plantilla %d), con widgets de Porto sin equivalente (%s): el tema se queda en Porto.', $id, implode( ', ', array_keys( $rep['kept'] ) ) ) ) );
		}
		return array( $out, array_values( array_unique( array_merge( array( sprintf( 'Pie de Porto hecho con su constructor de plantillas (plantilla %d): pasa tal cual a la plantilla de pie.', $id ) ), (array) ( $rep['notes'] ?? array() ) ) ) ) );
	}

	/**
	 * Una plantilla de esta conversión que alguien editó después no se rehace (template()): nunca en silencio. Si lo que
	 * se quería escribir no es lo que tiene, el aviso lo dice; el pie además se compara al cambiar de tema
	 * (Front::compare_footer()), así que uno que ya no es el de Porto (p. ej. su constructor de plantillas) vuelve a Porto.
	 *
	 * @return string[]
	 */
	private static function edited_note( $piece, $what, $id, $doc, $builder ) {
		$json = is_array( $doc ) ? (string) wp_json_encode( $doc ) : '';
		// Lo que se quería escribir ya es lo que esta conversión escribió la otra vez (`_hash`): lo que cambió después (la
		// etapa de PRO a widgets propios, o una persona) no deja nada de Porto sin pasar. Sólo avisa si hay algo nuevo.
		if ( $id < 1 || '' === $json || md5( $json ) === (string) get_post_meta( $id, self::MADE . '_hash', true ) || (string) get_post_meta( $id, '_elementor_data', true ) === $json ) {
			return array();
		}
		return array( sprintf( '%s de Porto ya existía y alguien editó su plantilla después (%d): se conservó lo editado y no se rehizo%s.', $what, $id, $builder ? ' con el pie del constructor de plantillas de Porto; al cambiar de tema se compara el pie y, si no responde igual, vuelve a Porto' : '' ) );
	}

	/** Lee del sitio en curso el pie del constructor de Porto para builder_footer(); null si Porto no lo usa. */
	private static function builder_footer_site( array $ctx ) {
		$conds = function_exists( 'get_theme_mod' ) ? get_theme_mod( 'builder_conditions' ) : array();
		$foot  = is_array( $conds ) && is_array( $conds['footer'] ?? null ) ? $conds['footer'] : array();
		$over  = false;
		// Sólo las que eligen un pie (id > 0): Porto deja el metadato vacío al quitarlo.
		foreach ( (array) get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_porto_builder_footer', 'meta_value' => '0', 'meta_compare' => '>', 'meta_type' => 'NUMERIC', 'no_found_rows' => true, 'suppress_filters' => true ) ) as $pid ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			$over = $over || (int) get_post_meta( (int) $pid, '_porto_builder_footer', true ) > 0;
		}
		if ( ! $over && function_exists( 'get_terms' ) ) {
			$terms = get_terms( array( 'hide_empty' => false, 'fields' => 'ids', 'number' => 1, 'meta_query' => array( 'relation' => 'OR', array( 'key' => '_porto_builder_footer', 'value' => '0', 'compare' => '>', 'type' => 'NUMERIC' ), array( 'key' => '_porto_builder_single_footer', 'value' => '0', 'compare' => '>', 'type' => 'NUMERIC' ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			$over  = is_array( $terms ) && (bool) $terms;
		}
		$id   = (int) ( $foot['all'] ?? 0 );
		$raw  = $id > 0 && 'porto_builder' === get_post_type( $id ) ? get_post_meta( $id, '_elementor_data', true ) : '';
		$data = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		return self::builder_footer( $foot, $over, $data, $id > 0 && 'porto_builder' === get_post_type( $id ) ? (string) get_post_status( $id ) : '', $ctx );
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
		// Los Productos con la consulta actual (los del archivo, con su paginación, como «Productos del archivo»): así llevan
		// la «Vista rápida» de Porto con la parte de los Productos de Elements, que el widget del archivo no tiene. Los
		// productos por página salen del catálogo de WooCommerce (catalog_settings()); las columnas, también aquí.
		$cat  = self::catalog_settings( $porto );
		$list = self::make( substr( md5( 'shop-products' ), 0, 7 ), 'woocommerce-products', array(
			'query_post_type'   => 'current_query',
			'columns'           => (string) $cat['woocommerce_catalog_columns'],
			'rows'              => (string) $cat['woocommerce_catalog_rows'],
			'paginate'          => 'yes',
			'allow_order'       => 'yes',
			'show_result_count' => 'yes',
		) + self::card_parts( $porto ) );
		$bar    = self::column( 'shop-side', 25, $side, array( 'css_classes' => 'digi-tema-sidebar', '_inline_size_mobile' => 100 ) );
		$main   = self::column( 'shop-main', 75, array( $list ), array( '_inline_size_mobile' => 100 ) );
		if ( ! $side ) {
			$notes[] = 'Tienda de Porto: el área de la barra lateral está vacía; la plantilla sale sin barra.';
			$main = self::column( 'shop-main', 100, array( $list ) );
		}
		// Porto no pinta migas ni título en la tienda: la plantilla empieza en la barra y la lista.
		$rows = array(
			self::section( 'shop-body', array( 'layout' => 'boxed', 'gap' => 'extended', 'css_classes' => 'digi-tema-shop', 'padding' => array( 'unit' => 'px', 'top' => '30', 'right' => '0', 'bottom' => '30', 'left' => '0', 'isLinked' => false ) ), $side ? ( 'right-sidebar' === $layout ? array( $main, $bar ) : array( $bar, $main ) ) : array( $main ) ),
		);
		return array( $rows, $notes );
	}

	/**
	 * Columnas y filas de la tienda de Porto (`shop-product-cols` y el primer número de `category-item`, los productos por
	 * página) → ajustes del catálogo de WooCommerce, que usa la lista del archivo con el tema propio (Porto los pisa con
	 * sus filtros mientras está activo). Pura.
	 */
	public static function catalog_settings( array $porto ) {
		$cols = max( 1, min( 6, (int) ( $porto['shop-product-cols'] ?? 4 ) ) );
		$per  = (int) explode( ',', (string) ( $porto['category-item'] ?? '' ) )[0];
		$per  = $per > 0 ? $per : 12;
		return array( 'woocommerce_catalog_columns' => $cols, 'woocommerce_catalog_rows' => max( 1, (int) ceil( $per / $cols ) ) );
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
			$right[] = $w( 'nav', 'post-navigation', array( 'show_label' => '', 'show_title' => '', 'show_borders' => '', 'arrow_previous_icon' => array( 'value' => 'fas fa-angle-left', 'library' => 'fa-solid' ), 'arrow_next_icon' => array( 'value' => 'fas fa-angle-right', 'library' => 'fa-solid' ), '_css_classes' => 'digi-tema-product-nav' ) );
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
		$rows[] = self::section( 'prod-main', array( 'layout' => 'boxed', 'gap' => 'extended', 'css_classes' => 'digi-tema-product', 'padding' => array( 'unit' => 'px', 'top' => '30', 'right' => '0', 'bottom' => '0', 'left' => '0', 'isLinked' => false ) ), array(
			self::column( 'prod-images', 50, array( $w( 'images', 'woocommerce-product-images' ) ), array( '_inline_size_mobile' => 100 ) ),
			self::column( 'prod-summary', 50, $right, array( '_inline_size_mobile' => 100, 'css_classes' => 'digi-tema-summary' ) ),
		) );
		$rows[] = self::section( 'prod-tabs', array( 'layout' => 'boxed', 'css_classes' => 'digi-tema-product', 'padding' => array( 'unit' => 'px', 'top' => '30', 'right' => '0', 'bottom' => '0', 'left' => '0', 'isLinked' => false ) ), array( self::column( 'prod-tabs', 100, array( $w( 'tabs', 'woocommerce-product-data-tabs' ) ) ) ) );
		$more = array();
		$rel  = max( 1, min( 6, (int) ( $porto['product-related-cols'] ?? 4 ) ) );
		if ( ! empty( $porto['product-upsells'] ) ) {
			$more[] = $w( 'upsell', 'woocommerce-product-upsell', array( 'columns' => (string) max( 1, min( 6, (int) ( $porto['product-upsells-cols'] ?? $rel ) ) ) ) );
		}
		if ( ! isset( $porto['product-related'] ) || ! empty( $porto['product-related'] ) ) {
			$more[] = $w( 'related', 'woocommerce-product-related', array( 'columns' => (string) $rel, 'posts_per_page' => (string) max( 1, min( 24, (int) ( $porto['product-related-count'] ?? $rel ) ) ) ) );
		}
		if ( $more ) {
			$rows[] = self::section( 'prod-more', array( 'layout' => 'boxed', 'css_classes' => 'digi-tema-product', 'padding' => array( 'unit' => 'px', 'top' => '30', 'right' => '0', 'bottom' => '30', 'left' => '0', 'isLinked' => false ) ), array( self::column( 'prod-more', 100, $more ) ) );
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

	/** Estado de la conversión del sitio (opción sin carga automática): ids de lo creado, dirección del sitio y si está publicada. */
	const STATE = 'digitalisimo_porto_converted';
	/** Hora de la copia de cada documento (para saber, al volver atrás, si es anterior a la de la migración de contenido). */
	const BACKUP_TIME = '_digitalisimo_porto_backup_time';
	/** Huella (md5) del `_elementor_data` que escribió la conversión: si cambió después, volver atrás no lo pisa (salvo forzar). */
	const MARK = '_digitalisimo_porto_mark';
	/** '1' si la copia de Porto es la original (no había copia de la migración de contenido al convertir), '0' si no. */
	const FIRST = '_digitalisimo_porto_first';
	/** Marca F8 de la migración de contenido (Migration::F8_MARK): la huella de lo que escribió, que --revert compara. */
	const EP_F8 = '_digitalisimo_ep_f8';
	/** Copia de los documentos de la migración de contenido (Migration::BACKUP, `{time, data}` en JSON). */
	const EP_BACKUP = '_digitalisimo_ep_backup';
	/** Lo que la conversión crea, por clave de STATE. */
	const PIECES = array( 'header', 'footer', 'shop', 'product', 'script' );

	/**
	 * Candado «mismo sitio» (Nunca mezclar sitios): '' si las opciones que se leen son de este sitio; si la caché de
	 * objetos da las de otro, el motivo, y no se escribe nada.
	 */
	public static function alien() {
		return class_exists( '\\Digitalisimo_Same_Site', false ) ? (string) \Digitalisimo_Same_Site::refusal( 'Migrar' ) : '';
	}

	/** Documentos (no revisiones) con widgets de Porto o secciones en carrusel de Porto, desde el id $after. */
	public static function documents( $after = 0, $limit = 0 ) {
		global $wpdb;
		$sql = "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_elementor_data' AND p.post_type <> 'revision' AND pm.post_id > %d AND ( pm.meta_value LIKE %s OR pm.meta_value LIKE %s ) ORDER BY pm.post_id" . ( $limit ? ' LIMIT ' . max( 1, (int) $limit ) : '' );
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, (int) $after, '%' . $wpdb->esc_like( '"widgetType":"porto_' ) . '%', '%' . $wpdb->esc_like( '"as_param":"carousel"' ) . '%' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Convierte un documento. La primera vez guarda su copia, su hora y si es la copia más antigua (`FIRST`: aún no había
	 * copia de la migración de contenido), que decide la vuelta atrás sin depender del reloj. La huella de lo escrito
	 * (`MARK`) y la marca F8 de la migración de contenido se ponen al día sólo si nadie editó el documento desde la
	 * escritura anterior: así --revert sigue sabiendo qué no debe pisar. Devuelve el informe (con `written`) o null.
	 */
	public static function convert_document( $post_id, array $ctx, $dry = false ) {
		$post_id = (int) $post_id;
		$raw     = (string) get_post_meta( $post_id, '_elementor_data', true );
		$data    = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		list( $new, $r ) = self::convert_elements( $data, $ctx );
		if ( ! $r['converted'] && empty( $r['carousel'] ) ) {
			return null;
		}
		$r['written'] = false;
		if ( $dry ) {
			return $r;
		}
		$json = self::cls( (string) wp_json_encode( $new ) );
		if ( '' === (string) get_post_meta( $post_id, self::BACKUP, true ) ) {
			update_post_meta( $post_id, self::FIRST, '' === (string) get_post_meta( $post_id, self::EP_BACKUP, true ) ? '1' : '0' );
			update_post_meta( $post_id, self::BACKUP_TIME, time() );
			update_post_meta( $post_id, self::BACKUP, wp_slash( $raw ) );
		}
		$mark = (string) get_post_meta( $post_id, self::MARK, true );
		update_post_meta( $post_id, '_elementor_data', wp_slash( $json ) );
		if ( '' === $mark || md5( $raw ) === $mark ) {
			update_post_meta( $post_id, self::MARK, md5( $json ) );
		}
		// Como Aliases (Playground P9): la marca F8 de la migración de contenido sigue a lo que escribe la misma tarea. Se lee
		// como Migration::f8_mark(): de su meta o, en la primera conversión, de dentro de su copia; se escribe en la meta.
		$f8 = json_decode( (string) get_post_meta( $post_id, self::EP_F8, true ), true );
		if ( ! is_array( $f8 ) ) {
			$ep = json_decode( (string) get_post_meta( $post_id, self::EP_BACKUP, true ), true );
			$f8 = is_array( $ep ) && is_array( $ep['f8'] ?? null ) ? $ep['f8'] : null;
		}
		if ( is_array( $f8 ) && md5( $raw ) === (string) ( $f8['hash'] ?? '' ) ) {
			$f8['hash'] = md5( $json );
			update_post_meta( $post_id, self::EP_F8, wp_slash( (string) wp_json_encode( $f8 ) ) );
		}
		delete_post_meta( $post_id, '_elementor_css' );
		delete_post_meta( $post_id, '_elementor_element_cache' );
		$r['written'] = true;
		return $r;
	}

	/**
	 * Convierte todos los documentos y las piezas del sitio (`wp digitalisimo-migration --porto`). Con `$dry` no escribe
	 * nada. Desde la línea de órdenes lo convertido queda publicado (live()); Migrar lo deja en borrador y lo publica al
	 * cambiar al tema propio.
	 *
	 * @return array informe.
	 */
	public static function apply( $dry = false, $live = true ) {
		$alien = $dry ? '' : self::alien();
		if ( '' !== $alien ) {
			return array( 'refused' => $alien );
		}
		$ctx    = self::context();
		$report = array( 'documents' => array(), 'converted' => array(), 'kept' => array(), 'notes' => array() );
		foreach ( self::documents() as $post_id ) {
			$r = self::convert_document( $post_id, $ctx, $dry );
			if ( null === $r ) {
				continue;
			}
			$report['documents'][] = $post_id;
			$report                = self::merge( $report, $r );
		}
		$site = self::apply_site( $dry, $live, ! empty( $report['carousel'] ), $ctx );
		$site['notes'] = array_values( array_unique( array_merge( $report['notes'], (array) ( $site['notes'] ?? array() ) ) ) );
		return array_merge( $report, $site );
	}

	/** Suma el informe de un documento al de la conversión. */
	public static function merge( array $report, array $r ) {
		foreach ( array( 'converted', 'kept' ) as $k ) {
			foreach ( (array) ( $r[ $k ] ?? array() ) as $t => $n ) {
				$report[ $k ][ $t ] = ( $report[ $k ][ $t ] ?? 0 ) + $n;
			}
		}
		$report['notes']    = array_values( array_unique( array_merge( (array) ( $report['notes'] ?? array() ), (array) ( $r['notes'] ?? array() ) ) ) );
		$report['carousel'] = ! empty( $report['carousel'] ) || ! empty( $r['carousel'] );
		return $report;
	}

	/**
	 * Piezas del sitio, sólo con Porto activo (un sitio que ya no lo usa no recibe nada de Porto, aunque queden sus
	 * opciones): cabecera, pie, tienda y ficha de producto como plantillas del Theme Builder y el fragmento de JS, en
	 * borrador salvo `$live`. El kit, el catálogo, el logo y las tarjetas NO se tocan aquí: los pone live( true ) al
	 * cambiar al tema propio y los quita live( false ). Guarda en STATE lo creado, la dirección de este sitio y el tema
	 * del que viene. `$user`: quien pulsó Migrar (el `<script>` del fragmento sólo se conserva guardado por alguien con
	 * `unfiltered_html`).
	 *
	 * @return array informe (header, footer, shop, product, script, kit, notes).
	 */
	public static function apply_site( $dry = false, $live = false, $carousel = false, $ctx = null, $user = 0 ) {
		$alien = $dry ? '' : self::alien();
		if ( '' !== $alien ) {
			return array( 'refused' => $alien, 'notes' => array() );
		}
		$report = array( 'header' => 0, 'footer' => 0, 'kit' => 0, 'notes' => array() );
		$made   = array();
		if ( 'porto' !== get_template() ) {
			$report['notes'][] = 'El tema activo no es Porto: no se crean cabecera, pie ni kit desde las opciones de Porto que quedaron en el sitio.';
			return $report;
		}
		$ctx    = is_array( $ctx ) ? $ctx : self::context();
		$porto  = (array) $ctx['porto'];
		$status = $live ? 'publish' : 'draft';
		if ( ! $porto ) {
			$report['notes'][] = 'Este sitio no tiene opciones de Porto: no hay cabecera, pie ni kit que traer.';
			return $report;
		}
		$layouts = get_option( 'porto_header_builder_layouts' );
		$builder = get_option( 'porto_header_builder' );
		$sel     = is_array( $builder ) ? (string) ( $builder['selected_layout'] ?? '' ) : '';
		if ( 'header_builder' === ( $porto['header-type-select'] ?? '' ) && is_array( $layouts ) && isset( $layouts[ $sel ]['elements'] ) ) {
			list( $doc, $notes ) = self::header_document( (array) $layouts[ $sel ]['elements'], $ctx );
			$report['notes']     = array_merge( $report['notes'], $notes );
			$made['header']      = $doc;
			$report['header']    = $dry ? count( $doc ) : self::template( 'header', 'Cabecera migrada', $doc, 'include/general', $status );
		} else {
			$report['notes'][] = 'Cabecera de Porto: usa uno de sus diseños predefinidos (no el constructor); no se convirtió y el tema se queda en Porto.';
		}
		$widgets = array();
		foreach ( array( 'text', 'custom_html', 'media_image', 'nav_menu', 'block' ) as $base ) {
			$widgets[ $base ] = (array) get_option( 'widget_' . $base, array() );
		}
		$sidebars = (array) get_option( 'sidebars_widgets', array() );
		foreach ( $sidebars as $area => $list ) {
			foreach ( (array) $list as $wid ) {
				if ( preg_match( '/^(.+)-\d+$/', (string) $wid, $m ) && ! isset( $widgets[ $m[1] ] ) ) {
					$widgets[ $m[1] ] = (array) get_option( 'widget_' . $m[1], array() );
				}
			}
		}
		if ( class_exists( 'WooCommerce' ) ) {
			$shop = self::shop_document( $sidebars, $widgets, $porto );
			if ( $shop ) {
				$report['notes'] = array_merge( $report['notes'], $shop[1] );
				$made['shop']    = $shop[0];
				$report['shop']  = $dry ? count( $shop[0] ) : self::template( 'product-archive', 'Tienda migrada', $shop[0], 'include/product_archive', $status );
			}
			$prod              = self::product_document( $porto );
			$made['product']   = $prod[0];
			$report['product'] = $dry ? count( $prod[0] ) : self::template( 'product', 'Producto migrado', $prod[0], 'include/product', $status );
		}
		// Un pie hecho con el constructor de plantillas de Porto (Porto Builder) es el que se ve: las áreas de widgets del
		// pie no se pintan. Si no se puede pasar tal cual, el pie queda vacío y el tema se queda en Porto (ready()).
		$built               = self::builder_footer_site( $ctx );
		list( $doc, $notes ) = null !== $built ? $built : self::footer_document( $sidebars, $widgets, $porto, $ctx );
		$report['notes']     = array_merge( $report['notes'], $notes );
		$made['footer']      = $doc;
		$report['footer']    = $dry ? count( $doc ) : self::template( 'footer', 'Pie migrado', $doc, 'include/general', $status );
		if ( ! $dry ) {
			foreach ( array( 'header' => 'La cabecera convertida', 'shop' => 'La tienda convertida', 'product' => 'La ficha de producto convertida', 'footer' => 'El pie convertido' ) as $piece => $what ) {
				$report['notes'] = array_merge( $report['notes'], self::edited_note( $piece, $what, (int) ( $report[ $piece ] ?? 0 ), $made[ $piece ] ?? null, null !== $built && 'footer' === $piece ) );
			}
		}
		if ( ! $dry && post_type_exists( 'elementor_snippet' ) ) {
			$report['script'] = self::snippet( $status, (int) $user );
		}
		$report['kit'] = count( self::kit_settings( $porto ) );
		if ( ! $dry ) {
			$state = get_option( self::STATE );
			$state = is_array( $state ) && (string) ( $state['home'] ?? '' ) === (string) home_url( '/' ) ? $state : array();
			$state = array_merge( $state, array( 'clases' => self::class_prefix(), 'home' => (string) home_url( '/' ), 'time' => time(), 'stylesheet' => (string) get_stylesheet(), 'carousel' => (bool) $carousel || ! empty( $state['carousel'] ) ) );
			foreach ( self::PIECES as $piece ) {
				$state[ $piece ] = (int) ( $report[ $piece ] ?? 0 );
			}
			update_option( self::STATE, $state, false );
			if ( $live ) {
				$report['notes'] = array_merge( $report['notes'], self::live( true ) );
			}
		}
		$report['notes'] = array_values( array_unique( $report['notes'] ) );
		return $report;
	}

	/** Reglas del style.css del hijo de Porto `$slug` (el tema del que viene ESTE sitio), sin su cabecera; '' si no hay. */
	public static function child_styles( $slug ) {
		if ( '' === (string) $slug || 'porto' === (string) $slug || ! function_exists( 'wp_get_theme' ) ) {
			return '';
		}
		$theme = wp_get_theme( (string) $slug );
		if ( ! $theme->exists() || 'porto' !== $theme->get_template() ) {
			return '';
		}
		$file = rtrim( (string) $theme->get_stylesheet_directory(), '/' ) . '/style.css';
		return self::child_rules( is_readable( $file ) && filesize( $file ) <= 262144 ? (string) file_get_contents( $file ) : '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/** El style.css de un tema sin su comentario de cabecera (`Theme Name:`…) ni espacios: '' si sólo traía eso. Pura. */
	public static function child_rules( $css ) {
		$css = (string) preg_replace( '#^\s*/\*.*?Theme Name:.*?\*/#is', '', (string) $css );
		$css = trim( $css );
		return '' === trim( (string) preg_replace( '#/\*.*?\*/#s', '', $css ) ) ? '' : $css;
	}

	/**
	 * El CSS adicional del Personalizador va por tema: el del tema del que viene el sitio (`$from`, el que lo pintaba; no
	 * otro hijo de Porto instalado) se pierde al cambiar. Con el tema activo ya distinto de Porto, se copia tal cual si el
	 * activo no tiene ninguno (la verificación de Migrar compara que sea el mismo) o se añade con su marca. Avisos.
	 */
	public static function carry_custom_css( $from ) {
		if ( '' === (string) $from || ! function_exists( 'wp_get_custom_css' ) || 'porto' === get_template() || '' !== self::alien() ) {
			return array();
		}
		$css  = (string) wp_get_custom_css( (string) $from );
		$prev = (string) wp_get_custom_css();
		if ( '' === trim( $css ) || false !== strpos( $prev, trim( $css ) ) ) {
			return array();
		}
		$write = '' === trim( $prev ) ? $css : $prev . "\n/* CSS adicional del tema anterior, copiado por DIGITALÍSIMO Migración */\n" . $css;
		wp_update_custom_css_post( $write );
		return array( sprintf( 'El CSS adicional de «%s» pasó al tema activo.', $from ) );
	}

	/**
	 * ¿Puede cambiarse ya de Porto al tema propio? La conversión de este mismo sitio (su dirección, nunca la de otro) dejó
	 * la cabecera y el pie como plantillas suyas, con contenido.
	 */
	public static function ready() {
		$state = get_option( self::STATE );
		if ( ! is_array( $state ) || (string) ( $state['home'] ?? '' ) !== (string) home_url( '/' ) ) {
			return false;
		}
		foreach ( array( 'header', 'footer' ) as $piece ) {
			$id = self::piece( $state, $piece );
			if ( ! $id || strlen( trim( (string) get_post_meta( $id, '_elementor_data', true ) ) ) <= 2 ) {
				return false;
			}
		}
		return true;
	}

	/** Id de una pieza de STATE sólo si sigue existiendo y la creó esta conversión (su marca MADE), si no 0. */
	private static function piece( array $state, $piece ) {
		$id   = (int) ( $state[ $piece ] ?? 0 );
		$type = array( 'header' => 'header', 'footer' => 'footer', 'shop' => 'product-archive', 'product' => 'product', 'script' => 'script' )[ $piece ] ?? '';
		return $id > 0 && ! in_array( get_post_status( $id ), array( false, 'trash' ), true ) && $type === (string) get_post_meta( $id, self::MADE, true ) ? $id : 0;
	}

	/**
	 * Publica (`$on`) o devuelve a borrador lo que convirtió Porto en ESTE sitio, y pone o quita lo que sólo vale con el
	 * tema propio: kit, catálogo de WooCommerce, logo y tarjetas. Migrar lo llama justo después de cambiar al tema propio y
	 * al volver a Porto (Porto pinta entonces su cabecera, su pie, su tienda y su ficha, y el sitio queda como antes). Sin
	 * nada si STATE es de otra dirección o la caché da otro sitio. Devuelve avisos.
	 *
	 * @return string[]
	 */
	public static function live( $on ) {
		$state = get_option( self::STATE );
		if ( ! is_array( $state ) || (string) ( $state['home'] ?? '' ) !== (string) home_url( '/' ) || '' !== self::alien() ) {
			return array();
		}
		foreach ( self::PIECES as $piece ) {
			$id = self::piece( $state, $piece );
			if ( $id ) {
				wp_update_post( array( 'ID' => $id, 'post_status' => $on ? 'publish' : 'draft' ) );
			}
		}
		$notes = array();
		// La intención se guarda antes de escribir: si la petición muere a mitad, la vuelta siguiente sabe qué deshacer.
		$state['live'] = (bool) $on;
		update_option( self::STATE, $state, false );
		if ( $on ) {
			$porto = self::porto_settings();
			$state = self::put_kit( $state, $porto, $notes );
			$state = self::put_catalog( $state, $porto );
			$logo  = is_array( $porto['logo'] ?? null ) ? self::local_media( $porto['logo'], (string) home_url( '/' ), self::attachment_url() ) : null;
			if ( $logo && $logo['id'] && ! get_theme_mod( 'custom_logo' ) ) {
				// Anotado antes de ponerlo, con el tema donde se pone (sus ajustes son los que se limpian al volver).
				$state['logo'] = array( 'id' => (int) $logo['id'], 'theme' => (string) get_stylesheet() );
				update_option( self::STATE, $state, false );
				set_theme_mod( 'custom_logo', (int) $logo['id'] );
			}
			update_option( self::FRONT, self::front_settings( $porto ) + array( 'clases' => self::class_prefix() ), true );
			$notes = array_merge( $notes, self::carry_custom_css( (string) ( $state['stylesheet'] ?? '' ) ) );
		} else {
			$state = self::drop_kit( $state );
			$state = self::drop_catalog( $state );
			$logo = (array) ( $state['logo'] ?? array() );
			if ( ! empty( $logo['theme'] ) ) {
				// En los ajustes del tema donde se puso (el propio), nunca en los de Porto, que ya vuelve a estar activo.
				$mods = get_option( 'theme_mods_' . $logo['theme'] );
				if ( is_array( $mods ) && (int) ( $mods['custom_logo'] ?? 0 ) === (int) ( $logo['id'] ?? -1 ) ) {
					unset( $mods['custom_logo'] );
					update_option( 'theme_mods_' . $logo['theme'], $mods );
				}
			}
			unset( $state['logo'] );
			delete_option( self::FRONT );
		}
		update_option( self::STATE, $state, false );
		self::conditions_cache();
		return $notes;
	}

	/** Dirección de un adjunto de este sitio ('' si no lo es), para local_media(). */
	private static function attachment_url() {
		return static function ( $id ) {
			return 'attachment' === get_post_type( (int) $id ) ? (string) wp_get_attachment_url( (int) $id ) : '';
		};
	}

	/** Marcas del bloque de CSS que la conversión añade al kit (se quita entero al volver atrás). */
	const CSS_BEGIN = '/* DIGITALÍSIMO Migración: tema anterior (inicio; se quita al volver a él) */';
	const CSS_END   = '/* DIGITALÍSIMO Migración: tema anterior (fin) */';
	/** Las marcas de Migración 1.0.48 o anterior: un bloque que ya estaba se reconoce y se quita igual. */
	const LEGACY_CSS_BEGIN = '/* DIGITALÍSIMO Migración: Porto (inicio; se quita al volver a Porto) */';
	const LEGACY_CSS_END   = '/* DIGITALÍSIMO Migración: Porto (fin) */';

	/** Dónde está el bloque de la conversión en `$css` (con las marcas de ahora o las de antes): [inicio, fin] o null. Pura. */
	public static function kit_block( $css ) {
		foreach ( array( array( self::CSS_BEGIN, self::CSS_END ), array( self::LEGACY_CSS_BEGIN, self::LEGACY_CSS_END ) ) as $marks ) {
			$at  = strpos( (string) $css, $marks[0] );
			$end = false === $at ? false : strpos( (string) $css, $marks[1], $at );
			if ( false !== $at && false !== $end ) {
				return array( $at, $end + strlen( $marks[1] ) );
			}
		}
		return null;
	}

	/**
	 * Fusiona listas de ajustes globales (`system_colors`, `system_typography`) por `_id`: lo de Porto sustituye a su
	 * igual y lo demás del kit se conserva. Pura.
	 */
	public static function merge_by_id( array $current, array $ours ) {
		$out = array();
		$ids = array();
		foreach ( $ours as $row ) {
			$ids[ (string) ( $row['_id'] ?? '' ) ] = $row;
		}
		foreach ( $current as $row ) {
			$id    = (string) ( is_array( $row ) ? ( $row['_id'] ?? '' ) : '' );
			$out[] = isset( $ids[ $id ] ) ? $ids[ $id ] : $row;
			unset( $ids[ $id ] );
		}
		return array_merge( $out, array_values( $ids ) );
	}

	/**
	 * Kit con lo de Porto. Por clave: anota lo de antes (la primera vez) y lo escrito; una clave que una persona cambió
	 * después de una escritura anterior no se pisa. El CSS va en un bloque con sus marcas. Sin copias en metas del kit.
	 */
	private static function put_kit( array $state, array $porto, array &$notes ) {
		global $wpdb;
		$kit_id = (int) get_option( 'elementor_active_kit' );
		if ( ! $kit_id || ! $porto ) {
			return $state;
		}
		$cur  = get_post_meta( $kit_id, '_elementor_page_settings', true );
		$cur  = is_array( $cur ) ? $cur : array();
		$kit  = self::kit_settings( $porto );
		$prev = (array) ( $state['kit'] ?? array() );
		$rec  = array( 'id' => $kit_id, 'before' => (array) ( $prev['before'] ?? array() ), 'written' => (array) ( $prev['written'] ?? array() ) );
		foreach ( array( 'system_colors', 'system_typography' ) as $list ) {
			if ( isset( $kit[ $list ] ) ) {
				$kit[ $list ] = self::merge_by_id( is_array( $cur[ $list ] ?? null ) ? $cur[ $list ] : array(), $kit[ $list ] );
			}
		}
		$put = array();
		foreach ( $kit as $key => $value ) {
			if ( array_key_exists( $key, $rec['written'] ) && ( $cur[ $key ] ?? null ) !== $rec['written'][ $key ] ) {
				continue; // Una persona lo cambió después de la escritura anterior.
			}
			if ( ! array_key_exists( $key, $rec['before'] ) ) {
				$rec['before'][ $key ] = array_key_exists( $key, $cur ) ? array( 'v' => $cur[ $key ] ) : null;
			}
			$put[ $key ] = $value;
		}
		// Lo de antes queda guardado ANTES de escribir el kit: si la petición muere a mitad, la vuelta siguiente no toma
		// los valores de Porto como «lo de antes».
		$state['kit'] = $rec;
		update_option( self::STATE, $state, false );
		foreach ( $put as $key => $value ) {
			$cur[ $key ]            = $value;
			$rec['written'][ $key ] = $value;
		}
		$css = (string) ( $cur['custom_css'] ?? '' );
		if ( null === self::kit_block( $css ) ) {
			$block = self::PORTO_CSS;
			if ( ! empty( $state['carousel'] ) || $wpdb->get_var( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND ( meta_value LIKE '%digi-tema-carousel%' OR meta_value LIKE '%digi-porto-carousel%' ) LIMIT 1" ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$block .= "\n" . self::CAROUSEL_CSS;
			}
			$up    = function_exists( 'wp_upload_dir' ) ? wp_upload_dir( null, false ) : array();
			$fonts = ! empty( $up['basedir'] ) ? rtrim( (string) $up['basedir'], '/' ) . '/redux/custom-fonts/fonts.css' : '';
			if ( '' !== $fonts && is_readable( $fonts ) && filesize( $fonts ) <= 262144 ) {
				// Las fuentes propias de Porto (Redux) sólo se cargan con Porto: pasan al kit con direcciones de este sitio.
				$base  = rtrim( (string) $up['basedir'], '/' ) . '/';
				$faces = self::redux_fonts_css( (string) file_get_contents( $fonts ), (string) $up['baseurl'], static function ( $rel ) use ( $base ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					return is_file( $base . $rel );
				} );
				if ( '' !== $faces ) {
					$block  .= "\n/* Fuentes propias del tema anterior, con los archivos de este sitio */\n" . $faces;
					$notes[] = 'Las fuentes propias de Porto pasaron al CSS del kit, con los archivos de este sitio.';
				}
			}
			$child = self::child_styles( (string) ( $state['stylesheet'] ?? '' ) );
			if ( '' !== $child ) {
				// El style.css del hijo de Porto del que viene este sitio: con el tema propio no se carga.
				$block  .= "\n/* style.css del tema hijo anterior */\n" . $child;
				$notes[] = sprintf( 'Las reglas del style.css de «%s» pasaron al CSS del kit.', $state['stylesheet'] );
			}
			$cur['custom_css'] = trim( $css . "\n" . self::CSS_BEGIN . "\n" . self::cls( $block ) . "\n" . self::CSS_END );
		}
		update_post_meta( $kit_id, '_elementor_page_settings', wp_slash( $cur ) );
		delete_post_meta( $kit_id, '_elementor_css' );
		$state['kit'] = $rec;
		update_option( self::STATE, $state, false );
		return $state;
	}

	/** Quita del kit lo que puso put_kit(): cada clave que sigue como se escribió vuelve a la de antes; el bloque de CSS se quita. */
	private static function drop_kit( array $state ) {
		$rec    = (array) ( $state['kit'] ?? array() );
		$kit_id = (int) ( $rec['id'] ?? 0 );
		if ( ! $kit_id ) {
			return $state;
		}
		$cur = get_post_meta( $kit_id, '_elementor_page_settings', true );
		$cur = is_array( $cur ) ? $cur : array();
		foreach ( (array) ( $rec['written'] ?? array() ) as $key => $value ) {
			if ( ( $cur[ $key ] ?? null ) !== $value ) {
				continue; // Cambiado después por una persona: se queda.
			}
			$before = $rec['before'][ $key ] ?? null;
			if ( is_array( $before ) && array_key_exists( 'v', $before ) ) {
				$cur[ $key ] = $before['v'];
			} else {
				unset( $cur[ $key ] );
			}
		}
		$css = (string) ( $cur['custom_css'] ?? '' );
		$block = self::kit_block( $css );
		if ( null !== $block ) {
			$cur['custom_css'] = trim( substr( $css, 0, $block[0] ) . substr( $css, $block[1] ) );
		}
		update_post_meta( $kit_id, '_elementor_page_settings', wp_slash( $cur ) );
		delete_post_meta( $kit_id, '_elementor_css' );
		unset( $state['kit'] );
		return $state;
	}

	/** Catálogo de WooCommerce de la tienda de Porto, con lo de antes guardado en STATE antes de escribir. */
	private static function put_catalog( array $state, array $porto ) {
		if ( ! class_exists( 'WooCommerce' ) || ! self::piece( $state, 'shop' ) ) {
			return $state;
		}
		$want = self::catalog_settings( $porto );
		$rec  = (array) ( $state['catalog'] ?? array() );
		foreach ( $want as $opt => $value ) {
			if ( ! array_key_exists( $opt, (array) ( $rec['before'] ?? array() ) ) ) {
				$had                    = get_option( $opt, null );
				$rec['before'][ $opt ] = null === $had ? null : array( 'v' => $had );
			}
		}
		$rec['written']   = $want;
		$state['catalog'] = $rec;
		update_option( self::STATE, $state, false );
		foreach ( $want as $opt => $value ) {
			update_option( $opt, $value );
		}
		return $state;
	}

	/** Devuelve el catálogo de WooCommerce a lo de antes, salvo lo que una persona cambió después. */
	private static function drop_catalog( array $state ) {
		$rec = (array) ( $state['catalog'] ?? array() );
		foreach ( (array) ( $rec['written'] ?? array() ) as $opt => $value ) {
			if ( (string) get_option( $opt, '' ) !== (string) $value ) {
				continue;
			}
			$before = $rec['before'][ $opt ] ?? null;
			is_array( $before ) && array_key_exists( 'v', $before ) ? update_option( $opt, $before['v'] ) : delete_option( $opt );
		}
		unset( $state['catalog'] );
		return $state;
	}

	/** Crea (una sola vez) una plantilla del Theme Builder con su condición (por defecto «todo el sitio»). Devuelve su id. */
	private static function template( $type, $title, array $data, $condition = 'include/general', $status = 'publish' ) {
		$json  = self::cls( (string) wp_json_encode( $data ) );
		$found = get_posts( array( 'post_type' => 'elementor_library', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => self::MADE, 'meta_value' => $type ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( $found ) {
			// Se rehace sólo si nadie la editó después (su contenido sigue siendo el que escribió esta conversión).
			$id = (int) $found[0];
			if ( md5( (string) get_post_meta( $id, '_elementor_data', true ) ) === (string) get_post_meta( $id, self::MADE . '_hash', true ) ) {
				update_post_meta( $id, '_elementor_data', wp_slash( $json ) );
				update_post_meta( $id, self::MADE . '_hash', md5( $json ) );
				delete_post_meta( $id, '_elementor_css' );
			}
			if ( 'publish' === $status && 'publish' !== get_post_status( $id ) ) {
				wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
			}
			self::conditions_cache();
			return $id;
		}
		// La marca va en la misma inserción: una petición que muere justo después no deja una plantilla sin dueño.
		$id = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => $status, 'post_title' => $title, 'meta_input' => array( self::MADE => $type ) ), true );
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
		self::conditions_cache();
		return (int) $id;
	}

	/**
	 * Caché de condiciones del Theme Builder: va por ubicación (header, footer, archive, single), no por tipo de plantilla,
	 * y sólo con las publicadas. Se regenera con la API de Elements salvo dentro de switch_to_blog() (sus documentos van
	 * por id sin distinguir sitio); entonces, y sin esa API, se rehace a mano la parte de las plantillas de esta
	 * conversión con el mismo mapa de tipo → ubicación. Un fallo aquí no corta la tarea.
	 */
	private static function conditions_cache() {
		try {
			$module   = '\\ElementorPro\\Modules\\ThemeBuilder\\Module';
			$switched = function_exists( 'ms_is_switched' ) && ms_is_switched();
			if ( ! $switched && class_exists( $module ) && method_exists( $module, 'instance' ) ) {
				$manager = $module::instance()->get_conditions_manager();
				if ( method_exists( $manager, 'get_cache' ) && method_exists( $manager->get_cache(), 'regenerate' ) ) {
					$manager->get_cache()->regenerate();
					return;
				}
			}
			$conds = get_option( 'elementor_pro_theme_builder_conditions' );
			$conds = is_array( $conds ) ? $conds : array();
			$ids   = get_posts( array( 'post_type' => 'elementor_library', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => self::MADE ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			foreach ( array_map( 'intval', (array) $ids ) as $id ) {
				$type     = (string) get_post_meta( $id, self::MADE, true );
				$location = array( 'product-archive' => 'archive', 'archive' => 'archive', 'product' => 'single', 'single-post' => 'single', 'single-page' => 'single', 'single' => 'single' )[ $type ] ?? $type;
				foreach ( array_keys( $conds ) as $loc ) {
					unset( $conds[ $loc ][ $id ] );
				}
				if ( 'publish' === get_post_status( $id ) ) {
					$conds[ $location ][ $id ] = (array) get_post_meta( $id, '_elementor_conditions', true );
				}
			}
			update_option( 'elementor_pro_theme_builder_conditions', array_filter( $conds ) );
		} catch ( \Throwable $e ) {
			if ( function_exists( 'error_log' ) ) {
				error_log( 'DIGITALÍSIMO Migración (Porto): no se pudo rehacer la caché de condiciones: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}

	/**
	 * Fragmento de Código propio de Elements con PORTO_JS (al final del body, todo el sitio); se crea o se actualiza. Se
	 * guarda como quien pulsó Migrar si la petición no tiene usuario (WP-Cron): sin `unfiltered_html`, Elements quita el
	 * `<script>`.
	 */
	private static function snippet( $status = 'publish', $user = 0 ) {
		$found = get_posts( array( 'post_type' => 'elementor_snippet', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => self::MADE, 'meta_value' => 'script' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$was   = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$swap  = $user > 0 && ! current_user_can( 'unfiltered_html' ) && user_can( $user, 'unfiltered_html' );
		if ( $swap ) {
			wp_set_current_user( $user );
		}
		try {
			$id = $found ? (int) $found[0] : wp_insert_post( array( 'post_type' => 'elementor_snippet', 'post_status' => $status, 'post_title' => 'Carruseles y buscador migrados', 'meta_input' => array( self::MADE => 'script' ) ), true );
			if ( is_wp_error( $id ) || ! $id ) {
				return 0;
			}
			if ( $found && 'publish' === $status && 'publish' !== get_post_status( $id ) ) {
				wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
			}
			update_post_meta( $id, '_elementor_location', 'elementor_body_end' );
			update_post_meta( $id, '_elementor_priority', 10 );
			update_post_meta( $id, '_elementor_code', wp_slash( self::cls( self::PORTO_JS ) ) );
			update_post_meta( $id, self::MADE, 'script' );
		} finally {
			if ( $swap ) {
				wp_set_current_user( $was );
			}
		}
		return (int) $id;
	}

	/**
	 * Documentos convertidos cuya copia de Porto es el original (`FIRST`: cuando se convirtieron no había copia de la
	 * migración de contenido): ésos los devuelve Porto. Los demás los devuelve la migración de contenido con su copia, que
	 * es más antigua. Sin relojes: dos etapas en el mismo segundo no confunden el orden.
	 *
	 * @return int[]
	 */
	public static function revert_plan() {
		global $wpdb;
		$out = array();
		$kit = (int) get_option( 'elementor_active_kit' );
		foreach ( array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::BACKUP ) ) ) as $post_id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $kit === $post_id ) {
				continue; // Copia del kit de una versión anterior: no es un documento.
			}
			$first = (string) get_post_meta( $post_id, self::FIRST, true );
			// Sin la marca (convertido por una versión anterior): la copia de Porto es la original si no hay otra.
			if ( '1' === $first || ( '' === $first && '' === (string) get_post_meta( $post_id, self::EP_BACKUP, true ) ) ) {
				$out[] = $post_id;
			}
		}
		return $out;
	}

	/**
	 * Devuelve a su copia los documentos de `$ids` (revert_plan()), salvo los que alguien editó después de convertirlos
	 * (salvo `$force`). La copia de Porto de los demás sólo se borra si la migración de contenido ya devolvió el suyo (su
	 * copia ya no está); si lo omitió por editado, la de Porto se queda.
	 *
	 * @return array{documents:int,skipped:int[]}
	 */
	public static function revert_documents( array $ids, $force = false ) {
		global $wpdb;
		$out = array( 'documents' => 0, 'skipped' => array() );
		$all = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::BACKUP ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$kit = (int) get_option( 'elementor_active_kit' );
		foreach ( $all as $post_id ) {
			if ( $kit === $post_id ) {
				continue;
			}
			if ( in_array( $post_id, $ids, true ) ) {
				$cur  = (string) get_post_meta( $post_id, '_elementor_data', true );
				$mark = (string) get_post_meta( $post_id, self::MARK, true );
				// Lo que escribió la conversión (la migración de contenido ya devolvió lo que la etapa de PRO cambió después):
				// si cambió por otra mano, se omite.
				if ( ! $force && '' !== $mark && md5( $cur ) !== $mark ) {
					$out['skipped'][] = $post_id;
					continue;
				}
				update_post_meta( $post_id, '_elementor_data', wp_slash( (string) get_post_meta( $post_id, self::BACKUP, true ) ) );
				delete_post_meta( $post_id, '_elementor_css' );
				delete_post_meta( $post_id, '_elementor_element_cache' );
				++$out['documents'];
			} elseif ( '' !== (string) get_post_meta( $post_id, self::EP_BACKUP, true ) || '0' !== (string) get_post_meta( $post_id, self::FIRST, true ) ) {
				// La migración de contenido no lo devolvió (editado), o esta copia no se sabe posterior a la suya: se queda.
				continue;
			}
			foreach ( array( self::BACKUP, self::BACKUP_TIME, self::MARK, self::FIRST ) as $key ) {
				delete_post_meta( $post_id, $key );
			}
		}
		return $out;
	}

	/**
	 * ¿Se negaría --revert? Con lo de Porto convertido y un tema activo que ya no es Porto, devolver los widgets `porto_*`
	 * y pasar a borrador la cabecera y el pie dejaría el sitio sin ellos. '' si se puede.
	 */
	public static function revert_refusal() {
		$state = get_option( self::STATE );
		if ( is_array( $state ) && 'porto' !== get_template() ) {
			return 'El tema activo ya no es Porto: devolver los widgets de Porto y retirar la cabecera y el pie convertidos dejaría el sitio sin ellos. Vuelve antes a Porto (o al tema hijo de Porto) o usa --force.';
		}
		return '';
	}

	/** Deshace las piezas del sitio: lo de live() (kit, catálogo, logo y tarjetas), plantillas y fragmento en borrador y el estado. */
	public static function revert_site() {
		if ( '' !== self::alien() ) {
			return false;
		}
		$state = get_option( self::STATE );
		if ( is_array( $state ) && (string) ( $state['home'] ?? '' ) !== (string) home_url( '/' ) ) {
			return false; // Estado de otra dirección (un clon): no se toca ni se borra lo que dice qué había antes.
		}
		if ( is_array( $state ) ) {
			self::live( false );
		}
		foreach ( get_posts( array( 'post_type' => array( 'elementor_library', 'elementor_snippet' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => self::MADE ) ) as $id ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		}
		self::conditions_cache();
		delete_option( self::FRONT );
		delete_option( self::STATE );
		return true;
	}

	/** `wp digitalisimo-migration --porto --revert`: documentos (sólo los que esta conversión tocó primero) y sitio. */
	public static function revert( $force = false ) {
		if ( '' !== self::alien() || ( ! $force && '' !== self::revert_refusal() ) ) {
			return 0;
		}
		$n = self::revert_documents( self::revert_plan(), $force )['documents'];
		self::revert_site();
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
