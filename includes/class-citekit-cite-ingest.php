<?php
/**
 * [cite] payload ingestion — CiteKit Reference Schema v1.
 *
 * A [cite] shortcode may carry a full reference payload:
 *
 *   [cite id="nist-genai-2024" type="report" author="Autio, Chloe"
 *         title="…" year="2024" doi="10.6028/NIST.AI.600-1"]
 *
 * and every later occurrence is just [cite id="nist-genai-2024"]. Both render
 * identically; the payload exists so an article can *carry* its references —
 * for AI-assisted drafting, migrations, and hand-authored structured content.
 *
 * Two rules govern this, and they are the whole point:
 *
 *  1. THE LIBRARY IS AUTHORITATIVE. Payload metadata may CREATE a reference.
 *     It may never MODIFY an existing one. If the record already exists the
 *     stored version is used as-is and the editor is told what was ignored.
 *
 *  1b. DETERMINISTIC REUSE. Before creating, a payload carrying a DOI, PMID or
 *     ISBN that already exists in the library resolves to that record instead
 *     of creating a near-duplicate under a new id. Matching is exact-only —
 *     see the duplicate cutoff in CiteKit_Reference_Schema. No fuzzy matching.
 *
 *  2. RENDERING NEVER MUTATES. Ingestion runs on save_post, not while a page
 *     renders. A front-end request cannot create or change reference data.
 *
 * Notices are stored per post and shown on the editor screen; a conflict
 * fingerprint keeps the same unchanged conflict from nagging on every save.
 *
 * @package CiteKit
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Cite_Ingest {

	const NOTICE_META      = '_citekit_ingest_notices';
	const FINGERPRINT_META = '_citekit_ingest_fingerprints';

	private CiteKit_Manager $manager;

	public function __construct( CiteKit_Manager $manager ) {
		$this->manager = $manager;
		// Priority 20: after the manager's own process_post (10) has assigned
		// ids to any bare [cite] shortcodes.
		add_action( 'save_post', [ $this, 'ingest_post' ], 20, 3 );
		add_action( 'admin_notices', [ $this, 'render_notices' ] );
	}

	/* ================================================================
	 * INGESTION
	 * ================================================================ */
	public function ingest_post( int $post_id, $post, bool $update = false ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) return;
		if ( ! $post instanceof WP_Post ) return;
		if ( ! current_user_can( 'edit_post', $post_id ) ) return;
		// Follow the same post-type setting as the rest of CiteKit's editing UI,
		// so payload ingestion isn't a second way in on unsupported post types.
		if ( ! in_array( $post->post_type, $this->manager->supported_post_types(), true ) ) return;

		$payloads = self::extract_payloads( (string) $post->post_content );
		if ( ! $payloads ) {
			delete_post_meta( $post_id, self::NOTICE_META );
			return;
		}

		$notices      = [];
		$fingerprints = (array) get_post_meta( $post_id, self::FINGERPRINT_META, true );
		$new_prints   = [];
		$remap        = [];   // payload id => existing reference id
		$touched      = [];   // ids whose usage count needs refreshing

		foreach ( $payloads as $attrs ) {
			$id = isset( $attrs['id'] ) ? trim( (string) $attrs['id'] ) : '';
			if ( $id === '' ) continue;
			$touched[] = $id;

			$existing = $this->find_reference( $id );
			$result   = CiteKit_Reference_Schema::normalize( $attrs, 'shortcode' );
			$ref      = $result['reference'];

			// A row with no title and no author is a placeholder: the citation
			// scanner creates one for every [cite] id it sees, before this runs.
			// Filling it in is completing an empty stub, not overwriting a
			// stored reference, so the "library wins" rule doesn't apply.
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
				// The stored record wins. Report differences, change nothing.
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

			// Not stored under this id — but a strong identifier may already
			// name this exact work under a different id. Reuse it rather than
			// creating a near-duplicate.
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

			// New reference: blocking problems prevent creation, so a typo can't
			// silently lose metadata.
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

			$row         = CiteKit_Reference_Schema::to_storage( $ref );
			$row['uuid'] = $id;
			$uuid        = $this->manager->insert_imported_reference( $row );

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

		// Refresh usage counts last: process_post counted before ingestion ran,
		// and a reused reference means the post now points at a different id.
		foreach ( array_unique( array_merge( $touched, array_values( $remap ) ) ) as $uuid ) {
			$this->manager->refresh_reference_usage( $uuid );
		}

		update_post_meta( $post_id, self::FINGERPRINT_META, $new_prints );
		if ( $notices ) update_post_meta( $post_id, self::NOTICE_META, $notices );
		else            delete_post_meta( $post_id, self::NOTICE_META );
	}

	/**
	 * Pull every [cite …] shortcode carrying more than an id.
	 * Uses WordPress's own attribute parser so quoting rules match the renderer.
	 */
	public static function extract_payloads( string $content ): array {
		if ( strpos( $content, '[cite' ) === false ) return [];
		$out = [];
		if ( ! preg_match_all( '/\[cite\b([^\]]*)\]/is', $content, $m ) ) return [];
		foreach ( $m[1] as $attr_string ) {
			$attrs = shortcode_parse_atts( $attr_string );
			if ( ! is_array( $attrs ) ) continue;
			// Lightweight form: nothing to ingest.
			if ( count( $attrs ) <= 1 ) continue;
			$out[] = $attrs;
		}
		return $out;
	}

	/** Kind of identifier that produced the last match ('doi'|'pmid'|'isbn'). */
	private string $matched_kind = '';

	/**
	 * Look for an existing reference by exact normalized strong identifier.
	 * DOI, PMID and ISBN only — see the duplicate cutoff in the schema class.
	 */
	private function find_by_strong_identifier( array $ref ) {
		$this->matched_kind = '';
		$ids = CiteKit_Reference_Schema::strong_identifiers( $ref );
		if ( ! $ids ) return null;

		global $wpdb;
		$t = $wpdb->prefix . 'citekit_citations';

		foreach ( $ids as $kind => $value ) {
			if ( $kind === 'doi' ) {
				// DOI equivalence is case-insensitive for Basic Latin.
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

	/**
	 * Point [cite] shortcodes at the reference that was reused. Rewrites only
	 * the id attribute of [cite] shortcodes whose id was remapped, leaving the
	 * rest of the payload and the rest of the content untouched.
	 */
	private function remap_cite_ids( int $post_id, WP_Post $post, array $remap ): void {
		$content = (string) $post->post_content;

		$new = preg_replace_callback(
			'/\[cite\b([^\]]*)\]/is',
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

	/** True when the row exists but carries no bibliographic content yet. */
	private function is_placeholder( $row ): bool {
		return trim( (string) ( $row->title ?? '' ) ) === ''
			&& trim( (string) ( $row->author ?? '' ) ) === '';
	}

	/**
	 * Populate an empty placeholder row from a normalized reference.
	 *
	 * The row is filtered against the table's actual columns first: a single
	 * key with no matching column makes the whole UPDATE fail, which would
	 * silently leave the reference blank rather than reporting anything.
	 */
	private function fill_placeholder( string $uuid, array $ref ): bool {
		global $wpdb;
		$t   = $wpdb->prefix . 'citekit_citations';
		$row = CiteKit_Reference_Schema::to_storage( $ref );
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

	/**
	 * Compare an incoming payload with the stored record. Only fields the
	 * payload actually supplied are compared — silence is not disagreement.
	 */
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

	/* ================================================================
	 * EDITOR NOTICES
	 * ================================================================ */
	public function render_notices(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->base !== 'post' ) return;

		$post_id = get_the_ID();
		if ( ! $post_id ) return;

		$notices = get_post_meta( $post_id, self::NOTICE_META, true );
		if ( ! is_array( $notices ) || ! $notices ) return;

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
			echo '</div>';
		}

		delete_post_meta( $post_id, self::NOTICE_META );
	}
}
