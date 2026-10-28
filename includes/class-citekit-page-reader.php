<?php
/**
 * Page reader: turns a fetched web page into a reference.
 *
 * Two stages. collect() reduces the HTML to a plain bag of what the page
 * declares about itself (meta tags, JSON-LD, COinS, title, canonical link).
 * decide() turns that bag into one reference: which source wins for each
 * field, how names and dates are read, and what type of source it is.
 *
 * Field precedence: Highwire (citation_*) > PRISM > EPrints > JSON-LD >
 * Dublin Core > COinS > Open Graph > plain HTML.
 *
 * Identifiers come only from structured metadata or the page address, never
 * from links or reference lists in the body, which cite other works.
 *
 * No WordPress functions are used here, so the class runs under a plain PHP
 * test harness.
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'CITEKIT_READER_TEST' ) ) { exit; }

final class CiteKit_Page_Reader {

	const MAX_TEXT = 250000;

	/** JSON-LD types that can describe the page's own work, most specific first. */
	const LD_PRIORITY = [
		'ScholarlyArticle', 'MedicalScholarlyArticle', 'Thesis',
		'NewsArticle', 'ReportageNewsArticle', 'AnalysisNewsArticle', 'OpinionNewsArticle',
		'BackgroundNewsArticle', 'ReviewNewsArticle', 'AskPublicNewsArticle',
		'Report', 'Book', 'Chapter',
		'Article', 'BlogPosting', 'LiveBlogPosting', 'TechArticle', 'SocialMediaPosting',
		'Dataset', 'Review', 'VideoObject', 'PodcastEpisode', 'CreativeWork',
		'MedicalWebPage', 'FAQPage', 'QAPage', 'ProfilePage', 'AboutPage', 'ItemPage',
		'CollectionPage', 'WebPage',
	];

	/** Lower-case words that belong to the family name when they precede it. */
	const PARTICLES = [
		'van', 'von', 'de', 'der', 'den', 'del', 'della', 'di', 'da', 'dos', 'das', 'do', 'du',
		'la', 'le', 'ter', 'ten', 'bin', 'ibn', 'bint', 'abu', 'al', 'el', 'st', 'st.', 'zu', 'af', 'av',
		'ben', 'ap', 'mac', "n\u{00ED}", 'nic', "\u{00F3}", "u\u{00ED}",
	];

	const SUFFIXES = [ 'jr', 'jr.', 'sr', 'sr.', 'ii', 'iii', 'iv', 'v' ];

	/** Values sites put in an author tag that are not an author. */
	const JUNK_AUTHORS = [
		'admin', 'administrator', 'webmaster', 'root', 'author', 'unknown', 'null', 'undefined',
		'none', 'n/a', 'na', 'user', 'default', 'test', 'wordpress', 'editor',
	];

	/** Words that mark a string as an organisation when deciding whether to split a byline. */
	const ORG_WORDS = [
		'inc', 'inc.', 'llc', 'ltd', 'ltd.', 'plc', 'gmbh', 'corp', 'corp.', 'company', 'co.',
		'university', 'institute', 'college', 'school', 'department', 'ministry', 'office',
		'agency', 'bureau', 'committee', 'council', 'commission', 'association', 'society',
		'foundation', 'center', 'centre', 'group', 'team', 'staff', 'desk', 'editors',
		'editorial', 'news', 'press', 'media', 'network', 'magazine', 'journal', 'times',
		'organization', 'organisation', 'authority', 'service', 'services', 'board', 'trust',
		'library', 'museum', 'hospital', 'clinic', 'lab', 'laboratory', 'project', 'consortium',
		'government', 'statistics', 'national', 'federal', 'secretariat', 'parliament', 'court',
		'police', 'bank', 'fund', 'union', 'alliance', 'coalition', 'federation', 'academy',
		'institutes', 'contributors', 'collective', 'studio', 'studios', 'productions',
	];

	/* ================================================================
	 * Entry point
	 * ================================================================ */

	/**
	 * Read a page.
	 *
	 * @param string $html Raw response body.
	 * @param string $url  Address the body came from, after redirects.
	 * @param array  $ctx  charset: from the Content-Type header. today: YYYY-MM-DD.
	 * @return array { reference, page, extractors, warnings }
	 */
	public static function read( string $html, string $url, array $ctx = [] ): array {
		$html         = self::to_utf8( $html, (string) ( $ctx['charset'] ?? '' ) );
		$bag          = self::collect( $html, $url );
		$bag['today'] = (string) ( $ctx['today'] ?? gmdate( 'Y-m-d' ) );
		return self::decide( $bag );
	}

	/* ================================================================
	 * Character set
	 * ================================================================ */

	public static function to_utf8( string $html, string $header_charset = '' ): string {
		$cs = '';
		if ( strncmp( $html, "\xEF\xBB\xBF", 3 ) === 0 ) {
			$html = substr( $html, 3 );
			$cs   = 'UTF-8';
		} elseif ( strncmp( $html, "\xFF\xFE", 2 ) === 0 ) {
			$cs = 'UTF-16LE';
		} elseif ( strncmp( $html, "\xFE\xFF", 2 ) === 0 ) {
			$cs = 'UTF-16BE';
		}
		if ( $cs === '' ) $cs = trim( $header_charset, " \t\"'" );
		if ( $cs === '' && preg_match( '/<meta[^>]+charset\s*=\s*["\']?\s*([a-zA-Z0-9_:.-]+)/i', substr( $html, 0, 16384 ), $m ) ) {
			$cs = $m[1];
		}
		$cs = strtoupper( trim( $cs ) );

		$alias = [
			'UTF8'           => 'UTF-8',
			'ISO-8859-1'     => 'WINDOWS-1252',
			'ISO8859-1'      => 'WINDOWS-1252',
			'LATIN1'         => 'WINDOWS-1252',
			'ASCII'          => 'WINDOWS-1252',
			'US-ASCII'       => 'WINDOWS-1252',
			'CP1252'         => 'WINDOWS-1252',
			'X-SJIS'         => 'SHIFT_JIS',
			'SJIS'           => 'SHIFT_JIS',
			'MS_KANJI'       => 'SHIFT_JIS',
			'GB2312'         => 'GBK',
			'X-GBK'          => 'GBK',
			'KS_C_5601-1987' => 'EUC-KR',
		];
		if ( isset( $alias[ $cs ] ) ) $cs = $alias[ $cs ];

		if ( $cs === '' || $cs === 'UTF-8' ) {
			if ( self::is_utf8( $html ) ) return $html;
			$cs = 'WINDOWS-1252';
		}
		$out = self::convert( $html, $cs );
		return $out !== '' ? $out : self::scrub( $html );
	}

	private static function is_utf8( string $s ): bool {
		if ( function_exists( 'mb_check_encoding' ) ) return mb_check_encoding( $s, 'UTF-8' );
		return (bool) preg_match( '//u', $s );
	}

	private static function convert( string $s, string $from ): string {
		if ( function_exists( 'iconv' ) ) {
			$out = @iconv( $from, 'UTF-8//IGNORE', $s );
			if ( is_string( $out ) && $out !== '' ) return $out;
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			try {
				$out = @mb_convert_encoding( $s, 'UTF-8', $from );
				if ( is_string( $out ) && $out !== '' ) return $out;
			} catch ( \Throwable $e ) {
				return '';
			}
		}
		return '';
	}

	/** Drop byte sequences that are not valid UTF-8. */
	private static function scrub( string $s ): string {
		if ( self::is_utf8( $s ) ) return $s;
		if ( function_exists( 'iconv' ) ) {
			$out = @iconv( 'UTF-8', 'UTF-8//IGNORE', $s );
			if ( is_string( $out ) ) return $out;
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return (string) @mb_convert_encoding( $s, 'UTF-8', 'UTF-8' );
		}
		return (string) preg_replace( '/[^\x09\x0A\x0D\x20-\x7E]/', '', $s );
	}

	/* ================================================================
	 * Collect
	 * ================================================================ */

	public static function collect( string $html, string $url ): array {
		$bag = [
			'url'          => $url,
			'meta'         => [],
			'jsonld'       => self::collect_jsonld( $html ),
			'title'        => '',
			'canonical'    => '',
			'lang'         => '',
			'coins'        => [],
			'time'         => [],
			'h1'           => [],
			'rel_author'   => [],
			'micro_author' => [],
			'micro_date'   => '',
			'text'         => '',
		];

		// Scripts and styles carry nothing the reader wants and can confuse the parser.
		$lean = self::strip_blocks( $html, [ 'script', 'style', 'svg', 'template' ] );

		if ( class_exists( 'DOMDocument' ) ) {
			self::collect_dom( $lean, $bag );
		} else {
			self::collect_regex( $lean, $bag );
		}
		return $bag;
	}

	/**
	 * Remove whole elements by tag name. A plain scan, so a page with a very
	 * large inline script is handled the same as any other.
	 */
	private static function strip_blocks( string $html, array $tags ): string {
		foreach ( $tags as $tag ) {
			$open  = '<' . $tag;
			$close = '</' . $tag;
			$out   = '';
			$pos   = 0;
			$len   = strlen( $html );
			while ( $pos < $len ) {
				$start = stripos( $html, $open, $pos );
				if ( $start === false ) break;
				$after = $html[ $start + strlen( $open ) ] ?? '';
				if ( $after !== '>' && $after !== '/' && ! ctype_space( $after ) ) {
					// <scripture>, <styles>: a different element.
					$out .= substr( $html, $pos, $start + strlen( $open ) - $pos );
					$pos  = $start + strlen( $open );
					continue;
				}
				$out .= substr( $html, $pos, $start - $pos ) . ' ';
				$end  = stripos( $html, $close, $start );
				if ( $end === false ) {
					$pos = $len;
					break;
				}
				$gt  = strpos( $html, '>', $end );
				$pos = $gt === false ? $len : $gt + 1;
			}
			$html = $out . substr( $html, $pos );
		}
		return $html;
	}

	private static function add_meta( array &$bag, string $key, string $value ): void {
		$key   = strtolower( self::clean( $key ) );
		$value = self::clean( $value );
		if ( $key === '' || $value === '' ) return;
		// dc:title and dcterms:title are the same vocabulary as dc.title.
		if ( preg_match( '/^(dc|dcterms)[:.](.+)$/', $key, $m ) ) $key = $m[1] . '.' . $m[2];
		$bag['meta'][ $key ][] = $value;
	}

	private static function collect_dom( string $html, array &$bag ): void {
		// The body is UTF-8 by now; stop the parser switching on a stale declaration.
		$head = substr( $html, 0, 16384 );
		$head = (string) preg_replace( '/(<meta[^>]+charset\s*=\s*["\']?\s*)[a-zA-Z0-9_:.-]+/i', '$1utf-8', $head );
		$html = $head . substr( $html, 16384 );

		$prev = libxml_use_internal_errors( true );
		$doc  = new DOMDocument();
		$ok   = $doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( ! $ok ) {
			self::collect_regex( $html, $bag );
			return;
		}
		$xp = new DOMXPath( $doc );

		foreach ( $doc->getElementsByTagName( 'meta' ) as $m ) {
			if ( ! $m->hasAttribute( 'content' ) ) continue;
			$key = $m->getAttribute( 'name' );
			if ( $key === '' ) $key = $m->getAttribute( 'property' );
			if ( $key === '' ) $key = $m->getAttribute( 'itemprop' );
			self::add_meta( $bag, $key, $m->getAttribute( 'content' ) );
		}

		$t = $xp->query( '//head/title' )->item( 0 );
		if ( ! $t ) $t = $doc->getElementsByTagName( 'title' )->item( 0 );
		if ( $t ) $bag['title'] = self::clean( $t->textContent );

		foreach ( $doc->getElementsByTagName( 'link' ) as $l ) {
			if ( preg_match( '/(^|\s)canonical(\s|$)/i', $l->getAttribute( 'rel' ) ) && $l->getAttribute( 'href' ) !== '' ) {
				$bag['canonical'] = self::absolute( $l->getAttribute( 'href' ), $bag['url'] );
				break;
			}
		}

		$root = $doc->documentElement;
		if ( $root ) $bag['lang'] = self::clean( $root->getAttribute( 'lang' ) );

		// One COinS span describes the page. Several are a reference list: other people's works.
		$spans = $xp->query( '//span[contains(concat(" ",normalize-space(@class)," ")," Z3988 ")][@title]' );
		if ( $spans && $spans->length === 1 ) {
			foreach ( explode( '&', $spans->item( 0 )->getAttribute( 'title' ) ) as $pair ) {
				$kv = explode( '=', $pair, 2 );
				$k  = $kv[0];
				$v  = self::clean( rawurldecode( str_replace( '+', ' ', $kv[1] ?? '' ) ) );
				if ( $k !== '' && $v !== '' ) $bag['coins'][ $k ][] = $v;
			}
		}

		$published = '//time[@itemprop="datePublished"][@datetime] | //time[@pubdate][@datetime]'
			. ' | //*[contains(concat(" ",normalize-space(@class)," ")," published ")]//time[@datetime]'
			. ' | //time[contains(@class,"publish")][@datetime] | //time[contains(@class,"entry-date")][@datetime]';
		foreach ( $xp->query( $published ) as $n ) {
			$bag['time'][] = self::clean( $n->getAttribute( 'datetime' ) );
			if ( count( $bag['time'] ) >= 3 ) break;
		}
		if ( ! $bag['time'] ) {
			foreach ( $xp->query( '//article//time[@datetime]' ) as $n ) {
				if ( self::time_is_update( $n ) ) continue;
				$bag['time'][] = self::clean( $n->getAttribute( 'datetime' ) );
				break;
			}
		}

		foreach ( $doc->getElementsByTagName( 'h1' ) as $h ) {
			$txt = self::clean( $h->textContent );
			if ( $txt !== '' ) $bag['h1'][] = $txt;
			if ( count( $bag['h1'] ) >= 3 ) break;
		}

		foreach ( $xp->query( '//a[contains(concat(" ",normalize-space(@rel)," ")," author ")]' ) as $a ) {
			$txt = self::clean( $a->textContent );
			if ( $txt !== '' ) $bag['rel_author'][] = $txt;
			if ( count( $bag['rel_author'] ) >= 10 ) break;
		}

		$not_comment = 'not(ancestor::*[contains(@itemtype,"Comment") or contains(@itemtype,"Answer") or contains(@itemtype,"Review")'
			. ' or @itemprop="comment" or @itemprop="review" or @itemprop="acceptedAnswer" or @itemprop="suggestedAnswer"])';
		foreach ( $xp->query( '//*[@itemprop="author" and not(self::meta) and ' . $not_comment . ']' ) as $a ) {
			$name = '';
			$nn   = $xp->query( './/*[@itemprop="name"]', $a )->item( 0 );
			if ( $nn ) {
				$name = $nn->getAttribute( 'content' ) !== '' ? $nn->getAttribute( 'content' ) : $nn->textContent;
			} elseif ( $a->getAttribute( 'content' ) !== '' ) {
				$name = $a->getAttribute( 'content' );
			} else {
				$name = $a->textContent;
			}
			$name = self::clean( $name );
			// itemtype Person is the page saying this author is a person.
			$kind = stripos( $a->getAttribute( 'itemtype' ), 'Person' ) !== false ? 'person' : ( stripos( $a->getAttribute( 'itemtype' ), 'Organization' ) !== false ? 'organization' : '' );
			if ( $name !== '' && self::length( $name ) <= 80 ) $bag['micro_author'][] = [ 'name' => $name, 'kind' => $kind ];
			if ( count( $bag['micro_author'] ) >= 10 ) break;
		}

		$d = $xp->query( '//*[@itemprop="datePublished" and not(self::meta) and ' . $not_comment . ']' )->item( 0 );
		if ( ! $d ) $d = $xp->query( '//*[@itemprop="dateCreated" and not(self::meta) and ' . $not_comment . ']' )->item( 0 );
		if ( $d ) {
			$v = $d->getAttribute( 'content' );
			if ( $v === '' ) $v = $d->getAttribute( 'datetime' );
			if ( $v === '' && preg_match( '/^\d{4}-\d{2}/', $d->getAttribute( 'title' ) ) ) $v = $d->getAttribute( 'title' );
			if ( $v === '' ) $v = $d->textContent;
			$bag['micro_date'] = self::clean( $v );
		}

		$body = $doc->getElementsByTagName( 'body' )->item( 0 );
		if ( $body ) $bag['text'] = substr( (string) $body->textContent, 0, self::MAX_TEXT );
	}

	/** Whether a <time> element marks a revision rather than first publication. */
	private static function time_is_update( $node ): bool {
		if ( strtolower( $node->getAttribute( 'itemprop' ) ) === 'datemodified' ) return true;
		$el = $node;
		for ( $i = 0; $i < 4 && $el && $el->nodeType === XML_ELEMENT_NODE; $i++ ) {
			if ( preg_match( '/updat|modif|revis|edited/i', $el->getAttribute( 'class' ) . ' ' . $el->getAttribute( 'id' ) ) ) return true;
			$el = $el->parentNode;
		}
		$parent = $node->parentNode;
		for ( $i = 0; $i < 2 && $parent && $parent->nodeType === XML_ELEMENT_NODE; $i++ ) {
			$text = self::clean( $parent->textContent );
			if ( self::length( $text ) <= 120 && preg_match( '/\b(updated|modified|edited|revised)\b/i', $text ) ) return true;
			$parent = $parent->parentNode;
		}
		return false;
	}

	/** Used only when the DOM extension is missing or the parser refuses the page. */
	private static function collect_regex( string $html, array &$bag ): void {
		if ( preg_match_all( '#<meta\b[^>]*>#i', $html, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				$attr = self::tag_attributes( $tag );
				if ( ! isset( $attr['content'] ) ) continue;
				$key = $attr['name'] ?? $attr['property'] ?? $attr['itemprop'] ?? '';
				self::add_meta( $bag, $key, $attr['content'] );
			}
		}
		if ( preg_match( '#<title\b[^>]*>(.*?)</title>#is', $html, $m ) ) {
			$bag['title'] = self::clean( self::decode( strip_tags( $m[1] ) ) );
		}
		if ( preg_match_all( '#<link\b[^>]*>#i', $html, $links ) ) {
			foreach ( $links[0] as $tag ) {
				$attr = self::tag_attributes( $tag );
				if ( isset( $attr['rel'], $attr['href'] ) && preg_match( '/(^|\s)canonical(\s|$)/i', $attr['rel'] ) ) {
					$bag['canonical'] = self::absolute( $attr['href'], $bag['url'] );
					break;
				}
			}
		}
		if ( preg_match( '#<html\b[^>]*>#i', $html, $m ) ) {
			$attr        = self::tag_attributes( $m[0] );
			$bag['lang'] = self::clean( $attr['lang'] ?? '' );
		}
		if ( preg_match( '#<h1\b[^>]*>(.*?)</h1>#is', $html, $m ) ) {
			$bag['h1'][] = self::clean( self::decode( strip_tags( $m[1] ) ) );
		}
	}

	/** Attributes of one tag, quoted with either quote character or not at all. */
	private static function tag_attributes( string $tag ): array {
		$out = [];
		if ( preg_match_all( '/([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/', $tag, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $a ) {
				$val = $a[2] !== '' ? $a[2] : ( ( $a[3] ?? '' ) !== '' ? $a[3] : ( $a[4] ?? '' ) );
				$key = strtolower( $a[1] );
				if ( ! isset( $out[ $key ] ) ) $out[ $key ] = self::decode( $val );
			}
		}
		return $out;
	}

	/** Every JSON-LD document on the page, decoded. Malformed blocks are repaired where that is safe. */
	private static function collect_jsonld( string $html ): array {
		$docs = [];
		if ( ! preg_match_all( '#<script\b[^>]*\btype\s*=\s*["\']?\s*application/ld\+json[^>]*>(.*?)</script\s*>#is', $html, $m ) ) {
			return $docs;
		}
		foreach ( $m[1] as $raw ) {
			$json = self::decode_json( $raw );
			if ( is_array( $json ) ) $docs[] = $json;
			if ( count( $docs ) >= 40 ) break;
		}
		return $docs;
	}

	private static function decode_json( string $raw ) {
		$s = trim( $raw );
		$s = (string) preg_replace( '#^\s*(?://\s*)?<!\[CDATA\[|(?://\s*)?\]\]>\s*$#', '', $s );
		$s = (string) preg_replace( '#^\s*<!--|-->\s*$#', '', $s );
		$s = trim( $s );
		if ( $s === '' ) return null;

		$json = json_decode( $s, true );
		if ( is_array( $json ) ) return $json;

		// Raw line breaks and tabs inside strings, and trailing commas, are the usual faults.
		$fixed = (string) preg_replace( '/[\x00-\x1F]+/', ' ', $s );
		$fixed = (string) preg_replace( '/,\s*([}\]])/', '$1', $fixed );
		$json  = json_decode( $fixed, true );
		if ( is_array( $json ) ) return $json;

		if ( strpos( $fixed, '&quot;' ) !== false ) {
			$json = json_decode( html_entity_decode( $fixed, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), true );
			if ( is_array( $json ) ) return $json;
		}
		return null;
	}

	/* ================================================================
	 * Small helpers
	 * ================================================================ */

	public static function clean( $v ): string {
		if ( is_array( $v ) ) $v = reset( $v );
		if ( $v === null || is_array( $v ) || is_object( $v ) ) return '';
		$s = self::scrub( (string) $v );
		$s = str_replace( [ "\xC2\xA0", "\xE2\x80\x8B", "\xE2\x80\x8C", "\xE2\x80\x8D", "\xEF\xBB\xBF", "\xC2\xAD" ], [ ' ', '', '', '', '', '' ], $s );
		return trim( (string) preg_replace( '/\s+/u', ' ', $s ) );
	}

	/** Text that arrived through JSON or a second layer of escaping: decode entities, drop tags. */
	private static function text( $v ): string {
		$s = self::clean( $v );
		if ( $s === '' ) return '';
		if ( strpos( $s, '&' ) !== false && preg_match( '/&(#\d+|#x[0-9a-f]+|[a-z][a-z0-9]{1,10});/i', $s ) ) $s = self::decode( $s );
		if ( strpos( $s, '<' ) !== false ) $s = strip_tags( $s );
		return self::clean( $s );
	}

	private static function decode( string $s ): string {
		return html_entity_decode( $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	private static function first( ...$vals ): string {
		foreach ( $vals as $v ) {
			$c = self::clean( $v );
			if ( $c !== '' ) return $c;
		}
		return '';
	}

	private static function length( string $s ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
	}

	private static function cut( string $s, int $max ): string {
		if ( self::length( $s ) <= $max ) return $s;
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $max, 'UTF-8' ) : substr( $s, 0, $max );
	}

	private static function lower( string $s ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	}

	private static function is_url( string $s ): bool {
		return (bool) preg_match( '#^(https?:)?//#i', $s ) || (bool) preg_match( '#^www\.#i', $s );
	}

	private static function is_list( array $a ): bool {
		return $a === [] || array_keys( $a ) === range( 0, count( $a ) - 1 );
	}

	/** Resolve a possibly relative address against the page address. */
	public static function absolute( string $href, string $base ): string {
		$href = trim( $href );
		if ( $href === '' ) return '';
		if ( preg_match( '#^https?://#i', $href ) ) return $href;
		$b = parse_url( $base );
		if ( empty( $b['scheme'] ) || empty( $b['host'] ) ) return '';
		$origin = $b['scheme'] . '://' . $b['host'] . ( isset( $b['port'] ) ? ':' . $b['port'] : '' );
		if ( strncmp( $href, '//', 2 ) === 0 ) return $b['scheme'] . ':' . $href;
		if ( $href[0] === '/' ) return $origin . $href;
		if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $href ) ) return '';
		$dir = isset( $b['path'] ) ? (string) preg_replace( '#/[^/]*$#', '/', $b['path'] ) : '/';
		if ( $dir === '' ) $dir = '/';
		return $origin . $dir . $href;
	}

	private static function host( string $url ): string {
		$h = (string) parse_url( $url, PHP_URL_HOST );
		return (string) preg_replace( '/^www\./', '', strtolower( $h ) );
	}

	/* ================================================================
	 * Identifiers
	 * ================================================================ */

	public static function norm_doi( $raw ): string {
		$s = self::clean( $raw );
		if ( $s === '' ) return '';
		$s = rawurldecode( $s );
		if ( ! preg_match( '/10\.\d{4,9}\/[^\s"\'<>]+/', $s, $m ) ) return '';
		$doi = (string) preg_replace( '/[.,;:)\]}>]+$/', '', $m[0] );
		$doi = (string) preg_replace( '/\/(full|abstract|pdf|epdf|html)$/i', '', $doi );
		return strtolower( $doi );
	}

	private static function isbn10_ok( string $s ): bool {
		$sum = 0;
		for ( $i = 0; $i < 10; $i++ ) $sum += ( $s[ $i ] === 'X' ? 10 : (int) $s[ $i ] ) * ( 10 - $i );
		return $sum % 11 === 0;
	}

	private static function isbn13_ok( string $s ): bool {
		$sum = 0;
		for ( $i = 0; $i < 13; $i++ ) $sum += (int) $s[ $i ] * ( $i % 2 ? 3 : 1 );
		return $sum % 10 === 0;
	}

	public static function norm_isbn( $raw ): string {
		$s = strtoupper( self::clean( $raw ) );
		$s = (string) preg_replace( '/^(URN:)?ISBN(-1[03])?:?\s*/', '', $s );
		$s = (string) preg_replace( '/[\s-]/', '', $s );
		if ( preg_match( '/^\d{13}$/', $s ) && self::isbn13_ok( $s ) ) return $s;
		if ( preg_match( '/^\d{9}[\dX]$/', $s ) && self::isbn10_ok( $s ) ) return $s;
		return '';
	}

	private static function isbn_to_13( string $s ): string {
		if ( strlen( $s ) === 13 ) return $s;
		$core = '978' . substr( $s, 0, 9 );
		$sum  = 0;
		for ( $i = 0; $i < 12; $i++ ) $sum += (int) $core[ $i ] * ( $i % 2 ? 3 : 1 );
		return $core . ( ( 10 - ( $sum % 10 ) ) % 10 );
	}

	private static function norm_pmid( $raw ): string {
		$s = self::clean( $raw );
		return preg_match( '/^\d{1,9}$/', $s ) ? $s : '';
	}

	private static function norm_pmcid( $raw ): string {
		return preg_match( '/PMC\d{4,9}/i', self::clean( $raw ), $m ) ? strtoupper( $m[0] ) : '';
	}

	private static function norm_issn( $raw ): string {
		return preg_match( '/\b(\d{4})-?(\d{3}[\dX])\b/', strtoupper( self::clean( $raw ) ), $m ) ? $m[1] . '-' . $m[2] : '';
	}

	private static function norm_arxiv( $raw ): string {
		return preg_match( '/(?:arxiv:)?(\d{4}\.\d{4,5}(?:v\d+)?|[a-z-]+(?:\.[A-Z]{2})?\/\d{7}(?:v\d+)?)/i', self::clean( $raw ), $m ) ? $m[1] : '';
	}

	/* ================================================================
	 * Dates
	 * ================================================================ */

	/**
	 * A date as YYYY, YYYY-MM or YYYY-MM-DD, exactly as the page wrote it.
	 * A time zone on the value is never applied: an article published late on
	 * the 11th stays on the 11th.
	 */
	public static function norm_date( $raw ): string {
		$s = self::clean( $raw );
		if ( $s === '' ) return '';
		$months = [ 'jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec' ];
		$pad    = static function ( $n ) { return str_pad( (string) (int) $n, 2, '0', STR_PAD_LEFT ); };
		$valid  = static function ( $y ) { return (int) $y >= 1000 && (int) $y <= (int) gmdate( 'Y' ) + 2; };

		// "2014 Dec 26" (PubMed)
		if ( preg_match( '/^(\d{4})\s+([A-Za-z]{3,})\.?(?:\s+(\d{1,2}))?\b/', $s, $m ) ) {
			$i = array_search( strtolower( substr( $m[2], 0, 3 ) ), $months, true );
			if ( $i !== false && $valid( $m[1] ) ) {
				return $m[1] . '-' . $pad( $i + 1 ) . ( isset( $m[3] ) && $m[3] !== '' ? '-' . $pad( $m[3] ) : '' );
			}
		}
		// 20140311
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $s, $m ) && $valid( $m[1] ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		// 2014-03-11, 2014/3/11, 2014.03, 2014, with or without a time after it
		if ( preg_match( '/^(\d{4})(?:[-\/.](\d{1,2})(?:[-\/.](\d{1,2}))?)?(?!\d)/', $s, $m ) ) {
			if ( ! $valid( $m[1] ) ) return '';
			$mo = isset( $m[2] ) && $m[2] !== '' ? (int) $m[2] : 0;
			$d  = isset( $m[3] ) && $m[3] !== '' ? (int) $m[3] : 0;
			if ( $mo && ( $mo < 1 || $mo > 12 ) ) return $m[1];
			if ( $d && ! checkdate( $mo, $d, (int) $m[1] ) ) $d = 0;
			return $m[1] . ( $mo ? '-' . $pad( $mo ) . ( $d ? '-' . $pad( $d ) : '' ) : '' );
		}
		// 08/2020
		if ( preg_match( '/^(\d{1,2})[\/.\-](\d{4})$/', $s, $m ) && (int) $m[1] >= 1 && (int) $m[1] <= 12 && $valid( $m[2] ) ) {
			return $m[2] . '-' . $pad( $m[1] );
		}
		// 11/03/2014 could be either order: keep the year only.
		if ( preg_match( '/^(\d{1,2})[\/.](\d{1,2})[\/.](\d{4})$/', $s, $m ) ) {
			return $valid( $m[3] ) ? $m[3] : '';
		}
		// "March 11, 2014", "11 March 2014", "Mon, 11 Mar 2014 09:00:00 GMT"
		if ( preg_match( '/\d{4}/', $s ) && preg_match( '/[A-Za-z]{3}/', $s ) ) {
			$p = date_parse( str_replace( ',', ' ', $s ) );
			if ( $p && empty( $p['error_count'] ) && ! empty( $p['year'] ) && $valid( $p['year'] ) ) {
				$has_month = ! empty( $p['month'] );
				$rest      = (string) preg_replace( '/\d{4}/', '', $s, 1 );
				$rest      = (string) preg_replace( '/\d{1,2}:\d{2}(:\d{2})?/', '', $rest );
				$has_day   = $has_month && ! empty( $p['day'] ) && preg_match( '/\b\d{1,2}(st|nd|rd|th)?\b/i', $rest );
				return $p['year'] . ( $has_month ? '-' . $pad( $p['month'] ) . ( $has_day ? '-' . $pad( $p['day'] ) : '' ) : '' );
			}
		}
		if ( preg_match( '/\b(1[5-9]\d{2}|20\d{2})\b/', $s, $m ) ) return $m[1];
		return '';
	}

	/* ================================================================
	 * Names
	 * ================================================================ */

	/** Strip what sites wrap around a name. Returns '' for values that are not a name. */
	public static function clean_name( $raw ): string {
		$n = self::text( $raw );
		if ( $n === '' ) return '';
		$n = (string) preg_replace( '/^(written\s+by|posted\s+by|by)\s*[:\-]?\s+/iu', '', $n );
		// "Dr. Jane Doe", "Professor Jane Doe". Not "MS Dhoni" or "Hon Lik", which are names.
		$n = (string) preg_replace( '/^(?:(?:Dr|Prof|Mr|Mrs|Ms)\.\s*|(?:Dr|Prof|Professor)\s+)(?=\p{Lu})/u', '', $n );
		$n = (string) preg_replace( '/^[\s,;|"\'\x{201C}\x{201D}\x{2018}\x{2019}]+|[\s,;|"\'\x{201C}\x{201D}\x{2018}\x{2019}]+$/u', '', $n );
		if ( $n === '' || self::is_url( $n ) ) return '';
		if ( strpos( $n, '@' ) !== false && strpos( $n, ' ' ) === false ) return '';
		if ( preg_match( '#^[a-z0-9-]+(\.[a-z0-9-]+)*\.(com|org|net|edu|gov|io|co|uk|de|fr|ca|au)$#i', $n ) ) return '';
		if ( in_array( self::lower( $n ), self::JUNK_AUTHORS, true ) ) return '';
		if ( self::length( $n ) > 150 || self::length( $n ) < 2 ) return '';
		return $n;
	}

	private static function is_suffix( string $tok ): bool {
		return in_array( strtolower( $tok ), self::SUFFIXES, true );
	}

	/** Remove academic and professional letters after a name. */
	private static function strip_degrees( string $n ): string {
		$after_comma = 'Ph\.?\s?D\.?|M\.?D\.?|M\.?Sc\.?|B\.?Sc\.?|M\.?B\.?A\.?|M\.?P\.?H\.?|R\.?N\.?|D\.?Phil\.?|D\.?O\.?|J\.?D\.?|Esq\.?|C\.?P\.?A\.?|D\.?D\.?S\.?|D\.?V\.?M\.?|M\.?A\.?|B\.?A\.?|M\.?S\.?|Ed\.?D\.?|Psy\.?D\.?|Pharm\.?D\.?|FRCP|FACP|MBBS|LL\.?M\.?|LL\.?B\.?';
		$bare        = 'Ph\.?D\.?|M\.D\.|MSc|MBA|MPH|DPhil|MBBS|Pharm\.?D\.?|Psy\.?D\.?|Ed\.D\.';
		do {
			$before = $n;
			$n      = (string) preg_replace( '/\s*,\s*(' . $after_comma . ')\s*$/u', '', $n );
			$n      = (string) preg_replace( '/\s+(' . $bare . ')\s*$/u', '', $n );
			if ( preg_match( '/^\S+\s+\S+.*\s+(MD|RN|DO|DDS|DVM)$/u', $n ) ) $n = (string) preg_replace( '/\s+(MD|RN|DO|DDS|DVM)$/u', '', $n );
		} while ( $n !== $before && $n !== '' );
		return trim( $n, " ,\t" );
	}

	private static function title_case_if_shouting( string $n ): string {
		if ( ! function_exists( 'mb_strtoupper' ) ) return $n;
		if ( self::length( $n ) > 4 && $n === mb_strtoupper( $n, 'UTF-8' ) && preg_match( '/\p{Lu}{2}/u', $n ) && strpos( $n, ' ' ) !== false ) {
			$n = mb_strtolower( $n, 'UTF-8' );
			return (string) preg_replace_callback( '/(^|[\s\-\'\x{2019}])(\p{Ll})/u', static function ( $m ) {
				return $m[1] . mb_strtoupper( $m[2], 'UTF-8' );
			}, $n );
		}
		return $n;
	}

	/**
	 * A name the source says is a person.
	 * A comma is the certain form (Family, Given). Without one the family name
	 * is inferred from word order and the result is flagged.
	 */
	public static function person( $raw ): ?array {
		$n = self::clean_name( $raw );
		if ( $n === '' ) return null;
		$n = self::strip_degrees( $n );
		if ( $n === '' ) return null;
		$shout = $n;
		$n     = self::title_case_if_shouting( $n );

		if ( strpos( $n, ',' ) !== false ) {
			$parts  = array_values( array_filter( array_map( 'trim', explode( ',', $n ) ), 'strlen' ) );
			$suffix = '';
			if ( count( $parts ) > 1 && self::is_suffix( $parts[ count( $parts ) - 1 ] ) ) $suffix = array_pop( $parts );
			if ( count( $parts ) === 1 ) {
				$p = self::person_from_words( $parts[0] );
				if ( $p && $suffix !== '' ) $p['suffix'] = $suffix;
				return $p;
			}
			$family = array_shift( $parts );
			$given  = implode( ' ', $parts );
			$out    = [ 'type' => 'person', 'family' => $family, 'given' => $given, 'name' => trim( $given . ' ' . $family ) ];
			if ( $suffix !== '' ) $out['suffix'] = $suffix;
			return $out;
		}

		// "KLEIN M" must reach the initials test as written, not as "Klein M".
		$p = self::person_from_words( $n, $shout );
		return $p;
	}

	private static function person_from_words( string $n, string $as_written = '' ): ?array {
		$parts = preg_split( '/\s+/u', trim( $n ) );
		if ( ! $parts || $parts[0] === '' ) return null;
		$suffix = '';
		if ( count( $parts ) > 2 && self::is_suffix( $parts[ count( $parts ) - 1 ] ) ) $suffix = array_pop( $parts );

		if ( count( $parts ) === 1 ) {
			$out = [ 'type' => 'person', 'family' => $parts[0], 'given' => '', 'name' => $parts[0], 'inferred' => true ];
			if ( $suffix !== '' ) $out['suffix'] = $suffix;
			return $out;
		}

		$written = $as_written !== '' ? preg_split( '/\s+/u', trim( $as_written ) ) : $parts;
		$last    = $written[ count( $parts ) - 1 ] ?? $parts[ count( $parts ) - 1 ];
		$first   = $written[0] ?? $parts[0];

		// "Smith JA": family name then initials, as PubMed writes it.
		$shouting = $as_written !== '' && $as_written !== $n;
		if ( preg_match( $shouting ? '/^[A-Z]{1,2}$/' : '/^[A-Z]{1,3}$/', $last ) && ! preg_match( '/^[A-Z]{1,3}$/', $first ) && ! self::is_suffix( $last ) ) {
			$family = implode( ' ', array_slice( $parts, 0, -1 ) );
			$given  = implode( '. ', str_split( $last ) ) . '.';
			$out    = [ 'type' => 'person', 'family' => $family, 'given' => $given, 'name' => $n, 'inferred' => true ];
			if ( $suffix !== '' ) $out['suffix'] = $suffix;
			return $out;
		}

		// Family name is the last word plus any particles in front of it.
		$i = count( $parts ) - 1;
		while ( $i > 1 && in_array( self::lower( $parts[ $i - 1 ] ), self::PARTICLES, true ) && ( count( $parts ) - $i ) < 4 ) {
			$i--;
		}
		$family = implode( ' ', array_slice( $parts, $i ) );
		$given  = implode( ' ', array_slice( $parts, 0, $i ) );
		$out    = [ 'type' => 'person', 'family' => $family, 'given' => $given, 'name' => $n, 'inferred' => true ];
		if ( $suffix !== '' ) $out['suffix'] = $suffix;
		return $out;
	}

	private static function has_org_word( string $s ): bool {
		// "Government of Canada", "Centers for Disease Control and Prevention"
		if ( preg_match( '/\s(of|for|the|and)\s|&/u', $s ) ) return true;
		foreach ( preg_split( '/[\s,]+/u', $s ) as $w ) {
			if ( in_array( self::lower( trim( $w, '.' ) ), self::ORG_WORDS, true ) ) return true;
		}
		return false;
	}

	/** Two to four capitalised words with nothing that marks an organisation. */
	private static function person_like( string $s ): bool {
		$s = trim( $s );
		if ( $s === '' || preg_match( '/\d/', $s ) ) return false;
		$words = preg_split( '/\s+/u', $s );
		if ( count( $words ) < 2 || count( $words ) > 5 ) return false;
		foreach ( $words as $w ) {
			$lw = self::lower( trim( $w, '.,' ) );
			if ( in_array( $lw, self::ORG_WORDS, true ) ) return false;
			if ( in_array( $lw, self::PARTICLES, true ) ) continue;
			if ( ! preg_match( '/^[\p{Lu}]/u', $w ) ) return false;
		}
		return true;
	}

	/**
	 * Split one string that may hold several names.
	 *
	 * $library is true for vocabularies that write "Family, Given" (Dublin Core,
	 * COinS, EPrints): a comma there separates the two halves of one name.
	 * In a byline ("Jane Doe, John Roe") a comma separates people.
	 *
	 * @return string[]
	 */
	public static function split_names( $raw, bool $library = false ): array {
		$s = self::clean_name( $raw );
		if ( $s === '' ) return [];

		if ( strpos( $s, ';' ) !== false ) {
			$out = [];
			foreach ( explode( ';', $s ) as $piece ) {
				foreach ( self::split_names( $piece, true ) as $n ) $out[] = $n;
			}
			return $out;
		}
		if ( strpos( $s, ' | ' ) !== false ) {
			$bits = array_map( 'trim', explode( ' | ', $s ) );
			if ( count( array_filter( $bits, [ __CLASS__, 'person_like' ] ) ) === count( $bits ) ) {
				return array_values( array_filter( array_map( [ __CLASS__, 'clean_name' ], $bits ), 'strlen' ) );
			}
		}

		$parts = array_values( array_filter( array_map( 'trim', explode( ',', $s ) ), 'strlen' ) );
		$n     = count( $parts );

		if ( $n === 1 ) return self::split_and( $s );

		// A trailing "Jr." or degree belongs to the name before it.
		if ( $n === 2 && ( self::is_suffix( $parts[1] ) || self::strip_degrees( $s ) !== $s ) ) return [ $s ];

		if ( $library ) return [ $s ];

		if ( $n === 2 ) {
			$particle_led = in_array( self::lower( (string) strtok( $parts[0], ' ' ) ), self::PARTICLES, true );
			if ( ! $particle_led && self::person_like( $parts[0] ) && self::splits_to_people( $parts[1] ) ) {
				return array_merge( [ $parts[0] ], self::split_and( $parts[1] ) );
			}
			return [ $s ];
		}

		// Three or more: "Jane Doe, John Roe and Ann Lee", or "Smith, J., Doe, A."
		$people = [];
		$all    = true;
		foreach ( $parts as $i => $p ) {
			$p = (string) preg_replace( '/^(and|&)\s+/iu', '', $p );
			$sub = self::split_and( $p );
			foreach ( $sub as $one ) {
				if ( ! self::person_like( $one ) ) $all = false;
				$people[] = $one;
			}
		}
		if ( $all ) return $people;

		if ( $n % 2 === 0 ) {
			$pairs = [];
			$ok    = true;
			for ( $i = 0; $i < $n; $i += 2 ) {
				$family = $parts[ $i ];
				$given  = (string) preg_replace( '/^(and|&)\s+/iu', '', $parts[ $i + 1 ] );
				if ( preg_match( '/\s/', $family ) && ! self::person_like( $family ) ) $ok = false;
				if ( ! preg_match( '/^(\p{Lu}\.?\s?){1,4}$/u', $given ) && ! preg_match( '/^\p{Lu}[\p{L}\'-]+(\s\p{Lu}\.?)*$/u', $given ) ) $ok = false;
				$pairs[] = $family . ', ' . $given;
			}
			if ( $ok ) return $pairs;
		}
		return [ $s ];
	}

	private static function splits_to_people( string $s ): bool {
		foreach ( self::split_and( $s ) as $one ) {
			if ( ! self::person_like( $one ) ) return false;
		}
		return true;
	}

	/** "Jane Doe and John Roe" is two people; "Johnson & Johnson" is one name. */
	private static function split_and( string $s ): array {
		$bits = preg_split( '/\s+(?:and|&)\s+/iu', $s );
		if ( $bits && count( $bits ) > 1 ) {
			foreach ( $bits as $b ) {
				if ( ! self::person_like( $b ) ) return [ $s ];
			}
			return array_map( 'trim', $bits );
		}
		return [ $s ];
	}

	/**
	 * A name the source did not classify. One comma is read as Family, Given;
	 * anything else is kept whole and left unclassified.
	 */
	public static function unclassified( $raw ): ?array {
		$n = self::clean_name( $raw );
		if ( $n === '' ) return null;
		$stripped = self::strip_degrees( $n );
		if ( $stripped !== '' ) $n = $stripped;
		if ( strpos( $n, ',' ) !== false ) {
			$parts  = array_values( array_filter( array_map( 'trim', explode( ',', $n ) ), 'strlen' ) );
			$suffix = '';
			if ( count( $parts ) > 1 && self::is_suffix( $parts[ count( $parts ) - 1 ] ) ) $suffix = array_pop( $parts );
			if ( count( $parts ) === 2 && ! self::has_org_word( $n ) ) {
				$out = [ 'type' => 'person', 'family' => $parts[0], 'given' => $parts[1], 'name' => $parts[1] . ' ' . $parts[0] ];
				if ( $suffix !== '' ) $out['suffix'] = $suffix;
				return $out;
			}
			if ( count( $parts ) === 1 && $suffix !== '' ) $n = $parts[0] . ' ' . $suffix;
		}
		return [ 'type' => null, 'name' => $n ];
	}

	private static function creators_from_strings( array $values, bool $library, bool $declared_person ): array {
		$out = [];
		foreach ( $values as $v ) {
			foreach ( self::split_names( $v, $library ) as $name ) {
				$out[] = $declared_person ? self::person( $name ) : self::unclassified( $name );
			}
		}
		return $out;
	}

	private static function dedupe_creators( array $list ): array {
		$seen = [];
		$out  = [];
		foreach ( $list as $c ) {
			if ( ! is_array( $c ) ) continue;
			$key = self::lower( ! empty( $c['family'] ) ? $c['family'] . '|' . ( $c['given'] ?? '' ) : ( $c['name'] ?? '' ) );
			if ( $key === '' || $key === '|' || isset( $seen[ $key ] ) ) continue;
			$seen[ $key ] = true;
			$out[]        = $c;
		}
		return $out;
	}

	/* ================================================================
	 * JSON-LD
	 * ================================================================ */

	private static function ld_types( $node ): array {
		if ( ! is_array( $node ) || ! isset( $node['@type'] ) ) return [];
		$out = [];
		foreach ( (array) $node['@type'] as $t ) {
			if ( ! is_string( $t ) ) continue;
			$out[] = (string) preg_replace( '#^(https?://schema\.org/|schema:)#i', '', $t );
		}
		return $out;
	}

	/** Walk every document: gather candidate nodes and index every node that has an @id. */
	private static function ld_walk( $node, array &$cands, array &$index, bool $eligible, int $depth ): void {
		if ( ! is_array( $node ) || $depth > 8 ) return;
		if ( self::is_list( $node ) ) {
			foreach ( $node as $child ) self::ld_walk( $child, $cands, $index, $eligible, $depth + 1 );
			return;
		}
		if ( isset( $node['@id'] ) && is_string( $node['@id'] ) && count( $node ) > 1 ) {
			$id           = $node['@id'];
			$index[ $id ] = isset( $index[ $id ] ) ? $index[ $id ] + $node : $node;
		}
		if ( $eligible && isset( $node['@type'] ) ) $cands[] = $node;
		foreach ( $node as $key => $child ) {
			if ( ! is_array( $child ) ) continue;
			$is_page_entity = in_array( $key, [ '@graph', 'mainEntity', 'mainEntityOfPage' ], true );
			self::ld_walk( $child, $cands, $index, $eligible && $is_page_entity, $depth + 1 );
		}
	}

	/** Follow an {"@id": …} reference to the node it names. */
	private static function ld_resolve( $node, array $index ) {
		if ( is_array( $node ) && ! self::is_list( $node ) && isset( $node['@id'] ) && is_string( $node['@id'] ) && isset( $index[ $node['@id'] ] ) ) {
			return $node + $index[ $node['@id'] ];
		}
		return $node;
	}

	private static function ld_scalar( $v ): string {
		if ( is_array( $v ) ) {
			if ( isset( $v['@value'] ) ) return self::text( $v['@value'] );
			if ( self::is_list( $v ) ) return $v ? self::ld_scalar( reset( $v ) ) : '';
			return '';
		}
		return self::text( $v );
	}

	private static function ld_name( $v, array $index ): string {
		if ( $v === null || $v === '' ) return '';
		if ( is_array( $v ) ) {
			if ( self::is_list( $v ) ) return $v ? self::ld_name( reset( $v ), $index ) : '';
			$v = self::ld_resolve( $v, $index );
			$n = self::ld_scalar( $v['name'] ?? '' );
			return $n !== '' ? $n : self::ld_scalar( $v['headline'] ?? '' );
		}
		return self::text( $v );
	}

	private static function ld_is_org( array $types ): bool {
		foreach ( $types as $t ) {
			if ( preg_match( '/Organization|Corporation|NGO|Consortium|Brand|Project|Airline|LocalBusiness|Library|Hospital|School|University/', $t ) ) return true;
		}
		return false;
	}

	private static function ld_creators( $v, array $index ): array {
		if ( $v === null || $v === '' ) return [];
		if ( is_array( $v ) && isset( $v['@list'] ) ) $v = $v['@list'];
		$items = ( is_array( $v ) && self::is_list( $v ) ) ? $v : [ $v ];
		$out   = [];
		foreach ( $items as $a ) {
			if ( is_string( $a ) ) {
				foreach ( self::split_names( $a ) as $name ) $out[] = self::unclassified( $name );
				continue;
			}
			if ( ! is_array( $a ) ) continue;
			$a     = self::ld_resolve( $a, $index );
			$types = self::ld_types( $a );
			$name  = self::ld_scalar( $a['name'] ?? '' );
			if ( self::ld_is_org( $types ) ) {
				$org = self::clean_name( $name );
				if ( $org !== '' ) $out[] = [ 'type' => 'organization', 'name' => $org ];
				continue;
			}
			$family = self::ld_scalar( $a['familyName'] ?? '' );
			if ( $family !== '' ) {
				$given = self::ld_scalar( $a['givenName'] ?? '' );
				$out[] = [ 'type' => 'person', 'family' => $family, 'given' => $given, 'name' => $name !== '' ? $name : trim( $given . ' ' . $family ) ];
				continue;
			}
			if ( $name === '' ) continue;
			$is_person = in_array( 'Person', $types, true );
			foreach ( self::split_names( $name ) as $one ) {
				$out[] = $is_person ? self::person( $one ) : self::unclassified( $one );
			}
		}
		return $out;
	}

	private static function ld_identifiers( $node ): array {
		$out = [ 'doi' => '', 'isbn' => '', 'pmid' => '', 'issn' => '' ];
		if ( ! is_array( $node ) ) return $out;
		$vals = [];
		foreach ( [ 'identifier', 'sameAs', 'doi', '@id', 'url' ] as $k ) {
			if ( ! isset( $node[ $k ] ) ) continue;
			$v = $node[ $k ];
			if ( is_array( $v ) && self::is_list( $v ) ) {
				foreach ( $v as $x ) $vals[] = $x;
			} else {
				$vals[] = $v;
			}
		}
		foreach ( $vals as $v ) {
			$s   = is_array( $v ) ? self::clean( $v['value'] ?? ( $v['@id'] ?? '' ) ) : self::clean( $v );
			$pid = is_array( $v ) ? strtolower( self::clean( $v['propertyID'] ?? ( $v['name'] ?? '' ) ) ) : '';
			if ( $s === '' ) continue;
			if ( $out['doi'] === '' && ( $pid === 'doi' || preg_match( '#doi\.org/|^doi:|^10\.\d{4,9}/#i', $s ) ) ) $out['doi'] = self::norm_doi( $s );
			if ( $out['isbn'] === '' && $pid === 'isbn' ) $out['isbn'] = self::norm_isbn( $s );
			if ( $out['pmid'] === '' && ( $pid === 'pmid' || $pid === 'pubmed' ) ) $out['pmid'] = self::norm_pmid( $s );
		}
		if ( $out['isbn'] === '' && isset( $node['isbn'] ) ) $out['isbn'] = self::norm_isbn( self::ld_scalar( $node['isbn'] ) );
		if ( isset( $node['issn'] ) ) $out['issn'] = self::norm_issn( self::ld_scalar( $node['issn'] ) );
		if ( $out['issn'] === '' && isset( $node['isPartOf'] ) && is_array( $node['isPartOf'] ) && isset( $node['isPartOf']['issn'] ) ) {
			$out['issn'] = self::norm_issn( self::ld_scalar( $node['isPartOf']['issn'] ) );
		}
		return $out;
	}

	private static function same_page( string $a, string $b ): bool {
		$norm = static function ( $u ) {
			$u = (string) preg_replace( '/#.*$/', '', $u );
			$u = (string) preg_replace( '#^https?://(www\.)?#i', '', $u );
			return rtrim( $u, '/' );
		};
		return $a !== '' && $b !== '' && $norm( $a ) === $norm( $b );
	}

	/* ================================================================
	 * Decide
	 * ================================================================ */

	public static function decide( array $bag ): array {
		$meta       = isset( $bag['meta'] ) && is_array( $bag['meta'] ) ? $bag['meta'] : [];
		$href       = (string) ( $bag['url'] ?? '' );
		$canonical  = (string) ( $bag['canonical'] ?? '' );
		$coins      = isset( $bag['coins'] ) && is_array( $bag['coins'] ) ? $bag['coins'] : [];
		$extractors = [];
		$warnings   = [];

		$all = static function ( ...$keys ) use ( $meta ) {
			$out = [];
			foreach ( $keys as $k ) {
				foreach ( $meta[ $k ] ?? [] as $v ) $out[] = $v;
			}
			return $out;
		};
		$one = static function ( ...$keys ) use ( $meta ) {
			foreach ( $keys as $k ) {
				if ( ! empty( $meta[ $k ][0] ) ) return $meta[ $k ][0];
			}
			return '';
		};
		// Highwire, and the bepress (Digital Commons) copy of the same vocabulary.
		$hw = static function ( string $name ) use ( $one ) {
			return $one( 'citation_' . $name, 'bepress_citation_' . $name );
		};
		$hw_all = static function ( string $name ) use ( $all ) {
			return $all( 'citation_' . $name, 'bepress_citation_' . $name );
		};
		/* ---------- JSON-LD: the node that describes this page's work ---------- */
		$cands = [];
		$index = [];
		foreach ( (array) ( $bag['jsonld'] ?? [] ) as $docnode ) {
			self::ld_walk( $docnode, $cands, $index, true, 0 );
		}
		$main    = null;
		$website = '';
		foreach ( $cands as $c ) {
			if ( $website === '' && in_array( 'WebSite', self::ld_types( $c ), true ) ) $website = self::ld_scalar( $c['name'] ?? '' );
		}
		foreach ( self::LD_PRIORITY as $t ) {
			$of_type = [];
			foreach ( $cands as $c ) {
				if ( in_array( $t, self::ld_types( $c ), true ) ) $of_type[] = $c;
			}
			if ( ! $of_type ) continue;
			$main = $of_type[0];
			foreach ( $of_type as $c ) {
				$page = $c['mainEntityOfPage'] ?? '';
				if ( is_array( $page ) ) $page = $page['@id'] ?? '';
				foreach ( [ $c['url'] ?? '', $c['@id'] ?? '', $page ] as $u ) {
					if ( is_string( $u ) && ( self::same_page( $u, $canonical ) || self::same_page( $u, $href ) ) ) {
						$main = $c;
						break 2;
					}
				}
			}
			break;
		}
		if ( $main ) {
			$main         = self::ld_resolve( $main, $index );
			$extractors[] = 'jsonld';
		}
		$ld_t = $main ? self::ld_types( $main ) : [];

		if ( $coins ) {
			// A lone COinS span in a reference list cites another work. It describes the page only if its title is the page's.
			$letters = static function ( string $x ) { return (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', self::lower( $x ) ); };
			$ct      = $letters( self::first( $coins['rft.atitle'][0] ?? '', $coins['rft.title'][0] ?? '', $coins['rft.btitle'][0] ?? '' ) );
			$shown   = $letters( self::text( $bag['title'] ?? '' ) . ' ' . self::text( $one( 'og:title' ) ) . ' ' . implode( ' ', array_map( [ __CLASS__, 'text' ], (array) ( $bag['h1'] ?? [] ) ) ) );
			if ( $ct === '' || $shown === '' || strpos( $shown, $ct ) === false ) $coins = [];
		}
		if ( $coins ) $extractors[] = 'coins';
		$coin = static function ( string $k ) use ( $coins ) {
			return $coins[ $k ][0] ?? '';
		};
		$coins_id = static function ( string $prefix ) use ( $coins ) {
			foreach ( $coins['rft_id'] ?? [] as $v ) {
				if ( strncmp( $v, $prefix, strlen( $prefix ) ) === 0 ) return substr( $v, strlen( $prefix ) );
			}
			return '';
		};

		$keys = array_keys( $meta );
		$has  = static function ( string $pattern ) use ( $keys ) {
			foreach ( $keys as $k ) {
				if ( preg_match( $pattern, (string) $k ) ) return true;
			}
			return false;
		};
		if ( $has( '/^(bepress_)?citation_/' ) ) $extractors[] = 'highwire';
		if ( $has( '/^prism\./' ) ) $extractors[] = 'prism';
		if ( $has( '/^eprints\./' ) ) $extractors[] = 'eprints';
		if ( $has( '/^(dc|dcterms)\./' ) ) $extractors[] = 'dublin-core';
		if ( $has( '/^og:/' ) ) $extractors[] = 'open-graph';

		/* ---------- identifiers ---------- */
		$url_ids = [
			'pmid'  => preg_match( '#pubmed\.ncbi\.nlm\.nih\.gov/(\d{1,9})#', $href, $m ) ? $m[1] : '',
			'pmcid' => preg_match( '#/pmc/articles/(PMC\d+)#i', $href, $m ) || preg_match( '#pmc\.ncbi\.nlm\.nih\.gov/articles/(PMC\d+)#i', $href, $m ) ? $m[1] : '',
			'doi'   => preg_match( '#(^|/)(doi\.org/|doi/(abs/|full/|pdf/|epdf/|book/)?)10\.\d{4,9}/#i', $href ) ? self::norm_doi( (string) preg_replace( '/[?#].*$/', '', $href ) ) : '',
			'arxiv' => preg_match( '#arxiv\.org/(?:abs|pdf)/([^?\#]+)#i', $href, $m ) ? self::norm_arxiv( (string) preg_replace( '/\.pdf$/i', '', $m[1] ) ) : '',
		];

		$ld_ids = self::ld_identifiers( $main );
		$dc_ids = $all( 'dc.identifier', 'dcterms.identifier', 'dc.identifier.doi', 'dc.identifier.uri' );
		$dc_doi = '';
		$dc_isbn = '';
		foreach ( $dc_ids as $v ) {
			if ( $dc_doi === '' && ( stripos( $v, 'doi' ) !== false || preg_match( '#^10\.\d{4,9}/#', $v ) ) ) $dc_doi = $v;
			if ( $dc_isbn === '' && stripos( $v, 'isbn' ) !== false ) $dc_isbn = $v;
		}
		$eprints_doi = preg_match( '#^(doi:|https?://(dx\.)?doi\.org/)?10\.\d{4,9}/#i', $one( 'eprints.id_number' ) ) ? $one( 'eprints.id_number' ) : '';

		$doi   = self::norm_doi( self::first( $hw( 'doi' ), $one( 'prism.doi' ), $eprints_doi, $ld_ids['doi'], $dc_doi, $coins_id( 'info:doi/' ), $url_ids['doi'] ) );
		$pmid  = self::norm_pmid( self::first( $hw( 'pmid' ), $ld_ids['pmid'], $coins_id( 'info:pmid/' ), $url_ids['pmid'] ) );
		$pmcid = self::norm_pmcid( self::first( $hw( 'pmcid' ), $url_ids['pmcid'] ) );
		$arxiv = self::norm_arxiv( self::first( $hw( 'arxiv_id' ), $url_ids['arxiv'] ) );
		$isbn  = self::norm_isbn( self::first( $hw( 'isbn' ), $one( 'book:isbn', 'books:isbn' ), $one( 'eprints.isbn' ), $ld_ids['isbn'], $dc_isbn, $coin( 'rft.isbn' ) ) );
		$issn  = self::norm_issn( self::first( $hw( 'issn' ), $one( 'prism.issn', 'prism.eissn' ), $one( 'eprints.issn' ), $ld_ids['issn'], $one( 'dc.source.issn' ), $coin( 'rft.issn' ) ) );

		/* ---------- containers and site ---------- */
		$hw_journal    = self::first( $hw( 'journal_title' ), $one( 'prism.publicationname' ), $one( 'eprints.publication' ), $coin( 'rft.jtitle' ) );
		$hw_conference = self::first( $hw( 'conference_title' ), $hw( 'conference' ) );
		$hw_book_title = self::first( $hw( 'book_title' ), $hw( 'inbook_title' ), $one( 'eprints.book_title' ), $coin( 'rft.btitle' ) );
		$hw_report     = self::first( $hw( 'technical_report_institution' ) );
		$hw_thesis     = self::first( $hw( 'dissertation_institution' ) );
		$ld_publisher  = $main ? self::ld_name( $main['publisher'] ?? '', $index ) : '';
		$site_name     = self::first( $one( 'og:site_name' ), $website, $one( 'application-name' ) );
		foreach ( [ $website, $ld_publisher, $one( 'application-name' ) ] as $bare ) {
			$bare = self::text( $bare );
			if ( $bare !== '' && self::length( $bare ) < self::length( $site_name )
				&& preg_match( '/^' . preg_quote( $bare, '/' ) . '\s*[|\-\x{2013}\x{2014}:\x{00B7}\x{00BB}\x{2022}]\s+/iu', $site_name ) ) {
				$site_name = $bare;
				break;
			}
		}

		/* ---------- title ---------- */
		$og_title     = self::text( $one( 'og:title' ) );
		$doc_title    = self::text( $bag['title'] ?? '' );
		$ld_headline  = $main ? self::ld_scalar( $main['headline'] ?? '' ) : '';
		$ld_name      = $main ? self::ld_scalar( $main['name'] ?? '' ) : '';
		$ld_title     = self::first( $ld_headline, $ld_name );
		if ( $ld_headline !== '' && $ld_name !== '' && $ld_headline !== $ld_name ) {
			// A few sites put a description in headline and the title in name.
			$shown = self::lower( $doc_title . ' | ' . $og_title . ' | ' . implode( ' | ', array_map( [ __CLASS__, 'text' ], (array) ( $bag['h1'] ?? [] ) ) ) );
			$stem  = static function ( string $x ) { return self::lower( rtrim( (string) preg_replace( '/(\.\.\.|\x{2026})$/u', '', $x ) ) ); };
			if ( strpos( $shown, $stem( $ld_headline ) ) === false && strpos( $shown, $stem( $ld_name ) ) !== false ) $ld_title = $ld_name;
		}
		$declared     = self::text( self::first( $hw( 'title' ), $one( 'eprints.title' ), $one( 'dc.title', 'dcterms.title' ) ) );
		$title        = $declared;
		$title_source = $declared !== '' ? 'declared' : '';
		if ( $title === '' ) {
			$candidates = [
				'jsonld'  => $ld_title,
				'coins'   => self::first( $coin( 'rft.atitle' ), $coin( 'rft.title' ), $coin( 'rft.btitle' ) ),
				'og'      => $og_title,
				'twitter' => self::text( $one( 'twitter:title' ) ),
				'html'    => $doc_title,
			];
			foreach ( $candidates as $src => $val ) {
				if ( $val !== '' ) {
					$title        = $val;
					$title_source = $src;
					break;
				}
			}
		}
		if ( $title !== '' && $title_source !== 'declared' ) {
			$sites = array_values( array_unique( array_filter( [ $site_name, $one( 'og:site_name' ), $website, $one( 'application-name' ), $ld_publisher ], 'strlen' ) ) );
			$title = self::strip_site( $title, $sites );

			// Search engines cut a JSON-LD headline at 110 characters. Prefer the full one.
			if ( $title_source === 'jsonld' && preg_match( '/(\.\.\.|\x{2026})$/u', $title ) ) {
				$stem = rtrim( (string) preg_replace( '/(\.\.\.|\x{2026})$/u', '', $title ) );
				foreach ( [ self::strip_site( $og_title, $sites ), $bag['h1'][0] ?? '' ] as $fuller ) {
					$fuller = self::text( $fuller );
					if ( $stem !== '' && $fuller !== '' && self::length( $fuller ) > self::length( $stem ) && stripos( $fuller, $stem ) === 0 ) {
						$title = $fuller;
						break;
					}
				}
			}
			// "Headline - Section - Site" in the <title>, with the headline alone in the page's one h1.
			if ( in_array( $title_source, [ 'html', 'og', 'twitter' ], true ) && ! empty( $bag['h1'] ) && count( $bag['h1'] ) === 1 ) {
				$h1      = self::text( $bag['h1'][0] );
				$letters = static function ( string $x ) { return (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', self::lower( $x ) ); };
				$is_site = $letters( $h1 ) !== '' && strpos( $letters( self::host( $href ) ), $letters( $h1 ) ) !== false;
				foreach ( $sites as $site ) {
					if ( $letters( $site ) === $letters( $h1 ) ) $is_site = true;
				}
				if ( ! $is_site && self::length( $h1 ) >= 2 && self::length( $h1 ) < self::length( $title )
					&& preg_match( '/^' . preg_quote( $h1, '/' ) . '\s*[|\-\x{2013}\x{2014}:\x{00B7}\x{00BB}\x{2022}]\s+/iu', $title ) ) {
					$title = $h1;
				}
			}
		}

		// A build tool's placeholder is not a title.
		if ( in_array( self::lower( $title ), [ 'react app', 'vite app', 'vite + react', 'vite + react + ts', 'vite + vue', 'webpack app', 'document', 'untitled', 'untitled document', 'loading...', "loading\u{2026}", 'nuxt app', 'create next app', 'angular app', 'svelte app', 'ionic app' ], true ) ) {
			$title = '';
		}

		// No declared site name: the publisher named in structured data if the <title> carries it,
		// otherwise whatever follows the title in "Title - Site".
		if ( $site_name === '' && $title !== '' ) {
			if ( $ld_publisher !== '' && stripos( $doc_title . ' ' . $og_title, $ld_publisher ) !== false ) {
				$site_name = $ld_publisher;
			} elseif ( $doc_title !== '' && stripos( $doc_title, $title ) === 0 ) {
				$tail = substr( $doc_title, strlen( $title ) );
				if ( preg_match( '/^\s*(?:\s-\s|[|\x{2013}\x{2014}\x{00B7}\x{00BB}\x{2022}])\s*(.+)$/u', $tail, $tm ) ) {
					$segments = preg_split( '/\s+(?:-|[|\x{2013}\x{2014}\x{00B7}\x{00BB}\x{2022}])\s+/u', trim( $tm[1] ) );
					$last     = trim( (string) end( $segments ) );
					if ( self::length( $last ) >= 2 && self::length( $last ) <= 60 ) $site_name = $last;
				}
			}
		}

		/* ---------- creators ---------- */
		$creators   = [];
		$hw_authors = $hw_all( 'author' );
		if ( $hw_authors ) {
			$creators = self::creators_from_strings( $hw_authors, true, true );
		} elseif ( $hw( 'authors' ) !== '' ) {
			$creators = self::creators_from_strings( [ $hw( 'authors' ) ], true, true );
		} elseif ( $all( 'eprints.creators_name' ) ) {
			$creators = self::creators_from_strings( $all( 'eprints.creators_name' ), true, true );
		} elseif ( $main && ( ! empty( $main['author'] ) || ! empty( $main['creator'] ) ) ) {
			$creators = self::ld_creators( ! empty( $main['author'] ) ? $main['author'] : $main['creator'], $index );
		}
		if ( ! array_filter( $creators ) ) {
			$dc = $all( 'dc.creator.personalname', 'dc.creator', 'dcterms.creator' );
			if ( $dc ) {
				$creators = self::creators_from_strings( $dc, true, false );
			} elseif ( ! empty( $coins['rft.au'] ) ) {
				$creators = self::creators_from_strings( $coins['rft.au'], true, false );
			} elseif ( ! empty( $coins['rft.aulast'] ) ) {
				$creators = [ [ 'type' => 'person', 'family' => $coins['rft.aulast'][0], 'given' => $coins['rft.aufirst'][0] ?? '', 'name' => trim( ( $coins['rft.aufirst'][0] ?? '' ) . ' ' . $coins['rft.aulast'][0] ) ] ];
			}
		}
		if ( ! array_filter( $creators ) ) {
			$creators = self::creators_from_strings( $all( 'author', 'article:author', 'parsely-author', 'sailthru.author', 'byl', 'article:author_name', 'og:article:author' ), false, false );
		}
		if ( ! array_filter( $creators ) ) {
			// Yoast and others label the first Twitter data slot "Written by".
			for ( $i = 1; $i <= 2; $i++ ) {
				if ( preg_match( '/written by|author/i', $one( 'twitter:label' . $i ) ) ) {
					$creators = self::creators_from_strings( [ $one( 'twitter:data' . $i ) ], false, false );
					break;
				}
			}
		}
		if ( ! array_filter( $creators ) && ! empty( $bag['micro_author'] ) ) {
			foreach ( (array) $bag['micro_author'] as $ma ) {
				$name = is_array( $ma ) ? (string) ( $ma['name'] ?? '' ) : (string) $ma;
				$kind = is_array( $ma ) ? (string) ( $ma['kind'] ?? '' ) : '';
				if ( $kind === 'organization' ) {
					$org = self::clean_name( $name );
					if ( $org !== '' ) $creators[] = [ 'type' => 'organization', 'name' => $org ];
					continue;
				}
				foreach ( self::creators_from_strings( [ $name ], false, $kind === 'person' ) as $c ) $creators[] = $c;
			}
		}
		if ( ! array_filter( $creators ) && ! empty( $bag['rel_author'] ) ) {
			$names = [];
			foreach ( (array) $bag['rel_author'] as $n ) {
				$n = self::clean_name( $n );
				if ( $n !== '' && self::length( $n ) <= 60 && preg_match( '/\s/', $n ) ) $names[] = $n;
			}
			$creators = self::creators_from_strings( array_slice( $names, 0, 5 ), false, false );
		}
		$creators = self::dedupe_creators( $creators );
		foreach ( $creators as $c ) {
			if ( ! empty( $c['inferred'] ) ) {
				$warnings[] = 'inferred_family_name';
				break;
			}
		}

		/* ---------- date ---------- */
		$ld_date = $main ? self::first( self::ld_scalar( $main['datePublished'] ?? '' ), self::ld_scalar( $main['dateCreated'] ?? '' ), self::ld_scalar( $main['uploadDate'] ?? '' ) ) : '';
		$issued  = '';
		// [ vocabulary, value ], in order of preference.
		$date_candidates = [
			[ 'scholarly', $hw( 'publication_date' ) ], [ 'scholarly', $hw( 'date' ) ], [ 'scholarly', $hw( 'online_date' ) ], [ 'scholarly', $hw( 'cover_date' ) ],
			[ 'scholarly', $one( 'prism.publicationdate', 'prism.coverdate' ) ],
			[ 'scholarly', $one( 'eprints.date', 'eprints.datestamp' ) ],
			[ 'jsonld', $ld_date ],
			[ 'scholarly', $one( 'dc.date.issued', 'dcterms.issued', 'dc.date', 'dcterms.date', 'dc.date.created', 'dcterms.created' ) ],
			[ 'coins', $coin( 'rft.date' ) ],
			[ 'page', $one( 'article:published_time', 'og:article:published_time', 'og:published_time', 'article:published' ) ],
			[ 'page', $one( 'datepublished', 'parsely-pub-date', 'sailthru.date', 'pubdate', 'publish-date', 'publish_date', 'publishdate', 'publication_date', 'date' ) ],
			[ 'page', (string) ( $bag['micro_date'] ?? '' ) ],
			[ 'page', (string) ( $bag['time'][0] ?? '' ) ],
			[ 'scholarly', $hw( 'year' ) ],
		];
		$issued_from = '';
		foreach ( $date_candidates as $pair ) {
			$d = self::norm_date( $pair[1] );
			if ( $d === '' ) continue;
			if ( $issued === '' ) {
				$issued      = $d;
				$issued_from = $pair[0];
			} elseif ( $pair[0] === $issued_from && strlen( $d ) > strlen( $issued ) && strncmp( $d, $issued, strlen( $issued ) ) === 0 ) {
				// The same vocabulary gives the same date more precisely elsewhere on the page.
				$issued = $d;
			}
			if ( strlen( $issued ) === 10 ) break;
		}

		$first_page = self::first( $hw( 'firstpage' ), $one( 'prism.startingpage' ), $coin( 'rft.spage' ) );
		$last_page  = self::first( $hw( 'lastpage' ), $one( 'prism.endingpage' ), $coin( 'rft.epage' ) );
		$pages      = $first_page !== '' ? ( $last_page !== '' && $last_page !== $first_page ? $first_page . "\u{2013}" . $last_page : $first_page ) : '';
		if ( $pages === '' ) $pages = self::first( $one( 'prism.pagerange' ), $one( 'eprints.pagerange' ), $one( 'dc.identifier.pagenumber' ), $coin( 'rft.pages' ) );

		/* ---------- type ---------- */
		$og_type      = strtolower( $one( 'og:type' ) );
		$dc_type      = strtolower( implode( ' ', $all( 'dc.type', 'dcterms.type', 'eprints.type' ) ) );
		$ld_scholarly = false;
		$ld_news      = false;
		foreach ( $ld_t as $t ) {
			if ( strpos( $t, 'ScholarlyArticle' ) !== false ) $ld_scholarly = true;
			if ( strpos( $t, 'NewsArticle' ) !== false ) $ld_news = true;
		}
		$type = 'web';
		if ( $hw_thesis !== '' || in_array( 'Thesis', $ld_t, true ) || preg_match( '/\b(thesis|dissertation)\b/', $dc_type ) ) {
			$type = 'thesis';
		} elseif ( $hw_journal !== '' || $ld_scholarly || $pmid !== '' || $pmcid !== '' ) {
			$type = 'journal';
		} elseif ( $hw_book_title !== '' && $title !== '' && self::lower( $hw_book_title ) !== self::lower( $title ) ) {
			$type = 'chapter';
		} elseif ( $hw_book_title !== '' || $isbn !== '' || in_array( 'Book', $ld_t, true ) || $og_type === 'book' || $og_type === 'books.book' ) {
			$type = 'book';
		} elseif ( $hw_report !== '' || $hw( 'technical_report_number' ) !== '' || in_array( 'Report', $ld_t, true ) ) {
			$type = 'report';
		} elseif ( $ld_news ) {
			$type = 'news';
		} elseif ( in_array( 'Dataset', $ld_t, true ) ) {
			$type = 'dataset';
		}
		if ( $hw_conference !== '' && $type === 'web' ) $warnings[] = 'conference_type_deferred';

		// A book page with no ISBN in its metadata: accept one from the text only when
		// every ISBN on the page is the same book and the page is not an article.
		$article_like = $og_type === 'article' || $creators || $all( 'author', 'article:author', 'article:published_time' );
		foreach ( $ld_t as $t ) {
			if ( preg_match( '/Article|BlogPosting|WebPage/', $t ) ) $article_like = true;
		}
		if ( $isbn === '' && $doi === '' && ( $type === 'book' || ( $type === 'web' && ! $article_like ) ) && ! empty( $bag['text'] ) ) {
			$found = [];
			if ( preg_match_all( '/ISBN(?:-1[03])?[^0-9X]{0,12}((?:97[89][\s-]?)?(?:\d[\s-]?){9}[\dX])/i', (string) $bag['text'], $mm ) ) {
				foreach ( $mm[1] as $hit ) {
					$n = self::norm_isbn( $hit );
					if ( $n !== '' ) $found[ self::isbn_to_13( $n ) ] = true;
				}
			}
			if ( count( $found ) === 1 ) {
				$isbn         = (string) array_key_first( $found );
				$type         = 'book';
				$extractors[] = 'page-text';
			}
		}

		$container = '';
		if ( $type === 'journal' ) {
			$container = $hw_journal;
		} elseif ( $type === 'chapter' ) {
			$container = $hw_book_title;
		} elseif ( $hw_conference !== '' ) {
			$container = $hw_conference;
		} elseif ( $main && ! empty( $main['isPartOf'] ) ) {
			$part = self::ld_resolve( $main['isPartOf'], $index );
			// Yoast links every article to its WebPage; that is the page, not a container.
			if ( ! is_array( $part ) || ! array_intersect( [ 'WebPage', 'ItemPage', 'CollectionPage' ], self::ld_types( $part ) ) ) {
				$container = self::ld_name( $part, $index );
			}
		}
		if ( $type === 'journal' && $container === '' && $main && ! empty( $main['isPartOf'] ) ) {
			$container = self::ld_name( $main['isPartOf'], $index );
		}
		if ( $container === '' && ( $type === 'web' || $type === 'news' ) ) $container = $site_name;

		$publisher = self::text( self::first(
			$hw( 'publisher' ), $one( 'eprints.publisher' ), $one( 'dc.publisher', 'dcterms.publisher' ),
			$hw_report, $hw_thesis, $one( 'eprints.institution' ), $ld_publisher, $coin( 'rft.pub' ),
			self::site_is_publisher( $type, $site_name ) ? $site_name : ''
		) );
		// A site that names itself as its own publisher adds nothing to the citation.
		if ( $publisher !== '' && $container !== '' && self::lower( $publisher ) === self::lower( $container ) ) $publisher = '';

		/* ---------- address ---------- */
		$url = '';
		foreach ( [ $hw( 'abstract_html_url' ), $hw( 'fulltext_html_url' ), $canonical, self::absolute( $one( 'og:url' ), $href ), $href ] as $cand ) {
			$cand = self::tidy_url( (string) $cand );
			if ( $cand === '' ) continue;
			if ( $cand !== self::tidy_url( $href ) && ! self::plausible_canonical( $cand, $href ) ) continue;
			$url = $cand;
			break;
		}
		if ( $url === '' ) $url = self::tidy_url( $href );

		$lang = self::first( $hw( 'language' ), $one( 'dc.language', 'dcterms.language' ), $main ? self::ld_scalar( $main['inLanguage'] ?? '' ) : '', $one( 'og:locale' ), (string) ( $bag['lang'] ?? '' ) );
		$lang  = strtolower( (string) preg_split( '/[-_]/', $lang )[0] );
		$named = [ 'english' => 'en', 'french' => 'fr', 'german' => 'de', 'spanish' => 'es', 'portuguese' => 'pt', 'italian' => 'it', 'dutch' => 'nl', 'russian' => 'ru', 'chinese' => 'zh', 'japanese' => 'ja', 'korean' => 'ko', 'arabic' => 'ar', 'polish' => 'pl', 'swedish' => 'sv', 'turkish' => 'tr' ];
		if ( isset( $named[ $lang ] ) ) $lang = $named[ $lang ];
		if ( ! preg_match( '/^[a-z]{2,3}$/', $lang ) ) $lang = '';

		$extractors[] = 'html';

		$clean_creators = [];
		foreach ( array_slice( $creators, 0, 100 ) as $c ) {
			$row = [ 'type' => $c['type'] ?? null, 'name' => self::cut( (string) ( $c['name'] ?? '' ), 300 ) ];
			if ( isset( $c['family'] ) ) {
				$row['family'] = self::cut( (string) $c['family'], 200 );
				$row['given']  = self::cut( (string) ( $c['given'] ?? '' ), 200 );
			}
			if ( ! empty( $c['suffix'] ) ) $row['suffix'] = self::cut( (string) $c['suffix'], 20 );
			if ( ! empty( $c['inferred'] ) ) $row['inferred_family'] = true;
			$clean_creators[] = $row;
		}

		return [
			'protocol'   => 1,
			'reference'  => [
				'type'      => $type,
				'title'     => self::cut( $title, 1000 ),
				'creators'  => $clean_creators,
				'container' => self::cut( self::text( $container ), 500 ),
				'publisher' => self::cut( $publisher, 300 ),
				'issued'    => $issued,
				'year'      => preg_match( '/^\d{4}/', $issued, $ym ) ? $ym[0] : '',
				'volume'    => self::cut( self::first( $hw( 'volume' ), $one( 'prism.volume' ), $one( 'eprints.volume' ), $one( 'dc.source.volume' ), $coin( 'rft.volume' ) ), 40 ),
				'issue'     => self::cut( self::first( $hw( 'issue' ), $one( 'prism.number' ), $one( 'eprints.number' ), $one( 'dc.source.issue' ), $coin( 'rft.issue' ) ), 40 ),
				'pages'     => self::cut( $pages, 40 ),
				'doi'       => $doi,
				'pmid'      => $pmid,
				'pmcid'     => $pmcid,
				'isbn'      => $isbn,
				'issn'      => $issn,
				'arxiv'     => $arxiv,
				'url'       => $url,
				'language'  => $lang,
				'accessed'  => (string) ( $bag['today'] ?? '' ),
			],
			'page'       => [
				'url'   => $href,
				'title' => $doc_title,
				'site'  => $site_name,
				'host'  => self::host( $href ),
				'text_length' => self::length( self::clean( (string) ( $bag['text'] ?? '' ) ) ),
			],
			'extractors' => array_values( array_unique( $extractors ) ),
			'warnings'   => array_values( array_unique( $warnings ) ),
		];
	}

	/**
	 * Whether the website's name can stand in for a publisher the page did not state.
	 * A report is published by the body that hosts it. A book page is as often a
	 * retailer or a catalogue, so the name must itself say it is a publisher.
	 */
	private static function site_is_publisher( string $type, string $site ): bool {
		if ( $site === '' ) return false;
		if ( $type === 'report' ) return true;
		if ( $type === 'book' || $type === 'chapter' ) {
			return (bool) preg_match( '/\b(press|publishing|publishers?|verlag|editions?|\x{00E9}ditions|editorial|editora|edizioni|uitgeverij)\b/iu', $site );
		}
		return false;
	}

	/** "Article title | Site" → "Article title" when the tail (or head) is the site's own name. */
	private static function strip_site( string $title, array $sites ): string {
		foreach ( $sites as $site ) {
			$site = self::text( $site );
			if ( $site === '' ) continue;
			$q   = preg_quote( $site, '/' );
			$sep = '[|\-\x{2013}\x{2014}:\x{00B7}\x{00BB}\x{2022}]';
			$new = (string) preg_replace( '/\s+' . $sep . '\s+' . $q . '\s*$/iu', '', $title );
			if ( $new === $title ) $new = (string) preg_replace( '/^\s*' . $q . '\s+' . $sep . '\s+/iu', '', $title );
			$new = trim( $new );
			if ( $new !== '' && $new !== $title ) return $new;
		}
		return $title;
	}

	private static function tidy_url( string $u ): string {
		$u = trim( $u );
		if ( ! preg_match( '#^https?://#i', $u ) ) return '';
		$u = (string) preg_replace( '/#.*$/', '', $u );
		$q = strpos( $u, '?' );
		if ( $q === false ) return $u;
		$base = substr( $u, 0, $q );
		$keep = [];
		foreach ( explode( '&', substr( $u, $q + 1 ) ) as $pair ) {
			if ( $pair === '' ) continue;
			$k = rawurldecode( (string) strtok( $pair, '=' ) );
			if ( preg_match( '/^(utm_|mc_|fbclid$|gclid$|dclid$|msclkid$|igshid$|ref_src$|_hs)/i', $k ) ) continue;
			$keep[] = $pair;
		}
		return $keep ? $base . '?' . implode( '&', $keep ) : $base;
	}

	/**
	 * A canonical or og:url is used only when it is on the same site and is
	 * not the home page standing in for an inner page, a common misconfiguration.
	 */
	private static function plausible_canonical( string $cand, string $href ): bool {
		if ( self::host( $cand ) !== self::host( $href ) ) return false;
		$cp = trim( (string) parse_url( $cand, PHP_URL_PATH ), '/' );
		$hp = trim( (string) parse_url( $href, PHP_URL_PATH ), '/' );
		$hq = (string) parse_url( $href, PHP_URL_QUERY );
		if ( $cp === '' && ( $hp !== '' || $hq !== '' ) && (string) parse_url( $cand, PHP_URL_QUERY ) === '' ) return false;
		return true;
	}

	/* ================================================================
	 * Page diagnosis
	 * ================================================================ */

	/**
	 * Whether the body is the requested page at all.
	 *
	 * @return string '' when it is, 'blocked' for a bot or login wall, 'missing' for an error page.
	 */
	public static function diagnose( string $html, array $result ): string {
		$ref   = $result['reference'] ?? [];
		$title = self::lower( (string) ( $result['page']['title'] ?? '' ) );

		// An error page or a bot wall does not carry an author or a publication date.
		if ( ! empty( $ref['title'] ) && ( ! empty( $ref['creators'] ) || ! empty( $ref['issued'] ) ) ) return '';

		$end = '(\s*[|\-\x{2013}\x{2014}:\x{00B7}!.\x{2026}]|\s*$)';
		if ( preg_match( '/^(just a moment|attention required|access denied|access to this page has been denied|403 forbidden|forbidden|403|robot check|security check|pardon our interruption|request rejected|please wait|human verification|bot verification|one more step|are you a robot\??|sign in|log in|login|subscribe to read|verification required)' . $end . '/u', $title ) ) {
			return 'blocked';
		}
		if ( preg_match( '/^(404|404 not found|page not found|not found|error 404|404 error|error|oops|page unavailable|page no longer available|page not available|this page (doesn\'t|does not|can\'t|cannot|could not) (exist|be found))' . $end . '/u', $title ) ) {
			return 'missing';
		}

		// A sign-in or hand-off page: an address that is a login step, with almost nothing on it.
		$short = (int) ( $result['page']['text_length'] ?? 0 ) < 1200;
		$href  = (string) ( $result['page']['url'] ?? '' );
		$path  = strtolower( (string) parse_url( $href, PHP_URL_PATH ) );
		$host  = strtolower( (string) parse_url( $href, PHP_URL_HOST ) );
		if ( $short && ( preg_match( '#(^|/)(login|signin|sign-in|sign_in|authorize|authenticate|sso|wayf|shibboleth)(/|\.|$)#', $path )
			|| preg_match( '/^(idp|login|signin|auth|sso|accounts|id)\./', $host )
			|| preg_match( '/^(redirecting|redirect|loading)' . $end . '/u', $title ) ) ) {
			return 'blocked';
		}

		// Wall markers also sit in the scripts of ordinary pages, so they only count on a page with almost no text.
		if ( (int) ( $result['page']['text_length'] ?? 0 ) < 1200 ) {
			$lower = strtolower( substr( $html, 0, 80000 ) );
			foreach ( [ 'cf-browser-verification', 'cf_chl_opt', '_cf_chl', 'id="challenge-form"', 'cf-challenge', 'px-captcha', 'captcha-delivery.com', 'incapsula incident id', 'enable javascript and cookies to continue', 'checking your browser before accessing', 'verifying you are human', 'verify you are human' ] as $w ) {
				if ( strpos( $lower, $w ) !== false ) return 'blocked';
			}
		}
		return '';
	}

	/* ================================================================
	 * Add source fields
	 * ================================================================ */

	/** A creator as the author field writes it: "Family, Given" for a person, the name otherwise. */
	public static function creator_string( array $c ): string {
		if ( ( $c['type'] ?? null ) === 'person' && ! empty( $c['family'] ) ) {
			$s = $c['family'];
			if ( ! empty( $c['given'] ) ) $s .= ', ' . $c['given'];
			if ( ! empty( $c['suffix'] ) ) $s .= ( ! empty( $c['given'] ) ? ', ' : ', , ' ) . $c['suffix'];
			return str_replace( ', , ', ', ', $s );
		}
		return (string) ( $c['name'] ?? '' );
	}

	/** The reference as the flat set of fields the Add source drawer fills in. */
	public static function to_fields( array $result ): array {
		$r     = $result['reference'] ?? [];
		$type  = (string) ( $r['type'] ?? 'web' );
		$names = [];
		$kinds = [];
		foreach ( (array) ( $r['creators'] ?? [] ) as $c ) {
			$s = self::creator_string( $c );
			if ( $s === '' ) continue;
			$names[] = str_replace( ';', '\\;', $s );
			$kinds[] = (string) ( $c['type'] ?? '' );
		}
		$kind_set    = array_values( array_unique( $kinds ) );
		$author_type = ( count( $kind_set ) === 1 && in_array( $kind_set[0], [ 'person', 'organization' ], true ) ) ? $kind_set[0] : '';

		$legacy_type = [ 'journal' => 'journal', 'book' => 'book', 'chapter' => 'chapter', 'news' => 'news', 'report' => 'report', 'thesis' => 'thesis', 'dataset' => 'dataset', 'web' => 'webpage' ];
		$container   = (string) ( $r['container'] ?? '' );

		return [
			'type'        => $legacy_type[ $type ] ?? 'webpage',
			'title'       => (string) ( $r['title'] ?? '' ),
			'authors'     => $names,
			'author_type' => $author_type,
			'year'        => (string) ( $r['year'] ?? '' ),
			'date'        => (string) ( $r['issued'] ?? '' ),
			'issued'      => (string) ( $r['issued'] ?? '' ),
			'journal'     => $type === 'chapter' || $type === 'book' ? '' : $container,
			'bookTitle'   => $type === 'chapter' ? $container : '',
			'publisher'   => (string) ( $r['publisher'] ?? '' ),
			'site_name'   => (string) ( $result['page']['site'] ?? '' ),
			'volume'      => (string) ( $r['volume'] ?? '' ),
			'issue'       => (string) ( $r['issue'] ?? '' ),
			'pages'       => (string) ( $r['pages'] ?? '' ),
			'doi'         => (string) ( $r['doi'] ?? '' ),
			'pmid'        => (string) ( $r['pmid'] ?? '' ),
			'isbn'        => (string) ( $r['isbn'] ?? '' ),
			'issn'        => (string) ( $r['issn'] ?? '' ),
			'language'    => (string) ( $r['language'] ?? '' ),
			'url'         => (string) ( $r['url'] ?? '' ),
			'warnings'    => (array) ( $result['warnings'] ?? [] ),
		];
	}
}
