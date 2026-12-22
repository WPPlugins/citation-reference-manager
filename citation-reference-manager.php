<?php

/**
 * Plugin Name:       Reference Manager with Footnotes, Citations, Bibliographies, Tooltips and Glossary
 * Plugin URI:        https://citekit.com
 * Description:       Manage references, sources, and glossary terms in one place, with inline citations, footnotes, tooltip notes, and auto-generated bibliographies (APA, MLA, Chicago, Harvard, IEEE, Vancouver, AMA, Nature, Web-Native).
 * Version:           4.7.1
 * Author:            writerspress
 * Author URI:        https://profiles.wordpress.org/writerspress/
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Text Domain:       citation-reference-manager
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( function_exists( 'crm_fs' ) ) {
    crm_fs()->set_basename( false, __FILE__ );
} else {
    if ( !function_exists( 'crm_fs' ) ) {
        function crm_fs() {
            global $crm_fs;
            if ( !isset( $crm_fs ) ) {
                require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
                $crm_fs = fs_dynamic_init( array(
                    'id'               => '37176',
                    'slug'             => 'citation-reference-manager',
                    'premium_slug'     => 'wordpress-reference-manager',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_dd95f05c50f1ff2f6a3cf92104881',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'trial'            => array(
                        'days'               => 14,
                        'is_require_payment' => true,
                    ),
                    'has_affiliation'  => 'all',
                    'menu'             => array(
                        'slug'        => 'citekit-library',
                        'first-path'  => 'admin.php?page=citekit-getting-started',
                        'account'     => false,
                        'contact'     => false,
                        'support'     => false,
                        'pricing'     => false,
                        'affiliation' => true,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $crm_fs;
        }

        crm_fs();
        add_filter( 'fs_show_affiliate_program_notice_citation-reference-manager', '__return_false' );
        add_filter( 'fs_show_trial_citation-reference-manager', '__return_false' );
        add_filter( 'fs_show_customizer_upsell_citation-reference-manager', '__return_false' );
        add_filter( 'fs_show_deactivation_feedback_form_citation-reference-manager', '__return_false' );
        do_action( 'crm_fs_loaded' );
        require_once __DIR__ . '/includes/ck-affiliate-program.php';
    }
    crm_fs()->add_action( 'after_uninstall', 'citekit_fs_uninstall_cleanup' );
    function citekit_fs_uninstall_cleanup() {
        global $wpdb;
        if ( get_option( 'citekit_delete_on_uninstall' ) === '1' ) {
            $table = $wpdb->prefix . 'citekit_citations';
            foreach ( [
                'citekit_citations',
                'citekit_glossary',
                'citekit_glossaries',
                'citekit_glossary_slugs',
                'citekit_glossary_usage',
                'citekit_ref_aliases',
                'citekit_ref_links'
            ] as $ck_table ) {
                $wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}{$ck_table}`" );
                // phpcs:ignore
            }
            delete_option( 'citekit_glossary_sets' );
            delete_option( 'citekit_reference_sets' );
            delete_option( 'citekit_reference_tags' );
            delete_option( 'citekit_glossary_slug_history' );
            unset($table);
        }
        delete_option( 'citekit_ext_connections' );
        delete_option( 'citekit_ext_db_version' );
        // Credentials and submission tracking never survive uninstall. Publications remain normal WordPress posts.
        $wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}citekit_pub_keys`" );
        $wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}citekit_pub_requests`" );
        $wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}citekit_pub_chunks`" );
        wp_clear_scheduled_hook( 'citekit_pub_cleanup_chunks' );
        delete_option( 'citekit_pub_db_version' );
        delete_metadata(
            'post',
            0,
            '_citekit_publication_request',
            '',
            true
        );
        delete_metadata(
            'user',
            0,
            '_citekit_ext_new_code',
            '',
            true
        );
        delete_metadata(
            'user',
            0,
            'citekit_hide_cta_card',
            '',
            true
        );
        delete_option( 'citekit_glossary_db_version' );
        delete_option( 'citekit_glossary_schema' );
        delete_option( 'citekit_glossary_page' );
        foreach ( [
            'citekit_schemas',
            'citekit_schema_default',
            'citekit_schema_by_type',
            'citekit_schemas_enabled',
            'citekit_schema_intext'
        ] as $ck_opt ) {
            delete_option( $ck_opt );
        }
        delete_metadata(
            'post',
            0,
            '_citekit_custom_style',
            '',
            true
        );
        delete_option( 'citekit_db_version' );
        delete_option( 'citekit_news_cache' );
        delete_transient( 'citekit_news_fresh' );
        delete_option( 'citekit_count_snapshot' );
        // Which posts cite which references: rebuilt from the posts on reinstall, so always removed.
        $wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}citekit_citation_usage`" );
        // phpcs:ignore
        delete_option( 'citekit_usage_index' );
        wp_clear_scheduled_hook( 'citekit_usage_index_batch' );
        wp_clear_scheduled_hook( 'citekit_usage_index_daily' );
        delete_option( 'citekit_setup_steps' );
        delete_option( 'citekit_modules' );
        delete_option( 'citekit_modules_choice_pending' );
        delete_option( 'citekit_bib_style' );
        delete_option( 'citekit_style_default_checked' );
        delete_option( 'citekit_bib_title' );
        delete_option( 'citekit_delete_on_uninstall' );
        delete_option( 'citekit_default_open' );
        delete_option( 'citekit_compat_efn' );
        delete_option( 'citekit_compat_fme' );
        delete_option( 'citekit_compat_fnp' );
        delete_option( 'citekit_syntax_autoconvert' );
        delete_option( 'citekit_show_badge' );
        delete_option( 'citekit_show_badge_link' );
        delete_option( 'citekit_badge_affiliate_url' );
        delete_option( 'citekit_cite_tag_repair' );
        delete_option( 'citekit_cap_grandfathered' );
        delete_option( 'citekit_role_caps' );
        // More styles: the site key, chosen style and stored renders.
        require_once __DIR__ . '/includes/class-citekit-citator.php';
        CiteKit_Citator::uninstall();
        foreach ( [
            'citekit_cpt_enabled',
            'citekit_owner_column',
            'citekit_sync',
            'citekit_sync_site_uuid',
            'citekit_glossary_default_set_done',
            'citekit_glossary_rewrite_sig',
            'citekit_glossary_usage_db_version',
            'citekit_glossary_usage_indexed_at',
            'citekit_glossary_autolink',
            'citekit_glossary_autolink_case',
            'citekit_glossary_autolink_elements',
            'citekit_glossary_autolink_exclude',
            'citekit_glossary_autolink_limit',
            'citekit_glossary_autolink_post_types'
        ] as $ck_option ) {
            delete_option( $ck_option );
        }
        wp_clear_scheduled_hook( 'citekit_glossary_usage_rebuild' );
        wp_clear_scheduled_hook( 'citekit_glossary_sync_run' );
    }

    if ( !function_exists( 'citekit_license_active' ) ) {
        function citekit_license_active() {
            return function_exists( 'crm_fs' ) && (bool) crm_fs()->can_use_premium_code__premium_only();
        }

    }
    add_filter( 'citekit_is_premium', 'citekit_license_active' );
    add_filter( 'citekit_sync_enabled', 'citekit_license_active' );
    require_once __DIR__ . '/includes/class-citekit-ai-help.php';
    require_once __DIR__ . '/includes/trait-citekit-formatting.php';
    require_once __DIR__ . '/includes/class-citekit-modules.php';
    require_once __DIR__ . '/includes/class-citekit-roles.php';
    final class CiteKit_Manager {
        use CiteKit_Formatting;
        private const TABLE = 'citekit_citations';

        const FREE_REF_CAP = 500;

        private const STYLES = [
            'apa',
            'mla',
            'chicago-ad',
            'chicago-nb',
            'harvard',
            'ieee',
            'vancouver',
            'ama',
            'nature',
            'web-native'
        ];

        private const META_STYLE = '_citekit_style';

        private const SOURCE_TYPES = [
            'webpage',
            'journal-article',
            'book',
            'chapter',
            'report',
            'news',
            'thesis',
            'ai',
            'dataset',
            'standard',
            'video',
            'social',
            'wiki',
            'code',
            'film',
            'tv-episode',
            'podcast-episode',
            'music',
            'audiobook'
        ];

        private const DEFAULT_STYLE = 'web-native';

        /** The default before 4.4.4, kept by sites that were already running and never chose a style. */
        private const LEGACY_DEFAULT_STYLE = 'apa';

        /** Left where a citation isn't published, so the space before it can be removed with it. */
        private const HIDDEN_CITE = '<!--ck-cite-hidden-->';

        /** Styles that cite by author and date in the text and list sources alphabetically. */
        private const AUTHOR_DATE_STYLES = [
            'apa',
            'mla',
            'harvard',
            'chicago-ad'
        ];

        private const STYLE_HEADINGS = [
            'web-native' => 'Sources',
            'apa'        => 'References',
            'mla'        => 'Works Cited',
            'chicago-ad' => 'References',
            'chicago-nb' => 'Bibliography',
            'harvard'    => 'Reference list',
            'ieee'       => 'References',
            'vancouver'  => 'References',
            'ama'        => 'References',
            'nature'     => 'References',
        ];

        private string $url;

        private string $dir;

        private static ?self $instance = null;

        private array $footnotes = [];

        /** Footnote anchor ids: the first post on a page keeps fn-1; others, and repeat renders, get a prefix. */
        private array $fn_prefix = [];

        private array $fn_renders = [];

        private array $fn_repeats = [];

        private int $fn_first = 0;

        /** Posts whose content is being shown, innermost last: footnotes are numbered when each one finishes. */
        private array $fn_stack = [];

        private array $noted = [];

        /** More styles: the Citator render checked per post and style this page load, and citations used so far per post. */
        private array $citator_memo = [];

        private array $citator_seen = [];

        /** Render imported native-footnote citations within their existing note, not a nested marker. */
        private bool $publisher_note_context = false;

        public static function instance() : self {
            if ( self::$instance === null ) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct() {
            $this->url = plugin_dir_url( __FILE__ );
            $this->dir = plugin_dir_path( __FILE__ );
            add_action( 'init', [$this, 'register_front_assets'], 20 );
            add_action( 'wp_enqueue_scripts', [$this, 'enqueue_front'] );
            // Front-end assets load only where CiteKit output appears, however it was rendered.
            add_filter(
                'do_shortcode_tag',
                [$this, 'assets_for_shortcode'],
                10,
                2
            );
            add_filter(
                'render_block',
                [$this, 'assets_for_block'],
                10,
                2
            );
            add_filter( 'the_content', [$this, 'assets_for_content'], 999 );
            add_action( 'init', [$this, 'register_style_meta'] );
            add_filter( 'the_content', [$this, 'merge_author_date_cites'], 99 );
            add_action( 'admin_init', [$this, 'redirect_disabled_pricing'] );
            add_action( 'admin_enqueue_scripts', [$this, 'enqueue_admin'] );
            add_action( 'admin_enqueue_scripts', static function ( $hook ) {
                if ( in_array( $hook, ['post.php', 'post-new.php'], true ) || strpos( $hook, 'citekit-' ) !== false ) {
                    CiteKit_AI_Help::enqueue();
                }
            }, 5 );
            add_filter( 'admin_body_class', [$this, 'admin_body_class'] );
            add_filter( 'admin_footer_text', [$this, 'filter_admin_footer_text'], 20 );
            register_activation_hook( __FILE__, [$this, 'activate'] );
            add_action( 'admin_init', ['CiteKit_Modules', 'maybe_migrate'], 1 );
            add_action( 'citekit_module_enabled', [$this, 'on_module_enabled'] );
            // Library upkeep, save-time processing and Library requests: only while References is on.
            if ( CiteKit_Modules::on( 'references' ) ) {
                require_once __DIR__ . '/includes/class-citekit-usage-index.php';
                $this->usage = new CiteKit_Usage_Index(fn( string $html ): array => $this->ids_cited_in( $html ));
                add_action(
                    'post_updated',
                    [$this, 'index_post_updated'],
                    1,
                    3
                );
                add_action(
                    'save_post',
                    [$this, 'index_saved_post'],
                    2,
                    2
                );
                add_action( 'save_post', [$this, 'end_post_save'], 999 );
                add_action( 'deleted_post', [$this, 'index_deleted_post'], 5 );
                add_action( 'citekit_usage_index_ready', [$this, 'forget_counts'] );
                add_action( 'init', [$this, 'maybe_add_owner_column'], 5 );
                add_action(
                    'deleted_user',
                    [$this, 'reassign_reference_owner'],
                    10,
                    2
                );
                add_action(
                    'save_post',
                    [$this, 'process_post'],
                    10,
                    3
                );
                add_action( 'admin_init', [$this, 'maybe_repair_cite_tags'], 20 );
                add_action(
                    'post_updated',
                    [$this, 'on_post_updated'],
                    10,
                    3
                );
                add_action( 'add_meta_boxes', [$this, 'add_meta_box'] );
                add_action( 'save_post', [$this, 'save_meta_box'], 50 );
                add_action( 'wp_ajax_citekit_check_citation_id', [$this, 'ajax_check_citation_id'] );
                add_action( 'delete_post', [$this, 'remember_citations'] );
                add_action( 'trash_post', [$this, 'remember_citations'] );
                add_action( 'deleted_post', [$this, 'on_post_deleted'] );
                add_action( 'trashed_post', [$this, 'on_post_trashed'] );
                add_action( 'untrash_post', [$this, 'on_post_untrashed'] );
                add_action( 'save_post', [$this, 'maybe_forget_counts'], 1 );
                add_action( 'trashed_post', [$this, 'maybe_forget_counts'], 1 );
                add_action( 'untrashed_post', [$this, 'maybe_forget_counts'], 1 );
                add_action( 'deleted_post', [$this, 'maybe_forget_counts'], 1 );
                add_action(
                    'transition_post_status',
                    [$this, 'forget_counts_on_status'],
                    10,
                    3
                );
                add_action( 'wp_ajax_citekit_used_in', [$this, 'ajax_used_in'] );
                add_action( 'wp_ajax_citekit_cleanup_unused', [$this, 'ajax_cleanup_unused'] );
                add_action( 'wp_ajax_citekit_check_links_run', [$this, 'ajax_check_links_run'] );
                add_action( 'wp_ajax_citekit_add_reference', [$this, 'ajax_add_reference'] );
                add_action( 'wp_ajax_citekit_delete_reference', [$this, 'ajax_delete_reference'] );
                add_action( 'wp_ajax_citekit_remove_from_post', [$this, 'ajax_remove_from_post'] );
                add_action( 'wp_ajax_citekit_check_links_batch', [$this, 'ajax_check_links_batch'] );
                add_action( 'wp_ajax_citekit_recalculate_counts', [$this, 'ajax_recalculate_counts'] );
                add_action( 'wp_ajax_citekit_lib_reference', [$this, 'ajax_lib_reference'] );
                add_action( 'admin_post_citekit_create_example_post', [$this, 'create_example_post'] );
                add_action( 'wp_ajax_citekit_save_citation', [$this, 'ajax_save_citation'] );
            }
            add_action( 'admin_menu', [$this, 'add_library_menu'] );
            add_action( 'admin_menu', [$this, 'order_library_menu'], 999 );
            add_action( 'admin_init', [$this, 'register_settings'] );
            add_action( 'admin_init', [$this, 'maybe_upgrade_db'] );
            add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [$this, 'plugin_action_links'] );
            add_shortcode( 'cite', [$this, 'sc_cite'] );
            add_shortcode( 'tooltip', [$this, 'sc_tooltip'] );
            add_shortcode( 'footnote', [$this, 'sc_footnote'] );
            add_filter( 'query', [$this, 'watch_ref_writes'] );
            add_filter( 'the_content', [$this, 'group_adjacent_cites'], 8 );
            add_filter( 'the_content', [$this, 'reset_notes_for_render'], 1 );
            // After every shortcode and block, so notes in tables and other embedded content count too.
            add_filter( 'the_content', [$this, 'finish_footnotes'], 98 );
            add_shortcode( 'citekit_footnote', [$this, 'sc_footnote'] );
            add_shortcode( 'footnotes', [$this, 'sc_footnotes'] );
            add_shortcode( 'bibliography', [$this, 'sc_bibliography'] );
        }

        public function source_type_labels() : array {
            return [
                'webpage'         => __( 'Web page', 'citation-reference-manager' ),
                'journal-article' => __( 'Journal article', 'citation-reference-manager' ),
                'book'            => __( 'Book', 'citation-reference-manager' ),
                'chapter'         => __( 'Book chapter', 'citation-reference-manager' ),
                'report'          => __( 'Report', 'citation-reference-manager' ),
                'news'            => __( 'News article', 'citation-reference-manager' ),
                'thesis'          => __( 'Thesis', 'citation-reference-manager' ),
                'ai'              => __( 'AI / LLM', 'citation-reference-manager' ),
                'video'           => __( 'Video', 'citation-reference-manager' ),
                'social'          => __( 'Social post', 'citation-reference-manager' ),
                'wiki'            => __( 'Wiki article', 'citation-reference-manager' ),
                'code'            => __( 'Code repository', 'citation-reference-manager' ),
                'dataset'         => __( 'Dataset', 'citation-reference-manager' ),
                'standard'        => __( 'Standard', 'citation-reference-manager' ),
                'film'            => __( 'Film', 'citation-reference-manager' ),
                'tv-episode'      => __( 'TV episode', 'citation-reference-manager' ),
                'podcast-episode' => __( 'Podcast episode', 'citation-reference-manager' ),
                'music'           => __( 'Music recording', 'citation-reference-manager' ),
                'audiobook'       => __( 'Audiobook', 'citation-reference-manager' ),
            ];
        }

        /** Contributor roles beyond author and editor, with their form labels. */
        public function role_labels() : array {
            return [
                'director'  => __( 'Director(s)', 'citation-reference-manager' ),
                'writer'    => __( 'Writer(s)', 'citation-reference-manager' ),
                'producer'  => __( 'Producer(s)', 'citation-reference-manager' ),
                'performer' => __( 'Performer(s)', 'citation-reference-manager' ),
                'host'      => __( 'Host(s)', 'citation-reference-manager' ),
                'narrator'  => __( 'Narrator(s)', 'citation-reference-manager' ),
                'composer'  => __( 'Composer(s)', 'citation-reference-manager' ),
            ];
        }

        /** Labels that shared fields take for particular source types (a TV episode's "Number" is its episode). */
        public function field_labels_by_type() : array {
            return [
                'tv-episode'      => [
                    'journal'   => __( 'Series', 'citation-reference-manager' ),
                    'volume'    => __( 'Season', 'citation-reference-manager' ),
                    'number'    => __( 'Episode', 'citation-reference-manager' ),
                    'publisher' => __( 'Network or studio', 'citation-reference-manager' ),
                ],
                'podcast-episode' => [
                    'journal'   => __( 'Podcast', 'citation-reference-manager' ),
                    'number'    => __( 'Episode', 'citation-reference-manager' ),
                    'publisher' => __( 'Publisher or network', 'citation-reference-manager' ),
                ],
                'music'           => [
                    'journal'   => __( 'Album', 'citation-reference-manager' ),
                    'publisher' => __( 'Label', 'citation-reference-manager' ),
                ],
                'film'            => [
                    'publisher' => __( 'Studio or distributor', 'citation-reference-manager' ),
                ],
                'audiobook'       => [
                    'genre' => __( 'Format', 'citation-reference-manager' ),
                ],
                'video'           => [
                    'journal' => __( 'Platform', 'citation-reference-manager' ),
                ],
                'social'          => [
                    'journal' => __( 'Platform', 'citation-reference-manager' ),
                    'number'  => __( 'Post id', 'citation-reference-manager' ),
                ],
                'wiki'            => [
                    'journal' => __( 'Wiki', 'citation-reference-manager' ),
                    'version' => __( 'Revision', 'citation-reference-manager' ),
                ],
                'code'            => [
                    'journal' => __( 'Platform', 'citation-reference-manager' ),
                ],
                'chapter'         => [
                    'journal' => __( 'Book title', 'citation-reference-manager' ),
                ],
            ];
        }

        public function source_type_fields() : array {
            return [
                'webpage'         => [],
                'journal-article' => [
                    'journal',
                    'journal_abbrev',
                    'volume',
                    'issue',
                    'pages',
                    'doi',
                    'pmid'
                ],
                'book'            => [
                    'editor',
                    'publisher',
                    'place',
                    'edition'
                ],
                'chapter'         => [
                    'editor',
                    'journal',
                    'publisher',
                    'place',
                    'pages',
                    'edition'
                ],
                'report'          => ['publisher', 'place'],
                'news'            => ['journal'],
                'thesis'          => ['publisher', 'place'],
                'ai'              => ['model', 'prompt', 'accessed'],
                'video'           => ['journal', 'genre', 'accessed'],
                'social'          => ['journal', 'number', 'accessed'],
                'wiki'            => ['journal', 'version', 'accessed'],
                'code'            => [
                    'journal',
                    'version',
                    'doi',
                    'accessed'
                ],
                'dataset'         => ['publisher', 'version', 'doi'],
                'standard'        => ['publisher', 'number'],
                'film'            => [
                    'director',
                    'writer',
                    'producer',
                    'performer',
                    'publisher',
                    'accessed'
                ],
                'tv-episode'      => [
                    'journal',
                    'volume',
                    'number',
                    'director',
                    'writer',
                    'producer',
                    'publisher',
                    'accessed'
                ],
                'podcast-episode' => [
                    'journal',
                    'number',
                    'host',
                    'producer',
                    'publisher',
                    'accessed'
                ],
                'music'           => [
                    'journal',
                    'performer',
                    'composer',
                    'producer',
                    'publisher',
                    'accessed'
                ],
                'audiobook'       => [
                    'narrator',
                    'publisher',
                    'place',
                    'edition',
                    'genre'
                ],
            ];
        }

        public function add_source_config() : array {
            return [
                'ajax_url'          => admin_url( 'admin-ajax.php' ),
                'lookup_nonce'      => wp_create_nonce( CiteKit_Lookup::NONCE ),
                'box_nonce'         => wp_create_nonce( 'citekit_box_nonce' ),
                'premium'           => self::licensed(),
                'sourceTypeLabels'  => $this->source_type_labels(),
                'sourceTypeFields'  => $this->source_type_fields(),
                'roleLabels'        => $this->role_labels(),
                'fieldLabelsByType' => $this->field_labels_by_type(),
            ];
        }

        public function insert_imported_reference( array $data ) : string {
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            if ( $this->free_cap_reached() ) {
                return '';
            }
            $uuid = ( !empty( $data['uuid'] ) ? sanitize_text_field( (string) $data['uuid'] ) : wp_generate_uuid4() );
            $type = (string) ($data['source_type'] ?? 'webpage');
            if ( !in_array( $type, self::SOURCE_TYPES, true ) ) {
                $type = 'webpage';
            }
            $cols = [
                'author',
                'title',
                'year',
                'url',
                'journal',
                'journal_abbrev',
                'volume',
                'issue',
                'pages',
                'publisher',
                'place',
                'editor',
                'creators',
                'edition',
                'doi',
                'model',
                'prompt',
                'accessed',
                'issued',
                'number',
                'genre',
                'version',
                'isbn',
                'issn',
                'pmid',
                'language',
                'note'
            ];
            $row = [
                'uuid'        => $uuid,
                'source_type' => $type,
            ];
            foreach ( $cols as $c ) {
                $row[$c] = ( isset( $data[$c] ) ? (string) $data[$c] : '' );
            }
            if ( $row['creators'] === '' ) {
                unset($row['creators']);
            }
            $row = self::sanitize_reference_row( $row );
            if ( $this->owner_column() ) {
                $row['created_by'] = get_current_user_id();
            }
            $ok = $wpdb->insert( $t, $row );
            if ( $ok === false ) {
                return '';
            }
            do_action( 'citekit_ref_changed', $uuid );
            return $uuid;
        }

        public function refresh_reference_usage( string $uuid ) : void {
            $this->update_post_count( $uuid );
        }

        public function source_types_public() : array {
            return self::SOURCE_TYPES;
        }

        public function plugin_action_links( array $links ) : array {
            $custom = ['<a href="' . admin_url( 'admin.php?page=citekit-getting-started' ) . '">Getting Started</a>', '<a href="' . admin_url( 'admin.php?page=citekit-settings' ) . '">Settings</a>', '<a href="' . admin_url( 'admin.php?page=citekit-modules' ) . '">Modules</a>'];
            return array_merge( $custom, $links );
        }

        private const DB_VERSION = '4.5.0';

        public const VERSION = '4.7.1';

        public function activate() : void {
            CiteKit_Modules::on_activate( $this->has_existing_references() );
            $this->maybe_upgrade_db();
            // Posts may have changed while CiteKit was inactive.
            if ( $this->usage ) {
                $this->usage->maybe_install();
            }
            if ( $this->usage && $this->usage->ready() ) {
                $this->usage->restart();
            }
        }

        /** Posts may have gained or lost citations while References was off, so the counts start fresh. */
        public function on_module_enabled( string $id ) : void {
            if ( 'references' !== $id ) {
                return;
            }
            delete_option( self::COUNTS_OPTION );
            if ( $this->usage ) {
                $this->usage->maybe_install();
                $this->usage->restart();
            }
            $this->recalculate_all_post_counts();
        }

        public function maybe_upgrade_db() : void {
            $this->keep_existing_default_style();
            $this->maybe_grandfather_cap();
            if ( get_option( 'citekit_db_version' ) === self::DB_VERSION ) {
                return;
            }
            $this->create_table();
            update_option( 'citekit_db_version', self::DB_VERSION );
            $this->recalculate_all_post_counts();
            $this->backfill_creators();
        }

        /**
         * Web-Native is the default for new sites only. A site that was already running CiteKit
         * without choosing a style keeps APA, the style it has been publishing with.
         */
        /** Whether CiteKit was already in use here: an earlier version's data, or references kept after an uninstall. */
        private ?bool $has_existing_refs = null;

        private function has_existing_references() : bool {
            if ( get_option( 'citekit_db_version' ) !== false ) {
                return true;
            }
            if ( $this->has_existing_refs !== null ) {
                return $this->has_existing_refs;
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            if ( !$wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
                return $this->has_existing_refs = false;
            }
            return $this->has_existing_refs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}`" ) > 0;
        }

        private function keep_existing_default_style() : void {
            if ( get_option( 'citekit_style_default_checked' ) ) {
                return;
            }
            if ( (string) get_option( 'citekit_bib_style', '' ) === '' && $this->has_existing_references() ) {
                update_option( 'citekit_bib_style', self::LEGACY_DEFAULT_STYLE );
            }
            update_option( 'citekit_style_default_checked', '1' );
        }

        private function backfill_creators() : void {
            if ( !class_exists( 'CiteKit_Reference_Schema' ) ) {
                return;
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$t}`" );
            if ( !is_array( $cols ) || !in_array( 'creators', $cols, true ) ) {
                return;
            }
            $batch = 200;
            for ($guard = 0; $guard < 500; $guard++) {
                $rows = $wpdb->get_results( $wpdb->prepare( "SELECT uuid, author, editor FROM `{$t}`\n\t\t\t\t WHERE creators IS NULL OR creators = ''\n\t\t\t\t LIMIT %d", $batch ), ARRAY_A );
                if ( !$rows ) {
                    return;
                }
                foreach ( $rows as $row ) {
                    $json = CiteKit_Reference_Schema::rebuild_creators( (string) ($row['author'] ?? ''), (string) ($row['editor'] ?? ''), '' );
                    $wpdb->update( $t, [
                        'creators' => ( $json !== '' ? $json : '[]' ),
                    ], [
                        'uuid' => $row['uuid'],
                    ] );
                }
                if ( count( $rows ) < $batch ) {
                    return;
                }
            }
        }

        private function maybe_grandfather_cap() : void {
            if ( false !== get_option( 'citekit_cap_grandfathered', false ) ) {
                return;
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) );
            $total = ( $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}`" ) : 0 );
            update_option( 'citekit_cap_grandfathered', ( $total > self::FREE_REF_CAP ? '1' : '0' ) );
        }

        private function free_cap_reached() : bool {
            if ( (bool) apply_filters( 'citekit_is_premium', false ) ) {
                return false;
            }
            if ( '1' === get_option( 'citekit_cap_grandfathered' ) ) {
                return false;
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}`" ) >= self::FREE_REF_CAP;
        }

        public function create_table() : void {
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $sql = "CREATE TABLE `{$t}` (\n\t\t\tuuid            VARCHAR(150)  NOT NULL,\n\t\t\tsource_type     VARCHAR(32)   NOT NULL DEFAULT 'webpage',\n\t\t\tauthor          VARCHAR(255)  DEFAULT '',\n\t\t\ttitle           TEXT,\n\t\t\tyear            VARCHAR(10)   DEFAULT '',\n\t\t\turl             TEXT,\n\t\t\tlink_status     VARCHAR(10)   DEFAULT '',\n\t\t\tlink_checked_at DATETIME      DEFAULT NULL,\n\t\t\tpost_count      SMALLINT      NOT NULL DEFAULT 0,\n\t\t\tjournal         VARCHAR(500)  DEFAULT NULL,\n\t\t\tjournal_abbrev  VARCHAR(500)  DEFAULT NULL,\n\t\t\tvolume          VARCHAR(50)   DEFAULT NULL,\n\t\t\tissue           VARCHAR(50)   DEFAULT NULL,\n\t\t\tpages           VARCHAR(50)   DEFAULT NULL,\n\t\t\tpublisher       VARCHAR(500)  DEFAULT NULL,\n\t\t\tplace           VARCHAR(255)  DEFAULT NULL,\n\t\t\teditor          VARCHAR(500)  DEFAULT NULL,\n\t\t\tcreators        LONGTEXT      DEFAULT NULL,\n\t\t\tedition         VARCHAR(50)   DEFAULT NULL,\n\t\t\tdoi             VARCHAR(255)  DEFAULT NULL,\n\t\t\tmodel           VARCHAR(255)  DEFAULT NULL,\n\t\t\tprompt          TEXT,\n\t\t\taccessed        VARCHAR(32)   DEFAULT NULL,\n\t\t\tissued          VARCHAR(32)   DEFAULT NULL,\n\t\t\tnumber          VARCHAR(100)  DEFAULT NULL,\n\t\t\tgenre           VARCHAR(160)  DEFAULT NULL,\n\t\t\tversion         VARCHAR(100)  DEFAULT NULL,\n\t\t\tisbn            VARCHAR(20)   DEFAULT NULL,\n\t\t\tissn            VARCHAR(20)   DEFAULT NULL,\n\t\t\tpmid            VARCHAR(20)   DEFAULT NULL,\n\t\t\tlanguage        VARCHAR(20)   DEFAULT NULL,\n\t\t\tnote            TEXT,\n\t\t\ttags            TEXT,\n\t\t\tcreated_by      BIGINT UNSIGNED NOT NULL DEFAULT 0,\n\t\t\tPRIMARY KEY  (uuid)\n\t\t) {$wpdb->get_charset_collate()};";
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta( $sql );
            $table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) );
            if ( !$table_exists ) {
                return;
            }
            $cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$t}`" );
            $to_add = [
                'link_status'     => "VARCHAR(10) DEFAULT ''",
                'link_checked_at' => "DATETIME DEFAULT NULL",
                'post_count'      => "SMALLINT NOT NULL DEFAULT 0",
                'source_type'     => "VARCHAR(32) NOT NULL DEFAULT 'webpage'",
                'journal'         => "VARCHAR(500) DEFAULT NULL",
                'journal_abbrev'  => "VARCHAR(500) DEFAULT NULL",
                'volume'          => "VARCHAR(50) DEFAULT NULL",
                'issue'           => "VARCHAR(50) DEFAULT NULL",
                'pages'           => "VARCHAR(50) DEFAULT NULL",
                'publisher'       => "VARCHAR(500) DEFAULT NULL",
                'place'           => "VARCHAR(255) DEFAULT NULL",
                'editor'          => "VARCHAR(500) DEFAULT NULL",
                'edition'         => "VARCHAR(50) DEFAULT NULL",
                'doi'             => "VARCHAR(255) DEFAULT NULL",
                'model'           => "VARCHAR(255) DEFAULT NULL",
                'prompt'          => "TEXT",
                'accessed'        => "VARCHAR(32) DEFAULT NULL",
                'issued'          => "VARCHAR(32) DEFAULT NULL",
                'number'          => "VARCHAR(100) DEFAULT NULL",
                'genre'           => "VARCHAR(160) DEFAULT NULL",
                'version'         => "VARCHAR(100) DEFAULT NULL",
                'isbn'            => "VARCHAR(20) DEFAULT NULL",
                'issn'            => "VARCHAR(20) DEFAULT NULL",
                'pmid'            => "VARCHAR(20) DEFAULT NULL",
                'language'        => "VARCHAR(20) DEFAULT NULL",
                'note'            => "TEXT",
                'created_by'      => "BIGINT UNSIGNED NOT NULL DEFAULT 0",
            ];
            $needs_recount = false;
            foreach ( $to_add as $col => $def ) {
                if ( in_array( $col, $cols, true ) ) {
                    continue;
                }
                $wpdb->query( "ALTER TABLE `{$t}` ADD COLUMN `{$col}` {$def}" );
                if ( $col === 'post_count' ) {
                    $needs_recount = true;
                }
            }
            if ( $needs_recount ) {
                $row_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}`" );
                if ( $row_count > 0 ) {
                    $this->recalculate_all_post_counts();
                }
            }
        }

        /** References cited anywhere (any status, any public post type), from the last recount. */
        private array $cited_anywhere = [];

        /** Published posts, on post types CiteKit is enabled for, that cite at least one reference. */
        private int $published_citing = 0;

        /**
         * One pass over the posts that contain citations: creates entries for references cited on
         * enabled post types, counts how many published posts cite each reference, and notes every
         * reference cited anywhere so nothing still in use is offered for deletion.
         */
        private function recalculate_all_post_counts() : void {
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $enabled = $this->post_types();
            if ( $this->index_ready() ) {
                $live = "p.post_status NOT IN('trash','auto-draft','inherit') AND p.post_type IN({$this->post_types_in_sql()})";
                $on_sql = "'" . implode( "','", array_map( 'esc_sql', $enabled ) ) . "'";
                $pub_where = "p.post_status = 'publish' AND p.post_type IN({$on_sql})";
                $published = $this->usage->published_counts( $pub_where );
                $anywhere = array_fill_keys( array_keys( $this->usage->published_counts( $live ) ), true );
                $authors = $this->usage->cited_with_first_author( "p.post_status NOT IN('trash','auto-draft','inherit') AND p.post_type IN({$on_sql})" );
                $ids = $this->usage->posts( $live );
                $pub_posts = count( $this->usage->posts( $pub_where ) );
                $this->apply_post_counts(
                    $published,
                    $anywhere,
                    $authors,
                    $pub_posts,
                    $ids
                );
                return;
            }
            $ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->posts}\n\t\t\t  WHERE post_status NOT IN('trash','auto-draft','inherit')\n\t\t\t    AND post_type IN({$this->post_types_in_sql()})\n\t\t\t    AND ( post_content LIKE '%[cite %'\n\t\t\t       OR post_content LIKE '%ck-cite-token%'\n\t\t\t       OR post_content LIKE '%\"citationId\":%' )" ) );
            $published = [];
            $anywhere = [];
            $authors = [];
            $pub_posts = 0;
            foreach ( array_chunk( $ids, 200 ) as $chunk ) {
                $in = implode( ',', $chunk );
                $posts = $wpdb->get_results( "SELECT ID, post_author, post_type, post_status, post_content FROM {$wpdb->posts} WHERE ID IN({$in})", ARRAY_A );
                foreach ( $posts as $p ) {
                    $cited = $this->ids_cited_in( (string) $p['post_content'] );
                    if ( !$cited ) {
                        continue;
                    }
                    $on = in_array( $p['post_type'], $enabled, true );
                    $is_pub = $on && $p['post_status'] === 'publish';
                    if ( $is_pub ) {
                        $pub_posts++;
                    }
                    foreach ( $cited as $u ) {
                        $anywhere[$u] = true;
                        if ( $is_pub ) {
                            $published[$u] = ($published[$u] ?? 0) + 1;
                        }
                        if ( $on && !isset( $authors[$u] ) ) {
                            $authors[$u] = (int) $p['post_author'];
                        }
                    }
                }
            }
            $this->apply_post_counts(
                $published,
                $anywhere,
                $authors,
                $pub_posts,
                $ids
            );
        }

        /** Stores a recount: placeholders for newly cited references, changed counts, and the snapshot. */
        private function apply_post_counts(
            array $published,
            array $anywhere,
            array $authors,
            int $pub_posts,
            array $ids
        ) : void {
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $current = [];
            foreach ( (array) $wpdb->get_results( "SELECT uuid, post_count FROM `{$t}`", ARRAY_A ) as $r ) {
                $current[(string) $r['uuid']] = (int) $r['post_count'];
            }
            foreach ( $authors as $u => $owner ) {
                if ( !isset( $current[(string) $u] ) ) {
                    $this->insert_placeholder( (string) $u, $owner );
                    $current[(string) $u] = 0;
                }
            }
            foreach ( $current as $u => $old ) {
                $new = $published[$u] ?? 0;
                if ( $new !== $old ) {
                    $wpdb->update(
                        $t,
                        [
                            'post_count' => $new,
                        ],
                        [
                            'uuid' => (string) $u,
                        ],
                        ['%d'],
                        ['%s']
                    );
                }
            }
            $this->cited_anywhere = $anywhere;
            $this->published_citing = $pub_posts;
            update_option( self::COUNTS_OPTION, [
                'version'   => self::VERSION,
                'types'     => $this->count_types_key(),
                'time'      => time(),
                'published' => $pub_posts,
                'anywhere'  => array_map( 'strval', array_keys( $anywhere ) ),
                'posts'     => $ids,
            ], false );
        }

        /** The result of the last full recount, reused by the Library until a citing post changes. */
        private const COUNTS_OPTION = 'citekit_count_snapshot';

        /** A saved recount older than this is redone, in case a post changed without WordPress noticing. */
        private const COUNTS_MAX_AGE = DAY_IN_SECONDS;

        private function count_types_key() : string {
            return md5( implode( ',', $this->post_types() ) . '|' . implode( ',', $this->countable_post_types() ) );
        }

        /** Loads the counts from the last recount, or recounts when they may be out of date. */
        private function load_post_counts() : void {
            // Sites whose scheduled tasks don't run still finish building the index, a batch per Library visit.
            if ( $this->usage && !$this->usage->ready() ) {
                $this->usage->run_batch();
            }
            $snap = get_option( self::COUNTS_OPTION );
            if ( is_array( $snap ) && ($snap['version'] ?? '') === self::VERSION && ($snap['types'] ?? '') === $this->count_types_key() && time() - (int) ($snap['time'] ?? 0) < self::COUNTS_MAX_AGE && isset( $snap['published'], $snap['anywhere'] ) ) {
                $this->cited_anywhere = array_fill_keys( array_map( 'strval', (array) $snap['anywhere'] ), true );
                $this->published_citing = (int) $snap['published'];
                return;
            }
            $this->recalculate_all_post_counts();
        }

        /**
         * Published posts that show a bibliography, by shortcode or block. Only posts that cite
         * something can have one, so this looks among the posts the last recount found.
         */
        /**
         * Which Getting Started steps are done. A finished step is stored and never checked again,
         * and each check stops at the first match.
         */
        private function setup_steps() : array {
            $done = get_option( 'citekit_setup_steps', [] );
            $done = ( is_array( $done ) ? $done : [] );
            if ( !empty( $done['source'] ) && !empty( $done['cited'] ) && !empty( $done['bib'] ) ) {
                return $done;
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $was = $done;
            if ( empty( $done['source'] ) ) {
                $done['source'] = (bool) $wpdb->get_var( "SELECT 1 FROM `{$t}` LIMIT 1" );
            }
            if ( !empty( $done['source'] ) && empty( $done['cited'] ) ) {
                $done['cited'] = (bool) $wpdb->get_var( "SELECT 1 FROM `{$t}` WHERE post_count > 0 LIMIT 1" );
            }
            if ( !empty( $done['cited'] ) && empty( $done['bib'] ) ) {
                $this->load_post_counts();
                $snap = get_option( self::COUNTS_OPTION );
                $ids = ( is_array( $snap ) ? array_values( array_filter( array_map( 'intval', (array) ($snap['posts'] ?? []) ) ) ) : [] );
                foreach ( array_chunk( $ids, 500 ) as $chunk ) {
                    $in = implode( ',', $chunk );
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                    if ( $wpdb->get_var( "SELECT 1 FROM {$wpdb->posts} WHERE ID IN({$in}) AND post_status = 'publish'\n\t\t\t\t  AND ( post_content LIKE '%[bibliography%' OR post_content LIKE '%wp:citekit/bibliography%' ) LIMIT 1" ) ) {
                        $done['bib'] = true;
                        break;
                    }
                }
            }
            $done = array_map( 'boolval', array_merge( [
                'source' => false,
                'cited'  => false,
                'bib'    => false,
            ], $done ) );
            if ( $done !== $was ) {
                update_option( 'citekit_setup_steps', $done, false );
            }
            return $done;
        }

        public function forget_counts() : void {
            delete_option( self::COUNTS_OPTION );
        }

        /** A post that cites something, or used to, changed: the next Library visit recounts. */
        public function maybe_forget_counts( $post_id ) : void {
            $post_id = (int) $post_id;
            if ( !$post_id || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
                return;
            }
            // An edit that changes neither the post's citations nor its status changes no count.
            $ch = $this->cite_change[$post_id] ?? null;
            if ( $ch && 'save_post' === current_filter() && !$ch['status'] && !array_diff( $ch['before'], $ch['after'] ) && !array_diff( $ch['after'], $ch['before'] ) ) {
                return;
            }
            $snap = get_option( self::COUNTS_OPTION );
            if ( !is_array( $snap ) ) {
                return;
            }
            if ( in_array( $post_id, array_map( 'intval', (array) ($snap['posts'] ?? []) ), true ) ) {
                $this->forget_counts();
                return;
            }
            $post = get_post( $post_id );
            if ( $post && $this->has_cite_markers( (string) $post->post_content ) ) {
                $this->forget_counts();
            }
        }

        public function forget_counts_on_status( $new, $old, $post ) : void {
            if ( $new !== $old && $post instanceof WP_Post ) {
                $this->maybe_forget_counts( $post->ID );
            }
        }

        private function has_cite_markers( string $html ) : bool {
            return strpos( $html, '[cite ' ) !== false || strpos( $html, 'ck-cite-token' ) !== false || strpos( $html, '"citationId":' ) !== false;
        }

        /** References a post cites, noted just before it is trashed or deleted. */
        private array $leaving = [];

        public function remember_citations( int $post_id ) : void {
            $post = get_post( $post_id );
            if ( $post ) {
                $this->leaving[$post_id] = $this->ids_cited_in( (string) $post->post_content );
            }
        }

        /** After a post is trashed: its references stop counting, but stay in the library so restoring it keeps them. */
        public function on_post_trashed( int $post_id ) : void {
            foreach ( $this->leaving[$post_id] ?? [] as $uuid ) {
                $this->update_post_count( (string) $uuid );
            }
            unset($this->leaving[$post_id]);
        }

        /**
         * After a post is deleted for good: recount its references, and remove the ones that
         * have no details and are no longer cited anywhere. References with details stay.
         */
        public function on_post_deleted( int $post_id ) : void {
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            foreach ( $this->leaving[$post_id] ?? [] as $uuid ) {
                $uuid = (string) $uuid;
                $this->update_post_count( $uuid );
                $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE uuid=%s", $uuid ) );
                if ( $row && $this->is_bare_reference( $row ) && !$this->uuid_in_use( $uuid ) ) {
                    $wpdb->delete( $t, [
                        'uuid' => $uuid,
                    ], ['%s'] );
                }
            }
            unset($this->leaving[$post_id]);
        }

        public function on_post_untrashed( int $post_id ) : void {
            $post = get_post( $post_id );
            if ( !$post ) {
                return;
            }
            $ids = $this->extract_ids( $post->post_content );
            if ( !$ids ) {
                return;
            }
            $enabled = in_array( $post->post_type, $this->post_types(), true );
            foreach ( $ids as $uuid ) {
                if ( $enabled ) {
                    $this->insert_placeholder( (string) $uuid, (int) $post->post_author );
                }
                $this->update_post_count( $uuid );
            }
        }

        /** The details panel of one reference in the Reference Library. */
        public function ajax_lib_reference() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( CiteKit_Roles::VIEW_LIBRARY ) ) {
                wp_send_json_error();
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            $data = ( $uuid !== '' ? $this->library_panel( $uuid ) : null );
            if ( !$data ) {
                wp_send_json_error( [
                    'message' => __( 'This reference is no longer in the library.', 'citation-reference-manager' ),
                ] );
            }
            wp_send_json_success( $data );
        }

        /** The request that saves edits made in the Reference Library. */
        private function library_save_action() : string {
            // Premium module supplies its own, licence-gated save endpoint.
            // Free installs retain the read-only Library details panel.
            return (string) apply_filters( 'citekit_library_save_action', '' );
        }

        /** Saves the fields changed in the Library's details panel, then sends the panel back as saved. */
        public function ajax_library_save() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            // This legacy endpoint is deliberately disabled. Premium saves use
            // citekit_pro_save_reference with licence and ownership checks.
            wp_send_json_error( [
                'message' => __( 'This action is unavailable. Update the page and try again.', 'citation-reference-manager' ),
            ], 403 );
            if ( !current_user_can( CiteKit_Roles::VIEW_LIBRARY ) ) {
                wp_send_json_error( [
                    'message' => __( 'You can’t edit references here.', 'citation-reference-manager' ),
                ] );
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            if ( '' === $uuid ) {
                wp_send_json_error( [
                    'message' => __( 'No reference was chosen.', 'citation-reference-manager' ),
                ] );
            }
            if ( !$this->user_can_modify_reference( $uuid ) ) {
                wp_send_json_error( [
                    'message' => __( 'You can edit references you added that appear only in posts you can edit.', 'citation-reference-manager' ),
                ] );
            }
            $fields = json_decode( (string) wp_unslash( $_POST['fields'] ?? '' ), true );
            if ( !is_array( $fields ) ) {
                $fields = [];
            }
            if ( !$this->library_panel( $uuid ) ) {
                wp_send_json_error( [
                    'message' => __( 'This reference is no longer in the library.', 'citation-reference-manager' ),
                ] );
            }
            $done = $this->save_reference_fields( $uuid, $fields );
            if ( !$done['ok'] ) {
                wp_send_json_error( [
                    'message' => __( 'The reference could not be saved, so nothing was changed. Please try again.', 'citation-reference-manager' ),
                ] );
            }
            $panel = $this->library_panel( $done['uuid'] );
            $panel['old'] = $uuid;
            $panel['notice'] = $done['notice'];
            wp_send_json_success( $panel );
        }

        /** Whether references can be edited in the Reference Library. */
        public function library_editable() : bool {
            return $this->library_save_action() !== '';
        }

        /**
         * What the Library's details panel shows for a reference: its fields (read-only unless
         * the Library can edit), how it is used, and its link status.
         */
        public function library_panel( string $uuid ) : ?array {
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE uuid = %s", $uuid ) );
            if ( !$r ) {
                return null;
            }
            $can = $this->user_can_modify_reference( (string) $r->uuid );
            $editable = $this->library_editable() && $can;
            $posts = (int) ($r->post_count ?? 0);
            return [
                'uuid'       => (string) $r->uuid,
                'title'      => (string) ($r->title ?? ''),
                'author'     => (string) ($r->author ?? ''),
                'year'       => (string) ($r->year ?? ''),
                'url'        => (string) ($r->url ?? ''),
                'empty'      => !$r->title && !$r->author && !$r->year && !$r->url,
                'posts'      => $posts,
                'link'       => (string) ($r->link_status ?? ''),
                'checked_at' => (string) ($r->link_checked_at ?? ''),
                'editable'   => $editable,
                'save'       => $this->library_save_action(),
                'can_delete' => $can,
                'can_check'  => $can || current_user_can( CiteKit_Roles::MAINTAIN ),
                'locked'     => $this->library_editable() && !$can,
                'html'       => $this->reference_form_html( $r, (string) $r->uuid, !$editable ) . (( class_exists( 'CiteKit_Tags' ) ? CiteKit_Tags::instance()->panel_html( (string) $r->uuid, $editable && CiteKit_Tags::editable() ) : '' )),
                'tags'       => ( class_exists( 'CiteKit_Tags' ) ? CiteKit_Tags::instance()->for_reference( (string) $r->uuid ) : [] ),
            ];
        }

        public function ajax_recalculate_counts() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( CiteKit_Roles::MAINTAIN ) ) {
                wp_send_json_error();
            }
            $this->recalculate_all_post_counts();
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $rows = $wpdb->get_results( "SELECT uuid, post_count FROM `{$t}`", ARRAY_A );
            $map = [];
            $unused_count = 0;
            foreach ( $rows as $row ) {
                $map[$row['uuid']] = (int) $row['post_count'];
                if ( (int) $row['post_count'] === 0 ) {
                    $unused_count++;
                }
            }
            $total = count( $rows );
            $posts_with_cites = $this->published_citing;
            wp_send_json_success( [
                'counts'           => $map,
                'total'            => $total,
                'posts_with_cites' => $posts_with_cites,
                'unused'           => $unused_count,
            ] );
        }

        private const FRONT_SHORTCODES = [
            'cite',
            'footnote',
            'citekit_footnote',
            'efn_note',
            'footnotes',
            'bibliography',
            'tooltip',
            'glossary',
            'term',
            'reference_set'
        ];

        private const FRONT_MARKERS = '/\\[(?:cite|footnotes?|citekit_footnote|efn_note|bibliography|tooltip|glossary|term|reference_set)\\b|wp:citekit\\/|ck-cite-token|class="[^"]*\\bck-(?:cite|footnote|tooltip|bibliography|term|glossary)/i';

        /** Registered early (block themes render content before wp_head), enqueued only when needed. */
        public function register_front_assets() : void {
            wp_register_style(
                'citekit-tooltip',
                $this->url . 'assets/css/tooltip.css',
                [],
                filemtime( $this->dir . 'assets/css/tooltip.css' )
            );
            wp_register_script(
                'citekit-tooltip',
                $this->url . 'assets/js/tooltip.js',
                ['jquery'],
                filemtime( $this->dir . 'assets/js/tooltip.js' ),
                true
            );
        }

        /** Citations, notes, bibliographies, tooltips and glossary output need these. */
        public function front_assets() : void {
            if ( is_admin() && !wp_doing_ajax() ) {
                return;
            }
            if ( !wp_style_is( 'citekit-tooltip', 'registered' ) ) {
                $this->register_front_assets();
            }
            wp_enqueue_style( 'citekit-tooltip' );
            wp_enqueue_script( 'citekit-tooltip' );
        }

        /**
         * In the page head: load the assets when the page being viewed contains CiteKit output, so
         * styles arrive before the content. Anything rendered later (templates, widgets, other
         * posts) loads them through the shortcode, block and content filters below.
         * Sites that insert CiteKit content dynamically can load them everywhere:
         *   add_filter( 'citekit_load_front_assets', '__return_true' );
         */
        public function enqueue_front() : void {
            if ( !wp_style_is( 'citekit-tooltip', 'registered' ) ) {
                $this->register_front_assets();
            }
            if ( apply_filters( 'citekit_load_front_assets', false ) ) {
                $this->front_assets();
                return;
            }
            $post = ( is_singular() ? get_queried_object() : null );
            if ( $post instanceof WP_Post && (preg_match( self::FRONT_MARKERS, (string) $post->post_content ) || class_exists( 'CiteKit_Footnote_Compat' ) && CiteKit_Footnote_Compat::has_parens( (string) $post->post_content )) ) {
                $this->front_assets();
            }
        }

        public function assets_for_shortcode( $output, $tag ) {
            if ( in_array( $tag, self::FRONT_SHORTCODES, true ) && '' !== (string) $output ) {
                $this->front_assets();
            }
            return $output;
        }

        public function assets_for_block( $content, $block ) {
            if ( isset( $block['blockName'] ) && is_string( $block['blockName'] ) && 0 === strpos( $block['blockName'], 'citekit/' ) && '' !== (string) $content ) {
                $this->front_assets();
            }
            return $content;
        }

        public function assets_for_content( $content ) {
            if ( is_string( $content ) && false !== strpos( $content, 'ck-' ) && preg_match( self::FRONT_MARKERS, $content ) ) {
                $this->front_assets();
            }
            return $content;
        }

        /** Asked once on a new site: footnotes only, or the complete toolkit. */
        private function render_module_choice() : void {
            if ( !CiteKit_Modules::choice_pending() || !class_exists( 'CiteKit_Modules_Admin' ) ) {
                return;
            }
            ?>
		<section class="ck-mod-choice" aria-labelledby="ck-mod-choice-h">
			<h1 class="ck-mod-choice-h" id="ck-mod-choice-h">How will you use CiteKit?</h1>
			<p class="ck-mod-choice-sub">Pick what fits now. You can switch individual parts on or off later under CiteKit &rarr; Modules.</p>
			<?php 
            CiteKit_Modules_Admin::render_presets( 'citekit-getting-started', false );
            ?>
		</section>
		<?php 
        }

        /** Getting Started when References is off: footnotes, and tooltips if they're on. */
        private function render_footnotes_start() : void {
            $tips = CiteKit_Modules::on( 'tooltips' );
            $fns = CiteKit_Modules::on( 'footnotes' );
            ?>
		<div class="ck-gs-wrap">
			<?php 
            $this->render_masthead();
            ?>
			<?php 
            $this->render_module_choice();
            ?>
			<?php 
            if ( isset( $_GET['ck-modules'] ) ) {
                // phpcs:ignore WordPress.Security.NonceVerification
                ?>
				<div class="notice notice-success is-dismissible"><p>Modules saved.</p></div>
			<?php 
            }
            ?>
			<section class="ck-act">
				<div class="ck-act-eyebrow">
					<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4h6M3 7.5h10M3 11h5"/><path d="M12.5 2.5v3.5M10.8 4.2h3.4"/></svg>
					Footnotes
				</div>
				<h1 class="ck-act-h"><?php 
            echo ( $fns ? ( $tips ? 'Add footnotes and tooltips' : 'Add a footnote in two steps' ) : (( $tips ? 'Add a tooltip' : 'CiteKit is set up with nothing switched on' )) );
            ?></h1>
				<?php 
            if ( !$fns && !$tips ) {
                ?>
					<p class="ck-act-sub">Switch on the parts you want under <a href="<?php 
                echo esc_url( admin_url( 'admin.php?page=citekit-modules' ) );
                ?>">Modules</a>.</p>
				<?php 
            }
            ?>
				<div class="ck-act-steps">
					<?php 
            if ( $fns ) {
                ?>
						<div class="ck-act-step is-now">
							<div class="ck-act-top"><span class="ck-act-dot">1</span><h3>Write the note</h3></div>
							<p>In any paragraph, place the cursor where the note belongs and choose the footnote button in the block toolbar. Or type <code>[footnote]Your note[/footnote]</code>.</p>
							<a class="ck-l2-btn ck-l2-btn--key" href="<?php 
                echo esc_url( admin_url( 'post-new.php' ) );
                ?>">Open a new post</a>
						</div>
						<div class="ck-act-step">
							<div class="ck-act-top"><span class="ck-act-dot">2</span><h3>Show the list</h3></div>
							<p>Add the Footnotes block at the end of the post, or type <code>[footnotes]</code>. Every note is numbered in order, with a link back to where it was written.</p>
						</div>
					<?php 
            }
            ?>
					<?php 
            if ( $tips ) {
                ?>
						<div class="ck-act-step">
							<div class="ck-act-top"><span class="ck-act-dot"><?php 
                echo ( $fns ? '3' : '1' );
                ?></span><h3>Explain a word</h3></div>
							<p>Select a word and choose the tooltip button, or type <code>[tooltip tip="word"]Explanation[/tooltip]</code>. Readers see the explanation when they hover or tap.</p>
						</div>
					<?php 
            }
            ?>
				</div>
				<div class="ck-act-foot">
					<a href="<?php 
            echo esc_url( admin_url( 'admin.php?page=citekit-modules' ) );
            ?>">Need citations, a reference library or bibliographies? Switch on References</a>
					<a href="<?php 
            echo esc_url( admin_url( 'admin.php?page=citekit-settings' ) );
            ?>">Footnote settings</a>
				</div>
			</section>
		</div>
		<?php 
        }

        public static function is_getting_started_screen( string $hook ) : bool {
            return str_contains( $hook, 'citekit-getting-started' ) || !CiteKit_Modules::on( 'references' ) && str_contains( $hook, 'citekit-library' );
        }

        /** Whether any module that adds controls to the post editor is on. */
        public static function editor_modules_on() : bool {
            return CiteKit_Modules::on( 'references' ) || CiteKit_Modules::on( 'footnotes' ) || CiteKit_Modules::on( 'tooltips' );
        }

        public static function is_citekit_screen( string $hook ) : bool {
            if ( self::is_getting_started_screen( $hook ) ) {
                return false;
            }
            foreach ( [
                'citekit-library',
                'citekit-settings',
                'citekit-glossary',
                'citekit-browser-extension',
                'citekit-web-sync',
                'citekit-modules'
            ] as $slug ) {
                if ( str_contains( $hook, $slug ) ) {
                    return true;
                }
            }
            return false;
        }

        private function is_citekit_footer_screen() : bool {
            $screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
            if ( !$screen ) {
                return false;
            }
            $id = (string) $screen->id;
            if ( self::is_citekit_screen( $id ) || self::is_getting_started_screen( $id ) ) {
                return true;
            }
            $page = ( isset( $_GET['page'] ) ? sanitize_key( (string) $_GET['page'] ) : '' );
            return in_array( $page, [
                'citekit-library',
                'citekit-getting-started',
                'citekit-settings',
                'citekit-glossary',
                'citekit-browser-extension',
                'citekit-web-sync',
                'citekit-modules',
                'citekit-upgrade',
                'citekit-tags'
            ], true );
        }

        public function filter_admin_footer_text( $footer_text ) {
            if ( !$this->is_citekit_footer_screen() ) {
                return $footer_text;
            }
            $review_url = 'https://wordpress.org/support/plugin/citation-reference-manager/reviews/#new-post';
            $label = esc_attr__( 'Leave a 5-star rating', 'citation-reference-manager' );
            $link = '<a href="' . esc_url( $review_url ) . '" title="' . $label . '" aria-label="' . $label . '" target="_blank" rel="noopener noreferrer" style="letter-spacing:1px;white-space:nowrap;text-decoration:none;"><span aria-hidden="true">★★★★★</span></a>';
            return sprintf( 
                /* translators: %s: clickable rating stars. */
                esc_html__( 'Enjoying CiteKit? Rate it %s on WordPress.org to help more publishers discover it. Thank you for supporting CiteKit.', 'citation-reference-manager' ),
                $link
             );
        }

        public function admin_body_class( $classes ) {
            $screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
            if ( !$screen ) {
                return $classes;
            }
            $id = (string) $screen->id;
            if ( self::is_citekit_screen( $id ) ) {
                $classes .= ' citekit-admin';
            } elseif ( self::is_getting_started_screen( $id ) ) {
                $classes .= ' citekit-gs';
            }
            return $classes;
        }

        public function enqueue_admin( string $hook ) : void {
            // Without References, the menu's own page is Getting Started.
            $gs_at_top = !CiteKit_Modules::on( 'references' ) && str_contains( $hook, 'citekit-library' );
            $is_library = str_contains( $hook, 'citekit-library' ) && !$gs_at_top;
            $is_getting_started = str_contains( $hook, 'citekit-getting-started' ) || $gs_at_top;
            $is_settings = str_contains( $hook, 'citekit-settings' );
            if ( $is_settings ) {
                wp_enqueue_script(
                    'citekit-affiliate-onboarding',
                    $this->url . 'assets/js/affiliate-onboarding.js',
                    [],
                    filemtime( $this->dir . 'assets/js/affiliate-onboarding.js' ),
                    true
                );
            }
            $is_editor = in_array( $hook, ['post.php', 'post-new.php'], true ) && self::editor_modules_on();
            $refs = CiteKit_Modules::on( 'references' );
            $is_citekit = self::is_citekit_screen( $hook );
            wp_register_style(
                'citekit-admin-fonts',
                'https://fonts.googleapis.com/css2?family=Spectral:wght@500;600&family=JetBrains+Mono:wght@400;500&display=swap',
                [],
                self::VERSION
            );
            if ( !$is_library && !$is_editor && !$is_getting_started && !$is_settings && !$is_citekit ) {
                return;
            }
            if ( str_contains( $hook, 'citekit-upgrade' ) ) {
                wp_enqueue_script(
                    'citekit-fs-checkout',
                    'https://checkout.freemius.com/js/v1/',
                    [],
                    self::VERSION,
                    false
                );
            }
            wp_enqueue_style(
                'citekit-admin',
                $this->url . 'assets/css/src.css',
                ['citekit-admin-fonts'],
                filemtime( $this->dir . 'assets/css/src.css' )
            );
            wp_enqueue_script(
                'citekit-admin',
                $this->url . 'assets/js/src.js',
                ['jquery'],
                filemtime( $this->dir . 'assets/js/src.js' ),
                true
            );
            $post_id = 0;
            if ( $is_editor ) {
                $post = get_post();
                if ( $post instanceof WP_Post ) {
                    $post_id = $post->ID;
                }
            }
            if ( $is_getting_started ) {
                wp_enqueue_style(
                    'citekit-getting-started',
                    $this->url . 'assets/css/getting-started.css',
                    ['citekit-admin'],
                    filemtime( $this->dir . 'assets/css/getting-started.css' )
                );
                wp_enqueue_script(
                    'citekit-getting-started',
                    $this->url . 'assets/js/getting-started.js',
                    [],
                    filemtime( $this->dir . 'assets/js/getting-started.js' ),
                    true
                );
            }
            if ( $is_editor && $refs ) {
                wp_enqueue_script(
                    'citekit-citebox',
                    $this->url . 'assets/js/citebox.js',
                    [],
                    filemtime( $this->dir . 'assets/js/citebox.js' ),
                    true
                );
            }
            if ( $is_library ) {
                global $wpdb;
                $existing_ids = ( $wpdb->get_col( "SELECT uuid FROM `{$wpdb->prefix}citekit_citations`" ) ?: [] );
                wp_enqueue_script(
                    'citekit-library',
                    $this->url . 'assets/js/library.js',
                    ['jquery', 'citekit-admin'],
                    filemtime( $this->dir . 'assets/js/library.js' ),
                    true
                );
                wp_localize_script( 'citekit-library', 'citekitAjax', [
                    'ajax_url'          => admin_url( 'admin-ajax.php' ),
                    'nonce'             => wp_create_nonce( 'citekit_lib_nonce' ),
                    'nonce_box'         => wp_create_nonce( 'citekit_box_nonce' ),
                    'citekit_lib_nonce' => wp_create_nonce( 'citekit_lib_nonce' ),
                    'citekit_box_nonce' => wp_create_nonce( 'citekit_box_nonce' ),
                    'post_id'           => 0,
                    'existingIds'       => $existing_ids,
                ] );
                wp_enqueue_style(
                    'citekit-add-source',
                    $this->url . 'assets/css/add-source.css',
                    [],
                    filemtime( $this->dir . 'assets/css/add-source.css' )
                );
                wp_enqueue_script(
                    'citekit-add-source',
                    $this->url . 'assets/js/add-source.js',
                    [],
                    filemtime( $this->dir . 'assets/js/add-source.js' ),
                    true
                );
                wp_localize_script( 'citekit-add-source', 'citekitAddSource', $this->add_source_config() );
                wp_add_inline_script( 'citekit-add-source', '( function () {' . '  document.addEventListener( "click", function ( e ) {' . '    var b = e.target.closest( "#ck-lib-add-source" ); if ( ! b ) return;' . '    e.preventDefault();' . '    if ( ! window.CiteKitAddSource ) return;' . '    window.CiteKitAddSource.open( {' . '      context: "library", title: "Add source to library",' . '      onSave: function ( f ) {' . '        window.CiteKitAddSource.saveToLibrary( f, function ( uuid, d ) { if ( uuid ) { location.reload(); return; } var msg = ( d && d.data && d.data.message ) || "The reference could not be saved. Please try again."; if ( window.CiteKitAIHelp ) window.CiteKitAIHelp.notice( msg, "library" ); else window.alert( msg ); } );' . '      }' . '    } );' . '  } );' . '} )();', 'after' );
                if ( class_exists( 'CiteKit_Tags' ) ) {
                    wp_enqueue_script(
                        'citekit-tags',
                        $this->url . 'assets/js/tags.js',
                        ['jquery'],
                        filemtime( $this->dir . 'assets/js/tags.js' ),
                        true
                    );
                }
                wp_enqueue_script(
                    'citekit-interop',
                    $this->url . 'assets/js/interop.js',
                    ['citekit-add-source'],
                    filemtime( $this->dir . 'assets/js/interop.js' ),
                    true
                );
                wp_localize_script( 'citekit-interop', 'citekitInterop', [
                    'ajax_url' => admin_url( 'admin-ajax.php' ),
                    'nonce'    => wp_create_nonce( CiteKit_Interop::NONCE ),
                ] );
                return;
            }
            wp_localize_script( 'citekit-admin', 'citekitAjax', [
                'ajax_url'          => admin_url( 'admin-ajax.php' ),
                'nonce'             => wp_create_nonce( 'citekit_lib_nonce' ),
                'nonce_box'         => wp_create_nonce( 'citekit_box_nonce' ),
                'citekit_lib_nonce' => wp_create_nonce( 'citekit_lib_nonce' ),
                'citekit_box_nonce' => wp_create_nonce( 'citekit_box_nonce' ),
                'post_id'           => $post_id,
                'existingIds'       => [],
                'premium'           => self::licensed(),
                'bibTitle'          => $this->site_heading( $this->default_style() ),
            ] );
            if ( $is_editor && $refs ) {
                wp_add_inline_script( 'citekit-admin', 'window.citekitSourceTypeFields = ' . wp_json_encode( $this->source_type_fields() ) . ';' . 'window.citekitRoleLabels = ' . wp_json_encode( $this->role_labels() ) . ';' . 'window.citekitFieldLabelsByType = ' . wp_json_encode( $this->field_labels_by_type() ) . ';' . 'window.citekitSourceTypeLabels = ' . wp_json_encode( $this->source_type_labels() ) . ';', 'before' );
            }
        }

        const MANGLED_CITE_TAG = '/\\[cite id="([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})"(?=[A-Za-z0-9_-])([^\\]]*)\\]/';

        public static function restore_mangled_cite_tags( string $content ) : array {
            $uuids = [];
            $content = (string) preg_replace_callback( self::MANGLED_CITE_TAG, static function ( $m ) use(&$uuids) {
                $uuids[] = $m[1];
                return '[cite' . $m[2] . ']';
            }, $content );
            return [
                'content' => $content,
                'count'   => count( $uuids ),
                'uuids'   => $uuids,
            ];
        }

        public function maybe_repair_cite_tags() : void {
            if ( false !== get_option( 'citekit_cite_tag_repair', false ) ) {
                return;
            }
            if ( !current_user_can( 'edit_posts' ) ) {
                return;
            }
            update_option( 'citekit_cite_tag_repair', [
                'status' => 'running',
                'time'   => time(),
            ] );
            update_option( 'citekit_cite_tag_repair', $this->repair_cite_tags() );
        }

        public function repair_cite_tags() : array {
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $posts = 0;
            $tags = 0;
            $uuids = [];
            $last = 0;
            $like = '%' . $wpdb->esc_like( '[cite id="' ) . '%';
            do {
                $rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts}\n\t\t\t\t  WHERE ID > %d AND post_type <> 'revision' AND post_content LIKE %s\n\t\t\t\t  ORDER BY ID ASC LIMIT 200", $last, $like ) );
                foreach ( $rows as $row ) {
                    $last = (int) $row->ID;
                    $fix = self::restore_mangled_cite_tags( (string) $row->post_content );
                    if ( !$fix['count'] ) {
                        continue;
                    }
                    $wpdb->update(
                        $wpdb->posts,
                        [
                            'post_content' => $fix['content'],
                        ],
                        [
                            'ID' => $last,
                        ],
                        ['%s'],
                        ['%d']
                    );
                    clean_post_cache( $last );
                    $this->forget_counts();
                    $posts++;
                    $tags += $fix['count'];
                    $uuids = array_merge( $uuids, $fix['uuids'] );
                }
            } while ( count( $rows ) === 200 );
            $removed = 0;
            foreach ( array_unique( $uuids ) as $u ) {
                $row = $wpdb->get_row( $wpdb->prepare( "SELECT title, author FROM `{$t}` WHERE uuid = %s", $u ) );
                if ( $row && '' === trim( (string) $row->title ) && '' === trim( (string) $row->author ) && !$this->uuid_in_use( $u ) ) {
                    $removed += (int) $wpdb->delete( $t, [
                        'uuid' => $u,
                    ], ['%s'] );
                }
            }
            return [
                'posts'              => $posts,
                'tags'               => $tags,
                'references_removed' => $removed,
                'time'               => time(),
            ];
        }

        public function process_post( int $post_id, WP_Post $post, bool $update ) : void {
            if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
                return;
            }
            // Citations are only processed on post types CiteKit is turned on for.
            if ( !in_array( $post->post_type, $this->post_types(), true ) ) {
                return;
            }
            $changed = false;
            $restored = self::restore_mangled_cite_tags( (string) $post->post_content );
            if ( $restored['count'] ) {
                $post->post_content = $restored['content'];
                $changed = true;
            }
            $new_html = preg_replace_callback( '/\\[cite(?=[\\s\\]\\/])(?![^\\]]*\\bid\\s*=)([^\\]]*)\\]/i', function ( $m ) use(&$changed) {
                $changed = true;
                return '[cite id="' . wp_generate_uuid4() . '"' . $m[1] . ']';
            }, $post->post_content );
            $new_html = preg_replace_callback( '/<!--\\s*wp:citekit\\/cite\\s+(\\{[^}]*\\})\\s*\\/-->/i', function ( $m ) use(&$changed) {
                $attrs = json_decode( $m[1], true );
                if ( empty( $attrs['citationId'] ) ) {
                    $attrs['citationId'] = wp_generate_uuid4();
                    $changed = true;
                    return '<!-- wp:citekit/cite ' . wp_json_encode( $attrs ) . ' /-->';
                }
                return $m[0];
            }, $new_html );
            if ( $changed ) {
                remove_action( 'save_post', [$this, __FUNCTION__], 10 );
                wp_update_post( [
                    'ID'           => $post_id,
                    'post_content' => $new_html,
                ] );
                add_action(
                    'save_post',
                    [$this, __FUNCTION__],
                    10,
                    3
                );
            }
            // The block editor saves a post more than once; the counts are updated once per change.
            $sig = md5( $new_html . '|' . $post->post_status );
            if ( ($this->counted[$post_id] ?? '') === $sig ) {
                return;
            }
            $this->counted[$post_id] = $sig;
            $ids = $this->extract_ids( $new_html );
            $this->insert_placeholders( $ids, get_current_user_id() );
            // An edit recounts only the references it added (removed ones are recounted when the
            // edit is saved); a new post, or one whose status changed, recounts everything it cites.
            $ch = $this->cite_change[$post_id] ?? null;
            $recount = ( $ch && !$ch['status'] ? array_diff( $ids, $ch['before'] ) : $ids );
            foreach ( $recount as $u ) {
                $this->update_post_count( (string) $u );
            }
        }

        /** Before an edit is saved: the index follows the new content, and the change is noted. */
        public function index_post_updated( int $post_id, WP_Post $after, WP_Post $before ) : void {
            if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
                return;
            }
            if ( $this->usage ) {
                $this->usage->sync_post( $post_id, (string) $after->post_content, (string) $after->post_type );
            }
            $this->cite_change[$post_id] = [
                'before' => $this->ids_cited_in( (string) $before->post_content ),
                'after'  => $this->ids_cited_in( (string) $after->post_content ),
                'status' => $before->post_status !== $after->post_status,
            ];
        }

        /** Every save, including new posts and status-only changes such as scheduled publishing. */
        public function index_saved_post( int $post_id, $post ) : void {
            if ( !$this->usage || !$post instanceof WP_Post || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
                return;
            }
            $this->usage->sync_post( $post_id, (string) $post->post_content, (string) $post->post_type );
        }

        public function end_post_save( $post_id ) : void {
            unset($this->cite_change[(int) $post_id]);
        }

        public function index_deleted_post( $post_id ) : void {
            if ( $this->usage ) {
                $this->usage->remove_post( (int) $post_id );
            }
        }

        private function index_ready() : bool {
            return null !== $this->usage && $this->usage->ready();
        }

        /** Entries for references that aren't in the library yet, in one query. */
        private function insert_placeholders( array $uuids, int $owner ) : void {
            $uuids = array_values( array_unique( array_filter( array_map( 'strval', $uuids ), 'strlen' ) ) );
            if ( !$uuids ) {
                return;
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $owned = $this->owner_column();
            foreach ( array_chunk( $uuids, 200 ) as $chunk ) {
                $args = [];
                foreach ( $chunk as $u ) {
                    $args[] = $u;
                    if ( $owned ) {
                        $args[] = $owner;
                    }
                }
                $values = implode( ',', array_fill( 0, count( $chunk ), ( $owned ? '(%s,%d)' : '(%s)' ) ) );
                $cols = ( $owned ? '(uuid, created_by)' : '(uuid)' );
                $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$t}` {$cols} VALUES {$values}", $args ) );
            }
        }

        public function on_post_updated( int $post_id, WP_Post $after, WP_Post $before ) : void {
            if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
                return;
            }
            $removed = array_diff( $this->extract_ids( (string) $before->post_content ), $this->extract_ids( (string) $after->post_content ) );
            if ( !$removed ) {
                return;
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            foreach ( $removed as $u ) {
                $u = (string) $u;
                $this->update_post_count( $u );
                $row = $wpdb->get_row( $wpdb->prepare( "SELECT title, author FROM `{$t}` WHERE uuid = %s", $u ) );
                if ( $row && trim( (string) $row->title ) === '' && trim( (string) $row->author ) === '' && !$this->uuid_in_use( $u ) ) {
                    $wpdb->delete( $t, [
                        'uuid' => $u,
                    ], ['%s'] );
                }
            }
        }

        public function redirect_disabled_pricing() : void {
            if ( isset( $_GET['page'] ) && $_GET['page'] === 'citekit-library-pricing' ) {
                wp_safe_redirect( admin_url( 'admin.php?page=citekit-upgrade' ) );
                exit;
            }
        }

        public function register_style_meta() : void {
            foreach ( $this->post_types() as $pt ) {
                register_post_meta( $pt, self::META_STYLE, [
                    'type'              => 'string',
                    'single'            => true,
                    'show_in_rest'      => true,
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'auth_callback'     => function () {
                        return current_user_can( CiteKit_Roles::POST_STYLE );
                    },
                ] );
            }
        }

        private function resolve_post_style( string $block_override = '' ) : string {
            if ( !$this->is_premium_active() ) {
                return $this->default_style();
            }
            $allowed = apply_filters( 'citekit_allowed_styles', self::STYLES );
            global $post;
            if ( $post instanceof WP_Post ) {
                $meta = strtolower( trim( (string) get_post_meta( $post->ID, self::META_STYLE, true ) ) );
                if ( $meta !== '' && in_array( $meta, $allowed, true ) ) {
                    return $meta;
                }
            }
            $block_override = strtolower( trim( $block_override ) );
            if ( $block_override === '' && $post instanceof WP_Post ) {
                $block_override = $this->bibliography_style_in( (string) $post->post_content );
            }
            if ( $block_override !== '' && in_array( $block_override, $allowed, true ) ) {
                return $block_override;
            }
            return $this->default_style();
        }

        /**
         * The style a post's bibliography asks for ([bibliography style="…"] or the block's style),
         * so its in-text citations are written in the same style as its list.
         */
        private function bibliography_style_in( string $content ) : string {
            if ( strpos( $content, 'bibliography' ) === false ) {
                return '';
            }
            if ( preg_match( '/\\[bibliography\\b[^\\]]*\\bstyle=["\']?([a-z0-9-]+)/i', $content, $m ) ) {
                return strtolower( $m[1] );
            }
            if ( preg_match( '/<!--\\s*wp:citekit\\/bibliography\\s+(\\{.*?\\})\\s*\\/?-->/s', $content, $m ) ) {
                $a = json_decode( $m[1], true );
                if ( is_array( $a ) && is_string( $a['style'] ?? null ) ) {
                    return strtolower( trim( $a['style'] ) );
                }
            }
            return '';
        }

        public function default_style() : string {
            $style = (string) get_option( 'citekit_bib_style', '' );
            $allowed = apply_filters( 'citekit_allowed_styles', self::STYLES );
            if ( $style === '' && !get_option( 'citekit_style_default_checked' ) && $this->has_existing_references() ) {
                // Updated but not yet through the admin upgrade step: keep publishing as before.
                $style = self::LEGACY_DEFAULT_STYLE;
            }
            return ( in_array( $style, $allowed, true ) ? $style : self::DEFAULT_STYLE );
        }

        /** Generate a built-in preview using the same local formatter as published posts. */
        public function builtin_style_preview( string $style ) : array {
            $labels = [
                'apa'        => 'APA 7th edition',
                'mla'        => 'MLA 9th edition',
                'chicago-ad' => 'Chicago (Author-Date)',
                'chicago-nb' => 'Chicago (Notes-Bibliography)',
                'harvard'    => 'Harvard',
                'ieee'       => 'IEEE',
                'vancouver'  => 'Vancouver',
                'ama'        => 'AMA',
                'nature'     => 'Nature',
                'web-native' => 'Web-Native',
            ];
            if ( !isset( $labels[$style] ) ) {
                return [
                    'id'     => $style,
                    'title'  => $style,
                    'sample' => '',
                ];
            }
            $r = (object) [
                'source_type' => 'journal-article',
                'title'       => 'Sleep and memory consolidation in adolescents',
                'author'      => 'Okafor, Adaeze; Lindqvist, Eva',
                'issued'      => '2024-03-12',
                'year'        => '2024',
                'journal'     => 'Journal of Sleep Research',
                'volume'      => '33',
                'issue'       => '2',
                'pages'       => '101-117',
                'doi'         => '10.1111/jsr.14001',
            ];
            $previous = $this->mla_prev_names;
            $this->mla_prev_names = null;
            try {
                $html = $this->format_entry( $r, $style );
            } finally {
                $this->mla_prev_names = $previous;
            }
            return [
                'id'     => $style,
                'title'  => $labels[$style],
                'sample' => wp_kses( $html, [
                    'i'      => [],
                    'em'     => [],
                    'b'      => [],
                    'strong' => [],
                    'sup'    => [],
                    'sub'    => [],
                    'span'   => [
                        'class' => true,
                        'style' => true,
                    ],
                    'a'      => [
                        'href' => true,
                        'rel'  => true,
                    ],
                ] ),
            ];
        }

        /** The standard bibliography heading for a style. */
        public static function style_heading( string $style ) : string {
            if ( isset( self::STYLE_HEADINGS[$style] ) ) {
                return self::STYLE_HEADINGS[$style];
            }
            return ( in_array( $style, self::STYLES, true ) ? 'Sources' : 'References' );
        }

        /**
         * The heading used when a bibliography doesn't set its own: the site-wide heading if one
         * was entered, otherwise the style's standard heading. "Works Cited" was the old built-in
         * default, so it is treated as unset.
         */
        public function site_heading( string $style ) : string {
            $title = trim( (string) get_option( 'citekit_bib_title', '' ) );
            if ( $title === '' || $title === 'Works Cited' ) {
                return self::style_heading( $style );
            }
            return $title;
        }

        public function style_options_for_panel() : array {
            $labels = [
                'apa'        => 'APA',
                'mla'        => 'MLA',
                'chicago-ad' => 'Chicago (Author-Date)',
                'chicago-nb' => 'Chicago (Notes-Bibliography)',
                'harvard'    => 'Harvard',
                'ieee'       => 'IEEE',
                'vancouver'  => 'Vancouver',
                'ama'        => 'AMA',
                'nature'     => 'Nature',
                'web-native' => 'Web-Native',
            ];
            $allowed = apply_filters( 'citekit_allowed_styles', self::STYLES );
            $default = $this->default_style();
            $opts = [[
                'value' => '',
                'label' => 'Site default (' . ($labels[$default] ?? (( class_exists( 'CiteKit_Citator' ) ? CiteKit_Citator::label( $default ) : strtoupper( $default ) ))) . ')',
            ]];
            foreach ( $allowed as $key ) {
                $opts[] = [
                    'value' => $key,
                    'label' => $labels[$key] ?? (( class_exists( 'CiteKit_Citator' ) ? CiteKit_Citator::label( $key ) : $key )),
                ];
            }
            return $opts;
        }

        public function supported_post_types() : array {
            return $this->post_types();
        }

        private function post_types() : array {
            $types = ['post', 'page'];
            if ( function_exists( 'crm_fs' ) && self::licensed() ) {
                $types = apply_filters( 'citekit_post_types', $types );
            }
            return array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $types ) ) ) );
        }

        private function countable_post_types() : array {
            $types = get_post_types( [
                'public' => true,
            ] );
            unset($types['attachment']);
            $types = array_values( array_unique( array_merge( array_keys( $types ), $this->post_types() ) ) );
            $types = apply_filters( 'citekit_countable_post_types', $types );
            return array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $types ) ) ) );
        }

        private function post_types_in_sql() : string {
            return "'" . implode( "','", array_map( 'esc_sql', $this->countable_post_types() ) ) . "'";
        }

        public function ajax_save_citation() : void {
            check_ajax_referer( 'citekit_box_nonce', 'nonce' );
            if ( !current_user_can( CiteKit_Roles::CITE ) ) {
                wp_send_json_error();
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            if ( !$uuid ) {
                wp_send_json_error( 'Missing UUID.' );
            }
            $type = sanitize_text_field( wp_unslash( $_POST['source_type'] ?? 'webpage' ) );
            if ( !in_array( $type, self::SOURCE_TYPES, true ) ) {
                $type = 'webpage';
            }
            $data = [
                'author'         => sanitize_text_field( wp_unslash( $_POST['author'] ?? '' ) ),
                'title'          => sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ),
                'year'           => sanitize_text_field( wp_unslash( $_POST['year'] ?? '' ) ),
                'url'            => esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) ),
                'source_type'    => $type,
                'journal'        => sanitize_text_field( wp_unslash( $_POST['journal'] ?? '' ) ),
                'journal_abbrev' => sanitize_text_field( wp_unslash( $_POST['journal_abbrev'] ?? '' ) ),
                'volume'         => sanitize_text_field( wp_unslash( $_POST['volume'] ?? '' ) ),
                'issue'          => sanitize_text_field( wp_unslash( $_POST['issue'] ?? '' ) ),
                'pages'          => sanitize_text_field( wp_unslash( $_POST['pages'] ?? '' ) ),
                'publisher'      => sanitize_text_field( wp_unslash( $_POST['publisher'] ?? '' ) ),
                'place'          => sanitize_text_field( wp_unslash( $_POST['place'] ?? '' ) ),
                'edition'        => sanitize_text_field( wp_unslash( $_POST['edition'] ?? '' ) ),
                'editor'         => sanitize_text_field( wp_unslash( $_POST['editor'] ?? '' ) ),
                'doi'            => sanitize_text_field( wp_unslash( $_POST['doi'] ?? '' ) ),
                'model'          => sanitize_text_field( wp_unslash( $_POST['model'] ?? '' ) ),
                'prompt'         => sanitize_textarea_field( wp_unslash( $_POST['prompt'] ?? '' ) ),
                'accessed'       => sanitize_text_field( wp_unslash( $_POST['accessed'] ?? '' ) ),
                'issued'         => sanitize_text_field( wp_unslash( $_POST['issued'] ?? '' ) ),
                'number'         => sanitize_text_field( wp_unslash( $_POST['number'] ?? '' ) ),
                'genre'          => sanitize_text_field( wp_unslash( $_POST['genre'] ?? '' ) ),
                'version'        => sanitize_text_field( wp_unslash( $_POST['version'] ?? '' ) ),
                'isbn'           => sanitize_text_field( wp_unslash( $_POST['isbn'] ?? '' ) ),
                'issn'           => sanitize_text_field( wp_unslash( $_POST['issn'] ?? '' ) ),
                'pmid'           => sanitize_text_field( wp_unslash( $_POST['pmid'] ?? '' ) ),
                'language'       => sanitize_text_field( wp_unslash( $_POST['language'] ?? '' ) ),
                'note'           => sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ),
            ];
            $type_was_sent = isset( $_POST['source_type'] );
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $valid = ['person', 'organization'];
            $author_type = ( isset( $_POST['author_type'] ) ? sanitize_text_field( wp_unslash( $_POST['author_type'] ) ) : '' );
            $editor_type = ( isset( $_POST['editor_type'] ) ? sanitize_text_field( wp_unslash( $_POST['editor_type'] ) ) : '' );
            if ( !in_array( $author_type, $valid, true ) ) {
                $author_type = '';
            }
            if ( !in_array( $editor_type, $valid, true ) ) {
                $editor_type = '';
            }
            // Roles beyond author and editor: only the ones the form sent are changed.
            $roles = null;
            foreach ( array_keys( $this->role_labels() ) as $role ) {
                if ( isset( $_POST[$role] ) ) {
                    $roles = $roles ?? [];
                    $roles[$role] = sanitize_text_field( wp_unslash( $_POST[$role] ) );
                }
            }
            $this->sync_creators(
                $uuid,
                $data,
                $this->broadcast_type( $author_type, (string) ($data['author'] ?? '') ),
                $this->broadcast_type( $editor_type, (string) ($data['editor'] ?? '') ),
                $roles
            );
            $cols = array_keys( $data );
            $owner_cols = ( $this->owner_column() ? ['created_by'] : [] );
            $placeholders = implode( ', ', array_fill( 0, count( $cols ) + 1, '%s' ) ) . (( $owner_cols ? ', %d' : '' ));
            $col_list = '`' . implode( '`, `', array_merge( ['uuid'], $cols, $owner_cols ) ) . '`';
            $updates = [];
            $update_args = [];
            foreach ( $data as $col => $val ) {
                if ( $col === 'source_type' ) {
                    if ( $type_was_sent ) {
                        $updates[] = "`{$col}` = %s";
                        $update_args[] = $val;
                    }
                } elseif ( $col === 'creators' ) {
                    $updates[] = "`{$col}` = %s";
                    $update_args[] = $val;
                } else {
                    $updates[] = "`{$col}` = IF(%s != '', %s, `{$col}`)";
                    $update_args[] = $val;
                    $update_args[] = $val;
                }
            }
            $is_new = !(int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE uuid = %s", $uuid ) );
            if ( !$is_new && !$this->user_can_modify_reference( $uuid ) ) {
                wp_send_json_error( [
                    'message' => 'You can\'t change this reference: someone else added it to the library, or it appears in posts you can\'t edit. Ask an editor or administrator to update it.',
                ], 403 );
            }
            if ( $is_new && $this->free_cap_reached() ) {
                wp_send_json_error( array(
                    'message'     => sprintf( 'Reference limit reached (%d). Upgrade to CiteKit Premium for unlimited references.', self::FREE_REF_CAP ),
                    'cap_reached' => true,
                ) );
            }
            $sql = "INSERT INTO `{$t}` ({$col_list}) VALUES ({$placeholders}) " . "ON DUPLICATE KEY UPDATE " . implode( ', ', $updates );
            $args = array_merge(
                [$uuid],
                array_values( $data ),
                ( $owner_cols ? [get_current_user_id()] : [] ),
                $update_args
            );
            // false = the database refused the write. 0 rows is fine: nothing needed changing.
            if ( false === $wpdb->query( $wpdb->prepare( $sql, $args ) ) ) {
                self::log_db_failure( 'save reference ' . $uuid );
                wp_send_json_error( [
                    'message' => __( 'The reference could not be saved, so nothing was changed. Please try again.', 'citation-reference-manager' ),
                ] );
            }
            do_action( 'citekit_ref_changed', $uuid );
            wp_send_json_success();
        }

        /** Records a failed database write in the PHP error log (never in a response). */
        public static function log_db_failure( string $what ) : void {
            global $wpdb;
            error_log( 'CiteKit: could not ' . $what . (( $wpdb->last_error ? ': ' . $wpdb->last_error : '' )) );
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions
        }

        public function ajax_used_in() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( CiteKit_Roles::VIEW_LIBRARY ) ) {
                wp_send_json_error();
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            if ( !$uuid ) {
                wp_send_json_error();
            }
            $enabled = $this->post_types();
            $statuses = [
                'publish' => __( 'Published', 'citation-reference-manager' ),
                'future'  => __( 'Scheduled', 'citation-reference-manager' ),
                'draft'   => __( 'Draft', 'citation-reference-manager' ),
                'pending' => __( 'Pending review', 'citation-reference-manager' ),
                'private' => __( 'Private', 'citation-reference-manager' ),
            ];
            $out = [];
            $all = current_user_can( CiteKit_Roles::EDIT_REFS );
            $hidden = 0;
            foreach ( $this->citing_posts_known( $uuid ) as $p ) {
                $can_edit = $all || current_user_can( 'edit_post', (int) $p->ID );
                // Someone else's unpublished post is left out by name and only counted.
                if ( !$can_edit && 'publish' !== $p->post_status ) {
                    $hidden++;
                    continue;
                }
                $on = in_array( $p->post_type, $enabled, true );
                $live = $on && $p->post_status === 'publish';
                $type = get_post_type_object( $p->post_type );
                $out[] = [
                    'id'           => (int) $p->ID,
                    'title'        => ( $p->post_title !== '' ? $p->post_title : __( '(Untitled)', 'citation-reference-manager' ) ),
                    'status'       => $p->post_status,
                    'live'         => $live,
                    'label'        => ( $live ? '' : $statuses[$p->post_status] ?? ucfirst( $p->post_status ) ),
                    'status_label' => $statuses[$p->post_status] ?? ucfirst( $p->post_status ),
                    'type'         => ( $on ? '' : (( $type ? $type->labels->singular_name : $p->post_type )) ),
                    'url'          => ( $can_edit ? get_edit_post_link( $p->ID, 'raw' ) : get_permalink( $p ) ),
                    'can_remove'   => $can_edit,
                ];
            }
            usort( $out, static fn( $a, $b ) => [$b['live'], $a['title']] <=> [$a['live'], $b['title']] );
            $out = array_slice( $out, 0, 100 );
            if ( $hidden ) {
                $out[] = [
                    'id'           => 0,
                    'hidden'       => $hidden,
                    'live'         => false,
                    'can_remove'   => false,
                    'url'          => '',
                    'status'       => '',
                    'label'        => '',
                    'status_label' => '',
                    'type'         => '',
                    'title'        => sprintf( _n(
                        '%d post by someone else that isn’t published',
                        '%d posts by others that aren’t published',
                        $hidden,
                        'citation-reference-manager'
                    ), $hidden ),
                ];
            }
            wp_send_json_success( $out );
        }

        /**
         * Clean up: delete references that have no details and are not cited in any post,
         * whatever its status or type. Anything a draft or scheduled post cites stays.
         */
        public function ajax_cleanup_unused() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( CiteKit_Roles::MAINTAIN ) ) {
                wp_send_json_error();
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $this->recalculate_all_post_counts();
            $removed = [];
            $in_sets = ( class_exists( 'CiteKit_Reference_Sets' ) ? CiteKit_Reference_Sets::instance()->member_ids() : [] );
            foreach ( (array) $wpdb->get_results( "SELECT * FROM `{$t}`" ) as $r ) {
                if ( !$this->is_bare_reference( $r ) || isset( $this->cited_anywhere[(string) $r->uuid] ) || isset( $in_sets[(string) $r->uuid] ) ) {
                    continue;
                }
                if ( $this->uuid_in_use( (string) $r->uuid ) ) {
                    continue;
                }
                do_action( 'citekit_ref_deleted', (string) $r->uuid );
                if ( $wpdb->delete( $t, [
                    'uuid' => (string) $r->uuid,
                ], ['%s'] ) ) {
                    $removed[] = (string) $r->uuid;
                }
            }
            wp_send_json_success( [
                'removed' => $removed,
            ] );
        }

        /** A reference with nothing filled in: no title, author, year or link. */
        private function is_bare_reference( $r ) : bool {
            return !trim( (string) ($r->title ?? '') ) && !trim( (string) ($r->author ?? '') ) && !trim( (string) ($r->year ?? '') ) && !trim( (string) ($r->url ?? '') );
        }

        public function ajax_add_reference() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( CiteKit_Roles::VIEW_LIBRARY ) ) {
                wp_send_json_error();
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            $title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
            $author = sanitize_text_field( wp_unslash( $_POST['author'] ?? '' ) );
            $year = sanitize_text_field( wp_unslash( $_POST['year'] ?? '' ) );
            $url = esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) );
            if ( !$uuid || !$title ) {
                wp_send_json_error( 'Missing required fields.' );
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $exists = $wpdb->get_var( $wpdb->prepare( "SELECT uuid FROM `{$t}` WHERE uuid=%s LIMIT 1", $uuid ) );
            if ( $exists ) {
                wp_send_json_error( 'ID already in use.' );
            }
            if ( $this->free_cap_reached() ) {
                wp_send_json_error( array(
                    'message'     => sprintf( 'Reference limit reached (%d). Upgrade to CiteKit Premium for unlimited references.', self::FREE_REF_CAP ),
                    'cap_reached' => true,
                ) );
            }
            $new = [
                'uuid'   => $uuid,
                'title'  => $title,
                'author' => $author,
                'year'   => $year,
                'url'    => $url,
            ];
            $this->sync_creators( $uuid, $new );
            if ( $this->owner_column() ) {
                $new['created_by'] = get_current_user_id();
            }
            $wpdb->insert( $t, $new );
            wp_send_json_success( [
                'uuid' => $uuid,
            ] );
        }

        public function ajax_delete_reference() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( CiteKit_Roles::VIEW_LIBRARY ) ) {
                wp_send_json_error();
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            if ( !$uuid ) {
                wp_send_json_error( 'Missing UUID.' );
            }
            if ( !$this->user_can_modify_reference( $uuid ) ) {
                wp_send_json_error( __( 'You can delete only references you added.', 'citation-reference-manager' ) );
            }
            if ( $this->uuid_in_use( $uuid ) ) {
                wp_send_json_error( 'Reference is still used in one or more posts.' );
            }
            global $wpdb;
            do_action( 'citekit_ref_deleted', $uuid );
            $wpdb->delete( $wpdb->prefix . self::TABLE, [
                'uuid' => $uuid,
            ], ['%s'] );
            wp_send_json_success();
        }

        public function create_example_post() : void {
            check_admin_referer( 'citekit_create_example_post' );
            if ( !current_user_can( 'publish_posts' ) ) {
                wp_die( esc_html__( 'Sorry, you do not have permission to do this.', 'citation-reference-manager' ) );
            }
            $uuid_who = wp_generate_uuid4();
            $uuid_smith = wp_generate_uuid4();
            $content = "This is an example post created by CiteKit to demonstrate citations, bibliographies, tooltips, and footnotes.\n\n";
            $content .= "According to a 2024 WHO report, global antibiotic resistance has reached a critical threshold[cite id=\"{$uuid_who}\"]. ";
            $content .= "A separate analysis by Smith et al.[cite id=\"{$uuid_smith}\"] corroborates these findings.\n\n";
            $content .= "The research uses [tooltip tip=\"PCR\"]Polymerase Chain Reaction[/tooltip] methods throughout. ";
            $content .= "Some findings remain contested.[footnote]See the supplementary materials for the full methodology debate.[/footnote]\n\n";
            $content .= "[bibliography title=\"References\"]\n\n";
            $content .= "[footnotes]";
            $post_id = wp_insert_post( [
                'post_title'   => 'CiteKit Example Post',
                'post_content' => $content,
                'post_status'  => 'draft',
                'post_type'    => 'post',
            ] );
            if ( !$post_id || is_wp_error( $post_id ) ) {
                wp_safe_redirect( admin_url( 'admin.php?page=citekit-getting-started&citekit_error=example_failed' ) );
                exit;
            }
            global $wpdb;
            $table = $wpdb->prefix . self::TABLE;
            $owner = ( $this->owner_column() ? [
                'created_by' => get_current_user_id(),
            ] : [] );
            $wpdb->insert( $table, $owner + [
                'uuid'   => $uuid_who,
                'author' => 'World Health Organization',
                'title'  => 'Global Antimicrobial Resistance Report',
                'year'   => '2024',
                'url'    => 'https://www.who.int/',
            ] );
            $wpdb->insert( $table, $owner + [
                'uuid'   => $uuid_smith,
                'author' => 'Smith, J.',
                'title'  => 'Climate and Health',
                'year'   => '2023',
                'url'    => 'https://example.com/',
            ] );
            wp_safe_redirect( get_edit_post_link( $post_id, 'raw' ) );
            exit;
        }

        public function ajax_remove_from_post() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( CiteKit_Roles::VIEW_LIBRARY ) ) {
                wp_send_json_error();
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            $post_id = intval( $_POST['post_id'] ?? 0 );
            $remaining_uses = intval( $_POST['remaining_uses'] ?? -1 );
            if ( !$uuid || !$post_id ) {
                wp_send_json_error( 'Missing parameters.' );
            }
            if ( !current_user_can( 'edit_post', $post_id ) ) {
                wp_send_json_error( 'Permission denied.' );
            }
            $post = get_post( $post_id );
            if ( !$post ) {
                wp_send_json_error( 'Post not found.' );
            }
            $new = preg_replace(
                '/\\[cite\\s+id="' . preg_quote( $uuid, '/' ) . '"[^\\]]*]/i',
                '',
                $post->post_content,
                -1,
                $sc_hits
            );
            $new = preg_replace(
                '/<!--\\s*wp:citekit\\/cite\\s+\\{[^}]*"citationId"\\s*:\\s*"' . preg_quote( $uuid, '/' ) . '"[^}]*\\}\\s*\\/-->/i',
                '',
                $new,
                -1,
                $block_hits
            );
            $hits = $sc_hits + $block_hits;
            if ( $hits ) {
                wp_update_post( [
                    'ID'           => $post_id,
                    'post_content' => $new,
                ] );
                clean_post_cache( $post_id );
            }
            $this->update_post_count( $uuid );
            global $wpdb;
            $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_count FROM `{$wpdb->prefix}" . self::TABLE . "` WHERE uuid=%s", $uuid ) );
            if ( $remaining_uses > 0 || $this->uuid_in_use( $uuid ) ) {
                wp_send_json_success( [
                    'deleted' => false,
                    'count'   => $count,
                ] );
            }
            $in_set = class_exists( 'CiteKit_Reference_Sets' ) && isset( CiteKit_Reference_Sets::instance()->member_ids()[$uuid] );
            if ( $count === 0 && !$in_set && $this->user_can_modify_reference( $uuid ) ) {
                do_action( 'citekit_ref_deleted', $uuid );
                $wpdb->delete( $wpdb->prefix . self::TABLE, [
                    'uuid' => $uuid,
                ], ['%s'] );
                wp_send_json_success( [
                    'deleted' => true,
                ] );
            }
            wp_send_json_success( [
                'deleted' => false,
                'count'   => $count,
            ] );
        }

        private function check_url_status( string $url ) : string {
            if ( !filter_var( $url, FILTER_VALIDATE_URL ) ) {
                return 'broken';
            }
            $scheme = wp_parse_url( $url, PHP_URL_SCHEME );
            if ( !in_array( $scheme, ['http', 'https'], true ) ) {
                return 'broken';
            }
            $args = [
                'timeout'     => 8,
                'redirection' => 5,
                'user-agent'  => 'CiteKit-LinkCheck/2.0 (+https://citekit.com)',
                'sslverify'   => true,
            ];
            $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
            if ( 'doi.org' === $host || 'dx.doi.org' === $host ) {
                $resolver = wp_safe_remote_head( $url, array_merge( $args, [
                    'redirection' => 0,
                ] ) );
                if ( !is_wp_error( $resolver ) ) {
                    $code = (int) wp_remote_retrieve_response_code( $resolver );
                    if ( $code >= 300 && $code < 400 ) {
                        return 'live';
                    }
                    if ( 404 === $code ) {
                        return 'broken';
                    }
                }
            }
            $response = wp_safe_remote_head( $url, $args );
            $code = ( is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response ) );
            if ( is_wp_error( $response ) || $code >= 400 ) {
                $response = wp_safe_remote_get( $url, array_merge( $args, [
                    'limit_response_size' => 256 * KB_IN_BYTES,
                ] ) );
                $code = ( is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response ) );
            }
            if ( is_wp_error( $response ) ) {
                return 'broken';
            }
            if ( $code >= 200 && $code < 400 ) {
                return 'live';
            }
            if ( in_array( $code, [
                401,
                403,
                405,
                429
            ], true ) ) {
                return 'blocked';
            }
            return 'broken';
        }

        /** Checks one reference's stored link ("Check this link"). */
        public function ajax_check_links_batch() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( CiteKit_Roles::VIEW_LIBRARY ) ) {
                wp_send_json_error();
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            if ( !$uuid ) {
                wp_send_json_error( 'Missing parameters.' );
            }
            if ( !current_user_can( CiteKit_Roles::MAINTAIN ) && !$this->user_can_modify_reference( $uuid ) ) {
                wp_send_json_error( [
                    'message' => __( 'You can check the links of references you can edit.', 'citation-reference-manager' ),
                ] );
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $url = (string) $wpdb->get_var( $wpdb->prepare( "SELECT url FROM `{$t}` WHERE uuid = %s", $uuid ) );
            if ( '' === $url ) {
                wp_send_json_error( [
                    'message' => __( 'This reference has no link to check.', 'citation-reference-manager' ),
                ] );
            }
            $res = $this->check_and_store( $uuid, $url );
            if ( !$res['saved'] ) {
                wp_send_json_error( [
                    'message' => __( 'The link was checked, but the result could not be saved. Please try again.', 'citation-reference-manager' ),
                ] );
            }
            wp_send_json_success( $res );
        }

        /** Checks a link and stores the result; `saved` is false if the database refused the write. */
        private function check_and_store( string $uuid, string $url ) : array {
            global $wpdb;
            $status = $this->check_url_status( $url );
            $now = current_time( 'mysql' );
            $done = $wpdb->update(
                $wpdb->prefix . self::TABLE,
                [
                    'link_status'     => $status,
                    'link_checked_at' => $now,
                ],
                [
                    'uuid' => $uuid,
                ],
                ['%s', '%s'],
                ['%s']
            );
            if ( false === $done ) {
                self::log_db_failure( 'save the link check for ' . $uuid );
            }
            return [
                'uuid'       => $uuid,
                'status'     => $status,
                'checked_at' => $now,
                'saved'      => false !== $done,
            ];
        }

        /* ------------------------------------------------------------------
         * "Check links": one run per site, worked through a few links per
         * request. The run is stored, so closing the page and clicking again
         * carries on where it stopped, and a second tab joins the same run.
         * ------------------------------------------------------------------ */
        private const LINK_RUN = 'citekit_link_check_run';

        private const LINK_STEP = 'citekit_link_check_step';

        private const LINK_BATCH = 5;

        private const LINK_BUDGET = 15;

        // seconds of checking per request
        private const LINK_IDLE = 600;

        // a run untouched this long is finished, and a new click starts afresh
        /** Atomic, expiring claim on one step of the run, so two tabs never check the same links at once. */
        private function claim_link_step() : ?string {
            global $wpdb;
            $owner = wp_generate_uuid4();
            $value = $owner . '|' . (time() + 90);
            // phpcs:disable WordPress.DB.DirectDatabaseQuery
            if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LINK_STEP, $value ) ) ) {
                return $owner;
            }
            $cur = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LINK_STEP ) );
            if ( '' !== $cur && (int) (explode( '|', $cur )[1] ?? 0) < time() && 1 === (int) $wpdb->query( $wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
                $value,
                self::LINK_STEP,
                $cur
            ) ) ) {
                return $owner;
            }
            // phpcs:enable
            return null;
        }

        private function release_link_step( string $owner ) : void {
            global $wpdb;
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value LIKE %s", self::LINK_STEP, $wpdb->esc_like( $owner . '|' ) . '%' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }

        public function ajax_check_links_run() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( CiteKit_Roles::MAINTAIN ) ) {
                wp_send_json_error();
            }
            $payload = null;
            $owner = $this->claim_link_step();
            if ( null === $owner ) {
                // Another tab is checking a batch right now; this one asks again shortly.
                wp_send_json_success( [
                    'busy' => true,
                ] );
            }
            try {
                global $wpdb;
                $t = $wpdb->prefix . self::TABLE;
                $run = get_option( self::LINK_RUN );
                $restart = !empty( $_POST['restart'] );
                if ( $restart || !is_array( $run ) || time() - (int) ($run['touched'] ?? 0) > self::LINK_IDLE ) {
                    $run = [
                        'started' => current_time( 'mysql' ),
                        'touched' => time(),
                        'failed'  => [],
                    ];
                }
                $failed = array_slice( array_map( 'strval', (array) ($run['failed'] ?? []) ), 0, 500 );
                // Links not yet checked in this run, minus ones whose result couldn't be saved.
                $where = $wpdb->prepare( "url <> '' AND url IS NOT NULL AND ( link_checked_at IS NULL OR link_checked_at < %s )", $run['started'] );
                if ( $failed ) {
                    $where .= ' AND uuid NOT IN (' . implode( ',', array_map( fn( $u ) => $wpdb->prepare( '%s', $u ), $failed ) ) . ')';
                }
                $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}` WHERE url <> '' AND url IS NOT NULL" );
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $results = [];
                $deadline = microtime( true ) + self::LINK_BUDGET;
                $wpdb->last_error = '';
                $rows = $wpdb->get_results( "SELECT uuid, url FROM `{$t}` WHERE {$where} ORDER BY uuid ASC LIMIT " . self::LINK_BATCH, ARRAY_A );
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                if ( '' !== $wpdb->last_error || !is_array( $rows ) ) {
                    self::log_db_failure( 'read the links to check' );
                    $payload = null;
                    return;
                }
                foreach ( $rows as $row ) {
                    if ( $results && microtime( true ) > $deadline ) {
                        break;
                    }
                    $res = $this->check_and_store( (string) $row['uuid'], (string) $row['url'] );
                    if ( !$res['saved'] ) {
                        $failed[] = (string) $row['uuid'];
                    }
                    $results[] = $res;
                }
                $remaining = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}` WHERE " . (( $failed ? $wpdb->prepare( "url <> '' AND url IS NOT NULL AND ( link_checked_at IS NULL OR link_checked_at < %s )", $run['started'] ) . ' AND uuid NOT IN (' . implode( ',', array_map( fn( $u ) => $wpdb->prepare( '%s', $u ), $failed ) ) . ')' : $where )) );
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $done = 0 === $remaining;
                if ( $done ) {
                    delete_option( self::LINK_RUN );
                } else {
                    update_option( self::LINK_RUN, [
                        'started' => $run['started'],
                        'touched' => time(),
                        'failed'  => $failed,
                    ], false );
                }
                $payload = [
                    'results'   => $results,
                    'total'     => $total,
                    'remaining' => $remaining,
                    'failed'    => count( $failed ),
                    'done'      => $done,
                ];
            } finally {
                // wp_send_json_* exits, and exit skips finally blocks: release first, then respond.
                $this->release_link_step( $owner );
                if ( null === $payload ) {
                    wp_send_json_error( [
                        'message' => __( 'The links could not be read from the library. Please try again.', 'citation-reference-manager' ),
                    ] );
                }
            }
            wp_send_json_success( $payload );
        }

        public function add_library_menu() : void {
            $refs = CiteKit_Modules::on( 'references' );
            // The menu keeps its address whichever modules are on; without References it opens Getting Started.
            add_menu_page(
                ( $refs ? 'Citation Library' : 'CiteKit' ),
                ( $refs ? 'CiteKit Library' : 'CiteKit' ),
                ( $refs ? CiteKit_Roles::VIEW_LIBRARY : 'manage_options' ),
                'citekit-library',
                ( $refs ? [$this, 'render_library_page'] : [$this, 'render_getting_started_page'] ),
                'dashicons-book-alt',
                25
            );
            add_submenu_page(
                'citekit-library',
                ( $refs ? 'Citation Library' : 'Getting Started – CiteKit' ),
                ( $refs ? 'Library' : 'Getting Started' ),
                ( $refs ? CiteKit_Roles::VIEW_LIBRARY : 'manage_options' ),
                'citekit-library',
                ( $refs ? [$this, 'render_library_page'] : [$this, 'render_getting_started_page'] )
            );
            // Without References the menu's own entry is Getting Started; the page stays reachable by its old address.
            add_submenu_page(
                ( $refs ? 'citekit-library' : '' ),
                'Getting Started – CiteKit',
                'Getting Started',
                'manage_options',
                'citekit-getting-started',
                [$this, 'render_getting_started_page']
            );
            add_submenu_page(
                'citekit-library',
                'CiteKit Settings',
                'Settings',
                'manage_options',
                'citekit-settings',
                [$this, 'render_settings_page']
            );
            if ( !$this->is_premium_active() ) {
                add_submenu_page(
                    'citekit-library',
                    'Upgrade to CiteKit Premium',
                    'Upgrade',
                    'manage_options',
                    'citekit-upgrade',
                    [$this, 'render_upgrade_page']
                );
            }
            if ( $refs ) {
                // Keep the legacy URL reachable; Web Sync is presented under Integrations.
                add_submenu_page(
                    '',
                    'Web Sync',
                    'Web Sync',
                    'manage_options',
                    'citekit-web-sync',
                    [$this, 'render_premium_locked_sync']
                );
            }
        }

        public function order_library_menu() : void {
            global $submenu;
            if ( empty( $submenu['citekit-library'] ) ) {
                return;
            }
            $order = [
                'citekit-getting-started',
                'citekit-library',
                'citekit-reference-sets',
                'citekit-glossary',
                'citekit-browser-extension',
                'citekit-settings',
                'citekit-modules',
                'citekit-upgrade'
            ];
            $rank = array_flip( $order );
            $tail = count( $order );
            $items = $submenu['citekit-library'];
            $keyed = [];
            foreach ( $items as $i => $item ) {
                $slug = $item[2] ?? '';
                $keyed[] = [$rank[$slug] ?? $tail - 2.5, $i, $item];
            }
            usort( $keyed, static function ( $a, $b ) {
                return ( $a[0] <=> $b[0] ?: $a[1] <=> $b[1] );
            } );
            $submenu['citekit-library'] = array_values( array_map( static fn( $row ) => $row[2], $keyed ) );
        }

        public function render_upgrade_page() : void {
            if ( !current_user_can( 'manage_options' ) ) {
                return;
            }
            require plugin_dir_path( __FILE__ ) . 'includes/upgrade-page.php';
        }

        private function is_premium_active() : bool {
            return self::licensed();
        }

        /**
         * Whether premium features are available: the premium build with an active licence.
         * The free build always answers no.
         */
        public static function licensed() : bool {
            return function_exists( 'crm_fs' ) && (bool) crm_fs()->can_use_premium_code__premium_only();
        }

        public function render_premium_locked_sync() : void {
            if ( !current_user_can( 'manage_options' ) ) {
                return;
            }
            ?>
		<div class="wrap">
			<h1 style="display:flex;align-items:center;gap:10px;">Web Sync <span class="dashicons dashicons-clock" style="color:#9aa0a6;font-size:22px;width:22px;height:22px;"></span></h1>
			<div style="max-width:640px;margin-top:16px;padding:24px;border:1px solid #dcdcde;border-radius:8px;background:#fff;opacity:.7;">
				<span style="display:inline-block;font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#646970;background:#f0f0f1;border:1px solid #dcdcde;border-radius:999px;padding:3px 11px;margin:0 0 14px;">Coming soon</span>
				<p style="font-size:14px;color:#3c434a;margin:0 0 8px;">Sync your references to CiteKit Web so a single edit updates every citation across your connected sites.</p>
				<p style="font-size:13px;color:#646970;margin:0;">Web Sync is in active development and will be available through CiteKit Cloud in Integrations.</p>
			</div>
		</div>
		<?php 
        }

        public function register_settings() : void {
            register_setting( 'citekit_settings', 'citekit_bib_style', [
                'type'              => 'string',
                'sanitize_callback' => function ( $val ) {
                    $allowed = apply_filters( 'citekit_allowed_styles', self::STYLES );
                    return ( in_array( $val, $allowed, true ) ? $val : self::DEFAULT_STYLE );
                },
                'default'           => self::DEFAULT_STYLE,
            ] );
            register_setting( 'citekit_settings', 'citekit_bib_title', [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => '',
            ] );
            register_setting( 'citekit_settings', 'citekit_default_open', [
                'type'              => 'string',
                'sanitize_callback' => function ( $val ) {
                    return ( in_array( (string) $val, [
                        '0',
                        'false',
                        'no',
                        'closed'
                    ], true ) ? '0' : '1' );
                },
                'default'           => '1',
            ] );
            // The old logo preference did not grant consent to an external link.
            register_setting( 'citekit_settings', 'citekit_show_badge_link', [
                'type'              => 'string',
                'sanitize_callback' => static function ( $val ) {
                    return ( '1' === $val ? '1' : '0' );
                },
                'default'           => $this->badge_default(),
            ] );
            register_setting( 'citekit_settings', 'citekit_badge_affiliate_url', [
                'type'              => 'string',
                'sanitize_callback' => [$this, 'sanitize_badge_affiliate_url'],
                'default'           => '',
            ] );
            foreach ( ['citekit_compat_efn', 'citekit_compat_fme', 'citekit_compat_fnp'] as $ck_opt ) {
                register_setting( 'citekit_settings', $ck_opt, [
                    'type'              => 'string',
                    'sanitize_callback' => function ( $val ) {
                        return ( $val ? '1' : '0' );
                    },
                    'default'           => '0',
                ] );
            }
            register_setting( 'citekit_settings', 'citekit_delete_on_uninstall', [
                'type'              => 'boolean',
                'sanitize_callback' => function ( $val ) {
                    return ( $val ? '1' : '0' );
                },
                'default'           => '0',
            ] );
        }

        public static function masthead() : void {
            self::instance()->render_masthead();
        }

        public function render_masthead() : void {
            $plan = ( function_exists( 'crm_fs' ) && !crm_fs()->is_not_paying() ? 'Premium' : 'Free plan' );
            ?>
		<div class="ck-masthead">
			<div class="ck-mast-id">
				<span class="ck-mast-logo">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400" width="32" height="32" role="img" aria-label="CiteKit"><path fill="currentColor" d="M34 34 H122 C127 34 130 37 130 42 V46 C130 51 127 54 122 54 H84 C78 54 74 58 74 64 V332 C74 338 78 342 84 342 H122 C127 342 130 345 130 350 V354 C130 359 127 362 122 362 H34 C29 362 26 359 26 354 V42 C26 37 29 34 34 34 Z"/><path fill="currentColor" d="M253 105 L246 107 L239 113 L233 113 L220 107 L204 104 L174 107 L163 111 L146 121 L136 130 L126 143 L118 159 L112 181 L111 202 L114 224 L119 239 L128 255 L142 270 L162 282 L184 288 L217 288 L235 283 L253 273 L268 256 L273 243 L273 233 L266 230 L261 234 L254 246 L246 254 L236 260 L221 264 L210 264 L190 258 L175 245 L169 236 L163 221 L159 197 L160 170 L167 146 L173 136 L181 128 L195 121 L210 120 L229 126 L245 141 L258 164 L264 166 L269 164 L272 160 L272 156 L258 110 Z"/><path fill="currentColor" d="M366 34 H278 C273 34 270 37 270 42 V46 C270 51 273 54 278 54 H316 C322 54 326 58 326 64 V332 C326 338 322 342 316 342 H278 C273 342 270 345 270 350 V354 C270 359 273 362 278 362 H366 C371 362 374 359 374 354 V42 C374 37 371 34 366 34 Z"/></svg>
				</span>
				<span class="ck-mast-name">CiteKit<small>Reference Manager</small></span>
			</div>
			<span class="ck-mast-tag"><?php 
            echo esc_html( $plan );
            ?></span>
		</div>
		<?php 
        }

        public function render_settings_page() : void {
            $style = $this->default_style();
            $title = trim( (string) get_option( 'citekit_bib_title', '' ) );
            if ( $title === 'Works Cited' ) {
                $title = '';
            }
            $open_default = get_option( 'citekit_default_open', '1' );
            $style_labels = [
                'apa'        => 'APA 7th edition',
                'mla'        => 'MLA 9th edition',
                'chicago-ad' => 'Chicago (Author-Date)',
                'chicago-nb' => 'Chicago (Notes-Bibliography)',
                'harvard'    => 'Harvard',
                'ieee'       => 'IEEE',
                'vancouver'  => 'Vancouver',
                'ama'        => 'AMA',
                'nature'     => 'Nature',
                'web-native' => 'Web-Native',
            ];
            if ( class_exists( 'CiteKit_Citator' ) && CiteKit_Citator::style_id() !== '' && !isset( $style_labels[CiteKit_Citator::style_id()] ) ) {
                $style_labels[CiteKit_Citator::style_id()] = CiteKit_Citator::label( CiteKit_Citator::style_id() ) . ' (More styles)';
            }
            ?>
		<div class="wrap ck-wrap">
			<?php 
            $this->render_masthead();
            ?>
			<div class="ck-page-header">
				<div class="ck-page-header-left">
					<h1 class="ck-page-title">Settings</h1>
				</div>
			</div>

            <div class="ck-settings-layout">
            <?php 
            $guide_refs = CiteKit_Modules::on( 'references' );
            ?>
            <aside class="ck-settings-card ck-settings-guide" id="ck-settings-guide" aria-label="Quick setup guide">
                <div class="ck-settings-card-header">
                    <div class="ck-settings-card-title">Quick setup guide</div>
                    <div class="ck-settings-card-desc">Configure Reference Manager in a few steps. You can return to this guide at any time.</div>
                </div>
                <div class="ck-settings-card-body">
                    <?php 
            if ( $guide_refs && class_exists( 'CiteKit_Citator' ) ) {
                ?>
                        <div class="ck-guide-connection">
                            <strong>Connect to CiteKit for extended citation styles</strong>
                            <?php 
                if ( CiteKit_Citator::connected() ) {
                    ?>
                                <p>This site has a saved connection. Use Browse styles to select a repository style. To replace an invalid key, open Advanced citation settings and choose Reconnect to CiteKit.</p>
                                <a class="button" href="#citekit-more-styles">Manage connection</a>
                            <?php 
                } else {
                    ?>
                                <p>Built-in styles work without connecting. To browse the extended CSL catalog or use supported custom styles, connect this site first. If prompted, complete the Freemius opt-in and confirm your email, then return to Settings.</p>
                                <p>Connecting sends the installation ID and reference details and citation order for extended-style renders to api.citekit.com.</p>
                                <?php 
                    if ( CiteKit_Citator::optin_state() !== 'unavailable' ) {
                        ?>
                                    <a class="button button-primary" href="<?php 
                        echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=citekit_citator_connect' ), 'citekit_citator_connect' ) );
                        ?>"><?php 
                        echo esc_html( ( CiteKit_Citator::optin_state() === 'registered' ? 'Connect to CiteKit' : 'Opt in and connect' ) );
                        ?></a>
                                <?php 
                    } else {
                        ?>
                                    <a class="button" href="#citekit-more-styles">View connection instructions</a>
                                <?php 
                    }
                    ?>
                            <?php 
                }
                ?>
                        </div>
                    <?php 
            }
            ?>
                    <nav aria-label="Settings instructions"><div class="ck-guide-label">Configure each section</div><ol class="ck-guide-list">
                            <li data-guide-target="ck-settings-attribution"><details><summary>Powered by CiteKit</summary><p>optionally show a linked badge and add your affiliate link to earn commissions.</p><a class="ck-guide-jump" href="#ck-settings-attribution">Go to settings</a></details></li>
                            <?php 
            if ( $guide_refs ) {
                ?>
                                <li data-guide-target="ck-settings-bibliography"><details><summary>Bibliography</summary><p>choose a built-in citation style or connect and use Browse styles. Check the current style preview. Leave the heading blank to use the style default; choose whether lists start open or closed.</p><a class="ck-guide-jump" href="#ck-settings-bibliography">Go to settings</a></details></li>
                                <li data-guide-target="citekit-more-styles"><details><summary>Extended citation styles</summary><p>after connecting, use Advanced citation settings to choose the style language, manage supported custom CSL files, check usage and reconnect or disconnect.</p><a class="ck-guide-jump" href="#citekit-more-styles">Go to settings</a></details></li>
                            <?php 
            } else {
                ?>
                                <li data-guide-target="ck-settings-bibliography"><details><summary>Footnotes</summary><p>choose whether footnote lists start open or closed.</p><a class="ck-guide-jump" href="#ck-settings-bibliography">Go to settings</a></details></li>
                            <?php 
            }
            ?>
                            <?php 
            if ( CiteKit_Modules::on( 'footnotes' ) && class_exists( 'CiteKit_Footnote_Compat' ) ) {
                ?>
                                <li data-guide-target="ck-settings-footnote-compat"><details><summary>Footnotes from other plugins</summary><p>enable only the formats used in your existing posts. This displays compatible notes without rewriting your content.</p><a class="ck-guide-jump" href="#ck-settings-footnote-compat">Go to settings</a></details></li>
                            <?php 
            }
            ?>
                            <?php 
            if ( class_exists( 'CiteKit_Roles' ) ) {
                ?>
                                <li data-guide-target="ck-settings-roles"><details><summary>Roles and permissions</summary><p>when shown, grant each role only the CiteKit actions it needs. Administrators retain access.</p><a class="ck-guide-jump" href="#ck-settings-roles">Go to settings</a></details></li>
                            <?php 
            }
            ?>
                            <?php 
            if ( class_exists( 'CiteKit_Syntax' ) ) {
                ?>
                                <li data-guide-target="ck-settings-syntax"><details><summary>Writing with $ commands</summary><p>choose automatic conversion in the block editor or convert commands manually using the block toolbar.</p><a class="ck-guide-jump" href="#ck-settings-syntax">Go to settings</a></details></li>
                            <?php 
            }
            ?>
                            <?php 
            if ( class_exists( 'CiteKit_CPT' ) ) {
                ?>
                                <li data-guide-target="ck-settings-cpt"><details><summary>Custom Post Types</summary><p>enable citations on additional content types; posts and pages are already supported.</p><a class="ck-guide-jump" href="#ck-settings-cpt">Go to settings</a></details></li>
                            <?php 
            }
            ?>
                            <?php 
            if ( class_exists( 'CiteKit_Glossary_Schema' ) ) {
                ?>
                                <li data-guide-target="ck-settings-glossary"><details><summary>Glossary Structured Data</summary><p>enable DefinedTerm schema and select the published glossary page.</p><a class="ck-guide-jump" href="#ck-settings-glossary">Go to settings</a></details></li>
                            <?php 
            }
            ?>
                            <?php 
            if ( $guide_refs && class_exists( 'CiteKit_Companion' ) ) {
                ?>
                                <li data-guide-target="ck-settings-companion"><details><summary>Let readers cite your articles</summary><p>optionally install or activate the Cite This Article companion plugin.</p><a class="ck-guide-jump" href="#ck-settings-companion">Go to settings</a></details></li>
                            <?php 
            }
            ?>
                            <li data-guide-target="ck-settings-privacy"><details><summary>Data &amp; privacy</summary><p>leave deletion on uninstall unchecked to preserve your citation data if you reinstall.</p><a class="ck-guide-jump" href="#ck-settings-privacy">Go to settings</a></details></li>
                            <li data-guide-target="ck-settings-save"><details><summary>Save settings</summary><p>save your general changes at the bottom of the page. Citation style selections save immediately when connected.</p><a class="ck-guide-jump" href="#ck-settings-save">Go to settings</a></details></li>
                        </ol></nav>
                </div>
            </aside>

			<form method="post" action="options.php" class="ck-settings-form">
				<?php 
            settings_fields( 'citekit_settings' );
            ?>

				<?php 
            $ck_refs = CiteKit_Modules::on( 'references' );
            ?>
				<div class="ck-settings-grid">
                    <div class="ck-settings-card ck-badge-settings" id="ck-settings-attribution">
                        <div class="ck-settings-card-header">
                            <div class="ck-settings-card-title"><?php 
            esc_html_e( 'Powered by CiteKit', 'citation-reference-manager' );
            ?></div>
                            <div class="ck-settings-card-desc"><?php 
            esc_html_e( 'Choose whether to display a text badge on your published content.', 'citation-reference-manager' );
            ?></div>
                        </div>
                        <div class="ck-settings-card-body">
                            <div class="ck-setting-row">
                                <div class="ck-setting-control">
                                    <input type="hidden" name="citekit_show_badge_link" value="0">
                                    <label class="ck-check">
                                        <input type="checkbox" id="citekit_show_badge_link" name="citekit_show_badge_link" value="1" <?php 
            checked( '1', get_option( 'citekit_show_badge_link', $this->badge_default() ) );
            ?>>
                                        <?php 
            echo esc_html( ( $ck_refs ? __( '1. Enable the CiteKit badge below bibliographies and footnotes', 'citation-reference-manager' ) : __( '1. Enable the CiteKit badge below footnotes', 'citation-reference-manager' ) ) );
            ?>
                                    </label>
                                    <p class="ck-setting-hint"><?php 
            echo esc_html( ( $ck_refs ? __( 'Displays “Bibliography generated by CiteKit” below your bibliography. Optional; your citations work without it.', 'citation-reference-manager' ) : __( 'Displays “Footnotes generated by CiteKit” below your footnotes. Optional; your footnotes work without it.', 'citation-reference-manager' ) ) );
            ?></p>
                                    <div class="ck-badge-affiliate">
                                        <label class="ck-setting-label" for="citekit_badge_affiliate_url"><?php 
            esc_html_e( 'Affiliate User ID (optional)', 'citation-reference-manager' );
            ?></label>
                                        <p class="ck-setting-hint ck-setting-hint--first"><strong><?php 
            esc_html_e( 'Earn when you promote CiteKit to your readers.', 'citation-reference-manager' );
            ?></strong></p>
                                        <?php 
            $ck_affiliate_join = ( function_exists( 'crm_fs' ) && crm_fs()->has_affiliate_program() && !crm_fs()->is_activation_mode() ? crm_fs()->_get_admin_page_url( 'affiliation' ) : '' );
            ?>
<div class="ck-affiliate-flow" data-ck-affiliate-flow data-checkbox="citekit_show_badge_link" data-input="citekit_badge_affiliate_url" data-saved-enabled="<?php 
            echo ( '1' === get_option( 'citekit_show_badge_link', $this->badge_default() ) ? '1' : '0' );
            ?>" data-saved-url="<?php 
            echo esc_attr( self::badge_affiliate_user_id( get_option( 'citekit_badge_affiliate_url', '' ) ) );
            ?>" data-redirect="https://citekit.com/recommend/bibliography-generator/" data-direct="<?php 
            echo esc_url( add_query_arg( [
                'utm_source' => 'citekit-badge',
                'utm_medium' => 'referral',
            ], 'https://citekit.com/' ) );
            ?>" data-off="<?php 
            esc_attr_e( 'Badge is off. No public link will appear.', 'citation-reference-manager' );
            ?>" data-on="<?php 
            esc_attr_e( 'Badge is on in this preview. Save settings to apply.', 'citation-reference-manager' );
            ?>" data-invalid="<?php 
            esc_attr_e( 'Enter a valid numeric User ID (not your Affiliate ID).', 'citation-reference-manager' );
            ?>" data-basic="<?php 
            esc_attr_e( 'Direct CiteKit link — no affiliate commissions.', 'citation-reference-manager' );
            ?>" data-draft="<?php 
            esc_attr_e( 'User ID entered. Enable the badge and save settings to apply.', 'citation-reference-manager' );
            ?>" data-saved="<?php 
            esc_attr_e( 'Saved User ID is ready to test.', 'citation-reference-manager' );
            ?>">
    <p class="ck-affiliate-steps"><strong>2.</strong> <?php 
            esc_html_e( 'Join the affiliate program, then enter the User ID associated with your approved account. No account is required to display the badge.', 'citation-reference-manager' );
            ?></p>
    <?php 
            if ( $ck_affiliate_join ) {
                ?>
    <p class="ck-affiliate-actions"><a class="button button-secondary" href="<?php 
                echo esc_url( $ck_affiliate_join );
                ?>" target="_blank" rel="noopener noreferrer"><?php 
                esc_html_e( 'Open Affiliate Program', 'citation-reference-manager' );
                ?> &rarr;</a></p>
    <?php 
            } else {
                ?>
    <p class="ck-affiliate-small"><?php 
                esc_html_e( 'The affiliate application is unavailable. Complete plugin setup and check the Affiliate Program menu.', 'citation-reference-manager' );
                ?></p>
    <?php 
            }
            ?>
    <p class="ck-affiliate-small"><?php 
            esc_html_e( 'After approval, open Affiliate Program to retrieve your User ID. Review the ID below and save your settings.', 'citation-reference-manager' );
            ?></p>

                                        <input type="text" name="citekit_badge_affiliate_url" id="citekit_badge_affiliate_url" class="ck-settings-input" value="<?php 
            echo esc_attr( apply_filters( 'ck_rm_partner_prefill', self::badge_affiliate_user_id( get_option( 'citekit_badge_affiliate_url', '' ) ) ) );
            ?>" placeholder="Enter your User ID" inputmode="numeric" pattern="[1-9][0-9]{0,19}" maxlength="20" autocomplete="off" aria-describedby="ck-badge-affiliate-hint">
                                        <p id="ck-badge-affiliate-hint" class="ck-setting-hint"><?php 
            esc_html_e( 'Enter your numeric User ID. Leave blank to link directly to CiteKit. Only used when the badge is enabled.', 'citation-reference-manager' );
            ?></p>
                                        <?php 
            settings_errors( 'citekit_badge_affiliate_url' );
            ?>
<div class="ck-affiliate-preview" aria-label="<?php 
            esc_attr_e( 'Live attribution preview', 'citation-reference-manager' );
            ?>">
    <strong>3. <?php 
            esc_html_e( 'Preview and save', 'citation-reference-manager' );
            ?></strong>
    <div class="ck-affiliate-example ck-affiliate-rm"><div class="ck-affiliate-example-body"><strong><?php 
            echo esc_html( ( $ck_refs ? __( 'References', 'citation-reference-manager' ) : __( 'Footnotes', 'citation-reference-manager' ) ) );
            ?></strong><p><?php 
            echo esc_html( ( $ck_refs ? __( '1. Author, A. (2026). Example publication.', 'citation-reference-manager' ) : __( '1. An example explanatory footnote.', 'citation-reference-manager' ) ) );
            ?></p></div><div class="ck-affiliate-example-credit" data-ck-preview-credit hidden><span><?php 
            echo esc_html( ( $ck_refs ? __( 'Bibliography generated by CiteKit', 'citation-reference-manager' ) : __( 'Footnotes generated by CiteKit', 'citation-reference-manager' ) ) );
            ?></span></div></div>
    <p data-ck-preview-state class="ck-affiliate-small" role="status"></p>
    <p data-ck-link-state class="ck-affiliate-small"></p>
    <p class="ck-affiliate-actions"><a data-ck-test class="button button-secondary" target="_blank" rel="noopener" aria-disabled="true"><?php 
            esc_html_e( 'Test link', 'citation-reference-manager' );
            ?></a><button class="button button-primary" type="submit"><?php 
            esc_html_e( 'Save settings', 'citation-reference-manager' );
            ?></button></p>
    <p class="ck-affiliate-small"><?php 
            esc_html_e( 'Testing opens your recommendation link in a new tab, even before saving. It does not verify approval, commission eligibility or a completed sale.', 'citation-reference-manager' );
            ?></p>
    <noscript><p><?php 
            esc_html_e( 'Enable JavaScript to preview and test links before saving.', 'citation-reference-manager' );
            ?></p></noscript>
</div>
</div>
                                        <p class="ck-setting-hint"><?php 
            esc_html_e( 'If you use an affiliate link, clearly disclose your commission relationship to readers near the badge where required.', 'citation-reference-manager' );
            ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
					<div class="ck-settings-card" id="ck-settings-bibliography">
						<div class="ck-settings-card-header">
							<?php 
            if ( $ck_refs ) {
                ?>
								<div class="ck-settings-card-title">Bibliography</div>
								<div class="ck-settings-card-desc">The citation style and heading for bibliographies, and how lists first appear on a post.</div>
							<?php 
            } else {
                ?>
								<div class="ck-settings-card-title">Footnotes</div>
								<div class="ck-settings-card-desc">How the list of footnotes at the end of a post looks.</div>
							<?php 
            }
            ?>
						</div>
						<div class="ck-settings-card-body">
							<?php 
            if ( !$ck_refs ) {
                ?>
								<?php 
                // Kept as they are while References is off, so saving this page doesn't clear them.
                ?>
								<input type="hidden" name="citekit_bib_style" value="<?php 
                echo esc_attr( (string) get_option( 'citekit_bib_style', $style ) );
                ?>">
								<input type="hidden" name="citekit_bib_title" value="<?php 
                echo esc_attr( (string) get_option( 'citekit_bib_title', '' ) );
                ?>">
								<input type="hidden" name="citekit_citator_style" value="<?php 
                echo esc_attr( (string) get_option( 'citekit_citator_style', '' ) );
                ?>">
								<input type="hidden" name="citekit_citator_locale" value="<?php 
                echo esc_attr( (string) get_option( 'citekit_citator_locale', '' ) );
                ?>">
							<?php 
            } else {
                ?>
							<div class="ck-setting-row">
								<label class="ck-setting-label" for="citekit_bib_style">Citation style</label>
								<div class="ck-setting-control">
									<div class="ck-style-pick">
									<select name="citekit_bib_style" id="citekit_bib_style" class="ck-settings-select">
										<?php 
                foreach ( $style_labels as $val => $label ) {
                    ?>
											<option value="<?php 
                    echo esc_attr( $val );
                    ?>" <?php 
                    selected( $style, $val );
                    ?>>
												<?php 
                    echo esc_html( $label );
                    ?>
											</option>
										<?php 
                }
                ?>
									</select>
									<?php 
                if ( class_exists( 'CiteKit_Citator' ) && CiteKit_Citator::connected() ) {
                    ?>
										<button type="button" class="button ck-citator-browse-button" id="ck-citator-browse-open">Browse styles</button>
										</div>
										<p class="ck-setting-hint">Choose a built-in style or browse more styles. Your selection saves immediately.</p>
									<?php 
                } else {
                    ?>
										</div>
									<?php 
                }
                ?>
									<?php 
                if ( $this->is_premium_active() ) {
                    ?>
										<p class="ck-setting-hint">Change it for one post in the editor's Citation Style panel, or with <code>[bibliography style="mla"]</code>.</p>
									<?php 
                }
                ?>
								</div>
							</div>
							<?php 
                if ( class_exists( 'CiteKit_Citator' ) ) {
                    CiteKit_Citator::instance()->settings_rows();
                }
                ?>
							<div class="ck-setting-row">
								<label class="ck-setting-label" for="citekit_bib_title">Bibliography heading</label>
								<div class="ck-setting-control">
									<input type="text" name="citekit_bib_title" id="citekit_bib_title"
									       value="<?php 
                echo esc_attr( $title );
                ?>"
									       class="ck-settings-input"
									       placeholder="<?php 
                echo esc_attr( self::style_heading( $style ) );
                ?>">
									<p class="ck-setting-hint">Leave blank to use the citation style's usual heading. Change it for one post with <code>[bibliography title="References"]</code>.</p>
								</div>
							</div>
							<?php 
            }
            ?>
							<div class="ck-setting-row">
								<label class="ck-setting-label" for="citekit_default_open">Lists start</label>
								<div class="ck-setting-control">
									<select name="citekit_default_open" id="citekit_default_open" class="ck-settings-select">
										<option value="1" <?php 
            selected( $open_default, '1' );
            ?>>Open</option>
										<option value="0" <?php 
            selected( $open_default, '0' );
            ?>>Closed</option>
									</select>
									<p class="ck-setting-hint"><?php 
            echo ( $ck_refs ? 'Whether bibliographies and footnote lists start open or closed.' : 'Whether footnote lists start open or closed.' );
            ?> Change it for one list with <code>[footnotes open="0"]</code>.</p>
								</div>
							</div>

						</div>
					</div>
				</div>

				<?php 
            if ( class_exists( 'CiteKit_Footnote_Compat' ) ) {
                CiteKit_Footnote_Compat::render_settings_card();
            }
            ?>

				<?php 
            if ( $ck_refs && class_exists( 'CiteKit_Companion' ) ) {
                CiteKit_Companion::render( 'settings' );
            }
            ?>

				<?php 
            do_action( 'citekit_settings_cards' );
            ?>

				<div class="ck-settings-card" id="ck-settings-privacy">
					<div class="ck-settings-card-header">
						<div class="ck-settings-card-title">Data &amp; privacy</div>
						<div class="ck-settings-card-desc">What happens to your citation data when the plugin is deleted.</div>
					</div>
					<div class="ck-settings-card-body">
						<div class="ck-setting-row">
							<label class="ck-setting-label">On uninstall</label>
							<div class="ck-setting-control">
								<label class="ck-check">
									<input type="checkbox" name="citekit_delete_on_uninstall" value="1"
										<?php 
            checked( '1', get_option( 'citekit_delete_on_uninstall', '0' ) );
            ?>>
									Delete all citation data when the plugin is uninstalled
								</label>
								<p class="ck-setting-hint">Deleting the plugin then permanently removes your Reference Library and everything stored with it. Leave this off to keep your data if you reinstall.</p>
							</div>
						</div>
					</div>
				</div>

				<div class="ck-settings-footer" id="ck-settings-save">
					<?php 
            submit_button(
                'Save settings',
                'primary ck-btn ck-btn-primary',
                'submit',
                false
            );
            ?>
				</div>
			</form>
            </div>
            <script>
            (function () {
                const guide = document.getElementById('ck-settings-guide');
                if (!guide) return;
                const items = Array.from(guide.querySelectorAll('[data-guide-target]'));
                const entries = items.map(function (item) {
                    const target = document.getElementById(item.dataset.guideTarget);
                    if (!target) { item.hidden = true; return null; }
                    return {item: item, target: target};
                }).filter(Boolean);
                let pending = false;
                function highlight() {
                    pending = false;
                    const visible = entries.filter(function (entry) { return entry.target.getClientRects().length; });
                    let current = null;
                    visible.forEach(function (entry) {
                        if (entry.target.getBoundingClientRect().top <= 120) current = entry;
                    });
                    if (!current) current = visible[0];
                    entries.forEach(function (entry) {
                        const active = entry === current;
                        entry.item.classList.toggle('is-current', active);
                        const link = entry.item.querySelector('.ck-guide-jump');
                        if (active) link.setAttribute('aria-current', 'location');
                        else link.removeAttribute('aria-current');
                    });
                }
                function schedule() { if (!pending) { pending = true; requestAnimationFrame(highlight); } }
                window.addEventListener('scroll', schedule, {passive: true});
                window.addEventListener('resize', schedule);
                highlight();
            })();
            </script>

		</div>
		<?php 
        }

        public function render_getting_started_page() : void {
            if ( !CiteKit_Modules::on( 'references' ) ) {
                $this->render_footnotes_start();
                return;
            }
            ?>

		<div class="ck-gs-wrap">
			<?php 
            $this->render_masthead();
            ?>
			<?php 
            $this->render_module_choice();
            ?>
			<?php 
            $ck_done = $this->setup_steps();
            $ck_refs = $ck_done['source'];
            $ck_cited = $ck_done['cited'];
            $ck_bibs = $ck_done['bib'];
            $ck_step = ( !$ck_refs ? 1 : (( !$ck_cited ? 2 : (( !$ck_bibs ? 3 : 0 )) )) );
            ?>
			<section class="ck-act">
				<div class="ck-act-eyebrow">
					<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 1.5l1.9 4 4.4.6-3.2 3 .8 4.4L8 11.4 4.1 13.5l.8-4.4-3.2-3 4.4-.6z"/></svg>
					Your first citation
				</div>
				<h1 class="ck-act-h"><?php 
            echo esc_html( ( 0 === $ck_step ? 'Your library, your citations and your bibliography are all working' : (( 1 === $ck_step ? 'Start by adding one source' : 'You\'re one step from a working bibliography' )) ) );
            ?></h1>
				<p class="ck-act-sub">Three things make a cited article.</p>

				<div class="ck-act-steps">

					<div class="ck-act-step <?php 
            echo ( $ck_refs ? 'is-done' : (( 1 === $ck_step ? 'is-now' : '' )) );
            ?>">
						<div class="ck-act-top">
							<span class="ck-act-dot"><?php 
            echo ( $ck_refs ? '&#10003;' : '1' );
            ?></span>
							<h3>Add a source</h3>
						</div>
						<p>Paste a DOI, PubMed ID, ISBN, URL or YouTube link and the details fill themselves in.</p>
						<?php 
            if ( !$ck_refs ) {
                ?>
							<a class="ck-l2-btn ck-l2-btn--key" href="<?php 
                echo esc_url( admin_url( 'admin.php?page=citekit-library' ) );
                ?>">Open the library</a>
						<?php 
            }
            ?>
					</div>

					<div class="ck-act-step <?php 
            echo ( $ck_cited ? 'is-done' : (( 2 === $ck_step ? 'is-now' : '' )) );
            ?>">
						<div class="ck-act-top">
							<span class="ck-act-dot"><?php 
            echo ( $ck_cited ? '&#10003;' : '2' );
            ?></span>
							<h3>Cite it in a post</h3>
						</div>
						<p>Drop <code>[cite]</code> after the sentence it supports, then pick the source from the editor sidebar.</p>
						<?php 
            if ( !$ck_cited && 2 === $ck_step ) {
                ?>
							<a class="ck-l2-btn ck-l2-btn--key" href="<?php 
                echo esc_url( admin_url( 'post-new.php' ) );
                ?>">Open a post to cite</a>
						<?php 
            } elseif ( !$ck_cited ) {
                ?>
							<span class="ck-act-count">Waiting on your first source</span>
						<?php 
            }
            ?>
					</div>

					<div class="ck-act-step <?php 
            echo ( $ck_bibs ? 'is-done' : (( 3 === $ck_step ? 'is-now' : '' )) );
            ?>">
						<div class="ck-act-top">
							<span class="ck-act-dot"><?php 
            echo ( $ck_bibs ? '&#10003;' : '3' );
            ?></span>
							<h3>Publish the list</h3>
						</div>
						<p>Add <code>[bibliography]</code> at the end. Every source you cited is collected and formatted.</p>
						<?php 
            if ( !$ck_bibs && 3 === $ck_step ) {
                ?>
							<a class="ck-l2-btn ck-l2-btn--key" href="<?php 
                echo esc_url( admin_url( 'edit.php' ) );
                ?>">Add it to a post</a>
						<?php 
            } elseif ( !$ck_bibs ) {
                ?>
							<span class="ck-act-count">Waiting on your first citation</span>
						<?php 
            }
            ?>
					</div>

				</div>

				<?php 
            if ( 0 === $ck_step && class_exists( 'CiteKit_Companion' ) ) {
                CiteKit_Companion::render( 'getting-started' );
            }
            ?>

				<div class="ck-act-foot">
					<a href="<?php 
            echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=citekit_create_example_post' ), 'citekit_create_example_post' ) );
            ?>">Create an example post</a>
					<a href="<?php 
            echo esc_url( admin_url( 'admin.php?page=citekit-settings' ) );
            ?>">Settings</a>
				</div>
			</section>

			<?php 
            $ck_premium = $this->is_premium_active();
            $ck_features = [
                [
                    'group' => 'Reference Manager',
                ],
                [
                    'title' => 'In-Post Reference Search',
                    'desc'  => 'Search your Reference Library and insert a predefined reference right from the post editor, instead of re-entering sources.',
                    'url'   => admin_url( 'post-new.php' ),
                    'icon'  => 'dashicons-search',
                ],
                [
                    'title' => 'Global Citation Editing',
                    'desc'  => 'Edit a reference from your Reference Library and the change propagates to every post that cites it.',
                    'url'   => admin_url( 'admin.php?page=citekit-library' ),
                    'icon'  => 'dashicons-edit',
                ],
                [
                    'title' => 'Multi-Style Switching',
                    'desc'  => 'Give any post its own citation style — APA on one article, MLA on another — instead of one style for the whole site.',
                    'url'   => admin_url( 'post-new.php' ),
                    'icon'  => 'dashicons-randomize',
                ],
                [
                    'title' => 'Rich Footnotes & Tooltips',
                    'desc'  => 'A native rich footnote and tooltip editor: add formatting, links, lists, images, alt text, and captions directly in WordPress, without writing custom markup.',
                    'url'   => admin_url( 'post-new.php' ),
                    'icon'  => 'dashicons-editor-bold',
                ],
                [
                    'title' => 'Custom Post Types',
                    'desc'  => 'Use CiteKit on all posts, pages, and custom post types, and apply a custom-built citation style per post.',
                    'url'   => admin_url( 'admin.php?page=citekit-settings' ),
                    'icon'  => 'dashicons-admin-post',
                ],
                [
                    'group' => 'Publishing',
                ],
                [
                    'title' => 'Publish to enabled custom post types',
                    'desc'  => 'Submit referenced publications from Google Docs to enabled custom post types, subject to your publishing key permissions and WordPress user capabilities.',
                    'url'   => admin_url( 'admin.php?page=citekit-browser-extension' ),
                    'icon'  => 'dashicons-upload',
                ],
                [
                    'group' => 'SEO',
                ],
                [
                    'title' => 'Source Schema (JSON-LD)',
                    'desc'  => 'Output schema.org / JSON-LD data for every cited source so search engines can read, verify, and credit them.',
                    'url'   => admin_url( 'post-new.php' ),
                    'icon'  => 'dashicons-networking',
                ],
                [
                    'group' => 'Glossary',
                ],
                [
                    'title' => 'Glossary Sync',
                    'desc'  => 'Keep your glossary in a Google Sheet and let the site follow it on a schedule. A broken row never takes the live glossary down.',
                    'url'   => admin_url( 'admin.php?page=citekit-glossary' ),
                    'icon'  => 'dashicons-update',
                ],
                [
                    'title' => 'Multiple Glossaries',
                    'desc'  => 'Run more than one glossary, each with its own page, URLs, sync source and structured data.',
                    'url'   => admin_url( 'admin.php?page=citekit-glossary' ),
                    'icon'  => 'dashicons-book',
                ],
                [
                    'title' => 'Glossary Term Control',
                    'desc'  => 'Formatted definitions and images on term pages, per-term SEO, auto-linking rules per post type, and a usage report.',
                    'url'   => admin_url( 'admin.php?page=citekit-glossary' ),
                    'icon'  => 'dashicons-text-page',
                ]
            ];
            ?>
			<div class="ck-gs-layout">
			<aside class="ck-gs-rail">
			<div class="ck-gs-rail-title">Serious citations for serious publishers</div>
			<style>
				.ck-gs-layout { display:grid; grid-template-columns:70% 30%; gap:0; align-items:start; }
				.ck-gs-main { grid-column:1; grid-row:1; min-width:0; padding-right:36px; }
				.ck-gs-rail { grid-column:2; grid-row:1; position:sticky; top:52px; max-height:calc(100vh - 72px); overflow-y:auto; padding-left:36px; border-left:1px solid #d8d5c8; }
				.ck-gs-rail-title { font-family:'Spectral',Georgia,serif; font-size:22px; font-weight:600; color:#1a1a1a; margin:0; padding-bottom:18px; border-bottom:1px solid #d8d5c8; line-height:1.25; }
				.ck-gs-prem-grid { display:block; margin:0; }
				.ck-gs-prem-group { margin:0; padding:18px 0 0; }
				.ck-gs-prem-group:first-child { padding-top:6px; }
				.ck-gs-prem-group h3 { margin:0 0 2px; font-family:'JetBrains Mono',ui-monospace,SFMono-Regular,monospace; font-size:11px; font-weight:600; letter-spacing:.1em; text-transform:uppercase; color:#6b6b6b; }
				.ck-gs-prem-card { display:flex; flex-direction:column; gap:8px; padding:18px 0; border-bottom:1px solid #e8e6dd; background:none; border-radius:0; text-decoration:none; color:#1a1a1a; }
				.ck-gs-prem-card:last-child { border-bottom:0; }
				a.ck-gs-prem-card:hover { color:#0f5e56; }
				.ck-gs-prem-head { display:flex; align-items:center; gap:10px; }
				.ck-gs-prem-card .dashicons { color:#0f5e56; font-size:19px; width:19px; height:19px; flex:0 0 auto; }
				.ck-gs-prem-card h4 { margin:0; font-size:14px; font-weight:600; display:flex; align-items:center; gap:6px; }
				.ck-gs-prem-card p { margin:0; font-size:12.5px; line-height:1.5; color:#5c5c5c; max-width:340px; }
				.ck-gs-prem-card.locked { pointer-events:none; }
				.ck-gs-prem-lock { font-size:10px; font-weight:600; letter-spacing:.02em; color:#8a6d3b; background:#f5ecd7; border-radius:4px; padding:1px 6px; }
				@media (max-width:1100px){ .ck-gs-layout{ grid-template-columns:1fr; } .ck-gs-main{ grid-column:1; grid-row:1; padding-right:0; } .ck-gs-rail{ grid-column:1; grid-row:2; position:static; margin-top:24px; padding-left:0; padding-top:24px; border-left:0; border-top:1px solid #d8d5c8; } }
			</style>
			<div class="ck-gs-prem-grid">
				<?php 
            foreach ( $ck_features as $f ) {
                if ( isset( $f['group'] ) ) {
                    echo '<div class="ck-gs-prem-group"><h3>' . esc_html( $f['group'] ) . '</h3></div>';
                    continue;
                }
                $locked = !$ck_premium;
                if ( $locked ) {
                    echo '<div class="ck-gs-prem-card locked">';
                } else {
                    echo '<a href="' . esc_url( $f['url'] ) . '" class="ck-gs-prem-card">';
                }
                ?>
						<span class="ck-gs-prem-head">
							<span class="dashicons <?php 
                echo esc_attr( $f['icon'] );
                ?>"></span>
							<h4><?php 
                echo esc_html( $f['title'] );
                if ( $locked ) {
                    ?> <span class="ck-gs-prem-lock">Premium</span><?php 
                }
                ?></h4>
						</span>
						<p><?php 
                echo esc_html( $f['desc'] );
                ?></p>
					<?php 
                echo ( $locked ? '</div>' : '</a>' );
                ?>
				<?php 
            }
            ?>
			</div>
			</aside>
			<div class="ck-gs-main">

			<div class="ck-gs-section-title">Step-by-step walkthrough</div>
			<div class="ck-slideshow">
				<div class="ck-slides" id="ckSlides">

					<!-- Slide 1: Insert a citation -->
					<div class="ck-slide active" id="ck-slide-0">
						<div class="ck-slide-content">
							<div class="ck-slide-num">1</div>
							<h3>Insert an inline citation</h3>
							<p>Place <code>[cite]</code> anywhere in your post content — in the classic editor or block editor — right after the text you're supporting with a source. CiteKit automatically assigns a unique stable ID to each citation the moment the post is saved.</p>
							<p>You can also assign your own memorable ID, like <code>who-2024</code>, to make citations reusable and easy to identify across your site.</p>
							<div class="ck-slide-code">
								[cite]<br>
								[cite id="who-2024"]<br>
								[cite id="smith-climate-2023"]
							</div>
						</div>
						<div class="ck-slide-visual">
							<div class="ck-slide-visual-label">Preview</div>
							<div class="ck-mock-prose">
								According to a 2024 WHO report, global antibiotic resistance has reached a critical threshold<span class="ck-mock-cite">[2]</span>. A separate analysis by Smith et al.<span class="ck-mock-cite">[1]</span> corroborates these findings. Earlier data from a 2019 bulletin<span class="ck-mock-cite">[3]</span> suggested the trend was already emerging.
							</div>
						</div>
					</div>

					<!-- Slide 2: Source details -->
					<div class="ck-slide" id="ck-slide-1">
						<div class="ck-slide-content">
							<div class="ck-slide-num">2</div>
							<h3>Add the source details</h3>
							<p>In the block editor, click a citation to open <strong>Edit CiteKit Citation</strong>. Look the source up by DOI, ISBN, PubMed ID or URL, or fill in the author, title, date and link yourself.</p>
							<p>Details are saved to your <a href="<?php 
            echo esc_url( admin_url( 'admin.php?page=citekit-library' ) );
            ?>">Reference Library</a> and shared by every post that cites the same source. You can edit them there from any editor.</p>
						</div>
						<div class="ck-slide-visual">
							<div class="ck-slide-visual-label">Edit CiteKit Citation</div>
							<div class="ck-mock-metabox">
								<div class="ck-mock-metabox-head">Source details</div>
								<div class="ck-mock-metabox-row">
									<span class="ck-mock-id">Author</span>
									<input class="ck-mock-field" value="World Health Organization" readonly>
								</div>
								<div class="ck-mock-metabox-row">
									<span class="ck-mock-id">Title</span>
									<input class="ck-mock-field" value="Global Antimicrobial Resistance Report" readonly>
								</div>
								<div class="ck-mock-metabox-row">
									<span class="ck-mock-id">Year</span>
									<input class="ck-mock-field" value="2024" readonly>
								</div>
								<div class="ck-mock-metabox-row">
									<span class="ck-mock-id">URL</span>
									<input class="ck-mock-field" value="https://www.who.int/" readonly>
								</div>
							</div>
						</div>
					</div>

					<!-- Slide 3: Bibliography -->
					<div class="ck-slide" id="ck-slide-2">
						<div class="ck-slide-content">
							<div class="ck-slide-num">3</div>
							<h3>Auto-generate a bibliography</h3>
							<p>Drop <code>[bibliography]</code> at the end of your post. CiteKit collects every <code>[cite]</code> shortcode in the current post, looks up their metadata, and renders a formatted reference list automatically.</p>
							<p>Override the style or title per-post — or set your site-wide default in <a href="<?php 
            echo esc_url( admin_url( 'admin.php?page=citekit-settings' ) );
            ?>">Settings</a>.</p>
							<div class="ck-slide-code">
								[bibliography]<br>
								[bibliography style="mla" title="Article Sources"]<br>
								[bibliography style="chicago-ad"]
							</div>
						</div>
						<div class="ck-slide-visual">
							<div class="ck-slide-visual-label">Rendered Output</div>
							<div class="ck-mock-bib">
								<div class="ck-mock-bib-title">Article Sources</div>
								<ol>
									<li>World Health Organization. (2024). <em>Global Antimicrobial Resistance Report.</em></li>
									<li>Smith, J. (2023). <em>Climate and Health.</em></li>
								</ol>
							</div>
						</div>
					</div>

					<!-- Slide 4: Reference Library -->
					<div class="ck-slide" id="ck-slide-3">
						<div class="ck-slide-content">
							<div class="ck-slide-num">4</div>
							<h3>Manage everything in the Reference Library</h3>
							<p>The <strong>CiteKit Library</strong> gives you a bird's-eye view of every citation used anywhere on your site. See which posts cite each reference, check whether source URLs are still live, and add new references with custom IDs directly from the library.</p>
							<p>The <strong>Link Health Checker</strong> pings each URL and marks it as Live, Broken, or Unchecked — so you can find dead links before your readers do.</p>
						</div>
						<div class="ck-slide-visual">
							<div class="ck-slide-visual-label">Library View</div>
							<div class="ck-mock-library">
								<div class="ck-mock-lib-row">
									<span class="ck-mock-lib-title">Global Antimicrobial Report</span>
									<span class="ck-mock-lib-badge live"><span class="ck-mock-dot"></span>Live</span>
								</div>
								<div class="ck-mock-lib-row">
									<span class="ck-mock-lib-title">Climate and Health, 2023</span>
									<span class="ck-mock-lib-badge live"><span class="ck-mock-dot"></span>Live</span>
								</div>
								<div class="ck-mock-lib-row">
									<span class="ck-mock-lib-title">WHO Bulletin 2019</span>
									<span class="ck-mock-lib-badge broken"><span class="ck-mock-dot"></span>Broken</span>
								</div>
								<div class="ck-mock-lib-row">
									<span class="ck-mock-lib-title">Smith et al. Meta-Analysis</span>
									<span class="ck-mock-lib-badge unchecked"><span class="ck-mock-dot"></span>Unchecked</span>
								</div>
							</div>
						</div>
					</div>

					<!-- Slide 5: Tooltips & Footnotes -->
						<div class="ck-slide" id="ck-slide-4">
						<div class="ck-slide-content">
							<div class="ck-slide-num">5</div>
							<h3>Add tooltips and footnotes</h3>
							<p>Write an inline definition either way round, whichever reads better in your text:</p>
							<p><code>[tooltip tip="Term"]Definition[/tooltip]</code> &mdash; the <code>tip</code> attribute is the visible underlined term, and the content between the tags is the definition shown on hover.<br>
							<code>[tooltip definition="Definition"]Term[/tooltip]</code> &mdash; the <code>definition</code> attribute is the hover text, and the content is the visible term.</p>
							<p>Both produce the same output. Add <code>style="dotted"</code> for a dotted underline, or <code>style="*"</code> to render a superscript symbol instead (in which case the content becomes the popup).</p>
							<p>For numbered footnotes, use <code>[footnote]...[/footnote]</code>. Each footnote gets an auto-numbered superscript marker with a hover popup, and <code>[footnotes]</code> (or the Footnotes by CiteKit block) at the end of the post renders the full list with back-links.</p>
							<div class="ck-slide-code">
								The system is [tooltip tip="FOSS"]Free and Open Source Software[/tooltip], meaning anyone can contribute.[footnote]See the GNU project for the canonical FOSS definition.[/footnote]<br><br>
								[footnotes]
							</div>
						</div>
						<div class="ck-slide-visual">
							<div class="ck-slide-visual-label">Rendered output — hover over FOSS or the footnote number</div>
							<div class="ck-mock-prose">
								The system is <strong><span class="ck-fn" tabindex="0" style="border-bottom:1px dashed currentColor;cursor:help">FOSS<span class="ck-fn-popup">Free and Open Source Software</span></span></strong>, meaning anyone can contribute.<span class="ck-fn" tabindex="0"><sup>1</sup><span class="ck-fn-popup">See the GNU project for the canonical FOSS definition.</span></span>
							</div>
							<div class="ck-tooltip-hover-hint">
								<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6" stroke="currentColor" stroke-width="1.3"/><path d="M8 7v4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/><circle cx="8" cy="4.8" r=".6" fill="currentColor"/></svg>
								Hover over the underlined FOSS or the footnote <sup>1</sup> above
							</div>
						</div>
					</div>

				</div><!-- .ck-slides -->

				<!-- Navigation -->
				<div class="ck-slide-nav">
					<button class="ck-slide-nav-btn" id="ckSlidePrev" disabled>
						<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M10 3L5 8l5 5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
						Previous
					</button>
					<div class="ck-slide-dots" id="ckSlideDots">
						<button class="ck-dot-btn active" data-slide="0"></button>
						<button class="ck-dot-btn" data-slide="1"></button>
						<button class="ck-dot-btn" data-slide="2"></button>
						<button class="ck-dot-btn" data-slide="3"></button>
						<button class="ck-dot-btn" data-slide="4"></button>
					</div>
					<button class="ck-slide-nav-btn primary" id="ckSlideNext">
						Next
						<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M6 3l5 5-5 5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</button>
				</div>
			</div><!-- .ck-slideshow -->

			<!-- Definitions — disambiguate CiteKit's four features -->
			<div class="ck-gs-section-title">What's the difference? Citations, tooltips, footnotes & bibliographies</div>
			<p class="ck-gs-section-intro">CiteKit gives you four distinct tools for referencing sources and explaining terms. Each has a specific purpose and a specific visual treatment. Use this section to decide which one you need.</p>

			<div class="ck-def-grid">

				<!-- Citations -->
				<div class="ck-def-card">
					<div class="ck-def-header">
						<div class="ck-def-badge" style="background:#dbeafe;color:#1d4ed8;">[1]</div>
						<h4>Citations</h4>
					</div>
					<p class="ck-def-purpose"><strong>Purpose:</strong> Reference an external source — a book, article, study, or website you're drawing from.</p>
					<p class="ck-def-looks"><strong>Looks like:</strong> A bracketed number <code>[1]</code>, <code>[2]</code>, <code>[3]</code> in superscript after the cited claim.</p>
					<p class="ck-def-where"><strong>Where the content lives:</strong> In the numbered bibliography at the end of the post (via <code>[bibliography]</code> or the Bibliography by CiteKit block). Each citation links forward to its entry; the entry links back.</p>
					<div class="ck-def-example">
						<div class="ck-def-example-label">Example</div>
						<div class="ck-def-example-prose">Global temperatures have risen 1.1°C since pre-industrial times<span class="ck-mock-cite">[1]</span>, with significant regional variation<span class="ck-mock-cite">[2]</span>.</div>
					</div>
					<p class="ck-def-use"><strong>Use when:</strong> You're citing a source so readers can verify your claims or follow the reference trail. Required for academic, journalistic, and research content.</p>
				</div>

				<!-- Tooltips -->
				<div class="ck-def-card">
					<div class="ck-def-header">
						<div class="ck-def-badge" style="background:#f3e8ff;color:#7c3aed;">[t]</div>
						<h4>Tooltips</h4>
					</div>
					<p class="ck-def-purpose"><strong>Purpose:</strong> Explain a term or provide supplementary context that isn't essential to the document's substance.</p>
					<p class="ck-def-looks"><strong>Looks like:</strong> A dashed or dotted underline on an inline word or phrase (default), OR a superscript symbol like <code>*</code>, <code>†</code>, <code>‡</code>.</p>
					<p class="ck-def-where"><strong>Where the content lives:</strong> In a hover popup only. Ephemeral — doesn't appear anywhere else on the page.</p>
					<div class="ck-def-example">
						<div class="ck-def-example-label">Example</div>
						<div class="ck-def-example-prose">The project is released as <span style="border-bottom:1px dashed currentColor;cursor:help" title="Free and Open Source Software">FOSS</span><span style="font-size:0.8em;opacity:0.6"> (hover)</span>, which means anyone can inspect or modify the code.</div>
					</div>
					<p class="ck-def-use"><strong>Use when:</strong> You want to define a technical term, provide a translation, or add a small clarification without interrupting the reading flow. Not for citing sources — use Citations for that.</p>
				</div>

				<!-- Footnotes -->
				<div class="ck-def-card">
					<div class="ck-def-header">
						<div class="ck-def-badge" style="background:#dcfce7;color:#166534;">¹</div>
						<h4>Footnotes</h4>
					</div>
					<p class="ck-def-purpose"><strong>Purpose:</strong> Add authorial commentary, asides, qualifications, or expanded remarks that belong in the document's permanent record but would disrupt the main text.</p>
					<p class="ck-def-looks"><strong>Looks like:</strong> An auto-numbered superscript marker — <sup>1</sup>, <sup>2</sup>, <sup>3</sup> — in sequential order.</p>
					<p class="ck-def-where"><strong>Where the content lives:</strong> Both in a hover popup AND in a numbered list at the end of the post (via <code>[footnotes]</code> or the Footnotes by CiteKit block). Each marker links forward to its list entry; the entry links back.</p>
					<div class="ck-def-example">
						<div class="ck-def-example-label">Example</div>
						<div class="ck-def-example-prose">The method is widely adopted in practice<sup style="color:#166534;font-weight:700">1</sup>, though academic critique continues<sup style="color:#166534;font-weight:700">2</sup>.</div>
					</div>
					<p class="ck-def-use"><strong>Use when:</strong> You have a commentary or qualification too substantial for a parenthetical but too tangential for the main text. The content matters and should be preserved (unlike tooltips), but it doesn't need a source citation (unlike citations).</p>
				</div>

				<!-- Bibliography -->
				<div class="ck-def-card">
					<div class="ck-def-header">
						<div class="ck-def-badge" style="background:#fef3c7;color:#92400e;">📚</div>
						<h4>Bibliography</h4>
					</div>
					<p class="ck-def-purpose"><strong>Purpose:</strong> The formatted list of every source cited in the post, rendered in APA, MLA, Chicago, Harvard, IEEE, Vancouver, AMA, Nature or Web-Native style.</p>
					<p class="ck-def-looks"><strong>Looks like:</strong> A numbered or alphabetized list under a heading like "Works Cited" or "References" at the end of the post.</p>
					<p class="ck-def-where"><strong>Where the content lives:</strong> Rendered at the end of the post via the <code>[bibliography]</code> shortcode or the Bibliography by CiteKit block. Entries are generated automatically from <code>[cite]</code> shortcodes in the post, with author / title / year / URL metadata pulled from your Reference Library.</p>
					<div class="ck-def-example">
						<div class="ck-def-example-label">Example (APA)</div>
						<div class="ck-def-example-prose" style="font-size:13px;line-height:1.5">
							<strong>Works Cited</strong><br>
							[1] Smith, J. (2023). <em>Climate and Health</em>. Oxford Press.<br>
							[2] World Health Organization. (2024). <em>Antibiotic resistance report</em>.
						</div>
					</div>
					<p class="ck-def-use"><strong>Use when:</strong> You have citations in the post. The bibliography is the required companion to <code>[cite]</code> — citations without a bibliography leave readers with numbers and no sources.</p>
				</div>

			</div><!-- .ck-def-grid -->

			<!-- Decision guide -->
			<div class="ck-def-decision">
				<h4>Quick decision guide</h4>
				<table class="ck-def-table">
					<thead>
						<tr>
							<th>If you want to…</th>
							<th>Use</th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td>Cite a source you're referencing</td>
							<td><code>[cite]</code> + <code>[bibliography]</code></td>
						</tr>
						<tr>
							<td>Define a technical term inline</td>
							<td><code>[tooltip tip="term"]definition[/tooltip]</code><br><code>[tooltip definition="definition"]term[/tooltip]</code></td>
						</tr>
						<tr>
							<td>Add a quick aside with a symbol marker</td>
							<td><code>[tooltip style="*"]Aside text[/tooltip]</code></td>
						</tr>
						<tr>
							<td>Add numbered authorial notes with a list at the end</td>
							<td><code>[footnote]</code> + <code>[footnotes]</code></td>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- Shortcode Reference -->
			<div class="ck-gs-section-title">Shortcode reference</div>
			<div class="ck-sc-grid">
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[cite]</div>
					<h4>Auto-ID citation</h4>
					<p>Inserts an inline superscript citation. A unique ID is assigned automatically on first save.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[cite id="custom-id"]</div>
					<h4>Custom ID citation</h4>
					<p>Use a memorable, human-readable ID. The same ID in multiple posts points to one shared reference record.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[bibliography]</div>
					<h4>Auto bibliography</h4>
					<p>Renders a formatted reference list for all <code>[cite]</code> shortcodes in the current post.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[bibliography style="mla" title="References"]</div>
					<h4>Style &amp; title override</h4>
					<p>Override the citation style and heading on a per-post basis. Supports: apa, mla, chicago-ad, chicago-nb, harvard, ieee, vancouver, ama, nature, web-native.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[bibliography] Source 1; Source 2 [/bibliography]</div>
					<h4>Manual bibliography</h4>
					<p>Supply a semicolon-separated list of entries to render a static bibliography without <code>[cite]</code> shortcodes.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[tooltip tip="Term"]Definition[/tooltip]</div>
					<h4>Inline tooltip (dashed)</h4>
					<p>The <code>tip</code> attribute is the visible underlined term; the content between the tags is the definition shown on hover. Add <code>style="dotted"</code> for a dotted underline.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[tooltip definition="Definition"]Term[/tooltip]</div>
					<h4>Inline tooltip, the other way round</h4>
					<p>The same tooltip with the parts swapped: <code>definition</code> is the hover text and the content is the visible term. Use whichever reads better in your paragraph; <code>style="dotted"</code> works here too.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[tooltip style="*"]Aside text[/tooltip]</div>
					<h4>Symbol-marker tooltip</h4>
					<p>Renders a superscript symbol (<code>*</code>, <code>†</code>, <code>‡</code>, <code>§</code>, <code>¶</code>, or any short string) where the content becomes the popup.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[footnote]Note text[/footnote]</div>
					<h4>Numbered footnote</h4>
					<p>Inserts an auto-numbered superscript marker with a hover popup. Each footnote in the post is numbered in order of appearance.</p>
				</div>
				<div class="ck-sc-card">
					<div class="ck-sc-card-code">[footnotes]</div>
					<h4>Footnotes list</h4>
					<p>Renders the full numbered footnote list with back-links to each marker. Place at the end of your post — or use the Footnotes block.</p>
				</div>
			</div>

			<!-- Citation Styles -->
			<div class="ck-gs-section-title">Citation style examples</div>
			<div class="ck-styles-list">
				<div class="ck-style-row">
					<div class="ck-style-name">APA</div>
					<div class="ck-style-example">Smith, J. (2023). <em>Climate and Health.</em> <a href="#">https://example.com</a></div>
				</div>
				<div class="ck-style-row">
					<div class="ck-style-name">MLA</div>
					<div class="ck-style-example">Smith, J. "Climate and Health." 2023. <a href="#">https://example.com</a></div>
				</div>
				<div class="ck-style-row">
					<div class="ck-style-name">Chicago AD</div>
					<div class="ck-style-example">Smith, J. 2023. "Climate and Health." <a href="#">https://example.com</a></div>
				</div>
				<div class="ck-style-row">
					<div class="ck-style-name">Chicago NB</div>
					<div class="ck-style-example">Smith, J., "Climate and Health" (2023), <a href="#">https://example.com</a>.</div>
				</div>
				<div class="ck-style-row">
					<div class="ck-style-name">Harvard</div>
					<div class="ck-style-example">Smith, J. (2023) Climate and Health. Available at: <a href="#">https://example.com</a></div>
				</div>
				<div class="ck-style-row">
					<div class="ck-style-name">IEEE</div>
					<div class="ck-style-example">Smith, J., "Climate and Health," <a href="#">https://example.com</a>, 2023.</div>
				</div>
			</div>

			<!-- Features -->
			<div class="ck-gs-section-title">All features</div>
			<div class="ck-feat-grid">
				<div class="ck-feat-card">
					<div class="ck-feat-icon green">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M11 2l3 3-9 9H2v-3l9-9z" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Source details in the editor</h4>
						<p>Look up a source or fill in its details from the citation itself, without leaving the post.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon purple">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M2 3h12M2 8h12M2 13h8" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Central Reference Library</h4>
						<p>See every citation across your entire site in one place, with post counts and metadata.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon amber">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6" stroke="currentColor" stroke-width="1.4"/><path d="M8 5v3l2 2" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Link Health Checker</h4>
						<p>Verify that all your source URLs are still reachable. Results are saved and displayed per-citation.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon teal">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><rect x="2" y="3" width="12" height="10" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M5 7h6M5 10h4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Auto Bibliography</h4>
						<p>One shortcode or block generates a complete, backlinked bibliography. No manual formatting needed.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon rose">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M8 2C5.2 2 3 4.2 3 7c0 3.5 5 8 5 8s5-4.5 5-8c0-2.8-2.2-5-5-5z" stroke="currentColor" stroke-width="1.4"/><circle cx="8" cy="7" r="1.5" stroke="currentColor" stroke-width="1.3"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>10 Citation Styles</h4>
						<p>APA, MLA, Chicago (Author-Date &amp; Notes-Bib), Harvard, IEEE, Vancouver, AMA, Nature and Web-Native. Set a default or override per post.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon green">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M3 8l3 3 7-7" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Hover Tooltips</h4>
						<p>The <code>[tooltip]</code> shortcode or Tooltip toolbar button adds inline definitions with dashed or dotted underlines, plus a symbol-marker mode for asides. Write the shortcode as <code>[tooltip tip="Term"]Definition[/tooltip]</code> or <code>[tooltip definition="Definition"]Term[/tooltip]</code>.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon amber">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><text x="3" y="12" font-family="Georgia,serif" font-size="10" font-weight="700" fill="currentColor">¹²³</text><path d="M3 14.5h10" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Numbered Footnotes</h4>
						<p>The <code>[footnote]</code> shortcode or Footnote toolbar button adds auto-numbered superscript markers with hover popups and a back-linked list via <code>[footnotes]</code>.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon blue">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><rect x="1" y="2" width="14" height="12" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M4 6h4M4 9h3" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/><path d="M10 10l1-1.5V6" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Paragraph Block Toolbar</h4>
						<p>Three inline format buttons live on the paragraph block toolbar: <code>[1]</code> Citation, <code>[t]</code> Tooltip, <code>[f]</code> Footnote. Place your cursor or select text, click the button, and insert — no separate block needed for inline markers.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon teal">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><rect x="1" y="2" width="14" height="12" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M4 6h8M4 9h8M4 12h5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Bibliography by CiteKit Block</h4>
						<p>Drop in the Bibliography by CiteKit block to render a formatted reference list. Choose style and heading in the block sidebar.</p>
					</div>
				</div>
				<div class="ck-feat-card">
					<div class="ck-feat-icon green">
						<svg width="18" height="18" viewBox="0 0 16 16" fill="none"><rect x="1" y="2" width="14" height="12" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M3 6h1M3 9h1M3 12h1M6 6h7M6 9h7M6 12h5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
					</div>
					<div class="ck-feat-body">
						<h4>Footnotes by CiteKit Block</h4>
						<p>Drop in the Footnotes by CiteKit block at the end of your post to render the collected numbered footnote list with back-links to each marker.</p>
					</div>
				</div>
			</div>

<!-- CTA -->
<div class="ck-gs-cta">
    <div>
        <h3>Ready to start citing?</h3>
        <p>Open any post, drop in a <code>[cite]</code> shortcode, and add <code>[bibliography]</code> at the end. Done.</p>
    </div>
    <div class="ck-gs-cta-btns">
        <a href="<?php 
            echo esc_url( admin_url( 'post-new.php' ) );
            ?>" class="ck-gs-cta-btn primary">
            <svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M8 2v12M2 8h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            New Post
        </a>
        <a href="<?php 
            echo esc_url( admin_url( 'admin.php?page=citekit-library' ) );
            ?>" class="ck-gs-cta-btn ghost">
            View Library
        </a>
    </div>
</div>

				<!-- CiteKit.com Tools -->
<div class="ck-gs-section-title">More tools on CiteKit.com</div>
<p class="ck-gs-section-intro">The plugin handles citations inside WordPress. These free tools on CiteKit.com handle everything else — generating citations from URLs, building reference sets, and creating structured schema for your articles.</p>

<div class="ck-feat-grid">
    <div class="ck-feat-card">
        <div class="ck-feat-icon blue">
            <svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M10 2H4a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V5l-3-3z" stroke="currentColor" stroke-width="1.4"/><path d="M9 2v3h3M5 9h6M5 12h4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
        </div>
        <div class="ck-feat-body">
            <h4><a href="https://citekit.com/citation-generator/" target="_blank" rel="noopener noreferrer">Citation Generator</a></h4>
            <p>Generate a formatted citation from a URL, DOI, ISBN, or PubMed ID. Supports APA, MLA, Chicago, Harvard, IEEE, Vancouver, and AMA.</p>
        </div>
    </div>
    <div class="ck-feat-card">
        <div class="ck-feat-icon purple">
            <svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M2 3h12M2 8h12M2 13h8" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        </div>
        <div class="ck-feat-body">
            <h4><a href="https://citekit.com/reference-library/" target="_blank" rel="noopener noreferrer">Reference Library</a></h4>
            <p>Save sources into reusable reference sets you can reload, share, or bring into any post. Useful for topic clusters and recurring research.</p>
        </div>
    </div>
    <div class="ck-feat-card">
        <div class="ck-feat-icon teal">
            <svg width="18" height="18" viewBox="0 0 16 16" fill="none"><rect x="2" y="3" width="12" height="10" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M5 7h6M5 10h4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        </div>
        <div class="ck-feat-body">
            <h4><a href="https://citekit.com/bibliography-generator/" target="_blank" rel="noopener noreferrer">Bibliography Generator</a></h4>
            <p>Turn a reference set into a formatted bibliography outside of WordPress. Export or copy in any style — useful before you have the plugin set up.</p>
        </div>
    </div>
    <div class="ck-feat-card">
        <div class="ck-feat-icon amber">
            <svg width="18" height="18" viewBox="0 0 16 16" fill="none"><path d="M3 4h10M3 8h7M3 12h9" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        </div>
        <div class="ck-feat-body">
            <h4><a href="https://citekit.com/citation-schema-generator/" target="_blank" rel="noopener noreferrer">Citation Schema Tool</a></h4>
            <p>Generate JSON-LD structured data for your article's sources. Adds machine-readable citation markup that search engines can interpret.</p>
        </div>
    </div>
</div>

		</div><!-- .ck-gs-main -->
		</div><!-- .ck-gs-layout -->
		</div><!-- .ck-gs-wrap -->

		<?php 
        }

        public function render_library_page() : void {
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $this->load_post_counts();
            $rows = $wpdb->get_results( "SELECT * FROM `{$t}` ORDER BY author, title" );
            $total_refs = count( $rows );
            $posts_with_cites = $this->published_citing;
            $unused = 0;
            $link_issues = 0;
            $incomplete = 0;
            $removable = 0;
            foreach ( $rows as $r ) {
                if ( (int) ($r->post_count ?? 0) === 0 ) {
                    $unused++;
                }
                if ( $this->is_bare_reference( $r ) && !isset( $this->cited_anywhere[(string) $r->uuid] ) ) {
                    $removable++;
                }
                if ( in_array( (string) ($r->link_status ?? ''), ['broken', 'blocked'], true ) ) {
                    $link_issues++;
                }
                if ( !$r->title && !$r->author && !$r->year && !$r->url ) {
                    $incomplete++;
                }
            }
            $last_checked = $wpdb->get_var( "SELECT MAX(link_checked_at) FROM `{$t}` WHERE link_checked_at IS NOT NULL" );
            $ck_tags = ( class_exists( 'CiteKit_Tags' ) ? CiteKit_Tags::instance() : null );
            $tag_options = [];
            if ( $ck_tags && CiteKit_Tags::editable() ) {
                foreach ( $rows as $r ) {
                    foreach ( CiteKit_Tags::slugs_in( $r->tags ?? '' ) as $ck_slug ) {
                        $tag_options[$ck_slug] = ($tag_options[$ck_slug] ?? 0) + 1;
                    }
                }
                uksort( $tag_options, fn( $a, $b ) => strnatcasecmp( $ck_tags->label( $a ), $ck_tags->label( $b ) ) );
            }
            $tag_editable = $ck_tags && CiteKit_Tags::editable();
            $maintain = current_user_can( CiteKit_Roles::MAINTAIN );
            $tag_pick = ( $ck_tags && isset( $_GET['tag'] ) ? CiteKit_Tags::slug( sanitize_text_field( wp_unslash( (string) $_GET['tag'] ) ) ) : '' );
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            ?>
		<div class="wrap ck-wrap">
			<?php 
            $this->render_masthead();
            ?>

			<div class="ck-l2">

				<div class="ck-l2-bar">
					<span class="ck-l2-title">Reference library</span>
					<div class="ck-l2-bar-right">
						<div class="ck-l2-find">
							<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="7" cy="7" r="4.5"/><path d="M10.5 10.5 14 14"/></svg>
							<input class="ck-l2-input" id="ckSearch" type="text" placeholder="Search references…">
						</div>
						<?php 
            if ( current_user_can( CiteKit_Roles::IMPORT_EXPORT ) ) {
                ?>
						<button type="button" class="ck-l2-btn" id="ck-import-open">Import</button>
						<details class="ck-export-menu">
							<summary class="ck-l2-btn">Export</summary>
							<div class="ck-export-pop">
								<button type="button" data-ck-export="bibtex">BibTeX (.bib)</button>
								<button type="button" data-ck-export="ris">RIS (.ris)</button>
								<button type="button" data-ck-export="csljson">CSL-JSON (.json)</button>
							</div>
						</details>
						<?php 
            }
            ?>
						<button type="button" class="ck-l2-btn ck-l2-btn--key" id="ck-lib-add-source">
							<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M8 3v10M3 8h10"/></svg>
							Add source
						</button>
					</div>
				</div>

				<div class="ck-l2-cards" role="group" aria-label="<?php 
            esc_attr_e( 'Filter the library', 'citation-reference-manager' );
            ?>">
					<?php 
            $ck_icon = static function ( string $paths ) : string {
                return '<span class="ck-card-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg></span>';
            };
            $ck_cards = [
                [
                    '',
                    __( 'References', 'citation-reference-manager' ),
                    $total_refs,
                    __( 'in your library', 'citation-reference-manager' ),
                    'ck-metric-total',
                    '<path d="M4 4h4v16H4zM10 4h4v16h-4zM16 5l3.5-1 3 15.5-3.5 1z"/>',
                    ''
                ],
                [
                    null,
                    __( 'Posts', 'citation-reference-manager' ),
                    $posts_with_cites,
                    __( 'published with citations', 'citation-reference-manager' ),
                    'ck-metric-posts',
                    '<path d="M6 3h9l4 4v14H6z"/><path d="M9 13h7M9 17h5"/>',
                    ''
                ],
                [
                    'cited',
                    __( 'Cited', 'citation-reference-manager' ),
                    max( 0, $total_refs - $unused ),
                    __( 'used in a published post', 'citation-reference-manager' ),
                    'ck-metric-cited',
                    '<path d="M7 7h4v4c0 3-1.5 5-4 6M14 7h4v4c0 3-1.5 5-4 6"/>',
                    'is-good'
                ],
                [
                    'unused',
                    __( 'Unused', 'citation-reference-manager' ),
                    $unused,
                    __( 'not cited in a published post', 'citation-reference-manager' ),
                    'ck-metric-unused',
                    '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M9 12h6"/>',
                    ''
                ],
                [
                    'broken',
                    __( 'Link issues', 'citation-reference-manager' ),
                    $link_issues,
                    '',
                    'ck-metric-links',
                    '<path d="M9 15l6-6M10 6l1-1a4 4 0 0 1 6 6l-1 1M14 18l-1 1a4 4 0 0 1-6-6l1-1M4 4l16 16"/>',
                    'is-attn'
                ],
                [
                    'empty',
                    __( 'Incomplete', 'citation-reference-manager' ),
                    $incomplete,
                    __( 'no title, author or link yet', 'citation-reference-manager' ),
                    'ck-metric-empty',
                    '<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 16.5v.5"/>',
                    'is-warn'
                ]
            ];
            foreach ( $ck_cards as $c ) {
                [
                    $filter,
                    $label,
                    $num,
                    $sub,
                    $num_id,
                    $icon,
                    $tone
                ] = $c;
                $is_filter = $filter !== null;
                ?>
						<div class="ck-card <?php 
                echo esc_attr( $tone );
                echo ( $filter === '' ? ' is-on' : '' );
                echo ( $is_filter ? '' : ' is-stat' );
                ?>">
							<?php 
                if ( $is_filter ) {
                    ?>
							<button type="button" class="ck-sg ck-card-hit<?php 
                    echo ( $filter === '' ? ' is-on' : '' );
                    ?>" data-filter="<?php 
                    echo esc_attr( $filter );
                    ?>" data-title="<?php 
                    echo esc_attr( ( $filter === '' ? __( 'All references', 'citation-reference-manager' ) : $label ) );
                    ?>" aria-pressed="<?php 
                    echo ( $filter === '' ? 'true' : 'false' );
                    ?>">
							<?php 
                } else {
                    ?>
							<div class="ck-card-hit">
							<?php 
                }
                ?>
								<span class="ck-card-head"><?php 
                echo $ck_icon( $icon );
                // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup
                echo esc_html( $label );
                ?></span>
								<span class="ck-card-num" id="<?php 
                echo esc_attr( $num_id );
                ?>"><?php 
                echo esc_html( number_format_i18n( (int) $num ) );
                ?></span>
								<?php 
                if ( $filter === 'broken' ) {
                    ?>
									<span class="ck-card-sub" id="ck-last-checked"><?php 
                    echo ( $last_checked ? esc_html( sprintf( __( 'Checked %s', 'citation-reference-manager' ), date_i18n( 'M j, Y', strtotime( $last_checked ) ) ) ) : esc_html__( 'Not checked yet', 'citation-reference-manager' ) );
                    ?></span>
								<?php 
                } else {
                    ?>
									<span class="ck-card-sub"><?php 
                    echo esc_html( $sub );
                    ?></span>
								<?php 
                }
                ?>
							<?php 
                echo ( $is_filter ? '</button>' : '</div>' );
                ?>
							<?php 
                if ( $filter === 'unused' && $maintain ) {
                    ?>
								<button type="button" class="ck-l2-btn ck-l2-btn--sm ck-card-act" id="ck-cleanup" data-count="<?php 
                    echo esc_attr( $removable );
                    ?>"<?php 
                    echo ( $removable ? '' : ' hidden' );
                    ?>
									title="<?php 
                    esc_attr_e( 'Delete references that have no details and are not cited in any post, including drafts and scheduled posts', 'citation-reference-manager' );
                    ?>">
									<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.8 4.2h10.4M6.4 4.2V2.9h3.2v1.3M5 4.2l.6 8.4h4.8l.6-8.4"/></svg>
									<span><?php 
                    echo esc_html( sprintf( __( 'Clean up %s', 'citation-reference-manager' ), number_format_i18n( $removable ) ) );
                    ?></span>
								</button>
							<?php 
                }
                ?>
							<?php 
                if ( $filter === 'broken' && $maintain ) {
                    ?>
								<button type="button" class="ck-l2-btn ck-l2-btn--sm ck-card-act" id="ck-check-links">
									<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6.6 9.4a2.6 2.6 0 0 0 3.9.3l2-2a2.6 2.6 0 0 0-3.7-3.7l-1.1 1.1"/><path d="M9.4 6.6a2.6 2.6 0 0 0-3.9-.3l-2 2a2.6 2.6 0 0 0 3.7 3.7l1.1-1.1"/></svg>
									<?php 
                    esc_html_e( 'Check links', 'citation-reference-manager' );
                    ?>
								</button>
							<?php 
                }
                ?>
						</div>
					<?php 
            }
            ?>
				</div>

				<div class="ck-l2-split">

					<div class="ck-l2-list">
						<div class="ck-l2-listhead">
							<b id="ckListTitle"><?php 
            esc_html_e( 'All references', 'citation-reference-manager' );
            ?></b>
							<span id="ckListCount"><?php 
            echo esc_html( number_format_i18n( $total_refs ) );
            ?></span>
							<button type="button" class="ck-l2-showall" id="ckShowAll" hidden><?php 
            esc_html_e( 'Show all', 'citation-reference-manager' );
            ?></button>
							<?php 
            if ( $tag_options ) {
                ?>
								<span class="ck-l2-tagfilter">
									<?php 
                echo CiteKit_Tags::icon();
                // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup
                ?>
									<label class="screen-reader-text" for="ckFilterTag"><?php 
                esc_html_e( 'Filter by tag', 'citation-reference-manager' );
                ?></label>
									<select id="ckFilterTag">
										<option value=""><?php 
                esc_html_e( 'Filter by tag', 'citation-reference-manager' );
                ?></option>
										<?php 
                foreach ( $tag_options as $ck_slug => $ck_n ) {
                    ?>
											<option value="<?php 
                    echo esc_attr( $ck_slug );
                    ?>" <?php 
                    selected( $tag_pick, (string) $ck_slug );
                    ?>><?php 
                    echo esc_html( $ck_tags->label( (string) $ck_slug ) . ' (' . $ck_n . ')' );
                    ?></option>
										<?php 
                }
                ?>
									</select>
								</span>
							<?php 
            }
            ?>
							<?php 
            if ( $tag_editable ) {
                ?>
								<?php 
                if ( current_user_can( CiteKit_Roles::MANAGE_TAGS ) ) {
                    ?>
								<a class="ck-l2-showall ck-l2-managetags" href="<?php 
                    echo esc_url( admin_url( 'admin.php?page=' . CiteKit_Tags::PAGE ) );
                    ?>"><?php 
                    esc_html_e( 'Manage tags', 'citation-reference-manager' );
                    ?></a>
								<?php 
                }
                ?>
								<?php 
                echo $ck_tags->datalist_html();
                // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in datalist_html()
                ?>
							<?php 
            }
            ?>
							<select class="ck-l2-hidden-filter" id="ckFilterStatus" aria-hidden="true" tabindex="-1">
								<option value=""></option>
							</select>
						</div>

						<div class="ck-l2-keys" aria-hidden="true">
							<span><kbd>↑</kbd><kbd>↓</kbd> <?php 
            esc_html_e( 'move through references', 'citation-reference-manager' );
            ?></span>
							<span><kbd>→</kbd> <?php 
            echo ( $this->library_editable() ? esc_html__( 'edit details, then', 'citation-reference-manager' ) : esc_html__( 'go to details, then', 'citation-reference-manager' ) );
            ?> <kbd>↑</kbd><kbd>↓</kbd> <?php 
            esc_html_e( 'through fields and posts', 'citation-reference-manager' );
            ?></span>
							<span><kbd>←</kbd><kbd>→</kbd> <?php 
            esc_html_e( 'between a post’s buttons', 'citation-reference-manager' );
            ?></span>
							<span><kbd>Esc</kbd> <?php 
            esc_html_e( 'back to the list', 'citation-reference-manager' );
            ?></span>
							<?php 
            if ( $this->library_editable() ) {
                ?>
							<span><kbd><?php 
                echo esc_html( ( false !== stripos( (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'Mac' ) ? '⌘' : 'Ctrl' ) );
                ?></kbd><kbd>S</kbd> <?php 
                esc_html_e( 'save', 'citation-reference-manager' );
                ?></span>
							<?php 
            }
            ?>
							<span><kbd>/</kbd> <?php 
            esc_html_e( 'search', 'citation-reference-manager' );
            ?></span>
						</div>

						<div class="ck-l2-rows" id="ckBody">
						<?php 
            foreach ( $rows as $r ) {
                $post_count = (int) ($r->post_count ?? 0);
                $in_use = $post_count > 0;
                $cited_any = isset( $this->cited_anywhere[(string) $r->uuid] );
                $is_empty = !$r->title && !$r->author && !$r->year && !$r->url;
                $link_status = $r->link_status ?? '';
                if ( !$in_use ) {
                    $display_status = 'unused';
                } elseif ( $link_status === 'live' ) {
                    $display_status = 'live';
                } elseif ( $link_status === 'broken' ) {
                    $display_status = 'broken';
                } elseif ( $link_status === 'blocked' ) {
                    $display_status = 'blocked';
                } elseif ( empty( $r->url ) ) {
                    $display_status = 'no-url';
                } else {
                    $display_status = 'unchecked';
                }
                ?>
						<div class="ck-li<?php 
                echo ( $is_empty ? ' is-bare' : '' );
                ?>"
						     data-uuid="<?php 
                echo esc_attr( $r->uuid );
                ?>"
						     data-url="<?php 
                echo esc_attr( $r->url ?? '' );
                ?>"
						     data-title="<?php 
                echo esc_attr( $r->title );
                ?>"
						     data-author="<?php 
                echo esc_attr( $r->author ?? '' );
                ?>"
						     data-year="<?php 
                echo esc_attr( $r->year ?? '' );
                ?>"
						     data-type="<?php 
                echo esc_attr( $r->source_type ?? '' );
                ?>"
						     data-publisher="<?php 
                echo esc_attr( $r->publisher ?? '' );
                ?>"
						     data-journal="<?php 
                echo esc_attr( $r->journal ?? '' );
                ?>"
						     data-posts="<?php 
                echo esc_attr( $post_count );
                ?>"
						     data-empty="<?php 
                echo ( $is_empty ? '1' : '0' );
                ?>"
						     data-status="<?php 
                echo esc_attr( $display_status );
                ?>"
						     data-link="<?php 
                echo esc_attr( $link_status );
                ?>"
						     data-unused="<?php 
                echo ( $in_use ? '0' : '1' );
                ?>"
						     data-anywhere="<?php 
                echo ( $cited_any ? '1' : '0' );
                ?>"
						     data-tags="<?php 
                echo esc_attr( implode( ',', $row_tags = ( $ck_tags ? CiteKit_Tags::slugs_in( $r->tags ?? '' ) : [] ) ) );
                ?>"
						     tabindex="0" role="button">
							<div class="ck-li-main">
								<div class="ck-li-t">
									<?php 
                echo ( $is_empty ? 'Untitled reference' : esc_html( ( $r->title ?: 'Untitled reference' ) ) );
                ?>
								</div>
								<div class="ck-li-m">
									<?php 
                if ( !$is_empty && $r->author ) {
                    ?>
										<span class="ck-li-a"><?php 
                    echo esc_html( $r->author );
                    echo ( $r->year ? ' · ' . esc_html( $r->year ) : '' );
                    ?></span>
									<?php 
                } else {
                    ?>
										<span class="ck-ref-id"><?php 
                    echo esc_html( $r->uuid );
                    ?></span>
									<?php 
                }
                ?>
									<?php 
                foreach ( $row_tags as $ck_slug ) {
                    ?>
										<span class="ck-tag ck-tag--sm"><?php 
                    echo esc_html( $ck_tags->label( $ck_slug ) );
                    ?><span class="screen-reader-text"> <?php 
                    echo esc_html( $ck_slug );
                    ?></span></span>
									<?php 
                }
                ?>
									<span class="ck-status-cell" data-uuid="<?php 
                echo esc_attr( $r->uuid );
                ?>">
										<?php 
                if ( $display_status === 'unused' ) {
                    ?>
											<span class="ck-sc"><i class="ck-dot ck-dot--idle"></i><?php 
                    echo ( $cited_any ? esc_html__( 'Not published', 'citation-reference-manager' ) : esc_html__( 'Unused', 'citation-reference-manager' ) );
                    ?></span>
										<?php 
                } elseif ( $display_status === 'live' ) {
                    ?>
											<span class="ck-sc"><i class="ck-dot ck-dot--ok"></i><?php 
                    echo esc_html( $post_count . ' ' . _n(
                        'post',
                        'posts',
                        $post_count,
                        'citation-reference-manager'
                    ) );
                    ?></span>
										<?php 
                } elseif ( $display_status === 'broken' ) {
                    ?>
											<span class="ck-sc"><i class="ck-dot ck-dot--warn"></i>Link dead</span>
										<?php 
                } elseif ( $display_status === 'blocked' ) {
                    ?>
											<span class="ck-sc" title="The server refused an automated request. The link may still work in a browser."><i class="ck-dot ck-dot--warn"></i>Can't verify</span>
										<?php 
                } elseif ( $display_status === 'no-url' ) {
                    ?>
											<span class="ck-sc"><i class="ck-dot ck-dot--idle"></i>No link</span>
										<?php 
                } else {
                    ?>
											<span class="ck-sc"><i class="ck-dot ck-dot--idle"></i>Unchecked</span>
										<?php 
                }
                ?>
									</span>
								</div>
							</div>
						</div>
						<?php 
            }
            ?>
						</div>

						<div class="ck-l2-foot">
							<span id="ckFooterCount">Showing <?php 
            echo esc_html( $total_refs . (( 1 === (int) $total_refs ? ' reference' : ' references' )) );
            ?></span>
						</div>
					</div>

					<div class="ck-l2-detail" id="ckDetail" aria-live="polite">
						<div class="ck-l2-empty" id="ckDetailEmpty">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 4.5H4.5v15H7M17 4.5h2.5v15H17"/><path d="M9.2 9.5h5.6M9.2 13h3.4"/></svg>
							<p>Select a reference to see its details.</p>
						</div>
					</div>

				</div>
			</div>

		</div><!-- .ck-wrap -->

		<?php 
        }

        /** The post's style when it is a More style formatted by the CiteKit Citator, otherwise ''. */
        private function citator_style() : string {
            if ( !class_exists( 'CiteKit_Citator' ) ) {
                return '';
            }
            $style = $this->resolve_post_style();
            return ( CiteKit_Citator::handles( $style ) ? $style : '' );
        }

        /**
         * Consistent local fallback while a More-style CSL render is unavailable.
         * ABNT author-date must not silently turn into numeric Web-Native citations.
         * This does not change the saved/selected Citator style.
         */
        private function citator_local_fallback_style( string $style ) : string {
            if ( in_array( $style, self::STYLES, true ) ) {
                return $style;
            }
            $fallback = ( class_exists( 'CiteKit_Citator' ) ? CiteKit_Citator::fallback_style() : self::DEFAULT_STYLE );
            if ( strpos( $style, 'associacao-brasileira-de-normas-tecnicas' ) === 0 && $fallback === 'web-native' ) {
                return 'apa';
            }
            return $fallback;
        }

        /**
         * The post's citations in order, each a list of the reference ids cited together. Side-by-side
         * citations are one citation, as group_adjacent_cites() makes them when the page renders.
         */
        private function cite_clusters( string $content ) : array {
            $html = self::strip_code_regions( self::group_cites( $content ) );
            $found = [];
            if ( preg_match_all(
                '/\\[cite\\s[^\\]]*\\]/i',
                $html,
                $m,
                PREG_OFFSET_CAPTURE
            ) ) {
                foreach ( $m[0] as $x ) {
                    $a = shortcode_parse_atts( trim( substr( $x[0], 5, -1 ) ) );
                    $a = ( is_array( $a ) ? $a : [] );
                    $ids = array_merge( [(string) ($a['id'] ?? '')], explode( ',', (string) ($a['also'] ?? '') ) );
                    $ids = array_values( array_filter( array_map( 'trim', $ids ), 'strlen' ) );
                    if ( $ids ) {
                        $found[] = [$x[1], $ids];
                    }
                }
            }
            foreach ( ['/class="ck-cite-token"[^>]*data-id="([^"]+)"/i', '/data-id="([^"]+)"[^>]*class="ck-cite-token"/i'] as $re ) {
                if ( preg_match_all(
                    $re,
                    $html,
                    $m,
                    PREG_OFFSET_CAPTURE
                ) ) {
                    foreach ( $m[1] as $x ) {
                        $found[] = [$x[1], [$x[0]]];
                    }
                }
            }
            if ( preg_match_all(
                '/wp:citekit\\/cite\\s+(\\{[^}]+\\})/i',
                $html,
                $m,
                PREG_OFFSET_CAPTURE
            ) ) {
                foreach ( $m[1] as $x ) {
                    $d = json_decode( $x[0], true );
                    if ( is_array( $d ) && is_string( $d['citationId'] ?? null ) && $d['citationId'] !== '' ) {
                        $found[] = [$x[1], [$d['citationId']]];
                    }
                }
            }
            usort( $found, static fn( $a, $b ) => $a[0] <=> $b[0] );
            return array_column( $found, 1 );
        }

        /**
         * Queues the post's Citator render (bibliography and citations together) when anything changed,
         * and returns the stored bibliography entries. Once per post and style per page load.
         */
        private function citator_post( string $style ) : array {
            global $post;
            if ( !$post instanceof WP_Post || !class_exists( 'CiteKit_Citator' ) || !CiteKit_Citator::handles( $style ) ) {
                return [];
            }
            $key = (int) $post->ID . '|' . $style;
            if ( isset( $this->citator_memo[$key] ) ) {
                return $this->citator_memo[$key];
            }
            $content = (string) $post->post_content;
            $ids = $this->extract_ids( $content );
            $this->prime_refs( $ids );
            $rows = [];
            foreach ( $ids as $u ) {
                $r = $this->ref_row( (string) $u );
                if ( $r && !$this->is_empty_reference( $r ) ) {
                    $rows[(string) $u] = $r;
                }
            }
            return $this->citator_memo[$key] = CiteKit_Citator::instance()->entries(
                'post:' . (int) $post->ID,
                $style,
                $rows,
                $this->cite_clusters( $content )
            );
        }

        /** An in-text citation (or note) in a More style, from the post's stored render; null while none is stored. */
        private function citator_cite( string $style, array $ids ) : ?string {
            global $post;
            if ( !$post instanceof WP_Post ) {
                return null;
            }
            $rows = [];
            foreach ( $ids as $id ) {
                $r = $this->ref_row( (string) $id );
                if ( $r && !$this->is_empty_reference( $r ) ) {
                    $rows[(string) $id] = $r;
                }
            }
            if ( !$rows ) {
                return null;
            }
            $this->citator_post( $style );
            $pid = (int) $post->ID;
            $key = implode( ',', array_keys( $rows ) );
            $nth = $this->citator_seen[$pid][$key] = ($this->citator_seen[$pid][$key] ?? -1) + 1;
            $c = CiteKit_Citator::instance()->citation(
                'post:' . $pid,
                $style,
                $rows,
                $nth
            );
            if ( !$c ) {
                return null;
            }
            if ( $c['note'] ) {
                if ( $this->publisher_note_context ) {
                    return $c['html'];
                }
                $this->footnotes[$pid][] = $c['html'];
                return $this->fn_marker(
                    $pid,
                    count( $this->footnotes[$pid] ),
                    $c['html'],
                    'ck-footnote ck-cite-note'
                );
            }
            $first = (string) array_key_first( $rows );
            return '<span class="ck-cite ck-cite--csl" id="ref-' . esc_attr( $first ) . '"><a href="#cite-' . esc_attr( $first ) . '">' . $c['html'] . '</a></span>';
        }

        private function is_notes_mode() : bool {
            global $post;
            if ( !$post instanceof WP_Post ) {
                return false;
            }
            return $this->resolve_post_style() === 'chicago-nb';
        }

        /**
         * Chicago notes: one superscript number per citation spot. Several sources cited
         * together share a single note, listed in order and separated by semicolons.
         */
        private function cite_as_note( array $ids ) : string {
            global $post, $wpdb;
            if ( !$post instanceof WP_Post ) {
                return '';
            }
            $t = $wpdb->prefix . self::TABLE;
            $post_id = (int) $post->ID;
            $this->year_suffix = [];
            $pieces = [];
            foreach ( $ids as $id ) {
                if ( !$this->is_shown( $id ) ) {
                    continue;
                }
                $r = $this->ref_row( (string) $id );
                if ( $this->is_empty_reference( $r ) ) {
                    $pieces[] = $this->missing_details_text( $id );
                    continue;
                }
                $seen = isset( $this->noted[$post_id][$id] );
                $pieces[] = ( $seen ? $this->format_short_note( $r ) : $this->format_note_entry( $r ) );
                $this->noted[$post_id][$id] = true;
            }
            if ( !$pieces ) {
                return self::HIDDEN_CITE;
            }
            $last = array_pop( $pieces );
            foreach ( $pieces as $i => $p ) {
                // Drop the closing period (keeping it inside a closing quote mark) before the semicolon.
                $pieces[$i] = preg_replace( '/\\.(&rdquo;)?$/', '$1', $p ) . ';';
            }
            $pieces[] = $last;
            $note = implode( ' ', $pieces );
            if ( $this->publisher_note_context ) {
                return $note;
            }
            if ( !isset( $this->footnotes[$post_id] ) ) {
                $this->footnotes[$post_id] = [];
            }
            $this->footnotes[$post_id][] = $note;
            $n = count( $this->footnotes[$post_id] );
            return $this->fn_marker(
                $post_id,
                $n,
                $note,
                'ck-footnote ck-cite-note'
            );
        }

        /**
         * In notes mode, citations placed side by side become one citation that carries
         * every id ([cite id="a" also="b,c"]), so they share a single note.
         */
        public function group_adjacent_cites( $content ) {
            if ( !is_string( $content ) || !$this->is_notes_mode() && $this->citator_style() === '' ) {
                return $content;
            }
            return self::group_cites( $content );
        }

        /** Side-by-side citations as one [cite id="a" also="b,c"]. */
        private static function group_cites( string $content ) : string {
            if ( strpos( $content, '[cite' ) === false && strpos( $content, 'ck-cite-token' ) === false ) {
                return $content;
            }
            // One citation: a shortcode, or an editor token (whose text never contains a tag).
            // Tokens are followed by a zero-width space, so that may sit between two citations.
            $one = '(?:\\[cite\\s[^\\]]*\\]|<span\\s+class="ck-cite-token"\\s+data-id="[^"]+"[^>]*>[^<]*</span>)';
            $gap = '(?:\\x{200B}|&\\#8203;|&\\#x200B;)*';
            $out = preg_replace_callback( '#' . $one . '(?:' . $gap . $one . ')+#iu', static function ( $m ) {
                preg_match_all(
                    '#(?:\\[cite\\s[^\\]]*?\\bid=(?:"([^"]+)"|\'([^\']+)\'|([^\\s\\]]+))|data-id="([^"]+)")#i',
                    $m[0],
                    $ids,
                    PREG_SET_ORDER
                );
                $list = [];
                foreach ( $ids as $x ) {
                    $id = '';
                    foreach ( [
                        1,
                        2,
                        3,
                        4
                    ] as $k ) {
                        if ( ($x[$k] ?? '') !== '' ) {
                            $id = sanitize_text_field( $x[$k] );
                            break;
                        }
                    }
                    if ( $id !== '' ) {
                        $list[] = $id;
                    }
                }
                if ( count( $list ) < 2 ) {
                    return $m[0];
                }
                $first = array_shift( $list );
                return '[cite id="' . esc_attr( $first ) . '" also="' . esc_attr( implode( ',', $list ) ) . '"]';
            }, $content );
            // On a matching error (malformed text, say) the content is left exactly as it was.
            return ( is_string( $out ) ? $out : $content );
        }

        public function reset_notes_for_render( $content ) {
            global $post;
            $this->fn_stack[] = ( $post instanceof WP_Post ? (int) $post->ID : 0 );
            if ( $post instanceof WP_Post ) {
                $id = (int) $post->ID;
                unset(
                    $this->footnotes[$id],
                    $this->noted[$id],
                    $this->fn_prefix[$id],
                    $this->fn_repeats[$id],
                    $this->citator_seen[$id]
                );
                $this->fn_renders[$id] = ($this->fn_renders[$id] ?? 0) + 1;
            }
            return $content;
        }

        /**
         * Anchor id prefix for a post's footnotes. The first post on the page keeps plain ids
         * (fn-1, fnref-1) so existing links to them still work; any other post on the same page,
         * and a post whose content is rendered again, gets ids of its own.
         */
        private function fn_prefix( int $post_id ) : string {
            if ( isset( $this->fn_prefix[$post_id] ) ) {
                return $this->fn_prefix[$post_id];
            }
            if ( !$this->fn_first ) {
                $this->fn_first = $post_id;
            }
            $render = max( 1, (int) ($this->fn_renders[$post_id] ?? 1) );
            $prefix = '';
            if ( $post_id !== $this->fn_first ) {
                $prefix .= $post_id . '-';
            }
            if ( $render > 1 ) {
                $prefix .= 'r' . $render . '-';
            }
            return $this->fn_prefix[$post_id] = $prefix;
        }

        /** A footnote marker: the number links to the note in the list and carries the note for the preview. */
        private function fn_marker(
            int $post_id,
            int $n,
            string $note,
            string $class = 'ck-footnote',
            string $ref_id = ''
        ) : string {
            $p = $this->fn_prefix( $post_id );
            $rid = ( $ref_id !== '' ? $ref_id : 'fnref-' . $p . $n );
            /* translators: %d: footnote number */
            $label = sprintf( __( 'Footnote %d', 'citation-reference-manager' ), $n );
            return '<sup class="' . esc_attr( $class ) . '" data-ck-popup="' . self::popup_attr( $note ) . '">' . '<a href="#fn-' . $p . $n . '" id="' . esc_attr( $rid ) . '" class="ck-footnote-ref" aria-label="' . esc_attr( $label ) . '">' . $n . '</a>' . '</sup>';
        }

        public function sc_cite( array $a ) : string {
            $a = shortcode_atts( [
                'id'   => '',
                'also' => '',
            ], $a );
            if ( !$a['id'] ) {
                return '';
            }
            $also = array_values( array_filter( array_map( 'trim', explode( ',', (string) $a['also'] ) ), 'strlen' ) );
            if ( $this->is_notes_mode() ) {
                return $this->cite_as_note( array_merge( [$a['id']], $also ) );
            }
            $more = $this->citator_style();
            if ( $more !== '' ) {
                $out = $this->citator_cite( $more, array_values( array_filter( array_merge( [$a['id']], $also ), function ( $id ) {
                    return $this->is_shown( (string) $id );
                } ) ) );
                if ( $out !== null ) {
                    return $out;
                }
            }
            if ( $also ) {
                $out = $this->sc_cite( [
                    'id' => $a['id'],
                ] );
                foreach ( $also as $id ) {
                    $out .= $this->sc_cite( [
                        'id' => $id,
                    ] );
                }
                return $out;
            }
            if ( !$this->is_shown( $a['id'] ) ) {
                return self::HIDDEN_CITE;
            }
            $marker = '[' . $this->citation_number( $a['id'] ) . ']';
            $style = $this->resolve_post_style();
            if ( $more !== '' ) {
                $style = $this->citator_local_fallback_style( $style );
            }
            if ( in_array( $style, self::AUTHOR_DATE_STYLES, true ) ) {
                global $wpdb;
                $t = $wpdb->prefix . self::TABLE;
                $r = $this->ref_row( (string) $a['id'] );
                $this->year_suffix = ( $r && $style !== 'mla' ? $this->post_suffixes() : [] );
                $text = ( $this->is_empty_reference( $r ) ? esc_html__( 'details missing', 'citation-reference-manager' ) : $this->author_date_marker( $this->titled( $r ), $style ) );
                return '<span class="ck-cite ck-cite--author-date" id="ref-' . esc_attr( $a['id'] ) . '">(' . '<a href="#cite-' . esc_attr( $a['id'] ) . '">' . $text . '</a>)</span>';
            }
            if ( in_array( $style, ['ama', 'nature'], true ) ) {
                return '<span class="ck-cite ck-cite--sup" id="ref-' . esc_attr( $a['id'] ) . '"><sup>' . '<a href="#cite-' . esc_attr( $a['id'] ) . '">' . (int) $this->citation_number( $a['id'] ) . '</a></sup></span>';
            }
            $cite_class = ( $style === 'web-native' ? 'ck-cite ck-cite--web-native' : 'ck-cite' );
            return '<span class="' . $cite_class . '" id="ref-' . esc_attr( $a['id'] ) . '"><a href="#cite-' . esc_attr( $a['id'] ) . '">' . $marker . '</a></span>';
        }

        public function sc_tooltip( $atts, string $content = '' ) : string {
            $atts = shortcode_atts( [
                'style'      => 'dashed',
                'tip'        => '',
                'definition' => '',
                'glossary'   => '',
            ], $atts );
            $glossary_attr = ( (int) $atts['glossary'] > 0 ? ' data-ck-glossary="' . (int) $atts['glossary'] . '"' : '' );
            $style = trim( (string) $atts['style'] );
            if ( $style === '' ) {
                $style = 'dashed';
            }
            $is_underline = in_array( $style, ['dashed', 'dotted'], true );
            if ( $is_underline ) {
                $tip_attr = trim( wp_kses_post( $atts['tip'] ) );
                $def_attr = trim( wp_kses_post( $atts['definition'] ) );
                $inner = trim( wp_kses_post( $content ) );
                if ( $tip_attr !== '' || $def_attr === '' ) {
                    $term = $tip_attr;
                    $definition = $inner;
                } else {
                    $term = $inner;
                    $definition = $def_attr;
                }
                if ( $term === '' ) {
                    return '';
                }
                $definition = $this->glossary_definition( (int) $atts['glossary'], $definition );
                if ( $definition === '' ) {
                    return '<span class="ck-tooltip ck-tooltip-' . esc_attr( $style ) . '">' . $term . '</span>';
                }
                return '<span class="ck-tooltip ck-tooltip-' . esc_attr( $style ) . '" tabindex="0" data-ck-popup="' . self::popup_attr( $definition ) . '"' . $glossary_attr . '>' . $term . '</span>';
            }
            $marker = wp_strip_all_tags( $style );
            $marker = $this->mb_cut( $marker, 0, 10 );
            if ( $marker === '' ) {
                $marker = '*';
            }
            $tip = trim( wp_kses_post( $content ) );
            if ( $tip === '' ) {
                $tip = trim( wp_kses_post( $atts['definition'] ) );
            }
            if ( $tip === '' ) {
                $tip = trim( wp_kses_post( $atts['tip'] ) );
            }
            if ( $tip === '' ) {
                return '';
            }
            return '<span class="ck-tooltip ck-tooltip-symbol" tabindex="0" data-ck-popup="' . self::popup_attr( $tip ) . '">' . '<sup>' . esc_html( $marker ) . '</sup>' . '</span>';
        }

        /**
         * A tooltip linked to a glossary term shows the term's current definition, so editing
         * the term reaches every tooltip linked to it. The tooltip's own wording, which may carry
         * Premium formatting, is kept while it still says the same as the term.
         */
        private function glossary_definition( int $term_id, string $definition ) : string {
            if ( $term_id <= 0 || !class_exists( 'CiteKit_Glossary' ) ) {
                return $definition;
            }
            $glossary = CiteKit_Glossary::instance();
            $t = $glossary->get( $term_id );
            if ( !$t || !$glossary->licensed_set( (int) $t['glossary_id'] ) ) {
                return $definition;
            }
            $stored = trim( (string) $t['definition'] );
            if ( $stored === '' ) {
                return $definition;
            }
            $norm = static function ( string $s ) : string {
                return trim( preg_replace( '/\\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
            };
            if ( $norm( $definition ) === $norm( $stored ) ) {
                return $definition;
            }
            return nl2br( esc_html( $stored ), false );
        }

        /**
         * [footnote]Note[/footnote], and [footnote ref="2"] to point at footnote 2 again.
         * Every other footnote syntax CiteKit reads ends up here.
         */
        public function sc_footnote( $atts, $content = '' ) : string {
            global $post;
            if ( !$post instanceof WP_Post ) {
                return '';
            }
            $post_id = (int) $post->ID;
            $atts = ( is_array( $atts ) ? $atts : [] );
            if ( isset( $atts['ref'] ) ) {
                $n = absint( $atts['ref'] );
                if ( !$n || empty( $this->footnotes[$post_id] ) || $n > count( $this->footnotes[$post_id] ) ) {
                    return '';
                }
                $k = $this->fn_repeats[$post_id][$n] = ($this->fn_repeats[$post_id][$n] ?? 1) + 1;
                $p = $this->fn_prefix( $post_id );
                return $this->fn_marker(
                    $post_id,
                    $n,
                    $this->footnotes[$post_id][$n - 1],
                    'ck-footnote ck-footnote--repeat',
                    'fnref-' . $p . $n . '-' . $k
                );
            }
            // Only expand the exact citation syntax emitted by Publisher inside a native note.
            // Do not execute arbitrary nested shortcodes from imported document text.
            if ( ($atts['publisher'] ?? '') === '1' ) {
                $previous = $this->publisher_note_context;
                $this->publisher_note_context = true;
                try {
                    $content = preg_replace_callback( '/\\[cite id="([A-Za-z0-9][A-Za-z0-9._:-]{0,127})"(?: also="([A-Za-z0-9._:,-]{1,4000})")?\\]/', function ( $m ) {
                        return $this->sc_cite( [
                            'id'   => $m[1],
                            'also' => $m[2] ?? '',
                        ] );
                    }, (string) $content );
                } finally {
                    $this->publisher_note_context = $previous;
                }
            }
            $text = trim( wp_kses_post( (string) $content ) );
            if ( $text === '' ) {
                return '';
            }
            if ( !isset( $this->footnotes[$post_id] ) ) {
                $this->footnotes[$post_id] = [];
            }
            $this->footnotes[$post_id][] = $text;
            $n = count( $this->footnotes[$post_id] );
            return $this->fn_marker( $post_id, $n, $text );
        }

        private function render_footnotes_box(
            string $label,
            array $notes,
            bool $open,
            bool $backlinks,
            string $prefix = ''
        ) : string {
            if ( empty( $notes ) ) {
                return '';
            }
            $label = ( $label !== '' ? $label : 'Footnotes' );
            $count = count( $notes );
            $caret = '<span class="ck-bibliography__caret" aria-hidden="true">' . '<svg viewBox="0 0 20 20" focusable="false" aria-hidden="true"><path d="M5 7.5L10 12.5L15 7.5"></path></svg>' . '</span>';
            $list = '';
            foreach ( array_values( $notes ) as $i => $text ) {
                $n = $i + 1;
                /* translators: %d: footnote number */
                $back = ( $backlinks ? ' <a href="#fnref-' . $prefix . $n . '" class="ck-footnote-back" aria-label="' . esc_attr( sprintf( __( 'Back to footnote %d in the text', 'citation-reference-manager' ), $n ) ) . '">&#8617;</a>' : '' );
                $list .= ( $backlinks ? '<li id="fn-' . $prefix . $n . '" class="ck-footnotes__item" tabindex="-1">' . $text . $back . '</li>' : '<li class="ck-footnotes__item">' . $text . '</li>' );
            }
            return '<section class="ck-bibliography ck-footnotes-section" aria-label="' . esc_attr( $label ) . '">' . '<details class="ck-bibliography__details"' . (( $open ? ' open' : '' )) . '>' . '<summary class="ck-bibliography__summary">' . '<span class="ck-bibliography__title">' . '<span class="ck-bibliography__count">' . esc_html( $count ) . '</span> ' . '<span class="ck-bibliography__label">' . esc_html( $label ) . '</span>' . '</span>' . $caret . '</summary>' . '<div class="ck-bibliography__content">' . '<ol class="ck-footnotes">' . $list . '</ol>' . $this->bibliography_footer( true ) . '</div></details></section>';
        }

        public function sc_footnotes( $atts, ?string $content = null ) : string {
            $atts = shortcode_atts( [
                'title' => 'Footnotes',
                'open'  => get_option( 'citekit_default_open', '1' ),
            ], $atts );
            $title = trim( (string) $atts['title'] );
            $open = !in_array( strtolower( (string) $atts['open'] ), [
                '0',
                'false',
                'no',
                'closed'
            ], true );
            if ( $content !== null && trim( $content ) !== '' ) {
                $items = array_filter( array_map( 'trim', preg_split( '/;\\s*|\\R/', $content ) ) );
                if ( !$items ) {
                    return '';
                }
                return $this->render_footnotes_box(
                    $title,
                    array_map( 'esc_html', $items ),
                    $open,
                    false
                );
            }
            global $post;
            if ( !$post instanceof WP_Post ) {
                return '';
            }
            $post_id = (int) $post->ID;
            $box = ( empty( $this->footnotes[$post_id] ) ? '' : $this->render_footnotes_box(
                $title,
                $this->footnotes[$post_id],
                $open,
                true,
                $this->fn_prefix( $post_id )
            ) );
            // While the post is being shown, the list is filled in once every note on the page is known.
            if ( $this->fn_showing() === $post_id ) {
                return self::fn_list_slot( $title, $open, $box );
            }
            return $box;
        }

        /** The post whose content is being shown right now, or 0. */
        private function fn_showing() : int {
            return ( $this->fn_stack ? (int) end( $this->fn_stack ) : 0 );
        }

        /** Where a footnotes list goes, with its title and open state, until the notes are numbered. */
        private static function fn_list_slot( string $title, bool $open, string $box = '' ) : string {
            $args = base64_encode( (string) wp_json_encode( [
                't' => $title,
                'o' => ( $open ? 1 : 0 ),
            ] ) );
            return '<!--ck-fn-list ' . $args . '-->' . $box . '<!--/ck-fn-list-->';
        }

        /**
         * A footnote found after the shortcodes have run, such as a (( )) note in a table. It is
         * numbered with the rest by finish_footnotes(). $ref repeats footnote $ref.
         */
        public function late_footnote( string $note, int $ref = 0 ) : string {
            $pid = $this->fn_showing();
            if ( !$pid ) {
                return $note;
            }
            if ( $ref > 0 ) {
                return '<sup class="ck-footnote ck-footnote--repeat" data-ck-popup="" data-ck-ref="' . $ref . '">' . '<a href="#fn-0" id="fnref-0" class="ck-footnote-ref">0</a></sup>';
            }
            $note = trim( wp_kses_post( $note ) );
            if ( $note === '' ) {
                return '';
            }
            return $this->fn_marker( $pid, 0, $note );
        }

        /**
         * Numbers every footnote in the finished content in reading order, and fills in the list.
         *
         * Content from shortcodes and blocks (a TablePress table, say) is rendered at different
         * times, and some is cached as finished HTML, so notes can be counted out of order or not
         * at all. Here the page itself is read: each marker carries its note, so the numbers, links
         * and list come out the same however and whenever each part was rendered.
         */
        public function finish_footnotes( $content ) {
            $pid = (int) array_pop( $this->fn_stack );
            if ( !is_string( $content ) || !$pid ) {
                return $content;
            }
            $this->fn_stack[] = $pid;
            if ( class_exists( 'CiteKit_Footnote_Compat' ) ) {
                $late = CiteKit_Footnote_Compat::read_late( $content );
                if ( $late['count'] ) {
                    $content = $late['html'];
                    if ( false === strpos( $content, '<!--ck-fn-list ' ) && false === strpos( $content, 'ck-footnotes-section' ) ) {
                        $content .= "\n" . self::fn_list_slot( 'Footnotes', !in_array( strtolower( (string) get_option( 'citekit_default_open', '1' ) ), [
                            '0',
                            'false',
                            'no',
                            'closed'
                        ], true ) );
                    }
                }
            }
            array_pop( $this->fn_stack );
            if ( false === strpos( $content, 'ck-footnote' ) && false === strpos( $content, '<!--ck-fn-list ' ) ) {
                return $content;
            }
            return $this->number_footnotes( $pid, $content );
        }

        private function number_footnotes( int $pid, string $content ) : string {
            $prefix = $this->fn_prefix( $pid );
            $notes = [];
            $by_text = [];
            $repeats = [];
            $out = preg_replace_callback( '#<sup class="(ck-footnote(?: [^"]*)?)"([^>]*)><a href="\\#fn-[^"]*" id="[^"]*" class="ck-footnote-ref"[^>]*>\\d*</a></sup>#', function ( $m ) use(
                $pid,
                $prefix,
                &$notes,
                &$by_text,
                &$repeats
            ) {
                $attrs = $m[2];
                // Numbered already, as part of another post shown inside this one.
                if ( false !== strpos( $attrs, 'data-ck-numbered' ) ) {
                    return $m[0];
                }
                $class = $m[1];
                $note = ( preg_match( '/data-ck-popup="([^"]*)"/', $attrs, $p ) ? htmlspecialchars_decode( $p[1], ENT_QUOTES ) : '' );
                $num = 0;
                if ( false !== strpos( ' ' . $class . ' ', ' ck-footnote--repeat ' ) ) {
                    if ( preg_match( '/data-ck-ref="(\\d+)"/', $attrs, $r ) ) {
                        $num = ( (int) $r[1] >= 1 && (int) $r[1] <= count( $notes ) ? (int) $r[1] : 0 );
                    } elseif ( isset( $by_text[$note] ) ) {
                        $num = $by_text[$note];
                    }
                    if ( $num ) {
                        $k = $repeats[$num] = ($repeats[$num] ?? 1) + 1;
                        return $this->numbered( $this->fn_marker(
                            $pid,
                            $num,
                            $notes[$num - 1],
                            $class,
                            'fnref-' . $prefix . $num . '-' . $k
                        ) );
                    }
                    if ( $note === '' ) {
                        return '';
                    }
                    $class = 'ck-footnote';
                }
                $notes[] = $note;
                $num = count( $notes );
                if ( !isset( $by_text[$note] ) ) {
                    $by_text[$note] = $num;
                }
                return $this->numbered( $this->fn_marker(
                    $pid,
                    $num,
                    $note,
                    $class
                ) );
            }, $content );
            if ( !is_string( $out ) ) {
                return $content;
            }
            $this->footnotes[$pid] = $notes;
            $done = preg_replace_callback( '#<!--ck-fn-list ([A-Za-z0-9+/=]*)-->.*?<!--/ck-fn-list-->#s', function ( $m ) use($notes, $prefix) {
                $args = json_decode( (string) base64_decode( $m[1] ), true );
                $args = ( is_array( $args ) ? $args : [] );
                return $this->render_footnotes_box(
                    (string) ($args['t'] ?? 'Footnotes'),
                    $notes,
                    !empty( $args['o'] ),
                    true,
                    $prefix
                );
            }, $out );
            return ( is_string( $done ) ? $done : $out );
        }

        /** Marks a footnote marker as numbered, so a post shown around this one leaves it alone. */
        private function numbered( string $marker ) : string {
            return preg_replace(
                '/^<sup class="([^"]*)"/',
                '<sup class="$1" data-ck-numbered',
                $marker,
                1
            );
        }

        public function sc_bibliography( array $atts, ?string $content = null ) : string {
            $atts = shortcode_atts( [
                'style'       => '',
                'title'       => '',
                'description' => '',
                'open'        => get_option( 'citekit_default_open', '1' ),
            ], $atts );
            $style = $this->resolve_post_style( (string) $atts['style'] );
            $label = trim( (string) $atts['title'] );
            if ( $label === '' ) {
                $label = $this->site_heading( $style );
            }
            $desc = trim( (string) $atts['description'] );
            $open = !in_array( strtolower( (string) $atts['open'] ), [
                '0',
                'false',
                'no',
                'closed'
            ], true );
            $items = [];
            $local_style = $this->citator_local_fallback_style( $style );
            $numbering = ( $this->is_alphabetical_style( $local_style ) ? 'unnumbered' : 'numbered' );
            if ( $content !== null && trim( $content ) !== '' ) {
                $parts = array_filter( array_map( 'trim', preg_split( '/;\\s*|\\R/', $content ) ) );
                $n = 0;
                foreach ( $parts as $pt ) {
                    $items[] = [
                        'n'    => ++$n,
                        'id'   => '',
                        'html' => esc_html( $pt ),
                        'url'  => '',
                    ];
                }
            } else {
                global $post, $wpdb;
                if ( !$post ) {
                    return '';
                }
                $ids = $this->extract_ids( $post->post_content );
                if ( !$ids ) {
                    return '';
                }
                $t = $wpdb->prefix . self::TABLE;
                $rows = [];
                $missing = [];
                $this->prime_refs( $ids );
                foreach ( $ids as $u ) {
                    $r = $this->ref_row( (string) $u );
                    if ( $r ) {
                        $rows[$u] = $r;
                    } else {
                        $missing[] = $u;
                        // Editors see a pointer for a citation whose reference isn't in the library.
                        if ( $this->sees_missing_details() ) {
                            $rows[$u] = (object) [
                                'uuid'   => $u,
                                'title'  => '',
                                'author' => '',
                            ];
                        }
                    }
                }
                if ( $missing ) {
                    do_action( 'citekit_bibliography_missing_references', $missing, (int) $post->ID );
                    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                        error_log( sprintf(
                            'CiteKit: %d cited reference(s) not found in the library for post %d: %s',
                            count( $missing ),
                            (int) $post->ID,
                            implode( ', ', $missing )
                        ) );
                    }
                }
                // Never mix a partial remote bibliography with local fallback entries.
                // A complete render switches the entire list (and citation clusters) together.
                $more = $this->citator_post( $style );
                $layout = [];
                $ready = (bool) $more;
                foreach ( $rows as $u => $r ) {
                    if ( !$this->is_empty_reference( $r ) && !isset( $more[(string) $u] ) ) {
                        $ready = false;
                        break;
                    }
                }
                if ( $ready ) {
                    $layout = CiteKit_Citator::instance()->layout( 'post:' . (int) $post->ID, $style );
                    if ( $layout ) {
                        $rank = array_flip( $layout['order'] );
                        uksort( $rows, static function ( $x, $y ) use($rank) {
                            return ($rank[(string) $x] ?? PHP_INT_MAX) <=> ($rank[(string) $y] ?? PHP_INT_MAX);
                        } );
                        $numbering = ( $layout['numbered'] ? 'numbered' : 'unnumbered' );
                    }
                } else {
                    $more = [];
                    if ( $this->is_alphabetical_style( $local_style ) ) {
                        uasort( $rows, function ( $x, $y ) use($local_style) {
                            return strcmp( $this->sort_key( $x, $local_style ), $this->sort_key( $y, $local_style ) );
                        } );
                    }
                }
                $this->year_suffix = ( in_array( $local_style, ['apa', 'harvard', 'chicago-ad'], true ) ? $this->post_suffixes() : [] );
                $this->mla_prev_names = null;
                $n = 0;
                foreach ( $rows as $u => $r ) {
                    // A cited source with no details yet: editors get a pointer to fix it; visitors see
                    // neither the entry nor its citation, and the numbering counts only what they see.
                    if ( $this->is_empty_reference( $r ) ) {
                        if ( !$this->sees_missing_details() ) {
                            continue;
                        }
                        $n++;
                        $items[] = [
                            'n'    => $n,
                            'id'   => $u,
                            'html' => '<span class="ck-bib-missing">' . $this->missing_details_text( $u ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=citekit-library' ) ) . '">' . esc_html__( 'Add them in the reference library', 'citation-reference-manager' ) . '</a></span>',
                            'url'  => '',
                        ];
                        continue;
                    }
                    $n++;
                    if ( isset( $more[(string) $u] ) ) {
                        $html = '<span class="ck-bib-entry ck-bib-csl">' . $more[(string) $u] . '</span>';
                    } else {
                        $html = $this->format_entry( $r, $local_style, $u );
                    }
                    $items[] = [
                        'n'    => $n,
                        'id'   => $u,
                        'html' => $html,
                        'url'  => '',
                    ];
                }
            }
            if ( !$items ) {
                return '';
            }
            return $this->render_bibliography(
                $label,
                $desc,
                $items,
                $open,
                $numbering
            );
        }

        private function render_bibliography(
            string $label,
            string $desc,
            array $items,
            bool $open,
            string $numbering = 'numbered'
        ) : string {
            $label = ( $label !== '' ? $label : self::style_heading( self::DEFAULT_STYLE ) );
            $count = count( $items );
            $caret = '<span class="ck-bibliography__caret" aria-hidden="true">' . '<svg viewBox="0 0 20 20" focusable="false" aria-hidden="true"><path d="M5 7.5L10 12.5L15 7.5"></path></svg>' . '</span>';
            $list = '';
            foreach ( $items as $it ) {
                $id_attr = ( $it['id'] !== '' ? ' id="cite-' . esc_attr( $it['id'] ) . '"' : '' );
                $num = '';
                if ( $numbering !== 'unnumbered' ) {
                    $mark = ( $numbering === 'bracketed' ? '[' . $it['n'] . ']' : $it['n'] . '.' );
                    $num = ( $it['id'] !== '' ? '<a class="ck-reference__number" href="#ref-' . esc_attr( $it['id'] ) . '" aria-label="' . esc_attr( sprintf( 'Back to citation %d', $it['n'] ) ) . '">' . esc_html( $mark ) . '</a>' : '<span class="ck-reference__number">' . esc_html( $mark ) . '</span>' );
                }
                $src = '';
                if ( $it['url'] !== '' ) {
                    $src = ' <a class="ck-reference__source-link" href="' . esc_url( $it['url'] ) . '"' . ' target="_blank" rel="noopener noreferrer"' . ' aria-label="' . esc_attr( sprintf( 'Open reference %d source in a new tab', $it['n'] ) ) . '">' . '<span class="ck-screen-reader-text">Open source</span></a>';
                }
                $list .= '<li class="ck-reference"' . $id_attr . '>' . '<p class="ck-reference__citation">' . $num . $it['html'] . $src . '</p></li>';
            }
            $desc_html = ( $desc !== '' ? '<p class="ck-bibliography__description">' . esc_html( $desc ) . '</p>' : '' );
            $section_class = 'ck-bibliography' . (( $numbering === 'unnumbered' ? ' ck-bibliography--hanging' : '' ));
            $num_style = '';
            if ( $numbering !== 'unnumbered' && $count ) {
                // Room for the widest number, so wrapped lines line up with the start of each entry.
                $chars = strlen( (string) max( ( array_column( $items, 'n' ) ?: [$count] ) ) ) + (( $numbering === 'bracketed' ? 2 : 1 ));
                $num_style = ' style="--ck-bib-num-w:' . (int) (ceil( $chars * 8.6 ) + 10) . 'px"';
            }
            return '<section class="' . $section_class . '"' . $num_style . ' aria-label="' . esc_attr( $label ) . '">' . '<details class="ck-bibliography__details"' . (( $open ? ' open' : '' )) . '>' . '<summary class="ck-bibliography__summary">' . '<span class="ck-bibliography__title">' . '<span class="ck-bibliography__count">' . esc_html( $count ) . '</span> ' . '<span class="ck-bibliography__label">' . esc_html( $label ) . '</span>' . '</span>' . $caret . '</summary>' . '<div class="ck-bibliography__content">' . $desc_html . '<ol class="ck-bibliography__list">' . $list . '</ol>' . $this->bibliography_footer() . '</div></details></section>';
        }

        /**
         * Library rows for these citation ids, fetched in one query and keyed by id.
         * Ids that are no longer in the library are left out.
         */
        public function references_by_ids( array $uuids ) : array {
            $uuids = array_values( array_unique( array_filter( array_map( 'strval', $uuids ), 'strlen' ) ) );
            if ( !$uuids ) {
                return [];
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $out = [];
            foreach ( array_chunk( $uuids, 500 ) as $chunk ) {
                $ph = implode( ', ', array_fill( 0, count( $chunk ), '%s' ) );
                $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE uuid IN ({$ph})", $chunk ) );
                foreach ( (array) $rows as $r ) {
                    $out[(string) $r->uuid] = $r;
                }
            }
            return $out;
        }

        /** The style a reference list uses: its own when one is allowed and set, otherwise the page's. */
        public function list_style( string $requested ) : string {
            $requested = strtolower( trim( $requested ) );
            if ( $requested !== '' && $this->is_premium_active() && in_array( $requested, apply_filters( 'citekit_allowed_styles', self::STYLES ), true ) ) {
                return $requested;
            }
            return $this->resolve_post_style();
        }

        /** What a reference list sorts on: lead names as the style orders them, year and title. */
        public function list_sort_fields( stdClass $r, string $style ) : array {
            $names = $this->citation_surnames( $r );
            $lead = ( $names ? implode( ' ', $names ) : '' );
            $title = preg_replace( '/^(the|a|an)\\s+/i', '', trim( (string) ($r->title ?? '') ) );
            $fold = static function ( string $s ) : string {
                return strtolower( ( function_exists( 'remove_accents' ) ? remove_accents( $s ) : $s ) );
            };
            return [
                'author' => $fold( $lead ),
                'year'   => $this->source_year( $r ),
                'title'  => $fold( (string) $title ),
            ];
        }

        /** Whether a library row has none of the details a list entry needs. */
        public function reference_is_empty( $r ) : bool {
            return $this->is_empty_reference( $r );
        }

        /**
         * A reference list that isn't tied to the citations in a post, such as a Reference Set.
         * Entries are formatted exactly as in a bibliography, without numbers or links back to
         * citations, under optional group headings.
         *
         * @param array<int, array{heading:string, rows:array}> $groups
         */
        public function render_reference_list(
            string $label,
            string $desc,
            array $groups,
            string $style_override,
            bool $open,
            string $extra_class = ''
        ) : string {
            $style = $this->list_style( $style_override );
            $all = [];
            foreach ( $groups as $g ) {
                foreach ( $g['rows'] as $r ) {
                    $all[] = $r;
                }
            }
            $saved_suffix = $this->year_suffix;
            $this->year_suffix = ( in_array( $style, ['apa', 'harvard', 'chicago-ad'], true ) ? $this->list_suffixes( $all ) : [] );
            $more = [];
            if ( class_exists( 'CiteKit_Citator' ) && CiteKit_Citator::handles( $style ) ) {
                $keyed = [];
                foreach ( $all as $r ) {
                    if ( !$this->is_empty_reference( $r ) ) {
                        $keyed[(string) $r->uuid] = $r;
                    }
                }
                $more = CiteKit_Citator::instance()->entries( 'list:' . md5( $style . '|' . implode( ',', array_keys( $keyed ) ) ), $style, $keyed );
            }
            $count = 0;
            $body = '';
            foreach ( $groups as $g ) {
                $this->mla_prev_names = null;
                $list = '';
                foreach ( $g['rows'] as $r ) {
                    if ( $this->is_empty_reference( $r ) ) {
                        continue;
                    }
                    if ( isset( $more[(string) $r->uuid] ) ) {
                        $html = '<span class="ck-bib-entry ck-bib-csl">' . $more[(string) $r->uuid] . '</span>';
                    } else {
                        $html = $this->format_entry( $r, $style, (string) $r->uuid );
                    }
                    $list .= '<li class="ck-reference"><p class="ck-reference__citation">' . $html . '</p></li>';
                    $count++;
                }
                if ( $list === '' ) {
                    continue;
                }
                if ( $g['heading'] !== '' ) {
                    $body .= '<h3 class="ck-reference-set__group">' . esc_html( $g['heading'] ) . '</h3>';
                }
                $body .= '<ol class="ck-bibliography__list">' . $list . '</ol>';
            }
            $this->year_suffix = $saved_suffix;
            $this->mla_prev_names = null;
            if ( !$count ) {
                return '';
            }
            $label = ( $label !== '' ? $label : $this->site_heading( $style ) );
            $caret = '<span class="ck-bibliography__caret" aria-hidden="true">' . '<svg viewBox="0 0 20 20" focusable="false" aria-hidden="true"><path d="M5 7.5L10 12.5L15 7.5"></path></svg>' . '</span>';
            $desc_html = ( $desc !== '' ? '<p class="ck-bibliography__description">' . esc_html( $desc ) . '</p>' : '' );
            $class = 'ck-bibliography ck-bibliography--hanging ck-reference-set' . (( $extra_class !== '' ? ' ' . $extra_class : '' ));
            return '<section class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( $label ) . '">' . '<details class="ck-bibliography__details"' . (( $open ? ' open' : '' )) . '>' . '<summary class="ck-bibliography__summary">' . '<span class="ck-bibliography__title">' . '<span class="ck-bibliography__label">' . esc_html( $label ) . '</span>' . '</span>' . $caret . '</summary>' . '<div class="ck-bibliography__content">' . $desc_html . $body . $this->bibliography_footer() . '</div></details></section>';
        }

        /** Letters for works by the same authors in the same year (2020a, 2020b) within one list. */
        private function list_suffixes( array $rows ) : array {
            $groups = [];
            foreach ( $rows as $r ) {
                $names = $this->citation_surnames( $r );
                if ( !$names ) {
                    continue;
                }
                $k = strtolower( implode( '|', $names ) ) . '#' . (( $this->source_year( $r ) ?: 'nd' ));
                // Letters follow title order, ignoring a leading "A", "An" or "The", as the list itself sorts.
                $groups[$k][(string) $r->uuid] = strtolower( (string) preg_replace( '/^(the|a|an)\\s+/i', '', trim( (string) ($r->title ?? '') ) ) );
            }
            $map = [];
            foreach ( $groups as $members ) {
                if ( count( $members ) < 2 ) {
                    continue;
                }
                asort( $members );
                $i = 0;
                foreach ( array_keys( $members ) as $u ) {
                    $map[$u] = chr( 97 + $i++ );
                }
            }
            return $map;
        }

        public function badge_default() : string {
            return '0';
        }

        /** Read a numeric User ID, or extract the User ID from a previously saved referral. */
        private static function badge_affiliate_user_id( $value ) : string {
            if ( !is_string( $value ) ) {
                return '';
            }
            $value = trim( $value );
            if ( preg_match( '~^[1-9][0-9]{0,19}$~D', $value ) ) {
                return $value;
            }
            if ( preg_match( '~^(?:https://r\\.freemius\\.com/)?[1-9][0-9]{0,19}/([1-9][0-9]{0,19})/?(?:[?#][^\\x00-\\x20\\x7f]*)?$~D', $value, $matches ) ) {
                return $matches[1];
            }
            return '';
        }

        public function sanitize_badge_affiliate_url( $value ) : string {
            if ( is_string( $value ) && trim( $value ) === '' ) {
                return '';
            }
            if ( !is_string( $value ) || !preg_match( '~^[1-9][0-9]{0,19}$~D', trim( $value ) ) ) {
                add_settings_error( 'citekit_badge_affiliate_url', 'citekit_invalid_affiliate_url', __( 'Enter your numeric User ID, not your Affiliate ID. The previous User ID was retained.', 'citation-reference-manager' ) . ' ' . CiteKit_AI_Help::link( 'affiliate' ) );
                return self::badge_affiliate_user_id( get_option( 'citekit_badge_affiliate_url', '' ) );
            }
            return trim( $value );
        }

        private function bibliography_footer( bool $footnotes = false ) : string {
            if ( '1' !== get_option( 'citekit_show_badge_link', $this->badge_default() ) ) {
                return '';
            }
            $affiliate = self::badge_affiliate_user_id( get_option( 'citekit_badge_affiliate_url', '' ) );
            $url = ( $affiliate !== '' ? 'https://citekit.com/recommend/bibliography-generator/' . $affiliate . '/' : add_query_arg( [
                'utm_source' => 'citekit-badge',
                'utm_medium' => 'referral',
            ], 'https://citekit.com/' ) );
            $label = ( $footnotes ? __( 'Footnotes generated by CiteKit', 'citation-reference-manager' ) : __( 'Bibliography generated by CiteKit', 'citation-reference-manager' ) );
            $rel = ( $affiliate !== '' ? 'sponsored nofollow' : 'nofollow' );
            return '<div class="ck-bibliography__footer"><a class="ck-bibliography__credit" href="' . esc_url( $url ) . '" rel="' . esc_attr( $rel ) . '">' . esc_html( $label ) . '</a></div>';
        }

        public static function strip_code_regions( string $html ) : string {
            if ( false === stripos( $html, '<pre' ) && false === stripos( $html, '<code' ) ) {
                return $html;
            }
            if ( !apply_filters( 'citekit_skip_code_regions', true, $html ) ) {
                return $html;
            }
            return (string) preg_replace_callback( '#<(pre|code)\\b([^>]*)>(.*?)</\\1>#is', static function ( $m ) {
                if ( false !== stripos( $m[2], 'data-ck-live' ) ) {
                    return $m[0];
                }
                return '<' . $m[1] . $m[2] . '>' . str_repeat( ' ', strlen( $m[3] ) ) . '</' . $m[1] . '>';
            }, $html );
        }

        private function extract_ids( string $html ) : array {
            $key = md5( $html );
            if ( isset( $this->ids_memo[$key] ) ) {
                return $this->ids_memo[$key];
            }
            if ( count( $this->ids_memo ) > 50 ) {
                $this->ids_memo = [];
            }
            return $this->ids_memo[$key] = $this->find_ids( $html );
        }

        private function find_ids( string $html ) : array {
            $html = self::strip_code_regions( $html );
            // Every citation form, collected with its position so the numbers follow the order in the post.
            $found = [];
            $collect = static function ( string $re, callable $id_of ) use($html, &$found) {
                if ( preg_match_all(
                    $re,
                    $html,
                    $m,
                    PREG_SET_ORDER | PREG_OFFSET_CAPTURE
                ) ) {
                    foreach ( $m as $x ) {
                        $id = $id_of( $x );
                        if ( $id !== '' ) {
                            $found[] = [$x[0][1], $id];
                        }
                    }
                }
            };
            $collect( '/\\[cite\\s+id="([^"]+)"/i', static fn( $x ) => $x[1][0] );
            $collect( '/wp:citekit\\/cite\\s+(\\{[^}]+\\})/i', static function ( $x ) {
                $d = json_decode( $x[1][0], true );
                return ( is_array( $d ) && is_string( $d['citationId'] ?? null ) ? $d['citationId'] : '' );
            } );
            $collect( '/class="ck-cite-token"[^>]*data-id="([^"]+)"/i', static fn( $x ) => $x[1][0] );
            $collect( '/data-id="([^"]+)"[^>]*class="ck-cite-token"/i', static fn( $x ) => $x[1][0] );
            usort( $found, static fn( $a, $b ) => $a[0] <=> $b[0] );
            return array_values( array_unique( array_filter( array_column( $found, 1 ) ) ) );
        }

        public function citation_number_public( string $uuid ) : int {
            return $this->citation_number( $uuid );
        }

        private function citation_number( string $uuid ) : int {
            global $post;
            if ( !$post ) {
                return 0;
            }
            $list = $this->shown_ids();
            $idx = array_search( $uuid, $list, true );
            return ( $idx === false ? 0 : $idx + 1 );
        }

        /** A cited reference with no title and no author yet. */
        private function is_empty_reference( $r ) : bool {
            if ( !$r ) {
                return true;
            }
            foreach ( [
                'title',
                'author',
                'url',
                'doi',
                'isbn'
            ] as $k ) {
                if ( trim( (string) ($r->{$k} ?? '') ) !== '' ) {
                    return false;
                }
            }
            $creators = json_decode( (string) ($r->creators ?? ''), true );
            return !(is_array( $creators ) && $creators);
        }

        /** Who sees citations whose details are missing, and the notes pointing to them: people who can edit this post. */
        private function sees_missing_details() : bool {
            global $post;
            return ( $post instanceof WP_Post ? current_user_can( 'edit_post', $post->ID ) : current_user_can( 'edit_posts' ) );
        }

        /** The style a given post's citations are written in. */
        public function post_style_for( $p ) : string {
            global $post;
            $keep = $post;
            $post = ( $p instanceof WP_Post ? $p : $post );
            $style = $this->resolve_post_style();
            $post = $keep;
            return $style;
        }

        private array $shown_cache = [];

        /** Which posts cite which references (null while References is off). */
        private ?CiteKit_Usage_Index $usage = null;

        /** What an edit saved in this request changed: citations before and after, and whether the status changed. */
        private array $cite_change = [];

        /** Posts whose counts this request has already updated, with the content they were updated for. */
        private array $counted = [];

        /** Reference rows read during this request, keyed by citation id (null: not in the library). */
        private array $ref_rows = [];

        /** Citation ids found in a piece of content, keyed by its hash. */
        private array $ids_memo = [];

        /**
         * Reads the given references in one query and keeps them for the rest of the request, so a
         * post that is rendered more than once, or that asks for the same source in several places,
         * reads each reference once.
         */
        public function prime_refs( array $uuids ) : void {
            $need = [];
            foreach ( $uuids as $u ) {
                $u = (string) $u;
                if ( $u !== '' && !array_key_exists( $u, $this->ref_rows ) ) {
                    $need[$u] = true;
                }
            }
            if ( !$need ) {
                return;
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            foreach ( array_chunk( array_keys( $need ), 200 ) as $chunk ) {
                $ph = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
                $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE uuid IN ({$ph})", $chunk ) );
                $by = [];
                foreach ( (array) $rows as $r ) {
                    $by[strtolower( (string) $r->uuid )] = $r;
                }
                foreach ( $chunk as $u ) {
                    $this->ref_rows[$u] = $by[strtolower( $u )] ?? null;
                }
            }
        }

        /** One reference row, from this request's reads. */
        public function ref_row( string $uuid ) {
            if ( !array_key_exists( $uuid, $this->ref_rows ) ) {
                $this->prime_refs( [$uuid] );
            }
            return $this->ref_rows[$uuid] ?? null;
        }

        /** Any change to the references table makes the rows read so far out of date. */
        public function watch_ref_writes( $query ) {
            if ( $this->ref_rows && is_string( $query ) && false !== stripos( $query, self::TABLE ) && preg_match( '/^\\s*(?:UPDATE|INSERT|DELETE|REPLACE|TRUNCATE|ALTER)\\b/i', $query ) ) {
                $this->ref_rows = [];
            }
            return $query;
        }

        /**
         * The cited references in the current post that are published, in citation order.
         * Editors see every citation; visitors don't see citations whose reference is missing
         * from the library or has no details yet, and the numbers count only what they see.
         */
        private function shown_ids() : array {
            global $post, $wpdb;
            if ( !$post ) {
                return [];
            }
            $ids = array_values( $this->extract_ids( (string) $post->post_content ) );
            $this->prime_refs( $ids );
            $editor = $this->sees_missing_details();
            if ( $editor ) {
                return $ids;
            }
            $key = (int) $post->ID . ':' . md5( implode( "\n", $ids ) );
            if ( isset( $this->shown_cache[$key] ) ) {
                return $this->shown_cache[$key];
            }
            $t = $wpdb->prefix . self::TABLE;
            $out = [];
            foreach ( $ids as $u ) {
                if ( !$this->is_empty_reference( $this->ref_row( $u ) ) ) {
                    $out[] = $u;
                }
            }
            return $this->shown_cache[$key] = $out;
        }

        /** Whether a citation is published for the current reader. */
        private function is_shown( string $uuid ) : bool {
            global $post;
            return !$post || in_array( $uuid, $this->shown_ids(), true );
        }

        private function missing_details_text( string $uuid ) : string {
            /* translators: %s: reference id */
            return sprintf( esc_html__( 'Details missing for “%s”.', 'citation-reference-manager' ), esc_html( $uuid ) );
        }

        private static function popup_attr( string $html ) : string {
            return htmlspecialchars(
                $html,
                ENT_QUOTES,
                'UTF-8',
                true
            );
        }

        public static function sanitize_reference_row( array $row ) : array {
            $multiline = ['note', 'prompt'];
            $skip = [
                'uuid',
                'sync_uuid',
                'creators',
                'source_type',
                'post_count',
                'updated_at',
                'synced_at',
                'dirty',
                'deleted',
                'created_by'
            ];
            foreach ( $row as $col => $val ) {
                if ( in_array( $col, $skip, true ) || !is_scalar( $val ) ) {
                    continue;
                }
                if ( 'url' === $col ) {
                    $row[$col] = esc_url_raw( (string) $val );
                } elseif ( in_array( $col, $multiline, true ) ) {
                    $row[$col] = sanitize_textarea_field( (string) $val );
                } else {
                    $row[$col] = sanitize_text_field( (string) $val );
                }
            }
            return $row;
        }

        public function can_manage_references() : bool {
            $cap = (string) apply_filters( 'citekit_manage_references_capability', CiteKit_Roles::EDIT_REFS );
            return current_user_can( $cap );
        }

        public function user_can_modify_reference( string $uuid ) : bool {
            if ( $this->can_manage_references() ) {
                return true;
            }
            $citing = $this->posts_citing( $uuid );
            foreach ( $citing as $pid ) {
                if ( !current_user_can( 'edit_post', (int) $pid ) ) {
                    return false;
                }
            }
            $owner = $this->reference_owner( $uuid );
            if ( null === $owner ) {
                return true;
            }
            if ( $owner > 0 ) {
                return $owner === get_current_user_id();
            }
            return !empty( $citing );
        }

        public function maybe_add_owner_column() : void {
            if ( $this->owner_column() ) {
                return;
            }
            if ( get_transient( 'citekit_owner_column_retry' ) ) {
                return;
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            if ( !$wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
                return;
            }
            if ( !$this->column_exists( 'created_by' ) ) {
                $wpdb->query( "ALTER TABLE `{$t}` ADD COLUMN `created_by` BIGINT UNSIGNED NOT NULL DEFAULT 0" );
            }
            if ( $this->column_exists( 'created_by' ) ) {
                update_option( 'citekit_owner_column', '1', true );
            } else {
                set_transient( 'citekit_owner_column_retry', 1, HOUR_IN_SECONDS );
            }
        }

        private function owner_column() : bool {
            return get_option( 'citekit_owner_column' ) === '1';
        }

        private function column_exists( string $col ) : bool {
            global $wpdb;
            $suppress = $wpdb->suppress_errors( true );
            $ok = false !== $wpdb->query( "SELECT `" . esc_sql( $col ) . "` FROM `{$wpdb->prefix}" . self::TABLE . "` LIMIT 1" );
            $wpdb->suppress_errors( $suppress );
            return $ok;
        }

        private function reference_owner( string $uuid ) : ?int {
            global $wpdb;
            $t = "`{$wpdb->prefix}" . self::TABLE . "`";
            if ( !$this->owner_column() ) {
                $exists = $wpdb->get_var( $wpdb->prepare( "SELECT uuid FROM {$t} WHERE uuid = %s", $uuid ) );
                return ( null === $exists ? null : 0 );
            }
            $owner = $wpdb->get_var( $wpdb->prepare( "SELECT created_by FROM {$t} WHERE uuid = %s", $uuid ) );
            return ( null === $owner ? null : (int) $owner );
        }

        public function reassign_reference_owner( int $user_id, $reassign = null ) : void {
            if ( !$this->owner_column() ) {
                return;
            }
            global $wpdb;
            $wpdb->update(
                $wpdb->prefix . self::TABLE,
                [
                    'created_by' => ( $reassign ? (int) $reassign : 0 ),
                ],
                [
                    'created_by' => $user_id,
                ],
                ['%d'],
                ['%d']
            );
        }

        private function insert_placeholder( string $uuid, int $owner ) : void {
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            if ( $this->owner_column() ) {
                $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$t}` (uuid, created_by) VALUES (%s, %d)", $uuid, $owner ) );
            } else {
                $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$t}` (uuid) VALUES (%s)", $uuid ) );
            }
        }

        private function posts_citing( string $uuid ) : array {
            if ( $this->index_ready() ) {
                return array_map( static fn( $r ) => (int) $r->ID, $this->usage->citing( $uuid, "p.post_status NOT IN('trash','auto-draft','inherit') AND p.post_type IN({$this->post_types_in_sql()})" ) );
            }
            global $wpdb;
            $sc_like = '%[cite id="' . $wpdb->esc_like( $uuid ) . '"%';
            $block_like = '%"citationId":"' . $wpdb->esc_like( $uuid ) . '"%';
            $token_like = '%data-id="' . $wpdb->esc_like( $uuid ) . '"%';
            return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts}\n\t\t\t  WHERE post_status NOT IN('trash','auto-draft','inherit')\n\t\t\t    AND post_type IN({$this->post_types_in_sql()})\n\t\t\t    AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s )",
                $sc_like,
                $block_like,
                $token_like
            ) ) );
        }

        /** Every reference a post's content cites, including grouped ones ([cite id="a" also="b,c"]). */
        private function ids_cited_in( string $html ) : array {
            $ids = $this->extract_ids( $html );
            if ( stripos( $html, 'also' ) !== false && preg_match_all( '/\\[cite\\b[^\\]]*\\balso\\s*=\\s*["\']([^"\']*)["\']/i', self::strip_code_regions( $html ), $m ) ) {
                foreach ( $m[1] as $list ) {
                    foreach ( explode( ',', $list ) as $id ) {
                        $id = trim( $id );
                        if ( $id !== '' ) {
                            $ids[] = $id;
                        }
                    }
                }
            }
            return array_values( array_unique( $ids ) );
        }

        /**
         * Posts that cite a reference. By default any status except trash, on any public post type;
         * with $published_only, published posts on the post types CiteKit is enabled for.
         * Text that only mentions the ID, or shows a citation inside a code block, doesn't count.
         */
        private function citing_posts( string $uuid, bool $published_only = false ) : array {
            if ( $this->index_ready() ) {
                return $this->usage->citing( $uuid, $this->citing_where( $published_only ) );
            }
            global $wpdb;
            $where = ( $published_only ? "post_status='publish' AND post_type IN('" . implode( "','", array_map( 'esc_sql', $this->post_types() ) ) . "')" : "post_status NOT IN('trash','auto-draft','inherit') AND post_type IN({$this->post_types_in_sql()})" );
            $markers = "( post_content LIKE '%[cite %' OR post_content LIKE '%ck-cite-token%' OR post_content LIKE '%\"citationId\":%' )";
            $rows = (array) $wpdb->get_results( "SELECT ID, post_title, post_status, post_type, post_content FROM {$wpdb->posts}\n\t\t\t  WHERE {$where} AND {$markers} AND " . $wpdb->prepare( 'post_content LIKE %s', '%' . $wpdb->esc_like( $uuid ) . '%' ) );
            $out = [];
            foreach ( $rows as $r ) {
                if ( in_array( $uuid, $this->ids_cited_in( (string) $r->post_content ), true ) ) {
                    unset($r->post_content);
                    $out[] = $r;
                }
            }
            return $out;
        }

        /**
         * Posts that cite a reference, looked up among the posts the last recount found citing
         * anything. Much faster than searching every post; falls back to that search when there
         * is no current recount.
         */
        /** The posts a count includes, as a condition on the posts table (alias p). */
        private function citing_where( bool $published_only ) : string {
            return ( $published_only ? "p.post_status='publish' AND p.post_type IN('" . implode( "','", array_map( 'esc_sql', $this->post_types() ) ) . "')" : "p.post_status NOT IN('trash','auto-draft','inherit') AND p.post_type IN({$this->post_types_in_sql()})" );
        }

        private function citing_posts_known( string $uuid ) : array {
            if ( $this->index_ready() ) {
                return $this->citing_posts( $uuid );
            }
            $snap = get_option( self::COUNTS_OPTION );
            if ( !is_array( $snap ) || ($snap['version'] ?? '') !== self::VERSION || ($snap['types'] ?? '') !== $this->count_types_key() || time() - (int) ($snap['time'] ?? 0) >= self::COUNTS_MAX_AGE || !isset( $snap['posts'] ) ) {
                return $this->citing_posts( $uuid );
            }
            $ids = array_values( array_filter( array_map( 'intval', (array) $snap['posts'] ) ) );
            if ( !$ids ) {
                return [];
            }
            global $wpdb;
            $out = [];
            foreach ( array_chunk( $ids, 500 ) as $chunk ) {
                $in = implode( ',', $chunk );
                $rows = (array) $wpdb->get_results( "SELECT ID, post_title, post_status, post_type, post_content FROM {$wpdb->posts}\n\t\t\t\t  WHERE ID IN({$in}) AND post_status NOT IN('trash','auto-draft','inherit') AND " . $wpdb->prepare( 'post_content LIKE %s', '%' . $wpdb->esc_like( $uuid ) . '%' ) );
                foreach ( $rows as $r ) {
                    if ( in_array( $uuid, $this->ids_cited_in( (string) $r->post_content ), true ) ) {
                        unset($r->post_content);
                        $out[] = $r;
                    }
                }
            }
            return $out;
        }

        private function uuid_in_use( string $uuid ) : bool {
            return (bool) $this->citing_posts( $uuid );
        }

        /** How many published posts cite the reference, on the post types CiteKit is enabled for. */
        private function update_post_count( string $uuid ) : void {
            global $wpdb;
            $wpdb->update(
                $wpdb->prefix . self::TABLE,
                [
                    'post_count' => ( $this->index_ready() ? $this->usage->count_citing( $uuid, $this->citing_where( true ) ) : count( $this->citing_posts( $uuid, true ) ) ),
                ],
                [
                    'uuid' => $uuid,
                ],
                ['%d'],
                ['%s']
            );
        }

        /* ------------------------------------------------------------------
         * CiteBox: the references cited in a post, editable below the editor.
         * ------------------------------------------------------------------ */
        /** Column lengths, so an edit never fails on a value too long for its column. */
        private const CITEBOX_LENGTHS = [
            'author'         => 255,
            'year'           => 10,
            'journal'        => 500,
            'journal_abbrev' => 500,
            'volume'         => 50,
            'issue'          => 50,
            'pages'          => 50,
            'publisher'      => 500,
            'place'          => 255,
            'editor'         => 500,
            'edition'        => 50,
            'doi'            => 255,
            'model'          => 255,
            'accessed'       => 32,
            'number'         => 100,
            'genre'          => 160,
            'version'        => 100,
            'isbn'           => 20,
            'issn'           => 20,
            'pmid'           => 20,
        ];

        public function add_meta_box() : void {
            if ( !current_user_can( CiteKit_Roles::CITE ) ) {
                return;
            }
            add_meta_box(
                'citekit_citations',
                __( 'CiteBox', 'citation-reference-manager' ),
                [$this, 'render_meta_box'],
                $this->post_types(),
                'normal',
                'default'
            );
        }

        /**
         * The fields under "More fields", in display order, with their standard labels.
         * Roles beyond author and editor are included; author, title, year and URL sit in the main row.
         */
        private function citebox_fields() : array {
            $roles = $this->role_labels();
            return [
                'journal'        => __( 'Journal / Container', 'citation-reference-manager' ),
                'journal_abbrev' => __( 'Journal abbreviation', 'citation-reference-manager' ),
                'volume'         => __( 'Volume', 'citation-reference-manager' ),
                'issue'          => __( 'Issue', 'citation-reference-manager' ),
                'number'         => __( 'Number', 'citation-reference-manager' ),
                'pages'          => __( 'Pages', 'citation-reference-manager' ),
                'editor'         => __( 'Editor(s)', 'citation-reference-manager' ),
                'director'       => $roles['director'],
                'writer'         => $roles['writer'],
                'producer'       => $roles['producer'],
                'performer'      => $roles['performer'],
                'host'           => $roles['host'],
                'composer'       => $roles['composer'],
                'narrator'       => $roles['narrator'],
                'publisher'      => __( 'Publisher', 'citation-reference-manager' ),
                'place'          => __( 'Place', 'citation-reference-manager' ),
                'edition'        => __( 'Edition', 'citation-reference-manager' ),
                'version'        => __( 'Version', 'citation-reference-manager' ),
                'genre'          => __( 'Genre', 'citation-reference-manager' ),
                'model'          => __( 'Model', 'citation-reference-manager' ),
                'prompt'         => __( 'Prompt', 'citation-reference-manager' ),
                'doi'            => __( 'DOI', 'citation-reference-manager' ),
                'pmid'           => __( 'PubMed ID', 'citation-reference-manager' ),
                'isbn'           => __( 'ISBN', 'citation-reference-manager' ),
                'accessed'       => __( 'Date accessed', 'citation-reference-manager' ),
            ];
        }

        /** Fields every source type can carry. */
        private const CITEBOX_SHARED = ['doi', 'isbn', 'accessed'];

        /** Characters a citation ID may use: they survive shortcodes, block attributes, HTML and anchors. */
        private const CITEBOX_ID_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,149}$/';

        /** Which section of an open source each field sits in, and how wide it is (of six columns). */
        private function citebox_layout() : array {
            return [
                'source'       => [
                    'title' => 4,
                    'url'   => 4,
                    'year'  => 2,
                    'id'    => 3,
                ],
                'contributors' => [
                    'author'    => 6,
                    'editor'    => 6,
                    'director'  => 3,
                    'writer'    => 3,
                    'producer'  => 3,
                    'performer' => 3,
                    'host'      => 3,
                    'composer'  => 3,
                    'narrator'  => 3,
                ],
                'publication'  => [
                    'journal'        => 4,
                    'journal_abbrev' => 2,
                    'volume'         => 2,
                    'issue'          => 2,
                    'number'         => 2,
                    'pages'          => 2,
                    'publisher'      => 4,
                    'place'          => 2,
                    'edition'        => 2,
                    'version'        => 2,
                    'genre'          => 2,
                    'model'          => 3,
                    'prompt'         => 6,
                ],
                'identifiers'  => [
                    'doi'      => 2,
                    'pmid'     => 2,
                    'isbn'     => 2,
                    'accessed' => 2,
                ],
            ];
        }

        private function citebox_icon( string $name ) : string {
            $paths = [
                'source'       => '<path d="M4 6h16M4 12h10M4 18h7"/>',
                'contributors' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6 6 0 0 1 3.5 6"/>',
                'publication'  => '<path d="M3 21h18M5 21V10l7-5 7 5v11M9 21v-6h6v6"/>',
                'identifiers'  => '<path d="M5 9h15M4 15h15M10 3 8 21M16 3l-2 18"/>',
                'alert'        => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 16.5v.5"/>',
                'chevron'      => '<path d="M6 9l6 6 6-6"/>',
                'external'     => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
                'lock'         => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
                'pen'          => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
                'link-off'     => '<path d="M9 15l6-6M10 6l1-1a4 4 0 0 1 6 6l-1 1M14 18l-1 1a4 4 0 0 1-6-6l1-1M4 4l16 16"/>',
                'person'       => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
                'org'          => '<path d="M4 21V5l8-2v18M12 9h8v12M7 8h2M7 12h2M7 16h2M15 13h2M15 17h2M2 21h20"/>',
            ];
            return '<svg class="ck-cb-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ($paths[$name] ?? '') . '</svg>';
        }

        public function render_meta_box( WP_Post $post ) : void {
            $ids = $this->extract_ids( (string) $post->post_content );
            wp_nonce_field( 'citekit_box_nonce', 'citekit_box_nonce', false );
            printf(
                '<input type="hidden" name="citekit_box_changes" class="ck-citebox-changes" value="" data-ajax="%s" data-nonce="%s" data-msg-format="%s" data-msg-taken="%s" data-msg-renames="%s">',
                esc_url( admin_url( 'admin-ajax.php' ) ),
                esc_attr( wp_create_nonce( 'citekit_box_nonce' ) ),
                esc_attr__( 'Use letters, numbers, dots, dashes, underscores or colons, starting with a letter or number.', 'citation-reference-manager' ),
                esc_attr__( 'Another source already uses this ID.', 'citation-reference-manager' ),
                esc_attr__( 'Saving renames this source in every post that cites it.', 'citation-reference-manager' )
            );
            $notice = get_transient( 'citekit_box_notice_' . get_current_user_id() );
            if ( $notice ) {
                delete_transient( 'citekit_box_notice_' . get_current_user_id() );
                echo '<div class="ck-cb-message">' . $this->citebox_icon( 'alert' ) . '<div>' . esc_html( (string) $notice ) . '<p>' . CiteKit_AI_Help::link( 'citebox', (string) $notice ) . '</p></div></div>';
            }
            if ( !$ids ) {
                echo '<p class="ck-cb-empty">' . esc_html__( 'No citations in this post yet. Add a [cite] shortcode and save, and its details can be filled in here.', 'citation-reference-manager' ) . '</p>';
                return;
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $placeholders = implode( ', ', array_fill( 0, count( $ids ), '%s' ) );
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE uuid IN ({$placeholders})", $ids ) );
            $by_id = [];
            foreach ( (array) $rows as $r ) {
                $by_id[strtolower( (string) $r->uuid )] = $r;
            }
            $type_labels = $this->source_type_labels();
            $type_fields = $this->source_type_fields();
            $by_type = $this->field_labels_by_type();
            $labels = $this->citebox_fields() + [
                'title'  => __( 'Title', 'citation-reference-manager' ),
                'url'    => __( 'URL', 'citation-reference-manager' ),
                'year'   => __( 'Year', 'citation-reference-manager' ),
                'id'     => __( 'Citation ID', 'citation-reference-manager' ),
                'author' => __( 'Author(s)', 'citation-reference-manager' ),
            ];
            $sections = [
                'source'       => __( 'Source', 'citation-reference-manager' ),
                'contributors' => __( 'Contributors', 'citation-reference-manager' ),
                'publication'  => __( 'Publication', 'citation-reference-manager' ),
                'identifiers'  => __( 'Identifiers and access', 'citation-reference-manager' ),
            ];
            $always = [
                'title',
                'url',
                'year',
                'id',
                'author',
                'doi',
                'isbn',
                'accessed'
            ];
            $all_types = array_keys( $type_labels );
            $show_prompt = $this->can_manage_references();
            $role_keys = array_keys( $this->role_labels() );
            $style = $this->post_style_for( $post );
            $style_names = [];
            foreach ( $this->style_options_for_panel() as $o ) {
                if ( $o['value'] !== '' ) {
                    $style_names[$o['value']] = $o['label'];
                }
            }
            $missing = 0;
            foreach ( $ids as $u ) {
                if ( $this->is_empty_reference( $by_id[strtolower( $u )] ?? null ) ) {
                    $missing++;
                }
            }
            echo '<div class="ck-cb">';
            echo '<div class="ck-cb-head">';
            echo '<span class="ck-cb-count">' . esc_html( sprintf( _n(
                '%d source cited',
                '%d sources cited',
                count( $ids ),
                'citation-reference-manager'
            ), count( $ids ) ) ) . '</span>';
            if ( $missing ) {
                echo '<span class="ck-cb-flag">' . $this->citebox_icon( 'alert' ) . esc_html( sprintf( _n(
                    '%d needs details',
                    '%d need details',
                    $missing,
                    'citation-reference-manager'
                ), $missing ) ) . '</span>';
            }
            echo '<span class="ck-cb-style">' . sprintf( esc_html__( 'Shown in %s', 'citation-reference-manager' ), '<b>' . esc_html( $style_names[$style] ?? $style ) . '</b>' ) . '</span>';
            if ( current_user_can( CiteKit_Roles::VIEW_LIBRARY ) ) {
                printf(
                    '<a class="ck-cb-lib" href="%s" target="_blank" rel="noopener">%s%s</a>',
                    esc_url( admin_url( 'admin.php?page=citekit-library' ) ),
                    esc_html__( 'Reference Library', 'citation-reference-manager' ),
                    $this->citebox_icon( 'external' )
                );
            }
            echo '</div><ol class="ck-cb-list">';
            $n = 0;
            foreach ( $ids as $u ) {
                $n++;
                $r = $by_id[strtolower( $u )] ?? null;
                $type = ( $r && !empty( $r->source_type ) ? (string) $r->source_type : 'webpage' );
                $roles = ( $r && class_exists( 'CiteKit_Reference_Schema' ) ? CiteKit_Reference_Schema::role_strings( (string) ($r->creators ?? '') ) : [] );
                $locked = !$this->user_can_modify_reference( (string) $u );
                $empty = $this->is_empty_reference( $r );
                $broken = $r && ($r->link_status ?? '') === 'broken';
                $val = static function ( string $f ) use($r, $roles, $u) : string {
                    if ( $f === 'id' ) {
                        return (string) $u;
                    }
                    if ( array_key_exists( $f, $roles ) ) {
                        return (string) $roles[$f];
                    }
                    return ( $r ? (string) ($r->{$f} ?? '') : '' );
                };
                $preview = '';
                if ( !$empty ) {
                    $this->year_suffix = [];
                    $preview = wp_kses( $this->format_entry( clone $r, $style, (string) $u ), [
                        'span'   => [
                            'class' => true,
                        ],
                        'i'      => [],
                        'em'     => [],
                        'b'      => [],
                        'strong' => [],
                        'sup'    => [],
                        'sub'    => [],
                    ] );
                }
                $classes = 'ck-cb-item' . (( $empty ? ' is-missing is-open' : '' )) . (( $locked ? ' is-locked' : '' ));
                printf(
                    '<li class="%s" data-uuid="%s" data-type="%s">',
                    esc_attr( $classes ),
                    esc_attr( $u ),
                    esc_attr( $type )
                );
                // Summary row.
                echo '<div class="ck-cb-row">';
                echo '<span class="ck-cb-num" aria-hidden="true">' . (int) $n . '</span>';
                echo '<div class="ck-cb-sum">';
                if ( $empty ) {
                    echo '<p class="ck-cb-cite is-missing">' . esc_html__( 'Details missing: readers don’t see this citation yet', 'citation-reference-manager' ) . '</p>';
                } else {
                    echo '<p class="ck-cb-cite">' . $preview . '</p>';
                }
                echo '<div class="ck-cb-meta">';
                echo '<span class="ck-cb-chip is-id" data-id-chip>' . esc_html( (string) $u ) . '</span>';
                if ( $broken ) {
                    echo '<span class="ck-cb-chip is-broken">' . $this->citebox_icon( 'link-off' ) . esc_html__( 'Link broken', 'citation-reference-manager' ) . '</span>';
                }
                if ( $locked ) {
                    echo '<span class="ck-cb-chip is-locked">' . $this->citebox_icon( 'lock' ) . esc_html__( 'Read-only', 'citation-reference-manager' ) . '</span>';
                }
                echo '<span class="ck-cb-chip is-edited">' . $this->citebox_icon( 'pen' ) . esc_html__( 'Edited, saves with the post', 'citation-reference-manager' ) . '</span>';
                echo '</div></div>';
                $verb = ( $locked ? __( 'View', 'citation-reference-manager' ) : __( 'Edit', 'citation-reference-manager' ) );
                printf(
                    '<button type="button" class="ck-cb-toggle" aria-expanded="%1$s" data-closed="%2$s" data-open="%3$s"><span>%4$s</span>%5$s</button>',
                    ( $empty ? 'true' : 'false' ),
                    esc_attr( $verb ),
                    esc_attr__( 'Close', 'citation-reference-manager' ),
                    esc_html( ( $empty ? __( 'Close', 'citation-reference-manager' ) : $verb ) ),
                    $this->citebox_icon( 'chevron' )
                );
                echo '</div>';
                // Edit panel.
                echo '<div class="ck-cb-panel">';
                if ( $locked ) {
                    echo '<div class="ck-cb-notice">' . $this->citebox_icon( 'lock' ) . '<div>' . esc_html__( 'Another author added this source, or it’s cited in posts you can’t edit, so it can’t be changed here. An editor or administrator can update it in the Reference Library.', 'citation-reference-manager' ) . '</div></div>';
                }
                echo $this->reference_form_html( $r, (string) $u, $locked );
                // phpcs:ignore WordPress.Security.EscapeOutput -- escaped while built
                echo '</div></li>';
            }
            echo '</ol></div>';
        }

        /**
         * The fields of one reference, grouped into Source, Contributors, Publication and
         * Identifiers and access. Used by CiteBox and by the Reference Library's details panel.
         */
        private function reference_form_html( $r, string $u, bool $locked ) : string {
            $type_labels = $this->source_type_labels();
            $type_fields = $this->source_type_fields();
            $by_type = $this->field_labels_by_type();
            $labels = $this->citebox_fields() + [
                'title'  => __( 'Title', 'citation-reference-manager' ),
                'url'    => __( 'URL', 'citation-reference-manager' ),
                'year'   => __( 'Year', 'citation-reference-manager' ),
                'id'     => __( 'Citation ID', 'citation-reference-manager' ),
                'author' => __( 'Author(s)', 'citation-reference-manager' ),
            ];
            $sections = [
                'source'       => __( 'Source', 'citation-reference-manager' ),
                'contributors' => __( 'Contributors', 'citation-reference-manager' ),
                'publication'  => __( 'Publication', 'citation-reference-manager' ),
                'identifiers'  => __( 'Identifiers and access', 'citation-reference-manager' ),
            ];
            $always = [
                'title',
                'url',
                'year',
                'id',
                'author',
                'doi',
                'isbn',
                'accessed'
            ];
            $all_types = array_keys( $type_labels );
            $show_prompt = $this->can_manage_references();
            $role_keys = array_keys( $this->role_labels() );
            $type = ( $r && !empty( $r->source_type ) ? (string) $r->source_type : 'webpage' );
            $roles = ( $r && class_exists( 'CiteKit_Reference_Schema' ) ? CiteKit_Reference_Schema::role_strings( (string) ($r->creators ?? '') ) : [] );
            $val = static function ( string $f ) use($r, $roles, $u) : string {
                if ( $f === 'id' ) {
                    return $u;
                }
                if ( array_key_exists( $f, $roles ) ) {
                    return (string) $roles[$f];
                }
                return ( $r ? (string) ($r->{$f} ?? '') : '' );
            };
            $html = '';
            foreach ( $this->citebox_layout() as $section => $fields ) {
                $out = '';
                $any_vis = false;
                if ( $section === 'source' ) {
                    $opts = '';
                    foreach ( $type_labels as $v => $label ) {
                        $opts .= sprintf(
                            '<option value="%s"%s>%s</option>',
                            esc_attr( $v ),
                            selected( $type, $v, false ),
                            esc_html( $label )
                        );
                    }
                    $out .= sprintf(
                        '<div class="ck-f s2"><label>%s</label><select data-ck-field="source_type" data-orig="%s" class="ck-source-type"%s>%s</select></div>',
                        esc_html__( 'Source type', 'citation-reference-manager' ),
                        esc_attr( $type ),
                        ( $locked ? ' disabled' : '' ),
                        $opts
                    );
                    $any_vis = true;
                }
                foreach ( $fields as $f => $span ) {
                    if ( $f === 'prompt' && !$show_prompt ) {
                        continue;
                    }
                    $used_in = ( in_array( $f, $always, true ) ? $all_types : [] );
                    if ( !$used_in ) {
                        foreach ( $type_fields as $tp => $list ) {
                            if ( in_array( $f, $list, true ) ) {
                                $used_in[] = $tp;
                            }
                        }
                    }
                    $type_labels_for = [];
                    foreach ( $by_type as $tp => $map ) {
                        if ( isset( $map[$f] ) ) {
                            $type_labels_for[$tp] = $map[$f];
                        }
                    }
                    $value = $val( $f );
                    $visible = $value !== '' || in_array( $type, $used_in, true );
                    $any_vis = $any_vis || $visible;
                    $label = $type_labels_for[$type] ?? $labels[$f];
                    $is_name = in_array( $f, $role_keys, true ) || in_array( $f, ['author', 'editor'], true );
                    $ph = ( $is_name ? __( 'Family, Given; Organization', 'citation-reference-manager' ) : '' );
                    if ( $f === 'url' ) {
                        $ph = 'https://';
                    }
                    $out .= sprintf(
                        '<div class="ck-f s%1$d ck-f-%2$s" data-used-in="%3$s" data-label="%4$s" data-labels="%5$s"%6$s><label>%7$s</label>',
                        (int) $span,
                        esc_attr( $f ),
                        esc_attr( implode( ',', $used_in ) ),
                        esc_attr( $labels[$f] ),
                        esc_attr( (string) wp_json_encode( (object) $type_labels_for ) ),
                        ( $visible ? '' : ' hidden' ),
                        esc_html( $label )
                    );
                    $attrs = sprintf(
                        ' data-ck-field="%1$s" data-orig="%2$s"%3$s',
                        esc_attr( $f ),
                        esc_attr( $value ),
                        ( $locked ? ' readonly' : '' )
                    );
                    if ( $f === 'prompt' ) {
                        $out .= '<textarea rows="3"' . $attrs . '>' . esc_textarea( $value ) . '</textarea>';
                    } elseif ( $f === 'author' || $f === 'editor' ) {
                        $declared = ( $r ? $this->declared_types( $r, $f ) : '' );
                        $out .= '<div class="ck-who"><input type="text" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $ph ) . '"' . $attrs . '>' . $this->citebox_segmented( $f . '_type', $declared, $locked ) . '</div>';
                        if ( $declared === 'mixed' ) {
                            $out .= '<p class="ck-f-note">' . esc_html__( 'Some are people and some are organizations. Choosing one applies it to all of them.', 'citation-reference-manager' ) . '</p>';
                        }
                    } elseif ( $f === 'id' ) {
                        $out .= '<input type="text" class="ck-f-mono" spellcheck="false" autocomplete="off" value="' . esc_attr( $value ) . '"' . $attrs . '>' . '<p class="ck-f-note ck-id-msg" aria-live="polite" hidden></p>';
                    } else {
                        $out .= '<input type="text" value="' . esc_attr( $value ) . '"' . (( $ph !== '' ? ' placeholder="' . esc_attr( $ph ) . '"' : '' )) . $attrs . '>';
                    }
                    $out .= '</div>';
                }
                $html .= sprintf(
                    '<section class="ck-cb-section"%s><h3>%s%s</h3><div class="ck-cb-grid">%s</div></section>',
                    ( $any_vis ? '' : ' hidden' ),
                    $this->citebox_icon( $section ),
                    esc_html( $sections[$section] ),
                    $out
                );
            }
            return $html;
        }

        /** Person / Organization switch for authors or editors; the value travels in a hidden field. */
        private function citebox_segmented( string $field, string $current, bool $locked ) : string {
            $out = sprintf(
                '<input type="hidden" data-ck-field="%1$s" data-orig="%2$s" value="%2$s"%3$s>',
                esc_attr( $field ),
                esc_attr( $current ),
                ( $locked ? ' disabled' : '' )
            );
            $out .= '<div class="ck-seg" role="group" aria-label="' . esc_attr( ( $field === 'author_type' ? __( 'Author type', 'citation-reference-manager' ) : __( 'Editor type', 'citation-reference-manager' ) ) ) . '">';
            foreach ( [
                'person'       => [__( 'Person', 'citation-reference-manager' ), 'person'],
                'organization' => [__( 'Organization', 'citation-reference-manager' ), 'org'],
            ] as $v => $bits ) {
                $out .= sprintf(
                    '<button type="button" data-value="%1$s" aria-pressed="%2$s"%3$s>%4$s%5$s</button>',
                    esc_attr( $v ),
                    ( $current === $v ? 'true' : 'false' ),
                    ( $locked ? ' disabled' : '' ),
                    $this->citebox_icon( $bits[1] ),
                    esc_html( $bits[0] )
                );
            }
            return $out . '</div>';
        }

        /** Whether a citation ID is free to use (the box asks while you type). */
        public function ajax_check_citation_id() : void {
            check_ajax_referer( 'citekit_box_nonce', 'nonce' );
            if ( !current_user_can( CiteKit_Roles::CITE ) ) {
                wp_send_json_error();
            }
            $new = trim( (string) wp_unslash( $_POST['id'] ?? '' ) );
            $old = trim( (string) wp_unslash( $_POST['current'] ?? '' ) );
            wp_send_json_success( [
                'status' => $this->citation_id_problem( $new, $old ),
            ] );
        }

        /** '' when $new can replace $old as a citation ID, otherwise 'format' or 'taken'. */
        private function citation_id_problem( string $new, string $old ) : string {
            if ( !preg_match( self::CITEBOX_ID_PATTERN, $new ) ) {
                return 'format';
            }
            if ( strtolower( $new ) === strtolower( $old ) ) {
                return '';
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $taken = $wpdb->get_var( $wpdb->prepare( "SELECT uuid FROM `{$t}` WHERE uuid = %s LIMIT 1", $new ) );
            return ( $taken !== null ? 'taken' : '' );
        }

        /**
         * Gives a reference a new citation ID: the library record, every post that cites it
         * (shortcodes, blocks and editor tokens, revisions included), and the import notes kept
         * per post. Returns '' on success, or why it couldn't.
         */
        private function rename_citation_id( string $old, string $new ) : string {
            $problem = $this->citation_id_problem( $new, $old );
            if ( $problem !== '' ) {
                return $problem;
            }
            if ( $new === $old ) {
                return '';
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $q = preg_quote( $old, '/' );
            $attr_q = preg_quote( esc_attr( $old ), '/' );
            $json_qs = array_unique( [preg_quote( (string) wp_json_encode( $old ), '/' ), preg_quote( (string) json_encode( $old ), '/' )] );
            $new_json = (string) wp_json_encode( $new );
            $rewrite = static function ( string $html ) use(
                $old,
                $new,
                $q,
                $attr_q,
                $json_qs,
                $new_json
            ) : string {
                // [cite id="old" …] and [cite id="x" also="a,old"]
                $html = preg_replace_callback( '/\\[cite\\b[^\\]]*\\]/i', static function ( $m ) use($old, $new, $q) {
                    $tag = preg_replace( '/(\\bid\\s*=\\s*)(["\'])' . $q . '\\2/', '${1}${2}' . $new . '${2}', $m[0] );
                    return preg_replace_callback( '/(\\balso\\s*=\\s*)(["\'])([^"\']*)\\2/', static function ( $a ) use($old, $new) {
                        $list = array_map( static fn( $x ) => ( trim( $x ) === $old ? $new : trim( $x ) ), explode( ',', $a[3] ) );
                        return $a[1] . $a[2] . implode( ',', $list ) . $a[2];
                    }, $tag );
                }, $html );
                // <!-- wp:citekit/cite {"citationId":"old"} /-->
                foreach ( $json_qs as $jq ) {
                    $html = preg_replace( '/("citationId"\\s*:\\s*)' . $jq . '/', '${1}' . str_replace( '\\', '\\\\', $new_json ), $html );
                }
                // <span class="ck-cite-token" data-id="old">
                $html = preg_replace_callback( '/<[^>]*\\bck-cite-token\\b[^>]*>/i', static function ( $m ) use($attr_q, $new) {
                    return preg_replace( '/(\\bdata-id\\s*=\\s*)(["\'])' . $attr_q . '\\2/', '${1}${2}' . $new . '${2}', $m[0] );
                }, $html );
                return $html;
            };
            $like = '%' . $wpdb->esc_like( $old ) . '%';
            $posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_content LIKE %s", $like ) );
            $ingest_meta = ( class_exists( 'CiteKit_Cite_Ingest' ) ? CiteKit_Cite_Ingest::FINGERPRINT_META : '' );
            foreach ( (array) $posts as $p ) {
                $content = (string) $p->post_content;
                $updated = $rewrite( $content );
                if ( $updated === $content ) {
                    continue;
                }
                $wpdb->update(
                    $wpdb->posts,
                    [
                        'post_content' => $updated,
                    ],
                    [
                        'ID' => (int) $p->ID,
                    ],
                    ['%s'],
                    ['%d']
                );
                clean_post_cache( (int) $p->ID );
                $this->forget_counts();
                if ( $ingest_meta !== '' ) {
                    $prints = get_post_meta( (int) $p->ID, $ingest_meta, true );
                    if ( is_array( $prints ) && array_key_exists( $old, $prints ) ) {
                        $prints[$new] = $prints[$old];
                        unset($prints[$old]);
                        update_post_meta( (int) $p->ID, $ingest_meta, $prints );
                    }
                }
            }
            $wpdb->update(
                $t,
                [
                    'uuid' => $new,
                ],
                [
                    'uuid' => $old,
                ],
                ['%s'],
                ['%s']
            );
            // Earlier IDs and browser-extension links follow the reference, and the old ID becomes one of
            // its earlier IDs, so a citation still written with it (a restored copy, an open tab) is pointed
            // at the new one when that post is saved.
            $aliases = $wpdb->prefix . 'citekit_ref_aliases';
            $links = $wpdb->prefix . 'citekit_ref_links';
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $aliases ) ) ) {
                $wpdb->delete( $aliases, [
                    'alias' => $new,
                ], ['%s'] );
                $wpdb->update(
                    $aliases,
                    [
                        'uuid' => $new,
                    ],
                    [
                        'uuid' => $old,
                    ],
                    ['%s'],
                    ['%s']
                );
                if ( strtolower( $old ) !== strtolower( $new ) ) {
                    $wpdb->query( $wpdb->prepare(
                        "INSERT INTO `{$aliases}` (alias, uuid, created_at) VALUES (%s, %s, %s) ON DUPLICATE KEY UPDATE uuid = VALUES(uuid)",
                        $old,
                        $new,
                        current_time( 'mysql', true )
                    ) );
                }
            }
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $links ) ) ) {
                $wpdb->update(
                    $links,
                    [
                        'uuid' => $new,
                    ],
                    [
                        'uuid' => $old,
                    ],
                    ['%s'],
                    ['%s']
                );
            }
            do_action( 'citekit_ref_renamed', $old, $new );
            do_action( 'citekit_ref_changed', $new );
            return '';
        }

        /**
         * Saves what was changed in CiteBox, and nothing else. Each reference gets only the
         * fields edited since the page loaded, so details added elsewhere in the meantime
         * (the library, the block editor, another tab) are kept, and fields hidden by a
         * change of source type keep their values.
         */
        public function save_meta_box( int $post_id ) : void {
            if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
                return;
            }
            if ( empty( $_POST['citekit_box_nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['citekit_box_nonce'] ) ), 'citekit_box_nonce' ) || !current_user_can( 'edit_post', $post_id ) ) {
                return;
            }
            $changes = json_decode( (string) wp_unslash( $_POST['citekit_box_changes'] ?? '' ), true );
            if ( !is_array( $changes ) || !$changes ) {
                return;
            }
            $post = get_post( $post_id );
            if ( !$post ) {
                return;
            }
            $cited = $this->extract_ids( (string) $post->post_content );
            foreach ( $changes as $u => $fields ) {
                $u = (string) $u;
                if ( !is_array( $fields ) || !in_array( $u, $cited, true ) ) {
                    continue;
                }
                if ( !$this->user_can_modify_reference( $u ) ) {
                    continue;
                }
                $done = $this->save_reference_fields( $u, $fields );
                if ( $done['notice'] !== '' ) {
                    set_transient( 'citekit_box_notice_' . get_current_user_id(), $done['notice'], 5 * MINUTE_IN_SECONDS );
                }
            }
        }

        /**
         * Saves the given fields of one reference, and only those. An 'id' field renames the
         * citation ID everywhere it is cited. Returns the reference's ID afterwards, why a
         * rename was refused (or ''), and whether the database accepted the write.
         * Callers check permission first.
         */
        public function save_reference_fields( string $u, array $fields ) : array {
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $role_keys = array_keys( $this->role_labels() );
            $columns = array_merge( [
                'author',
                'title',
                'year',
                'url',
                'prompt'
            ], array_keys( self::CITEBOX_LENGTHS ) );
            $may_prompt = $this->can_manage_references();
            $notice = '';
            if ( array_key_exists( 'id', $fields ) ) {
                $new_id = ( is_scalar( $fields['id'] ) ? trim( (string) $fields['id'] ) : '' );
                unset($fields['id']);
                if ( $new_id !== '' && $new_id !== $u ) {
                    $why = $this->rename_citation_id( $u, $new_id );
                    if ( $why === '' ) {
                        $u = $new_id;
                    } else {
                        $notice = ( $why === 'taken' ? sprintf( __( '“%1$s” is already the ID of another source, so “%2$s” kept its ID.', 'citation-reference-manager' ), $new_id, $u ) : sprintf( __( '“%1$s” can’t be used as an ID. Use letters, numbers, dots, dashes, underscores or colons. “%2$s” kept its ID.', 'citation-reference-manager' ), $new_id, $u ) );
                    }
                }
            }
            // Tags are kept on the reference but are not citation details; they change only with Premium.
            if ( array_key_exists( 'tags', $fields ) ) {
                $tags = $fields['tags'];
                unset($fields['tags']);
                if ( class_exists( 'CiteKit_Tags' ) && CiteKit_Tags::editable() && is_scalar( $tags ) ) {
                    CiteKit_Tags::instance()->set( $u, CiteKit_Tags::parse( (string) $tags ) );
                    do_action( 'citekit_ref_changed', $u );
                }
            }
            $data = [];
            $roles = null;
            $atype = '';
            $etype = '';
            foreach ( $fields as $f => $v ) {
                if ( !is_string( $f ) || !is_scalar( $v ) ) {
                    continue;
                }
                $v = str_replace( "\r\n", "\n", (string) $v );
                if ( $f === 'source_type' ) {
                    if ( in_array( $v, self::SOURCE_TYPES, true ) ) {
                        $data['source_type'] = $v;
                    }
                } elseif ( $f === 'author_type' ) {
                    if ( in_array( $v, ['person', 'organization'], true ) ) {
                        $atype = $v;
                    }
                } elseif ( $f === 'editor_type' ) {
                    if ( in_array( $v, ['person', 'organization'], true ) ) {
                        $etype = $v;
                    }
                } elseif ( in_array( $f, $role_keys, true ) ) {
                    $roles = $roles ?? [];
                    $roles[$f] = sanitize_text_field( $v );
                } elseif ( in_array( $f, $columns, true ) ) {
                    if ( $f === 'prompt' && !$may_prompt ) {
                        continue;
                    }
                    if ( $f === 'url' ) {
                        $v = esc_url_raw( trim( $v ) );
                    } elseif ( $f === 'prompt' ) {
                        $v = sanitize_textarea_field( $v );
                    } else {
                        $v = sanitize_text_field( $v );
                    }
                    if ( isset( self::CITEBOX_LENGTHS[$f] ) ) {
                        $v = mb_substr( $v, 0, self::CITEBOX_LENGTHS[$f] );
                    }
                    $data[$f] = $v;
                }
            }
            $result = [
                'uuid'   => $u,
                'notice' => $notice,
                'ok'     => true,
            ];
            if ( !$data && $roles === null && $atype === '' && $etype === '' ) {
                return $result;
            }
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT author, editor, url FROM `{$t}` WHERE uuid=%s LIMIT 1", $u ), ARRAY_A );
            if ( !$row && $this->free_cap_reached() ) {
                $result['ok'] = false;
                return $result;
            }
            $author = ( array_key_exists( 'author', $data ) ? (string) $data['author'] : (string) ($row['author'] ?? '') );
            $editor = ( array_key_exists( 'editor', $data ) ? (string) $data['editor'] : (string) ($row['editor'] ?? '') );
            $this->clear_creator_rows();
            $this->sync_creators(
                $u,
                $data,
                $this->broadcast_type( $atype, $author ),
                $this->broadcast_type( $etype, $editor ),
                $roles
            );
            // A new link hasn't been checked yet.
            if ( $row && array_key_exists( 'url', $data ) && $data['url'] !== (string) ($row['url'] ?? '') ) {
                $data['link_status'] = '';
                $data['link_checked_at'] = null;
            }
            if ( $row ) {
                $written = ( $data ? $wpdb->update(
                    $t,
                    $data,
                    [
                        'uuid' => $u,
                    ],
                    array_fill( 0, count( $data ), '%s' ),
                    ['%s']
                ) : 0 );
            } else {
                $insert = [
                    'uuid' => $u,
                ] + $data;
                $format = array_fill( 0, count( $insert ), '%s' );
                if ( $this->owner_column() ) {
                    $insert['created_by'] = get_current_user_id();
                    $format[] = '%d';
                }
                $written = $wpdb->insert( $t, $insert, $format );
            }
            if ( false === $written ) {
                self::log_db_failure( 'save reference ' . $u );
                $result['ok'] = false;
                return $result;
            }
            do_action( 'citekit_ref_changed', $u );
            return $result;
        }

        private function author_type_options( string $current ) : string {
            $choices = [
                ''             => __( 'Not specified', 'citation-reference-manager' ),
                'person'       => __( 'Person', 'citation-reference-manager' ),
                'organization' => __( 'Organization', 'citation-reference-manager' ),
            ];
            if ( $current === 'mixed' ) {
                $choices['mixed'] = __( 'Mixed — edit in the Library', 'citation-reference-manager' );
            }
            $out = '';
            foreach ( $choices as $val => $label ) {
                $out .= sprintf(
                    '<option value="%s"%s>%s</option>',
                    esc_attr( $val ),
                    selected( $current, $val, false ),
                    esc_html( $label )
                );
            }
            return $out;
        }

        private function broadcast_type( string $type, string $names ) : string {
            if ( $type === '' ) {
                return '';
            }
            $count = count( array_filter( array_map( 'trim', preg_split( '/\\s*;\\s*/', $names ) ) ) );
            return implode( ';', array_fill( 0, max( 1, $count ), $type ) );
        }

        private function declared_types( $row, string $role = 'author' ) : string {
            $raw = json_decode( (string) ($row->creators ?? ''), true );
            if ( !is_array( $raw ) ) {
                return '';
            }
            $out = [];
            foreach ( $raw as $c ) {
                if ( !is_array( $c ) ) {
                    continue;
                }
                if ( ($c['role'] ?? 'author') !== $role ) {
                    continue;
                }
                $out[] = ( !empty( $c['type'] ) ? (string) $c['type'] : '' );
            }
            $set = array_unique( $out );
            if ( count( $set ) === 1 && $out ) {
                return (string) reset( $set );
            }
            return ( $out ? 'mixed' : '' );
        }

        private $creator_row_cache = null;

        private function preload_creator_rows( array $uuids ) : void {
            $uuids = array_values( array_unique( array_filter( $uuids ) ) );
            if ( !$uuids ) {
                $this->creator_row_cache = [];
                return;
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $placeholders = implode( ', ', array_fill( 0, count( $uuids ), '%s' ) );
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT uuid, author, editor, creators FROM `{$t}` WHERE uuid IN ({$placeholders})", $uuids ), ARRAY_A );
            $this->creator_row_cache = [];
            foreach ( (array) $rows as $row ) {
                $this->creator_row_cache[$row['uuid']] = $row;
            }
        }

        private function clear_creator_rows() : void {
            $this->creator_row_cache = null;
        }

        private function sync_creators(
            string $uuid,
            array &$data,
            string $author_type = '',
            string $editor_type = '',
            ?array $roles = null
        ) : void {
            if ( !class_exists( 'CiteKit_Reference_Schema' ) ) {
                return;
            }
            $declared = $author_type !== '' || $editor_type !== '';
            if ( !$declared && $roles === null && !array_key_exists( 'author', $data ) && !array_key_exists( 'editor', $data ) ) {
                return;
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            if ( is_array( $this->creator_row_cache ) ) {
                $row = $this->creator_row_cache[$uuid] ?? [];
            } else {
                $row = $wpdb->get_row( $wpdb->prepare( "SELECT author, editor, creators FROM `{$t}` WHERE uuid=%s LIMIT 1", $uuid ), ARRAY_A );
            }
            $author = ( array_key_exists( 'author', $data ) ? (string) $data['author'] : (string) ($row['author'] ?? '') );
            $editor = ( array_key_exists( 'editor', $data ) ? (string) $data['editor'] : (string) ($row['editor'] ?? '') );
            if ( $declared ) {
                $res = CiteKit_Reference_Schema::normalize( [
                    'id'          => $uuid,
                    'title'       => 'x',
                    'url'         => 'https://example.invalid',
                    'author'      => $author,
                    'editor'      => $editor,
                    'author_type' => $author_type,
                    'editor_type' => $editor_type,
                ], 'form' );
                $list = json_decode( CiteKit_Reference_Schema::creators_to_json( $res['reference'] ), true );
                $list = array_merge( ( is_array( $list ) ? $list : [] ), CiteKit_Reference_Schema::other_role_entries( (string) ($row['creators'] ?? ''), $roles ) );
                $data['creators'] = ( $list ? (string) wp_json_encode( $list ) : '' );
                return;
            }
            $data['creators'] = CiteKit_Reference_Schema::rebuild_creators(
                $author,
                $editor,
                (string) ($row['creators'] ?? ''),
                $roles
            );
        }

    }

    CiteKit_Roles::instance();
    CiteKit_Manager::instance();
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-blocks.php';
    new CiteKit_Blocks(CiteKit_Manager::instance(), plugin_dir_url( __FILE__ ), plugin_dir_path( __FILE__ ));
    // Each module loads only while it is switched on. Shortcodes and blocks already in posts keep
    // rendering either way; see CiteKit_Modules.
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-reference-schema.php';
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-csl.php';
    if ( CiteKit_Modules::on( 'references' ) ) {
        // More styles: any CSL repository style, rendered by the CiteKit Citator once connected.
        require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-citator.php';
        CiteKit_Citator::instance();
        require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-lookup.php';
        new CiteKit_Lookup();
        require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-interop.php';
        new CiteKit_Interop(CiteKit_Manager::instance());
        require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-cite-ingest.php';
        new CiteKit_Cite_Ingest(CiteKit_Manager::instance());
    }
    if ( CiteKit_Modules::on( 'extension' ) ) {
        require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-extension.php';
        new CiteKit_Extension(CiteKit_Manager::instance());
    }
    // Footnotes written for other footnote plugins (off until switched on in Settings).
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-footnote-compat.php';
    CiteKit_Footnote_Compat::instance();
    // $ commands: an authoring shortcut converted in the editor, or on save outside it.
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-syntax-parser.php';
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-syntax.php';
    CiteKit_Syntax::instance( CiteKit_Manager::instance() );
    // Reference Sets render wherever they are placed; their screen follows the References module.
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-reference-sets.php';
    CiteKit_Reference_Sets::instance();
    // Reference Tags are Premium; the free edition doesn't include them.
    if ( file_exists( plugin_dir_path( __FILE__ ) . 'includes/class-citekit-tags.php' ) ) {
        require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-tags.php';
        CiteKit_Tags::instance();
    }
    // Glossary output (glossaries, term links and term pages) renders whether or not the module is on.
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-glossary-schema.php';
    CiteKit_Glossary_Schema::instance();
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-glossary.php';
    CiteKit_Glossary::instance();
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-glossary-pages.php';
    CiteKit_Glossary_Pages::instance();
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-glossary-seo.php';
    CiteKit_Glossary_SEO::instance();
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-glossary-links.php';
    CiteKit_Glossary_Links::instance();
    if ( is_admin() && CiteKit_Modules::on( 'glossary' ) ) {
        // Checked first: older builds left this file out of the free edition.
        $ck_glossary_admin = plugin_dir_path( __FILE__ ) . 'includes/class-citekit-glossary-admin.php';
        if ( file_exists( $ck_glossary_admin ) ) {
            require_once $ck_glossary_admin;
            CiteKit_Glossary_Admin::instance();
        }
    }
    if ( is_admin() ) {
        require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-news.php';
        CiteKit_News::instance();
        require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-modules-admin.php';
        CiteKit_Modules_Admin::instance();
        require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-companion.php';
        CiteKit_Companion::instance();
    }
    // Scheduled glossary jobs stop when the Glossary module is switched off, and start again when it comes back.
    add_action( 'citekit_module_disabled', static function ( $id ) {
        if ( 'glossary' === $id && function_exists( 'wp_unschedule_hook' ) ) {
            wp_unschedule_hook( 'citekit_glossary_sync' );
            wp_unschedule_hook( 'citekit_glossary_usage_rebuild' );
        }
    } );
}