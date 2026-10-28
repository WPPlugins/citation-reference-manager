<?php
/**
 * CiteKit — Glossary.
 *
 * A glossary term is a structured record: term → definition (+ optional slug,
 * aliases, concept, related, examples, url). It is a separate data type from a
 * reference (reference → source) and is stored in its own table.
 *
 * Layout of this class:
 *
 *   1. Storage        — table install, CRUD, lookup
 *   2. Normalization  — one canonical entry shape for every input path
 *   3. Parsers        — JSON / CSV / TXT → array of raw entries
 *   4. Serializers    — canonical entries → JSON / CSV / TXT (export)
 *   5. Import         — parse → normalize → validate → upsert, with a report
 *   6. Admin page     — CiteKit → Glossary (list / add / edit / delete / import / export)
 *   7. Editor bridge  — AJAX used by the tooltip "Add to Glossary" toggle
 *   8. Front end      — [glossary] shortcode
 *
 * Everything past the parsers operates on canonical entries only.
 *
 * @package CiteKit
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Glossary {

	private const TABLE      = 'citekit_glossary';
	private const DB_VERSION = '1.0';
	private const PAGE       = 'citekit-glossary';
	private const LIST_DELIM = '|';

	/** Canonical entry keys, in canonical order. */
	private const KEYS = [ 'term', 'slug', 'definition', 'aliases', 'concept', 'related', 'examples', 'url' ];

	private static ?self $instance = null;
	private string $hook = '';

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// init, not admin_init: front-end [glossary] and block registration can
		// query the table before any admin page has ever loaded.
		add_action( 'init',                  [ $this, 'maybe_install' ], 5 );
		add_action( 'admin_menu',            [ $this, 'add_menu' ], 20 );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );

		add_action( 'admin_post_citekit_glossary_save',   [ $this, 'handle_save' ] );
		add_action( 'admin_post_citekit_glossary_delete', [ $this, 'handle_delete' ] );
		add_action( 'admin_post_citekit_glossary_import', [ $this, 'handle_import' ] );
		add_action( 'admin_post_citekit_glossary_export', [ $this, 'handle_export' ] );

		add_action( 'wp_ajax_citekit_glossary_link',   [ $this, 'ajax_link' ] );
		add_action( 'wp_ajax_citekit_glossary_lookup', [ $this, 'ajax_lookup' ] );

		add_shortcode( 'glossary', [ $this, 'sc_glossary' ] );
	}

	/* ------------------------------------------------------------------ */
	/* 1. Storage                                                          */
	/* ------------------------------------------------------------------ */

	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	public function maybe_install(): void {
		if ( get_option( 'citekit_glossary_db_version' ) === self::DB_VERSION ) return;
		$this->create_table();
		update_option( 'citekit_glossary_db_version', self::DB_VERSION );
	}

	private function create_table(): void {
		global $wpdb;
		$t       = $this->table();
		$charset = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE `$t` (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			term        VARCHAR(255) NOT NULL,
			slug        VARCHAR(200) NOT NULL,
			definition  TEXT NOT NULL,
			aliases     TEXT DEFAULT NULL,
			concept     VARCHAR(200) DEFAULT NULL,
			related     TEXT DEFAULT NULL,
			examples    TEXT DEFAULT NULL,
			url         VARCHAR(2048) DEFAULT NULL,
			created_at  DATETIME NOT NULL,
			updated_at  DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY concept (concept)
		) $charset;";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/** Drop table + options. Called from the plugin uninstall cleanup. */
	public static function uninstall( bool $drop_table ): void {
		global $wpdb;
		if ( $drop_table ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . self::TABLE . '`' );
		}
		delete_option( 'citekit_glossary_db_version' );
	}

	/** @return array<int,array> canonical entries, keyed by id */
	public function get_all( string $orderby = 'term' ): array {
		global $wpdb;
		$col  = in_array( $orderby, [ 'term', 'concept', 'updated_at' ], true ) ? $orderby : 'term';
		$rows = $wpdb->get_results( "SELECT * FROM `{$this->table()}` ORDER BY `$col` ASC, term ASC", ARRAY_A ) ?: [];
		$out  = [];
		foreach ( $rows as $r ) {
			$out[ (int) $r['id'] ] = $this->from_row( $r );
		}
		return $out;
	}

	public function get( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE id=%d", $id ), ARRAY_A );
		return $r ? $this->from_row( $r ) : null;
	}

	public function get_by_slug( string $slug ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE slug=%s", $slug ), ARRAY_A );
		return $r ? $this->from_row( $r ) : null;
	}

	/**
	 * Find an existing entry for a term the way the tooltip toggle needs it:
	 * case- and whitespace-insensitive on the term, then by generated slug,
	 * then by alias. Returns null when nothing matches reliably.
	 */
	public function find_by_term( string $term ): ?array {
		$norm = $this->norm_term( $term );
		if ( $norm === '' ) return null;

		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `{$this->table()}` WHERE LOWER(TRIM(term))=%s LIMIT 1", $norm
		), ARRAY_A );
		if ( $r ) return $this->from_row( $r );

		$by_slug = $this->get_by_slug( sanitize_title( $term ) );
		if ( $by_slug ) return $by_slug;

		foreach ( $this->get_all() as $e ) {
			foreach ( $e['aliases'] as $alias ) {
				if ( $this->norm_term( $alias ) === $norm ) return $e;
			}
		}
		return null;
	}

	/**
	 * Insert or update a canonical entry. Pass 'id' to update.
	 * @return int|WP_Error id on success
	 */
	public function save( array $entry ) {
		$entry = $this->normalize( $entry );
		if ( is_wp_error( $entry ) ) return $entry;

		global $wpdb;
		$id   = (int) ( $entry['id'] ?? 0 );
		$now  = current_time( 'mysql' );

		// Slug uniqueness (ignore self when updating).
		$owner = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$this->table()}` WHERE slug=%s", $entry['slug'] ) );
		if ( $owner && (int) $owner !== $id ) {
			return new WP_Error( 'citekit_glossary_slug', sprintf( 'The slug "%s" is already used by another term.', $entry['slug'] ) );
		}

		$data = [
			'term'       => $entry['term'],
			'slug'       => $entry['slug'],
			'definition' => $entry['definition'],
			'aliases'    => $entry['aliases']  ? wp_json_encode( $entry['aliases'] )  : null,
			'concept'    => $entry['concept'] !== '' ? $entry['concept'] : null,
			'related'    => $entry['related']  ? wp_json_encode( $entry['related'] )  : null,
			'examples'   => $entry['examples'] ? wp_json_encode( $entry['examples'] ) : null,
			'url'        => $entry['url'] !== '' ? $entry['url'] : null,
			'updated_at' => $now,
		];

		if ( $id ) {
			$ok = $wpdb->update( $this->table(), $data, [ 'id' => $id ] );
			return $ok === false ? new WP_Error( 'citekit_glossary_db', 'Could not update the glossary term.' ) : $id;
		}
		$data['created_at'] = $now;
		$ok = $wpdb->insert( $this->table(), $data );
		return $ok === false ? new WP_Error( 'citekit_glossary_db', 'Could not save the glossary term.' ) : (int) $wpdb->insert_id;
	}

	public function delete( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( $this->table(), [ 'id' => $id ] );
	}

	private function from_row( array $r ): array {
		return [
			'id'         => (int) $r['id'],
			'term'       => (string) $r['term'],
			'slug'       => (string) $r['slug'],
			'definition' => (string) $r['definition'],
			'aliases'    => $this->json_list( $r['aliases'] ),
			'concept'    => (string) ( $r['concept'] ?? '' ),
			'related'    => $this->json_list( $r['related'] ),
			'examples'   => $this->json_list( $r['examples'] ),
			'url'        => (string) ( $r['url'] ?? '' ),
			'created_at' => (string) $r['created_at'],
			'updated_at' => (string) $r['updated_at'],
		];
	}

	private function json_list( $v ): array {
		if ( ! is_string( $v ) || $v === '' ) return [];
		$d = json_decode( $v, true );
		return is_array( $d ) ? array_values( array_map( 'strval', $d ) ) : [];
	}

	/** How many published posts carry a tooltip linked to this term. */
	public function tooltip_usage( int $id ): int {
		global $wpdb;
		$like = '%data-glossary="' . $wpdb->esc_like( (string) $id ) . '"%';
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(ID) FROM {$wpdb->posts}
			  WHERE post_status NOT IN('trash','auto-draft','inherit')
			    AND post_content LIKE %s",
			$like
		) );
	}

	/* ------------------------------------------------------------------ */
	/* 2. Normalization                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Turn any raw entry (from JSON, CSV, TXT, a form, or the editor) into the
	 * canonical shape. Only `term` and `definition` are required; every other
	 * field is optional and absent fields never fail validation.
	 *
	 * @return array|WP_Error
	 */
	public function normalize( array $raw ) {
		// Case-insensitive key access so "Term:" from TXT and "term" from JSON meet here.
		$in = [];
		foreach ( $raw as $k => $v ) {
			$in[ strtolower( trim( (string) $k ) ) ] = $v;
		}

		$term = $this->clean_text( $in['term'] ?? '' );
		$def  = $this->clean_text( $in['definition'] ?? '', true );

		if ( $term === '' ) return new WP_Error( 'citekit_glossary_term', 'A term is required.' );
		if ( $def  === '' ) return new WP_Error( 'citekit_glossary_definition', sprintf( 'A definition is required for "%s".', $term ) );

		$slug = sanitize_title( (string) ( $in['slug'] ?? '' ) );
		if ( $slug === '' ) $slug = sanitize_title( $term );
		if ( $slug === '' ) $slug = 'term-' . substr( md5( $term ), 0, 8 );

		// example (singular) and examples (plural) both normalize to `examples`.
		$examples = $this->to_list( $in['examples'] ?? [] );
		if ( isset( $in['example'] ) ) {
			$examples = array_merge( $this->to_list( $in['example'] ), $examples );
		}

		$url = trim( (string) ( $in['url'] ?? '' ) );
		if ( $url !== '' ) {
			// Allow relative paths and anchors ("/glossary/#reference-set") as well as absolute URLs.
			$url = preg_match( '#^(https?:)?//#i', $url ) ? esc_url_raw( $url ) : sanitize_text_field( $url );
		}

		$entry = [
			'term'       => $term,
			'slug'       => $slug,
			'definition' => $def,
			'aliases'    => $this->to_list( $in['aliases'] ?? [] ),
			'concept'    => sanitize_text_field( (string) ( $in['concept'] ?? '' ) ),
			'related'    => array_values( array_unique( array_filter( array_map( 'sanitize_title', $this->to_list( $in['related'] ?? [] ) ) ) ) ),
			'examples'   => array_values( array_unique( $examples ) ),
			'url'        => $url,
		];
		if ( ! empty( $in['id'] ) ) $entry['id'] = (int) $in['id'];
		return $entry;
	}

	/** Accepts an array, a delimited string ("a | b" or "a, b"), or a scalar. */
	private function to_list( $v ): array {
		if ( is_array( $v ) ) {
			$items = $v;
		} else {
			$s = trim( (string) $v );
			if ( $s === '' ) return [];
			$delim = strpos( $s, self::LIST_DELIM ) !== false ? self::LIST_DELIM : ',';
			$items = explode( $delim, $s );
		}
		$out = [];
		foreach ( $items as $i ) {
			$i = $this->clean_text( is_scalar( $i ) ? (string) $i : '' );
			if ( $i !== '' ) $out[] = $i;
		}
		return $out;
	}

	private function clean_text( $v, bool $multiline = false ): string {
		$s = is_scalar( $v ) ? (string) $v : '';
		$s = $multiline ? sanitize_textarea_field( $s ) : sanitize_text_field( $s );
		return trim( preg_replace( '/[ \t]+/', ' ', $s ) );
	}

	private function norm_term( string $term ): string {
		return strtolower( trim( preg_replace( '/\s+/', ' ', $term ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* 3. Parsers  (format → array of raw entries)                         */
	/* ------------------------------------------------------------------ */

	/**
	 * @param string $format json|csv|txt
	 * @return array|WP_Error list of raw entries
	 */
	public function parse( string $content, string $format ) {
		$content = $this->strip_bom( $content );
		switch ( $format ) {
			case 'json': return $this->parse_json( $content );
			case 'csv':  return $this->parse_csv( $content );
			case 'txt':  return $this->parse_txt( $content );
		}
		return new WP_Error( 'citekit_glossary_format', 'Unsupported glossary format. Use .json, .csv, or .txt.' );
	}

	public function detect_format( string $filename, string $content ): string {
		$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		if ( in_array( $ext, [ 'json', 'csv', 'txt' ], true ) ) return $ext;
		$c = ltrim( $this->strip_bom( $content ) );
		if ( $c !== '' && ( $c[0] === '{' || $c[0] === '[' ) ) return 'json';
		if ( preg_match( '/^\s*term\s*:/im', $c ) ) return 'txt';
		return 'csv';
	}

	private function parse_json( string $content ) {
		$data = json_decode( $content, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'citekit_glossary_parse', 'The JSON file could not be parsed: ' . json_last_error_msg() );
		}
		// Canonical: { "terms": [ ... ] }. Tolerated: a bare array of entries, or a single entry.
		if ( isset( $data['terms'] ) && is_array( $data['terms'] ) ) {
			$list = $data['terms'];
		} elseif ( isset( $data['term'] ) ) {
			$list = [ $data ];
		} else {
			$list = $data;
		}
		$out = [];
		foreach ( $list as $i => $item ) {
			$out[] = is_array( $item ) ? $item : [ '_invalid' => 'Entry ' . ( (int) $i + 1 ) . ' is not an object.' ];
		}
		return $out;
	}

	private function parse_csv( string $content ) {
		$lines = $this->csv_rows( $content );
		if ( count( $lines ) < 1 ) return new WP_Error( 'citekit_glossary_parse', 'The CSV file is empty.' );

		$header = array_map( function ( $h ) { return strtolower( trim( (string) $h ) ); }, array_shift( $lines ) );
		if ( ! in_array( 'term', $header, true ) ) {
			return new WP_Error( 'citekit_glossary_parse', 'The CSV header must include a "term" column (and a "definition" column).' );
		}

		$out = [];
		foreach ( $lines as $n => $cols ) {
			if ( count( array_filter( $cols, function ( $c ) { return trim( (string) $c ) !== ''; } ) ) === 0 ) continue;
			$row = [];
			foreach ( $header as $i => $key ) {
				if ( $key === '' ) continue;
				$val = isset( $cols[ $i ] ) ? (string) $cols[ $i ] : '';
				if ( in_array( $key, [ 'aliases', 'related', 'examples', 'example' ], true ) ) {
					$val = $val === '' ? [] : array_map( 'trim', explode( self::LIST_DELIM, $val ) );
				}
				$row[ $key ] = $val;
			}
			$row['_line'] = $n + 2; // 1-based, after the header
			$out[] = $row;
		}
		return $out;
	}

	/** Parse CSV text into rows, honouring quoted fields with embedded newlines. */
	private function csv_rows( string $content ): array {
		$rows = [];
		$fh   = fopen( 'php://temp', 'r+' );
		fwrite( $fh, $content );
		rewind( $fh );
		while ( ( $r = fgetcsv( $fh, 0, ',', '"', '\\' ) ) !== false ) {
			if ( $r === [ null ] ) continue;
			$rows[] = $r;
		}
		fclose( $fh );
		return $rows;
	}

	/**
	 * TXT block format — "Key: value" lines, entries separated by a blank line
	 * (or a line of three or more dashes). Deterministic: a line that isn't
	 * "Key: value" continues the previous field's value.
	 */
	private function parse_txt( string $content ) {
		$blocks = preg_split( '/(?:\R[ \t]*){2,}|\R-{3,}\R/', str_replace( "\r\n", "\n", $content ) );
		$out    = [];
		$known  = [ 'term', 'slug', 'definition', 'aliases', 'concept', 'related', 'example', 'examples', 'url' ];

		foreach ( $blocks as $bi => $block ) {
			if ( trim( $block ) === '' ) continue;
			$entry = [];
			$last  = null;
			foreach ( preg_split( '/\R/', $block ) as $line ) {
				if ( preg_match( '/^\s*([A-Za-z][A-Za-z ]*?)\s*:\s?(.*)$/', $line, $m ) && in_array( strtolower( $m[1] ), $known, true ) ) {
					$key = strtolower( $m[1] );
					$val = rtrim( $m[2] );
					if ( $key === 'example' || $key === 'examples' ) {
						$entry['examples'][] = $val;          // repeatable line
						$last = null;
					} elseif ( in_array( $key, [ 'aliases', 'related' ], true ) ) {
						$entry[ $key ] = array_map( 'trim', explode( strpos( $val, self::LIST_DELIM ) !== false ? self::LIST_DELIM : ',', $val ) );
						$last = null;
					} else {
						$entry[ $key ] = $val;
						$last = $key;
					}
				} elseif ( $last !== null && trim( $line ) !== '' ) {
					$entry[ $last ] .= ' ' . trim( $line );   // continuation
				}
			}
			if ( ! $entry ) continue;
			$entry['_block'] = $bi + 1;
			$out[] = $entry;
		}
		if ( ! $out ) return new WP_Error( 'citekit_glossary_parse', 'No "Term:" blocks were found in the text file.' );
		return $out;
	}

	private function strip_bom( string $s ): string {
		return strpos( $s, "\xEF\xBB\xBF" ) === 0 ? substr( $s, 3 ) : $s;
	}

	/* ------------------------------------------------------------------ */
	/* 4. Serializers (canonical entries → format)                        */
	/* ------------------------------------------------------------------ */

	public function serialize( array $entries, string $format ): string {
		$entries = array_values( array_map( [ $this, 'public_entry' ], $entries ) );
		switch ( $format ) {
			case 'csv': return $this->to_csv( $entries );
			case 'txt': return $this->to_txt( $entries );
			default:    return (string) wp_json_encode( [ 'terms' => $entries ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
	}

	/** Canonical public shape — KEYS only, empties dropped (except term/definition). */
	private function public_entry( array $e ): array {
		$out = [];
		foreach ( self::KEYS as $k ) {
			$v = $e[ $k ] ?? ( in_array( $k, [ 'aliases', 'related', 'examples' ], true ) ? [] : '' );
			if ( $k === 'term' || $k === 'definition' || $k === 'slug' || ( is_array( $v ) ? $v : $v !== '' ) ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	private function to_csv( array $entries ): string {
		$cols = [ 'term', 'slug', 'definition', 'aliases', 'concept', 'related', 'examples', 'url' ];
		$fh   = fopen( 'php://temp', 'r+' );
		fputcsv( $fh, $cols, ',', '"', '\\' );
		foreach ( $entries as $e ) {
			$row = [];
			foreach ( $cols as $c ) {
				$v = $e[ $c ] ?? '';
				$row[] = is_array( $v ) ? implode( self::LIST_DELIM, $v ) : (string) $v;
			}
			fputcsv( $fh, $row, ',', '"', '\\' );
		}
		rewind( $fh );
		$csv = stream_get_contents( $fh );
		fclose( $fh );
		return (string) $csv;
	}

	private function to_txt( array $entries ): string {
		$blocks = [];
		foreach ( $entries as $e ) {
			$lines = [ 'Term: ' . $e['term'], 'Slug: ' . $e['slug'], 'Definition: ' . $e['definition'] ];
			if ( ! empty( $e['aliases'] ) )  $lines[] = 'Aliases: ' . implode( ', ', $e['aliases'] );
			if ( ! empty( $e['concept'] ) )  $lines[] = 'Concept: ' . $e['concept'];
			if ( ! empty( $e['related'] ) )  $lines[] = 'Related: ' . implode( ', ', $e['related'] );
			foreach ( $e['examples'] ?? [] as $ex ) $lines[] = 'Example: ' . $ex;
			if ( ! empty( $e['url'] ) )      $lines[] = 'URL: ' . $e['url'];
			$blocks[] = implode( "\n", $lines );
		}
		return implode( "\n\n", $blocks ) . "\n";
	}

	/* ------------------------------------------------------------------ */
	/* 5. Import                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Import raw entries. Each record is normalized and validated on its own;
	 * a malformed record is reported and skipped, never written half-formed.
	 *
	 * @param string $on_existing  'update' (overwrite the matching slug) | 'skip'
	 * @return array{created:int,updated:int,skipped:int,errors:string[]}
	 */
	public function import( array $raws, string $on_existing = 'update' ): array {
		$report = [ 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => [] ];

		foreach ( $raws as $i => $raw ) {
			$where = isset( $raw['_line'] ) ? 'line ' . $raw['_line'] : ( isset( $raw['_block'] ) ? 'block ' . $raw['_block'] : 'entry ' . ( $i + 1 ) );
			if ( isset( $raw['_invalid'] ) ) {
				$report['errors'][] = ucfirst( $where ) . ': ' . $raw['_invalid'];
				continue;
			}
			unset( $raw['_line'], $raw['_block'], $raw['id'] );

			$entry = $this->normalize( $raw );
			if ( is_wp_error( $entry ) ) {
				$report['errors'][] = ucfirst( $where ) . ': ' . $entry->get_error_message();
				continue;
			}

			$existing = $this->get_by_slug( $entry['slug'] );
			if ( $existing ) {
				if ( $on_existing === 'skip' ) { $report['skipped']++; continue; }
				$entry['id'] = $existing['id'];
			}

			$res = $this->save( $entry );
			if ( is_wp_error( $res ) ) {
				$report['errors'][] = ucfirst( $where ) . ': ' . $res->get_error_message();
				continue;
			}
			$existing ? $report['updated']++ : $report['created']++;
		}
		return $report;
	}

	/* ------------------------------------------------------------------ */
	/* 6. Admin page                                                       */
	/* ------------------------------------------------------------------ */

	public function add_menu(): void {
		$this->hook = (string) add_submenu_page(
			'citekit-library', 'Glossary', 'Glossary', 'manage_options', self::PAGE, [ $this, 'render_page' ]
		);
	}

	public function enqueue( string $hook ): void {
		if ( $hook !== $this->hook ) return;
		wp_enqueue_style(
			'citekit-glossary',
			plugins_url( 'assets/css/glossary.css', dirname( __DIR__ ) . '/citation-reference-manager.php' ),
			[],
			CiteKit_Manager::VERSION
		);
	}

	private function page_url( array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => self::PAGE ], $args ), admin_url( 'admin.php' ) );
	}

	private function redirect( array $args ): void {
		wp_safe_redirect( $this->page_url( $args ) );
		exit;
	}

	public function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.' );
		check_admin_referer( 'citekit_glossary_save' );

		$raw = [
			'id'         => (int) ( $_POST['id'] ?? 0 ),
			'term'       => wp_unslash( $_POST['term'] ?? '' ),
			'slug'       => wp_unslash( $_POST['slug'] ?? '' ),
			'definition' => wp_unslash( $_POST['definition'] ?? '' ),
			'aliases'    => wp_unslash( $_POST['aliases'] ?? '' ),
			'concept'    => wp_unslash( $_POST['concept'] ?? '' ),
			'related'    => wp_unslash( $_POST['related'] ?? '' ),
			'examples'   => preg_split( '/\R/', (string) wp_unslash( $_POST['examples'] ?? '' ) ),
			'url'        => wp_unslash( $_POST['url'] ?? '' ),
		];
		$res = $this->save( $raw );
		if ( is_wp_error( $res ) ) {
			set_transient( 'citekit_glossary_notice_' . get_current_user_id(), [ 'type' => 'error', 'text' => $res->get_error_message() ], 60 );
			$this->redirect( $raw['id'] ? [ 'edit' => $raw['id'] ] : [ 'new' => 1 ] );
		}
		set_transient( 'citekit_glossary_notice_' . get_current_user_id(), [ 'type' => 'success', 'text' => $raw['id'] ? 'Glossary term updated.' : 'Glossary term added.' ], 60 );
		$this->redirect( [] );
	}

	public function handle_delete(): void {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.' );
		check_admin_referer( 'citekit_glossary_delete' );
		$id = (int) ( $_POST['id'] ?? 0 );
		if ( $id ) $this->delete( $id );
		set_transient( 'citekit_glossary_notice_' . get_current_user_id(), [ 'type' => 'success', 'text' => 'Glossary term deleted. Tooltips that linked to it keep working as plain tooltips.' ], 60 );
		$this->redirect( [] );
	}

	public function handle_import(): void {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.' );
		check_admin_referer( 'citekit_glossary_import' );

		$mode    = ( $_POST['on_existing'] ?? 'update' ) === 'skip' ? 'skip' : 'update';
		$content = '';
		$name    = '';

		if ( ! empty( $_FILES['glossary_file']['tmp_name'] ) && is_uploaded_file( $_FILES['glossary_file']['tmp_name'] ) ) {
			$content = (string) file_get_contents( $_FILES['glossary_file']['tmp_name'] );
			$name    = (string) $_FILES['glossary_file']['name'];
		} elseif ( ! empty( $_POST['glossary_text'] ) ) {
			$content = (string) wp_unslash( $_POST['glossary_text'] );
			$name    = 'pasted.' . ( in_array( $_POST['paste_format'] ?? '', [ 'json', 'csv', 'txt' ], true ) ? $_POST['paste_format'] : '' );
		}

		if ( trim( $content ) === '' ) {
			set_transient( 'citekit_glossary_notice_' . get_current_user_id(), [ 'type' => 'error', 'text' => 'Choose a glossary file or paste glossary text to import.' ], 60 );
			$this->redirect( [ 'import' => 1 ] );
		}

		$format = $this->detect_format( $name, $content );
		$raws   = $this->parse( $content, $format );
		if ( is_wp_error( $raws ) ) {
			set_transient( 'citekit_glossary_notice_' . get_current_user_id(), [ 'type' => 'error', 'text' => $raws->get_error_message() ], 60 );
			$this->redirect( [ 'import' => 1 ] );
		}

		$report = $this->import( $raws, $mode );
		$text   = sprintf( 'Import finished (%s): %d added, %d updated, %d skipped.', strtoupper( $format ), $report['created'], $report['updated'], $report['skipped'] );
		set_transient( 'citekit_glossary_notice_' . get_current_user_id(), [
			'type'   => $report['errors'] ? 'warning' : 'success',
			'text'   => $text,
			'errors' => $report['errors'],
		], 60 );
		$this->redirect( $report['errors'] ? [ 'import' => 1 ] : [] );
	}

	public function handle_export(): void {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.' );
		check_admin_referer( 'citekit_glossary_export' );
		$format = in_array( $_GET['format'] ?? '', [ 'json', 'csv', 'txt' ], true ) ? $_GET['format'] : 'json';
		$mime   = [ 'json' => 'application/json', 'csv' => 'text/csv', 'txt' => 'text/plain' ][ $format ];
		nocache_headers();
		header( 'Content-Type: ' . $mime . '; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="glossary.' . $format . '"' );
		echo $this->serialize( $this->get_all(), $format ); // phpcs:ignore WordPress.Security.EscapeOutput -- file download
		exit;
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) return;

		$notice = get_transient( 'citekit_glossary_notice_' . get_current_user_id() );
		if ( $notice ) delete_transient( 'citekit_glossary_notice_' . get_current_user_id() );

		$editing = null;
		$view    = 'list';
		if ( ! empty( $_GET['edit'] ) )   { $editing = $this->get( (int) $_GET['edit'] ); $view = $editing ? 'form' : 'list'; }
		if ( ! empty( $_GET['new'] ) )    { $view = 'form'; }
		if ( ! empty( $_GET['import'] ) ) { $view = 'import'; }

		$entries  = $this->get_all();
		$by_slug  = [];
		foreach ( $entries as $e ) $by_slug[ $e['slug'] ] = $e;
		$concepts = array_values( array_unique( array_filter( array_map( function ( $e ) { return $e['concept']; }, $entries ) ) ) );
		sort( $concepts );
		?>
		<div class="wrap ck-glossary-page">
			<div class="ck-page-header">
				<div>
					<h1 class="ck-page-title">Glossary</h1>
					<p class="ck-page-description">Structured terminology alongside your references. A glossary term is a definition your site reuses — technical terms, abbreviations, named frameworks, industry vocabulary — kept consistent across content and importable from JSON, CSV, or TXT.</p>
				</div>
				<div class="ck-page-actions">
					<a class="ck-button" href="<?php echo esc_url( $this->page_url( [ 'import' => 1 ] ) ); ?>">Import Glossary</a>
					<a class="ck-button ck-button--primary" href="<?php echo esc_url( $this->page_url( [ 'new' => 1 ] ) ); ?>">+ Add term</a>
				</div>
			</div>

			<?php if ( $notice ) : ?>
				<div class="ck-notice ck-notice--<?php echo esc_attr( $notice['type'] ); ?>">
					<div>
						<?php echo esc_html( $notice['text'] ); ?>
						<?php if ( ! empty( $notice['errors'] ) ) : ?>
							<ul class="ck-notice__list">
								<?php foreach ( $notice['errors'] as $err ) : ?><li><?php echo esc_html( $err ); ?></li><?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $view === 'form' ) : $this->render_form( $editing, $concepts, $entries ); ?>
			<?php elseif ( $view === 'import' ) : $this->render_import(); ?>
			<?php else : $this->render_list( $entries, $by_slug ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_list( array $entries, array $by_slug ): void {
		$export_nonce = wp_create_nonce( 'citekit_glossary_export' );
		$export = function ( string $f ) use ( $export_nonce ) {
			return admin_url( 'admin-post.php?action=citekit_glossary_export&format=' . $f . '&_wpnonce=' . $export_nonce );
		};
		?>
		<div class="ck-card">
			<div class="ck-card__header">
				<div class="ck-card__title-row">
					<div>
						<h2 class="ck-card__title"><?php echo count( $entries ); ?> <?php echo count( $entries ) === 1 ? 'term' : 'terms'; ?></h2>
						<p class="ck-card__description">Sorted alphabetically. Terms created from tooltips appear here like any other and can be enriched with aliases, examples, a concept, and related terms.</p>
					</div>
					<?php if ( $entries ) : ?>
					<div class="ck-export">
						<span class="ck-export__label">Export</span>
						<a class="ck-button ck-button--quiet" href="<?php echo esc_url( $export( 'json' ) ); ?>">JSON</a>
						<a class="ck-button ck-button--quiet" href="<?php echo esc_url( $export( 'csv' ) ); ?>">CSV</a>
						<a class="ck-button ck-button--quiet" href="<?php echo esc_url( $export( 'txt' ) ); ?>">TXT</a>
					</div>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( ! $entries ) : ?>
				<div class="ck-card__body ck-empty">
					<p class="ck-empty__title">No glossary terms yet.</p>
					<p>Add a term by hand, import a glossary file, or turn on <strong>Add to Glossary</strong> on any tooltip in the post editor.</p>
					<p class="ck-empty__actions">
						<a class="ck-button ck-button--primary" href="<?php echo esc_url( $this->page_url( [ 'new' => 1 ] ) ); ?>">+ Add term</a>
						<a class="ck-button" href="<?php echo esc_url( $this->page_url( [ 'import' => 1 ] ) ); ?>">Import Glossary</a>
					</p>
				</div>
			<?php else : ?>
				<div class="ck-term-table">
					<div class="ck-term-row ck-term-row--head">
						<div>Term</div><div>Definition</div><div>Concept</div><div>Used in</div><div></div>
					</div>
					<?php foreach ( $entries as $e ) : $uses = $this->tooltip_usage( $e['id'] ); ?>
					<div class="ck-term-row">
						<div class="ck-term-cell">
							<a class="ck-term__name" href="<?php echo esc_url( $this->page_url( [ 'edit' => $e['id'] ] ) ); ?>"><?php echo esc_html( $e['term'] ); ?></a>
							<code class="ck-term__slug"><?php echo esc_html( $e['slug'] ); ?></code>
							<?php if ( $e['aliases'] ) : ?><span class="ck-term__aliases">also: <?php echo esc_html( implode( ', ', $e['aliases'] ) ); ?></span><?php endif; ?>
						</div>
						<div class="ck-term-cell ck-term__definition">
							<?php echo esc_html( $e['definition'] ); ?>
							<?php if ( $e['related'] ) : ?>
								<div class="ck-term__related">Related:
									<?php foreach ( $e['related'] as $rs ) :
										if ( isset( $by_slug[ $rs ] ) ) : ?>
											<a href="<?php echo esc_url( $this->page_url( [ 'edit' => $by_slug[ $rs ]['id'] ] ) ); ?>"><?php echo esc_html( $by_slug[ $rs ]['term'] ); ?></a>
										<?php else : ?>
											<span class="ck-term__missing" title="No glossary term has this slug yet"><?php echo esc_html( $rs ); ?></span>
										<?php endif;
									endforeach; ?>
								</div>
							<?php endif; ?>
						</div>
						<div class="ck-term-cell"><?php echo $e['concept'] !== '' ? '<span class="ck-badge">' . esc_html( $e['concept'] ) . '</span>' : '<span class="ck-muted">—</span>'; ?></div>
						<div class="ck-term-cell"><?php echo $uses ? esc_html( $uses . ( $uses === 1 ? ' tooltip' : ' tooltips' ) ) : '<span class="ck-muted">—</span>'; ?></div>
						<div class="ck-term-cell ck-term-actions">
							<a class="ck-button ck-button--quiet" href="<?php echo esc_url( $this->page_url( [ 'edit' => $e['id'] ] ) ); ?>">Edit</a>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Delete this glossary term? Tooltips linked to it will keep working as plain tooltips.');">
								<?php wp_nonce_field( 'citekit_glossary_delete' ); ?>
								<input type="hidden" name="action" value="citekit_glossary_delete">
								<input type="hidden" name="id" value="<?php echo (int) $e['id']; ?>">
								<button type="submit" class="ck-button ck-button--quiet ck-button--danger">Delete</button>
							</form>
						</div>
					</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>

		<div class="ck-card ck-card--help">
			<div class="ck-card__body">
				<h3 class="ck-help__title">Display a glossary in content</h3>
				<p>Use <code>[glossary]</code> to list every term alphabetically, <code>[glossary group="concept"]</code> to group terms by concept, or <code>[glossary concept="reference-management"]</code> to show one concept only. Each term gets an anchor (<code>#slug</code>) so the <code>url</code> field can point at it.</p>
				<?php if ( class_exists( 'CiteKit_Glossary_Schema' ) ) : ?>
					<p>Structured data: schema.org <code>DefinedTermSet</code> / <code>DefinedTerm</code> JSON-LD is emitted for the glossary page and for linked tooltips — configure it under <a href="<?php echo esc_url( admin_url( 'admin.php?page=citekit-settings' ) ); ?>">Settings → Glossary Structured Data</a>.</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	private function render_form( ?array $e, array $concepts, array $entries ): void {
		$is_edit = (bool) $e;
		$e = $e ?: [ 'id' => 0, 'term' => '', 'slug' => '', 'definition' => '', 'aliases' => [], 'concept' => '', 'related' => [], 'examples' => [], 'url' => '' ];
		$uses = $is_edit ? $this->tooltip_usage( $e['id'] ) : 0;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ck-card ck-form-card">
			<?php wp_nonce_field( 'citekit_glossary_save' ); ?>
			<input type="hidden" name="action" value="citekit_glossary_save">
			<input type="hidden" name="id" value="<?php echo (int) $e['id']; ?>">
			<div class="ck-card__header">
				<div class="ck-card__title-row">
					<div>
						<h2 class="ck-card__title"><?php echo $is_edit ? 'Edit term' : 'Add term'; ?></h2>
						<p class="ck-card__description">Term and Definition are required. Everything else is optional.</p>
					</div>
					<?php if ( $uses ) : ?><span class="ck-badge ck-badge--info">Used in <?php echo (int) $uses; ?> <?php echo $uses === 1 ? 'tooltip' : 'tooltips'; ?></span><?php endif; ?>
				</div>
			</div>
			<div class="ck-card__body">
				<div class="ck-form-grid">
					<div class="ck-field">
						<label class="ck-label" for="ck-term">Term <span class="ck-label__req">required</span></label>
						<input class="ck-input" id="ck-term" name="term" required value="<?php echo esc_attr( $e['term'] ); ?>" placeholder="e.g. Open access">
					</div>
					<div class="ck-field">
						<label class="ck-label" for="ck-slug">Slug <span class="ck-label__hint">generated from the term if blank</span></label>
						<input class="ck-input ck-input--mono" id="ck-slug" name="slug" value="<?php echo esc_attr( $e['slug'] ); ?>" placeholder="open-access">
					</div>
				</div>
				<div class="ck-field">
					<label class="ck-label" for="ck-definition">Definition <span class="ck-label__req">required</span></label>
					<textarea class="ck-textarea" id="ck-definition" name="definition" rows="4" required placeholder="A clear, reusable definition of the term."><?php echo esc_textarea( $e['definition'] ); ?></textarea>
				</div>
				<div class="ck-form-grid">
					<div class="ck-field">
						<label class="ck-label" for="ck-aliases">Aliases <span class="ck-label__hint">comma-separated</span></label>
						<input class="ck-input" id="ck-aliases" name="aliases" value="<?php echo esc_attr( implode( ', ', $e['aliases'] ) ); ?>" placeholder="OA, open-access publishing">
					</div>
					<div class="ck-field">
						<label class="ck-label" for="ck-concept">Concept <span class="ck-label__hint">groups terms into a broader category</span></label>
						<input class="ck-input" id="ck-concept" name="concept" list="ck-concepts" value="<?php echo esc_attr( $e['concept'] ); ?>" placeholder="e.g. publishing">
						<datalist id="ck-concepts"><?php foreach ( $concepts as $c ) : ?><option value="<?php echo esc_attr( $c ); ?>"><?php endforeach; ?></datalist>
					</div>
				</div>
				<div class="ck-form-grid">
					<div class="ck-field">
						<label class="ck-label" for="ck-related">Related Terms <span class="ck-label__hint">slugs, comma-separated</span></label>
						<input class="ck-input ck-input--mono" id="ck-related" name="related" list="ck-slugs" value="<?php echo esc_attr( implode( ', ', $e['related'] ) ); ?>" placeholder="reference, citation">
						<datalist id="ck-slugs"><?php foreach ( $entries as $x ) : if ( $x['id'] !== $e['id'] ) : ?><option value="<?php echo esc_attr( $x['slug'] ); ?>"><?php echo esc_html( $x['term'] ); ?></option><?php endif; endforeach; ?></datalist>
					</div>
					<div class="ck-field">
						<label class="ck-label" for="ck-url">URL <span class="ck-label__hint">where the term is explained, e.g. /glossary/#open-access</span></label>
						<input class="ck-input ck-input--mono" id="ck-url" name="url" value="<?php echo esc_attr( $e['url'] ); ?>" placeholder="/glossary/#open-access">
					</div>
				</div>
				<div class="ck-field">
					<label class="ck-label" for="ck-examples">Examples <span class="ck-label__hint">one per line</span></label>
					<textarea class="ck-textarea" id="ck-examples" name="examples" rows="3" placeholder="Usage examples that show the term in a sentence."><?php echo esc_textarea( implode( "\n", $e['examples'] ) ); ?></textarea>
				</div>
				<div class="ck-form-footer">
					<a class="ck-button" href="<?php echo esc_url( $this->page_url() ); ?>">Cancel</a>
					<button type="submit" class="ck-button ck-button--primary"><?php echo $is_edit ? 'Save term' : 'Add term'; ?></button>
				</div>
			</div>
		</form>
		<?php
	}

	private function render_import(): void {
		?>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ck-card ck-form-card">
			<?php wp_nonce_field( 'citekit_glossary_import' ); ?>
			<input type="hidden" name="action" value="citekit_glossary_import">
			<div class="ck-card__header">
				<h2 class="ck-card__title">Import Glossary</h2>
				<p class="ck-card__description">Upload <code>glossary.json</code>, <code>glossary.csv</code>, or <code>glossary.txt</code>. All three normalize into the same glossary terms. Records missing a term or definition are reported and skipped; nothing partial is written.</p>
			</div>
			<div class="ck-card__body">
				<div class="ck-field">
					<label class="ck-label" for="ck-file">Glossary file</label>
					<input type="file" id="ck-file" name="glossary_file" accept=".json,.csv,.txt,application/json,text/csv,text/plain">
				</div>
				<div class="ck-field">
					<label class="ck-label" for="ck-paste">Or paste glossary text <span class="ck-label__hint">format is detected; pick it below if detection guesses wrong</span></label>
					<textarea class="ck-textarea ck-textarea--mono" id="ck-paste" name="glossary_text" rows="8" placeholder='Term: Citation&#10;Definition: A reference to a source within published content.&#10;&#10;Or paste JSON or CSV — see the examples below.'></textarea>
					<div class="ck-inline-options">
						<label><input type="radio" name="paste_format" value="" checked> Detect</label>
						<label><input type="radio" name="paste_format" value="json"> JSON</label>
						<label><input type="radio" name="paste_format" value="csv"> CSV</label>
						<label><input type="radio" name="paste_format" value="txt"> TXT</label>
					</div>
				</div>
				<div class="ck-field">
					<span class="ck-label">If a term already exists <span class="ck-label__hint">matched by slug</span></span>
					<div class="ck-inline-options">
						<label><input type="radio" name="on_existing" value="update" checked> Update it with the imported values</label>
						<label><input type="radio" name="on_existing" value="skip"> Skip it, keep mine</label>
					</div>
				</div>

				<details class="ck-format-help" open>
					<summary>What each format looks like</summary>
					<div class="ck-format-help__grid">
						<div>
							<h4>JSON</h4>
<pre>{
  "terms": [
    {
      "term": "Reference Set",
      "slug": "reference-set",
      "definition": "A collection of references associated with a particular article.",
      "aliases": ["source set"],
      "concept": "reference-management",
      "related": ["reference", "citation"],
      "examples": ["The references used in one article form a Reference Set."],
      "url": "/glossary/#reference-set"
    }
  ]
}</pre>
						</div>
						<div>
							<h4>CSV</h4>
<pre>term,slug,definition,aliases,concept,related,example,url
Reference Set,reference-set,"A collection of references associated with a particular article.","source set",reference-management,"reference|citation","The references used in one article form a Reference Set.","/glossary/#reference-set"</pre>
							<p>List values (aliases, related, examples) use <code>|</code> between items.</p>
						</div>
						<div>
							<h4>TXT</h4>
<pre>Term: Reference Set
Slug: reference-set
Definition: A collection of references associated with a particular article.
Aliases: source set
Concept: reference-management
Related: reference, citation
Example: The references used in one article form a Reference Set.
URL: /glossary/#reference-set

Term: Citation
Definition: A reference to a source within published content.</pre>
							<p>One term per block, blank line between blocks. <code>Example:</code> may repeat.</p>
						</div>
					</div>
					<p class="ck-format-help__note"><strong>Required:</strong> term, definition. <strong>Optional:</strong> slug, aliases, concept, related, example/examples, url.</p>
				</details>

				<div class="ck-form-footer">
					<a class="ck-button" href="<?php echo esc_url( $this->page_url() ); ?>">Cancel</a>
					<button type="submit" class="ck-button ck-button--primary">Import</button>
				</div>
			</div>
		</form>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* 7. Editor bridge (tooltip "Add to Glossary")                        */
	/* ------------------------------------------------------------------ */

	private function ajax_guard(): void {
		check_ajax_referer( 'citekit_box_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => 'Not allowed.' ], 403 );
		}
	}

	/**
	 * Link a tooltip to the glossary.
	 *
	 *   id (optional)  — an already-linked term: update its definition if
	 *                    `sync` is set, and return it.
	 *   term, definition — otherwise find a reliable existing match (case /
	 *                    whitespace / slug / alias) and link to it, or create.
	 *
	 * Never creates duplicates; never deletes.
	 */
	public function ajax_link(): void {
		$this->ajax_guard();

		$id   = (int) ( $_POST['id'] ?? 0 );
		$term = sanitize_text_field( wp_unslash( $_POST['term'] ?? '' ) );
		$def  = wp_kses_post( wp_unslash( $_POST['definition'] ?? '' ) );
		$sync = ! empty( $_POST['sync'] );
		$def_plain = trim( wp_strip_all_tags( $def ) );
		// Linking or creating a term is an editor action; rewriting an existing
		// site-wide definition is a Glossary-screen action (manage_options).
		$can_edit = current_user_can( 'manage_options' );

		if ( $id ) {
			$e = $this->get( $id );
			if ( $e ) {
				if ( $sync && $can_edit && $def_plain !== '' && $def_plain !== $e['definition'] ) {
					$e['definition'] = $def_plain;
					$res = $this->save( $e );
					if ( is_wp_error( $res ) ) wp_send_json_error( [ 'message' => $res->get_error_message() ] );
					$e = $this->get( $id );
				}
				wp_send_json_success( [ 'id' => $e['id'], 'term' => $e['term'], 'slug' => $e['slug'], 'definition' => $e['definition'], 'created' => false ] );
			}
			// Linked term was deleted in the meantime — fall through and re-resolve by term.
		}

		if ( $term === '' ) wp_send_json_error( [ 'message' => 'Add a term before adding it to the glossary.' ] );

		$match = $this->find_by_term( $term );
		if ( $match ) {
			if ( $sync && $can_edit && $def_plain !== '' && $def_plain !== $match['definition'] ) {
				$match['definition'] = $def_plain;
				$res = $this->save( $match );
				if ( is_wp_error( $res ) ) wp_send_json_error( [ 'message' => $res->get_error_message() ] );
				$match = $this->get( $match['id'] );
			}
			wp_send_json_success( [ 'id' => $match['id'], 'term' => $match['term'], 'slug' => $match['slug'], 'definition' => $match['definition'], 'created' => false ] );
		}

		if ( $def_plain === '' ) wp_send_json_error( [ 'message' => 'Add a definition before adding this term to the glossary.' ] );

		$res = $this->save( [ 'term' => $term, 'definition' => $def_plain ] );
		if ( is_wp_error( $res ) ) wp_send_json_error( [ 'message' => $res->get_error_message() ] );
		$e = $this->get( (int) $res );
		wp_send_json_success( [ 'id' => $e['id'], 'term' => $e['term'], 'slug' => $e['slug'], 'definition' => $e['definition'], 'created' => true ] );
	}

	public function ajax_lookup(): void {
		$this->ajax_guard();
		$id = (int) ( $_POST['id'] ?? 0 );
		$e  = $id ? $this->get( $id ) : null;
		if ( ! $e ) wp_send_json_error( [ 'message' => 'Glossary term not found.' ] );
		wp_send_json_success( [ 'id' => $e['id'], 'term' => $e['term'], 'slug' => $e['slug'], 'definition' => $e['definition'], 'edit_url' => $this->page_url( [ 'edit' => $e['id'] ] ) ] );
	}

	/* ------------------------------------------------------------------ */
	/* 8. Front end                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * [glossary]                       alphabetical list of every term
	 * [glossary group="concept"]       grouped by concept (ungrouped terms last)
	 * [glossary concept="x"]           one concept only
	 * [glossary examples="0"]          hide examples
	 */
	public function sc_glossary( $atts ): string {
		$a = shortcode_atts( [
			'view'     => 'terms',
			'group'    => 'alphabetical',
			'concept'  => '',
			'examples' => '1',
		], $atts );

		$view  = strtolower( trim( (string) $a['view'] ) ) === 'toc' ? 'toc' : 'terms';
		$group = strtolower( trim( (string) $a['group'] ) ) === 'concept' ? 'concept' : 'alphabetical';
		$only  = trim( (string) $a['concept'] );

		$entries = $this->get_all();
		if ( $only !== '' ) {
			$entries = array_filter( $entries, function ( $e ) use ( $only ) { return $e['concept'] === $only; } );
		}
		if ( ! $entries ) return '';

		$by_slug = [];
		foreach ( $entries as $e ) $by_slug[ $e['slug'] ] = $e;

		// Meaningless in the index view — an index has no examples to show — so
		// it is read but ignored there rather than erroring.
		$show_examples = ! in_array( strtolower( (string) $a['examples'] ), [ '0', 'false', 'no' ], true );

		/**
		 * Fires with the canonical entries a [glossary] shortcode is about to render.
		 * The structured-data module listens here to emit DefinedTermSet JSON-LD.
		 *
		 * @param array $entries canonical entries
		 * @param array $a       resolved shortcode atts
		 */
		do_action( 'citekit_glossary_rendered', array_values( $entries ), $a );

		$render_term = function ( array $e ) use ( $by_slug, $show_examples ) {
			$h  = '<div class="ck-glossary__term" id="' . esc_attr( $e['slug'] ) . '">';
			$h .= '<dt class="ck-glossary__name">' . esc_html( $e['term'] );
			if ( $e['aliases'] ) $h .= ' <span class="ck-glossary__aliases">(' . esc_html( implode( ', ', $e['aliases'] ) ) . ')</span>';
			$h .= '</dt><dd class="ck-glossary__definition">' . esc_html( $e['definition'] );
			if ( $show_examples && $e['examples'] ) {
				$h .= '<ul class="ck-glossary__examples">';
				foreach ( $e['examples'] as $ex ) $h .= '<li>' . esc_html( $ex ) . '</li>';
				$h .= '</ul>';
			}
			$links = [];
			foreach ( $e['related'] as $rs ) {
				if ( isset( $by_slug[ $rs ] ) ) $links[] = '<a href="#' . esc_attr( $rs ) . '">' . esc_html( $by_slug[ $rs ]['term'] ) . '</a>';
			}
			if ( $links ) $h .= '<p class="ck-glossary__related">See also: ' . implode( ', ', $links ) . '</p>';
			return $h . '</dd></div>';
		};

		$groups = [];
		if ( $group === 'concept' ) {
			foreach ( $entries as $e ) $groups[ $e['concept'] ][] = $e;
			ksort( $groups );
			if ( isset( $groups[''] ) ) { $rest = $groups['']; unset( $groups[''] ); $groups[''] = $rest; }
		}

		$out = '<div class="ck-glossary ck-glossary--' . esc_attr( $view ) . '">';

		if ( $view === 'toc' ) {
			// The index follows the same `group` axis as the term list, so a
			// concept-grouped list and its index can never disagree — and the
			// same `only` filter applies to both, so every link resolves to an
			// anchor that exists on the page.
			$links = [];
			if ( $group === 'concept' ) {
				foreach ( $groups as $concept => $list ) {
					$label   = $concept !== '' ? $this->concept_label( (string) $concept ) : 'Other terms';
					$links[] = '<li class="ck-glossary__toc-item"><a href="#' . esc_attr( $this->concept_anchor( (string) $concept ) ) . '">'
						. esc_html( $label ) . '</a></li>';
				}
			} else {
				foreach ( $entries as $e ) {
					$links[] = '<li class="ck-glossary__toc-item"><a href="#' . esc_attr( $e['slug'] ) . '">'
						. esc_html( $e['term'] ) . '</a></li>';
				}
			}
			$label = $group === 'concept' ? 'Glossary concepts' : 'Glossary terms';
			$out  .= '<nav class="ck-glossary__toc" aria-label="' . esc_attr( $label ) . '"><ul class="ck-glossary__toc-list">'
				. implode( '', $links ) . '</ul></nav>';

			return $out . '</div>';
		}

		if ( $group === 'concept' ) {
			foreach ( $groups as $concept => $list ) {
				$out .= '<section class="ck-glossary__group" id="' . esc_attr( $this->concept_anchor( (string) $concept ) ) . '">';
				$out .= '<h3 class="ck-glossary__group-title">' . esc_html( $concept !== '' ? $this->concept_label( $concept ) : 'Other terms' ) . '</h3><dl>';
				foreach ( $list as $e ) $out .= $render_term( $e );
				$out .= '</dl></section>';
			}
		} else {
			$out .= '<dl>';
			foreach ( $entries as $e ) $out .= $render_term( $e );
			$out .= '</dl>';
		}

		return $out . '</div>';
	}

	/**
	 * Anchor id for a concept section. Terms use their own slug as id, so the
	 * prefix keeps a concept named the same as a term from colliding with it.
	 */
	private function concept_anchor( string $concept ): string {
		$slug = sanitize_title( $concept );
		return 'ck-concept-' . ( $slug !== '' ? $slug : 'other' );
	}

	private function concept_label( string $slug ): string {
		return ucwords( str_replace( [ '-', '_' ], ' ', $slug ) );
	}
}
