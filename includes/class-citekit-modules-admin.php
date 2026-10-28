<?php
/**
 * CiteKit → Modules: switch parts of CiteKit on and off, or pick a preset.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CiteKit_Modules_Admin {

	const SLUG = 'citekit-modules';

	private static $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', [ $this, 'menu' ], 25 );
		add_action( 'admin_post_' . CiteKit_Modules::SAVE_ACTION, [ $this, 'handle_save' ] );
		add_action( 'wp_ajax_citekit_module_impact', [ $this, 'ajax_impact' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
	}

	public function menu(): void {
		add_submenu_page(
			'citekit-library',
			__( 'CiteKit Modules', 'citation-reference-manager' ),
			__( 'Modules', 'citation-reference-manager' ),
			'manage_options',
			self::SLUG,
			[ $this, 'render' ]
		);
	}

	public function enqueue( string $hook ): void {
		if ( ! str_contains( $hook, self::SLUG ) ) {
			return;
		}
		$dir = plugin_dir_path( __DIR__ );
		$url = plugin_dir_url( __DIR__ );
		wp_enqueue_script( 'citekit-modules', $url . 'assets/js/modules.js', [], filemtime( $dir . 'assets/js/modules.js' ), true );
		$requires = [];
		foreach ( CiteKit_Modules::definitions() as $id => $def ) {
			$requires[ $id ] = $def['requires'];
		}
		wp_localize_script( 'citekit-modules', 'citekitModulesData', [
			'ajax'     => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( CiteKit_Modules::NONCE ),
			'requires' => $requires,
			'names'    => wp_list_pluck( CiteKit_Modules::definitions(), 'name' ),
		] );
	}

	/** Saves the switches, or applies a preset, then goes back to the page the form was on. */
	public function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change CiteKit modules.', 'citation-reference-manager' ), 403 );
		}
		check_admin_referer( CiteKit_Modules::NONCE );

		$preset = sanitize_key( wp_unslash( $_POST['preset'] ?? '' ) );
		if ( $preset ) {
			CiteKit_Modules::apply_preset( $preset );
		} else {
			$posted = array_map( 'sanitize_key', (array) wp_unslash( $_POST['modules'] ?? [] ) );
			$chosen = [];
			foreach ( array_keys( CiteKit_Modules::definitions() ) as $id ) {
				$chosen[ $id ] = in_array( $id, $posted, true );
			}
			CiteKit_Modules::save( $chosen );
		}

		$back = sanitize_key( wp_unslash( $_POST['back'] ?? '' ) );
		$page = in_array( $back, [ 'citekit-getting-started', 'citekit-library' ], true ) ? $back : self::SLUG;
		// The menu itself changes with the modules, so Getting Started is reached by its own address.
		if ( 'citekit-library' === $page && ! CiteKit_Modules::on( 'references' ) ) {
			$page = 'citekit-getting-started';
		}
		wp_safe_redirect( add_query_arg( [ 'page' => $page, 'ck-modules' => 'saved' ], admin_url( 'admin.php' ) ) );
		exit;
	}

	/** How many published posts use a module, asked for when someone switches it off. */
	public function ajax_impact(): void {
		check_ajax_referer( CiteKit_Modules::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$id = sanitize_key( wp_unslash( $_POST['module'] ?? '' ) );
		if ( ! isset( CiteKit_Modules::definitions()[ $id ] ) ) {
			wp_send_json_error( null, 400 );
		}
		wp_send_json_success( [ 'posts' => CiteKit_Modules::published_using( $id ) ] );
	}

	private static function icon( string $id ): string {
		$p = [
			'footnotes'  => '<path d="M4 5h8M4 9h12M4 13h6"/><path d="M15 3.5v4M13.5 5h3"/>',
			'tooltips'   => '<path d="M3.5 4.5h13v8h-6l-3.5 3v-3h-3.5z"/>',
			'references' => '<path d="M4 3.5h9.5l2.5 2.5v10.5H4z"/><path d="M7 8h6M7 11h6M7 14h4"/>',
			'glossary'   => '<path d="M4 3.5h10a2 2 0 0 1 2 2v11H6a2 2 0 0 1-2-2z"/><path d="M4 14.5a2 2 0 0 1 2-2h10"/>',
			'extension'  => '<path d="M7.5 3.5h5v3a1.5 1.5 0 0 0 3 0h1v10h-13v-10h1a1.5 1.5 0 0 0 3 0z"/>',
			'schema'     => '<path d="M7 4.5c-2 0-2 1.2-2 2.7S4 9.5 3 10c1 .5 2 .8 2 2.3S5 15.5 7 15.5M13 4.5c2 0 2 1.2 2 2.7s1 2.3 2 2.8c-1 .5-2 .8-2 2.3s0 3.2-2 3.2"/>',
			'cpt'        => '<rect x="3" y="3.5" width="14" height="13" rx="1.5"/><path d="M3 7.5h14M7.5 7.5v9"/>',
			'styles'     => '<path d="M5 15.5l9-9 1.5 1.5-9 9H5z"/><path d="M12.5 5l2.5 2.5"/>',
		];
		return '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $p[ $id ] ?? '' ) . '</svg>';
	}

	/** The two presets as buttons, used on this page and on Getting Started. */
	public static function render_presets( string $back, bool $show_current ): void {
		$current = $show_current ? CiteKit_Modules::current_preset() : '';
		$cards   = [
			'footnotes' => [
				__( 'Footnotes only', 'citation-reference-manager' ),
				__( 'Numbered footnotes with a list at the end of the post. Nothing to set up: no library, citation styles or bibliographies.', 'citation-reference-manager' ),
			],
			'complete'  => [
				__( 'Complete toolkit', 'citation-reference-manager' ),
				CiteKit_Modules::licensed()
					? __( 'Everything CiteKit does: footnotes, tooltips, the Reference Library, citations, bibliographies, citation styles, the glossary and every Pro module.', 'citation-reference-manager' )
					: __( 'Everything CiteKit does: footnotes, tooltips, the Reference Library, citations, bibliographies, citation styles, the glossary and the browser extension.', 'citation-reference-manager' ),
			],
		];
		?>
		<div class="ck-mod-presets">
			<?php foreach ( $cards as $key => $card ) : ?>
				<form class="ck-mod-preset<?php echo $current === $key ? ' is-current' : ''; ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( CiteKit_Modules::SAVE_ACTION ); ?>">
					<input type="hidden" name="preset" value="<?php echo esc_attr( $key ); ?>">
					<input type="hidden" name="back" value="<?php echo esc_attr( $back ); ?>">
					<?php wp_nonce_field( CiteKit_Modules::NONCE ); ?>
					<h3><?php echo self::icon( 'footnotes' === $key ? 'footnotes' : 'references' ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup. ?><?php echo esc_html( $card[0] ); ?></h3>
					<p><?php echo esc_html( $card[1] ); ?></p>
					<?php if ( $current === $key ) : ?>
						<span class="ck-mod-preset-on"><?php esc_html_e( 'In use', 'citation-reference-manager' ); ?></span>
					<?php else : ?>
						<button type="submit" class="ck-btn ck-btn-primary"><?php echo esc_html( sprintf( __( 'Use %s', 'citation-reference-manager' ), $card[0] ) ); ?></button>
					<?php endif; ?>
				</form>
			<?php endforeach; ?>
		</div>
		<?php
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$defs   = CiteKit_Modules::definitions();
		$chosen = CiteKit_Modules::chosen();
		$state  = CiteKit_Modules::resolve( $chosen );
		?>
		<div class="wrap ck-wrap ck-mod-wrap">
			<?php CiteKit_Manager::instance()->render_masthead(); ?>
			<div class="ck-page-header">
				<div class="ck-page-header-left">
					<h1 class="ck-page-title"><?php esc_html_e( 'Modules', 'citation-reference-manager' ); ?></h1>
					<p class="ck-mod-intro"><?php esc_html_e( 'Switch on the parts of CiteKit you use. A module that is off adds nothing to your editor, your admin or your pages. Its data is kept, and posts that already use it keep showing as they are.', 'citation-reference-manager' ); ?></p>
				</div>
			</div>

			<?php if ( isset( $_GET['ck-modules'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Modules saved.', 'citation-reference-manager' ); ?></p></div>
			<?php endif; ?>

			<?php self::render_presets( self::SLUG, true ); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ck-mod-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( CiteKit_Modules::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( CiteKit_Modules::NONCE ); ?>

				<div class="ck-mod-list">
					<?php foreach ( $defs as $id => $def ) :
						$available = CiteKit_Modules::available( $id );
						$on        = $state[ $id ];
						$needs     = array_map( static fn( $n ) => $defs[ $n ]['name'], $def['requires'] );
						?>
						<div class="ck-mod<?php echo $on ? ' is-on' : ''; ?><?php echo $available ? '' : ' is-locked'; ?>" data-module="<?php echo esc_attr( $id ); ?>">
							<label class="ck-mod-switch">
								<input type="checkbox" name="modules[]" value="<?php echo esc_attr( $id ); ?>"
									<?php checked( $available ? $on : $chosen[ $id ] ); ?>
									<?php disabled( ! $available ); ?>
									aria-describedby="ck-mod-desc-<?php echo esc_attr( $id ); ?>">
								<span class="ck-mod-track" aria-hidden="true"></span>
								<span class="screen-reader-text"><?php echo esc_html( $def['name'] ); ?></span>
							</label>
							<div class="ck-mod-body">
								<h2 class="ck-mod-name">
									<?php echo self::icon( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup. ?>
									<?php echo esc_html( $def['name'] ); ?>
									<?php if ( $def['pro'] ) : ?><span class="ck-mod-tag ck-mod-tag--pro">Pro</span><?php endif; ?>
									<span class="ck-mod-state" data-on="<?php esc_attr_e( 'On', 'citation-reference-manager' ); ?>" data-off="<?php esc_attr_e( 'Off', 'citation-reference-manager' ); ?>"><?php echo $on ? esc_html__( 'On', 'citation-reference-manager' ) : esc_html__( 'Off', 'citation-reference-manager' ); ?></span>
								</h2>
								<p class="ck-mod-desc" id="ck-mod-desc-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $def['desc'] ); ?></p>
								<?php if ( $needs ) : ?>
									<p class="ck-mod-needs"><?php echo esc_html( sprintf( __( 'Needs %s.', 'citation-reference-manager' ), implode( ', ', $needs ) ) ); ?></p>
								<?php endif; ?>
								<p class="ck-mod-off"><strong><?php esc_html_e( 'Switched off:', 'citation-reference-manager' ); ?></strong> <?php echo esc_html( $def['off'] ); ?></p>
								<p class="ck-mod-impact" hidden></p>
								<?php if ( ! $available ) : ?>
									<p class="ck-mod-needs"><?php printf( '%s <a href="%s">%s</a>', esc_html__( 'Included with CiteKit Pro.', 'citation-reference-manager' ), esc_url( admin_url( 'admin.php?page=citekit-upgrade' ) ), esc_html__( 'See Pro', 'citation-reference-manager' ) ); ?></p>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<div class="ck-settings-footer">
					<?php submit_button( __( 'Save modules', 'citation-reference-manager' ), 'primary ck-btn ck-btn-primary', 'submit', false ); ?>
				</div>
			</form>
		</div>
		<?php
	}
}
