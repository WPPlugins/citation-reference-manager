<?php
/**
 * Plugin Name:       CiteKit – Citation and Reference Manager
 * Plugin URI:        https://citekit.com
 * Description:       Easily manage your references and sources with inline citations, create tooltip notes, and auto‑generate bibliographies (APA, MLA, Chicago, Harvard, IEEE).
 * Version:           1.0.0
 * Author:            writerspress
 * Author URI:        https://profiles.wordpress.org/writerspress/
 * Requires PHP:      7.4
 * Text Domain:       reference-manager
 * License: GPLv2 or later  
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html  
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Manager {

	private const TABLE  = 'citekit_citations';
	private const STYLES = [ 'apa','mla','chicago-ad','chicago-nb','harvard','ieee' ];

	private string $url;
	private string $dir;
	private static ?self $instance = null;

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	private function __construct() {

		$this->url = plugin_dir_url( __FILE__ );
		$this->dir = plugin_dir_path( __FILE__ );

		add_action( 'wp_enqueue_scripts',        [ $this, 'enqueue_front' ] );
		add_action( 'admin_enqueue_scripts',     [ $this, 'enqueue_admin' ] );

		register_activation_hook(   __FILE__, [ $this, 'create_table' ] );
		register_activation_hook(   __FILE__, [ $this, 'schedule_cleanup' ] );
		register_deactivation_hook( __FILE__, [ $this, 'unschedule_cleanup' ] );
		add_action( 'citekit_daily_cleanup',     [ $this, 'daily_cleanup' ] );

		add_action( 'save_post',    [ $this, 'process_post' ], 10, 3 );
		add_action( 'add_meta_boxes', [ $this, 'add_meta_box' ] );
		add_action( 'save_post',    [ $this, 'save_meta_box' ], 50 );

		add_action( 'wp_ajax_citekit_remove_cite', [ $this, 'ajax_remove_cite' ] );
		add_action( 'wp_ajax_citekit_save_row',    [ $this, 'ajax_save_row'  ] );

		add_action( 'admin_menu', [ $this, 'add_library_menu' ] );

		add_shortcode( 'cite',         [ $this, 'sc_cite' ] );
		add_shortcode( 'tooltip',       [ $this, 'sc_tooltip' ] );
		add_shortcode( 'bibliography', [ $this, 'sc_bibliography' ] );
	}

	public function enqueue_front(): void {
		wp_enqueue_style(  'citekit-tooltip',  $this->url.'assets/css/tooltip.css', [], filemtime( $this->dir.'assets/css/tooltip.css' ) );
		wp_enqueue_script( 'citekit-tooltip',  $this->url.'assets/js/tooltip.js',   [ 'jquery' ], filemtime( $this->dir.'assets/js/tooltip.js' ), true );
	}

	public function enqueue_admin( string $hook ): void {

		$is_library = str_contains( $hook, 'citekit-library' );
		$is_editor  = in_array( $hook, [ 'post.php', 'post-new.php' ], true );
		if ( ! $is_library && ! $is_editor ) return;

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
		if ( $is_editor && function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
			if ( $screen && $screen->post_type ) {
				$post = get_post();
				if ( $post instanceof \WP_Post ) {
					$post_id = $post->ID;
				}
			}
		}
wp_localize_script(
    'citekit-admin',
    'citekitAjax',
    [
        'ajax_url'          => admin_url( 'admin-ajax.php' ),
        'citekit_lib_nonce' => wp_create_nonce( 'citekit_lib_nonce' ),
        'citekit_box_nonce' => wp_create_nonce( 'citekit_box_nonce' ),
        'nonce'             => wp_create_nonce( 'citekit_lib_nonce' ),
        'nonce_box'         => wp_create_nonce( 'citekit_box_nonce' ),
        'post_id'           => $post_id,
    ]
);


	}

	public function create_table(): void {
		global $wpdb;
		$t = $wpdb->prefix . self::TABLE;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) return;

		$sql = "CREATE TABLE `$t` (
			uuid   CHAR(36)      PRIMARY KEY,
			author VARCHAR(255)  DEFAULT '',
			title  TEXT,
			year   VARCHAR(10)   DEFAULT '',
			url    TEXT
		) {$wpdb->get_charset_collate()};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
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
		global $wpdb; $t = $wpdb->prefix . self::TABLE;
		foreach ( $wpdb->get_col( "SELECT uuid FROM `$t`" ) as $u ) {
			if ( ! $this->uuid_in_use( $u ) ) {
				$wpdb->delete( $t, [ 'uuid' => $u ], [ '%s' ] );
			}
		}
	}

	public function process_post( int $post_id, WP_Post $post, bool $update ): void {

		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) return;

		$changed = false;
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

		global $wpdb; $t = $wpdb->prefix . self::TABLE;
		$now = $this->extract_ids( $new_html );
		foreach ( $now as $u ) {
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `$t` (uuid) VALUES (%s)", $u ) );
		}

		foreach ( array_diff( $this->extract_ids( $post->post_content ), $now ) as $u ) {
			if ( ! $this->uuid_in_use( $u ) ) {
				$wpdb->delete( $t, [ 'uuid' => $u ], [ '%s' ] );
			}
		}
	}

	public function add_meta_box(): void {
		add_meta_box( 'citekit_citations', 'Citations in this Post',
			[ $this, 'render_meta_box' ], [ 'post', 'page' ] );
	}

	public function render_meta_box( WP_Post $post ): void {

		$ids = $this->extract_ids( $post->post_content );
		if ( ! $ids ) {
			echo '<p>No <code>[cite]</code> shortcodes.</p>'; return;
		}

		global $wpdb; $t = $wpdb->prefix . self::TABLE;
		wp_nonce_field( 'citekit_box_nonce', 'citekit_box_nonce' );

		echo '<table class="widefat striped"><thead><tr>
			<th>ID</th><th>Author</th><th>Title</th><th style="width:8%">Year</th>
			<th>URL</th><th>Actions</th></tr></thead><tbody>';

		foreach ( $ids as $u ) {
			$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE uuid=%s", $u ) )
			     ?: (object)['author'=>'','title'=>'','year'=>'','url'=>''];

			printf(
				'<tr class="citebox" data-uuid="%1$s">
				   <td><input name="ck_uuid[%1$s]"  value="%1$s" class="regular-text code ck-uuid"
				              pattern="[0-9a-fA-F\-]{36}" title="Valid UUID"></td>
				   <td><input name="ck_author[%1$s]" value="%2$s" class="regular-text"></td>
				   <td><input name="ck_title[%1$s]"  value="%3$s" class="regular-text"></td>
				   <td><input name="ck_year[%1$s]"   value="%4$s" style="width:70px"></td>
				   <td><input name="ck_url[%1$s]"    value="%5$s" class="regular-text"></td>
				   <td>
				       <button type="button" class="button ck-remove" data-uuid="%1$s">Remove</button>
				   </td>
				 </tr>',
				esc_attr( $u ), esc_attr( $r->author ), esc_attr( $r->title ),
				esc_attr( $r->year ), esc_attr( $r->url )
			);
		}
		echo '</tbody></table>';
	}

	public function save_meta_box( int $post_id ): void {

		if (
			empty( $_POST['citekit_box_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['citekit_box_nonce'] ?? '' ) ), 'citekit_box_nonce' ) ||
			! current_user_can( 'edit_post', $post_id )
		) { return; }

$uuids   = isset( $_POST['ck_uuid'] )   ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_uuid'] ) )   : [];
$authors = isset( $_POST['ck_author'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_author'] ) ) : [];
$titles  = isset( $_POST['ck_title'] )  ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_title'] ) )  : [];
$years   = isset( $_POST['ck_year'] )   ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_year'] ) )   : [];
$urls    = isset( $_POST['ck_url'] )    ? array_map( 'esc_url_raw',         wp_unslash( $_POST['ck_url'] ) )    : [];


		global $wpdb; $t = $wpdb->prefix . self::TABLE;
		$post      = get_post( $post_id );
		$content   = $post->post_content;
		$updated   = false;

		foreach ( $uuids as $old => $new_raw ) {

			$new = trim( $new_raw );
			if ( $new === '' ) {

				$content = preg_replace(
					'/\[cite\s+id="' . preg_quote( $old, '/' ) . '"[^\]]*]/i',
					'',
					$content,
					-1,
					$hits
				);

				if ( $hits ) {
					$updated = true;
				}

				if ( ! $this->uuid_in_use( $old ) ) {
					$wpdb->delete( $t, [ 'uuid' => $old ], [ '%s' ] );
				}

				continue;
			}

			if ( $new !== $old ) {
				$content = preg_replace(
					'/\[cite\s+id="' . preg_quote( $old, '/' ) . '"/i',
					'[cite id="' . esc_attr( $new ) . '"',
					$content,
					-1,
					$hits
				);

				if ( $hits ) {
					$updated = true;
					$wpdb->update(
						$t,
						[ 'uuid' => $new ],
						[ 'uuid' => $old ],
						[ '%s' ],
						[ '%s' ]
					);
				}
			}

			$wpdb->replace(
				$t,
				[
					'uuid'   => $new,
					'author' => sanitize_text_field( $authors[ $old ] ?? '' ),
					'title'  => sanitize_text_field( $titles  [ $old ] ?? '' ),
					'year'   => sanitize_text_field( $years   [ $old ] ?? '' ),
					'url'    => esc_url_raw        ( $urls    [ $old ] ?? '' ),
				],
				[ '%s','%s','%s','%s','%s' ]
			);
		}

		if ( $updated ) {
			remove_action( 'save_post', [ $this, __FUNCTION__ ], 50 );
			wp_update_post( [ 'ID' => $post_id, 'post_content' => $content ] );
			add_action( 'save_post', [ $this, __FUNCTION__ ], 50 );
		}
	}

	public function ajax_remove_cite(): void {
		check_ajax_referer( 'citekit_box_nonce', 'nonce' );
		$post_id = intval( $_POST['post_id'] ?? 0 );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error();
		}

$uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
		if ( ! $uuid ) {
			wp_send_json_error();
		}

		$post    = get_post( $post_id );
		$new     = preg_replace(
			'/\[cite\s+id="' . preg_quote( $uuid, '/' ) . '"[^\]]*]/i',
			'',
			$post->post_content,
			-1,
			$hits
		);

		if ( $hits ) {
			wp_update_post( [
				'ID'           => $post_id,
				'post_content' => $new,
			] );
		}

		if ( ! $this->uuid_in_use( $uuid ) ) {
			global $wpdb;
			$wpdb->delete( $wpdb->prefix . self::TABLE, [ 'uuid' => $uuid ], [ '%s' ] );
		}

		wp_send_json_success();
	}

	public function ajax_save_row(): void {
		check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

$uuid  = sanitize_text_field( wp_unslash( $_POST['uuid']  ?? '' ) );
$field = sanitize_key(        wp_unslash( $_POST['field'] ?? '' ) );
$val   = $field === 'url'
       ? esc_url_raw( wp_unslash( $_POST['value'] ?? '' ) )
       : sanitize_text_field( wp_unslash( $_POST['value'] ?? '' ) );

		if ( ! $uuid || ! in_array( $field, [ 'author','title','year','url' ], true ) ) {
			wp_send_json_error();
		}


		global $wpdb; $t = $wpdb->prefix . self::TABLE;
		$wpdb->query( $wpdb->prepare( "UPDATE `$t` SET `$field`=%s WHERE uuid=%s", $val, $uuid ) );

		wp_send_json_success();
	}

	public function add_library_menu(): void {
		$hook = add_menu_page(
			'Citation Library', 'Citations', 'manage_options',
			'citekit-library', [ $this, 'render_library_page' ],
			'dashicons-book-alt', 25
		);
	}
	public function render_library_page(): void {

		global $wpdb; $t = $wpdb->prefix . self::TABLE;
		$rows = $wpdb->get_results(
			"SELECT * FROM `$t`
			  WHERE author!='' OR title!='' OR year!='' OR url!=''
			  ORDER BY author,title"
		);

		echo '<div class="ck-wrap">
		        <h1 class="ck-h1">Citation Library</h1>
		        <div class="ck-bar">
		          <input type="search" class="ck-search" placeholder="Search citations…">
		        </div>
				<p style="color:#333;"><i>Click a cell to edit a citation</i></p>
		        <div class="ck-table-wrapper">
		          <table class="ck-table">
		            <thead><tr>
		              <th class="ck-check"><input type="checkbox" id="ck-master"></th>
		              <th>Author</th><th>Title</th><th class="ck-year">Year</th><th>URL</th><th class="ck-actions"></th>
		            </tr></thead><tbody>';

		foreach ( $rows as $r ) {
			printf(
				'<tr data-uuid="%1$s">
				   <td><input type="checkbox" class="ck-row"></td>
				   <td contenteditable="true" class="ck-cell" data-field="author">%2$s</td>
				   <td contenteditable="true" class="ck-cell" data-field="title">%3$s</td>
				   <td contenteditable="true" class="ck-cell ck-year" data-field="year">%4$s</td>
				   <td contenteditable="true" class="ck-cell" data-field="url">%5$s</td>
				   <td class="ck-used-in-disabled">—</td>
				 </tr>',
				esc_attr( $r->uuid ), esc_html( $r->author ),
				esc_html( $r->title ), esc_html( $r->year ), esc_html( $r->url )
			);
		}

		echo '</tbody></table></div></div>';
	}

	public function sc_cite( array $a ): string {
		$a = shortcode_atts( [ 'id' => '' ], $a );
		if ( ! $a['id'] ) return '';
		$n = $this->citation_number( $a['id'] );
		return '<sup class="ck-cite" id="ref-' . $a['id'] .
		       '"><a href="#cite-' . $a['id'] . '">[' . $n . ']</a></sup>';
	}

	public function sc_tooltip( $atts, string $content = '' ): string {
		$tip = trim( wp_kses_post( $content ) );
		return $tip === ''
			? ''
			: '<span class="ck-footnote" tabindex="0"><sup>†</sup><span class="ck-footnote-popup">' .
			  $tip . '</span></span>';
	}

	public function sc_bibliography( array $atts, ?string $content = null ): string {

		$atts  = shortcode_atts( [ 'style' => 'apa', 'title' => 'Works Cited' ], $atts );
		$style = in_array( strtolower( $atts['style'] ), self::STYLES, true )
		       ? strtolower( $atts['style'] ) : 'apa';
		$title = trim( $atts['title'] );

		if ( $content !== null && trim( $content ) !== '' ) {
			$items = array_filter( array_map( 'trim', preg_split( '/;\s*|\R/', $content ) ) );
			if ( ! $items ) return '';
			return '<div class="ck-bibliography-wrapper"><span class="ck-bibliography-title">' .
			       esc_html( $title ) .
			       '</span><ol class="ck-bibliography"><li>' .
			       implode( '</li><li>', array_map( 'esc_html', $items ) ) .
			       '</li></ol></div>';
		}

		global $post, $wpdb; if ( ! $post ) return '';
		$ids = $this->extract_ids( $post->post_content );
		if ( ! $ids ) return '';

		$t = $wpdb->prefix . self::TABLE; $out = '';
		foreach ( $ids as $u ) {
			$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE uuid=%s", $u ) );
			if ( ! $r ) continue;
			$out .= '<li id="cite-' . $u . '">' .
			        $this->format_entry( $r, $style ) .
			        ' <a href="#ref-' . $u . '">↩︎</a></div></li>';
		}

		return $out
			? '<div class="ck-bibliography-wrapper"><span class="ck-bibliography-title">' .
			  esc_html( $title ) .
			  '</span><ol class="ck-bibliography">' . $out . '</ol></div>'
			: '';
	}

	private function extract_ids( string $html ): array {
		if ( ! preg_match_all( '/\[cite\s+id="([^"]+)"/i', $html, $m ) ) return [];
		return array_unique( $m[1] );
	}

	private function citation_number( string $uuid ): int {
		global $post; if ( ! $post ) return 0;
		$list = $this->extract_ids( $post->post_content );
		$idx  = array_search( $uuid, $list, true );
		return $idx === false ? 0 : $idx + 1;
	}

	private function uuid_in_use( string $uuid ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts}
			  WHERE post_status NOT IN('trash','auto-draft','inherit')
			    AND post_content LIKE %s
			  LIMIT 1",
			'%' . $wpdb->esc_like( $uuid ) . '%'
		) );
	}

	private function format_entry( stdClass $r, string $s ): string {
		$link = $r->url ? '<div class="ref-links"><a class="ref-link" href="' . esc_url( $r->url ) . '">' . esc_html( $r->url ) . '</a>' : '';
		switch ( $s ) {
			case 'mla':        return esc_html( $r->author ) . '. “' . esc_html( $r->title ) .
			                    '.” ' . esc_html( $r->year ) . '. ' . $link;
			case 'chicago-ad': return esc_html( $r->author ) . '. ' . esc_html( $r->year ) .
			                    '. “' . esc_html( $r->title ) . '.” ' . $link;
			case 'chicago-nb': return esc_html( $r->author ) . ', “' . esc_html( $r->title ) .
			                    '” (' . esc_html( $r->year ) . '), ' . $link . '.';
			case 'harvard':    return esc_html( $r->author ) . ' (' . esc_html( $r->year ) .
			                    ') ' . esc_html( $r->title ) . '. Available at: ' . $link;
			case 'ieee':       return esc_html( $r->author ) . ', “' . esc_html( $r->title ) .
			                    ',” ' . $link . ', ' . esc_html( $r->year ) . '.';
			default:           return esc_html( $r->author ) . '. (' . esc_html( $r->year ) .
			                    '). <em>' . esc_html( $r->title ) . '.</em> ' . $link;
		}
	}
}
CiteKit_Manager::instance();

