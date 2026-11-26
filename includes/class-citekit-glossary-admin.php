<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CiteKit_Glossary_Admin {
	const PAGE      = 'citekit-glossary';
	const SETTINGS  = 'citekit-glossary-settings';
	const USAGE     = 'citekit-glossary-usage';
	const NOTICE    = 'citekit_glossary_admin_notice';

	private static ?self $instance = null;

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'citekit_glossary_current',             [ $this, 'current_gid' ] );
		add_action( 'citekit_glossary_admin_after_header',  [ $this, 'switcher' ] );
		add_action( 'citekit_glossary_admin_form_fields',   [ $this, 'term_fields' ], 10, 2 );
		add_filter( 'citekit_glossary_admin_save',          [ $this, 'save_term_meta' ] );

		add_action( 'admin_menu', [ $this, 'menu' ], 21 );

		add_action( 'admin_post_citekit_glossary_set_save',   [ $this, 'handle_set_save' ] );
		add_action( 'admin_post_citekit_glossary_set_delete', [ $this, 'handle_set_delete' ] );
		add_action( 'admin_post_citekit_glossary_settings',   [ $this, 'handle_settings' ] );
		add_action( 'admin_post_citekit_glossary_tooltip_target', [ $this, 'handle_tooltip_target' ] );
		add_action( 'admin_post_citekit_glossary_sync_now',   [ $this, 'handle_sync_now' ] );
		add_action( 'admin_post_citekit_glossary_usage_scan', [ $this, 'handle_usage_scan' ] );
	}

	private function glossary(): CiteKit_Glossary {
		return CiteKit_Glossary::instance();
	}

	public function current_gid( $gid ) {
		$g = $this->glossary();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$want = isset( $_GET['glossary'] ) ? (int) $_GET['glossary'] : 0;
		if ( $want > 0 && $g->set( $want ) ) {
			update_user_meta( get_current_user_id(), 'citekit_glossary_last', $want );
			return $want;
		}
		$last = (int) get_user_meta( get_current_user_id(), 'citekit_glossary_last', true );
		if ( $last > 0 && $g->set( $last ) ) {
			return $last;
		}
		return (int) $gid;
	}

	private function url( string $page, array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => $page ], $args ), admin_url( 'admin.php' ) );
	}

	private function notice( string $type, string $text ): void {
		set_transient( self::NOTICE . '_' . get_current_user_id(), [ 'type' => $type, 'text' => $text ], 60 );
	}

	private function take_notice(): ?array {
		$key = self::NOTICE . '_' . get_current_user_id();
		$n   = get_transient( $key );
		if ( $n ) {
			delete_transient( $key );
		}
		return is_array( $n ) ? $n : null;
	}

	private function print_notice(): void {
		$n = $this->take_notice();
		if ( ! $n ) {
			return;
		}
		echo '<div class="ck-notice ck-notice--' . esc_attr( $n['type'] ) . '"><div>' . esc_html( $n['text'] ) . '</div></div>';
	}

	private function guard( string $nonce ): void {
		if ( ! current_user_can( CiteKit_Roles::GLOSSARY_SETTINGS ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( $nonce );
	}

	private function back( string $page, array $args = [] ): void {
		wp_safe_redirect( $this->url( $page, $args ) );
		exit;
	}

	public function menu(): void {
		// Someone who can change glossary settings but not edit terms reaches the settings from the menu.
		$settings_parent = current_user_can( CiteKit_Roles::EDIT_GLOSSARY ) ? null : 'citekit-library';
		add_submenu_page(
			$settings_parent,
			'Glossary Settings',
			$settings_parent ? 'Glossary' : 'Glossary Settings',
			CiteKit_Roles::GLOSSARY_SETTINGS,
			self::SETTINGS,
			[ $this, 'render_settings' ]
		);
		add_submenu_page(
			null,
			'Glossary Usage',
			'Glossary Usage',
			CiteKit_Roles::GLOSSARY_SETTINGS,
			self::USAGE,
			[ $this, 'render_usage' ]
		);
	}

	public function switcher( $gid ): void {
		$g    = $this->glossary();
		$sets = $g->licensed_sets();
		$gid  = (int) $gid;
		$cur  = $g->set( $gid );

		if ( ! $cur && $sets ) {
			$cur = reset( $sets );
			$gid = (int) $cur['id'];
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$managing = ! empty( $_GET['glossaries'] );
		$state    = $cur && class_exists( 'CiteKit_Glossary_Sync' ) ? CiteKit_Glossary_Sync::state( $gid ) : [];
		$synced   = $cur && 'manual' !== $cur['source_type'];
		$failed   = $synced && ! empty( $cur['last_error'] );
		?>
		<div class="ck-gadmin ck-gadmin--inline">
			<nav class="ck-tabs" aria-label="Glossary screens">
				<?php if ( current_user_can( CiteKit_Roles::EDIT_GLOSSARY ) ) : ?><a class="ck-tab" href="<?php echo esc_url( $this->url( self::PAGE, [ 'glossary' => $gid ] ) ); ?>" aria-current="page">Terms</a><?php endif; ?>
				<?php if ( current_user_can( CiteKit_Roles::GLOSSARY_SETTINGS ) ) : ?><a class="ck-tab" href="<?php echo esc_url( $this->url( self::SETTINGS, [ 'glossary' => $gid ] ) ); ?>">Settings</a><?php endif; ?>
				<?php if ( current_user_can( CiteKit_Roles::GLOSSARY_SETTINGS ) ) : ?><a class="ck-tab" href="<?php echo esc_url( $this->url( self::USAGE, [ 'glossary' => $gid ] ) ); ?>">Usage</a><?php endif; ?>
			</nav>

			<?php if ( $sets ) : ?>
			<div class="ck-bar">
				<span class="ck-bar__label">Glossary</span>
				<span class="ck-seg">
					<?php foreach ( $sets as $s ) :
						$is = (int) $s['id'] === $gid; ?>
						<a href="<?php echo esc_url( $this->url( self::PAGE, [ 'glossary' => (int) $s['id'] ] ) ); ?>" <?php echo $is ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $s['name'] ); ?></a>
					<?php endforeach; ?>
				</span>
				<a class="ck-btn" href="<?php echo esc_url( $this->url( self::PAGE, [ 'glossaries' => 1, 'glossary' => $gid ] ) ); ?>">Manage glossaries</a>
				<?php if ( $synced ) : ?>
					<span class="ck-status">
						<span class="ck-dot<?php echo $failed ? ' ck-dot--warn' : ''; ?>"></span>
						<?php
						$when = ! empty( $cur['last_synced_at'] ) ? mysql2date( 'j M Y, H:i', $cur['last_synced_at'] ) : 'never run';
						echo esc_html( $failed ? 'Last sync failed — showing the last good version' : 'Sheet · synced ' . $when );
						?>
					</span>
				<?php endif; ?>
			</div>
			<?php endif; ?>

			<?php if ( $failed ) : ?>
				<div class="ck-sync">
					<div>
						<p class="ck-sync__t">Last sync failed — the live glossary is unchanged</p>
						<p class="ck-sync__d"><?php echo esc_html( (string) $cur['last_error'] ); ?></p>
						<?php if ( ! empty( $state['fails'] ) ) : ?>
							<p class="ck-sync__d"><?php echo esc_html( sprintf( '%d consecutive failures.', (int) $state['fails'] ) ); ?></p>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $synced ) : ?>
				<p class="ck-locked-note">Terms in this glossary are written by the sync. Edit them in the sheet, not here.</p>
			<?php endif; ?>

			<?php if ( $managing ) { $this->render_manage( $sets, $gid ); } ?>
		</div>
		<?php
	}

	private function render_manage( array $sets, int $gid ): void {
		$total = 0;
		$rows  = [];
		foreach ( $sets as $s ) {
			$id      = (int) $s['id'];
			$count   = count( $this->glossary()->get_all( 'term', $id ) );
			$total  += $count;
			$rows[]  = [ 'set' => $s, 'id' => $id, 'count' => $count ];
		}
		?>
		<div class="ck-card">
			<div class="ck-card__header">
				<h2 class="ck-card__title">Glossaries</h2>
				<p class="ck-card__description">
					<?php printf(
						esc_html( _n( '%1$s glossary, %2$s term in total.', '%1$s glossaries, %2$s terms in total.', count( $rows ), 'citation-reference-manager' ) ),
						esc_html( number_format_i18n( count( $rows ) ) ),
						esc_html( number_format_i18n( $total ) )
					); ?>
				</p>
			</div>

			<ul class="ck-glist">
				<?php foreach ( $rows as $row ) :
					$s      = $row['set'];
					$id     = $row['id'];
					$synced = 'manual' !== $s['source_type'];
					$failed = $synced && ! empty( $s['last_error'] );
					$cur    = $id === $gid; ?>
					<li class="ck-glist__item<?php echo $cur ? ' is-current' : ''; ?>">
						<div class="ck-glist__main">
							<div class="ck-glist__head">
								<span class="ck-glist__name"><?php echo esc_html( $s['name'] ); ?></span>
								<?php if ( $cur ) : ?><span class="ck-chip ck-chip--def">Editing</span><?php endif; ?>
								<?php if ( 1 === $id ) : ?><span class="ck-chip">Default</span><?php endif; ?>
							</div>

							<p class="ck-glist__where">
								<?php if ( $s['page_id'] ) : ?>
									<code><?php echo esc_html( str_replace( [ 'https://', 'http://' ], '', (string) get_permalink( (int) $s['page_id'] ) ) ); ?></code>
								<?php else : ?>
									<span class="ck-glist__unset">No page chosen &mdash; nothing is published yet</span>
								<?php endif; ?>
							</p>

							<p class="ck-glist__meta">
								<span class="ck-chip"><?php echo 'page' === $s['link_mode'] ? 'A page per term' : 'Anchors on one page'; ?></span>
								<?php if ( ! $synced ) : ?>
									<span class="ck-chip">Edited here</span>
								<?php elseif ( $failed ) : ?>
									<span class="ck-chip ck-chip--err">Sheet &middot; last sync failed</span>
								<?php else : ?>
									<span class="ck-chip ck-chip--sync">Sheet &middot; synced</span>
								<?php endif; ?>
							</p>
						</div>

						<div class="ck-glist__side">
							<div class="ck-glist__count">
								<span class="ck-glist__num"><?php echo esc_html( number_format_i18n( $row['count'] ) ); ?></span>
								<span class="ck-glist__unit"><?php echo esc_html( _n( 'term', 'terms', $row['count'], 'citation-reference-manager' ) ); ?></span>
							</div>
							<div class="ck-glist__acts">
								<a class="ck-button" href="<?php echo esc_url( $this->url( self::PAGE, [ 'glossary' => $id ] ) ); ?>">Terms</a>
								<a class="ck-button" href="<?php echo esc_url( $this->url( self::SETTINGS, [ 'glossary' => $id ] ) ); ?>">Settings</a>
								<?php if ( 1 !== $id ) : ?>
									<a class="ck-button ck-button--danger"
										href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=citekit_glossary_set_delete&id=' . $id ), 'citekit_glossary_set_delete' ) ); ?>"
										onclick="return confirm('Delete this glossary and all of its terms? This cannot be undone.');">Delete</a>
								<?php endif; ?>
							</div>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>

			<div class="ck-card__note">
				The default glossary cannot be deleted. Deleting any other removes its terms and
				their URLs for good &mdash; export it first if you might want it back.
			</div>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ck-card">
			<?php wp_nonce_field( 'citekit_glossary_set_save' ); ?>
			<input type="hidden" name="action" value="citekit_glossary_set_save">
			<input type="hidden" name="return" value="<?php echo esc_attr( self::PAGE ); ?>">
			<div class="ck-card__header">
				<h2 class="ck-card__title">Add a glossary</h2>
				<p class="ck-card__description">Its page, link style and source are set afterwards, on that glossary's Settings tab.</p>
			</div>
			<div class="ck-card__body">
				<div class="ck-field">
					<label class="ck-label" for="ck-new-glossary">Name</label>
					<input class="ck-input" id="ck-new-glossary" name="name" required placeholder="e.g. Product terms">
					<span class="ck-label__hint">Shown in the admin only. Visitors see the terms, not the glossary's name.</span>
				</div>
			</div>
			<div class="ck-form-footer">
				<button type="submit" class="ck-button ck-button--primary">Add glossary</button>
			</div>
		</form>
		<?php
	}

	public function term_fields( $e, $is_edit ): void {
		$meta = is_array( $e['meta'] ?? null ) ? $e['meta'] : [];
		$html = (string) ( $meta['definition_html'] ?? '' );
		$img  = (int) ( $meta['image_id'] ?? 0 );
		?>
		<div class="ck-field">
			<label class="ck-label" for="ck-definition-html">Formatted definition <span class="ck-label__hint">shown on the term page; the plain definition above is still used for tooltips, meta descriptions and structured data</span></label>
			<textarea class="ck-textarea" id="ck-definition-html" name="citekit_definition_html" rows="6" placeholder="Paragraphs, links and lists are allowed."><?php echo esc_textarea( $html ); ?></textarea>
		</div>
		<div class="ck-glossary-fields">
			<div class="ck-field">
				<label class="ck-label" for="ck-image-id">Image <span class="ck-label__hint">media library ID</span></label>
				<input class="ck-input" id="ck-image-id" name="citekit_image_id" value="<?php echo $img ? (int) $img : ''; ?>" inputmode="numeric" pattern="[0-9]*">
				<?php if ( $img ) : ?>
					<p class="ck-label__hint"><?php echo esc_html( get_the_title( $img ) ); ?></p>
				<?php endif; ?>
			</div>
			<div class="ck-field">
				<label class="ck-label" for="ck-seo-title">SEO title <span class="ck-label__hint">defaults to the term</span></label>
				<input class="ck-input" id="ck-seo-title" name="citekit_seo_title" value="<?php echo esc_attr( (string) ( $meta['seo_title'] ?? '' ) ); ?>">
			</div>
		</div>
		<div class="ck-field">
			<label class="ck-label" for="ck-seo-description">SEO description <span class="ck-label__hint">defaults to the start of the definition</span></label>
			<textarea class="ck-textarea" id="ck-seo-description" name="citekit_seo_description" rows="2"><?php echo esc_textarea( (string) ( $meta['seo_description'] ?? '' ) ); ?></textarea>
		</div>
		<?php
	}

	public function save_term_meta( array $raw ): array {
		$existing = [];
		if ( ! empty( $raw['id'] ) ) {
			$t = $this->glossary()->get( (int) $raw['id'] );
			$existing = is_array( $t['meta'] ?? null ) ? $t['meta'] : [];
		}
		$raw['meta'] = class_exists( 'CiteKit_Glossary_Pro' ) ? CiteKit_Glossary_Pro::term_meta_from_post( $existing ) : [];
		return $raw;
	}

	public function render_settings(): void {
		if ( ! current_user_can( CiteKit_Roles::GLOSSARY_SETTINGS ) ) {
			return;
		}
		$g   = $this->glossary();
		$gid = $g->current_gid();
		$set = $g->set( $gid );
		if ( ! $set ) {
			echo '<div class="wrap ck-glossary-page"><p>No glossary found.</p></div>';
			return;
		}
		$cfg    = json_decode( (string) ( $set['source_config'] ?? '' ), true );
		$cfg    = is_array( $cfg ) ? $cfg : [];
		$types  = get_post_types( [ 'public' => true ], 'objects' );
		unset( $types['attachment'] );
		$chosen = (array) get_option( 'citekit_glossary_autolink_post_types', [ 'post', 'page' ] );
		$els    = class_exists( 'CiteKit_Glossary_Pro' ) ? CiteKit_Glossary_Pro::saved_elements() : [];
		?>
		<div class="wrap ck-glossary-page"><?php CiteKit_Manager::masthead(); ?><div class="ck-gadmin">
			<div class="ck-page-header">
				<div>
					<h1 class="ck-page-title">Glossary</h1>
					<p class="ck-page-description">Where <strong><?php echo esc_html( $set['name'] ); ?></strong> is published, where its terms come from, and how mentions of them are linked across your content.</p>
				</div>
			</div>
			<nav class="ck-tabs" aria-label="Glossary screens">
				<?php if ( current_user_can( CiteKit_Roles::EDIT_GLOSSARY ) ) : ?><a class="ck-tab" href="<?php echo esc_url( $this->url( self::PAGE, [ 'glossary' => $gid ] ) ); ?>">Terms</a><?php endif; ?>
				<?php if ( current_user_can( CiteKit_Roles::GLOSSARY_SETTINGS ) ) : ?><a class="ck-tab" href="<?php echo esc_url( $this->url( self::SETTINGS, [ 'glossary' => $gid ] ) ); ?>" aria-current="page">Settings</a><?php endif; ?>
				<?php if ( current_user_can( CiteKit_Roles::GLOSSARY_SETTINGS ) ) : ?><a class="ck-tab" href="<?php echo esc_url( $this->url( self::USAGE, [ 'glossary' => $gid ] ) ); ?>">Usage</a><?php endif; ?>
			</nav>
			<?php $this->print_notice(); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ck-card">
				<?php wp_nonce_field( 'citekit_glossary_set_save' ); ?>
				<input type="hidden" name="action" value="citekit_glossary_set_save">
				<input type="hidden" name="id" value="<?php echo (int) $set['id']; ?>">
				<div class="ck-card__header">
					<h2 class="ck-card__title">This glossary</h2>
				</div>
				<div class="ck-card__body">
					<div class="ck-glossary-fields">
						<div class="ck-field">
							<label class="ck-label" for="ck-set-name">Name</label>
							<input class="ck-input" id="ck-set-name" name="name" required value="<?php echo esc_attr( $set['name'] ); ?>">
						</div>
						<div class="ck-field">
							<label class="ck-label" for="ck-set-page">Glossary page <span class="ck-label__hint">term pages live beneath it</span></label>
							<?php
							wp_dropdown_pages( [
								'name'              => 'page_id',
								'id'                => 'ck-set-page',
								'selected'          => (int) $set['page_id'],
								'show_option_none'  => '— none —',
								'option_none_value' => 0,
								'class'             => 'ck-input',
							] );
							?>
						</div>
					</div>

					<div class="ck-field">
						<label class="ck-label" for="ck-set-linkmode">Term links</label>
						<select class="ck-input" id="ck-set-linkmode" name="link_mode">
							<option value="anchor" <?php selected( 'anchor', $set['link_mode'] ); ?>>Anchors on the glossary page</option>
							<option value="page"   <?php selected( 'page',   $set['link_mode'] ); ?>>A page per term</option>
						</select>
					</div>

					<div class="ck-field">
						<label class="ck-label" for="ck-set-source">Terms come from</label>
						<select class="ck-input" id="ck-set-source" name="source_type">
							<option value="manual" <?php selected( 'manual', $set['source_type'] ); ?>>This screen (manual)</option>
							<option value="sheets" <?php selected( 'sheets', $set['source_type'] ); ?>>A Google Sheet</option>
						</select>
					</div>

					<div class="ck-field">
						<label class="ck-label" for="ck-set-url">Google Sheet URL</label>
						<input class="ck-input ck-input--mono" id="ck-set-url" name="source_url" value="<?php echo esc_attr( (string) ( $cfg['url'] ?? '' ) ); ?>" placeholder="https://docs.google.com/spreadsheets/d/…">
						<p class="ck-label__hint">Paste the sheet's normal edit link or a link published to the web. A published <em>web page</em> link will not work — CiteKit needs the CSV, and converts the URL for you.</p>
					</div>

					<div class="ck-field">
						<label class="ck-label" for="ck-set-interval">Check for changes</label>
						<select class="ck-input" id="ck-set-interval" name="interval">
							<?php foreach ( [ 'citekit_15min' => 'Every 15 minutes', 'hourly' => 'Hourly', 'daily' => 'Daily' ] as $k => $label ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $k, (string) ( $cfg['interval'] ?? 'hourly' ) ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="ck-card__foot">
						<button type="submit" class="ck-button ck-button--primary">Save glossary</button>
						<?php if ( 'manual' !== $set['source_type'] ) : ?>
							<a class="ck-button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=citekit_glossary_sync_now&id=' . (int) $set['id'] ), 'citekit_glossary_sync_now' ) ); ?>">Sync now</a>
						<?php endif; ?>
					</div>
				</div>
			</form>

			<?php $ck_sets = $this->glossary()->sets(); if ( count( $ck_sets ) > 1 ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ck-card">
				<?php wp_nonce_field( 'citekit_glossary_tooltip_target' ); ?>
				<input type="hidden" name="action" value="citekit_glossary_tooltip_target">
				<div class="ck-card__header">
					<h2 class="ck-card__title">Terms added from tooltips</h2>
					<p class="ck-card__description">The editor has no glossary context, so a term created by the
						&ldquo;Add to Glossary&rdquo; toggle needs a home. Existing terms are still linked wherever
						they already live, in any glossary.</p>
				</div>
				<div class="ck-card__body">
					<div class="ck-field">
						<label class="ck-label" for="ck-tooltip-gid">Put new terms in</label>
						<select class="ck-input" id="ck-tooltip-gid" name="tooltip_gid">
							<?php $ck_cur = $this->glossary()->tooltip_gid(); ?>
							<?php foreach ( $ck_sets as $ck_s ) : ?>
								<option value="<?php echo (int) $ck_s['id']; ?>" <?php selected( $ck_cur, (int) $ck_s['id'] ); ?>>
									<?php echo esc_html( $ck_s['name'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>
				<div class="ck-form-footer">
					<button type="submit" class="ck-button ck-button--primary">Save</button>
				</div>
			</form>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ck-card" style="margin-top:18px">
				<?php wp_nonce_field( 'citekit_glossary_settings' ); ?>
				<input type="hidden" name="action" value="citekit_glossary_settings">
				<div class="ck-card__header">
					<h2 class="ck-card__title">Automatic links</h2>
					<p class="ck-card__description">The first mention of a term in your content links to that term. These rules apply to every glossary.</p>
				</div>
				<div class="ck-card__body">
					<div class="ck-field">
						<label class="ck-check">
							<input type="checkbox" name="citekit_glossary_autolink" value="1" <?php checked( '1', get_option( 'citekit_glossary_autolink', '0' ) ); ?>>
							<span>Link the first mention of a term automatically</span>
						</label>
						<p class="ck-label__hint">Off by default. Terms you link yourself with <code>[term]</code> or from the editor are unaffected.</p>
					</div>

					<?php if ( class_exists( 'CiteKit_Glossary_Pro' ) ) : ?>
					<div class="ck-field">
						<span class="ck-label">Link mentions in</span>
						<div class="ck-checks">
							<?php foreach ( $types as $t ) : ?>
								<label class="ck-check">
									<input type="checkbox" name="citekit_glossary_autolink_post_types[]" value="<?php echo esc_attr( $t->name ); ?>" <?php checked( in_array( $t->name, $chosen, true ) ); ?>>
									<span><?php echo esc_html( $t->labels->name ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
						<p class="ck-label__hint">With nothing ticked, posts and pages are used.</p>
					</div>

					<div class="ck-field">
						<span class="ck-label">Never link inside</span>
						<div class="ck-checks">
							<?php foreach ( ( class_exists( 'CiteKit_Glossary_Pro' ) ? CiteKit_Glossary_Pro::element_choices() : [] ) as $k => $label ) :
								$on = 'headings' === $k ? in_array( 'h2', $els, true ) : in_array( $k, $els, true ); ?>
								<label class="ck-check">
									<input type="checkbox" name="citekit_glossary_autolink_elements[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( $on ); ?>>
									<span><?php echo esc_html( $label ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
					</div>

					<div class="ck-glossary-fields">
						<div class="ck-field">
							<label class="ck-label" for="ck-autolink-limit">Most links per page <span class="ck-label__hint">0 for no limit</span></label>
							<input class="ck-input" id="ck-autolink-limit" name="citekit_glossary_autolink_limit" value="<?php echo (int) get_option( 'citekit_glossary_autolink_limit', 0 ); ?>" inputmode="numeric" pattern="[0-9]*">
						</div>
						<div class="ck-field">
							<label class="ck-label" for="ck-autolink-exclude">Never link on these post IDs</label>
							<input class="ck-input ck-input--mono" id="ck-autolink-exclude" name="citekit_glossary_autolink_exclude" value="<?php echo esc_attr( implode( ', ', (array) get_option( 'citekit_glossary_autolink_exclude', [] ) ) ); ?>" placeholder="12, 48">
						</div>
					</div>

					<div class="ck-field">
						<label class="ck-check">
							<input type="checkbox" name="citekit_glossary_autolink_case" value="1" <?php checked( '1', get_option( 'citekit_glossary_autolink_case', '0' ) ); ?>>
							<span>Match case exactly</span>
						</label>
					</div>
					<?php else : ?>
					<p class="ck-label__hint">Links are added to posts and pages, and kept out of headings, existing links and code. Premium lets you choose which post types to link in, which elements to skip, a cap per page, pages to leave alone, and case-sensitive matching.</p>
					<?php endif; ?>

					<div class="ck-card__foot">
						<button type="submit" class="ck-button ck-button--primary">Save link rules</button>
					</div>
				</div>
			</form>
		</div></div>
		<?php
	}

	public function render_usage(): void {
		if ( ! current_user_can( CiteKit_Roles::GLOSSARY_SETTINGS ) ) {
			return;
		}
		$g       = $this->glossary();
		$gid     = $g->current_gid();
		$terms   = $g->get_all( 'term', $gid );
		$counts  = class_exists( 'CiteKit_Glossary_Usage' ) ? CiteKit_Glossary_Usage::counts( $gid ) : [];
		$indexed = (int) get_option( 'citekit_glossary_usage_indexed_at', 0 );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$show_unlinked = ! empty( $_GET['unlinked'] );
		?>
		<div class="wrap ck-glossary-page"><?php CiteKit_Manager::masthead(); ?><div class="ck-gadmin">
			<div class="ck-page-header">
				<div>
					<h1 class="ck-page-title">Glossary</h1>
					<p class="ck-page-description">Which posts use each term, and where a term is mentioned but not linked. Posts are indexed as they are saved.</p>
				</div>
			</div>
			<nav class="ck-tabs" aria-label="Glossary screens">
				<?php if ( current_user_can( CiteKit_Roles::EDIT_GLOSSARY ) ) : ?><a class="ck-tab" href="<?php echo esc_url( $this->url( self::PAGE, [ 'glossary' => $gid ] ) ); ?>">Terms</a><?php endif; ?>
				<?php if ( current_user_can( CiteKit_Roles::GLOSSARY_SETTINGS ) ) : ?><a class="ck-tab" href="<?php echo esc_url( $this->url( self::SETTINGS, [ 'glossary' => $gid ] ) ); ?>">Settings</a><?php endif; ?>
				<?php if ( current_user_can( CiteKit_Roles::GLOSSARY_SETTINGS ) ) : ?><a class="ck-tab" href="<?php echo esc_url( $this->url( self::USAGE, [ 'glossary' => $gid ] ) ); ?>" aria-current="page">Usage</a><?php endif; ?>
			</nav>
			<?php $this->print_notice(); ?>

			<?php if ( ! class_exists( 'CiteKit_Glossary_Usage' ) ) : ?>
				<div class="ck-note ck-note--warn">
					<strong>Usage indexing is a Premium feature.</strong>
					The screen is here so you can see what it does: with Premium, every
					post is indexed as it is saved, and this table shows which posts use
					each term and where a term is mentioned but never linked.
				</div>
			<?php else : ?>
			<div class="ck-usage-bar">
				<div class="ck-usage-state">
					<span class="ck-usage-label">Index</span>
					<span class="ck-usage-when">
						<?php echo $indexed
							? esc_html( 'Last full scan ' . mysql2date( 'j M Y, H:i', gmdate( 'Y-m-d H:i:s', $indexed ) ) )
							: esc_html( 'No full scan has run yet' ); ?>
					</span>
					<span class="ck-usage-hint">Posts are indexed as they are saved; a full scan catches everything written before that.</span>
				</div>
				<div class="ck-usage-actions">
				<a class="ck-button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=citekit_glossary_usage_scan' ), 'citekit_glossary_usage_scan' ) ); ?>">Scan all posts</a>
				<a class="ck-button" href="<?php echo esc_url( $this->url( self::USAGE, [ 'unlinked' => $show_unlinked ? 0 : 1 ] ) ); ?>"><?php echo $show_unlinked ? 'Hide unlinked mentions' : 'Find unlinked mentions'; ?></a>
			</div>
			</div>
			<?php endif; ?>

			<div class="ck-card">
			<table class="ck-table ck-usage-table">
				<thead><tr>
					<th>Term</th>
					<th>Posts using it</th>
					<?php if ( $show_unlinked ) : ?><th>Mentioned but not linked</th><?php endif; ?>
				</tr></thead>
				<tbody>
				<?php
				$unlinked = $show_unlinked && class_exists( 'CiteKit_Glossary_Usage' ) ? CiteKit_Glossary_Usage::unlinked( $gid ) : [];
				foreach ( $terms as $t ) :
					$id = (int) $t['id'];
					$n  = (int) ( $counts[ $id ] ?? 0 );
					?>
					<tr>
						<td><strong><?php echo esc_html( $t['term'] ); ?></strong></td>
						<td>
							<?php if ( $n ) : ?>
								<span class="ck-chip ck-chip--count"><?php echo (int) $n; ?></span>
								<?php $posts = class_exists( 'CiteKit_Glossary_Usage' ) ? CiteKit_Glossary_Usage::posts_for( $id, 5 ) : []; ?>
								<?php if ( $posts ) : ?>
									&mdash;
									<?php $links = [];
									foreach ( $posts as $post ) {
										$links[] = '<a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>';
									}
									echo wp_kses_post( implode( ', ', $links ) ); ?>
								<?php endif; ?>
							<?php else : ?>
								<span class="ck-usage-none">Not used yet</span>
							<?php endif; ?>
						</td>
						<?php if ( $show_unlinked ) : ?>
						<td>
							<?php if ( ! empty( $unlinked[ $id ] ) ) : ?>
								<?php $links = [];
								foreach ( $unlinked[ $id ] as $post ) {
									$links[] = '<a href="' . esc_url( (string) get_edit_post_link( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>';
								}
								echo wp_kses_post( implode( ', ', $links ) ); ?>
							<?php endif; ?>
						</td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
				<?php if ( ! $terms ) : ?>
					<tr><td colspan="<?php echo $show_unlinked ? 3 : 2; ?>">
						<div class="ck-empty">
							<p class="ck-empty__title">No terms yet</p>
							<p>Add a term on the Terms tab and it will be indexed the next time a post is saved.</p>
						</div>
					</td></tr>
				<?php endif; ?>
				</tbody>
			</table>
			</div>
		</div></div>
		<?php
	}

	public function handle_set_save(): void {
		$this->guard( 'citekit_glossary_set_save' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$id   = (int) ( $_POST['id'] ?? 0 );
		$url  = esc_url_raw( wp_unslash( $_POST['source_url'] ?? '' ) );
		$type = 'sheets' === ( $_POST['source_type'] ?? '' ) ? 'sheets' : 'manual';
		$data = [
			'id'          => $id,
			'name'        => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'link_mode'   => 'page' === ( $_POST['link_mode'] ?? '' ) ? 'page' : 'anchor',
			'source_type' => $type,
		];
		if ( isset( $_POST['page_id'] ) ) {
			$data['page_id'] = (int) $_POST['page_id'];
		}
		if ( $id ) {
			$data['source_config'] = [
				'url'      => $url,
				'interval' => class_exists( 'CiteKit_Glossary_Sync' ) && in_array( $_POST['interval'] ?? '', CiteKit_Glossary_Sync::INTERVALS, true ) ? sanitize_key( $_POST['interval'] ) : 'hourly',
			];
		}
		$return = sanitize_key( wp_unslash( $_POST['return'] ?? '' ) );
		// phpcs:enable

		if ( 'sheets' === $type && '' === $url ) {
			$this->notice( 'error', 'Add the Google Sheet URL before switching this glossary to sync.' );
			$this->back( self::SETTINGS, [ 'glossary' => $id ] );
		}

		$res = $this->glossary()->save_set( $data );
		if ( is_wp_error( $res ) ) {
			$this->notice( 'error', $res->get_error_message() );
			$this->back( $return ?: self::SETTINGS, [ 'glossary' => $id ] );
		}

		$saved = $this->glossary()->set( (int) $res );
		if ( $saved && class_exists( 'CiteKit_Glossary_Sync' ) ) {
			CiteKit_Glossary_Sync::reschedule( $saved );
		}
		$this->notice( 'success', $id ? 'Glossary saved.' : 'Glossary added.' );
		$this->back( $return ?: self::SETTINGS, [ 'glossary' => (int) $res ] );
	}

	public function handle_set_delete(): void {
		$this->guard( 'citekit_glossary_set_delete' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = (int) ( $_GET['id'] ?? 0 );
		if ( $id > 1 && $this->glossary()->delete_set( $id ) ) {
			$this->notice( 'success', 'Glossary deleted.' );
		} else {
			$this->notice( 'error', 'That glossary could not be deleted.' );
		}
		$this->back( self::PAGE, [ 'glossaries' => 1 ] );
	}

	public function handle_tooltip_target(): void {
		$this->guard( 'citekit_glossary_tooltip_target' );
		$gid  = isset( $_POST['tooltip_gid'] ) ? (int) $_POST['tooltip_gid'] : 0;
		$sets = $this->glossary()->sets();
		if ( $gid > 0 && isset( $sets[ $gid ] ) ) {
			update_option( CiteKit_Glossary::OPTION_TOOLTIP_GID, $gid );
			$this->notice( 'success', 'Tooltip terms will be added to ' . $sets[ $gid ]['name'] . '.' );
		} else {
			$this->notice( 'error', 'That glossary no longer exists.' );
		}
		$this->back( self::SETTINGS );
	}

	public function handle_settings(): void {
		$this->guard( 'citekit_glossary_settings' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		update_option( 'citekit_glossary_autolink', empty( $_POST['citekit_glossary_autolink'] ) ? '0' : '1' );
		if ( class_exists( 'CiteKit_Glossary_Pro' ) ) { CiteKit_Glossary_Pro::save_autolink_settings(); }
		CiteKit_Glossary_Links::flush_index();
		$this->notice( 'success', 'Link rules saved.' );
		$this->back( self::SETTINGS );
	}

	public function handle_sync_now(): void {
		$this->guard( 'citekit_glossary_sync_now' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id  = (int) ( $_GET['id'] ?? 0 );
		$res    = class_exists( 'CiteKit_Glossary_Sync' ) ? CiteKit_Glossary_Sync::run( $id, true ) : [ 'status' => 'error', 'message' => 'Google Sheets sync is a Premium feature.' ];
		$status = (string) ( $res['status'] ?? '' );

		if ( 'busy' === $status ) {
			$this->notice( 'error', (string) ( $res['message'] ?? 'This glossary is already syncing. Try again in a minute.' ) );
		} elseif ( 'error' === $status ) {
			$msg = (string) ( $res['message'] ?? 'The sync failed.' );
			foreach ( array_slice( (array) ( $res['rejected'] ?? [] ), 0, 3 ) as $r ) {
				$line = is_array( $r ) ? (string) ( $r['message'] ?? '' ) : (string) $r;
				if ( '' !== $line ) {
					$msg .= ' ' . $line;
				}
			}
			$this->notice( 'error', $msg );
		} elseif ( 'unchanged' === $status ) {
			$this->notice( 'success', 'The sheet has not changed since the last sync.' );
		} elseif ( 'ok' === $status ) {
			$this->notice( 'success', sprintf(
				'Sync finished: %d added, %d updated, %d removed.',
				(int) ( $res['added'] ?? 0 ),
				(int) ( $res['updated'] ?? 0 ),
				(int) ( $res['removed'] ?? 0 )
			) );
		} else {
			$this->notice( 'error', 'Nothing to sync — this glossary is set to manual.' );
		}
		$this->back( self::SETTINGS, [ 'glossary' => $id ] );
	}

	public function handle_usage_scan(): void {
		$this->guard( 'citekit_glossary_usage_scan' );
		$n = class_exists( 'CiteKit_Glossary_Usage' ) ? CiteKit_Glossary_Usage::instance()->rebuild() : 0;
		$this->notice( 'success', sprintf( '%d posts scanned.', (int) $n ) );
		$this->back( self::USAGE );
	}
}
