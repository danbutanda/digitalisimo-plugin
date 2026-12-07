<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
?>

<script type="text/template" id="tmpl-elementor-panel-global-widget">
	<div id="elementor-global-widget-locked-header" class="elementor-nerd-box elementor-panel-nerd-box">
		<img class="elementor-nerd-box-icon" src="<?php echo ELEMENTOR_ASSETS_URL . 'images/information.svg'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" alt="" loading="lazy" />
		<div class="elementor-nerd-box-title elementor-panel-nerd-box-title"><?php echo esc_html__( 'Este widget global está bloqueado', 'pro-elements' ); ?></div>
		<div class="elementor-nerd-box-message elementor-panel-nerd-box-message"><?php echo esc_html__( 'Edítalo para cambiarlo a la vez en todos los lugares donde lo usas, o desvincúlalo para que vuelva a ser un widget normal.', 'pro-elements' ); ?></div>
	</div>
	<div id="elementor-global-widget-locked-tools">
		<div id="elementor-global-widget-locked-edit" class="elementor-global-widget-locked-tool">
			<div class="elementor-global-widget-locked-tool-description"><?php echo esc_html__( 'Editar el widget global', 'pro-elements' ); ?></div>
			<button class="elementor-button"><?php echo esc_html__( 'Editar', 'pro-elements' ); ?></button>
		</div>
		<div id="elementor-global-widget-locked-unlink" class="elementor-global-widget-locked-tool">
			<div class="elementor-global-widget-locked-tool-description"><?php echo esc_html__( 'Desvincular del global', 'pro-elements' ); ?></div>
			<button class="elementor-button elementor-button-danger"><?php echo esc_html__( 'Desvincular', 'pro-elements' ); ?></button>
		</div>
	</div>
	<div id="elementor-global-widget-loading" class="elementor-hidden">
		<i class="eicon-loading eicon-animation-spin" aria-hidden="true"></i>
		<span class="elementor-screen-only"><?php echo esc_html__( 'Cargando', 'pro-elements' ); ?></span>
	</div>
</script>

<script type="text/template" id="tmpl-elementor-panel-global-widget-no-templates">
	<img src="<?php echo ELEMENTOR_ASSETS_URL . 'images/information.svg'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" alt="" loading="lazy" />
	<div class="elementor-nerd-box-title elementor-panel-nerd-box-title"><?php echo esc_html__( 'Guarda tu primer widget global', 'pro-elements' ); ?></div>
	<div class="elementor-nerd-box-message elementor-panel-nerd-box-message"><?php echo esc_html__( 'Guarda un widget como global y agrégalo en varios lugares: todos se editan desde un solo sitio.', 'pro-elements' ); ?></div>
</script>

<script type="text/template" id="tmpl-digitalisimo-global-widget-missing">
	<div id="elementor-global-widget-locked-header" class="elementor-nerd-box elementor-panel-nerd-box">
		<img class="elementor-nerd-box-icon" src="<?php echo ELEMENTOR_ASSETS_URL . 'images/information.svg'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" alt="" loading="lazy" />
		<div class="elementor-nerd-box-title elementor-panel-nerd-box-title digi-global-missing-title"><?php echo esc_html__( 'La plantilla de este widget global ya no existe', 'pro-elements' ); ?></div>
		<div class="elementor-nerd-box-message elementor-panel-nerd-box-message digi-global-missing-message"></div>
	</div>
	<div id="elementor-global-widget-locked-tools">
		<div id="digi-global-widget-publish" class="elementor-global-widget-locked-tool">
			<div class="elementor-global-widget-locked-tool-description"><?php echo esc_html__( 'Publicar plantilla', 'pro-elements' ); ?></div>
			<button class="elementor-button"><?php echo esc_html__( 'Publicar', 'pro-elements' ); ?></button>
		</div>
		<div id="digi-global-widget-restore" class="elementor-global-widget-locked-tool">
			<div class="elementor-global-widget-locked-tool-description"><?php echo esc_html__( 'Restaurar la plantilla', 'pro-elements' ); ?></div>
			<a class="elementor-button" href="#" target="_blank" rel="noopener"><?php echo esc_html__( 'Restaurar', 'pro-elements' ); ?></a>
		</div>
		<div id="digi-global-widget-convert" class="elementor-global-widget-locked-tool">
			<div class="elementor-global-widget-locked-tool-description"><?php echo esc_html__( 'Convertir en widget normal', 'pro-elements' ); ?></div>
			<button class="elementor-button"><?php echo esc_html__( 'Convertir', 'pro-elements' ); ?></button>
		</div>
		<div id="digi-global-widget-remove" class="elementor-global-widget-locked-tool">
			<div class="elementor-global-widget-locked-tool-description"><?php echo esc_html__( 'Quitarlo de la página', 'pro-elements' ); ?></div>
			<button class="elementor-button elementor-button-danger"><?php echo esc_html__( 'Quitar', 'pro-elements' ); ?></button>
		</div>
	</div>
</script>

<script type="text/template" id="tmpl-digitalisimo-global-widget-hidden">
	<div class="digi-global-hidden">
		<div class="elementor-nerd-box elementor-panel-nerd-box">
			<div class="elementor-nerd-box-title elementor-panel-nerd-box-title"><?php echo esc_html__( 'No se muestra en el sitio', 'pro-elements' ); ?></div>
			<div class="elementor-nerd-box-message elementor-panel-nerd-box-message digi-global-hidden-message"></div>
		</div>
		<div id="digi-global-widget-publish" class="elementor-global-widget-locked-tool">
			<div class="elementor-global-widget-locked-tool-description"><?php echo esc_html__( 'Publicar plantilla', 'pro-elements' ); ?></div>
			<button class="elementor-button"><?php echo esc_html__( 'Publicar', 'pro-elements' ); ?></button>
		</div>
	</div>
</script>
