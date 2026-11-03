<?php
/**
 * "What's New with CiteKit" on the WordPress Dashboard: the latest release of each installed
 * CiteKit plugin, from the changelog on citekit.com, and the five latest CiteKit blog posts.
 *
 * Everything is read from citekit.com's public WordPress REST API and kept for 12 hours. The
 * Dashboard always renders from what is stored; when that is out of date it is refreshed in
 * the background after the page has loaded, so citekit.com being slow or down never holds up
 * the Dashboard. Requests send nothing about the site: no URL, user, content or settings.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CiteKit_News {

	const WIDGET  = 'citekit_whats_new';
	const CACHE   = 'citekit_news_cache';
	const FRESH   = 'citekit_news_fresh';
	const ACTION  = 'citekit_news_refresh';
	const TTL     = 12 * HOUR_IN_SECONDS;
	const RETRY   = HOUR_IN_SECONDS;
	const SITE    = 'https://citekit.com';
	const HUB     = 'https://citekit.com/changelog/';
	const BLOG    = 'https://citekit.com/blog/';
	const POSTS   = 5;

	/** Changelog pages on citekit.com, by the plugin they describe. */
	const PRODUCTS = [
		'reference-manager-for-wordpress'   => 'Reference Manager',
		'author-box-citation-for-wordpress' => 'Cite This Article',
	];

	private static ?self $instance = null;

	/** @var callable|null Replaces the HTTP request in tests: fn( string $url ): ?string */
	public $http = null;

	public static function instance(): self {
		if ( null === self::$instance ) self::$instance = new self();
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_dashboard_setup', [ $this, 'register' ] );
		add_action( 'wp_ajax_' . self::ACTION, [ $this, 'ajax_refresh' ] );
	}

	/* ----------------------------------------------------------- Dashboard box */

	public function register(): void {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'wp_add_dashboard_widget' ) ) return;
		// One box for every CiteKit plugin: whichever registers it first.
		global $wp_meta_boxes;
		foreach ( (array) ( $wp_meta_boxes['dashboard'] ?? [] ) as $ctx ) {
			foreach ( (array) $ctx as $prio ) {
				if ( isset( $prio[ self::WIDGET ] ) ) return;
			}
		}
		wp_add_dashboard_widget( self::WIDGET, "What's New with CiteKit", [ $this, 'render_widget' ] );
	}

	public function render_widget(): void {
		$data  = $this->cached();
		$stale = false === get_transient( self::FRESH );
		echo '<div class="ck-news" data-ck-news>';
		echo $this->widget_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in widget_html()
		echo '</div>';
		$this->styles();
		if ( $stale ) {
			$url   = wp_json_encode( admin_url( 'admin-ajax.php' ) );
			$body  = wp_json_encode( 'action=' . self::ACTION . '&nonce=' . wp_create_nonce( self::ACTION ) );
			echo '<script>( function () { var box = document.querySelector( "[data-ck-news]" ); if ( ! box || ! window.fetch ) return;'
			   . ' fetch( ' . $url . ', { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/x-www-form-urlencoded" }, body: ' . $body . ' } )'
			   . '.then( function ( r ) { return r.json(); } ).then( function ( j ) { if ( j && j.success && j.data && typeof j.data.html === "string" ) box.innerHTML = j.data.html; } ).catch( function () {} ); } )();</script>';
		}
	}

	public function ajax_refresh(): void {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( null, 403 );
		wp_send_json_success( [ 'html' => $this->widget_html( $this->refresh() ) ] );
	}

	/** The box's contents. Every value from citekit.com is escaped here. */
	public function widget_html( array $data ): string {
		$releases = $this->installed_releases( (array) ( $data['releases'] ?? [] ) );
		$posts    = array_slice( (array) ( $data['posts'] ?? [] ), 0, self::POSTS );
		if ( ! $releases && ! $posts ) {
			return '<p class="ck-news-none">' . esc_html__( 'CiteKit updates are temporarily unavailable.', 'citation-reference-manager' ) . '</p>';
		}
		$link = static function ( string $url, string $text, string $class = '' ): string {
			return '<a' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . ' href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $text ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'citation-reference-manager' ) . '</span></a>';
		};
		$h = '';
		if ( $releases ) {
			$h .= '<h3 class="ck-news-h">' . esc_html__( 'Latest updates', 'citation-reference-manager' ) . '</h3><ul class="ck-news-list">';
			foreach ( $releases as $r ) {
				$h .= '<li class="ck-news-rel">'
				    . '<span class="ck-news-name">' . esc_html( $r['product'] ) . '<span class="ck-news-ver">' . esc_html( sprintf( __( 'Version %s', 'citation-reference-manager' ), $r['version'] ) ) . ( '' !== $r['date'] ? ' · ' . esc_html( $r['date'] ) : '' ) . '</span></span>'
				    . '<span class="ck-news-what">' . ( '' !== $r['summary'] ? esc_html( $r['summary'] ) . ' ' : '' ) . $link( $r['url'], __( 'View changelog', 'citation-reference-manager' ) ) . '</span>'
				    . '</li>';
			}
			$h .= '</ul>';
		}
		if ( $posts ) {
			$h .= '<h3 class="ck-news-h">' . esc_html__( 'From the CiteKit blog', 'citation-reference-manager' ) . '</h3><ul class="ck-news-list">';
			foreach ( $posts as $p ) {
				$h .= '<li class="ck-news-post"><span class="ck-news-when">' . esc_html( $this->when( (int) $p['time'] ) ) . '</span>' . $link( $p['url'], $p['title'] ) . '</li>';
			}
			$h .= '</ul>';
		}
		$h .= '<p class="ck-news-foot">' . $link( self::HUB, __( 'All changelogs', 'citation-reference-manager' ) ) . $link( self::BLOG, __( 'View all articles', 'citation-reference-manager' ) ) . '</p>';
		return $h;
	}

	/** Releases for the CiteKit plugins on this site, Reference Manager first. */
	private function installed_releases( array $releases ): array {
		$have = [ 'reference-manager-for-wordpress' => true ];
		if ( defined( 'CITEKIT_ABC_VERSION' ) ) $have['author-box-citation-for-wordpress'] = true;
		$out = [];
		foreach ( array_keys( self::PRODUCTS ) as $slug ) {
			if ( isset( $have[ $slug ], $releases[ $slug ] ) ) $out[] = $releases[ $slug ];
		}
		return $out;
	}

	private function when( int $t ): string {
		if ( $t <= 0 ) return '';
		return function_exists( 'wp_date' ) ? (string) wp_date( 'M j, Y', $t ) : gmdate( 'M j, Y', $t );
	}

	private function styles(): void {
		echo '<style>'
		   . '#' . self::WIDGET . ' .inside{padding:0 12px 12px;margin:0}'
		   . '.ck-news-h{margin:12px 0 6px!important;font-size:14px!important;font-weight:600!important;color:#1d2327}'
		   . '.ck-news-list{margin:0 -12px;padding:0;list-style:none}'
		   . '.ck-news-list li{display:grid;grid-template-columns:140px minmax(0,1fr);gap:12px;margin:0;padding:8px 12px;font-size:13px;line-height:1.5}'
		   . '.ck-news-list li:nth-child(odd){background:#f6f7f7}'
		   . '.ck-news-name{font-weight:600;color:#1d2327}'
		   . '.ck-news-ver{display:block;font-weight:400;color:#50575e}'
		   . '.ck-news-what{color:#1d2327}'
		   . '.ck-news-when{color:#50575e}'
		   . '.ck-news-foot{display:flex;gap:16px;justify-content:flex-end;margin:10px -12px -12px!important;padding:10px 12px;border-top:1px solid #f0f0f1}'
		   . '.ck-news-foot a{font-weight:500;text-decoration:none}.ck-news-foot a:hover{text-decoration:underline}'
		   . '.ck-news-none{margin:12px 0 0;color:#1d2327}'
		   . '@media (max-width:480px){.ck-news-list li{grid-template-columns:1fr;gap:2px}}'
		   . '</style>';
	}

	/* -------------------------------------------------------------- Data */

	/** What was last fetched, whether or not it is still fresh. */
	public function cached(): array {
		$v = get_option( self::CACHE, [] );
		return is_array( $v ) ? $v : [];
	}

	/**
	 * Fetches from citekit.com and stores what came back. A part that fails keeps its last
	 * good copy; a failed attempt is retried after an hour rather than on every visit.
	 */
	public function refresh(): array {
		$old  = $this->cached();
		$data = [
			'releases' => $this->fetch_releases(),
			'posts'    => $this->fetch_posts(),
		];
		$ok = null !== $data['releases'] && null !== $data['posts'];
		if ( null === $data['releases'] ) $data['releases'] = (array) ( $old['releases'] ?? [] );
		if ( null === $data['posts'] )    $data['posts']    = (array) ( $old['posts'] ?? [] );
		$data['fetched'] = time();
		update_option( self::CACHE, $data, false );
		set_transient( self::FRESH, 1, $ok ? self::TTL : self::RETRY );
		return $data;
	}

	private function get( string $url ): ?string {
		if ( ! self::trusted_url( $url ) ) return null;
		if ( is_callable( $this->http ) ) {
			$body = call_user_func( $this->http, $url );
			return is_string( $body ) ? $body : null;
		}
		$res = wp_safe_remote_get( $url, [
			'timeout'     => 6,
			'redirection' => 2,
			// Names the plugin only: no site address, which WordPress would otherwise send.
			'user-agent'  => 'CiteKit Reference Manager/' . CiteKit_Manager::VERSION,
			'headers'     => [ 'Accept' => 'application/json, application/rss+xml;q=0.9' ],
		] );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) return null;
		$body = (string) wp_remote_retrieve_body( $res );
		return strlen( $body ) <= 2 * MB_IN_BYTES ? $body : null;
	}

	/** @return array|null Latest release per product, or null when the changelog can't be read. */
	private function fetch_releases(): ?array {
		$hub = $this->get( self::SITE . '/wp-json/wp/v2/pages?slug=changelog&_fields=id,link,content' );
		$hub = $hub ? json_decode( $hub, true ) : null;
		if ( ! is_array( $hub ) || empty( $hub[0]['content']['rendered'] ) ) return null;
		$releases = self::parse_hub( (string) $hub[0]['content']['rendered'] );
		if ( ! $releases ) return null;
		$parent = (int) ( $hub[0]['id'] ?? 0 );
		foreach ( $releases as $slug => $r ) {
			if ( ! $this->wanted( $slug ) ) continue;
			$page = $this->get( self::SITE . '/wp-json/wp/v2/pages?slug=' . rawurlencode( $slug ) . ( $parent ? '&parent=' . $parent : '' ) . '&_fields=content' );
			$page = $page ? json_decode( $page, true ) : null;
			if ( is_array( $page ) && ! empty( $page[0]['content']['rendered'] ) ) {
				$latest = self::parse_release( (string) $page[0]['content']['rendered'] );
				if ( $latest && $latest['version'] === $r['version'] ) $releases[ $slug ]['summary'] = $latest['summary'];
			}
		}
		return $releases;
	}

	private function wanted( string $slug ): bool {
		return 'reference-manager-for-wordpress' === $slug || ( 'author-box-citation-for-wordpress' === $slug && defined( 'CITEKIT_ABC_VERSION' ) );
	}

	/** @return array|null The latest posts, or null when the blog can't be read. */
	private function fetch_posts(): ?array {
		$json = $this->get( self::SITE . '/wp-json/wp/v2/posts?per_page=' . self::POSTS . '&orderby=date&order=desc&_fields=date_gmt,link,title' );
		if ( null !== $json ) {
			$posts = self::parse_posts( $json );
			if ( null !== $posts ) return $posts;
		}
		$rss = $this->get( self::SITE . '/feed/' );
		return null !== $rss ? self::parse_rss( $rss ) : null;
	}

	/* ------------------------------------------------------------ Parsing */

	/** Only https links on citekit.com are shown or fetched. */
	public static function trusted_url( string $url ): bool {
		$p = wp_parse_url( $url );
		if ( ! is_array( $p ) || ( $p['scheme'] ?? '' ) !== 'https' || isset( $p['user'] ) || isset( $p['pass'] ) || isset( $p['port'] ) ) return false;
		$host = strtolower( (string) ( $p['host'] ?? '' ) );
		return 'citekit.com' === $host || 'www.citekit.com' === $host;
	}

	private static function text( string $html ): string {
		$t = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $t ) );
	}

	/** Posts from the REST API: newest first, five at most, published posts only. */
	public static function parse_posts( string $json ): ?array {
		$items = json_decode( $json, true );
		if ( ! is_array( $items ) || ( $items && ! isset( $items[0] ) ) ) return null;
		$out = [];
		foreach ( $items as $it ) {
			if ( ! is_array( $it ) ) continue;
			$url   = (string) ( $it['link'] ?? '' );
			$title = self::text( (string) ( $it['title']['rendered'] ?? '' ) );
			$time  = strtotime( (string) ( $it['date_gmt'] ?? '' ) . ' UTC' );
			if ( '' === $title || ! self::trusted_url( $url ) || ! $time ) continue;
			$out[] = [ 'title' => $title, 'url' => $url, 'time' => (int) $time ];
		}
		usort( $out, static fn( $a, $b ) => $b['time'] <=> $a['time'] );
		return array_slice( $out, 0, self::POSTS );
	}

	/** Posts from the RSS feed, used when the REST API can't be read. */
	public static function parse_rss( string $xml ): ?array {
		if ( ! function_exists( 'simplexml_load_string' ) ) return null;
		$prev = libxml_use_internal_errors( true );
		$doc  = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
		libxml_use_internal_errors( $prev );
		if ( ! $doc || ! isset( $doc->channel ) ) return null;
		$out = [];
		foreach ( $doc->channel->item as $it ) {
			$url   = trim( (string) $it->link );
			$title = self::text( (string) $it->title );
			$time  = strtotime( (string) $it->pubDate );
			if ( '' === $title || ! self::trusted_url( $url ) || ! $time ) continue;
			$out[] = [ 'title' => $title, 'url' => $url, 'time' => (int) $time ];
		}
		usort( $out, static fn( $a, $b ) => $b['time'] <=> $a['time'] );
		return array_slice( $out, 0, self::POSTS );
	}

	/**
	 * The changelog hub: one entry per product, each linking to its changelog page with
	 * "Latest 4.4.8 · Oct 28 2026" beside it.
	 *
	 * @return array<string, array{product:string, version:string, date:string, url:string, summary:string}>
	 */
	public static function parse_hub( string $html ): array {
		$out = [];
		if ( ! preg_match_all( '#<li[^>]*class="[^"]*\bck-archive__item\b[^"]*"[^>]*>(.*?)</li>#is', $html, $items ) ) return $out;
		foreach ( $items[1] as $item ) {
			if ( ! preg_match( '#<a[^>]*href="([^"]+)"#i', $item, $a ) ) continue;
			$href = html_entity_decode( $a[1], ENT_QUOTES, 'UTF-8' );
			$url  = 0 === strpos( $href, '/' ) ? self::SITE . $href : $href;
			$slug = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
			if ( ! isset( self::PRODUCTS[ $slug ] ) || ! self::trusted_url( $url ) ) continue;
			if ( ! preg_match( '#class="[^"]*\bck-archive__meta\b[^"]*"[^>]*>(.*?)</#is', $item, $m ) ) continue;
			$meta = self::text( $m[1] );
			if ( ! preg_match( '/(\d+(?:\.\d+){1,3})\s*(?:[·•|\-–]\s*(.+))?$/u', $meta, $v ) ) continue;
			$out[ $slug ] = [
				'product' => self::PRODUCTS[ $slug ],
				'version' => $v[1],
				'date'    => trim( (string) ( $v[2] ?? '' ) ),
				'url'     => $url,
				'summary' => '',
			];
		}
		return $out;
	}

	/**
	 * The newest release on a product's changelog page and a summary of it in the page's own
	 * words: the sentence in the introduction that names that version, or else the opening
	 * sentences of its first entries.
	 */
	public static function parse_release( string $html ): ?array {
		if ( ! preg_match( '#<article[^>]*class="[^"]*\bck-release\b[^"]*"[^>]*>(.*?)</article>#is', $html, $art ) ) return null;
		if ( ! preg_match( '#class="[^"]*\bck-release__version\b[^"]*"[^>]*>\s*([\d.]+)#i', $art[1], $ver ) ) return null;
		$version = $ver[1];

		$summary = '';
		if ( preg_match( '#<section[^>]*class="[^"]*\bck-intro\b[^"]*"[^>]*>(.*?)</section>#is', $html, $intro )
			&& preg_match_all( '#<p[^>]*>(.*?)</p>#is', $intro[1], $ps ) ) {
			foreach ( $ps[1] as $p ) {
				$t = self::text( $p );
				$at = strpos( $t, $version );
				if ( false === $at ) continue;
				foreach ( self::sentences( $t ) as $sentence ) {
					if ( false !== strpos( $sentence, $version ) ) { $summary = $sentence; break; }
				}
				break;
			}
		}
		if ( '' === $summary ) {
			preg_match_all( '#<li[^>]*>(.*?)</li>#is', $art[1], $lis );
			$parts = [];
			foreach ( $lis[1] as $li ) {
				$t = (string) preg_replace( '/^(New|Changed|Improved|Fixed|Removed|Security):\s*/i', '', self::text( $li ) );
				$first = self::sentences( $t )[0] ?? '';
				if ( '' !== $first ) $parts[] = $first;
				if ( count( $parts ) === 2 ) break;
			}
			$summary = implode( ' ', $parts );
		}
		// The version is shown beside the summary, so "The latest version, 4.5.0, adds …" becomes "Adds …".
		$summary = (string) preg_replace( '/^(?:the\s+)?latest(?:\s+version)?,?\s*v?' . preg_quote( $version, '/' ) . ',?\s*/iu', '', $summary );
		$summary = (string) preg_replace( '/^(?:version\s+)?v?' . preg_quote( $version, '/' ) . ',?\s*/iu', '', $summary );
		if ( '' !== $summary ) $summary = mb_strtoupper( mb_substr( $summary, 0, 1 ) ) . mb_substr( $summary, 1 );
		return [ 'version' => $version, 'summary' => self::clip( $summary, 180 ) ];
	}

	/** Splits text into sentences without breaking version numbers or abbreviations like "e.g.". */
	private static function sentences( string $t ): array {
		$parts = preg_split( '/(?<=[.!?])\s+(?=[A-Z0-9"“(])/u', trim( $t ) );
		$out   = [];
		$carry = '';
		foreach ( (array) $parts as $p ) {
			$p = $carry . $p;
			if ( mb_strlen( $p ) < 12 || preg_match( '/\b(e\.g|i\.e|etc|vs)\.$/i', $p ) ) { $carry = $p . ' '; continue; }
			$out[] = $p;
			$carry = '';
		}
		if ( '' !== trim( $carry ) ) $out[] = trim( $carry );
		return $out;
	}

	private static function clip( string $t, int $max ): string {
		if ( mb_strlen( $t ) <= $max ) return $t;
		$cut   = mb_substr( $t, 0, $max - 1 );
		$comma = mb_strrpos( $cut, ', ' );
		$sp    = mb_strrpos( $cut, ' ' );
		// End at a clause where one is close enough, otherwise at a word.
		if ( false !== $comma && $comma > $max * 0.4 ) {
			$cut = mb_substr( $cut, 0, $comma );
		} elseif ( false !== $sp && $sp > $max * 0.6 ) {
			$cut = mb_substr( $cut, 0, $sp );
		}
		return rtrim( $cut, " ,;:" ) . '…';
	}
}
