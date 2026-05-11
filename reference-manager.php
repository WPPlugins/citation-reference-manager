<?php
/**
 * Plugin Name:       CiteKit – Footnotes, Citations, Bibliography & References Manager
 * Plugin URI:        https://citekit.com
 * Description:       Manage references and sources in one place, with inline citations, footnotes, tooltip notes, and auto-generated bibliographies (APA, MLA, Chicago, Harvard, IEEE).
 * Version:           3.1.0
 * Author:            writerspress
 * Author URI:        https://profiles.wordpress.org/writerspress/
 * Requires PHP:      7.4
 * Text Domain:       citation-reference-manager
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Manager {

	private const TABLE  = 'citekit_citations';
	private const STYLES = [ 'apa', 'mla', 'chicago-ad', 'chicago-nb', 'harvard', 'ieee' ];

	private string $url;
	private string $dir;
	private static ?self $instance = null;

	/**
	 * Per-post footnote collection.
	 * Keyed by post ID; each entry is an ordered array of footnote text.
	 * Populated by [footnote] shortcode, consumed by [footnotes] renderer.
	 */
	private array $footnotes = [];

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->url = plugin_dir_url( __FILE__ );
		$this->dir = plugin_dir_path( __FILE__ );

		add_action( 'wp_enqueue_scripts',    [ $this, 'enqueue_front' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin' ] );

		register_activation_hook(   __FILE__, [ $this, 'activate' ] );

		add_action( 'save_post',      [ $this, 'process_post' ], 10, 3 );
		add_action( 'add_meta_boxes', [ $this, 'add_meta_box' ] );
		add_action( 'save_post',      [ $this, 'save_meta_box' ], 50 );

		add_action( 'delete_post',    [ $this, 'on_post_deleted' ] );
		add_action( 'trash_post',     [ $this, 'on_post_deleted' ] );
		add_action( 'untrash_post',   [ $this, 'on_post_untrashed' ] );

		add_action( 'wp_ajax_citekit_used_in',          [ $this, 'ajax_used_in'          ] );
		add_action( 'wp_ajax_citekit_check_links',      [ $this, 'ajax_check_links'      ] );
		add_action( 'wp_ajax_citekit_add_reference',    [ $this, 'ajax_add_reference'    ] );
		add_action( 'wp_ajax_citekit_delete_reference',    [ $this, 'ajax_delete_reference'    ] );
		add_action( 'wp_ajax_citekit_remove_from_post',    [ $this, 'ajax_remove_from_post'    ] );
		add_action( 'wp_ajax_citekit_check_links_batch',   [ $this, 'ajax_check_links_batch'   ] );
		add_action( 'wp_ajax_citekit_recalculate_counts',  [ $this, 'ajax_recalculate_counts'  ] );

		add_action( 'admin_post_citekit_create_example_post', [ $this, 'create_example_post' ] );
		
		add_action( 'wp_ajax_citekit_remove_cite', [ $this, 'ajax_remove_cite' ] );
		add_action( 'wp_ajax_citekit_save_row',    [ $this, 'ajax_save_row'    ] );
		add_action( 'wp_ajax_citekit_save_citation', [ $this, 'ajax_save_citation' ] );
		add_action( 'wp_ajax_citekit_get_citation',  [ $this, 'ajax_get_citation'  ] );

		add_action( 'admin_init', [ $this, 'activation_redirect' ] );
		
		
		add_action( 'admin_menu',    [ $this, 'add_library_menu'   ] );
		add_action( 'admin_init',    [ $this, 'register_settings'  ] );
		add_action( 'admin_init',    [ $this, 'maybe_upgrade_db'   ] );

		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [ $this, 'plugin_action_links' ] );

		add_shortcode( 'cite',         [ $this, 'sc_cite'         ] );
		add_shortcode( 'tooltip',      [ $this, 'sc_tooltip'      ] );
		add_shortcode( 'footnote',     [ $this, 'sc_footnote'     ] );
		add_shortcode( 'footnotes',    [ $this, 'sc_footnotes'    ] );
		add_shortcode( 'bibliography', [ $this, 'sc_bibliography' ] );
	}


	public function plugin_action_links( array $links ): array {
		$custom = [
			'<a href="' . admin_url( 'admin.php?page=citekit-getting-started' ) . '">Getting Started</a>',
			'<a href="' . admin_url( 'admin.php?page=citekit-settings' ) . '">Settings</a>',
		];
		return array_merge( $custom, $links );
	}


	private const DB_VERSION = '2.2';

	public function activate(): void {
		$this->maybe_upgrade_db();
    	add_option( 'citekit_do_activation_redirect', true );
	}

	public function activation_redirect(): void {
    if ( ! get_option( 'citekit_do_activation_redirect' ) ) {
        return;
    }
    delete_option( 'citekit_do_activation_redirect' );
    if ( isset( $_GET['activate-multi'] ) ) {
        return;
    }
    wp_safe_redirect( admin_url( 'admin.php?page=citekit-getting-started' ) );
    exit;
}
	
	
	public function maybe_upgrade_db(): void {
		if ( get_option( 'citekit_db_version' ) === self::DB_VERSION ) return;
		$this->create_table();
		update_option( 'citekit_db_version', self::DB_VERSION );
	}

	public function create_table(): void {
		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;

		$sql = "CREATE TABLE `$t` (
			uuid            CHAR(36)      PRIMARY KEY,
			author          VARCHAR(255)  DEFAULT '',
			title           TEXT,
			year            VARCHAR(10)   DEFAULT '',
			url             TEXT,
			link_status     VARCHAR(10)   DEFAULT '',
			link_checked_at DATETIME      DEFAULT NULL,
			post_count      SMALLINT      NOT NULL DEFAULT 0
		) {$wpdb->get_charset_collate()};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) );
		if ( ! $table_exists ) return;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$cols = $wpdb->get_col( "SHOW COLUMNS FROM `$t`" );
		if ( ! in_array( 'link_status', $cols, true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE `$t` ADD COLUMN link_status VARCHAR(10) DEFAULT ''" );
		}
		if ( ! in_array( 'link_checked_at', $cols, true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE `$t` ADD COLUMN link_checked_at DATETIME DEFAULT NULL" );
		}
		if ( ! in_array( 'post_count', $cols, true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE `$t` ADD COLUMN post_count SMALLINT NOT NULL DEFAULT 0" );
			$this->recalculate_all_post_counts();
		}
	}

	private function recalculate_all_post_counts(): void {
		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;

		// First: discover any UUIDs in post content not yet in the table
		// This catches token spans inserted via the block editor before post save
		$posts = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT ID, post_content FROM {$wpdb->posts}
			  WHERE post_status NOT IN('trash','auto-draft','inherit')
			    AND post_type IN('post','page')
			    AND ( post_content LIKE '%[cite %'
			       OR post_content LIKE '%ck-cite-token%'
			       OR post_content LIKE '%\"citationId\":%' )",
			ARRAY_A
		);
		foreach ( $posts as $p ) {
			$ids = $this->extract_ids( $p['post_content'] );
			foreach ( $ids as $uuid ) {
				$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"INSERT IGNORE INTO `$t` (uuid) VALUES (%s)", $uuid
				) );
			}
		}

		// Then: recalculate counts for all rows
		$uuids = $wpdb->get_col( "SELECT uuid FROM `$t`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $uuids as $uuid ) {
			$sc_like    = '%[cite id="' . $wpdb->esc_like( $uuid ) . '"%';
			$block_like = '%"citationId":"' . $wpdb->esc_like( $uuid ) . '"%';
			$token_like = '%data-id="' . $wpdb->esc_like( $uuid ) . '"%';
			$count = (int) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				"SELECT COUNT(DISTINCT ID) FROM {$wpdb->posts}
				  WHERE post_status NOT IN('trash','auto-draft','inherit')
				    AND post_type IN('post','page')
				    AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s )",
				$sc_like, $block_like, $token_like
			) );
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$t, [ 'post_count' => $count ], [ 'uuid' => $uuid ], [ '%d' ], [ '%s' ]
			);
		}
	}


	/**
	 * When a post is deleted or trashed, recalculate post_count for every
	 * citation that appeared in it, then remove any that reach zero.
	 */
	public function on_post_deleted( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post ) return;

		$ids = $this->extract_ids( $post->post_content );
		if ( ! $ids ) return;

		foreach ( $ids as $uuid ) {
			$this->update_post_count( $uuid );
		}

		// Daily cleanup will prune zero-count rows; run a quick inline prune too
		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;
		foreach ( $ids as $uuid ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT post_count FROM `$t` WHERE uuid=%s", $uuid ) );
			if ( $count === 0 ) {
				$wpdb->delete( $t, [ 'uuid' => $uuid ], [ '%s' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			}
		}
	}

	/**
	 * When a post is restored from trash, recalculate counts for its citations.
	 * The post content isn't accessible yet at untrash_post time, so we re-insert
	 * any missing rows and refresh counts after WP restores the post.
	 */
	public function on_post_untrashed( int $post_id ): void {
		// Runs after the post status is restored, so get_post() returns the live post.
		$post = get_post( $post_id );
		if ( ! $post ) return;

		$ids = $this->extract_ids( $post->post_content );
		if ( ! $ids ) return;

		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;
		foreach ( $ids as $uuid ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `$t` (uuid) VALUES (%s)", $uuid ) );
			$this->update_post_count( $uuid );
		}
	}

	/**
	 * AJAX: full recalculation of all post_count values.
	 * Triggered from the library toolbar for manual reconciliation.
	 */
	public function ajax_recalculate_counts(): void {
		check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

		$this->recalculate_all_post_counts();

		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;

		// Return updated counts so the JS can refresh badges without a page reload
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT uuid, post_count FROM `$t`", ARRAY_A );
		$map  = [];
		$unused_count = 0;
		foreach ( $rows as $row ) {
			$map[ $row['uuid'] ] = (int) $row['post_count'];
			if ( (int) $row['post_count'] === 0 ) $unused_count++;
		}

		$total = count( $rows );
		$posts_with_cites = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT COUNT(DISTINCT ID) FROM {$wpdb->posts}
			  WHERE post_status='publish'
			    AND ( post_content LIKE '%[cite %'
			       OR post_content LIKE '%wp:citekit/cite%'
			       OR post_content LIKE '%ck-cite-token%' )"
		);

		wp_send_json_success( [
			'counts'           => $map,
			'total'            => $total,
			'posts_with_cites' => $posts_with_cites,
			'unused'           => $unused_count,
		] );
	}

	// ─────────────────────────────────────────────────────────────────────────
	// ENQUEUE
	// ─────────────────────────────────────────────────────────────────────────

	public function enqueue_front(): void {
		wp_enqueue_style(  'citekit-tooltip', $this->url . 'assets/css/tooltip.css', [], filemtime( $this->dir . 'assets/css/tooltip.css' ) );
		wp_enqueue_script( 'citekit-tooltip', $this->url . 'assets/js/tooltip.js',   [ 'jquery' ], filemtime( $this->dir . 'assets/js/tooltip.js' ), true );
	}

	public function enqueue_admin( string $hook ): void {
		$is_library         = str_contains( $hook, 'citekit-library' );
		$is_getting_started = str_contains( $hook, 'citekit-getting-started' );
		$is_editor          = in_array( $hook, [ 'post.php', 'post-new.php' ], true );

		if ( ! $is_library && ! $is_editor && ! $is_getting_started ) return;

		// ── Shared admin CSS + metabox JS (all three contexts) ────────────────
		wp_enqueue_style(
			'citekit-admin',
			$this->url . 'assets/css/src.css',
			[],
			filemtime( $this->dir . 'assets/css/src.css' )
		);
		wp_enqueue_script(
			'citekit-admin',
			$this->url . 'assets/js/src.js',
			[ 'jquery' ],
			filemtime( $this->dir . 'assets/js/src.js' ),
			true
		);

		$post_id = 0;
		if ( $is_editor ) {
			$post = get_post();
			if ( $post instanceof WP_Post ) $post_id = $post->ID;
		}

		// ── Getting Started: dedicated CSS + slideshow JS ─────────────────────
		if ( $is_getting_started ) {
			wp_enqueue_style(
				'citekit-getting-started',
				$this->url . 'assets/css/getting-started.css',
				[ 'citekit-admin' ],
				filemtime( $this->dir . 'assets/css/getting-started.css' )
			);
			wp_enqueue_script(
				'citekit-getting-started',
				$this->url . 'assets/js/getting-started.js',
				[],
				filemtime( $this->dir . 'assets/js/getting-started.js' ),
				true
			);
		}

		// ── Library page: library JS (needs existingIds passed via localize) ──
		if ( $is_library ) {
			global $wpdb;
			$existing_ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT uuid FROM `{$wpdb->prefix}citekit_citations`"
			) ?: [];

			wp_enqueue_script(
				'citekit-library',
				$this->url . 'assets/js/library.js',
				[ 'jquery', 'citekit-admin' ],
				filemtime( $this->dir . 'assets/js/library.js' ),
				true
			);

			wp_localize_script( 'citekit-library', 'citekitAjax', [
				'ajax_url'          => admin_url( 'admin-ajax.php' ),
				'nonce'             => wp_create_nonce( 'citekit_lib_nonce' ),
				'nonce_box'         => wp_create_nonce( 'citekit_box_nonce' ),
				'citekit_lib_nonce' => wp_create_nonce( 'citekit_lib_nonce' ),
				'citekit_box_nonce' => wp_create_nonce( 'citekit_box_nonce' ),
				'post_id'           => 0,
				'existingIds'       => $existing_ids,
			] );
			return; // localize already done — skip the shared localize below
		}

		// ── Shared localize for editor + getting-started ──────────────────────
		wp_localize_script( 'citekit-admin', 'citekitAjax', [
			'ajax_url'          => admin_url( 'admin-ajax.php' ),
			'nonce'             => wp_create_nonce( 'citekit_lib_nonce' ),
			'nonce_box'         => wp_create_nonce( 'citekit_box_nonce' ),
			'citekit_lib_nonce' => wp_create_nonce( 'citekit_lib_nonce' ),
			'citekit_box_nonce' => wp_create_nonce( 'citekit_box_nonce' ),
			'post_id'           => $post_id,
			'existingIds'       => [],
		] );
	}

	// ─────────────────────────────────────────────────────────────────────────
	// POST PROCESSING
	// ─────────────────────────────────────────────────────────────────────────

	public function process_post( int $post_id, WP_Post $post, bool $update ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) return;

		$changed  = false;

		// Assign UUIDs to bare [cite] shortcodes (no id attribute)
		$new_html = preg_replace_callback(
			'/\[cite(?![^]]*id=)([^]]*)\]/i',
			function( $m ) use ( &$changed ) {
				$changed = true;
				return '[cite id="' . wp_generate_uuid4() . '"' . $m[1] . ']';
			},
			$post->post_content
		);

		// Assign UUIDs to citekit/cite blocks with no citationId
		$new_html = preg_replace_callback(
			'/<!--\s*wp:citekit\/cite\s+(\{[^}]*\})\s*\/-->/i',
			function( $m ) use ( &$changed ) {
				$attrs = json_decode( $m[1], true );
				if ( empty( $attrs['citationId'] ) ) {
					$attrs['citationId'] = wp_generate_uuid4();
					$changed = true;
					return '<!-- wp:citekit/cite ' . wp_json_encode( $attrs ) . ' /-->';
				}
				return $m[0];
			},
			$new_html
		);

		if ( $changed ) {
			remove_action( 'save_post', [ $this, __FUNCTION__ ], 10 );
			wp_update_post( [ 'ID' => $post_id, 'post_content' => $new_html ] );
			add_action( 'save_post', [ $this, __FUNCTION__ ], 10, 3 );
		}

		global $wpdb;
		$t   = $wpdb->prefix . self::TABLE;
		$now = $this->extract_ids( $new_html );

		$all_affected = array_unique( array_merge(
			$now,
			$this->extract_ids( $post->post_content )
		) );

		foreach ( $now as $u ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `$t` (uuid) VALUES (%s)", $u ) );
		}

		foreach ( $all_affected as $u ) {
			$this->update_post_count( $u );
			if ( ! in_array( $u, $now, true ) ) {
				$count = (int) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT post_count FROM `$t` WHERE uuid=%s", $u ) );
				if ( $count === 0 ) {
					$wpdb->delete( $t, [ 'uuid' => $u ], [ '%s' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				}
			}
		}
	}

	// ─────────────────────────────────────────────────────────────────────────
	// METABOX
	// ─────────────────────────────────────────────────────────────────────────

	public function add_meta_box(): void {
		add_meta_box( 'citekit_citations', 'CiteBox', [ $this, 'render_meta_box' ], [ 'post', 'page' ] );
	}

	public function render_meta_box( WP_Post $post ): void {
		$ids = $this->extract_ids( $post->post_content );
		if ( ! $ids ) {
			echo '<p>No <code>[cite]</code> shortcodes found in this post.</p>';
			return;
		}

		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;
		wp_nonce_field( 'citekit_box_nonce', 'citekit_box_nonce' );

		echo '<table class="widefat striped citebox">
			<thead><tr>
				<th style="width:100px">ID</th>
				<th>Author</th><th>Title</th>
				<th style="width:80px">Year</th><th>URL</th>
				<th style="width:90px">Actions</th>
			</tr></thead><tbody>';

		foreach ( $ids as $u ) {
			$r = $wpdb->get_row( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM `$t` WHERE uuid=%s", $u ) )
			     ?: (object)[ 'author' => '', 'title' => '', 'year' => '', 'url' => '' ];

			$short = strlen( $u ) > 13 ? substr( $u, 0, 8 ) . '…' : $u;

			printf(
				'<tr class="citebox" data-uuid="%1$s">
				   <td><span class="ck-ref-id" title="%1$s">%6$s</span></td>
				   <td><input name="ck_author[%1$s]" value="%2$s" class="regular-text"></td>
				   <td><input name="ck_title[%1$s]"  value="%3$s" class="regular-text"></td>
				   <td><input name="ck_year[%1$s]"   value="%4$s" style="width:70px"></td>
				   <td><input name="ck_url[%1$s]"    value="%5$s" class="regular-text"></td>
				   <td><button type="button" class="button ck-remove" data-uuid="%1$s">Remove</button></td>
				 </tr>',
				esc_attr( $u ), esc_attr( $r->author ), esc_attr( $r->title ),
				esc_attr( $r->year ), esc_attr( $r->url ), esc_html( $short )
			);
		}

		echo '</tbody></table>';
	}

	public function save_meta_box( int $post_id ): void {
		if (
			empty( $_POST['citekit_box_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['citekit_box_nonce'] ) ), 'citekit_box_nonce' ) ||
			! current_user_can( 'edit_post', $post_id )
		) { return; }

		$authors = isset( $_POST['ck_author'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_author'] ) ) : [];
		$titles  = isset( $_POST['ck_title']  ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_title']  ) ) : [];
		$years   = isset( $_POST['ck_year']   ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_year']   ) ) : [];
		$urls    = isset( $_POST['ck_url']    ) ? array_map( 'esc_url_raw',         wp_unslash( $_POST['ck_url']    ) ) : [];

		global $wpdb;
		$t    = $wpdb->prefix . self::TABLE;
		$post = get_post( $post_id );
		$ids  = $this->extract_ids( $post->post_content );

		foreach ( $ids as $u ) {
			$author = sanitize_text_field( $authors[ $u ] ?? '' );
			$title  = sanitize_text_field( $titles[ $u ]  ?? '' );
			$year   = sanitize_text_field( $years[ $u ]   ?? '' );
			$url    = esc_url_raw(         $urls[ $u ]    ?? '' );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare(
				"INSERT INTO `$t` (uuid, author, title, year, url)
				 VALUES (%s, %s, %s, %s, %s)
				 ON DUPLICATE KEY UPDATE
				   author = IF(%s != '', %s, author),
				   title  = IF(%s != '', %s, title),
				   year   = IF(%s != '', %s, year),
				   url    = IF(%s != '', %s, url)",
				$u, $author, $title, $year, $url,
				$author, $author,
				$title,  $title,
				$year,   $year,
				$url,    $url
			) );
		}
	}

	// ─────────────────────────────────────────────────────────────────────────
	// AJAX — post editor
	// ─────────────────────────────────────────────────────────────────────────

	public function ajax_remove_cite(): void {
		check_ajax_referer( 'citekit_box_nonce', 'nonce' );
		$post_id = intval( $_POST['post_id'] ?? 0 );
		if ( ! current_user_can( 'edit_post', $post_id ) ) wp_send_json_error();

		$uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
		if ( ! $uuid ) wp_send_json_error();

		$post = get_post( $post_id );
		$new  = preg_replace(
			'/\[cite\s+id="' . preg_quote( $uuid, '/' ) . '"[^\]]*]/i',
			'', $post->post_content, -1, $sc_hits
		);
		$new  = preg_replace(
			'/<!--\s*wp:citekit\/cite\s+\{[^}]*"citationId"\s*:\s*"' . preg_quote( $uuid, '/' ) . '"[^}]*\}\s*\/-->/i',
			'', $new, -1, $block_hits
		);
		$hits = $sc_hits + $block_hits;

		if ( $hits ) {
			wp_update_post( [ 'ID' => $post_id, 'post_content' => $new ] );
			clean_post_cache( $post_id );
		}

		$this->update_post_count( $uuid );
		global $wpdb;
		$count = (int) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT post_count FROM `{$wpdb->prefix}" . self::TABLE . "` WHERE uuid=%s", $uuid ) );
		if ( $count === 0 ) {
			$wpdb->delete( $wpdb->prefix . self::TABLE, [ 'uuid' => $uuid ], [ '%s' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}

		wp_send_json_success();
	}

	public function ajax_save_row(): void {
		check_ajax_referer( 'citekit_box_nonce', 'nonce' );
		$post_id = intval( $_POST['post_id'] ?? 0 );
		if ( ! current_user_can( 'edit_post', $post_id ) ) wp_send_json_error();

		$uuid  = sanitize_text_field( wp_unslash( $_POST['uuid']  ?? '' ) );
		$field = sanitize_key(        wp_unslash( $_POST['field'] ?? '' ) );
		$val   = $field === 'url'
		       ? esc_url_raw(         wp_unslash( $_POST['value'] ?? '' ) )
		       : sanitize_text_field( wp_unslash( $_POST['value'] ?? '' ) );

		if ( ! $uuid || ! in_array( $field, [ 'author', 'title', 'year', 'url' ], true ) ) wp_send_json_error();

		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$t,
			[ $field => $val ],
			[ 'uuid' => $uuid ],
			[ '%s' ],
			[ '%s' ]
		);

		wp_send_json_success();
	}

	/**
	 * Block editor: fetch citation metadata by UUID for click-to-edit.
	 */
	public function ajax_get_citation(): void {
		check_ajax_referer( 'citekit_box_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error();

		$uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
		if ( ! $uuid ) wp_send_json_error( 'Missing UUID.' );

		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;
		$row = $wpdb->get_row( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT uuid, author, title, year, url FROM `$t` WHERE uuid = %s",
			$uuid
		), ARRAY_A );

		if ( ! $row ) {
			wp_send_json_success( [ 'author' => '', 'title' => '', 'year' => '', 'url' => '' ] );
			return;
		}

		wp_send_json_success( [
			'author' => $row['author'] ?? '',
			'title'  => $row['title']  ?? '',
			'year'   => $row['year']   ?? '',
			'url'    => $row['url']    ?? '',
		] );
	}

	/**
	 * Block editor: save all citation metadata at insert time.
	 * Uses INSERT ... ON DUPLICATE KEY UPDATE so it works whether the
	 * row already exists (re-editing) or is brand new.
	 */
	public function ajax_save_citation(): void {
		check_ajax_referer( 'citekit_box_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error();

		$uuid   = sanitize_text_field( wp_unslash( $_POST['uuid']   ?? '' ) );
		$author = sanitize_text_field( wp_unslash( $_POST['author'] ?? '' ) );
		$title  = sanitize_text_field( wp_unslash( $_POST['title']  ?? '' ) );
		$year   = sanitize_text_field( wp_unslash( $_POST['year']   ?? '' ) );
		$url    = esc_url_raw(         wp_unslash( $_POST['url']    ?? '' ) );

		if ( ! $uuid ) wp_send_json_error( 'Missing UUID.' );

		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;
		$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"INSERT INTO `$t` (uuid, author, title, year, url)
			 VALUES (%s, %s, %s, %s, %s)
			 ON DUPLICATE KEY UPDATE
			   author = IF(%s != '', %s, author),
			   title  = IF(%s != '', %s, title),
			   year   = IF(%s != '', %s, year),
			   url    = IF(%s != '', %s, url)",
			$uuid, $author, $title, $year, $url,
			$author, $author,
			$title,  $title,
			$year,   $year,
			$url,    $url
		) );

		wp_send_json_success();
	}

	// ─────────────────────────────────────────────────────────────────────────
	// AJAX — library page
	// ─────────────────────────────────────────────────────────────────────────

	public function ajax_used_in(): void {
		check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

		$uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
		if ( ! $uuid ) wp_send_json_error();

		global $wpdb;
		$sc_like    = '%[cite id="' . $wpdb->esc_like( $uuid ) . '"%';
		$block_like = '%"citationId":"' . $wpdb->esc_like( $uuid ) . '"%';
		$token_like = '%data-id="' . $wpdb->esc_like( $uuid ) . '"%';
		$posts = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT ID, post_title, post_status FROM {$wpdb->posts}
			  WHERE post_status NOT IN('trash','auto-draft','inherit')
			    AND post_type IN('post','page')
			    AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s )
			  ORDER BY post_title LIMIT 50",
			$sc_like, $block_like, $token_like
		) );

		wp_send_json_success( array_map( fn( $p ) => [
			'id'     => $p->ID,
			'title'  => $p->post_title ?: '(Untitled)',
			'status' => $p->post_status,
			'url'    => get_edit_post_link( $p->ID, 'raw' ),
		], $posts ) );
	}

	public function ajax_add_reference(): void {
		check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

		$uuid   = sanitize_text_field( wp_unslash( $_POST['uuid']   ?? '' ) );
		$title  = sanitize_text_field( wp_unslash( $_POST['title']  ?? '' ) );
		$author = sanitize_text_field( wp_unslash( $_POST['author'] ?? '' ) );
		$year   = sanitize_text_field( wp_unslash( $_POST['year']   ?? '' ) );
		$url    = esc_url_raw(         wp_unslash( $_POST['url']    ?? '' ) );

		if ( ! $uuid || ! $title ) wp_send_json_error( 'Missing required fields.' );

		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;

		$exists = $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT uuid FROM `$t` WHERE uuid=%s LIMIT 1", $uuid ) );
		if ( $exists ) wp_send_json_error( 'ID already in use.' );

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$t, [
			'uuid'   => $uuid,
			'title'  => $title,
			'author' => $author,
			'year'   => $year,
			'url'    => $url,
		], [ '%s', '%s', '%s', '%s', '%s' ] );

		wp_send_json_success( [ 'uuid' => $uuid ] );
	}

	public function ajax_delete_reference(): void {
		check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

		$uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
		if ( ! $uuid ) wp_send_json_error( 'Missing UUID.' );

		if ( $this->uuid_in_use( $uuid ) ) {
			wp_send_json_error( 'Reference is still used in one or more posts.' );
		}

		global $wpdb;
		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prefix . self::TABLE,
			[ 'uuid' => $uuid ],
			[ '%s' ]
		);

		wp_send_json_success();
	}

public function create_example_post(): void {
    check_admin_referer( 'citekit_create_example_post' );
    if ( ! current_user_can( 'publish_posts' ) ) {
        wp_die( esc_html__( 'Sorry, you do not have permission to do this.', 'citation-reference-manager' ) );
    }

    $uuid_who   = wp_generate_uuid4();
    $uuid_smith = wp_generate_uuid4();

    $content  = "This is an example post created by CiteKit to demonstrate citations, bibliographies, tooltips, and footnotes.\n\n";
    $content .= "According to a 2024 WHO report, global antibiotic resistance has reached a critical threshold[cite id=\"{$uuid_who}\"]. ";
    $content .= "A separate analysis by Smith et al.[cite id=\"{$uuid_smith}\"] corroborates these findings.\n\n";
    $content .= "The research uses [tooltip tip=\"PCR\"]Polymerase Chain Reaction[/tooltip] methods throughout. ";
    $content .= "Some findings remain contested.[footnote]See the supplementary materials for the full methodology debate.[/footnote]\n\n";
    $content .= "[bibliography title=\"References\"]\n\n";
    $content .= "[footnotes]";

    $post_id = wp_insert_post( [
        'post_title'   => 'CiteKit Example Post',
        'post_content' => $content,
        'post_status'  => 'draft',
        'post_type'    => 'post',
    ] );

    if ( ! $post_id || is_wp_error( $post_id ) ) {
        wp_safe_redirect( admin_url( 'admin.php?page=citekit-getting-started&citekit_error=example_failed' ) );
        exit;
    }

    global $wpdb;
    $table = $wpdb->prefix . self::TABLE;

    $wpdb->insert( $table, [
        'uuid'   => $uuid_who,
        'author' => 'World Health Organization',
        'title'  => 'Global Antimicrobial Resistance Report',
        'year'   => '2024',
        'url'    => 'https://www.who.int/',
    ] );

    $wpdb->insert( $table, [
        'uuid'   => $uuid_smith,
        'author' => 'Smith, J.',
        'title'  => 'Climate and Health',
        'year'   => '2023',
        'url'    => 'https://example.com/',
    ] );

    wp_safe_redirect( get_edit_post_link( $post_id, 'raw' ) );
    exit;
}	
	public function ajax_remove_from_post(): void {
		check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

		$uuid           = sanitize_text_field( wp_unslash( $_POST['uuid']           ?? '' ) );
		$post_id        = intval( $_POST['post_id']        ?? 0 );
		$remaining_uses = intval( $_POST['remaining_uses'] ?? -1 );

		if ( ! $uuid || ! $post_id ) wp_send_json_error( 'Missing parameters.' );
		if ( ! current_user_can( 'edit_post', $post_id ) ) wp_send_json_error( 'Permission denied.' );

		$post = get_post( $post_id );
		if ( ! $post ) wp_send_json_error( 'Post not found.' );

		$new = preg_replace(
			'/\[cite\s+id="' . preg_quote( $uuid, '/' ) . '"[^\]]*]/i',
			'', $post->post_content, -1, $sc_hits
		);
		$new = preg_replace(
			'/<!--\s*wp:citekit\/cite\s+\{[^}]*"citationId"\s*:\s*"' . preg_quote( $uuid, '/' ) . '"[^}]*\}\s*\/-->/i',
			'', $new, -1, $block_hits
		);
		$hits = $sc_hits + $block_hits;

		if ( $hits ) {
			wp_update_post( [ 'ID' => $post_id, 'post_content' => $new ] );
			clean_post_cache( $post_id );
		}

		if ( $remaining_uses > 0 ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"UPDATE `{$wpdb->prefix}" . self::TABLE . "` SET post_count = GREATEST(0, post_count - 1) WHERE uuid=%s",
				$uuid
			) );
			wp_send_json_success( [ 'deleted' => false ] );
		}

		$this->update_post_count( $uuid );
		global $wpdb;
		$count = (int) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT post_count FROM `{$wpdb->prefix}" . self::TABLE . "` WHERE uuid=%s", $uuid ) );

		if ( $count === 0 ) {
			$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prefix . self::TABLE,
				[ 'uuid' => $uuid ],
				[ '%s' ]
			);
			wp_send_json_success( [ 'deleted' => true ] );
		}

		wp_send_json_success( [ 'deleted' => false ] );
	}

	public function ajax_check_links_batch(): void {
		check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

		$uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
		$url  = wp_unslash( $_POST['url'] ?? '' );

		if ( ! $uuid || ! $url ) wp_send_json_error( 'Missing parameters.' );

		if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			$status = 'broken';
		} else {
			$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
			if ( ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
				$status = 'broken';
			} else {
				$response = wp_remote_head( $url, [
					'timeout'     => 8,
					'redirection' => 5,
					'user-agent'  => 'CiteKit-LinkCheck/2.0 (+https://citekit.com)',
					'sslverify'   => true,
				] );

				if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) >= 400 ) {
					$response = wp_remote_get( $url, [
						'timeout'     => 8,
						'redirection' => 5,
						'user-agent'  => 'CiteKit-LinkCheck/2.0 (+https://citekit.com)',
						'sslverify'   => true,
					] );
				}

				$code   = wp_remote_retrieve_response_code( $response );
				$status = ( ! is_wp_error( $response ) && $code >= 200 && $code < 400 ) ? 'live' : 'broken';
			}
		}

		$now = current_time( 'mysql' );
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prefix . self::TABLE,
			[ 'link_status' => $status, 'link_checked_at' => $now ],
			[ 'uuid' => $uuid ],
			[ '%s', '%s' ],
			[ '%s' ]
		);

		wp_send_json_success( [ 'uuid' => $uuid, 'status' => $status, 'checked_at' => $now ] );
	}

	public function ajax_check_links(): void {
		check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT uuid, url FROM `$t` WHERE url != '' AND url IS NOT NULL",
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			wp_send_json_success( [ 'results' => [], 'checked_at' => '' ] );
		}

		$result = [];
		$now    = current_time( 'mysql' );

		foreach ( $rows as $row ) {
			$uuid = $row['uuid'];
			$url  = $row['url'];

			if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
				$result[ $uuid ] = 'broken';
				continue;
			}

			$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
			if ( ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
				$result[ $uuid ] = 'broken';
				continue;
			}

			$response = wp_remote_head( $url, [
				'timeout'     => 8,
				'redirection' => 5,
				'user-agent'  => 'CiteKit-LinkCheck/2.0 (+https://citekit.com)',
				'sslverify'   => true,
			] );

			if ( is_wp_error( $response ) ) {
				$result[ $uuid ] = 'broken';
			} else {
				$code            = wp_remote_retrieve_response_code( $response );
				$result[ $uuid ] = ( $code >= 200 && $code < 400 ) ? 'live' : 'broken';
			}

			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$t,
				[ 'link_status' => $result[ $uuid ], 'link_checked_at' => $now ],
				[ 'uuid' => $uuid ],
				[ '%s', '%s' ],
				[ '%s' ]
			);
		}

		wp_send_json_success( [
			'results'    => $result,
			'checked_at' => $now,
		] );
	}


	public function add_library_menu(): void {
		add_menu_page(
			'Citation Library',
			'CiteKit Library',
			'manage_options',
			'citekit-library',
			[ $this, 'render_library_page' ],
			'dashicons-book-alt',
			25
		);

		add_submenu_page(
			'citekit-library',
			'Citation Library',
			'Library',
			'manage_options',
			'citekit-library',
			[ $this, 'render_library_page' ]
		);

		add_submenu_page(
			'citekit-library',
			'Getting Started – CiteKit',
			'Getting Started',
			'manage_options',
			'citekit-getting-started',
			[ $this, 'render_getting_started_page' ]
		);

		add_options_page(
			'CiteKit Settings',
			'CiteKit',
			'manage_options',
			'citekit-settings',
			[ $this, 'render_settings_page' ]
		);

		add_submenu_page(
			'citekit-library',
			'CiteKit Settings',
			'Settings',
			'manage_options',
			'citekit-settings',
			[ $this, 'render_settings_page' ]
		);
	}

	public function register_settings(): void {
		register_setting( 'citekit_settings', 'citekit_bib_style', [
			'type'              => 'string',
			'sanitize_callback' => function( $val ) {
				return in_array( $val, self::STYLES, true ) ? $val : 'apa';
			},
			'default' => 'apa',
		] );
		register_setting( 'citekit_settings', 'citekit_bib_title', [
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => 'Works Cited',
		] );
		register_setting( 'citekit_settings', 'citekit_delete_on_uninstall', [
			'type'              => 'boolean',
			'sanitize_callback' => function( $val ) { return $val ? '1' : '0'; },
			'default'           => '0',
		] );
	}

	public function render_settings_page(): void {
		$style = get_option( 'citekit_bib_style', 'apa' );
		$title = get_option( 'citekit_bib_title', 'Works Cited' );

		$style_labels = [
			'apa'        => 'APA 7th edition',
			'mla'        => 'MLA 9th edition',
			'chicago-ad' => 'Chicago (Author-Date)',
			'chicago-nb' => 'Chicago (Notes-Bibliography)',
			'harvard'    => 'Harvard',
			'ieee'       => 'IEEE',
		];
		?>
		<div class="ck-wrap">
			<div class="ck-page-header">
				<div class="ck-page-header-left">
					<h1 class="ck-page-title">Settings</h1>
				</div>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'citekit_settings' ); ?>

				<div class="ck-settings-grid">
					<div class="ck-settings-card">
						<div class="ck-settings-card-header">
							<div class="ck-settings-card-title">Bibliography</div>
							<div class="ck-settings-card-desc">Default citation style and heading used when <code>[bibliography]</code> is inserted without explicit attributes.</div>
						</div>
						<div class="ck-settings-card-body">
							<div class="ck-setting-row">
								<label class="ck-setting-label" for="citekit_bib_style">Citation style</label>
								<div class="ck-setting-control">
									<select name="citekit_bib_style" id="citekit_bib_style" class="ck-settings-select">
										<?php foreach ( $style_labels as $val => $label ) : ?>
											<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $style, $val ); ?>>
												<?php echo esc_html( $label ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									<p class="ck-setting-hint">Override per-post with <code>[bibliography style="mla"]</code></p>
								</div>
							</div>
							<div class="ck-setting-row">
								<label class="ck-setting-label" for="citekit_bib_title">Bibliography heading</label>
								<div class="ck-setting-control">
									<input type="text" name="citekit_bib_title" id="citekit_bib_title"
									       value="<?php echo esc_attr( $title ); ?>"
									       class="ck-settings-input"
									       placeholder="Works Cited">
									<p class="ck-setting-hint">Override per-post with <code>[bibliography title="References"]</code></p>
								</div>
							</div>
						</div>
					</div>
				</div>

				<div class="ck-settings-card" style="margin-top:16px">
					<div class="ck-settings-card-header">
						<div class="ck-settings-card-title">Data &amp; Privacy</div>
						<div class="ck-settings-card-desc">Control what happens to your citation data when the plugin is deleted.</div>
					</div>
					<div class="ck-settings-card-body">
						<div class="ck-setting-row">
							<label class="ck-setting-label">On uninstall</label>
							<div class="ck-setting-control">
								<label style="display:flex;align-items:center;gap:8px;cursor:pointer">
									<input type="checkbox" name="citekit_delete_on_uninstall" value="1"
										<?php checked( '1', get_option( 'citekit_delete_on_uninstall', '0' ) ); ?>>
									Delete all citation data when the plugin is uninstalled
								</label>
								<p class="ck-setting-hint" style="margin-top:6px">&#9888; When checked, uninstalling CiteKit permanently deletes the citations table and all stored metadata. Leave unchecked (default) to keep your data safe across reinstalls.</p>
							</div>
						</div>
					</div>
				</div>

				<div class="ck-settings-footer">
					<?php submit_button( 'Save settings', 'primary', 'submit', false, [ 'class' => 'ck-btn ck-btn-primary' ] ); ?>
				</div>
			</form>
		</div>
		<?php
	}



	public function render_getting_started_page(): void {
		?>

		<div class="ck-gs-wrap">
			<div class="ck-gs-hero">
				<div class="ck-gs-hero-left">
					<div class="ck-gs-hero-badge">
						<svg width="10" height="10" viewBox="0 0 16 16" fill="none"><path d="M8 1l1.8 4.1L14 6l-3 2.9.7 4.1L8 11l-3.7 2L5 8.9 2 6l4.2-.9L8 1z" fill="currentColor"/></svg>
						CiteKit · Getting Started
					</div>
					<h1>Professional citations, right inside WordPress.</h1>
					<p>Everything you need to add in-text citations, auto-formatted bibliographies, and hover tooltips to any post or page — without leaving the editor.</p>
					<div class="ck-gs-hero-links">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=citekit-library' ) ); ?>" class="ck-gs-hero-btn primary">
							<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M2 3h12M2 8h12M2 13h8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
							Open Library
						</a>
						<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=citekit_create_example_post' ), 'citekit_create_example_post' ) ); ?>" class="ck-gs-hero-btn primary">
							<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M2 4h12M2 8h8M2 12h10" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
							Create Example Post
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=citekit-settings' ) ); ?>" class="ck-gs-hero-btn ghost">
							<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="2.5" stroke="currentColor" stroke-width="1.5"/><path d="M8 1v2M8 13v2M1 8h2M13 8h2M3.1 3.1l1.4 1.4M11.5 11.5l1.4 1.4M3.1 12.9l1.4-1.4M11.5 4.5l1.4-1.4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
							Settings
						</a>
					</div>
				</div>
				<div class="ck-gs-hero-icon">📚</div>
			</div>

			<div class="ck-gs-section-title">Step-by-step walkthrough</div>
			<div class="ck-slideshow">
				<div class="ck-slides" id="ckSlides">

					<!-- Slide 1: Insert a citation -->
					<div class="ck-slide active" id="ck-slide-0">
						<div class="ck-slide-content">
							<div class="ck-slide-num">1</div>
							<h3>Insert an inline citation</h3>
							<p>Place <code>[cite]</code> anywhere in your post content — in the classic editor or block editor — right after the text you're supporting with a source. CiteKit automatically assigns a unique stable ID to each citation the moment the post is saved.</p>
							<p>You can also assign your own memorable ID, like <code>who-2024</code>, to make citations reusable and easy to identify across your site.</p>
							<div class="ck-slide-code">
								[cite]<br>
								[cite id="who-2024"]<br>
								[cite id="smith-climate-2023"]
							</div>
						</div>
						<div class="ck-slide-visual">
							<div class="ck-slide-visual-label">Preview</div>
							<div class="ck-mock-prose">
								According to a 2024 WHO report, global antibiotic resistance has reached a critical threshold<span class="ck-mock-cite">[2]</span>. A separate analysis by Smith et al.<span class="ck-mock-cite">[1]</span> corroborates these findings. Earlier data from a 2019 bulletin<span class="ck-mock-cite">[3]</span> suggested the trend was already emerging.
							</div>
						</div>
					</div>

					<!-- Slide 2: CiteBox -->
					<div class="ck-slide" id="ck-slide-1">
						<div class="ck-slide-content">
							<div class="ck-slide-num">2</div>
							<h3>Fill in citation details with CiteBox</h3>
							<p>Every post with <code>[cite]</code> shortcodes gets a <strong>CiteBox</strong> panel in the editor sidebar. Here you can fill in the author, title, year, and URL for each citation — without leaving the post editor.</p>
							<p>Fields are saved instantly via AJAX. Metadata set here is shared across all posts that use the same citation ID.</p>
						</div>
						<div class="ck-slide-visual">
							<div class="ck-slide-visual-label">CiteBox Panel</div>
							<div class="ck-mock-metabox">
								<div class="ck-mock-metabox-head">CiteBox</div>
								<div class="ck-mock-metabox-row">
									<span class="ck-mock-id">who-2024</span>
									<input class="ck-mock-field" value="World Health Organization" readonly>
								</div>
								<div class="ck-mock-metabox-row">
									<span class="ck-mock-id">smith-climate-2023</span>
									<input class="ck-mock-field" value="Smith, J. et al." readonly>
								</div>
								<div class="ck-mock-metabox-row">
									<span class="ck-mock-id">a3f8c1d2-04be-4e7a…</span>
									<input class="ck-mock-field" value="Global Antimicrobial Report" readonly>
								</div>
								<div class="ck-mock-metabox-row">
									<span class="ck-mock-id">b72e905a-3d11-4f8c…</span>
									<input class="ck-mock-field" value="CDC Weekly Report" readonly>
								</div>
							</div>
						</div>
					</div>

					<!-- Slide 3: Bibliography -->
					<div class="ck-slide" id="ck-slide-2">
						<div class="ck-slide-content">
							<div class="ck-slide-num">3</div>
							<h3>Auto-generate a bibliography</h3>
							<p>Drop <code>[bibliography]</code> at the end of your post. CiteKit collects every <code>[cite]</code> shortcode in the current post, looks up their metadata, and renders a formatted reference list automatically.</p>
							<p>Override the style or title per-post — or set your site-wide default in <a href="<?php echo esc_url( admin_url( 'admin.php?page=citekit-settings' ) ); ?>">Settings</a>.</p>
							<div class="ck-slide-code">
								[bibliography]<br>
								[bibliography style="mla" title="Article Sources"]<br>
								[bibliography style="chicago-ad"]
							</div>
						</div>
						<div class="ck-slide-visual">
							<div class="ck-slide-visual-label">Rendered Output</div>
							<div class="ck-mock-bib">
								<div class="ck-mock-bib-title">Article Sources</div>
								<ol>
									<li>World Health Organization. (2024). <em>Global Antimicrobial Resistance Report.</em></li>
									<li>Smith, J. (2023). <em>Climate and Health.</em></li>
								</ol>
							</div>
						</div>
					</div>

					<!-- Slide 4: Reference Library -->
					<div class="ck-slide" id="ck-slide-3">
						<div class="ck-slide-content">
							<div class="ck-slide-num">4</div>
							<h3>Manage everything in the Reference Library</h3>
							<p>The <strong>CiteKit Library</strong> gives you a bird's-eye view of every citation used anywhere on your site. See which posts cite each reference, check whether source URLs are still live, and add new references with custom IDs directly from the library.</p>
							<p>The <strong>Link Health Checker</strong> pings each URL and marks it as Live, Broken, or Unchecked — so you can find dead links before your readers do.</p>
						</div>
						<div class="ck-slide-visual">
							<div class="ck-slide-visual-label">Library View</div>
							<div class="ck-mock-library">
								<div class="ck-mock-lib-row">
									<span class="ck-mock-lib-title">Global Antimicrobial Report</span>
									<span class="ck-mock-lib-badge live"><span class="ck-mock-dot"></span>Live</span>
								</div>
								<div class="ck-mock-lib-row">
									<span class="ck-mock-lib-title">Climate and Health, 2023</span>
									<span class="ck-mock-lib-badge live"><span class="ck-mock-dot"></span>Live</span>
								</div>
								<div class="ck-mock-lib-row">
									<span class="ck-mock-lib-title">WHO Bulletin 2019</span>
									<span class="ck-mock-lib-badge broken"><span class="ck-mock-dot"></span>Broken</span>
								</div>
								<div class="ck-mock-lib-row">
									<span class="ck-mock-lib-title">Smith et al. Meta-Analysis</span>
									<span class="ck-mock-lib-badge unchecked"><span class="ck-mock-dot"></span>Unchecked</span>
								</div>
							</div>
						</div>
					</div>

					<!-- Slide 5: Tooltips & Footnotes -->
						<div class="ck-slide" id="ck-slide-4">
						<div class="ck-slide-content">
							<div class="ck-slide-num">5</div>
							<h3>Add tooltips and footnotes</h3>
							<p>Use <code>[tooltip tip="Term"]Definition[/tooltip]</code> for inline definitions. The <code>tip</code> attribute is the visible underlined term; the content between the tags is the definition shown on hover. Add <code>style="dotted"</code> for a dotted underline, or <code>style="*"</code> to render a superscript symbol instead (in which case the content becomes the popup).</p>
							<p>For numbered footnotes, use <code>[footnote]...[/footnote]</code>. Each footnote gets an auto-numbered superscript marker with a hover popup, and <code>[footnotes]</code> (or the Footnotes by CiteKit block) at the end of the post renders the full list with back-links.</p>
							<div class="ck-slide-code">
								The system is [tooltip tip="FOSS"]Free and Open Source Software[/tooltip], meaning anyone can contribute.[footnote]See the GNU project for the canonical FOSS definition.[/footnote]<br><br>
								[footnotes]
							</div>
						</div>
						<div class="ck-slide-visual">
							<div class="ck-slide-visual-label">Rendered output — hover over FOSS or the footnote number</div>
							<div class="ck-mock-prose">
								The system is <strong><span class="ck-fn" tabindex="0" style="border-bottom:1px dashed currentColor;cursor:help">FOSS<span class="ck-fn-popup">Free and Open Source Software</span></span></strong>, meaning anyone can contribute.<span class="ck-fn" tabindex="0"><sup>1</sup><span class="ck-fn-popup">See the GNU project for the canonical FOSS definition.</span></span>
							</div>
							<div class="ck-tooltip-hover-hint">
								<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6" stroke="currentColor" stroke-width="1.3"/><path d="M8 7v4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/><circle cx="8" cy="4.8" r=".6" fill="currentColor"/></svg>
								Hover over the underlined FOSS or the footnote <sup>1</sup> above
							</div>
						</div>
					</div>

				</div><!-- .ck-slides -->

				<!-- Navigation -->
				<div class="ck-slide-nav">
					<button class="ck-slide-nav-btn" id="ckSlidePrev" disabled>
						<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M10 3L5 8l5 5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
						Previous
					</button>
					<div class="ck-slide-dots" id="ckSlideDots">
						<button class="ck-dot-btn active" data-slide="0"></button>
						<button class="ck-dot-btn" data-slide="1"></button>
						<button class="ck-dot-btn" data-slide="2"></button>
						<button class="ck-dot-btn" data-slide="3"></button>
						<button class="ck-dot-btn" data-slide="4"></button>
					</div>
					<button class="ck-slide-nav-btn primary" id="ckSlideNext">
						Next
						<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M6 3l5 5-5 5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</button>
				</div>
			</div><!-- .ck-slideshow -->

			<!-- Definitions — disambiguate CiteKit's four features -->
			<div class="ck-gs-section-title">What's the difference? Citations, tooltips, footnotes & bibliographies</div>
			<p class="ck-gs-section-intro">CiteKit gives you four distinct tools for referencing sources and explaining terms. Each has a specific purpose and a specific visual treatment. Use this section to decide which one you need.</p>

			<div class="ck-def-grid">

				<!-- Citations -->
				<div class="ck-def-card">
					<div class="ck-def-header">
						<div class="ck-def-badge" style="background:#dbeafe;color:#1d4ed8;">[1]</div>
						<h4>Citations</h4>
					</div>
					<p class="ck-def-purpose"><strong>Purpose:</strong> Reference an external source — a book, article, study, or website you're drawing from.</p>
					<p class="ck-def-looks"><strong>Looks like:</strong> A bracketed number <code>[1]</code>, <code>[2]</code>, <code>[3]</code> in superscript after the cited claim.</p>
					<p class="ck-def-where"><strong>Where the content lives:</strong> In the numbered bibliography at the end of the post (via <code>[bibliography]</code> or the Bibliography by CiteKit block). Each citation links forward to its entry; the entry links back.</p>
					<div class="ck-def-example">
						<div class="ck-def-example-label">Example</div>
						<div class="ck-def-example-prose">Global temperatures have risen 1.1°C since pre-industrial times<span class="ck-mock-cite">[1]</span>, with significant regional variation<span class="ck-mock-cite">[2]</span>.</div>
					</div>
					<p class="ck-def-use"><strong>Use when:</strong> You're citing a source so readers can verify your claims or follow the reference trail. Required for academic, journalistic, and research content.</p>
				</div>

				<!-- Tooltips -->
				<div class="ck-def-card">
					<div class="ck-def-header">
						<div class="ck-def-badge" style="background:#f3e8ff;color:#7c3aed;">[t]</div>
						<h4>Tooltips</h4>
					</div>
					<p class="ck-def-purpose"><strong>Purpose:</strong> Explain a term or provide supplementary context that isn't essential to the document's substance.</p>
					<p class="ck-def-looks"><strong>Looks like:</strong> A dashed or dotted underline on an inline word or phrase (default), OR a superscript symbol like <code>*</code>, <code>†</code>, <code>‡</code>.</p>
					<p class="ck-def-where"><strong>Where the content lives:</strong> In a hover popup only. Ephemeral — doesn't appear anywhere else on the page.</p>
					<div class="ck-def-example">
						<div class="ck-def-example-label">Example</div>
						<div class="ck-def-example-prose">The project is released as <span style="border-bottom:1px dashed currentColor;cursor:help" title="Free and Open Source Software">FOSS</span><span style="font-size:0.8em;opacity:0.6"> (hover)</span>, which means anyone can inspect or modify the code.</div>
					</div>
					<p class="ck-def-use"><strong>Use when:</strong> You want to define a technical term, provide a translation, or add a small clarification without interrupting the reading flow. Not for citing sources — use Citations for that.</p>
				</div>

				<!-- Footnotes -->
				<div class="ck-def-card">
					<div class="ck-def-header">
						<div class="ck-def-badge" style="background:#dcfce7;color:#166534;">¹</div>
						<h4>Footnotes</h4>
					</div>
					<p class="ck-def-purpose"><strong>Purpose:</strong> Add authorial commentary, asides, qualifications, or expanded remarks that belong in the document's permanent record but would disrupt the main text.</p>
					<p class="ck-def-looks"><strong>Looks like:</strong> An auto-numbered superscript marker — <sup>1</sup>, <sup>2</sup>, <sup>3</sup> — in sequential order.</p>
					<p class="ck-def-where"><strong>Where the content lives:</strong> Both in a hover popup AND in a numbered list at the end of the post (via <code>[footnotes]</code> or the Footnotes by CiteKit block). Each marker links forward to its list entry; the entry links back.</p>
					<div class="ck-def-example">
						<div class="ck-def-example-label">Example</div>
						<div class="ck-def-example-prose">The method is widely adopted in practice<sup style="color:#166534;font-weight:700">1</sup>, though academic critique continues<sup style="color:#166534;font-weight:700">2</sup>.</div>
					</div>
					<p class="ck-def-use"><strong>Use when:</strong> You have a commentary or qualification too substantial for a parenthetical but too tangential for the main text. The content matters and should be preserved (unlike tooltips), but it doesn't need a source citation (unlike citations).</p>
				</div>

				<!-- Bibliography -->
				<div class="ck-def-card">
					<div class="ck-def-header">
						<div class="ck-def-badge" style="background:#fef3c7;color:#92400e;">📚</div>
						<h4>Bibliography</h4>
					</div>
					<p class="ck-def-purpose"><strong>Purpose:</strong> The formatted list of every source cited in the post, rendered in APA, MLA, Chicago, Harvard, or IEEE style.</p>
					<p class="ck-def-looks"><strong>Looks like:</strong> A numbered or alphabetized list under a heading like "Works Cited" or "References" at the end of the post.</p>
					<p class="ck-def-where"><strong>Where the content lives:</strong> Rendered at the end of the post via the <code>[bibliography]</code> shortcode or the Bibliography by CiteKit block. Entries are generated automatically from <code>[cite]</code> shortcodes in the post, with author / title / year / URL metadata pulled from your Reference Library.</p>
					<div class="ck-def-example">
						<div class="ck-def-example-label">Example (APA)</div>
						<div class="ck-def-example-prose" style="font-size:13px;line-height:1.5">
							<strong>Works Cited</strong><br>
							[1] Smith, J. (2023). <em>Climate and Health</em>. Oxford Press.<br>
							[2] World Health Organization. (2024). <em>Antibiotic resistance report</em>.
						</div>
					</div>
					<p class="ck-def-use"><strong>Use when:</strong> You have citations in the post. The bibliography is the required companion to <code>[cite]</code> — citations without a bibliography leave readers with numbers and no sources.</p>
				</div>

			</div><!-- .ck-def-grid -->

			<!-- Decision guide -->
			<div class="ck-def-decision">
				<h4>Quick decision guide</h4>
				<table class="ck-def-table">
					<thead>
						<tr>
							<th>If you want to…</th>
							<th>Use</th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td>Cite a source you're referencing</td>
							<td><code>[cite]</code> + <code>[bibliography]</code></td>
						</tr>
						<tr>
							<td>Define a technical term inline</td>
							<td><code>[tooltip tip="term"]definition[/tooltip]</code></td>
						</tr>
						<tr>
							<td>Add a quick aside with a symbol marker</td>
							<td><code>[tooltip style="*"]Aside text[/tooltip]</code></td>
						</tr>
						<tr>
							<td>Add numbered authorial notes with a list at the end</td>
							<td><code>[footnote]</code> + <code>[footnotes]</code></td>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- Shortcode Reference -->
			<div class="ck-gs-section-title">Shortcode reference</div>
			<div class="ck-sc-grid">
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[cite]</div>
					<h4>Auto-ID citation</h4>
					<p>Inserts an inline superscript citation. A unique ID is assigned automatically on first save.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[cite id="custom-id"]</div>
					<h4>Custom ID citation</h4>
					<p>Use a memorable, human-readable ID. The same ID in multiple posts points to one shared reference record.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[bibliography]</div>
					<h4>Auto bibliography</h4>
					<p>Renders a formatted reference list for all <code>[cite]</code> shortcodes in the current post.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[bibliography style="mla" title="References"]</div>
					<h4>Style &amp; title override</h4>
					<p>Override the citation style and heading on a per-post basis. Supports: apa, mla, chicago-ad, chicago-nb, harvard, ieee.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[bibliography] Source 1; Source 2 [/bibliography]</div>
					<h4>Manual bibliography</h4>
					<p>Supply a semicolon-separated list of entries to render a static bibliography without <code>[cite]</code> shortcodes.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[tooltip tip="Term"]Definition[/tooltip]</div>
					<h4>Inline tooltip (dashed)</h4>
					<p>The <code>tip</code> attribute is the visible underlined term; the content between the tags is the definition shown on hover. Add <code>style="dotted"</code> for a dotted underline.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[tooltip style="*"]Aside text[/tooltip]</div>
					<h4>Symbol-marker tooltip</h4>
					<p>Renders a superscript symbol (<code>*</code>, <code>†</code>, <code>‡</code>, <code>§</code>, <code>¶</code>, or any short string) where the content becomes the popup.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[footnote]Note text[/footnote]</div>
					<h4>Numbered footnote</h4>
					<p>Inserts an auto-numbered superscript marker with a hover popup. Each footnote in the post is numbered in order of appearance.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[footnotes]</div>
					<h4>Footnotes list</h4>
					<p>Renders the full numbered footnote list with back-links to each marker. Place at the end of your post — or use the Footnotes block.</p>
				</div>
			</div>

			<!-- Citation Styles -->
			<div class="ck-gs-section-title">Citation style examples</div>
			<div class="ck-styles-list">
				<div class="ck-style-row">
					<div class="ck-style-name">APA</div>
					<div class="ck-style-example">Smith, J. (2023). <em>Climate and Health.</em> <a href="#">https://example.com</a></div>
				</div>
				<div class="ck-style-row">
					<div class="ck-style-name">MLA</div>
					<div class="ck-style-example">Smith, J. "Climate and Health." 2023. <a href="#">https://example.com</a></div>
				</div>
				<div class="ck-style-row">
					<div class="ck-style-name">Chicago AD</div>
					<div class="ck-style-example">Smith, J. 2023. "Climate and Health." <a href="#">https://example.com</a></div>
				</div>
				<div class="ck-style-row">
					<div class="ck-style-name">Chicago NB</div>
					<div class="ck-style-example">Smith, J., "Climate and Health" (2023), <a href="#">https://example.com</a>.</div>
				</div>
				<div class="ck-style-row">
					<div class="ck-style-name">Harvard</div>
					<div class="ck-style-example">Smith, J. (2023) Climate and Health. Available at: <a href="#">https://example.com</a></div>
				</div>
				<div class="ck-style-row">
					<div class="ck-style-name">IEEE</div>
					<div class="ck-style-example">Smith, J., "Climate and Health," <a href="#">https://example.com</a>, 2023.</div>
				</div>
			</div>

			

			
			<!-- Features -->
			<div class="ck-gs-section-title">All features</div>
			<div class="ck-feat-grid">
				<div class="ck-feat-card">
					<div class="ck-feat-icon green">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M11 2l3 3-9 9H2v-3l9-9z" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>CiteBox Metabox</h4>
						<p>Edit author, title, year, and URL for every citation directly inside the post editor.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon purple">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M2 3h12M2 8h12M2 13h8" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Central Reference Library</h4>
						<p>See every citation across your entire site in one place, with post counts and metadata.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon amber">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6" stroke="currentColor" stroke-width="1.4"/><path d="M8 5v3l2 2" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Link Health Checker</h4>
						<p>Verify that all your source URLs are still reachable. Results are saved and displayed per-citation.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon teal">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><rect x="2" y="3" width="12" height="10" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M5 7h6M5 10h4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Auto Bibliography</h4>
						<p>One shortcode or block generates a complete, backlinked bibliography. No manual formatting needed.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon rose">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M8 2C5.2 2 3 4.2 3 7c0 3.5 5 8 5 8s5-4.5 5-8c0-2.8-2.2-5-5-5z" stroke="currentColor" stroke-width="1.4"/><circle cx="8" cy="7" r="1.5" stroke="currentColor" stroke-width="1.3"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>6 Citation Styles</h4>
						<p>APA, MLA, Chicago (Author-Date &amp; Notes-Bib), Harvard, and IEEE. Set a default or override per post.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon green">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M3 8l3 3 7-7" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Hover Tooltips</h4>
						<p>The <code>[tooltip]</code> shortcode or Tooltip toolbar button adds inline definitions with dashed or dotted underlines, plus a symbol-marker mode for asides.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon amber">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><text x="3" y="12" font-family="Georgia,serif" font-size="10" font-weight="700" fill="currentColor">¹²³</text><path d="M3 14.5h10" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Numbered Footnotes</h4>
						<p>The <code>[footnote]</code> shortcode or Footnote toolbar button adds auto-numbered superscript markers with hover popups and a back-linked list via <code>[footnotes]</code>.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon blue">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><rect x="1" y="2" width="14" height="12" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M4 6h4M4 9h3" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/><path d="M10 10l1-1.5V6" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Paragraph Block Toolbar</h4>
						<p>Three inline format buttons live on the paragraph block toolbar: <code>[1]</code> Citation, <code>[t]</code> Tooltip, <code>[f]</code> Footnote. Place your cursor or select text, click the button, and insert — no separate block needed for inline markers.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon teal">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><rect x="1" y="2" width="14" height="12" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M4 6h8M4 9h8M4 12h5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Bibliography by CiteKit Block</h4>
						<p>Drop in the Bibliography by CiteKit block to render a formatted reference list. Choose style and heading in the block sidebar.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon green">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><rect x="1" y="2" width="14" height="12" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M3 6h1M3 9h1M3 12h1M6 6h7M6 9h7M6 12h5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Footnotes by CiteKit Block</h4>
						<p>Drop in the Footnotes by CiteKit block at the end of your post to render the collected numbered footnote list with back-links to each marker.</p>
					</div>
				</div>
			</div>

<!-- CTA -->
<div class="ck-gs-cta">
    <div>
        <h3>Ready to start citing?</h3>
        <p>Open any post, drop in a <code>[cite]</code> shortcode, and add <code>[bibliography]</code> at the end. Done.</p>
    </div>
    <div class="ck-gs-cta-btns">
        <a href="<?php echo esc_url( admin_url( 'post-new.php' ) ); ?>" class="ck-gs-cta-btn primary">
            <svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M8 2v12M2 8h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            New Post
        </a>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=citekit-library' ) ); ?>" class="ck-gs-cta-btn ghost">
            View Library
        </a>
    </div>
</div>

			
				<!-- CiteKit.com Tools -->
<div class="ck-gs-section-title">More tools on CiteKit.com</div>
<p class="ck-gs-section-intro">The plugin handles citations inside WordPress. These free tools on CiteKit.com handle everything else — generating citations from URLs, building reference sets, and creating structured schema for your articles.</p>

<div class="ck-feat-grid">
    <div class="ck-feat-card">
        <div class="ck-feat-icon blue">
            <svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M10 2H4a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V5l-3-3z" stroke="currentColor" stroke-width="1.4"/><path d="M9 2v3h3M5 9h6M5 12h4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
        </div>
        <div class="ck-feat-body">
            <h4><a href="https://citekit.com/citation-generator/" target="_blank" rel="noopener noreferrer">Citation Generator</a></h4>
            <p>Generate a formatted citation from a URL, DOI, ISBN, or PubMed ID. Supports APA, MLA, Chicago, Harvard, and IEEE. Copy directly into your CiteBox.</p>
        </div>
    </div>
    <div class="ck-feat-card">
        <div class="ck-feat-icon purple">
            <svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M2 3h12M2 8h12M2 13h8" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        </div>
        <div class="ck-feat-body">
            <h4><a href="https://citekit.com/reference-library/" target="_blank" rel="noopener noreferrer">Reference Library</a></h4>
            <p>Save sources into reusable reference sets you can reload, share, or bring into any post. Useful for topic clusters and recurring research.</p>
        </div>
    </div>
    <div class="ck-feat-card">
        <div class="ck-feat-icon teal">
            <svg width="18" height="18" viewBox="0 0 16 16" fill="none"><rect x="2" y="3" width="12" height="10" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M5 7h6M5 10h4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        </div>
        <div class="ck-feat-body">
            <h4><a href="https://citekit.com/bibliography-generator/" target="_blank" rel="noopener noreferrer">Bibliography Generator</a></h4>
            <p>Turn a reference set into a formatted bibliography outside of WordPress. Export or copy in any style — useful before you have the plugin set up.</p>
        </div>
    </div>
    <div class="ck-feat-card">
        <div class="ck-feat-icon amber">
            <svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M3 4h10M3 8h7M3 12h9" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        </div>
        <div class="ck-feat-body">
            <h4><a href="https://citekit.com/citation-schema-generator/" target="_blank" rel="noopener noreferrer">Citation Schema Tool</a></h4>
            <p>Generate JSON-LD structured data for your article's sources. Adds machine-readable citation markup that search engines can interpret.</p>
        </div>
    </div>
</div>		
			
			
			
			
			
			
		</div><!-- .ck-gs-wrap -->

		<?php
	}

	// ─────────────────────────────────────────────────────────────────────────
	// LIBRARY PAGE
	// ─────────────────────────────────────────────────────────────────────────

	public function render_library_page(): void {
		global $wpdb;
		$t    = $wpdb->prefix . self::TABLE;

		// Always recalculate counts on page load so the library is never stale.
		// This is lightweight — one query per row, runs only when an admin views the page.
		$this->recalculate_all_post_counts();


		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT * FROM `$t` ORDER BY author, title"
		);

		$total_refs       = count( $rows );
		$posts_with_cites = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT COUNT(DISTINCT ID) FROM {$wpdb->posts}
			  WHERE post_status='publish'
			    AND ( post_content LIKE '%[cite %'
			       OR post_content LIKE '%wp:citekit/cite%'
			       OR post_content LIKE '%ck-cite-token%' )"
		);
		$unused = 0;
		foreach ( $rows as $r ) {
			if ( ( $r->post_count ?? 0 ) === 0 || ( $r->post_count ?? 0 ) === '0' ) $unused++;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$last_checked = $wpdb->get_var( "SELECT MAX(link_checked_at) FROM `$t` WHERE link_checked_at IS NOT NULL" );
		?>
		<div class="ck-wrap">

			<div class="ck-page-header">
				<div class="ck-page-header-left">
					<h1 class="ck-page-title">Your CiteKit Reference Library</h1>
				</div>
				
			</div>

			<div class="ck-metrics">
				<div class="ck-metric ck-metric--blue">
					<div class="ck-metric-num" id="ck-metric-total"><?php echo esc_html( $total_refs ); ?></div>
					<div class="ck-metric-label">Total references</div>
				</div>
				<div class="ck-metric ck-metric--green">
					<div class="ck-metric-num" id="ck-metric-posts"><?php echo esc_html( $posts_with_cites ); ?></div>
					<div class="ck-metric-label">Posts citing sources</div>
				</div>
				<div class="ck-metric ck-metric--amber">
					<div class="ck-metric-num" id="ck-metric-unused"><?php echo esc_html( $unused ); ?></div>
					<div class="ck-metric-label">Unused references</div>
				</div>
			</div>

			<div class="ck-instructions">
				<div class="ck-instr-header" id="ckInstrHeader" role="button" aria-expanded="false">
					<div class="ck-instr-title">
						<div class="ck-instr-icon">
							<svg width="12" height="12" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6.5" stroke="#2F6FA3" stroke-width="1.5"/><path d="M8 7v4" stroke="#2F6FA3" stroke-width="1.5" stroke-linecap="round"/><circle cx="8" cy="4.8" r=".75" fill="#2F6FA3"/></svg>
						</div>
						How to use CiteKit
					</div>
					<svg class="ck-chevron" id="ckChevron" width="14" height="14" viewBox="0 0 16 16" fill="none" style="transition:transform .25s cubic-bezier(.4,0,.2,1);flex-shrink:0;">
						<path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
				</div>
				<div class="ck-instr-body" id="ckInstrBody" style="display:none;overflow:hidden;">
					<div class="ck-steps">
						<div class="ck-step">
							<div class="ck-step-num">1</div>
							<div class="ck-step-text">Click <strong>Add Reference</strong> above. Set a custom ID or leave blank - a unique ID will be assigned automatically.</div>
						</div>
						<div class="ck-step">
							<div class="ck-step-num">2</div>
							<div class="ck-step-text">In your post, insert <code>[cite]</code> or <code>[cite id="your-id"]</code> wherever the citation should appear inline.</div>
						</div>
						<div class="ck-step">
							<div class="ck-step-num">3</div>
							<div class="ck-step-text">Place <code>[bibliography]</code> at the end of your post to render the full reference list.</div>
						</div>
						<div class="ck-step">
							<div class="ck-step-num">4</div>
							<div class="ck-step-text">Preview your post to see inline citations and the bibliography rendered in place.</div>
						</div>
					</div>
					<div class="ck-instr-note">
						<svg width="13" height="13" viewBox="0 0 16 16" fill="none" style="flex-shrink:0;margin-top:1px"><circle cx="8" cy="8" r="6.5" stroke="currentColor" stroke-width="1.3"/><path d="M8 7v4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/><circle cx="8" cy="4.8" r=".65" fill="currentColor"/></svg>
						IDs are unique per site. Two posts using <code>[cite id="who-2023"]</code> both point to the same reference record. To edit or delete a reference's metadata, open the post it appears in — the Citations metabox lets you update all fields there.
					</div>
					<div style="padding:0 0 16px 0;text-align:right">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=citekit-getting-started' ) ); ?>" style="font-size:12px;color:#2F6FA3;text-decoration:none;display:inline-flex;align-items:center;gap:5px;">
							<svg width="11" height="11" viewBox="0 0 16 16" fill="none"><path d="M6 3l5 5-5 5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
							Full Getting Started guide →
						</a>
					</div>
				</div>
			</div>

			<div class="ck-toolbar">
				<div class="ck-toolbar-left">
					<div class="ck-search-wrap">
						<span class="ck-search-icon" style="float:right">
							<svg width="14" height="14" viewBox="0 0 16 16" fill="none">
								<circle cx="6.5" cy="6.5" r="5" stroke="currentColor" stroke-width="1.5"/>
								<path d="M10.5 10.5L14 14" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
							</svg>
						</span>
						<input class="ck-search-input" id="ckSearch" type="text" placeholder="Search references…">
					</div>
					<select class="ck-filter-select" id="ckFilterStatus">
						<option value="">All statuses</option>
						<option value="live">Live</option>
						<option value="broken">Broken</option>
						<option value="unchecked">Unchecked</option>
					</select>
				</div>
				<div class="ck-toolbar-right">
					<button class="ck-btn ck-btn-ghost" id="ck-check-links">
						<svg width="12" height="12" viewBox="0 0 16 16" fill="none">
							<circle cx="8" cy="8" r="6" stroke="currentColor" stroke-width="1.5"/>
							<path d="M8 5v3l2 2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
						</svg>
						Check link health
					</button>
					<?php if ( $last_checked ) : ?>
						<span class="ck-last-checked" id="ck-last-checked">
							Last checked <?php echo esc_html( date_i18n( 'M j, Y', strtotime( $last_checked ) ) ); ?>
						</span>
					<?php else : ?>
						<span class="ck-last-checked" id="ck-last-checked" style="display:none"></span>
					<?php endif; ?>
				</div>
			</div>

			<div class="ck-card">
				<div class="ck-table-wrap">
					<table class="ck-table" id="ckTable">
						<thead>
							<tr>
								<th style="width:12%">ID</th>
								<th style="width:30%" class="ck-th-sort" data-col="1">Reference</th>
								<th style="width:7%"  class="ck-th-sort" data-col="2">Year</th>
								<th style="width:12%">Status</th>
								<th style="width:10%">Used in</th>
								<th style="width:9%"></th>
							</tr>
						</thead>
						<tbody id="ckBody">
						<?php foreach ( $rows as $r ) :
							$post_count  = (int) ( $r->post_count ?? 0 );
							$in_use      = $post_count > 0;
							$is_empty    = ! $r->title && ! $r->author && ! $r->year && ! $r->url;
							$link_status = $r->link_status ?? '';

							if ( ! $in_use ) {
								$display_status = 'unused';
							} elseif ( $link_status === 'live' ) {
								$display_status = 'live';
							} elseif ( $link_status === 'broken' ) {
								$display_status = 'broken';
							} elseif ( empty( $r->url ) ) {
								$display_status = 'no-url';
							} else {
								$display_status = 'unchecked';
							}
						?>
						<tr data-uuid="<?php echo esc_attr( $r->uuid ); ?>"
						    data-url="<?php echo esc_attr( $r->url ?? '' ); ?>"
						    data-title="<?php echo esc_attr( $r->title ); ?>"
						    data-status="<?php echo esc_attr( $display_status ); ?>"
						    data-unused="<?php echo $in_use ? '0' : '1'; ?>">
							<td><span class="ck-ref-id"><?php echo esc_html( $r->uuid ); ?></span></td>
							<td>
								<?php if ( $is_empty ) : ?>
									<span class="ck-ref-title ck-ref-empty">No metadata yet — open the post to fill in details via CiteBox</span>
								<?php else : ?>
									<span class="ck-ref-title"><?php echo esc_html( $r->title ?: '—' ); ?></span>
									<?php if ( $r->author ) : ?>
										<span class="ck-ref-meta"><?php echo esc_html( $r->author ); ?></span>
									<?php endif; ?>
								<?php endif; ?>
							</td>
							<td class="ck-ref-year"><?php echo esc_html( $r->year ?: '—' ); ?></td>
							<td class="ck-status-cell" data-uuid="<?php echo esc_attr( $r->uuid ); ?>">
								<?php if ( $display_status === 'unused' ) : ?>
									<span class="ck-badge ck-badge--unused">Unused</span>
								<?php elseif ( $display_status === 'live' ) : ?>
									<span class="ck-badge ck-badge--live"><span class="ck-dot"></span>Live</span>
								<?php elseif ( $display_status === 'broken' ) : ?>
									<span class="ck-badge ck-badge--broken"><span class="ck-dot"></span>Broken</span>
								<?php elseif ( $display_status === 'no-url' ) : ?>
									<span class="ck-used-none">—</span>
								<?php else : ?>
									<span class="ck-badge ck-badge--unchecked"><span class="ck-dot"></span>Unchecked</span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $post_count > 0 ) : ?>
									<button class="ck-used-in-btn" data-uuid="<?php echo esc_attr( $r->uuid ); ?>">
										<?php echo esc_html( $post_count . ' ' . _n( 'post', 'posts', $post_count, 'citation-reference-manager' ) ); ?>
									</button>
								<?php else : ?>
									<span class="ck-used-none">—</span>
								<?php endif; ?>
							</td>
							<td class="ck-actions-cell">
								<?php if ( $post_count === 0 ) : ?>
									<button class="ck-delete-btn" data-uuid="<?php echo esc_attr( $r->uuid ); ?>" title="Delete reference">
										<svg width="13" height="13" viewBox="0 0 16 16" fill="none">
											<path d="M2 4h12M5 4V2h6v2M6 7v5M10 7v5M3 4l1 9h8l1-9" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>
										</svg>
									</button>
								<?php endif; ?>
							</td>
						</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<div class="ck-table-footer">
					<span class="ck-footer-count" id="ckFooterCount">Showing <?php echo esc_html( $total_refs ); ?> references</span>
					<span class="ck-footer-hint">
						<svg width="12" height="12" viewBox="0 0 16 16" fill="none"><path d="M11 2l3 3-9 9H2v-3l9-9z" stroke="currentColor" stroke-width="1.2" stroke-linejoin="round"/></svg>
						Edit metadata in the post CiteBox
					</span>
				</div>
			</div>

		</div><!-- .ck-wrap -->

		<!-- POSTS MODAL -->
		<div class="ck-overlay" id="ckPostsOverlay">
			<div class="ck-modal" style="max-width:480px">
				<div class="ck-modal-header">
					<div class="ck-modal-title" id="ckPostsModalTitle">Posts using this reference</div>
					<button class="ck-modal-close" data-close="ckPostsOverlay">&times;</button>
				</div>
				<div style="padding:16px 20px 20px">
					<div class="ck-posts-ref-bar" id="ckPostsRefBar"></div>
					<div class="ck-posts-list" id="ckPostsList"></div>
				</div>
				<div class="ck-modal-footer">
					<button class="ck-btn ck-btn-ghost" data-close="ckPostsOverlay">Close</button>
				</div>
			</div>
		</div>

		<?php
	}

	// ─────────────────────────────────────────────────────────────────────────
	// SHORTCODES
	// ─────────────────────────────────────────────────────────────────────────

	public function sc_cite( array $a ): string {
		$a = shortcode_atts( [ 'id' => '' ], $a );
		if ( ! $a['id'] ) return '';
		$n = $this->citation_number( $a['id'] );
		return '<span class="ck-cite" id="ref-' . esc_attr( $a['id'] ) .
		       '"><a href="#cite-' . esc_attr( $a['id'] ) . '">[' . $n . ']</a></span>';
	}

	/**
	 * [tooltip tip="Term"]Definition[/tooltip]
	 * [tooltip style="dotted" tip="Term"]Definition[/tooltip]
	 * [tooltip style="*"]Popup content[/tooltip]
	 *
	 * Two modes:
	 *  - Underline mode (style="dashed" default, or "dotted"): `tip` holds
	 *    the visible inline word (the term being defined); content between
	 *    the tags is the definition shown on hover.
	 *  - Symbol mode (style is any other character, e.g. "*", "†", "‡", "§"):
	 *    the symbol renders as a superscript marker and the content between
	 *    the tags becomes the popup. Backward compatible with pre-3.1 usage.
	 */
	public function sc_tooltip( $atts, string $content = '' ): string {
		$atts = shortcode_atts( [
			'style' => 'dashed',
			'tip'   => '',
		], $atts );

		$style = trim( (string) $atts['style'] );
		if ( $style === '' ) $style = 'dashed';

		$is_underline = in_array( $style, [ 'dashed', 'dotted' ], true );

		if ( $is_underline ) {
			// tip = visible inline term; content = popup definition
			$term       = trim( wp_kses_post( $atts['tip'] ) );
			$definition = trim( wp_kses_post( $content ) );
			if ( $term === '' ) return '';

			if ( $definition === '' ) {
				return '<span class="ck-tooltip ck-tooltip-' . esc_attr( $style ) . '">'
				     . $term
				     . '</span>';
			}

			return '<span class="ck-tooltip ck-tooltip-' . esc_attr( $style ) . '" tabindex="0">'
			     . $term
			     . '<span class="ck-tooltip-popup">' . $definition . '</span>'
			     . '</span>';
		}

		// Symbol mode (backward compatible) — content is popup
		$marker = wp_strip_all_tags( $style );
		$marker = mb_substr( $marker, 0, 10 );
		if ( $marker === '' ) $marker = '*';

		$tip = trim( wp_kses_post( $content ) );
		if ( $tip === '' ) return '';

		return '<span class="ck-tooltip ck-tooltip-symbol" tabindex="0">'
		     . '<sup>' . esc_html( $marker ) . '</sup>'
		     . '<span class="ck-tooltip-popup">' . $tip . '</span>'
		     . '</span>';
	}

	/**
	 * [footnote]This is a footnote.[/footnote]
	 *
	 * Inserts a superscript numeric marker at the shortcode position and
	 * collects the footnote text into $this->footnotes, keyed by post ID.
	 * The collected text is rendered by [footnotes] at the end of the post.
	 *
	 * Also renders a hover popup directly on the marker, so the footnote
	 * works even if the author doesn't place [footnotes] / the Footnotes
	 * block in the post.
	 */
	public function sc_footnote( $atts, string $content = '' ): string {
		global $post;
		if ( ! $post instanceof WP_Post ) return '';

		$text = trim( wp_kses_post( $content ) );
		if ( $text === '' ) return '';

		$post_id = (int) $post->ID;
		if ( ! isset( $this->footnotes[ $post_id ] ) ) {
			$this->footnotes[ $post_id ] = [];
		}
		$this->footnotes[ $post_id ][] = $text;
		$n = count( $this->footnotes[ $post_id ] );

		return '<sup class="ck-footnote" id="fnref-' . $n . '" tabindex="0">'
		     . '<a href="#fn-' . $n . '" class="ck-footnote-ref">' . $n . '</a>'
		     . '<span class="ck-footnote-popup">' . $text . '</span>'
		     . '</sup>';
	}

	/**
	 * [footnotes]                                — auto-render collected footnotes
	 * [footnotes]one; two; three[/footnotes]    — explicit list mode
	 *
	 * Auto mode: renders the footnotes collected from [footnote] shortcodes
	 * earlier in the post, in order, with back-links to the markers.
	 *
	 * Explicit mode: splits content on semicolons or newlines and renders
	 * each item as a numbered note. No back-links since there are no markers
	 * to link to.
	 */
	public function sc_footnotes( $atts, ?string $content = null ): string {
		$atts  = shortcode_atts( [ 'title' => '' ], $atts );
		$title = trim( (string) $atts['title'] );

		$heading = $title !== ''
			? '<span class="ck-footnotes-title">' . esc_html( $title ) . '</span>'
			: '';

		// Explicit list mode
		if ( $content !== null && trim( $content ) !== '' ) {
			$items = array_filter( array_map( 'trim', preg_split( '/;\s*|\R/', $content ) ) );
			if ( ! $items ) return '';
			$out = '';
			foreach ( $items as $i => $item ) {
				$n = $i + 1;
				$out .= '<li id="fn-' . $n . '">' . esc_html( $item ) . '</li>';
			}
			return '<div class="ck-footnotes-wrapper">'
			     . $heading
			     . '<ol class="ck-footnotes">' . $out . '</ol>'
			     . '</div>';
		}

		// Auto mode — render collected footnotes for current post
		global $post;
		if ( ! $post instanceof WP_Post ) return '';
		$post_id = (int) $post->ID;
		if ( empty( $this->footnotes[ $post_id ] ) ) return '';

		$out = '';
		foreach ( $this->footnotes[ $post_id ] as $i => $text ) {
			$n = $i + 1;
			$out .= '<li id="fn-' . $n . '">'
			      . $text
			      . ' <a href="#fnref-' . $n . '" class="ck-footnote-back" aria-label="Back to reference ' . $n . '">&#8617;</a>'
			      . '</li>';
		}

		return '<div class="ck-footnotes-wrapper">'
		     . $heading
		     . '<ol class="ck-footnotes">' . $out . '</ol>'
		     . '</div>';
	}

