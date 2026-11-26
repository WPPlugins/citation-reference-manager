<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Interop {
	const NONCE = 'citekit_interop';

	private CiteKit_Manager $manager;

	private const TYPE_TO_CSL = [
		'webpage'         => 'webpage',
		'journal-article' => 'article-journal',
		'book'            => 'book',
		'chapter'         => 'chapter',
		'report'          => 'report',
		'news'            => 'article-newspaper',
		'thesis'          => 'thesis',
		'ai'              => 'webpage',
		'dataset'         => 'dataset',
		'standard'        => 'standard',
		'video'           => 'motion_picture',
		'social'          => 'post',
		'wiki'            => 'entry-encyclopedia',
		'code'            => 'software',
		'film'            => 'motion_picture',
		'tv-episode'      => 'broadcast',
		'podcast-episode' => 'broadcast',
		'music'           => 'song',
		'audiobook'       => 'book',
	];
	private const CSL_TO_TYPE = [
		'article-journal'   => 'journal-article',
		'article'           => 'journal-article',
		'article-newspaper' => 'news',
		'article-magazine'  => 'news',
		'book'              => 'book',
		'chapter'           => 'chapter',
		'paper-conference'  => 'journal-article',
		'report'            => 'report',
		'thesis'            => 'thesis',
		'webpage'           => 'webpage',
		'post-weblog'       => 'webpage',
		'dataset'           => 'dataset',
		'standard'          => 'standard',
		'software'          => 'code',
		'post'              => 'social',
		'entry-encyclopedia'=> 'wiki',
		'motion_picture'    => 'film',
		'broadcast'         => 'tv-episode',
		'song'              => 'music',
	];
	private const TYPE_TO_BIBTEX = [
		'webpage'         => 'online',
		'journal-article' => 'article',
		'book'            => 'book',
		'chapter'         => 'incollection',
		'report'          => 'techreport',
		'news'            => 'article',
		'thesis'          => 'phdthesis',
		'ai'              => 'misc',
	];
	private const BIBTEX_TO_TYPE = [
		'article'       => 'journal-article',
		'book'          => 'book',
		'booklet'       => 'book',
		'inbook'        => 'chapter',
		'incollection'  => 'chapter',
		'inproceedings' => 'journal-article',
		'conference'    => 'journal-article',
		'techreport'    => 'report',
		'mastersthesis' => 'thesis',
		'phdthesis'     => 'thesis',
		'online'        => 'webpage',
		'electronic'    => 'webpage',
		'misc'          => 'webpage',
		'unpublished'   => 'webpage',
	];
	private const TYPE_TO_RIS = [
		'webpage'         => 'ELEC',
		'journal-article' => 'JOUR',
		'book'            => 'BOOK',
		'chapter'         => 'CHAP',
		'report'          => 'RPRT',
		'news'            => 'NEWS',
		'thesis'          => 'THES',
		'ai'              => 'ELEC',
	];
	private const RIS_TO_TYPE = [
		'JOUR' => 'journal-article',
		'BOOK' => 'book',
		'CHAP' => 'chapter',
		'RPRT' => 'report',
		'NEWS' => 'news',
		'MGZN' => 'news',
		'NEWP' => 'news',
		'THES' => 'thesis',
		'ELEC' => 'webpage',
		'WEB'  => 'webpage',
		'ICOMM' => 'webpage',
		'GEN'  => 'webpage',
	];

	public function __construct( CiteKit_Manager $manager ) {
		$this->manager = $manager;
		add_action( 'wp_ajax_citekit_import', [ $this, 'ajax_import' ] );
		add_action( 'wp_ajax_citekit_export', [ $this, 'ajax_export' ] );
	}

	public function config(): array {
		return [
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( self::NONCE ),
		];
	}

	public function ajax_import(): void {
		check_ajax_referer( self::NONCE, 'nonce' );

		if ( ! current_user_can( CiteKit_Roles::IMPORT_EXPORT ) ) {
			wp_send_json_error( [ 'message' => 'Not allowed.' ] );
		}

		$format = sanitize_text_field( wp_unslash( $_POST['format'] ?? 'auto' ) );
		$data   = (string) wp_unslash( $_POST['data'] ?? '' );
		$data   = trim( $data );
		if ( $data === '' ) {
			wp_send_json_error( [ 'message' => 'Nothing to import.' ] );
		}

		if ( $format === 'auto' ) $format = $this->detect_format( $data );

		// [cite] shortcodes carrying their own details go in the way they would from a saved post.
		if ( $format === 'cite' ) {
			$ingest = class_exists( 'CiteKit_Cite_Ingest' ) ? CiteKit_Cite_Ingest::current() : null;
			if ( ! $ingest ) {
				wp_send_json_error( [ 'message' => 'Shortcode import is not available right now.' ] );
			}
			$res = $ingest->import_text( $data );
			if ( ! $res['found'] ) {
				wp_send_json_error( [ 'message' => 'No [cite] shortcodes were found.' ] );
			}
			wp_send_json_success( [
				'imported'   => $res['imported'],
				'skipped'    => 0,
				'duplicates' => $res['duplicates'],
				'capped'     => $res['capped'],
				'problems'   => $res['problems'],
				'format'     => 'cite',
			] );
		}

		switch ( $format ) {
			case 'bibtex':  $records = $this->parse_bibtex( $data );   break;
			case 'ris':     $records = $this->parse_ris( $data );      break;
			case 'csljson': $records = $this->parse_csl_json( $data ); break;
			default:
				wp_send_json_error( [ 'message' => 'Could not recognise the format. Pick one explicitly and try again.' ] );
		}

		if ( empty( $records ) ) {
			wp_send_json_error( [ 'message' => 'No references found in that ' . strtoupper( $format ) . ' data.' ] );
		}

		$imported = 0; $skipped = 0; $duplicates = 0; $capped = false;
		$seen = [];
		foreach ( $records as $rec ) {
			if ( ( $rec['title'] ?? '' ) === '' && ( $rec['author'] ?? '' ) === '' ) { $skipped++; continue; }
			$tags = class_exists( 'CiteKit_Tags' ) && CiteKit_Tags::editable() ? CiteKit_Tags::parse( (array) ( $rec['_tags'] ?? [] ) ) : [];
			$rec  = $this->through_schema( $rec, $format );
			$keys = $this->duplicate_keys( $rec );
			// Already in the library, or earlier in this same file: keep the one we have.
			if ( array_intersect( $keys, array_keys( $seen ) ) || $this->in_library( $rec ) ) { $duplicates++; continue; }
			$uuid = $this->manager->insert_imported_reference( $rec );
			if ( $uuid === '' ) { $capped = true; break; }
			if ( $tags ) CiteKit_Tags::instance()->add( $uuid, $tags );
			foreach ( $keys as $k ) $seen[ $k ] = true;
			$imported++;
		}

		wp_send_json_success( [
			'imported'   => $imported,
			'skipped'    => $skipped,
			'duplicates' => $duplicates,
			'capped'     => $capped,
			'format'     => $format,
		] );
	}

	/**
	 * What makes two references the same source: a shared DOI, PubMed ID or ISBN (either form),
	 * or, for a source with none of those, the same link and the same title.
	 */
	private function duplicate_keys( array $row ): array {
		$keys = [];
		$doi  = strtolower( trim( (string) ( $row['doi'] ?? '' ) ) );
		$doi  = (string) preg_replace( '#^(https?://(dx\.)?doi\.org/|doi:)#i', '', $doi );
		if ( $doi !== '' ) $keys[] = 'doi:' . $doi;
		$pmid = preg_replace( '/\D+/', '', (string) ( $row['pmid'] ?? '' ) );
		if ( $pmid !== '' ) $keys[] = 'pmid:' . $pmid;
		foreach ( self::isbn_forms( (string) ( $row['isbn'] ?? '' ) ) as $isbn ) $keys[] = 'isbn:' . $isbn;
		if ( ! $keys ) {
			$url   = strtolower( trim( (string) ( $row['url'] ?? '' ) ) );
			$title = strtolower( trim( (string) preg_replace( '/\s+/', ' ', (string) ( $row['title'] ?? '' ) ) ) );
			if ( $url !== '' && $title !== '' ) $keys[] = 'web:' . untrailingslashit( $url ) . '|' . $title;
		}
		return $keys;
	}

	/** An ISBN as written, plus its ISBN-10 or ISBN-13 equivalent. */
	private static function isbn_forms( string $isbn ): array {
		$d = strtoupper( (string) preg_replace( '/[^0-9Xx]/', '', $isbn ) );
		if ( $d === '' ) return [];
		$out = [ $d ];
		if ( strlen( $d ) === 10 ) {
			$core = '978' . substr( $d, 0, 9 );
			$sum  = 0;
			for ( $i = 0; $i < 12; $i++ ) $sum += (int) $core[ $i ] * ( $i % 2 ? 3 : 1 );
			$out[] = $core . ( ( 10 - $sum % 10 ) % 10 );
		} elseif ( strlen( $d ) === 13 && strpos( $d, '978' ) === 0 ) {
			$core = substr( $d, 3, 9 );
			$sum  = 0;
			for ( $i = 0; $i < 9; $i++ ) $sum += (int) $core[ $i ] * ( 10 - $i );
			$check = ( 11 - $sum % 11 ) % 11;
			$out[] = $core . ( $check === 10 ? 'X' : (string) $check );
		}
		return $out;
	}

	private function in_library( array $row ): bool {
		global $wpdb;
		$t = $wpdb->prefix . 'citekit_citations';
		foreach ( $this->duplicate_keys( $row ) as $key ) {
			[ $kind, $value ] = explode( ':', $key, 2 );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			switch ( $kind ) {
				case 'doi':
					$found = $wpdb->get_var( $wpdb->prepare(
						"SELECT 1 FROM `$t` WHERE LOWER(doi) IN (%s, %s, %s) LIMIT 1",
						$value, 'https://doi.org/' . $value, 'http://dx.doi.org/' . $value ) );
					break;
				case 'pmid':
					$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM `$t` WHERE pmid = %s LIMIT 1", $value ) );
					break;
				case 'isbn':
					$found = $wpdb->get_var( $wpdb->prepare(
						"SELECT 1 FROM `$t` WHERE REPLACE(REPLACE(UPPER(isbn), '-', ''), ' ', '') = %s LIMIT 1", $value ) );
					break;
				default:
					[ $url, $title ] = explode( '|', $value, 2 );
					$found = $wpdb->get_var( $wpdb->prepare(
						"SELECT 1 FROM `$t` WHERE LOWER(TRIM(url)) IN (%s, %s) AND LOWER(TRIM(title)) = %s LIMIT 1",
						$url, $url . '/', $title ) );
			}
			// phpcs:enable
			if ( $found ) return true;
		}
		return false;
	}

	private function through_schema( array $rec, string $channel ): array {
		if ( ! class_exists( 'CiteKit_Reference_Schema' ) ) return $rec;
		$S = 'CiteKit_Reference_Schema';

		$stored_type = (string) ( $rec['source_type'] ?? 'webpage' );
		// A full date is kept whole; anything else falls back to its year.
		$iso = (bool) preg_match( '/^\d{4}(?:-\d{2}(?:-\d{2})?)?$/', (string) ( $rec['date'] ?? '' ) );
		$raw = [
			'type'      => $S::STORAGE_TO_TYPE[ $stored_type ] ?? 'web',
			'author'    => $rec['author']    ?? '',
			'editor'    => $rec['editor']    ?? '',
			'title'     => $rec['title']     ?? '',
			'container' => $rec['journal']   ?? '',
			'publisher' => $rec['publisher'] ?? '',
			'place'     => $rec['place']     ?? '',
			'year'      => $iso ? '' : ( $rec['year'] ?? '' ),
			'date'      => $iso ? $rec['date'] : '',
			'accessed'  => $rec['accessed']  ?? '',
			'volume'    => $rec['volume']    ?? '',
			'issue'     => $rec['issue']     ?? '',
			'pages'     => $rec['pages']     ?? '',
			'edition'   => $rec['edition']   ?? '',
			'number'    => $rec['number']    ?? '',
			'genre'     => $rec['genre']     ?? '',
			'version'   => ( $rec['version'] ?? '' ) !== '' ? $rec['version'] : ( $rec['model'] ?? '' ),
			'doi'       => $rec['doi']       ?? '',
			'isbn'      => $rec['isbn']      ?? '',
			'issn'      => $rec['issn']      ?? '',
			'url'       => $rec['url']       ?? '',
			'language'  => $rec['language']  ?? '',
		];
		foreach ( $S::EXTRA_ROLES as $role ) {
			if ( ( $rec[ $role ] ?? '' ) !== '' ) $raw[ $role ] = $rec[ $role ];
		}
		// Names read from CSL-JSON keep their person or organization form exactly.
		foreach ( (array) ( $rec['_names'] ?? [] ) as $role => $list ) {
			if ( is_array( $list ) && $list ) $raw[ $role ] = $list;
		}
		foreach ( [ 'pmid', 'note' ] as $k ) {
			if ( ( $rec[ $k ] ?? '' ) !== '' ) $raw[ $k ] = $rec[ $k ];
		}
		$raw = array_filter( $raw, static fn( $v ) => $v !== '' && $v !== [] );

		$res = $S::normalize( $raw, $channel );
		$row = $S::to_storage( $res['reference'] );

		foreach ( [ 'doi', 'isbn', 'issn', 'pmid' ] as $k ) {
			if ( ( $row[ $k ] ?? '' ) === '' && ( $rec[ $k ] ?? '' ) !== '' ) $row[ $k ] = $rec[ $k ];
		}
		if ( ( $row['url'] ?? '' ) === '' && ( $rec['url'] ?? '' ) !== '' ) $row['url'] = $rec['url'];

		foreach ( [ 'journal_abbrev', 'prompt' ] as $k ) {
			if ( ( $rec[ $k ] ?? '' ) !== '' ) $row[ $k ] = $rec[ $k ];
		}
		return $row;
	}

	private function detect_format( string $data ): string {
		if ( preg_match( '/\[cite(?=[\s\]\/])/i', $data ) ) return 'cite';
		$head = ltrim( $data );
		if ( $head !== '' && ( $head[0] === '{' || $head[0] === '[' ) ) return 'csljson';
		if ( preg_match( '/^\s*@\w+\s*\{/m', $data ) ) return 'bibtex';
		if ( preg_match( '/^\s*TY\s{2}-\s/m', $data ) ) return 'ris';
		return 'unknown';
	}

	private function parse_csl_json( string $data ): array {
		$json = json_decode( $data, true );
		if ( ! is_array( $json ) ) return [];

		if ( isset( $json['title'] ) || isset( $json['type'] ) ) $json = [ $json ];

		$out = [];
		foreach ( $json as $item ) {
			if ( ! is_array( $item ) ) continue;
			$csl_type = is_string( $item['type'] ?? null ) ? $item['type'] : '';
			$type     = self::CSL_TO_TYPE[ $csl_type ] ?? 'webpage';
			$genre    = is_scalar( $item['genre'] ?? null ) ? (string) $item['genre'] : '';
			$medium   = is_scalar( $item['medium'] ?? null ) ? (string) $item['medium'] : '';

			// Every contributor, by role, with person or organization kept.
			$names = [];
			if ( class_exists( 'CiteKit_Reference_Schema' ) ) {
				foreach ( CiteKit_Reference_Schema::ROLE_TO_CSL as $role => $var ) {
					$list = $this->csl_names( $item[ $var ] ?? [] );
					if ( $list ) $names[ $role ] = $list;
				}
			}

			// A type CiteKit wrote itself is taken as it is. Otherwise read it from the CSL type,
			// and only call something a podcast or an audiobook when the item says so.
			$own = is_array( $item['custom'] ?? null ) && is_string( $item['custom']['citekit_type'] ?? null ) ? $item['custom']['citekit_type'] : '';
			if ( $own !== '' && isset( self::TYPE_TO_CSL[ $own ] ) ) {
				$type = $own;
			} elseif ( $csl_type === 'broadcast' && ( stripos( $genre, 'podcast' ) !== false || stripos( $medium, 'podcast' ) !== false ) ) {
				$type = 'podcast-episode';
			} elseif ( $csl_type === 'motion_picture' && ! empty( $item['URL'] ) && ! empty( $item['container-title'] ) && empty( $names['director'] ) ) {
				$type = 'video';
			} elseif ( $csl_type === 'book' && ( isset( $names['narrator'] ) || preg_match( '/audio/i', $medium ) ) ) {
				$type = 'audiobook';
			}
			if ( $type === 'audiobook' && $genre === '' ) $genre = $medium;

			$llm      = $type === 'ai' || ( $type === 'webpage' && stripos( $genre, 'language model' ) !== false );
			$issued   = $this->csl_date( $item['issued'] ?? null );
			$accessed = $this->csl_date( $item['accessed'] ?? null );
			$version  = is_scalar( $item['version'] ?? null ) ? (string) $item['version'] : '';
			$str      = static fn( $k ) => is_scalar( $item[ $k ] ?? null ) ? (string) $item[ $k ] : '';

			$out[] = $this->clean_record( [
				'source_type'    => $type,
				'author'         => $this->csl_names_to_string( $item['author'] ?? [] ),
				'editor'         => $this->csl_names_to_string( $item['editor'] ?? [] ),
				'title'          => $str( 'title' ),
				'year'           => preg_match( '/^(\d{4})/', $issued, $m ) ? $m[1] : '',
				'date'           => $issued,
				'url'            => $str( 'URL' ),
				'journal'        => $str( 'container-title' ),
				'journal_abbrev' => $str( 'container-title-short' ) !== '' ? $str( 'container-title-short' ) : $str( 'journalAbbreviation' ),
				'volume'         => $str( 'volume' ),
				'issue'          => $str( 'issue' ),
				'pages'          => $str( 'page' ),
				'publisher'      => $str( 'publisher' ),
				'place'          => $str( 'publisher-place' ),
				'edition'        => $str( 'edition' ),
				'doi'            => $str( 'DOI' ),
				'isbn'           => $str( 'ISBN' ),
				'issn'           => $str( 'ISSN' ),
				'pmid'           => $str( 'PMID' ),
				'language'       => $str( 'language' ),
				'note'           => $str( 'note' ),
				'number'         => $str( 'number' ),
				'genre'          => $llm ? '' : $genre,
				// AI sources travel as a web page whose genre names a language model; its version is the model.
				'model'          => $llm ? $version : '',
				'version'        => $llm ? '' : $version,
				'accessed'       => $accessed,
				'_names'         => $names,
				// CiteKit's own tags travel in "custom"; keywords from other tools are not read as tags.
				'_tags'          => is_array( $item['custom']['citekit_tags'] ?? null ) ? $item['custom']['citekit_tags'] : [],
			] );
		}
		return $out;
	}

	/** A CSL date as "2024-01-15", "2025-04" or "2024"; a literal date is kept as written. */
	private function csl_date( $d ): string {
		if ( ! is_array( $d ) ) return '';
		$parts = $d['date-parts'][0] ?? null;
		if ( is_array( $parts ) && isset( $parts[0] ) && is_numeric( $parts[0] ) ) {
			$out = sprintf( '%04d', (int) $parts[0] );
			if ( isset( $parts[1] ) && is_numeric( $parts[1] ) && (int) $parts[1] >= 1 && (int) $parts[1] <= 12 ) {
				$out .= sprintf( '-%02d', (int) $parts[1] );
				if ( isset( $parts[2] ) && is_numeric( $parts[2] ) && (int) $parts[2] >= 1 && (int) $parts[2] <= 31 ) $out .= sprintf( '-%02d', (int) $parts[2] );
			}
			return $out;
		}
		foreach ( [ 'raw', 'literal' ] as $k ) {
			if ( is_scalar( $d[ $k ] ?? null ) && trim( (string) $d[ $k ] ) !== '' ) return trim( (string) $d[ $k ] );
		}
		return '';
	}

	/** CSL names as contributor records: family, given and suffix for people, literal for organizations. */
	private function csl_names( $names ): array {
		if ( ! is_array( $names ) ) return [];
		$out = [];
		foreach ( $names as $n ) {
			if ( ! is_array( $n ) ) continue;
			$lit = trim( (string) ( is_scalar( $n['literal'] ?? null ) ? $n['literal'] : '' ) );
			if ( $lit !== '' ) { $out[] = [ 'literal' => $lit ]; continue; }
			$family = trim( (string) ( is_scalar( $n['family'] ?? null ) ? $n['family'] : '' ) );
			$given  = trim( (string) ( is_scalar( $n['given'] ?? null ) ? $n['given'] : '' ) );
			if ( isset( $n['non-dropping-particle'] ) && is_scalar( $n['non-dropping-particle'] ) && trim( (string) $n['non-dropping-particle'] ) !== '' ) {
				$family = trim( $n['non-dropping-particle'] . ' ' . $family );
			}
			if ( $family === '' && $given === '' ) continue;
			if ( $family === '' ) { $family = $given; $given = ''; }
			$e = [ 'family' => $family ];
			if ( $given !== '' ) $e['given'] = $given;
			if ( is_scalar( $n['suffix'] ?? null ) && trim( (string) $n['suffix'] ) !== '' ) $e['suffix'] = trim( (string) $n['suffix'] );
			$out[] = $e;
		}
		return $out;
	}

	private function csl_names_to_string( $names ): string {
		if ( ! is_array( $names ) ) return '';
		$parts = [];
		foreach ( $names as $n ) {
			if ( ! is_array( $n ) ) continue;
			if ( is_scalar( $n['literal'] ?? null ) && $n['literal'] !== '' ) { $parts[] = (string) $n['literal']; continue; }
			$fam = trim( (string) ( is_scalar( $n['family'] ?? null ) ? $n['family'] : '' ) );
			$giv = trim( (string) ( is_scalar( $n['given'] ?? null ) ? $n['given'] : '' ) );
			if ( $fam === '' && $giv === '' ) continue;
			$parts[] = $giv !== '' ? $fam . ', ' . $giv : $fam;
		}
		return implode( '; ', $parts );
	}

	private function parse_ris( string $data ): array {
		$lines = preg_split( '/\r\n|\r|\n/', $data );
		$out = [];
		$cur = null;
		$authors = [];
		$editors = [];
		$last_tag = '';

		$flush = function () use ( &$cur, &$authors, &$editors, &$out ) {
			if ( $cur === null ) return;
			if ( $authors ) $cur['author'] = implode( '; ', $authors );
			if ( $editors ) $cur['editor'] = implode( '; ', $editors );
			$out[] = $this->clean_record( $cur );
			$cur = null; $authors = []; $editors = [];
		};

		foreach ( $lines as $line ) {
			if ( preg_match( '/^([A-Z0-9]{2})\s{2}-\s?(.*)$/', $line, $m ) ) {
				$tag = $m[1]; $val = trim( $m[2] ); $last_tag = $tag;
				switch ( $tag ) {
					case 'TY':
						$flush();
						$cur = [ 'source_type' => self::RIS_TO_TYPE[ strtoupper( $val ) ] ?? 'webpage' ];
						break;
					case 'ER':
						$flush();
						break;
					case 'AU': case 'A1': case 'A2':
						if ( $val !== '' ) $authors[] = $val;
						break;
					case 'ED': case 'A3':
						if ( $val !== '' ) $editors[] = $val;
						break;
					case 'TI': case 'T1': case 'CT':
						$cur['title'] = $val; break;
					case 'PY': case 'Y1': case 'DA':
						if ( preg_match( '/(\d{4})/', $val, $mm ) && empty( $cur['year'] ) ) $cur['year'] = $mm[1];
						break;
					case 'JO': case 'JF': case 'JA': case 'T2':
						if ( empty( $cur['journal'] ) ) $cur['journal'] = $val;
						break;
					case 'J2':
						$cur['journal_abbrev'] = $val; break;
					case 'VL': $cur['volume'] = $val; break;
					case 'IS': case 'CP': $cur['issue'] = $val; break;
					case 'SP': $cur['_sp'] = $val; break;
					case 'EP': $cur['_ep'] = $val; break;
					case 'PB': $cur['publisher'] = $val; break;
					case 'CY': case 'PP': $cur['place'] = $val; break;
					case 'ET': $cur['edition'] = $val; break;
					case 'DO': $cur['doi'] = $val; break;
					case 'UR': case 'L1': if ( empty( $cur['url'] ) ) $cur['url'] = $val; break;
					case 'Y2': if ( preg_match( '/[\d-]{4,}/', $val, $mm ) ) $cur['accessed'] = trim( $mm[0], '-' ); break;
					case 'C1':
						if ( preg_match( '/^Model:\s*(.+)$/i', $val, $mm ) ) $cur['model'] = trim( $mm[1] );
						break;
					case 'N1': case 'N2':
						if ( empty( $cur['prompt'] ) ) $cur['prompt'] = $val;
						break;
					case 'AB':  break;
				}
			} elseif ( $cur !== null && $last_tag === 'AB' ) {
				continue;
			}
		}
		$flush();

		foreach ( $out as &$r ) {
			if ( isset( $r['_sp'] ) || isset( $r['_ep'] ) ) {
				$sp = $r['_sp'] ?? ''; $ep = $r['_ep'] ?? '';
				$r['pages'] = ( $sp !== '' && $ep !== '' ) ? "$sp-$ep" : ( $sp !== '' ? $sp : $ep );
				unset( $r['_sp'], $r['_ep'] );
			}
		}
		unset( $r );
		return $out;
	}

	private function parse_bibtex( string $data ): array {
		$out = [];
		$len = strlen( $data );
		$i = 0;
		while ( $i < $len ) {
			if ( $data[ $i ] !== '@' ) { $i++; continue; }

			$j = $i + 1;
			while ( $j < $len && ctype_alpha( $data[ $j ] ) ) $j++;
			$etype = strtolower( substr( $data, $i + 1, $j - $i - 1 ) );

			if ( in_array( $etype, [ 'string', 'preamble', 'comment' ], true ) ) { $i = $j; continue; }

			while ( $j < $len && $data[ $j ] !== '{' ) $j++;
			if ( $j >= $len ) break;

			$depth = 0; $k = $j;
			for ( ; $k < $len; $k++ ) {
				if ( $data[ $k ] === '{' ) $depth++;
				elseif ( $data[ $k ] === '}' ) { $depth--; if ( $depth === 0 ) break; }
			}
			$body = substr( $data, $j + 1, $k - $j - 1 );
			$i = $k + 1;

			$rec = $this->parse_bibtex_entry( $etype, $body );
			if ( $rec ) $out[] = $rec;
		}
		return $out;
	}

	private function parse_bibtex_entry( string $etype, string $body ): ?array {
		$comma = strpos( $body, ',' );
		$fields_str = $comma === false ? '' : substr( $body, $comma + 1 );

		$fields = [];
		$n = strlen( $fields_str );
		$p = 0;
		while ( $p < $n ) {
			while ( $p < $n && ( ctype_space( $fields_str[ $p ] ) || $fields_str[ $p ] === ',' ) ) $p++;
			$ks = $p;
			while ( $p < $n && $fields_str[ $p ] !== '=' && ! ctype_space( $fields_str[ $p ] ) && $fields_str[ $p ] !== ',' ) $p++;
			$key = strtolower( trim( substr( $fields_str, $ks, $p - $ks ) ) );
			while ( $p < $n && ctype_space( $fields_str[ $p ] ) ) $p++;
			if ( $p >= $n || $fields_str[ $p ] !== '=' ) { $p++; continue; }
			$p++;

			while ( $p < $n && ctype_space( $fields_str[ $p ] ) ) $p++;
			if ( $p >= $n ) break;

			$val = '';
			if ( $fields_str[ $p ] === '{' ) {
				$d = 0;
				for ( ; $p < $n; $p++ ) {
					$c = $fields_str[ $p ];
					if ( $c === '{' ) { $d++; if ( $d === 1 ) continue; }
					elseif ( $c === '}' ) { $d--; if ( $d === 0 ) { $p++; break; } }
					$val .= $c;
				}
			} elseif ( $fields_str[ $p ] === '"' ) {
				$p++;
				while ( $p < $n && $fields_str[ $p ] !== '"' ) { $val .= $fields_str[ $p ]; $p++; }
				$p++;
			} else {
				while ( $p < $n && $fields_str[ $p ] !== ',' ) { $val .= $fields_str[ $p ]; $p++; }
			}
			if ( $key !== '' ) $fields[ $key ] = $this->bibtex_clean_value( $val );
		}

		$type = self::BIBTEX_TO_TYPE[ $etype ] ?? 'webpage';
		$journal = $fields['journal'] ?? $fields['booktitle'] ?? $fields['journaltitle'] ?? '';
		$pages   = str_replace( '--', '-', $fields['pages'] ?? '' );
		$year    = '';
		if ( isset( $fields['year'] ) && preg_match( '/(\d{4})/', $fields['year'], $m ) ) $year = $m[1];
		elseif ( isset( $fields['date'] ) && preg_match( '/(\d{4})/', $fields['date'], $m ) ) $year = $m[1];

		return $this->clean_record( [
			'source_type'    => $type,
			'author'         => $this->bibtex_names_to_string( $fields['author'] ?? '' ),
			'editor'         => $this->bibtex_names_to_string( $fields['editor'] ?? '' ),
			'title'          => $fields['title'] ?? '',
			'year'           => $year,
			'url'            => $fields['url'] ?? ( $fields['howpublished'] ?? '' ),
			'journal'        => $journal,
			'journal_abbrev' => $fields['shortjournal'] ?? '',
			'volume'         => $fields['volume'] ?? '',
			'issue'          => $fields['number'] ?? ( $fields['issue'] ?? '' ),
			'pages'          => $pages,
			'publisher'      => $fields['publisher'] ?? ( $fields['institution'] ?? ( $fields['school'] ?? '' ) ),
			'place'          => $fields['address'] ?? ( $fields['location'] ?? '' ),
			'edition'        => $fields['edition'] ?? '',
			'doi'            => $fields['doi'] ?? '',
			'model'          => $fields['version'] ?? '',
			'accessed'       => $fields['urldate'] ?? '',
			'prompt'         => $fields['note'] ?? '',
		] );
	}

	private function bibtex_clean_value( string $v ): string {
		$v = trim( $v );
		$v = str_replace( [ '{', '}' ], '', $v );

		$v = preg_replace( '/\s+/', ' ', $v );

		$v = preg_replace( '/\\\\[a-zA-Z]+\s?/', '', $v );

		return trim( (string) $v );
	}

	private function bibtex_names_to_string( string $raw ): string {
		$raw = trim( $raw );
		if ( $raw === '' ) return '';
		$names = preg_split( '/\s+and\s+/i', $raw );
		$names = array_map( 'trim', $names );
		return implode( '; ', array_filter( $names ) );
	}

	private function clean_record( array $r ): array {
		foreach ( $r as $k => $v ) {
			if ( is_string( $v ) ) $r[ $k ] = trim( $v );
		}

		if ( ( $r['source_type'] ?? '' ) === 'webpage' && ( $r['model'] ?? '' ) !== '' ) {
			$r['source_type'] = 'ai';
			if ( ! empty( $r['prompt'] ) ) {
				$r['prompt'] = trim( preg_replace( '/^Large language model\.\s*/i', '', $r['prompt'] ) );
			}
		}
		return $r;
	}

	public function ajax_export(): void {
		if ( ! current_user_can( CiteKit_Roles::IMPORT_EXPORT ) ) wp_die( 'Not allowed.' );
		check_admin_referer( self::NONCE, 'nonce' );

		$format = sanitize_text_field( wp_unslash( $_GET['format'] ?? 'csljson' ) );

		global $wpdb;
		$t    = $wpdb->prefix . 'citekit_citations';
		$rows = $wpdb->get_results( "SELECT * FROM `$t` ORDER BY author, title" ) ?: [];

		switch ( $format ) {
			case 'bibtex':
				$body = $this->export_bibtex( $rows );  $ext = 'bib';  $mime = 'application/x-bibtex'; break;
			case 'ris':
				$body = $this->export_ris( $rows );      $ext = 'ris';  $mime = 'application/x-research-info-systems'; break;
			case 'csljson':
			default:
				$body = $this->export_csl_json( $rows ); $ext = 'json'; $mime = 'application/json'; break;
		}

		nocache_headers();
		header( 'Content-Type: ' . $mime . '; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="citekit-references-' . gmdate( 'Ymd' ) . '.' . $ext . '"' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- file download
		exit;
	}

	private function names_from_string( string $s ): array {
		$s = trim( $s );
		if ( $s === '' ) return [];
		return array_values( array_filter( array_map( 'trim', preg_split( '/\s*;\s*/', $s ) ) ) );
	}

	/** A reference's tag names, for the keyword fields other reference managers read as tags. */
	private function tag_labels( $r ): array {
		if ( ! class_exists( 'CiteKit_Tags' ) || empty( $r->tags ) ) return [];
		$t = CiteKit_Tags::instance();
		return array_map( [ $t, 'label' ], CiteKit_Tags::slugs_in( $r->tags ) );
	}

	private function export_csl_json( array $rows ): string {
		$items = [];
		foreach ( $rows as $r ) {
			$type = (string) ( $r->source_type ?? 'webpage' );
			$g    = static fn( $k ) => trim( (string) ( $r->$k ?? '' ) );
			$item = [
				'id'     => $r->uuid,
				'type'   => self::TYPE_TO_CSL[ $type ] ?? 'webpage',
				// CiteKit's own source type, so a CiteKit import gets back exactly what was exported.
				'custom' => [ 'citekit_type' => $type ],
			];
			$tag_labels = $this->tag_labels( $r );
			if ( $tag_labels ) {
				$item['custom']['citekit_tags'] = $tag_labels;
				$item['keyword'] = implode( ', ', $tag_labels );
			}
			if ( $g( 'title' ) !== '' ) $item['title'] = $g( 'title' );

			// Contributors, from the structured list where there is one (keeps people and organizations apart).
			$creators = class_exists( 'CiteKit_Reference_Schema' ) ? CiteKit_Reference_Schema::creators_from_json( $g( 'creators' ) ) : [];
			$roles    = class_exists( 'CiteKit_Reference_Schema' ) ? CiteKit_Reference_Schema::ROLE_TO_CSL : [ 'author' => 'author', 'editor' => 'editor' ];
			foreach ( $roles as $role => $var ) {
				$names = $creators ? $this->contributors_to_csl( (array) ( $creators[ $role ] ?? [] ) ) : [];
				if ( ! $names && ( $role === 'author' || $role === 'editor' ) ) $names = $this->names_to_csl( $g( $role ) );
				if ( $names ) $item[ $var ] = $names;
			}

			$issued = $this->csl_date_parts( $g( 'issued' ) );
			if ( ! $issued && $g( 'year' ) !== '' ) $issued = $this->csl_date_parts( $g( 'year' ) );
			if ( $issued ) $item['issued'] = $issued;
			$accessed = $this->csl_date_parts( $g( 'accessed' ) );
			if ( $accessed ) $item['accessed'] = $accessed;

			$map = [
				'journal' => 'container-title', 'journal_abbrev' => 'container-title-short', 'volume' => 'volume',
				'issue' => 'issue', 'pages' => 'page', 'publisher' => 'publisher', 'place' => 'publisher-place',
				'edition' => 'edition', 'doi' => 'DOI', 'url' => 'URL', 'number' => 'number', 'isbn' => 'ISBN',
				'issn' => 'ISSN', 'pmid' => 'PMID', 'language' => 'language', 'note' => 'note',
			];
			foreach ( $map as $col => $var ) {
				if ( $g( $col ) !== '' ) $item[ $var ] = $g( $col );
			}

			if ( $type === 'ai' ) {
				if ( $g( 'model' ) !== '' ) $item['version'] = $g( 'model' );
				$item['genre'] = 'Large language model';
			} else {
				$version = $g( 'version' ) !== '' ? $g( 'version' ) : $g( 'model' );
				if ( $version !== '' ) $item['version'] = $version;
				$genre = $g( 'genre' );
				if ( $type === 'audiobook' ) {
					$item['medium'] = $genre !== '' ? $genre : 'Audiobook';
				} elseif ( $type === 'podcast-episode' ) {
					$item['genre'] = $genre !== '' ? $genre : 'Podcast episode';
				} elseif ( $genre !== '' ) {
					$item['genre'] = $genre;
				}
			}
			$items[] = $item;
		}
		return wp_json_encode( $items, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/** "2024-01-15", "2025-04" or "2024" as CSL date parts. */
	private function csl_date_parts( string $v ): array {
		if ( ! preg_match( '/^(\d{4})(?:-(\d{1,2}))?(?:-(\d{1,2}))?/', trim( $v ), $m ) ) return [];
		$dp = [ (int) $m[1] ];
		if ( ! empty( $m[2] ) && (int) $m[2] >= 1 && (int) $m[2] <= 12 ) {
			$dp[] = (int) $m[2];
			if ( ! empty( $m[3] ) && (int) $m[3] >= 1 ) $dp[] = (int) $m[3];
		}
		return [ 'date-parts' => [ $dp ] ];
	}

	/** Contributor records as CSL names: literal for organizations; family, given and suffix for people. */
	private function contributors_to_csl( array $list ): array {
		$out = [];
		foreach ( $list as $n ) {
			if ( ! is_array( $n ) ) continue;
			if ( ! empty( $n['literal'] ) ) { $out[] = [ 'literal' => (string) $n['literal'] ]; continue; }
			$e = array_filter( [ 'family' => (string) ( $n['family'] ?? '' ), 'given' => (string) ( $n['given'] ?? '' ), 'suffix' => (string) ( $n['suffix'] ?? '' ) ], 'strlen' );
			if ( $e ) $out[] = $e;
		}
		return $out;
	}

	private function names_to_csl( string $s ): array {
		$out = [];
		foreach ( $this->names_from_string( $s ) as $name ) {
			if ( strpos( $name, ',' ) !== false ) {
				[ $fam, $giv ] = array_map( 'trim', explode( ',', $name, 2 ) );
				$out[] = $giv !== '' ? [ 'family' => $fam, 'given' => $giv ] : [ 'family' => $fam ];
			} else {
				if ( strpos( $name, ' ' ) === false ) {
					$out[] = [ 'literal' => $name ];
				} else {
					$bits = explode( ' ', $name );
					$fam  = array_pop( $bits );
					$out[] = [ 'family' => $fam, 'given' => implode( ' ', $bits ) ];
				}
			}
		}
		return $out;
	}

	private function export_bibtex( array $rows ): string {
		$out = [];
		$seen = [];
		foreach ( $rows as $r ) {
			$etype = self::TYPE_TO_BIBTEX[ $r->source_type ?? 'webpage' ] ?? 'misc';
			$key   = $this->bibtex_key( $r, $seen );

			$fields = [];
			$auth = implode( ' and ', $this->names_from_string( $r->author ?? '' ) );
			$eds  = implode( ' and ', $this->names_from_string( $r->editor ?? '' ) );
			if ( $auth )    $fields['author'] = $auth;
			if ( $r->title ) $fields['title'] = $r->title;
			if ( $r->year ) $fields['year']  = $r->year;

			if ( in_array( $r->source_type, [ 'journal-article', 'news' ], true ) && $r->journal ) {
				$fields['journal'] = $r->journal;
			} elseif ( $r->source_type === 'chapter' && $r->journal ) {
				$fields['booktitle'] = $r->journal;
			}
			if ( $eds )        $fields['editor'] = $eds;
			if ( $r->volume )  $fields['volume'] = $r->volume;
			if ( $r->issue )   $fields['number'] = $r->issue;
			if ( $r->pages )   $fields['pages']  = str_replace( '-', '--', $r->pages );
			if ( $r->publisher ) $fields['publisher'] = $r->publisher;
			if ( $r->place )   $fields['address'] = $r->place;
			if ( $r->edition ) $fields['edition'] = $r->edition;
			if ( $r->doi )     $fields['doi'] = $r->doi;
			if ( $r->url )     $fields['url'] = $r->url;
			if ( ! empty( $r->model ) )  $fields['version'] = $r->model;
			if ( ! empty( $r->accessed ) ) $fields['urldate'] = $r->accessed;
			if ( ! empty( $r->prompt ) ) $fields['note'] = $r->prompt;
			if ( ( $r->source_type ?? '' ) === 'ai' ) {
				$fields['note'] = trim( 'Large language model. ' . ( $fields['note'] ?? '' ) );
			}
			$tag_labels = $this->tag_labels( $r );
			if ( $tag_labels ) $fields['keywords'] = implode( ', ', $tag_labels );

			$lines = [ '@' . $etype . '{' . $key . ',' ];
			foreach ( $fields as $fk => $fv ) {
				$lines[] = '  ' . $fk . ' = {' . $this->bibtex_escape( (string) $fv ) . '},';
			}
			$lines[] = '}';
			$out[] = implode( "\n", $lines );
		}
		return implode( "\n\n", $out ) . "\n";
	}

	private function bibtex_key( \stdClass $r, array &$seen ): string {
		$first = $this->names_from_string( $r->author ?? '' )[0] ?? ( $r->title ?? 'ref' );
		$surname = preg_split( '/[,\s]+/', trim( $first ) )[0] ?? 'ref';
		$base = preg_replace( '/[^A-Za-z0-9]/', '', $surname ) . ( $r->year ?: '' );
		if ( $base === '' ) $base = 'ref';
		$key = $base; $n = 1;
		while ( isset( $seen[ $key ] ) ) { $key = $base . chr( 96 + (++$n) ); }
		$seen[ $key ] = true;
		return $key;
	}

	private function bibtex_escape( string $v ): string {
		return str_replace( [ '{', '}' ], [ '\{', '\}' ], $v );
	}

	private function export_ris( array $rows ): string {
		$out = [];
		foreach ( $rows as $r ) {
			$ty = self::TYPE_TO_RIS[ $r->source_type ?? 'webpage' ] ?? 'GEN';
			$L = [ 'TY  - ' . $ty ];
			foreach ( $this->names_from_string( $r->author ?? '' ) as $a ) $L[] = 'AU  - ' . $a;
			foreach ( $this->names_from_string( $r->editor ?? '' ) as $e ) $L[] = 'ED  - ' . $e;
			if ( $r->title ) $L[] = 'TI  - ' . $r->title;
			if ( $r->year )  $L[] = 'PY  - ' . $r->year;
			if ( $r->journal ) {
				$L[] = ( $r->source_type === 'chapter' ? 'T2  - ' : 'JO  - ' ) . $r->journal;
			}
			if ( ! empty( $r->journal_abbrev ) ) $L[] = 'J2  - ' . $r->journal_abbrev;
			if ( $r->volume ) $L[] = 'VL  - ' . $r->volume;
			if ( $r->issue )  $L[] = 'IS  - ' . $r->issue;
			if ( $r->pages ) {
				$pp = preg_split( '/\s*-\s*/', (string) $r->pages, 2 );
				$L[] = 'SP  - ' . $pp[0];
				if ( isset( $pp[1] ) && $pp[1] !== '' ) $L[] = 'EP  - ' . $pp[1];
			}
			if ( $r->publisher ) $L[] = 'PB  - ' . $r->publisher;
			if ( $r->place )     $L[] = 'CY  - ' . $r->place;
			if ( $r->edition )   $L[] = 'ET  - ' . $r->edition;
			if ( $r->doi )       $L[] = 'DO  - ' . $r->doi;
			if ( $r->url )       $L[] = 'UR  - ' . $r->url;
			if ( ! empty( $r->accessed ) ) $L[] = 'Y2  - ' . $r->accessed;
			if ( ! empty( $r->model ) )    $L[] = 'C1  - Model: ' . $r->model;
			if ( ! empty( $r->prompt ) )   $L[] = 'N1  - ' . $r->prompt;
			foreach ( $this->tag_labels( $r ) as $kw ) $L[] = 'KW  - ' . $kw;
			$L[] = 'ER  - ';
			$out[] = implode( "\r\n", $L );
		}
		return implode( "\r\n", $out ) . "\r\n";
	}
}
