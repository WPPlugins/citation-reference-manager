<?php
/**
 * Who can do what in CiteKit: a small set of CiteKit permissions, each given to the roles that
 * have a matching WordPress capability unless the site owner changes it under Settings.
 *
 * Nothing is written to the roles themselves. The permissions are answered as they are asked
 * for, so deactivating or deleting the plugin leaves every role exactly as it was, and a role
 * added later by another plugin starts with the same defaults as the standard ones.
 * Anyone who can manage options has every permission, so the site owner can't be locked out.
 */

defined( 'ABSPATH' ) || exit;

final class CiteKit_Roles {

	const OPTION = 'citekit_role_caps';

	// Footnotes and Tooltips
	const ADD_FOOTNOTES = 'citekit_add_footnotes';
	const ADD_TOOLTIPS  = 'citekit_add_tooltips';
	// References
	const CITE          = 'citekit_cite';
	const POST_STYLE    = 'citekit_post_style';
	const VIEW_LIBRARY  = 'citekit_view_library';
	const EDIT_REFS     = 'citekit_edit_references';
	const MAINTAIN      = 'citekit_maintain_library';
	const IMPORT_EXPORT = 'citekit_import_export';
	const MANAGE_TAGS   = 'citekit_manage_tags';
	// Reference Sets
	const USE_SETS      = 'citekit_use_sets';
	const CREATE_SETS   = 'citekit_create_sets';
	const EDIT_SETS     = 'citekit_edit_sets';
	// Glossary
	const USE_GLOSSARY      = 'citekit_use_glossary';
	const EDIT_GLOSSARY     = 'citekit_edit_glossary';
	const GLOSSARY_SETTINGS = 'citekit_glossary_settings';
	// Browser extension, Article schema
	const EXTENSION      = 'citekit_connect_extension';
	const ARTICLE_SCHEMA = 'citekit_article_schema';

	/**
	 * Each permission: the WordPress capability that gives it to a role by default, its module,
	 * and whether it needs Premium. In display order.
	 */
	const BASE = [
		self::ADD_FOOTNOTES     => [ 'edit_posts', 'footnotes', false ],
		self::ADD_TOOLTIPS      => [ 'edit_posts', 'tooltips', false ],
		self::CITE              => [ 'edit_posts', 'references', false ],
		self::POST_STYLE        => [ 'edit_posts', 'references', true ],
		self::VIEW_LIBRARY      => [ 'publish_posts', 'references', false ],
		self::EDIT_REFS         => [ 'edit_others_posts', 'references', false ],
		self::MAINTAIN          => [ 'edit_others_posts', 'references', false ],
		self::IMPORT_EXPORT     => [ 'manage_options', 'references', false ],
		self::MANAGE_TAGS       => [ 'edit_others_posts', 'references', true ],
		self::USE_SETS          => [ 'edit_posts', 'sets', false ],
		self::CREATE_SETS       => [ 'publish_posts', 'sets', false ],
		self::EDIT_SETS         => [ 'edit_others_posts', 'sets', false ],
		self::USE_GLOSSARY      => [ 'edit_posts', 'glossary', false ],
		self::EDIT_GLOSSARY     => [ 'manage_options', 'glossary', false ],
		self::GLOSSARY_SETTINGS => [ 'manage_options', 'glossary', false ],
		self::EXTENSION         => [ 'edit_posts', 'extension', false ],
		self::ARTICLE_SCHEMA    => [ 'edit_posts', 'schema', true ],
	];

	private static ?self $instance = null;
	private ?array $overrides = null;