public function sc_bibliography( array $atts, ?string $content = null ): string {
	$default_style = get_option( 'citekit_bib_style', 'apa' );
	$default_title = get_option( 'citekit_bib_title', 'Works Cited' );
	$atts  = shortcode_atts( [ 'style' => $default_style, 'title' => $default_title ], $atts );
	$style = in_array( strtolower( $atts['style'] ), self::STYLES, true ) ? strtolower( $atts['style'] ) : $default_style;
	$title = trim( $atts['title'] );
	$powered_by = '<div style="margin-top:12px;padding-top:10px;border-top:1px solid #f3f4f6;text-align:right"><a href="https://citekit.com" target="_blank" rel="noopener" style="font-size:11px;color:#9ca3af;text-decoration:none">Powered by CiteKit</a></div>';
	if ( $content !== null && trim( $content ) !== '' ) {
		$items = array_filter( array_map( 'trim', preg_split( '/;\s*|\R/', $content ) ) );
		if ( ! $items ) return '';
		return '<div class="ck-bibliography-wrapper"><span class="ck-bibliography-title">' .
		       esc_html( $title ) . '</span><ol class="ck-bibliography"><li>' .
		       implode( '</li><li>', array_map( 'esc_html', $items ) ) . '</li></ol>' .
		       $powered_by . '</div>';
	}
	global $post, $wpdb;
	if ( ! $post ) return '';
	$ids = $this->extract_ids( $post->post_content );
	if ( ! $ids ) return '';
	$t   = $wpdb->prefix . self::TABLE;
	$out = '';
	foreach ( $ids as $u ) {
		$r = $wpdb->get_row( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM `$t` WHERE uuid=%s", $u ) );
		if ( ! $r ) continue;
		$out .= '<li id="cite-' . esc_attr( $u ) . '">' .
		        $this->format_entry( $r, $style, $u ) .
		        '</li>';
	}
	return $out
		? '<div class="ck-bibliography-wrapper"><span class="ck-bibliography-title">' .
		  esc_html( $title ) . '</span><ol class="ck-bibliography">' . $out . '</ol>' .
		  $powered_by . '</div>'
		: '';
}
	// ─────────────────────────────────────────────────────────────────────────
	// HELPERS
	// ─────────────────────────────────────────────────────────────────────────

	private function extract_ids( string $html ): array {
		$ids = [];

		// Shortcode: [cite id="..."]
		if ( preg_match_all( '/\[cite\s+id="([^"]+)"/i', $html, $m ) ) {
			$ids = array_merge( $ids, $m[1] );
		}

		// Legacy block comment: <!-- wp:citekit/cite {"citationId":"..."} /-->
		if ( preg_match_all( '/wp:citekit\/cite\s+(\{[^}]+\})/i', $html, $bm ) ) {
			foreach ( $bm[1] as $json ) {
				$decoded = json_decode( $json, true );
				if ( ! empty( $decoded['citationId'] ) ) {
					$ids[] = $decoded['citationId'];
				}
			}
		}

		// Token span: <span class="ck-cite-token" data-id="...">
		if ( preg_match_all( '/class="ck-cite-token"[^>]*data-id="([^"]+)"/i', $html, $tm ) ) {
			$ids = array_merge( $ids, $tm[1] );
		}
		// Also handle data-id before class
		if ( preg_match_all( '/data-id="([^"]+)"[^>]*class="ck-cite-token"/i', $html, $tm2 ) ) {
			$ids = array_merge( $ids, $tm2[1] );
		}

		return array_unique( array_filter( $ids ) );
	}

	public function citation_number_public( string $uuid ): int {
		return $this->citation_number( $uuid );
	}

	private function citation_number( string $uuid ): int {
		global $post;
		if ( ! $post ) return 0;
		// array_unique preserves original keys — array_values reindexes from 0
		// so array_search returns the correct position
		$list = array_values( $this->extract_ids( $post->post_content ) );
		$idx  = array_search( $uuid, $list, true );
		return $idx === false ? 0 : $idx + 1;
	}

	private function uuid_in_use( string $uuid ): bool {
		global $wpdb;
		$sc_like    = '%[cite id="' . $wpdb->esc_like( $uuid ) . '"%';
		$block_like = '%"citationId":"' . $wpdb->esc_like( $uuid ) . '"%';
		$token_like = '%data-id="' . $wpdb->esc_like( $uuid ) . '"%';
		return (bool) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT ID FROM {$wpdb->posts}
			  WHERE post_status NOT IN('trash','auto-draft','inherit')
			    AND post_type IN('post','page')
			    AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) LIMIT 1",
			$sc_like, $block_like, $token_like
		) );
	}

	private function uuid_in_use_excluding( string $uuid, int $exclude_post_id ): bool {
		global $wpdb;
		$sc_like    = '%[cite id="' . $wpdb->esc_like( $uuid ) . '"%';
		$block_like = '%"citationId":"' . $wpdb->esc_like( $uuid ) . '"%';
		$token_like = '%data-id="' . $wpdb->esc_like( $uuid ) . '"%';
		return (bool) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT ID FROM {$wpdb->posts}
			  WHERE post_status NOT IN('trash','auto-draft','inherit')
			    AND post_type IN('post','page')
			    AND ID != %d
			    AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) LIMIT 1",
			$exclude_post_id, $sc_like, $block_like, $token_like
		) );
	}

	private function update_post_count( string $uuid ): void {
		global $wpdb;
		$sc_like    = '%[cite id="' . $wpdb->esc_like( $uuid ) . '"%';
		$block_like = '%"citationId":"' . $wpdb->esc_like( $uuid ) . '"%';
		$token_like = '%data-id="' . $wpdb->esc_like( $uuid ) . '"%';
		$count = (int) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT COUNT(DISTINCT ID) FROM {$wpdb->posts}
			  WHERE post_status NOT IN('trash','auto-draft','inherit')
			    AND post_type IN('post','page')
			    AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s )",
			$sc_like, $block_like, $token_like
		) );
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prefix . self::TABLE,
			[ 'post_count' => $count ],
			[ 'uuid' => $uuid ],
			[ '%d' ],
			[ '%s' ]
		);
	}

	private function truncate_url( string $url, int $max = 48 ): string {
		$display = preg_replace( '#^https?://#', '', $url );
		return strlen( $display ) > $max ? substr( $display, 0, $max ) . '…' : $display;
	}

	private function format_entry( stdClass $r, string $s, string $uuid = '' ): string {
		$back = $uuid ? ' <a href="#ref-' . esc_attr( $uuid ) . '">↩︎</a>' : '';
		$link = $r->url
			? '<div class="ref-links"><a class="ref-link" href="' . esc_url( $r->url ) . '">' . esc_html( $r->url ) . '</a>' . $back . '</div>'
			: $back;
		switch ( $s ) {
			case 'mla':        return esc_html( $r->author ) . '. "' . esc_html( $r->title ) . '." ' . esc_html( $r->year ) . '. ' . $link;
			case 'chicago-ad': return esc_html( $r->author ) . '. ' . esc_html( $r->year ) . '. "' . esc_html( $r->title ) . '." ' . $link;
			case 'chicago-nb': return esc_html( $r->author ) . ', "' . esc_html( $r->title ) . '" (' . esc_html( $r->year ) . '), ' . $link . '.';
			case 'harvard':    return esc_html( $r->author ) . ' (' . esc_html( $r->year ) . ') ' . esc_html( $r->title ) . '. Available at: ' . $link;
			case 'ieee':       return esc_html( $r->author ) . ', "' . esc_html( $r->title ) . '," ' . $link . ', ' . esc_html( $r->year ) . '.';
			default:           return esc_html( $r->author ) . '. (' . esc_html( $r->year ) . '). <em>' . esc_html( $r->title ) . '.</em> ' . $link;
		}
	}
}

CiteKit_Manager::instance();

// Blocks — registered separately to keep the main class focused on data and shortcodes
require_once plugin_dir_path( __FILE__ ) . 'includes/class-blocks.php';
new CiteKit_Blocks(
	CiteKit_Manager::instance(),
	plugin_dir_url( __FILE__ ),
	plugin_dir_path( __FILE__ )
);
