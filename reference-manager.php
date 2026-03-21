<?php
/**
 * Plugin Name:       CiteKit – Citation and Reference Manager
 * Plugin URI:        https://citekit.com
 * Description:       Manage references and sources in one place, with inline citations, tooltip notes, and auto-generated bibliographies (APA, MLA, Chicago, Harvard, IEEE).
 * Version:           2.0.0
 * Author:            writerspress
 * Author URI:        https://profiles.wordpress.org/writerspress/
 * Requires PHP:      7.4
 * Text Domain:       reference-manager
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
		register_deactivation_hook( __FILE__, [ $this, 'unschedule_cleanup' ] );
		add_action( 'citekit_daily_cleanup', [ $this, 'daily_cleanup' ] );

		add_action( 'save_post',      [ $this, 'process_post' ], 10, 3 );
		add_action( 'add_meta_boxes', [ $this, 'add_meta_box' ] );
		add_action( 'save_post',      [ $this, 'save_meta_box' ], 50 );

		// AJAX — library page
		add_action( 'wp_ajax_citekit_used_in',          [ $this, 'ajax_used_in'          ] );
		add_action( 'wp_ajax_citekit_check_links',      [ $this, 'ajax_check_links'      ] );
		add_action( 'wp_ajax_citekit_add_reference',    [ $this, 'ajax_add_reference'    ] );
		add_action( 'wp_ajax_citekit_delete_reference',    [ $this, 'ajax_delete_reference'    ] );
		add_action( 'wp_ajax_citekit_remove_from_post',    [ $this, 'ajax_remove_from_post'    ] );
		add_action( 'wp_ajax_citekit_check_links_batch',   [ $this, 'ajax_check_links_batch'   ] );

		// AJAX — post editor
		add_action( 'wp_ajax_citekit_remove_cite', [ $this, 'ajax_remove_cite' ] );
		add_action( 'wp_ajax_citekit_save_row',    [ $this, 'ajax_save_row'    ] );

		add_action( 'admin_menu',    [ $this, 'add_library_menu'   ] );
		add_action( 'admin_init',    [ $this, 'register_settings'  ] );
		add_action( 'admin_init',    [ $this, 'maybe_upgrade_db'   ] );

		add_shortcode( 'cite',         [ $this, 'sc_cite'         ] );
		add_shortcode( 'tooltip',      [ $this, 'sc_tooltip'      ] );
		add_shortcode( 'bibliography', [ $this, 'sc_bibliography' ] );
	}

	// ─────────────────────────────────────────────────────────────────────────
	// ACTIVATION
	// ─────────────────────────────────────────────────────────────────────────

	private const DB_VERSION = '2.2';

	public function activate(): void {
		$this->maybe_upgrade_db();
		$this->schedule_cleanup();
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

	// Back-fill post_count for all existing rows (runs once on migration)
	private function recalculate_all_post_counts(): void {
		global $wpdb;
		$t     = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$uuids = $wpdb->get_col( "SELECT uuid FROM `$t`" );
		foreach ( $uuids as $uuid ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				"SELECT COUNT(DISTINCT ID) FROM {$wpdb->posts}
				  WHERE post_status NOT IN('trash','auto-draft','inherit')
				    AND post_content LIKE %s",
				'%[cite id="' . $wpdb->esc_like( $uuid ) . '"%'
			) );
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$t, [ 'post_count' => $count ], [ 'uuid' => $uuid ], [ '%d' ], [ '%s' ]
			);
		}
	}

	public function schedule_cleanup(): void {
		if ( ! wp_next_scheduled( 'citekit_daily_cleanup' ) ) {
			wp_schedule_event( time() + 300, 'daily', 'citekit_daily_cleanup' );
		}
	}

	public function unschedule_cleanup(): void {
		if ( $t = wp_next_scheduled( 'citekit_daily_cleanup' ) ) {
			wp_unschedule_event( $t, 'citekit_daily_cleanup' );
		}
	}

	public function daily_cleanup(): void {
		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;
		// Delete rows with post_count = 0 (no live posts cite them)
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM `$t` WHERE post_count = 0" );
	}

	// ─────────────────────────────────────────────────────────────────────────
	// ENQUEUE
	// ─────────────────────────────────────────────────────────────────────────

	public function enqueue_front(): void {
		wp_enqueue_style(  'citekit-tooltip', $this->url . 'assets/css/tooltip.css', [], filemtime( $this->dir . 'assets/css/tooltip.css' ) );
		wp_enqueue_script( 'citekit-tooltip', $this->url . 'assets/js/tooltip.js',   [ 'jquery' ], filemtime( $this->dir . 'assets/js/tooltip.js' ), true );
	}

	public function enqueue_admin( string $hook ): void {
		$is_library = str_contains( $hook, 'citekit-library' );
		$is_editor  = in_array( $hook, [ 'post.php', 'post-new.php' ], true );
		if ( ! $is_library && ! $is_editor ) return;

		wp_enqueue_style(  'citekit-admin', $this->url . 'assets/css/src.css', [], filemtime( $this->dir . 'assets/css/src.css' ) );
		wp_enqueue_script( 'citekit-admin', $this->url . 'assets/js/src.js', [ 'jquery' ], filemtime( $this->dir . 'assets/js/src.js' ), true );

		$post_id = 0;
		if ( $is_editor ) {
			$post = get_post();
			if ( $post instanceof WP_Post ) $post_id = $post->ID;
		}

		wp_localize_script( 'citekit-admin', 'citekitAjax', [
			'ajax_url'          => admin_url( 'admin-ajax.php' ),
			'nonce'             => wp_create_nonce( 'citekit_lib_nonce' ),
			'nonce_box'         => wp_create_nonce( 'citekit_box_nonce' ),
			'citekit_lib_nonce' => wp_create_nonce( 'citekit_lib_nonce' ),
			'citekit_box_nonce' => wp_create_nonce( 'citekit_box_nonce' ),
			'post_id'           => $post_id,
		] );
	}

	// ─────────────────────────────────────────────────────────────────────────
	// POST PROCESSING
	// ─────────────────────────────────────────────────────────────────────────

	public function process_post( int $post_id, WP_Post $post, bool $update ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) return;

		$changed  = false;
		$new_html = preg_replace_callback(
			'/\[cite(?![^]]*id=)([^]]*)\]/i',
			function( $m ) use ( &$changed ) {
				$changed = true;
				return '[cite id="' . wp_generate_uuid4() . '"' . $m[1] . ']';
			},
			$post->post_content
		);

		if ( $changed ) {
			remove_action( 'save_post', [ $this, __FUNCTION__ ], 10 );
			wp_update_post( [ 'ID' => $post_id, 'post_content' => $new_html ] );
			add_action( 'save_post', [ $this, __FUNCTION__ ], 10, 3 );
		}

		global $wpdb;
		$t   = $wpdb->prefix . self::TABLE;
		$now = $this->extract_ids( $new_html );

		// All UUIDs affected by this save (new + removed)
		$all_affected = array_unique( array_merge(
			$now,
			$this->extract_ids( $post->post_content )
		) );

		foreach ( $now as $u ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `$t` (uuid) VALUES (%s)", $u ) );
		}

		// Update post_count for all affected UUIDs, delete orphans
		foreach ( $all_affected as $u ) {
			$this->update_post_count( $u );
			// Check stored count — if 0 and not in new content, delete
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

			// Ensure the row exists — INSERT if new, do nothing if already present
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
				// ON DUPLICATE: only overwrite each column if the incoming value is non-empty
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
			'', $post->post_content, -1, $hits
		);

		if ( $hits ) {
			wp_update_post( [ 'ID' => $post_id, 'post_content' => $new ] );
			clean_post_cache( $post_id );
		}

		// Recalculate stored post_count, then delete row if now zero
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
		// $field is whitelisted above — safe to use as column name
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$t,
			[ $field => $val ],
			[ 'uuid' => $uuid ],
			[ '%s' ],
			[ '%s' ]
		);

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
		$posts = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT ID, post_title, post_status FROM {$wpdb->posts}
			  WHERE post_status NOT IN('trash','auto-draft','inherit')
			    AND post_content LIKE %s
			  ORDER BY post_title LIMIT 50",
			'%[cite id="' . $wpdb->esc_like( $uuid ) . '"%'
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

		// Guard against duplicate UUIDs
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

		// Safety check — refuse if still cited in any post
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

	public function ajax_remove_from_post(): void {
		check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

		$uuid           = sanitize_text_field( wp_unslash( $_POST['uuid']           ?? '' ) );
		$post_id        = intval( $_POST['post_id']        ?? 0 );
		$remaining_uses = intval( $_POST['remaining_uses'] ?? -1 ); // JS passes known count

		if ( ! $uuid || ! $post_id ) wp_send_json_error( 'Missing parameters.' );
		if ( ! current_user_can( 'edit_post', $post_id ) ) wp_send_json_error( 'Permission denied.' );

		$post = get_post( $post_id );
		if ( ! $post ) wp_send_json_error( 'Post not found.' );

		$new = preg_replace(
			'/\[cite\s+id="' . preg_quote( $uuid, '/' ) . '"[^\]]*]/i',
			'', $post->post_content, -1, $hits
		);

		if ( $hits ) {
			wp_update_post( [ 'ID' => $post_id, 'post_content' => $new ] );
			clean_post_cache( $post_id );
		}

		// Use JS-supplied remaining count where possible, else recalculate
		if ( $remaining_uses > 0 ) {
			// Other posts still use it — just decrement the stored count
			global $wpdb;
			$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"UPDATE `{$wpdb->prefix}" . self::TABLE . "` SET post_count = GREATEST(0, post_count - 1) WHERE uuid=%s",
				$uuid
			) );
			wp_send_json_success( [ 'deleted' => false ] );
		}

		// Might be the last use — recalculate accurately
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

	// Single-URL check endpoint — called per-URL from JS for progressive UI
	public function ajax_check_links_batch(): void {
		check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

		$uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
		$url  = esc_url_raw( wp_unslash( $_POST['url']  ?? '' ) );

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

// Fall back to GET if HEAD failed or returned a bad code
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

			// Validate URL before attempting request
			if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
				$result[ $uuid ] = 'broken';
				continue;
			}

			// Only allow http/https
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

			// Persist immediately so partial results survive a timeout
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

	// ─────────────────────────────────────────────────────────────────────────
	// LIBRARY PAGE
	// ─────────────────────────────────────────────────────────────────────────

	public function add_library_menu(): void {
		add_menu_page(
			'Citation Library', 'Citations', 'manage_options',
			'citekit-library', [ $this, 'render_library_page' ],
			'dashicons-book-alt', 25
		);
		add_submenu_page(
			'citekit-library',
			'CiteKit Settings', 'Settings', 'manage_options',
			'citekit-settings', [ $this, 'render_settings_page' ]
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

					<!-- Bibliography -->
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

				<div class="ck-settings-footer">
					<?php submit_button( 'Save settings', 'primary', 'submit', false, [ 'class' => 'ck-btn ck-btn-primary' ] ); ?>
				</div>

			</form>
		</div>
		<?php
	}

	public function render_library_page(): void {
		global $wpdb;
		$t    = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT * FROM `$t` ORDER BY author, title"
		);

		$total_refs       = count( $rows );
		// Both metrics derived from post_count column — zero extra queries
		$posts_with_cites = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT COUNT(DISTINCT ID) FROM {$wpdb->posts}
			  WHERE post_status='publish' AND post_content LIKE '%[cite %'"
		);
		$unused = 0;
		foreach ( $rows as $r ) {
			if ( ( $r->post_count ?? 0 ) === 0 || ( $r->post_count ?? 0 ) === '0' ) $unused++;
		}

		// Build existing IDs list for JS conflict detection
		$existing_ids = array_map( fn( $r ) => $r->uuid, $rows );
		// Last check timestamp — use most recent across all rows
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$last_checked = $wpdb->get_var( "SELECT MAX(link_checked_at) FROM `$t` WHERE link_checked_at IS NOT NULL" );
		?>
		<div class="ck-wrap">

			<!-- PAGE TITLE ROW -->
			<div class="ck-page-header">
				<div class="ck-page-header-left">
					<h1 class="ck-page-title">Your CiteKit Reference Library</h1>
				</div>
				<div class="ck-page-header-right">
					<button class="ck-btn ck-btn-primary" id="ck-open-add">
						<svg width="11" height="11" viewBox="0 0 16 16" fill="none"><path d="M8 2v12M2 8h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
						Add Reference
					</button>
				</div>
			</div>

			<!-- METRICS -->
			<div class="ck-metrics">
				<div class="ck-metric ck-metric--blue">
					<div class="ck-metric-num"><?php echo esc_html( $total_refs ); ?></div>
					<div class="ck-metric-label">Total references</div>
				</div>
				<div class="ck-metric ck-metric--green">
					<div class="ck-metric-num"><?php echo esc_html( $posts_with_cites ); ?></div>
					<div class="ck-metric-label">Posts citing sources</div>
				</div>
				<div class="ck-metric ck-metric--amber">
					<div class="ck-metric-num"><?php echo esc_html( $unused ); ?></div>
					<div class="ck-metric-label">Unused references</div>
				</div>
			</div>

			<!-- INSTRUCTIONS ACCORDION -->
			<div class="ck-instructions">
				<div class="ck-instr-header" id="ckInstrHeader" role="button" aria-expanded="false">
					<div class="ck-instr-title">
						<div class="ck-instr-icon">
							<svg width="12" height="12" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6.5" stroke="#1c6ef3" stroke-width="1.5"/><path d="M8 7v4" stroke="#1c6ef3" stroke-width="1.5" stroke-linecap="round"/><circle cx="8" cy="4.8" r=".75" fill="#1c6ef3"/></svg>
						</div>
						How to use CiteKit
					</div>
					<svg class="ck-chevron" id="ckChevron" width="14" height="14" viewBox="0 0 16 16" fill="none">
						<path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
				</div>
				<div class="ck-instr-body" id="ckInstrBody">
					<div class="ck-steps">
						<div class="ck-step">
							<div class="ck-step-num">1</div>
							<div class="ck-step-text">Click <strong>Add Reference</strong> above. Set a custom ID or leave blank — a UUID will be assigned automatically.</div>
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
				</div>
			</div>

			<!-- TOOLBAR -->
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

			<!-- TABLE CARD -->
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

							// Determine display status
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
											<?php echo esc_html( $post_count . ' ' . _n( 'post', 'posts', $post_count, 'reference-manager' ) ); ?>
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

		<!-- ADD REFERENCE MODAL -->
		<div class="ck-overlay" id="ckAddOverlay">
			<div class="ck-modal">
				<div class="ck-modal-header">
					<div class="ck-modal-title">Add reference</div>
					<button class="ck-modal-close" data-close="ckAddOverlay">&times;</button>
				</div>
				<div class="ck-modal-body">
					<div class="ck-field">
						<label>Reference ID <span class="ck-field-optional">(optional)</span></label>
						<input type="text" id="ckFieldId" placeholder="e.g. smith-2024 — leave blank for auto UUID">
						<div class="ck-id-feedback" id="ckIdFeedback">Leave blank to auto-assign a UUID.</div>
					</div>
					<div class="ck-field">
						<label>Title <span class="ck-field-required">*</span></label>
						<input type="text" id="ckFieldTitle" placeholder="Full title of the source">
					</div>
					<div class="ck-field-row">
						<div class="ck-field">
							<label>Author(s)</label>
							<input type="text" id="ckFieldAuthor" placeholder="Last, First">
						</div>
						<div class="ck-field">
							<label>Year</label>
							<input type="text" id="ckFieldYear" placeholder="2025">
						</div>
					</div>
					<div class="ck-field">
						<label>Source URL</label>
						<input type="url" id="ckFieldUrl" placeholder="https://…">
					</div>
				</div>
				<div class="ck-modal-footer">
					<button class="ck-btn ck-btn-ghost" data-close="ckAddOverlay">Cancel</button>
					<button class="ck-btn ck-btn-primary" id="ckSaveRef">Save reference</button>
				</div>
			</div>
		</div>

		<script>
		(function($){

			// Existing IDs for conflict detection
			var existingIds = <?php echo wp_json_encode( $existing_ids ); ?>;
			var idValid = true;

			// ── INSTRUCTIONS ACCORDION ──────────────────────────────────────
			$('#ckInstrHeader').on('click', function(){
				var open = $('#ckInstrBody').toggleClass('ck-open').hasClass('ck-open');
				$('#ckChevron').toggleClass('ck-open', open);
				$(this).attr('aria-expanded', open);
			});

			// ── SEARCH & FILTER ─────────────────────────────────────────────
			function applyFilters() {
				var q      = $('#ckSearch').val().toLowerCase();
				var status = $('#ckFilterStatus').val().toLowerCase();
				var visible = 0;

				$('#ckBody tr').each(function(){
					var $row    = $(this);
					var text    = $row.text().toLowerCase();
					var rowSt   = ($row.data('status') || '').toLowerCase();
					var unused  = $row.data('unused') == 1;
					var matchQ  = !q || text.includes(q);
					var matchS  = !status || rowSt === status;

					if (matchQ && matchS) {
						$row.removeClass('ck-row-hidden');
						visible++;
					} else {
						$row.addClass('ck-row-hidden');
					}
				});

				var total = $('#ckBody tr').length;
				var $cnt  = $('#ckFooterCount');
				if (!q && !status) {
					$cnt.text('Showing ' + total + ' references');
				} else {
					$cnt.text(visible + ' match' + (visible !== 1 ? 'es' : '') + ' found');
				}
			}

			$('#ckSearch').on('input', applyFilters);
			$('#ckFilterStatus').on('change', applyFilters);

			// ── SORT ────────────────────────────────────────────────────────
			var sortDir = {};
			$(document).on('click', '.ck-th-sort', function(){
				var col = parseInt($(this).data('col'), 10);
				sortDir[col] = !sortDir[col];
				var tbody = document.getElementById('ckBody');
				var rows  = Array.from(tbody.querySelectorAll('tr'));
				rows.sort(function(a, b){
					var aT = a.cells[col] ? a.cells[col].textContent.trim() : '';
					var bT = b.cells[col] ? b.cells[col].textContent.trim() : '';
					var aV = isNaN(aT) ? aT.toLowerCase() : +aT;
					var bV = isNaN(bT) ? bT.toLowerCase() : +bT;
					if (aV < bV) return sortDir[col] ? -1 :  1;
					if (aV > bV) return sortDir[col] ?  1 : -1;
					return 0;
				});
				rows.forEach(function(r){ tbody.appendChild(r); });
			});

			// ── MODAL HELPERS ────────────────────────────────────────────────
			function openOverlay(id)  { $('#' + id).addClass('ck-overlay-open'); }
			function closeOverlay(id) {
				$('#' + id).removeClass('ck-overlay-open');
				if (id === 'ckAddOverlay') resetAddForm();
			}

			$(document).on('click', '[data-close]', function(){
				closeOverlay($(this).data('close'));
			});

			$(document).on('click', '.ck-overlay', function(e){
				if ($(e.target).hasClass('ck-overlay')) {
					closeOverlay($(e.target).attr('id'));
				}
			});

			$(document).on('keydown', function(e){
				if (e.key === 'Escape') {
					$('.ck-overlay-open').each(function(){
						closeOverlay($(this).attr('id'));
					});
				}
			});

			// ── USED IN MODAL ────────────────────────────────────────────────
			var currentModalUuid = '';

			$(document).on('click', '.ck-used-in-btn', function(){
				currentModalUuid = $(this).data('uuid');
				openPostsModal(currentModalUuid, $(this).closest('tr'));
			});

			function openPostsModal(uuid, $tableRow) {
				var title = $tableRow ? ($tableRow.data('title') || '') : '';

				$('#ckPostsRefBar').html(
					'<svg width="12" height="12" viewBox="0 0 16 16" fill="none" style="flex-shrink:0"><rect x="2" y="2" width="12" height="12" rx="2" stroke="currentColor" stroke-width="1.3"/><path d="M5 6h6M5 8.5h4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>' +
					'<span><strong>' + esc(title) + '</strong>&ensp;&middot;&ensp;<code class="ck-ref-id-sm">' + esc(uuid) + '</code></span>'
				);
				$('#ckPostsList').html('<p class="ck-modal-loading">Loading\u2026</p>');
				$('#ckPostsModalTitle').text('Posts using this reference');
				openOverlay('ckPostsOverlay');

				$.post(citekitAjax.ajax_url, {
					action: 'citekit_used_in',
					nonce:  citekitAjax.nonce,
					uuid:   currentModalUuid
				}).done(function(resp){
					if (!resp.success) {
						$('#ckPostsList').html('<p class="ck-modal-error">Could not load posts.</p>');
						return;
					}
					var posts = resp.data;
					$('#ckPostsModalTitle').text(posts.length + ' post' + (posts.length !== 1 ? 's' : '') + ' using this reference');
					if (!posts || posts.length === 0) {
						$('#ckPostsList').html('<div class="ck-posts-empty">This reference isn\'t cited in any posts yet.</div>');
						return;
					}
					var items = posts.map(function(p){
						var badge = p.status !== 'publish'
							? ' <span class="ck-post-status">' + esc(p.status) + '</span>' : '';
						return '<div class="ck-post-row" data-post-id="' + p.id + '">' +
							'<div style="min-width:0"><span class="ck-post-title">' + esc(p.title) + '</span>' + badge + '</div>' +
							'<div class="ck-post-row-actions">' +
							'<a href="' + esc(p.url) + '" class="ck-post-edit" target="_blank">' +
							'<svg width="11" height="11" viewBox="0 0 16 16" fill="none"><path d="M11 2l3 3-9 9H2v-3l9-9z" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/></svg>' +
							'Edit</a>' +
							'<button class="ck-post-remove-btn" data-post-id="' + p.id + '" data-uuid="' + esc(currentModalUuid) + '">' +
							'<svg width="11" height="11" viewBox="0 0 16 16" fill="none"><path d="M2 4h12M5 4V2h6v2M6 7v5M10 7v5M3 4l1 9h8l1-9" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
							'Remove</button>' +
							'</div>' +
							'</div>';
					}).join('');
					$('#ckPostsList').html(items);
				}).fail(function(){
					$('#ckPostsList').html('<p class="ck-modal-error">Request failed.</p>');
				});
			}

			// ── DELETE REFERENCE (global) ────────────────────────────────────
			$(document).on('click', '.ck-delete-btn', function(){
				var $btn  = $(this);
				var uuid  = $btn.data('uuid');
				var $row  = $btn.closest('tr');
				var title = $row.data('title') || uuid;

				if (!confirm('Delete "' + title + '" from the reference library?\n\nThis cannot be undone.')) return;

				$btn.prop('disabled', true);
				$.post(citekitAjax.ajax_url, {
					action: 'citekit_delete_reference',
					nonce:  citekitAjax.nonce,
					uuid:   uuid
				}).done(function(resp){
					if (resp.success) {
						$row.fadeOut(200, function(){ $(this).remove(); });
						var total = $('#ckBody tr:visible').length;
						$('#ckFooterCount').text('Showing ' + total + ' references');
					} else {
						alert(resp.data || 'Could not delete reference.');
						$btn.prop('disabled', false);
					}
				}).fail(function(){
					alert('Request failed.');
					$btn.prop('disabled', false);
				});
			});

			// ── REMOVE FROM POST (from modal) ────────────────────────────────
			$(document).on('click', '.ck-post-remove-btn', function(){
				var $btn    = $(this);
				var uuid    = $btn.data('uuid');
				var post_id = $btn.data('post-id');
				var $row    = $btn.closest('.ck-post-row');

				if (!confirm('Remove this citation from the post?')) return;

				$btn.prop('disabled', true);
				var remainingUses = $('#ckPostsList .ck-post-row').length - 1;
				$.post(citekitAjax.ajax_url, {
					action:         'citekit_remove_from_post',
					nonce:          citekitAjax.nonce,
					uuid:           uuid,
					post_id:        post_id,
					remaining_uses: remainingUses
				}).done(function(resp){
					if (!resp.success) {
						alert(resp.data || 'Could not remove citation.');
						$btn.prop('disabled', false);
						return;
					}
					// Remove this post row from modal
					$row.fadeOut(150, function(){ $(this).remove(); });

					// If reference was fully deleted, close modal and remove table row
					if (resp.data && resp.data.deleted) {
						setTimeout(function(){
							closeOverlay('ckPostsOverlay');
							$('#ckBody tr[data-uuid="' + uuid + '"]').fadeOut(200, function(){ $(this).remove(); });
							var total = $('#ckBody tr:visible').length;
							$('#ckFooterCount').text('Showing ' + total + ' references');
						}, 300);
					} else {
						// Update post count in table row
						var remaining = $('#ckPostsList .ck-post-row').length - 1;
						var $tableRow = $('#ckBody tr[data-uuid="' + uuid + '"]');
						if (remaining > 0) {
							$tableRow.find('.ck-used-in-btn').text(remaining + ' ' + (remaining === 1 ? 'post' : 'posts'));
							$('#ckPostsModalTitle').text(remaining + ' post' + (remaining !== 1 ? 's' : '') + ' using this reference');
						} else {
							// No more posts — update to show dash and add delete button
							$tableRow.find('td:nth-child(5)').html('<span class="ck-used-none">—</span>');
							$tableRow.find('.ck-actions-cell').html(
								'<button class="ck-delete-btn" data-uuid="' + uuid + '" title="Delete reference">' +
								'<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M2 4h12M5 4V2h6v2M6 7v5M10 7v5M3 4l1 9h8l1-9" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
								'</button>'
							);
							closeOverlay('ckPostsOverlay');
						}
					}
				}).fail(function(){
					alert('Request failed.');
					$btn.prop('disabled', false);
				});
			});
			// ── CHECK LINK HEALTH (progressive — one URL at a time) ─────────
			$('#ck-check-links').on('click', function(){
				var $btn = $(this);

				// Collect all rows that have a URL to check
				var queue = [];
				$('#ckBody tr').each(function(){
					var uuid = $(this).data('uuid');
					var url = $(this).data('url');
					if ( url ) {
						queue.push({ uuid: uuid, url: url });
					}
				});

				if (!queue.length) return;

				$btn.prop('disabled', true);
				var total    = queue.length;
				var done     = 0;
				var lastDate = '';

				function updateBtn() {
					$btn.html(
						'<svg width="13" height="13" viewBox="0 0 24 24" fill="none" class="ck-spin"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2" stroke-dasharray="56" stroke-dashoffset="14"/></svg> ' +
						'Checking ' + done + '\u202f/\u202f' + total + '\u2026'
					);
				}

				updateBtn();

				function checkNext() {
					if (!queue.length) {
						// All done
						$btn.prop('disabled', false).html(
							'<svg width="12" height="12" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6" stroke="currentColor" stroke-width="1.5"/><path d="M8 5v3l2 2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg> Check link health'
						);
						if (lastDate) {
							var d = new Date(lastDate.replace(' ', 'T'));
							$('#ck-last-checked').text('Last checked ' + d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })).show();
						}
						applyFilters();
						return;
					}

					var item = queue.shift();
					$.post(citekitAjax.ajax_url, {
						action: 'citekit_check_links_batch',
						nonce:  citekitAjax.nonce,
						uuid:   item.uuid,
						url:    item.url
					}).done(function(resp){
						if (resp.success) {
							var uuid   = resp.data.uuid;
							var status = resp.data.status;
							lastDate   = resp.data.checked_at || lastDate;

							var $cell = $('.ck-status-cell[data-uuid="' + uuid + '"]');
							var $row  = $cell.closest('tr');
							if (status === 'live') {
								$cell.html('<span class="ck-badge ck-badge--live"><span class="ck-dot"></span>Live</span>');
								$row.data('status', 'live');
							} else {
								$cell.html('<span class="ck-badge ck-badge--broken"><span class="ck-dot"></span>Broken</span>');
								$row.data('status', 'broken');
							}
						}
					}).always(function(){
						done++;
						updateBtn();
						// Small gap between requests to avoid hammering
						setTimeout(checkNext, 150);
					});
				}

				checkNext();
			});

			// ── ADD REFERENCE MODAL ──────────────────────────────────────────
			$('#ck-open-add').on('click', function(){ openOverlay('ckAddOverlay'); });

			function resetAddForm(){
				$('#ckFieldId, #ckFieldTitle, #ckFieldAuthor, #ckFieldYear, #ckFieldUrl').val('');
				$('#ckFieldId').removeClass('ck-input-ok ck-input-error');
				$('#ckIdFeedback').attr('class','ck-id-feedback').text('Leave blank to auto-assign a UUID.');
				$('#ckSaveRef').prop('disabled', false);
				idValid = true;
			}

			$('#ckFieldId').on('input', function(){
				var val = $(this).val().trim();
				var $fb = $('#ckIdFeedback');

				if (!val) {
					$(this).removeClass('ck-input-ok ck-input-error');
					$fb.attr('class','ck-id-feedback').text('Leave blank to auto-assign a UUID.');
					idValid = true;
					$('#ckSaveRef').prop('disabled', false);
					return;
				}

				var conflict = existingIds.find(function(id){ return id.toLowerCase() === val.toLowerCase(); });
				if (conflict) {
					$(this).removeClass('ck-input-ok').addClass('ck-input-error');
					$fb.attr('class','ck-id-feedback ck-id-feedback--error').html(
						'<svg width="12" height="12" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6" stroke="currentColor" stroke-width="1.5"/><path d="M8 5.5v3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/><circle cx="8" cy="11" r=".7" fill="currentColor"/></svg> ID already in use — choose a different one.'
					);
					idValid = false;
					$('#ckSaveRef').prop('disabled', true);
				} else {
					$(this).removeClass('ck-input-error').addClass('ck-input-ok');
					$fb.attr('class','ck-id-feedback ck-id-feedback--ok').html(
						'<svg width="12" height="12" viewBox="0 0 16 16" fill="none"><path d="M3 8l3 3 7-7" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg> ID available'
					);
					idValid = true;
					$('#ckSaveRef').prop('disabled', false);
				}
			});

			$('#ckSaveRef').on('click', function(){
				if (!idValid) return;
				var title = $('#ckFieldTitle').val().trim();
				if (!title) { alert('Please enter a title.'); return; }

				var rawId  = $('#ckFieldId').val().trim();
				var id     = rawId || ckUUID();
				var author = $('#ckFieldAuthor').val().trim();
				var year   = $('#ckFieldYear').val().trim();

				// Optimistically add row to table
				var $tr = $('<tr>')
					.attr('data-uuid', id)
					.attr('data-title', title)
					.attr('data-status', 'unchecked')
					.attr('data-unused', '1');

				$tr.html(
					'<td><span class="ck-ref-id">' + esc(id) + '</span></td>' +
					'<td><span class="ck-ref-title">' + esc(title) + '</span>' +
					(author ? '<span class="ck-ref-meta">' + esc(author) + '</span>' : '') + '</td>' +
					'<td class="ck-ref-year">' + esc(year || '—') + '</td>' +
					'<td class="ck-status-cell" data-uuid="' + esc(id) + '"><span class="ck-badge ck-badge--unchecked"><span class="ck-dot"></span>Unchecked</span></td>' +
					'<td><span class="ck-used-none">—</span></td>' +
					'<td style="text-align:right"><span class="ck-edit-hint">' +
					'<svg width="11" height="11" viewBox="0 0 16 16" fill="none" style="flex-shrink:0"><path d="M11 2l3 3-9 9H2v-3l9-9z" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/></svg>' +
					'Open post to edit or delete</span></td>'
				);

				$('#ckBody').append($tr);
				existingIds.push(id);
				closeOverlay('ckAddOverlay');
				applyFilters();

				// Post to WP via AJAX
				$.post(citekitAjax.ajax_url, {
					action: 'citekit_add_reference',
					nonce:  citekitAjax.nonce,
					uuid:   id,
					title:  title,
					author: author,
					year:   year,
					url:    $('#ckFieldUrl').val().trim()
				});
			});

			// ── METABOX: REMOVE ──────────────────────────────────────────────
			$(document).on('click', '.ck-remove', function(){
				if (!confirm('Remove this citation from the post?')) return;
				var $btn   = $(this);
				var uuid   = $btn.data('uuid');
				var postID = $('#post_ID').val() || citekitAjax.post_id || 0;
				$btn.prop('disabled', true);
				$.post(citekitAjax.ajax_url, {
					action:  'citekit_remove_cite',
					nonce:   citekitAjax.nonce_box,
					uuid:    uuid,
					post_id: postID
				}).done(function(resp){
					if (resp.success) {
						$btn.closest('tr').fadeOut(200, function(){ $(this).remove(); });
					} else {
						alert(resp.data || 'Could not remove citation.');
						$btn.prop('disabled', false);
					}
				});
			});

			// ── TOOLTIP HOVER ────────────────────────────────────────────────
			var $activeTip = null;
			$(document)
				.on('mouseenter', '.ck-tooltip-wrapper', function(e){
					$activeTip = $(this).find('.ck-tooltip');
					if ($activeTip.length) $activeTip.css({ display:'block', top: e.clientY+12, left: e.clientX+12 });
				})
				.on('mousemove', '.ck-tooltip-wrapper', function(e){
					if ($activeTip && $activeTip.length) $activeTip.css({ top: e.clientY+12, left: e.clientX+12 });
				})
				.on('mouseleave', '.ck-tooltip-wrapper', function(){
					if ($activeTip && $activeTip.length) { $activeTip.hide(); $activeTip = null; }
				});

			// ── UTILS ────────────────────────────────────────────────────────
			function esc(s) {
				return $('<div>').text(String(s || '')).html();
			}

			function ckUUID() {
				return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c){
					var r = Math.random() * 16 | 0;
					return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
				});
			}

		})(jQuery);
		</script>
		<?php
	}

	// ─────────────────────────────────────────────────────────────────────────
	// SHORTCODES
	// ─────────────────────────────────────────────────────────────────────────

	public function sc_cite( array $a ): string {
		$a = shortcode_atts( [ 'id' => '' ], $a );
		if ( ! $a['id'] ) return '';
		$n = $this->citation_number( $a['id'] );
		return '<sup class="ck-cite" id="ref-' . esc_attr( $a['id'] ) .
		       '"><a href="#cite-' . esc_attr( $a['id'] ) . '">[' . $n . ']</a></sup>';
	}

	public function sc_tooltip( $atts, string $content = '' ): string {
		$tip = trim( wp_kses_post( $content ) );
		return $tip === ''
			? ''
			: '<span class="ck-footnote" tabindex="0"><sup>†</sup><span class="ck-footnote-popup">' . $tip . '</span></span>';
	}

	public function sc_bibliography( array $atts, ?string $content = null ): string {
		$default_style = get_option( 'citekit_bib_style', 'apa' );
		$default_title = get_option( 'citekit_bib_title', 'Works Cited' );

		$atts  = shortcode_atts( [ 'style' => $default_style, 'title' => $default_title ], $atts );
		$style = in_array( strtolower( $atts['style'] ), self::STYLES, true ) ? strtolower( $atts['style'] ) : $default_style;
		$title = trim( $atts['title'] );

		if ( $content !== null && trim( $content ) !== '' ) {
			$items = array_filter( array_map( 'trim', preg_split( '/;\s*|\R/', $content ) ) );
			if ( ! $items ) return '';
			return '<div class="ck-bibliography-wrapper"><span class="ck-bibliography-title">' .
			       esc_html( $title ) . '</span><ol class="ck-bibliography"><li>' .
			       implode( '</li><li>', array_map( 'esc_html', $items ) ) . '</li></ol></div>';
		}

		global $post, $wpdb;
		if ( ! $post ) return '';
		$ids = $this->extract_ids( $post->post_content );
		if ( ! $ids ) return '';

		$t = $wpdb->prefix . self::TABLE;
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
			  esc_html( $title ) . '</span><ol class="ck-bibliography">' . $out . '</ol></div>'
			: '';
	}

	// ─────────────────────────────────────────────────────────────────────────
	// ─────────────────────────────────────────────────────────────────────────
	// HELPERS
	// ─────────────────────────────────────────────────────────────────────────

	private function extract_ids( string $html ): array {
		if ( ! preg_match_all( '/\[cite\s+id="([^"]+)"/i', $html, $m ) ) return [];
		return array_unique( $m[1] );
	}

	private function citation_number( string $uuid ): int {
		global $post;
		if ( ! $post ) return 0;
		$list = $this->extract_ids( $post->post_content );
		$idx  = array_search( $uuid, $list, true );
		return $idx === false ? 0 : $idx + 1;
	}

	private function uuid_in_use( string $uuid ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT ID FROM {$wpdb->posts}
			  WHERE post_status NOT IN('trash','auto-draft','inherit')
			    AND post_content LIKE %s LIMIT 1",
			'%[cite id="' . $wpdb->esc_like( $uuid ) . '"%'
		) );
	}

	private function uuid_in_use_excluding( string $uuid, int $exclude_post_id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT ID FROM {$wpdb->posts}
			  WHERE post_status NOT IN('trash','auto-draft','inherit')
			    AND ID != %d
			    AND post_content LIKE %s LIMIT 1",
			$exclude_post_id,
			'%[cite id="' . $wpdb->esc_like( $uuid ) . '"%'
		) );
	}

	// Recalculate and store post_count for a specific UUID
	private function update_post_count( string $uuid ): void {
		global $wpdb;
		$count = (int) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT COUNT(DISTINCT ID) FROM {$wpdb->posts}
			  WHERE post_status NOT IN('trash','auto-draft','inherit')
			    AND post_content LIKE %s",
			'%[cite id="' . $wpdb->esc_like( $uuid ) . '"%'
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
