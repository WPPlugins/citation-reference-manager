<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/class-citekit-page-reader.php';

final class CiteKit_Lookup {
	const NONCE       = 'citekit_lookup';
	const USER_AGENT  = 'Mozilla/5.0 (compatible; CiteKit Reference Manager; +https://citekit.com)';
	const MSG_BLOCKED = 'That site would not show the page to CiteKit, so its details could not be read. Enter them below.';

	public function __construct() {
		$map = [
			'citekit_lookup_url'    => 'ajax_url',
			'citekit_lookup_doi'    => 'ajax_doi',
			'citekit_lookup_isbn'   => 'ajax_isbn',
			'citekit_lookup_pubmed' => 'ajax_pubmed',
			'citekit_lookup_search' => 'ajax_search',
		];
		foreach ( $map as $action => $method ) {
			add_action( 'wp_ajax_' . $action, [ $this, $method ] );
		}
	}

	private function guard(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( CiteKit_Roles::CITE ) ) {
			wp_send_json_error( [ 'message' => 'You are not allowed to do this.' ] );
		}
	}

	public function ajax_url(): void {
		$this->guard();
		$raw = trim( (string) wp_unslash( $_POST['url'] ?? '' ) );
		if ( $raw !== '' && ! preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $raw ) && preg_match( '#^[^\s/]+\.[a-z]{2,}(/|\?|$)#i', $raw ) ) {
			$raw = 'https://' . $raw;
		}
		$url = esc_url_raw( $raw );
		if ( ! $url || ! filter_var( $url, FILTER_VALIDATE_URL ) || ! preg_match( '#^https?://#i', $url ) ) {
			wp_send_json_error( [ 'message' => 'Please enter a valid URL.' ] );
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( preg_match( '/(^|\.)(youtube\.com|youtu\.be)$/', $host ) ) {
			$this->lookup_youtube( $url );
			return;
		}

		// A DOI link or a PubMed link names a registry record, so the registry is asked.
		if ( preg_match( '/(^|\.)doi\.org$/', $host ) ) {
			$record = $this->doi_record( CiteKit_Page_Reader::norm_doi( $path ) );
			if ( is_array( $record ) ) wp_send_json_success( $record );
		}
		if ( 'pubmed.ncbi.nlm.nih.gov' === $host && preg_match( '#^/(\d{1,9})/?$#', $path, $m ) ) {
			$record = $this->pubmed_record( $m[1] );
			if ( is_array( $record ) ) wp_send_json_success( $record );
		}

		$doi_in_url = preg_match( '#/10\.\d{4,9}/#', $path ) ? CiteKit_Page_Reader::norm_doi( $path ) : '';

		$response = wp_safe_remote_get( $url, self::fetch_args( 12, self::USER_AGENT ) );
		if ( is_wp_error( $response ) ) {
			$this->finish_without_page( $doi_in_url, 'Could not reach that URL.' );
		}
		$code  = (int) wp_remote_retrieve_response_code( $response );
		$body  = (string) wp_remote_retrieve_body( $response );
		$ctype = wp_remote_retrieve_header( $response, 'content-type' );
		$ctype = strtolower( (string) ( is_array( $ctype ) ? reset( $ctype ) : $ctype ) );

		if ( 404 === $code || 410 === $code ) {
			$this->finish_without_page( $doi_in_url, sprintf( 'That page was not found (HTTP %d). Check the link.', $code ) );
		}
		if ( in_array( $code, [ 401, 403, 407, 429, 451, 503 ], true ) ) {
			$this->finish_without_page( $doi_in_url, self::MSG_BLOCKED );
		}
		if ( $code < 200 || $code >= 400 ) {
			$this->finish_without_page( $doi_in_url, sprintf( 'That site returned an error (HTTP %d).', $code ) );
		}

		$is_pdf  = false !== strpos( $ctype, 'pdf' ) || 0 === strncmp( ltrim( $body ), '%PDF-', 5 );
		$is_html = ! $is_pdf && ( '' === $ctype || preg_match( '#html|xml|text/plain#', $ctype ) );
		if ( ! $is_html ) {
			if ( $doi_in_url ) {
				$record = $this->doi_record( $doi_in_url );
				if ( is_array( $record ) ) wp_send_json_success( $record );
			}
			wp_send_json_success( [
				'type'    => 'webpage',
				'title'   => '',
				'authors' => [],
				'url'     => $url,
				'notice'  => $is_pdf
					? 'That link is a PDF, which states no source details CiteKit can read. Enter the title and author below.'
					: 'That link is a file, not a web page. Enter its details below.',
			] );
		}
		if ( '' === trim( $body ) ) {
			$this->finish_without_page( $doi_in_url, 'Empty response from URL.' );
		}

		$charset = preg_match( '/charset\s*=\s*["\']?([^;"\'\s]+)/i', $ctype, $cm ) ? $cm[1] : '';
		$result  = CiteKit_Page_Reader::read( $body, self::final_url( $response, $url ), [
			'charset' => $charset,
			'today'   => function_exists( 'wp_date' ) ? (string) wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' ),
		] );

		$state = CiteKit_Page_Reader::diagnose( $body, $result );
		if ( 'blocked' === $state ) {
			$this->finish_without_page( $doi_in_url, self::MSG_BLOCKED );
		}
		if ( 'missing' === $state ) {
			$this->finish_without_page( $doi_in_url, 'That page was not found. Check the link.' );
		}

		$fields = $this->fill_from_registry( CiteKit_Page_Reader::to_fields( $result ), $result );

		if ( '' === $fields['title'] ) {
			$fields['notice'] = 'That page does not state its title or author. Enter the details below.';
		} elseif ( in_array( 'inferred_family_name', (array) $fields['warnings'], true ) ) {
			$fields['notice'] = 'Found. Check the author field: the family name was taken from the word order.';
		}
		wp_send_json_success( $fields );
	}

	/** The page could not be read. A DOI in its address still names the work. */
	private function finish_without_page( string $doi, string $message ): void {
		if ( '' !== $doi ) {
			$record = $this->doi_record( $doi );
			if ( is_array( $record ) ) wp_send_json_success( $record );
		}
		wp_send_json_error( [ 'message' => $message ] );
	}

	/** Where the request ended up after redirects. */
	private static function final_url( $response, string $fallback ): string {
		if ( is_array( $response ) && isset( $response['http_response'] ) && is_object( $response['http_response'] )
			&& method_exists( $response['http_response'], 'get_response_object' ) ) {
			$object = $response['http_response']->get_response_object();
			if ( is_object( $object ) && ! empty( $object->url ) && preg_match( '#^https?://#i', (string) $object->url ) ) {
				return (string) $object->url;
			}
		}
		return $fallback;
	}

	/**
	 * A page that states a DOI but not who wrote the work, when, or what kind of
	 * work it is: fill those gaps from the DOI's registry record. What the page
	 * did state is kept.
	 */
	private function fill_from_registry( array $fields, array $result ): array {
		$doi = (string) ( $fields['doi'] ?? '' );
		if ( '' === $doi ) return $fields;

		$unclassified = false;
		foreach ( (array) ( $result['reference']['creators'] ?? [] ) as $c ) {
			if ( empty( $c['type'] ) ) $unclassified = true;
		}
		$weak_authors = empty( $fields['authors'] ) || $unclassified;
		$unsure_type  = 'webpage' === $fields['type'];
		$no_date      = '' === (string) $fields['year'];
		if ( ! $weak_authors && ! $unsure_type && ! $no_date ) return $fields;

		$record = $this->doi_record( $doi, 8 );
		if ( ! is_array( $record ) || ! self::same_work( (string) $fields['title'], (string) $record['title'] ) ) return $fields;

		if ( $weak_authors && ! empty( $record['authors'] ) ) {
			$fields['authors']     = $record['authors'];
			$fields['author_type'] = '';
			$fields['warnings']    = array_values( array_diff( (array) $fields['warnings'], [ 'inferred_family_name' ] ) );
		}
		if ( $no_date && ! empty( $record['year'] ) ) {
			$fields['year']   = (string) $record['year'];
			$fields['date']   = (string) $record['year'];
			$fields['issued'] = (string) $record['year'];
		}
		$typed = [ 'journal-article', 'proceedings-article', 'book', 'monograph', 'edited-book', 'reference-book', 'book-chapter', 'book-section', 'book-part' ];
		if ( $unsure_type && in_array( (string) ( $record['crossref_type'] ?? '' ), $typed, true ) ) {
			$fields['type']      = $record['type'];
			$fields['journal']   = (string) ( $record['journal'] ?? '' );
			$fields['bookTitle'] = (string) ( $record['bookTitle'] ?? '' );
			if ( '' === (string) $fields['publisher'] ) $fields['publisher'] = (string) ( $record['publisher'] ?? '' );
		}
		if ( in_array( $fields['type'], [ 'journal', 'chapter' ], true ) ) {
			foreach ( [ 'volume', 'issue', 'pages' ] as $k ) {
				if ( '' === (string) $fields[ $k ] && ! empty( $record[ $k ] ) ) $fields[ $k ] = (string) $record[ $k ];
			}
		}
		if ( '' === (string) $fields['isbn'] && ! empty( $record['isbn'] ) ) $fields['isbn'] = (string) $record['isbn'];
		return $fields;
	}

	/** Whether two titles name the same work, allowing for subtitles and punctuation. */
	private static function same_work( string $a, string $b ): bool {
		$fold = static function ( string $x ): string {
			$x = function_exists( 'mb_strtolower' ) ? mb_strtolower( wp_strip_all_tags( $x ), 'UTF-8' ) : strtolower( wp_strip_all_tags( $x ) );
			return trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $x ) );
		};
		$a = $fold( $a );
		$b = $fold( $b );
		if ( '' === $a || '' === $b ) return false;
		if ( $a === $b || 0 === strpos( $a, $b ) || 0 === strpos( $b, $a ) ) return true;
		similar_text( $a, $b, $pct );
		return $pct >= 80;
	}

	private function lookup_youtube( string $url ): void {
		$r = wp_remote_get(
			'https://www.youtube.com/oembed?url=' . rawurlencode( $url ) . '&format=json',
			[ 'timeout' => 10, 'user-agent' => 'Mozilla/5.0 (compatible; CiteKit/1.0)' ]
		);
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
			wp_send_json_error( [ 'message' => 'Could not fetch YouTube metadata. The video may be private or unavailable.' ] );
		}
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( empty( $data['title'] ) ) {
			wp_send_json_error( [ 'message' => 'Video not found or title unavailable.' ] );
		}
		$year = '';
		$page = wp_safe_remote_get( $url, self::fetch_args( 10, 'Mozilla/5.0 (compatible; CiteKit/1.0)' ) );
		if ( ! is_wp_error( $page ) ) {
			$body = wp_remote_retrieve_body( $page );
			if ( preg_match( '/"publishDate"\s*:\s*"(\d{4})-/', $body, $m ) ) {
				$year = $m[1];
			} elseif ( preg_match( '/"uploadDate"\s*:\s*"(\d{4})-/', $body, $m ) ) {
				$year = $m[1];
			}
		}
		wp_send_json_success( [
			'title'     => $data['title'],
			'authors'   => [ ! empty( $data['author_name'] ) ? $data['author_name'] : '' ],
			'year'      => $year,
			'publisher' => 'YouTube',
			'url'       => $url,
			'type'      => 'webpage',
			'site_name' => 'YouTube',
		] );
	}

	private static function fetch_args( int $timeout, string $user_agent ): array {
		return [
			'timeout'             => $timeout,
			'redirection'         => 3,
			'user-agent'          => $user_agent,
			'limit_response_size' => 2 * MB_IN_BYTES,
			'headers'             => [
				'Accept'          => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.5',
				'Accept-Language' => 'en;q=0.8,*;q=0.5',
			],
		];
	}

	public function ajax_doi(): void {
		$this->guard();
		$doi = preg_replace( '#^https?://(dx\.)?doi\.org/#', '', trim( sanitize_text_field( wp_unslash( $_POST['doi'] ?? '' ) ) ) );
		if ( empty( $doi ) ) {
			wp_send_json_error( [ 'message' => 'Please enter a DOI.' ] );
		}
		$record = $this->doi_record( $doi );
		if ( ! is_array( $record ) ) {
			wp_send_json_error( [ 'message' => $record ] );
		}
		wp_send_json_success( $record );
	}

	/**
	 * The registry record for a DOI.
	 *
	 * @return array|string The fields, or the reason there are none.
	 */
	private function doi_record( string $doi, int $timeout = 15 ) {
		if ( '' === $doi ) return 'Please enter a DOI.';
		$r = wp_remote_get( 'https://api.crossref.org/works/' . rawurlencode( $doi ), [
			'timeout'    => $timeout,
			'user-agent' => 'CiteKit/1.0 (mailto:hello@citekit.com)',
		] );
		if ( is_wp_error( $r ) ) return 'Could not reach CrossRef.';
		$code = wp_remote_retrieve_response_code( $r );
		if ( 404 === $code ) return 'DOI not found.';
		if ( 200 !== $code ) return 'CrossRef error (HTTP ' . $code . ').';

		$work = json_decode( wp_remote_retrieve_body( $r ), true )['message'] ?? [];
		$meta = [
			'title'     => $work['title'][0] ?? '',
			'authors'   => [],
			'year'      => '',
			'publisher' => $work['publisher'] ?? '',
			'journal'   => $work['container-title'][0] ?? '',
			'volume'    => $work['volume'] ?? '',
			'issue'     => $work['issue'] ?? '',
			'pages'     => $work['page'] ?? '',
			'doi'       => $doi,
			'url'       => 'https://doi.org/' . $doi,
			'type'      => 'journal',
		];
		foreach ( ( $work['author'] ?? [] ) as $a ) {
			$n = trim( ( $a['family'] ?? '' ) . ', ' . ( $a['given'] ?? '' ), ', ' );
			if ( $n ) $meta['authors'][] = $n;
		}
		$dp = $work['published-print']['date-parts'][0]
			?? $work['published-online']['date-parts'][0]
			?? $work['created']['date-parts'][0]
			?? [];
		if ( ! empty( $dp[0] ) ) $meta['year'] = (string) $dp[0];

		$cr = $work['type'] ?? '';
		if ( in_array( $cr, [ 'book', 'monograph', 'edited-book' ], true ) ) {
			$meta['type'] = 'book';
		} elseif ( in_array( $cr, [ 'book-chapter', 'book-section' ], true ) ) {
			$meta['type']      = 'chapter';
			$meta['bookTitle'] = $work['container-title'][0] ?? '';
			$meta['journal']   = '';
		}
		$meta['crossref_type'] = (string) $cr;
		if ( ! empty( $work['ISBN'][0] ) ) $meta['isbn'] = (string) $work['ISBN'][0];
		return $meta;
	}

	public function ajax_isbn(): void {
		$this->guard();
		$isbn = preg_replace( '/[^0-9Xx]/', '', sanitize_text_field( wp_unslash( $_POST['isbn'] ?? '' ) ) );
		if ( empty( $isbn ) ) {
			wp_send_json_error( [ 'message' => 'Please enter an ISBN.' ] );
		}

		$r = wp_remote_get( 'https://openlibrary.org/isbn/' . $isbn . '.json', [
			'timeout'    => 10,
			'user-agent' => 'CiteKit/1.0',
		] );
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
			$gb = wp_remote_get( 'https://www.googleapis.com/books/v1/volumes?q=isbn:' . $isbn, [ 'timeout' => 10 ] );
			if ( is_wp_error( $gb ) || 200 !== wp_remote_retrieve_response_code( $gb ) ) {
				wp_send_json_error( [ 'message' => 'ISBN not found.' ] );
			}
			$d = json_decode( wp_remote_retrieve_body( $gb ), true );
			if ( empty( $d['items'][0] ) ) {
				wp_send_json_error( [ 'message' => 'ISBN not found.' ] );
			}
			$v = $d['items'][0]['volumeInfo'] ?? [];
			wp_send_json_success( [
				'title'     => $v['title'] ?? '',
				'authors'   => $v['authors'] ?? [],
				'year'      => substr( $v['publishedDate'] ?? '', 0, 4 ),
				'publisher' => $v['publisher'] ?? '',
				'type'      => 'book',
				'url'       => $v['infoLink'] ?? '',
			] );
		}

		$book    = json_decode( wp_remote_retrieve_body( $r ), true );
		$authors = [];
		foreach ( ( $book['authors'] ?? [] ) as $a ) {
			$key = (string) ( $a['key'] ?? '' );
			if ( preg_match( '#^/authors/OL\d+A$#', $key ) ) {
				$ar = wp_remote_get( 'https://openlibrary.org' . $key . '.json', [ 'timeout' => 5 ] );
				if ( ! is_wp_error( $ar ) && 200 === wp_remote_retrieve_response_code( $ar ) ) {
					$ad = json_decode( wp_remote_retrieve_body( $ar ), true );
					if ( ! empty( $ad['name'] ) ) $authors[] = $ad['name'];
				}
			}
		}
		$year = '';
		if ( ! empty( $book['publish_date'] ) && preg_match( '/(\d{4})/', $book['publish_date'], $m ) ) {
			$year = $m[1];
		}
		wp_send_json_success( [
			'title'     => $book['title'] ?? '',
			'authors'   => $authors,
			'year'      => $year,
			'publisher' => $book['publishers'][0] ?? '',
			'city'      => $book['publish_places'][0] ?? '',
			'type'      => 'book',
			'url'       => '',
		] );
	}

	public function ajax_pubmed(): void {
		$this->guard();
		$pmid = preg_replace( '/[^0-9]/', '', sanitize_text_field( wp_unslash( $_POST['pmid'] ?? '' ) ) );
		if ( empty( $pmid ) ) {
			wp_send_json_error( [ 'message' => 'Please enter a PubMed ID.' ] );
		}
		$record = $this->pubmed_record( $pmid );
		if ( ! is_array( $record ) ) {
			wp_send_json_error( [ 'message' => $record ] );
		}
		wp_send_json_success( $record );
	}

	/**
	 * The PubMed record for a PMID.
	 *
	 * @return array|string The fields, or the reason there are none.
	 */
	private function pubmed_record( string $pmid ) {
		$r = wp_remote_get(
			'https://eutils.ncbi.nlm.nih.gov/entrez/eutils/esummary.fcgi?db=pubmed&id=' . $pmid . '&retmode=json',
			[ 'timeout' => 10, 'user-agent' => 'CiteKit/1.0' ]
		);
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
			return 'Could not reach PubMed.';
		}
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		$art  = $data['result'][ $pmid ] ?? null;
		if ( ! $art || ! empty( $art['error'] ) ) {
			return 'PubMed ID not found.';
		}
		$authors = [];
		foreach ( ( $art['authors'] ?? [] ) as $a ) {
			if ( empty( $a['name'] ) ) continue;
			// PubMed writes people as "Klein M". A group author is kept as written.
			$person = 'CollectiveName' === ( $a['authtype'] ?? '' ) ? null : CiteKit_Page_Reader::person( $a['name'] );
			$authors[] = $person ? CiteKit_Page_Reader::creator_string( $person ) : (string) $a['name'];
		}
		$year = '';
		if ( ! empty( $art['pubdate'] ) && preg_match( '/(\d{4})/', $art['pubdate'], $m ) ) {
			$year = $m[1];
		}
		$doi = '';
		foreach ( ( $art['articleids'] ?? [] ) as $aid ) {
			if ( ( $aid['idtype'] ?? '' ) === 'doi' ) { $doi = $aid['value'] ?? ''; break; }
		}
		return [
			'title'     => $art['title'] ?? '',
			'authors'   => $authors,
			'year'      => $year,
			'journal'   => $art['fulljournalname'] ?? $art['source'] ?? '',
			'volume'    => $art['volume'] ?? '',
			'issue'     => $art['issue'] ?? '',
			'pages'     => $art['pages'] ?? '',
			'doi'       => $doi,
			'pmid'      => $pmid,
			'url'       => 'https://pubmed.ncbi.nlm.nih.gov/' . $pmid . '/',
			'type'      => 'journal',
		];
	}

	public function ajax_search(): void {
		$this->guard();
		$q = sanitize_text_field( wp_unslash( $_POST['query'] ?? '' ) );
		if ( strlen( $q ) < 3 ) {
			wp_send_json_error( [ 'message' => 'Search query too short.' ] );
		}
		$r = wp_remote_get(
			'https://api.crossref.org/works?query=' . rawurlencode( $q ) . '&rows=5&sort=relevance',
			[ 'timeout' => 15, 'user-agent' => 'CiteKit/1.0 (mailto:hello@citekit.com)' ]
		);
		if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
			wp_send_json_error( [ 'message' => 'Search failed.' ] );
		}
		$items = json_decode( wp_remote_retrieve_body( $r ), true )['message']['items'] ?? [];
		$out   = [];
		foreach ( $items as $w ) {
			$authors = [];
			foreach ( ( $w['author'] ?? [] ) as $a ) {
				$n = trim( ( $a['family'] ?? '' ) . ', ' . ( $a['given'] ?? '' ), ', ' );
				if ( $n ) $authors[] = $n;
			}
			$dp  = $w['published-print']['date-parts'][0]
				?? $w['published-online']['date-parts'][0]
				?? $w['created']['date-parts'][0]
				?? [];
			$doi = $w['DOI'] ?? '';
			$out[] = [
				'title'   => $w['title'][0] ?? '',
				'authors' => $authors,
				'year'    => ! empty( $dp[0] ) ? (string) $dp[0] : '',
				'journal' => $w['container-title'][0] ?? '',
				'volume'  => $w['volume'] ?? '',
				'issue'   => $w['issue'] ?? '',
				'pages'   => $w['page'] ?? '',
				'doi'     => $doi,
				'url'     => $doi ? 'https://doi.org/' . $doi : '',
				'type'    => 'journal',
			];
		}
		wp_send_json_success( $out );
	}
}
