<?php
/**
 * CiteKit_Interop — reference exchange (import + export).
 *
 * Imports BibTeX, RIS, and CSL-JSON into the CiteKit reference library, and
 * exports the library back out to any of the three. Everything normalizes to
 * the one reference model already used by the plugin (the citekit_citations
 * columns): source_type, author, title, year, url, journal, journal_abbrev,
 * volume, issue, pages, publisher, place, editor, edition, doi, model, prompt,
 * accessed. Imported records become real library rows, not format-specific
 * blobs.
 *
 * Author strings use the library's convention throughout: "Family, Given"
 * entries joined with "; ". Dates are reduced to a 4-digit year (plus the
 * separate accessed date for AI/webpage sources).
 *
 * Endpoints (logged-in, edit_posts):
 *   citekit_import  (POST: format, data)          → JSON {imported, skipped, capped}
 *   citekit_export  (GET:  format)                → streams a downloadable file
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_Interop {

	const NONCE = 'citekit_interop';

	private CiteKit_Manager $manager;

	/* CiteKit source_type ⇄ the three exchange vocabularies. */
	private const TYPE_TO_CSL = [
		'webpage'         => 'webpage',
		'journal-article' => 'article-journal',
		'book'            => 'book',
		'chapter'         => 'chapter',
		'report'          => 'report',
		'news'            => 'article-newspaper',
		'thesis'          => 'thesis',
		'ai'              => 'webpage',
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
		'dataset'           => 'report',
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

	/* ================================================================
	 * IMPORT
	 * ================================================================ */
	public function ajax_import(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		// Import and export live on the Reference Library screen, so they
		// require the same capability as that screen.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Not allowed.' ] );
		}

		$format = sanitize_text_field( wp_unslash( $_POST['format'] ?? 'auto' ) );
		$data   = (string) wp_unslash( $_POST['data'] ?? '' );
		$data   = trim( $data );
		if ( $data === '' ) {
			wp_send_json_error( [ 'message' => 'Nothing to import.' ] );
		}

		if ( $format === 'auto' ) $format = $this->detect_format( $data );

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

		$imported = 0; $skipped = 0; $capped = false;
		foreach ( $records as $rec ) {
			if ( ( $rec['title'] ?? '' ) === '' && ( $rec['author'] ?? '' ) === '' ) { $skipped++; continue; }
			$rec  = $this->through_schema( $rec, $format );
			$uuid = $this->manager->insert_imported_reference( $rec );
			if ( $uuid === '' ) { $capped = true; break; }
			$imported++;
		}

		wp_send_json_success( [
			'imported' => $imported,
			'skipped'  => $skipped,
			'capped'   => $capped,
			'format'   => $format,
		] );
	}

	/**
	 * Run a parsed record through CiteKit Reference Schema v1 so BibTeX, RIS and
	 * CSL-JSON all share one normalization layer (names, dates, identifiers)
	 * instead of each adapter carrying its own rules. Import stays lenient: if a
	 * value fails validation we keep the original rather than dropping data.
	 */
	private function through_schema( array $rec, string $channel ): array {
		if ( ! class_exists( 'CiteKit_Reference_Schema' ) ) return $rec;
		$S = 'CiteKit_Reference_Schema';

		$stored_type = (string) ( $rec['source_type'] ?? 'webpage' );
		$raw = [
			'type'      => $S::STORAGE_TO_TYPE[ $stored_type ] ?? 'web',
			'author'    => $rec['author']    ?? '',
			'editor'    => $rec['editor']    ?? '',
			'title'     => $rec['title']     ?? '',
			'container' => $rec['journal']   ?? '',
			'publisher' => $rec['publisher'] ?? '',
			'place'     => $rec['place']     ?? '',
			'year'      => $rec['year']      ?? '',
			'accessed'  => $rec['accessed']  ?? '',
			'volume'    => $rec['volume']    ?? '',
			'issue'     => $rec['issue']     ?? '',
			'pages'     => $rec['pages']     ?? '',
			'edition'   => $rec['edition']   ?? '',
			'number'    => $rec['number']    ?? '',
			'genre'     => $rec['genre']     ?? '',
			'version'   => $rec['version']   ?? ( $rec['model'] ?? '' ),
			'doi'       => $rec['doi']       ?? '',
			'isbn'      => $rec['isbn']      ?? '',
			'issn'      => $rec['issn']      ?? '',
			'url'       => $rec['url']       ?? '',
			'language'  => $rec['language']  ?? '',
		];
		$raw = array_filter( $raw, static fn( $v ) => $v !== '' && $v !== [] );

		$res = $S::normalize( $raw, $channel );
		$row = $S::to_storage( $res['reference'] );

		// Lenient import: never lose a value just because it failed validation.
		foreach ( [ 'doi', 'isbn', 'issn', 'pmid' ] as $k ) {
			if ( ( $row[ $k ] ?? '' ) === '' && ( $rec[ $k ] ?? '' ) !== '' ) $row[ $k ] = $rec[ $k ];
		}
		if ( ( $row['url'] ?? '' ) === '' && ( $rec['url'] ?? '' ) !== '' ) $row['url'] = $rec['url'];

		// Fields outside the canonical v1 vocabulary but present in storage.
		foreach ( [ 'journal_abbrev', 'prompt' ] as $k ) {
			if ( ( $rec[ $k ] ?? '' ) !== '' ) $row[ $k ] = $rec[ $k ];
		}
		return $row;
	}

	private function detect_format( string $data ): string {
		$head = ltrim( $data );
		if ( $head !== '' && ( $head[0] === '{' || $head[0] === '[' ) ) return 'csljson';
		if ( preg_match( '/^\s*@\w+\s*\{/m', $data ) ) return 'bibtex';
		if ( preg_match( '/^\s*TY\s{2}-\s/m', $data ) ) return 'ris';
		return 'unknown';
	}

	/* ---- CSL-JSON ------------------------------------------------- */
	private function parse_csl_json( string $data ): array {
		$json = json_decode( $data, true );
		if ( ! is_array( $json ) ) return [];
		// Accept a single object or an array of objects.
		if ( isset( $json['title'] ) || isset( $json['type'] ) ) $json = [ $json ];

		$out = [];
		foreach ( $json as $item ) {
			if ( ! is_array( $item ) ) continue;
			$type = self::CSL_TO_TYPE[ $item['type'] ?? '' ] ?? 'webpage';

			$authors = $this->csl_names_to_string( $item['author'] ?? [] );
			$editors = $this->csl_names_to_string( $item['editor'] ?? [] );

			$year = '';
			$issued = $item['issued']['date-parts'][0][0] ?? ( $item['issued']['literal'] ?? '' );
			if ( $issued !== '' && preg_match( '/(\d{4})/', (string) $issued, $m ) ) $year = $m[1];

			$accessed = '';
			$acc_parts = $item['accessed']['date-parts'][0] ?? null;
			if ( is_array( $acc_parts ) && ! empty( $acc_parts[0] ) ) {
				$accessed = implode( '-', array_map( fn( $n ) => str_pad( (string) $n, 2, '0', STR_PAD_LEFT ), $acc_parts ) );
				$accessed = preg_replace( '/^0+(\d{4})/', '$1', $accessed ); // keep year unpadded
			}

			$out[] = $this->clean_record( [
				'source_type'    => $type,
				'author'         => $authors,
				'editor'         => $editors,
				'title'          => (string) ( $item['title'] ?? '' ),
				'year'           => $year,
				'url'            => (string) ( $item['URL'] ?? '' ),
				'journal'        => (string) ( $item['container-title'] ?? '' ),
				'journal_abbrev' => (string) ( $item['container-title-short'] ?? ( $item['journalAbbreviation'] ?? '' ) ),
				'volume'         => (string) ( $item['volume'] ?? '' ),
				'issue'          => (string) ( $item['issue'] ?? '' ),
				'pages'          => (string) ( $item['page'] ?? '' ),
				'publisher'      => (string) ( $item['publisher'] ?? '' ),
				'place'          => (string) ( $item['publisher-place'] ?? '' ),
				'edition'        => (string) ( $item['edition'] ?? '' ),
				'doi'            => (string) ( $item['DOI'] ?? '' ),
				'model'          => (string) ( $item['version'] ?? '' ),
				'accessed'       => $accessed,
			] );
		}
		return $out;
	}

	private function csl_names_to_string( $names ): string {
		if ( ! is_array( $names ) ) return '';
		$parts = [];
		foreach ( $names as $n ) {
			if ( ! is_array( $n ) ) continue;
			if ( isset( $n['literal'] ) && $n['literal'] !== '' ) { $parts[] = $n['literal']; continue; }
			$fam = trim( (string) ( $n['family'] ?? '' ) );
			$giv = trim( (string) ( $n['given'] ?? '' ) );
			if ( $fam === '' && $giv === '' ) continue;
			$parts[] = $giv !== '' ? $fam . ', ' . $giv : $fam;
		}
		return implode( '; ', $parts );
	}

	/* ---- RIS ------------------------------------------------------ */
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
					case 'AB': /* abstract — ignored */ break;
				}
			} elseif ( $cur !== null && $last_tag === 'AB' ) {
				// continuation line of an ignored abstract — skip
				continue;
			}
		}
		$flush();

		// Assemble page ranges captured as SP/EP.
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

	/* ---- BibTeX --------------------------------------------------- */
	private function parse_bibtex( string $data ): array {
		$out = [];
		$len = strlen( $data );
		$i = 0;
		while ( $i < $len ) {
			if ( $data[ $i ] !== '@' ) { $i++; continue; }
			// Read entry type.
			$j = $i + 1;
			while ( $j < $len && ctype_alpha( $data[ $j ] ) ) $j++;
			$etype = strtolower( substr( $data, $i + 1, $j - $i - 1 ) );
			// Skip @string/@preamble/@comment.
			if ( in_array( $etype, [ 'string', 'preamble', 'comment' ], true ) ) { $i = $j; continue; }
			// Expect '{'.
			while ( $j < $len && $data[ $j ] !== '{' ) $j++;
			if ( $j >= $len ) break;
			// Match the entry's braces.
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
		// First comma separates the cite key from the fields.
		$comma = strpos( $body, ',' );
		$fields_str = $comma === false ? '' : substr( $body, $comma + 1 );

		$fields = [];
		$n = strlen( $fields_str );
		$p = 0;
		while ( $p < $n ) {
			// key
			while ( $p < $n && ( ctype_space( $fields_str[ $p ] ) || $fields_str[ $p ] === ',' ) ) $p++;
			$ks = $p;
			while ( $p < $n && $fields_str[ $p ] !== '=' && ! ctype_space( $fields_str[ $p ] ) && $fields_str[ $p ] !== ',' ) $p++;
			$key = strtolower( trim( substr( $fields_str, $ks, $p - $ks ) ) );
			while ( $p < $n && ctype_space( $fields_str[ $p ] ) ) $p++;
			if ( $p >= $n || $fields_str[ $p ] !== '=' ) { $p++; continue; }
			$p++; // skip '='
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
		$v = str_replace( [ '{', '}' ], '', $v );          // strip protective braces
		$v = preg_replace( '/\s+/', ' ', $v );             // collapse whitespace
		$v = preg_replace( '/\\\\[a-zA-Z]+\s?/', '', $v );  // drop simple LaTeX macros
		return trim( (string) $v );
	}

	private function bibtex_names_to_string( string $raw ): string {
		$raw = trim( $raw );
		if ( $raw === '' ) return '';
		$names = preg_split( '/\s+and\s+/i', $raw );
		$names = array_map( 'trim', $names );
		return implode( '; ', array_filter( $names ) );
	}

	/* Shared cleanup: trim everything, drop internal temp keys. */
	private function clean_record( array $r ): array {
		foreach ( $r as $k => $v ) {
			if ( is_string( $v ) ) $r[ $k ] = trim( $v );
		}
		// model is CiteKit-specific to AI sources, so a webpage carrying one is
		// really an AI reference that round-tripped through a standard type.
		if ( ( $r['source_type'] ?? '' ) === 'webpage' && ( $r['model'] ?? '' ) !== '' ) {
			$r['source_type'] = 'ai';
			if ( ! empty( $r['prompt'] ) ) {
				$r['prompt'] = trim( preg_replace( '/^Large language model\.\s*/i', '', $r['prompt'] ) );
			}
		}
		return $r;
	}

	/* ================================================================
	 * EXPORT
	 * ================================================================ */
	public function ajax_export(): void {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.' );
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

	/* ---- CSL-JSON ------------------------------------------------- */
	private function export_csl_json( array $rows ): string {
		$items = [];
		foreach ( $rows as $r ) {
			$item = [
				'id'   => $r->uuid,
				'type' => self::TYPE_TO_CSL[ $r->source_type ?? 'webpage' ] ?? 'webpage',
			];
			if ( $r->title )  $item['title'] = $r->title;
			$auth = $this->names_to_csl( $r->author ?? '' );
			if ( $auth )      $item['author'] = $auth;
			$eds = $this->names_to_csl( $r->editor ?? '' );
			if ( $eds )       $item['editor'] = $eds;
			if ( $r->year )   $item['issued'] = [ 'date-parts' => [ [ (int) $r->year ] ] ];
			if ( $r->journal )        $item['container-title'] = $r->journal;
			if ( ! empty( $r->journal_abbrev ) ) $item['container-title-short'] = $r->journal_abbrev;
			if ( $r->volume )         $item['volume'] = $r->volume;
			if ( $r->issue )          $item['issue'] = $r->issue;
			if ( $r->pages )          $item['page'] = $r->pages;
			if ( $r->publisher )      $item['publisher'] = $r->publisher;
			if ( $r->place )          $item['publisher-place'] = $r->place;
			if ( $r->edition )        $item['edition'] = $r->edition;
			if ( $r->doi )            $item['DOI'] = $r->doi;
			if ( $r->url )            $item['URL'] = $r->url;
			if ( ! empty( $r->model ) )    $item['version'] = $r->model;
			if ( ( $r->source_type ?? '' ) === 'ai' ) $item['genre'] = 'Large language model';
			if ( ! empty( $r->accessed ) && preg_match( '/(\d{4})(?:-(\d{1,2}))?(?:-(\d{1,2}))?/', $r->accessed, $m ) ) {
				$dp = [ (int) $m[1] ];
				if ( ! empty( $m[2] ) ) $dp[] = (int) $m[2];
				if ( ! empty( $m[3] ) ) $dp[] = (int) $m[3];
				$item['accessed'] = [ 'date-parts' => [ $dp ] ];
			}
			$items[] = $item;
		}
		return wp_json_encode( $items, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	private function names_to_csl( string $s ): array {
		$out = [];
		foreach ( $this->names_from_string( $s ) as $name ) {
			if ( strpos( $name, ',' ) !== false ) {
				[ $fam, $giv ] = array_map( 'trim', explode( ',', $name, 2 ) );
				$out[] = $giv !== '' ? [ 'family' => $fam, 'given' => $giv ] : [ 'family' => $fam ];
			} else {
				// No comma: treat single-token as literal (orgs), else split "Given Family".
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

	/* ---- BibTeX --------------------------------------------------- */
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

	/* ---- RIS ------------------------------------------------------ */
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
			$L[] = 'ER  - ';
			$out[] = implode( "\r\n", $L );
		}
		return implode( "\r\n", $out ) . "\r\n";
	}
}
