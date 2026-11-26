<?php
/**
 * Suggests Cite This Article where it fits: on Getting Started once a bibliography is
 * published, and on Settings beside the bibliography options. Shown only while Cite This
 * Article isn't active, only to people who can install or activate it, and never again
 * once dismissed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CiteKit_Companion {

	const SLUG   = 'author-box-citation';
	const FILE   = 'author-box-citation.php';
	const META   = 'citekit_hide_cta_card';
	const ACTION = 'citekit_dismiss_cta_card';

	private static $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_' . self::ACTION, [ $this, 'ajax_dismiss' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
	}

	/** The installed plugin file of Cite This Article, or '' when it isn't installed. */
	private static function installed_file(): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( basename( $file ) === self::FILE ) {
				return $file;
			}
		}
		return '';
	}

	public static function should_show(): bool {
		if ( defined( 'CITEKIT_ABC_VERSION' ) || get_user_meta( get_current_user_id(), self::META, true ) ) {
			return false;
		}
		return self::installed_file() !== '' ? current_user_can( 'activate_plugins' ) : current_user_can( 'install_plugins' );
	}

	public function enqueue( string $hook ): void {
		if ( ! ( CiteKit_Manager::is_getting_started_screen( $hook ) || str_contains( $hook, 'citekit-settings' ) ) || ! self::should_show() ) {
			return;
		}
		add_thickbox();
		wp_register_script( 'citekit-companion', '', [], CiteKit_Manager::VERSION, true );
		wp_enqueue_script( 'citekit-companion' );
		wp_add_inline_script( 'citekit-companion', '( function () {
			document.addEventListener( "click", function ( e ) {
				var b = e.target.closest( ".ck-companion-x" ); if ( ! b ) return;
				var card = b.closest( ".ck-companion" ); if ( card ) card.remove();
				var f = new FormData(); f.append( "action", ' . wp_json_encode( self::ACTION ) . ' ); f.append( "nonce", ' . wp_json_encode( wp_create_nonce( self::ACTION ) ) . ' );
				fetch( ' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ', { method: "POST", credentials: "same-origin", body: f } );
			} );
		} )();' );
	}

	public function ajax_dismiss(): void {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( null, 403 );
		}
		update_user_meta( get_current_user_id(), self::META, 1 );
		wp_send_json_success();
	}

	/**
	 * @param string $where 'getting-started' after the setup steps, or 'settings' beside the bibliography options.
	 */
	public static function render( string $where ): void {
		if ( ! self::should_show() ) {
			return;
		}
		$file = self::installed_file();
		if ( $file !== '' ) {
			$url   = wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file );
			$label = __( 'Activate Cite This Article', 'citation-reference-manager' );
		} else {
			$url   = wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=' . self::SLUG ), 'install-plugin_' . self::SLUG );
			$label = __( 'Install Cite This Article', 'citation-reference-manager' );
		}
		$details = self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . self::SLUG . '&TB_iframe=true&width=772&height=700' );

		if ( 'getting-started' === $where ) {
			$title = __( 'Your sources are cited. Now let readers cite you.', 'citation-reference-manager' );
			$text  = __( 'Cite This Article adds an author box with a copy-ready citation of the article in APA, MLA, Chicago and more, plus BibTeX, RIS and CSL-JSON for reference managers.', 'citation-reference-manager' );
		} else {
			$title = __( 'Let readers cite your articles', 'citation-reference-manager' );
			$text  = __( 'Cite This Article adds an author box with a copy-ready citation of each article, in the same styles as your bibliographies, and citation metadata Zotero and Mendeley can read.', 'citation-reference-manager' );
		}
		?>
		<div <?php if ( 'settings' === $where ) : ?>id="ck-settings-companion" <?php endif; ?>class="ck-companion ck-companion--<?php echo esc_attr( $where ); ?>">
			<div class="ck-companion-ico" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 6.5c0-1.4 1-2.5 2.6-2.5M5 6.5V10h3.5V6.5zM11.5 6.5c0-1.4 1-2.5 2.6-2.5M11.5 6.5V10H15V6.5z"/><path d="M4 14h12M4 16.5h8"/></svg></div>
			<div>
				<h3 class="ck-companion-h"><?php echo esc_html( $title ); ?></h3>
				<p class="ck-companion-p"><?php echo esc_html( $text ); ?></p>
				<div class="ck-companion-acts">
					<a class="ck-companion-btn" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
					<a class="ck-companion-link thickbox open-plugin-details-modal" href="<?php echo esc_url( $details ); ?>"><?php esc_html_e( 'See what it does', 'citation-reference-manager' ); ?></a>
				</div>
			</div>
			<button type="button" class="ck-companion-x" aria-label="<?php esc_attr_e( 'Dismiss', 'citation-reference-manager' ); ?>"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8"/></svg></button>
		</div>
		<?php
	}
}
