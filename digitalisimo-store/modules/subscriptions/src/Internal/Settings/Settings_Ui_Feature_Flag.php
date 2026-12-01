<?php

namespace Digitalisimo\Subscriptions\Internal\Settings;

use Automattic\WooCommerce\Admin\Features\Features;

/**
 * Modificado por DIGITALÍSIMO, 2026-11-30 (cambios en DIGITALISIMO_CHANGES.md).
 * Default {@see Feature_Flag}: reports the experimental React (settings-ui) renderer as active.
 *
 * The redesigned Subscriptions settings screen ships to every store on the classic PHP renderer and
 * is not gated by this flag. This flag gates only the experimental React renderer built on
 * WooCommerce's settings-ui SDK, which is parked in-tree until that SDK stabilizes. It is a
 * code-only opt-in, off by default: activating it requires both Core's `settings-ui` feature and
 * `define( 'WCS_EXPERIMENTAL_MODERN_SETTINGS_UI', 'ENABLE_WHILE_UNSTABLE' )`. The opt-in is a
 * sentinel string, not a boolean, so enabling it is a deliberate acknowledgement that the renderer
 * is experimental and may change or break without notice.
 *
 * @internal
 */
class Settings_Ui_Feature_Flag implements Feature_Flag {
	/**
	 * Whether the experimental React settings renderer is active for the current request.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		// DIGITALÍSIMO: el renderizador experimental depende de un JavaScript compilado sin fuente (build/settings-ui.js),
		// que no se distribuye; los ajustes siempre usan el renderizador clásico.
		return false;

		// The experimental renderer is a code-only opt-in. The value is a sentinel string rather than a
		// boolean so that enabling it is a deliberate, eyes-open act: a stray `true`/`1` or even `'off'`
		// cannot switch it on - the value must name the acknowledgement exactly.
		if ( 'ENABLE_WHILE_UNSTABLE' !== ( defined( 'WCS_EXPERIMENTAL_MODERN_SETTINGS_UI' ) ? constant( 'WCS_EXPERIMENTAL_MODERN_SETTINGS_UI' ) : null ) ) {
			return false;
		}

		return class_exists( Features::class ) && Features::is_enabled( 'settings-ui' );
	}
}
