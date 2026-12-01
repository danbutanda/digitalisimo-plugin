# DIGITALÍSIMO Tienda · avisos de los orígenes

Aviso de copyright y licencia de cada plugin del que un módulo toma código o ideas (GPL v3, §4). Una fila se marca
«código incluido» cuando entra código suyo; entonces sus `@copyright`, `@author` y avisos de cabecera se conservan en
cada archivo y el cambio se anota en `DIGITALISIMO_CHANGES.md`. El diseño completo está en `docs/TIENDA.md` del
repositorio.

| Módulo | Origen | Aviso y licencia del origen | Estado en esta versión |
| --- | --- | --- | --- |
| Reglas de pago y envío (`rules`) | Conditional Shipping and Payments 3.3.2 | SomewhereWarm / WooCommerce, GPL v3 | Sin código suyo: el motor de condiciones y las reglas son propios. El importador sólo lee el formato de sus datos guardados. |
| Suscripciones (`subscriptions`) | WooCommerce Subscriptions 9.4.2 | © 2025 WooCommerce, GPL v3 | **Código incluido** (derivado): en `modules/subscriptions/`, con su propio `COPYING`, `license.txt` y `DIGITALISIMO_CHANGES.md`, el aviso de copyright en `module.php` y los `@author`/`@copyright` del original en cada archivo. |
| Complementos de producto (`addons`) | Product Add-Ons 8.5.2 | © 2025 WooCommerce, GPL v3 | Todavía no incluido. |
| Códigos QR por pedido (`codes`) | Order Barcodes 2.1.3 | WooCommerce, GPL v3; tc-lib-barcode LGPL-3.0-or-later, © 2001-2023 Nicola Asuni | Todavía no incluido. |
| Ofertas (`offers`) y Embudos (`funnels`) | WPFunnels 3.13.9, WPFunnels Pro 2.10.4, Global Funnel 1.3.0 y LMS Funnel 1.3.0 | © CODEREX (WPFunnels Team), GPL-2.0-or-later (distribuible bajo GPL v3); parte de Pro también MIT | Todavía no incluido. |
| Pago en una página (`onepage`) | One Page Checkout 2.9.8 | Automattic, GPL v3 o posterior | Todavía no incluido. |
| Campañas de cupones (`campaigns`) | Coupon Campaigns 1.2.43 | WooCommerce, GPL v3 | Todavía no incluido. |
| Anticipos y preventas (`deferred`) | Deposits 2.4.8 y Pre-Orders 2.3.8 | © 2023 WooCommerce, GPL v3 | Todavía no incluido. |
| Tarjetas de regalo (`giftcards`) | Gift Cards 2.11.1 | WooCommerce, GPL v3 | Todavía no incluido. |