	public static function instance(): self {
		if ( null === self::$instance ) self::$instance = new self();
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'user_has_cap', [ $this, 'grant' ], 10, 4 );
		add_action( 'admin_init', [ $this, 'register_setting' ] );
		add_action( 'citekit_settings_cards', [ $this, 'render_card' ], 5 );
		add_action( 'update_option_' . self::OPTION, [ $this, 'forget' ] );
		add_action( 'add_option_' . self::OPTION, [ $this, 'forget' ] );
	}

	/** What each permission is called and what it covers, in display order. */
	public static function permissions(): array {
		$t = [
			self::ADD_FOOTNOTES     => [ __( 'Add footnotes', 'citation-reference-manager' ), __( 'The Footnote button and the Footnotes block in the editor.', 'citation-reference-manager' ) ],
			self::ADD_TOOLTIPS      => [ __( 'Add tooltips', 'citation-reference-manager' ), __( 'The Tooltip button in the editor.', 'citation-reference-manager' ) ],
			self::CITE              => [ __( 'Cite sources', 'citation-reference-manager' ), __( 'The Cite button, Add source with DOI, ISBN and PubMed lookup, the Bibliography block and CiteBox.', 'citation-reference-manager' ) ],
			self::POST_STYLE        => [ __( 'Choose a post\'s citation style', 'citation-reference-manager' ), __( 'Give one post a citation style other than the site\'s.', 'citation-reference-manager' ) ],
			self::VIEW_LIBRARY      => [ __( 'Open the Reference Library', 'citation-reference-manager' ), __( 'See every reference and the posts that cite it. Editing a reference still follows the rule below.', 'citation-reference-manager' ) ],
			self::EDIT_REFS         => [ __( 'Edit and delete any reference', 'citation-reference-manager' ), __( 'Without this, someone can change or delete a reference only if they added it and can edit every post that cites it.', 'citation-reference-manager' ) ],
			self::MAINTAIN          => [ __( 'Check links, recount and clean up', 'citation-reference-manager' ), __( 'The Check links, Clean up and recount actions, which work across the whole library.', 'citation-reference-manager' ) ],
			self::IMPORT_EXPORT     => [ __( 'Import and export references', 'citation-reference-manager' ), __( 'BibTeX, RIS and CSL-JSON import and export.', 'citation-reference-manager' ) ],
			self::MANAGE_TAGS       => [ __( 'Manage tags', 'citation-reference-manager' ), __( 'Rename and delete tags on the Tags screen.', 'citation-reference-manager' ) ],
			self::USE_SETS          => [ __( 'Add Reference Sets to posts', 'citation-reference-manager' ), __( 'The Reference Set block.', 'citation-reference-manager' ) ],
			self::CREATE_SETS       => [ __( 'Create Reference Sets', 'citation-reference-manager' ), __( 'Make sets and edit or delete the ones they made.', 'citation-reference-manager' ) ],
			self::EDIT_SETS         => [ __( 'Edit and delete any Reference Set', 'citation-reference-manager' ), __( 'Change or delete sets that someone else made.', 'citation-reference-manager' ) ],
			self::USE_GLOSSARY      => [ __( 'Use the glossary in posts', 'citation-reference-manager' ), __( 'The Glossary block, and adding a tooltip\'s term to the glossary.', 'citation-reference-manager' ) ],
			self::EDIT_GLOSSARY     => [ __( 'Edit the glossary', 'citation-reference-manager' ), __( 'The Glossary screen: add, change and delete terms, import and export, and change a definition from a linked tooltip.', 'citation-reference-manager' ) ],
			self::GLOSSARY_SETTINGS => [ __( 'Glossary settings and usage', 'citation-reference-manager' ), __( 'Term pages, auto-linking and the other glossary settings, and where each term is used.', 'citation-reference-manager' ) ],
			self::EXTENSION         => [ __( 'Connect CiteKit integrations', 'citation-reference-manager' ), __( 'Connect the CiteKit browser extension or Google Docs Publisher to this site and transfer sources to the library.', 'citation-reference-manager' ) ],
			self::ARTICLE_SCHEMA    => [ __( 'Turn on article schema for a post', 'citation-reference-manager' ), __( 'The structured data switch in the post editor.', 'citation-reference-manager' ) ],
		];
		$out = [];
		foreach ( self::BASE as $perm => [ $base, $module, $pro ] ) {
			$out[ $perm ] = [ $t[ $perm ][0], $base, $module, $t[ $perm ][1], $pro ];
		}
		return $out;
	}

	/** Whether a permission can be used on this site: its module is on, and Premium is active if it needs it. */
	public static function available( string $perm ): bool {
		if ( ! isset( self::BASE[ $perm ] ) ) return false;
		[ , $module, $pro ] = self::BASE[ $perm ];
		return CiteKit_Modules::on( $module ) && ( ! $pro || CiteKit_Manager::licensed() );
	}

	private static function in_use( array $perm ): bool {
		return CiteKit_Modules::on( $perm[2] ) && ( empty( $perm[4] ) || CiteKit_Manager::licensed() );
	}

	/* ------------------------------------------------------------- Answering */

	/** Changes the site owner made: role => [ permission => true|false ]. */
	public function overrides(): array {
		if ( null === $this->overrides ) {
			$v = get_option( self::OPTION, [] );
			$this->overrides = is_array( $v ) ? $v : [];
		}
		return $this->overrides;
	}

	public function forget(): void {
		$this->overrides = null;
	}

	/** Whether a role has a permission. Roles that can manage options always do. */
	public function role_has( string $role, string $perm ): bool {
		if ( ! isset( self::BASE[ $perm ] ) ) return false;
		$obj = get_role( $role );
		if ( ! $obj ) return false;
		if ( ! empty( $obj->capabilities['manage_options'] ) ) return true;
		$o = $this->overrides();
		if ( isset( $o[ $role ][ $perm ] ) ) return (bool) $o[ $role ][ $perm ];
		return ! empty( $obj->capabilities[ self::BASE[ $perm ][0] ] );
	}

	/** The default for a role, before any change made under Settings. */
	public function role_default( string $role, string $perm ): bool {
		$obj = get_role( $role );
		return $obj && isset( self::BASE[ $perm ] ) && ( ! empty( $obj->capabilities['manage_options'] ) || ! empty( $obj->capabilities[ self::BASE[ $perm ][0] ] ) );
	}

	/**
	 * user_has_cap: answers CiteKit permissions from the user's roles. A user with no role but
	 * capabilities of their own gets a permission when they have its matching capability.
	 */
	public function grant( $allcaps, $caps, $args, $user ) {
		if ( ! is_array( $allcaps ) || ! is_array( $caps ) ) return $allcaps;
		foreach ( $caps as $cap ) {
			if ( ! is_string( $cap ) || ! isset( self::BASE[ $cap ] ) ) continue;
			$allcaps[ $cap ] = $this->user_has( $allcaps, $user, $cap, self::BASE[ $cap ][0] );
		}
		return $allcaps;
	}

	private function user_has( array $allcaps, $user, string $perm, string $base ): bool {
		if ( ! empty( $allcaps['manage_options'] ) ) return true;
		$roles = ( $user instanceof WP_User ) ? (array) $user->roles : [];
		if ( ! $roles ) return ! empty( $allcaps[ $base ] );
		foreach ( $roles as $role ) {
			if ( $this->role_has( (string) $role, $perm ) ) return true;
		}
		return false;
	}

	/* -------------------------------------------------------------- Settings */

	/** Roles shown in the grid: every role that can write posts. */
	public static function roles(): array {
		$out = [];
		if ( ! function_exists( 'wp_roles' ) ) return $out;
		foreach ( wp_roles()->roles as $slug => $r ) {
			$caps = (array) ( $r['capabilities'] ?? [] );
			if ( empty( $caps['edit_posts'] ) && empty( $caps['manage_options'] ) ) continue;
			$out[ (string) $slug ] = [
				'name'  => translate_user_role( (string) ( $r['name'] ?? $slug ) ),
				'admin' => ! empty( $caps['manage_options'] ),
			];
		}
		// Most capable first, as WordPress lists them.
		uasort( $out, static fn( $a, $b ) => (int) $b['admin'] <=> (int) $a['admin'] );
		return $out;
	}

	public function register_setting(): void {
		register_setting( 'citekit_settings', self::OPTION, [
			'type'              => 'array',
			'sanitize_callback' => [ $this, 'sanitize' ],
			'default'           => [],
		] );
	}

	/**
	 * Keeps only the choices that differ from each role's default, so a role keeps following
	 * its WordPress capabilities until someone changes it here. Permissions not shown on the
	 * form (their module is off) keep what they had.
	 */
	public function sanitize( $input ): array {
		$keep = $this->overrides();
		if ( ! current_user_can( 'manage_options' ) ) return $keep;
		$input = is_array( $input ) ? $input : [];
		$shown = array_map( 'sanitize_key', (array) ( $input['_perms'] ?? [] ) );
		$perms = self::permissions();
		$reset = ! empty( $input['_reset'] );

		$out = [];
		foreach ( self::roles() as $role => $info ) {
			if ( $info['admin'] ) continue;
			foreach ( array_keys( $perms ) as $perm ) {
				if ( in_array( $perm, $shown, true ) ) {
					if ( $reset ) continue;
					$on = ! empty( $input[ $role ][ $perm ] );
				} elseif ( isset( $keep[ $role ][ $perm ] ) ) {
					$on = (bool) $keep[ $role ][ $perm ];
				} else {
					continue;
				}
				if ( $on !== $this->role_default( $role, $perm ) ) $out[ $role ][ $perm ] = $on;
			}
		}
		return $out;
	}

	public function render_card(): void {
		$perms = array_filter( self::permissions(), [ self::class, 'in_use' ] );
		if ( ! $perms ) return;
		$roles   = self::roles();
		$name    = self::OPTION;
		$changed = (bool) $this->overrides();
		$cols    = 1 + count( array_filter( $roles, static fn( $r ) => ! $r['admin'] ) );
		$modules = CiteKit_Modules::definitions();
		$group   = '';
		?>
		<div class="ck-settings-card ck-roles-card" id="ck-settings-roles">
			<div class="ck-settings-card-header">
				<div class="ck-settings-card-title"><?php esc_html_e( 'Roles and permissions', 'citation-reference-manager' ); ?></div>
				<div class="ck-settings-card-desc"><?php esc_html_e( 'What each role can do in each CiteKit module. Administrators can always do everything, so they are not listed. Modules that are switched off are left out.', 'citation-reference-manager' ); ?></div>
			</div>
			<div class="ck-settings-card-body">
				<?php foreach ( array_keys( $perms ) as $perm ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $name . '[_perms][]' ); ?>" value="<?php echo esc_attr( $perm ); ?>">
				<?php endforeach; ?>
				<div class="ck-roles-scroll">
				<table class="ck-roles-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Permission', 'citation-reference-manager' ); ?></th>
							<?php foreach ( $roles as $role => $info ) : if ( $info['admin'] ) continue; ?>
								<th scope="col"><?php echo esc_html( $info['name'] ); ?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $perms as $perm => [ $label, , $module, $help ] ) : ?>
						<?php if ( $module !== $group ) : $group = $module; ?>
							<tr class="ck-roles-group"><th scope="rowgroup" colspan="<?php echo (int) $cols; ?>"><?php echo esc_html( $modules[ $module ]['name'] ?? ucfirst( $module ) ); ?></th></tr>
						<?php endif; ?>
						<tr>
							<th scope="row">
								<span class="ck-roles-label"><?php echo esc_html( $label ); ?></span>
								<span class="ck-roles-help"><?php echo esc_html( $help ); ?></span>
							</th>
							<?php foreach ( $roles as $role => $info ) : if ( $info['admin'] ) continue; ?>
								<td>
									<label class="ck-roles-check">
										<input type="checkbox" name="<?php echo esc_attr( $name . '[' . $role . '][' . $perm . ']' ); ?>" value="1" <?php checked( $this->role_has( $role, $perm ) ); ?>>
										<span class="screen-reader-text"><?php echo esc_html( $info['name'] . ': ' . $label ); ?></span>
									</label>
								</td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<?php if ( $changed ) : ?>
					<label class="ck-roles-reset">
						<input type="checkbox" name="<?php echo esc_attr( $name . '[_reset]' ); ?>" value="1">
						<?php esc_html_e( 'Put every role back to its default when I save', 'citation-reference-manager' ); ?>
					</label>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
