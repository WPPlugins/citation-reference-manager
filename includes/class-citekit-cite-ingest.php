<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Cite_Ingest {
	const NOTICE_META      = '_citekit_ingest_notices';
	const FINGERPRINT_META = '_citekit_ingest_fingerprints';

	private CiteKit_Manager $manager;
	private static ?self $current = null;

	public static function current(): ?self {
		return self::$current;
	}

	public function __construct( CiteKit_Manager $manager ) {
		$this->manager = $manager;
		self::$current = $this;

		add_action( 'save_post', [ $this, 'ingest_post' ], 20, 3 );
		add_action( 'admin_notices', [ $this, 'render_notices' ] );

		add_action( 'rest_api_init', [ $this, 'register_rest_route' ] );
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_notices' ] );
	}

	public function ingest_post( int $post_id, $post, bool $update = false ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) return;
		if ( ! $post instanceof WP_Post ) return;
		if ( ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( CiteKit_Roles::CITE ) ) return;

		if ( ! in_array( $post->post_type, $this->manager->supported_post_types(), true ) ) return;

		$payloads = self::extract_payloads( (string) $post->post_content );
		if ( ! $payloads ) {
			delete_post_meta( $post_id, self::NOTICE_META );
			return;
		}

		$notices      = [];
		$fingerprints = (array) get_post_meta( $post_id, self::FINGERPRINT_META, true );
		$new_prints   = [];
		$remap        = [];

		$touched      = [];

		foreach ( $payloads as $attrs ) {
			$id = isset( $attrs['id'] ) ? trim( (string) $attrs['id'] ) : '';
			if ( $id === '' ) continue;
			$touched[] = $id;

			$tags     = self::take_tags( $attrs );
			$existing = $this->find_reference( $id );
			$result   = CiteKit_Reference_Schema::normalize( $attrs, 'shortcode' );
			$ref      = $result['reference'];

			if ( $existing && $this->is_placeholder( $existing ) ) {
				if ( $result['errors'] ) {
					$notices[] = [
						'level' => 'error',
						'id'    => $id,
						'title' => sprintf( 'Reference "%s" was not filled in.', $id ),
						'lines' => array_map( static fn( $e ) => $e['message'], $result['errors'] ),
					];
					continue;
				}
				if ( $this->fill_placeholder( $id, $ref ) ) {
					self::tag( $id, $tags );
					$lines = array_map( static fn( $w ) => $w['message'], $result['warnings'] );
					array_unshift( $lines, 'Added from this post. Ingestion is not verification — review it before publishing.' );
					$notices[] = [
						'level' => 'info',
						'id'    => $id,
						'title' => sprintf( 'Reference "%s" created.', $id ),
						'lines' => $lines,
					];
				}
				continue;
			}

			if ( $existing ) {
				if ( $this->fill_blank_creator_types( $id, $ref, $existing ) ) {
					$notices[] = [
						'level' => 'info',
						'id'    => $id,
						'title' => sprintf( 'Creator types recorded for "%s".', $id ),
						'lines' => [ 'The stored reference had no person/organization type; this citation supplied one. No other value was changed.' ],
					];
				}

				$diff = $this->diff_against_stored( $ref, $existing );
				if ( $diff ) {
					$print = md5( $id . wp_json_encode( $diff ) );
					$new_prints[ $id ] = $print;
					if ( ( $fingerprints[ $id ] ?? '' ) !== $print ) {
						$notices[] = [
							'level' => 'warning',
							'id'    => $id,
							'title' => sprintf( 'Reference "%s" already exists.', $id ),
							'lines' => $diff,
						];
					}
				}
				continue;
			}

			$match = $this->find_by_strong_identifier( $ref );
			if ( $match ) {
				$remap[ $id ] = $match->uuid;
				$notices[]    = [
					'level' => 'info',
					'id'    => $id,
					'title' => 'Existing reference found.',
					'lines' => [ sprintf(
						'This citation matches "%s" by %s, so CiteKit reused that reference instead of creating a duplicate.',
						$match->uuid,
						strtoupper( $this->matched_kind )
					) ],
				];
				continue;
			}

			if ( $result['errors'] ) {
				$notices[] = [
					'level' => 'error',
					'id'    => $id,
					'title' => sprintf( 'Reference "%s" was not created.', $id ),
					'lines' => array_map(
						static fn( $e ) => $e['message'],
						$result['errors']
					),
				];
				continue;
			}

			if ( strlen( $id ) > 150 ) {
				$notices[] = [
					'level' => 'error',
					'id'    => $id,
					'title' => sprintf( 'Reference id "%s" is too long.', $id ),
					'lines' => [ sprintf( 'Ids can be up to 150 characters; this one is %d. Shorten it, or the citation will have nothing to point at.', strlen( $id ) ) ],
				];
				continue;
			}

			$row         = CiteKit_Reference_Schema::to_storage( $ref );
			$row['uuid'] = $id;
			$uuid        = $this->manager->insert_imported_reference( $row );
			if ( $uuid !== '' ) self::tag( $uuid, $tags );

			if ( $uuid === '' ) {
				$notices[] = [
					'level' => 'error',
					'id'    => $id,
					'title' => sprintf( 'Reference "%s" could not be saved.', $id ),
					'lines' => [ 'The reference limit for your plan may have been reached.' ],
				];
				continue;
			}

			$lines = array_map( static fn( $w ) => $w['message'], $result['warnings'] );
			array_unshift( $lines, 'Added from this post. Ingestion is not verification — review it before publishing.' );
			$notices[] = [
				'level' => 'info',
				'id'    => $id,
				'title' => sprintf( 'Reference "%s" created.', $id ),
				'lines' => $lines,
			];
		}

		if ( $remap ) $this->remap_cite_ids( $post_id, $post, $remap );

		foreach ( array_unique( array_merge( $touched, array_values( $remap ) ) ) as $uuid ) {
			$this->manager->refresh_reference_usage( $uuid );
		}

		update_post_meta( $post_id, self::FINGERPRINT_META, $new_prints );
		if ( $notices ) update_post_meta( $post_id, self::NOTICE_META, $notices );
		else            delete_post_meta( $post_id, self::NOTICE_META );
	}

	/**
	 * Adds the references carried by pasted [cite] shortcodes straight to the library, without a post.
	 * Works like saving a post that contains them: a reference already in the library is kept as it is
	 * (an empty one is filled in), and a source the library already has under another id, by DOI,
	 * PubMed ID or ISBN, is not added twice.
	 *
	 * @return array{imported:int, duplicates:int, problems:string[], capped:bool, found:int}
	 */
	public function import_text( string $text ): array {
		$out = [ 'imported' => 0, 'duplicates' => 0, 'problems' => [], 'capped' => false, 'found' => 0 ];

		foreach ( self::import_candidates( $text ) as $cand ) {
			$out['found']++;
			$attrs = $cand['attrs'];
			if ( ! is_array( $attrs ) ) {
				$out['problems'][] = self::snippet( $cand['raw'] ) . ': this shortcode could not be read. Check that every value is in matching quotes.';
				continue;
			}
			$tags = self::take_tags( $attrs );
			$id   = isset( $attrs['id'] ) ? trim( (string) $attrs['id'] ) : '';
			// [cite id="…" tags="…"] tags a reference the library already has.
			if ( count( $attrs ) <= 1 && $tags && $id !== '' && ( $have = $this->find_reference( $id ) ) && ! $this->is_placeholder( $have ) ) {
				self::tag( $id, $tags );
				$out['duplicates']++;
				continue;
			}
			if ( count( $attrs ) <= 1 ) {
				$out['problems'][] = ( isset( $attrs['id'] ) ? trim( (string) $attrs['id'] ) : self::snippet( $cand['raw'] ) ) . ': this shortcode has no source details to import, only an id.';
				continue;
			}
			$result = CiteKit_Reference_Schema::normalize( $attrs, 'shortcode' );
			$ref    = $result['reference'];
			$label  = $id !== '' ? $id : (string) ( $attrs['title'] ?? 'A shortcode with no id' );

			// An id the library already has keeps its stored details; an empty one is filled in.
			$existing = $id !== '' ? $this->find_reference( $id ) : null;
			if ( $existing && ! $this->is_placeholder( $existing ) ) {
				self::tag( $id, $tags );
				$out['duplicates']++;
				continue;
			}
			if ( $result['errors'] ) {
				$out['problems'][] = $label . ': ' . implode( ' ', array_map( static fn( $e ) => $e['message'], $result['errors'] ) );
				continue;
			}
			if ( $existing ) {
				if ( $this->fill_placeholder( $id, $ref ) ) {
					self::tag( $id, $tags );
					$out['imported']++;
				} else {
					$out['problems'][] = $label . ': the reference could not be saved.';
				}
				continue;
			}
			if ( strlen( $id ) > 150 ) {
				$out['problems'][] = sprintf( '%s: the id is %d characters long; ids can be up to 150.', substr( $id, 0, 40 ) . '…', strlen( $id ) );
				continue;
			}


			if ( $match = $this->find_by_strong_identifier( $ref ) ) {
				self::tag( (string) $match->uuid, $tags );
				$out['duplicates']++;
				continue;
			}

			$row = CiteKit_Reference_Schema::to_storage( $ref );
			if ( trim( (string) ( $row['title'] ?? '' ) ) === '' && trim( (string) ( $row['author'] ?? '' ) ) === '' ) {
				$out['problems'][] = $label . ': no title or author, so it was not added.';
				continue;
			}
			if ( $id !== '' ) {
				$row['uuid'] = $id;
			}
			$uuid = $this->manager->insert_imported_reference( $row );
			if ( $uuid === '' ) {
				$out['capped'] = true;
				break;
			}
			self::tag( $uuid, $tags );
			$out['imported']++;
		}

		return $out;
	}

	/**
	 * Every [cite] in pasted text, read with quotes respected, so a value such as
	 * title="Study [Revised Edition]" stays whole. Unlike a post, pasted text never passes
	 * through WordPress's shortcode parser, which stops at the first "]".
	 *
	 * @return array<int, array{raw:string, attrs:?array}>
	 */
	public static function import_candidates( string $text ): array {
		$text = self::unlink_urls( $text );
		$out  = [];
		$len  = strlen( $text );
		$pos = 0;
		while ( false !== ( $start = stripos( $text, '[cite', $pos ) ) ) {
			$after = $start + 5;
			if ( $after < $len && ! preg_match( '/[\s\]\/]/', $text[ $after ] ) ) { $pos = $after; continue; }
			$quote = '';
			$end   = -1;
			$inner = '';
			for ( $i = $after; $i < $len; $i++ ) {
				$c = $text[ $i ];
				// The next [cite starts here, so this one was never closed (often an unmatched quote).
				if ( $c === '[' && preg_match( '/\G\[cite[\s\]\/]/i', $text, $mm, 0, $i ) ) break;
				if ( $quote !== '' ) {
					if ( $c === '\\' && $i + 1 < $len && ( $text[ $i + 1 ] === '"' || $text[ $i + 1 ] === "'" ) ) {
						// shortcode_parse_atts has no escapes; carry an escaped quote as an entity.
						$inner .= $text[ ++$i ] === '"' ? '&quot;' : '&#039;';
						continue;
					}
					if ( $c === $quote ) $quote = '';
					$inner .= $c;
					continue;
				}
				if ( $c === '"' || $c === "'" ) { $quote = $c; $inner .= $c; continue; }
				if ( $c === ']' ) { $end = $i; break; }
				$inner .= $c;
			}
			if ( $end < 0 ) {
				$stop  = $i < $len ? $i : $len;
				$out[] = [ 'raw' => substr( $text, $start, $stop - $start ), 'attrs' => null ];
				$pos   = max( $stop, $after );
				continue;
			}
			$attrs = shortcode_parse_atts( self::clean_attr_string( $inner ) );
			if ( is_array( $attrs ) ) {
				foreach ( $attrs as $k => $v ) {
					if ( is_string( $v ) ) $attrs[ $k ] = html_entity_decode( $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				}
			}
			$out[] = [ 'raw' => substr( $text, $start, $end - $start + 1 ), 'attrs' => is_array( $attrs ) ? $attrs : null ];
			$pos   = $end + 1;
		}
		return $out;
	}

	private static function unlink_urls( string $content ): string {
		return (string) preg_replace_callback(
			'#<a\b[^>]*>(.*?)</a>#is',
			static function ( $m ) {
				$text = html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				return preg_match( '#^\s*https?://#i', $text ) ? $text : $m[0];
			},
			$content
		);
	}

	/**
	 * tags="…" is organizing information, not a citation detail: it is taken out before the
	 * shortcode is read as a reference. Without Premium it is left alone, never applied.
	 */
	private static function take_tags( array &$attrs ): array {
		$raw = null;
		foreach ( $attrs as $k => $v ) {
			if ( is_string( $k ) && strtolower( trim( $k ) ) === 'tags' ) { $raw = $v; unset( $attrs[ $k ] ); }
		}
		if ( null === $raw || ! class_exists( 'CiteKit_Tags' ) || ! CiteKit_Tags::editable() ) return [];
		return CiteKit_Tags::parse( (string) $raw );
	}

	private static function tag( string $uuid, array $tags ): void {
		if ( $tags && $uuid !== '' && class_exists( 'CiteKit_Tags' ) ) CiteKit_Tags::instance()->add( $uuid, $tags );
	}

	private static function snippet( string $raw ): string {
		$raw = trim( preg_replace( '/\s+/', ' ', $raw ) );
		return mb_strlen( $raw ) > 60 ? mb_substr( $raw, 0, 57 ) . '…' : $raw;
	}

	public static function extract_payloads( string $content ): array {
		if ( strpos( $content, '[cite' ) === false ) return [];

		if ( method_exists( 'CiteKit_Manager', 'strip_code_regions' ) ) {
			$content = CiteKit_Manager::strip_code_regions( $content );
			if ( strpos( $content, '[cite' ) === false ) return [];
		}
		// The visual editor links pasted URLs, and its link can swallow the closing "] of the
		// shortcode (url="https://…"] becomes <a href="https://…&quot;]">https://…"]</a>).
		// Put a link whose text is a URL back to that plain text before reading citations.
		$content = self::unlink_urls( $content );

		$out = [];
		if ( ! preg_match_all( '/\[cite(?=[\s\]\/])([^\]]*)\]/is', $content, $m ) ) return [];
		foreach ( $m[1] as $attr_string ) {
			$attrs = shortcode_parse_atts( self::clean_attr_string( $attr_string ) );
			if ( ! is_array( $attrs ) ) continue;
			foreach ( $attrs as $k => $v ) {
				if ( is_string( $v ) ) $attrs[ $k ] = html_entity_decode( $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}

			if ( count( $attrs ) <= 1 ) continue;
			$out[] = $attrs;
		}
		return $out;
	}

	/**
	 * The visual editor turns URLs into links and encodes characters, so a pasted
	 * url="https://…" arrives as url="<a href="https://…">https://…</a>". Put the plain
	 * values back before reading the attributes.
	 */
	public static function clean_attr_string( string $s ): string {
		$s = preg_replace( '#<a\s[^>]*?href\s*=\s*(["\'])(.*?)\1[^>]*>.*?</a>#is', '$2', $s );
		$s = wp_strip_all_tags( (string) $s );
		$s = str_replace( [ '&#8220;', '&#8221;', '&#8243;', '“', '”', '″' ], '"', $s );
		return $s;
	}

	private string $matched_kind = '';

	private function find_by_strong_identifier( array $ref ) {
		$this->matched_kind = '';
		$ids = CiteKit_Reference_Schema::strong_identifiers( $ref );
		if ( ! $ids ) return null;

		global $wpdb;
		$t = $wpdb->prefix . 'citekit_citations';

		foreach ( $ids as $kind => $value ) {
			if ( $kind === 'doi' ) {
				$row = $wpdb->get_row( $wpdb->prepare(
					"SELECT * FROM `$t` WHERE LOWER(doi) = LOWER(%s) LIMIT 1", $value ) );
			} else {
				$row = $wpdb->get_row( $wpdb->prepare(
					"SELECT * FROM `$t` WHERE `$kind` = %s LIMIT 1", $value ) );
			}
			if ( $row ) { $this->matched_kind = $kind; return $row; }
		}
		return null;
	}

	private function remap_cite_ids( int $post_id, WP_Post $post, array $remap ): void {
		$content = (string) $post->post_content;

		$new = preg_replace_callback(
			'/\[cite(?=[\s\]\/])([^\]]*)\]/is',
			static function ( $m ) use ( $remap ) {
				$attrs = shortcode_parse_atts( $m[1] );
				$id    = is_array( $attrs ) ? trim( (string) ( $attrs['id'] ?? '' ) ) : '';
				if ( $id === '' || empty( $remap[ $id ] ) ) return $m[0];
				$replaced = preg_replace(
					'/(\bid\s*=\s*)(["\']?)' . preg_quote( $id, '/' ) . '\2/i',
					'$1$2' . $remap[ $id ] . '$2',
					$m[0],
					1
				);
				return is_string( $replaced ) ? $replaced : $m[0];
			},
			$content
		);

		if ( ! is_string( $new ) || $new === $content ) return;

		remove_action( 'save_post', [ $this, 'ingest_post' ], 20 );
		wp_update_post( [ 'ID' => $post_id, 'post_content' => $new ] );
		add_action( 'save_post', [ $this, 'ingest_post' ], 20, 3 );
	}

	private function is_placeholder( $row ): bool {
		return trim( (string) ( $row->title ?? '' ) ) === ''
			&& trim( (string) ( $row->author ?? '' ) ) === '';
	}

	private function fill_placeholder( string $uuid, array $ref ): bool {
		global $wpdb;
		$t   = $wpdb->prefix . 'citekit_citations';
		$row = CiteKit_Manager::sanitize_reference_row( CiteKit_Reference_Schema::to_storage( $ref ) );
		unset( $row['uuid'] );

		$columns = $wpdb->get_col( "SHOW COLUMNS FROM `$t`" );
		if ( $columns ) {
			$row = array_intersect_key( $row, array_flip( $columns ) );
		}
		if ( ! $row ) return false;

		$ok = $wpdb->update( $t, $row, [ 'uuid' => $uuid ] );
		if ( false === $ok ) return false;
		do_action( 'citekit_ref_changed', $uuid );
		return true;
	}

	private function find_reference( string $uuid ) {
		global $wpdb;
		$t = $wpdb->prefix . 'citekit_citations';
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$t` WHERE uuid = %s", $uuid ) );
	}

	private function diff_against_stored( array $incoming, $stored ): array {
		$stored_ref = CiteKit_Reference_Schema::from_storage( $stored );
		$lines      = [];

		$compare = [
			'title'     => 'Title',
			'container' => 'Container',
			'publisher' => 'Publisher',
			'place'     => 'Place',
			'volume'    => 'Volume',
			'issue'     => 'Issue',
			'pages'     => 'Pages',
			'edition'   => 'Edition',
			'number'    => 'Number',
			'url'       => 'URL',
			'type'      => 'Type',
		];
		foreach ( $compare as $field => $label ) {
			if ( ! isset( $incoming[ $field ] ) || $incoming[ $field ] === '' ) continue;
			$was = (string) ( $stored_ref[ $field ] ?? '' );
			if ( $was !== '' && $was !== (string) $incoming[ $field ] ) {
				$lines[] = sprintf( '%s — stored: %s | incoming: %s', $label, $was, $incoming[ $field ] );
			}
		}

		if ( ! empty( $incoming['issued']['year'] ) ) {
			$was = (string) ( $stored_ref['issued']['year'] ?? '' );
			if ( $was !== '' && $was !== (string) $incoming['issued']['year'] ) {
				$lines[] = sprintf( 'Year — stored: %s | incoming: %s', $was, $incoming['issued']['year'] );
			}
		}

		foreach ( [ 'doi' => 'DOI', 'isbn' => 'ISBN', 'pmid' => 'PMID' ] as $k => $label ) {
			if ( empty( $incoming['identifiers'][ $k ] ) ) continue;
			$was = (string) ( $stored_ref['identifiers'][ $k ] ?? '' );
			if ( $was !== '' && $was !== (string) $incoming['identifiers'][ $k ] ) {
				$lines[] = sprintf( '%s — stored: %s | incoming: %s', $label, $was, $incoming['identifiers'][ $k ] );
			}
		}

		if ( ! empty( $incoming['author'] ) ) {
			$in  = CiteKit_Reference_Schema::contributors_to_string( $incoming['author'] );
			$was = CiteKit_Reference_Schema::contributors_to_string( $stored_ref['author'] ?? [] );
			if ( $was !== '' && $in !== $was ) {
				$lines[] = sprintf( 'Author — stored: %s | incoming: %s', $was, $in );
			}
		}

		return $lines;
	}

	public function render_notices(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->base !== 'post' ) return;

		if ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) return;

		$post_id = get_the_ID();
		if ( ! $post_id ) return;

		$notices = $this->take_notices( (int) $post_id );
		if ( ! $notices ) return;

		foreach ( $notices as $n ) {
			$class = 'notice notice-' . ( $n['level'] === 'error' ? 'error' : ( $n['level'] === 'warning' ? 'warning' : 'info' ) );
			echo '<div class="' . esc_attr( $class ) . '"><p><strong>CiteKit:</strong> ' . esc_html( $n['title'] ) . '</p>';
			if ( ! empty( $n['lines'] ) ) {
				echo '<ul style="margin:0 0 8px 20px;list-style:disc">';
				foreach ( $n['lines'] as $line ) {
					echo '<li>' . esc_html( $line ) . '</li>';
				}
				echo '</ul>';
			}
			if ( $n['level'] === 'warning' ) {
				echo '<p>The stored reference was kept. Edit it in the '
				   . '<a href="' . esc_url( admin_url( 'admin.php?page=citekit-library' ) ) . '">Reference Library</a> '
				   . 'if the incoming details are correct.</p>';
			}
			if ( in_array( $n['level'], [ 'error', 'warning' ], true ) ) {
				echo '<p>' . CiteKit_AI_Help::link( 'reference', implode( ' ', (array) ( $n['lines'] ?? [] ) ) ) . '</p>';
			}
			echo '</div>';
		}
	}

	private function fill_blank_creator_types( string $uuid, array $ref, $existing ): bool {
		$stored_json = (string) ( $existing->creators ?? '' );
		$stored      = CiteKit_Reference_Schema::creators_from_json( $stored_json );

		$raw = json_decode( $stored_json, true );
		if ( ! is_array( $raw ) ) $raw = [];

		$changed = false;
		$index   = array_fill_keys( CiteKit_Reference_Schema::ROLES, 0 );

		foreach ( $raw as $i => $entry ) {
			if ( ! is_array( $entry ) ) continue;
			$role = (string) ( $entry['role'] ?? 'author' );
			if ( ! isset( $index[ $role ] ) ) $role = 'author';
			$pos  = $index[ $role ]++;

			if ( ! empty( $entry['type'] ) ) continue;

			$incoming = $ref[ $role ][ $pos ] ?? null;
			if ( ! is_array( $incoming ) ) continue;

			if ( ! empty( $incoming['literal'] ) ) {
				$raw[ $i ] = [ 'role' => $role, 'type' => 'organization', 'name' => $incoming['literal'] ];
				$changed   = true;
			} elseif ( ! empty( $incoming['family'] ) ) {
				$e = [ 'role' => $role, 'type' => 'person', 'family' => (string) $incoming['family'] ];
				if ( ! empty( $incoming['given'] )  ) $e['given']  = $incoming['given'];
				if ( ! empty( $incoming['suffix'] ) ) $e['suffix'] = $incoming['suffix'];
				$raw[ $i ] = $e;
				$changed   = true;
			}
		}

		if ( ! $raw && ( ! empty( $ref['author'] ) || ! empty( $ref['editor'] ) ) ) {
			$same = CiteKit_Reference_Schema::contributors_to_string( $ref['author'] ?? [] )
				=== trim( (string) ( $existing->author ?? '' ) );
			if ( $same ) {
				$json    = CiteKit_Reference_Schema::creators_to_json( $ref );
				$changed = $json !== '';
				$raw     = $changed ? json_decode( $json, true ) : [];
			}
		}

		if ( ! $changed ) return false;

		global $wpdb;
		$t = $wpdb->prefix . 'citekit_citations';
		$wpdb->update( $t, [ 'creators' => (string) wp_json_encode( array_values( $raw ) ) ], [ 'uuid' => $uuid ] );
		do_action( 'citekit_ref_changed', $uuid );
		return true;
	}

	private function take_notices( int $post_id ): array {
		$notices = get_post_meta( $post_id, self::NOTICE_META, true );
		if ( ! is_array( $notices ) || ! $notices ) return [];
		delete_post_meta( $post_id, self::NOTICE_META );
		return $notices;
	}

	public function register_rest_route(): void {
		register_rest_route(
			'citekit/v1',
			'/ingest-notices/(?P<id>\d+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'rest_notices' ],
				'permission_callback' => static function ( $request ) {
					return current_user_can( 'edit_post', (int) $request['id'] );
				},
				'args'                => [
					'id' => [
						'validate_callback' => static fn( $v ) => is_numeric( $v ),
					],
				],
			]
		);
	}

	public function rest_notices( $request ): array {
		$notices = $this->take_notices( (int) $request['id'] );
		$out     = [];
		foreach ( $notices as $n ) {
			$out[] = [
				'level' => in_array( ( $n['level'] ?? '' ), [ 'error', 'warning', 'info' ], true ) ? $n['level'] : 'info',
				'id'    => (string) ( $n['id'] ?? '' ),
				'title' => (string) ( $n['title'] ?? '' ),
				'lines' => array_values( array_map( 'strval', (array) ( $n['lines'] ?? [] ) ) ),
			];
		}
		return $out;
	}

	public function enqueue_editor_notices(): void {
		$post_id = (int) get_the_ID();
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) return;
		if ( ! in_array( get_post_type( $post_id ), $this->manager->supported_post_types(), true ) ) return;

		$js = sprintf(
			'( function ( wp, postId ) {
	if ( ! wp || ! wp.data || ! wp.apiFetch || ! wp.data.dispatch( "core/notices" ) ) { return; }

	var pending = false;

	function show( notices ) {
		if ( ! notices || ! notices.length ) { return; }
		notices.forEach( function ( n, i ) {
			var text = "CiteKit: " + n.title;
			if ( n.lines && n.lines.length ) { text += " " + n.lines.join( " " ); }
			if ( n.level === "warning" ) { text += " The stored reference was kept; edit it in the Reference Library if the incoming details are correct."; }
			wp.data.dispatch( "core/notices" ).createNotice(
				n.level === "error" ? "error" : ( n.level === "warning" ? "warning" : "info" ),
				text,
				{ id: "citekit-ingest-" + postId + "-" + i + "-" + Date.now(), isDismissible: true, actions: n.level !== "info" && window.CiteKitAIHelp ? [ window.CiteKitAIHelp.action( "reference", text ) ] : [] }
			);
		} );
	}

	function fetchNotices() {
		if ( pending ) { return; }
		pending = true;
		wp.apiFetch( { path: "/citekit/v1/ingest-notices/" + postId } )
			.then( function ( notices ) { pending = false; show( notices ); } )
			.catch( function () { pending = false; } );
	}

	// Anything left from the save that produced this page load.
	fetchNotices();

	var wasSaving = false;
	wp.data.subscribe( function () {
		var editor = wp.data.select( "core/editor" );
		if ( ! editor ) { return; }
		var saving = editor.isSavingPost() && ! editor.isAutosavingPost();
		if ( wasSaving && ! saving ) { fetchNotices(); }
		wasSaving = saving;
	} );
} )( window.wp, %d );',
			$post_id
		);

		wp_add_inline_script( 'wp-edit-post', $js );
	}
}
