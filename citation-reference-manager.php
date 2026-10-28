<?php

/**
 * Plugin Name:       CiteKit Reference Manager with Footnotes, Citations, Bibliographies, Tooltips and Glossary
 * Plugin URI:        https://citekit.com
 * Description:       Manage references, sources, and glossary terms in one place, with inline citations, footnotes, tooltip notes, and auto-generated bibliographies (APA, MLA, Chicago, Harvard, IEEE, Vancouver, AMA).
 * Version:           4.4.2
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
                    'has_affiliation'  => 'selected',
                    'menu'             => array(
                        'slug'        => 'citekit-library',
                        'first-path'  => 'admin.php?page=citekit-getting-started',
                        'contact'     => false,
                        'support'     => false,
                        'pricing'     => false,
                        'affiliation' => false,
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
            unset($table);
        }
        delete_option( 'citekit_ext_connections' );
        delete_option( 'citekit_ext_db_version' );
        delete_metadata(
            'user',
            0,
            '_citekit_ext_new_code',
            '',
            true
        );
        delete_option( 'citekit_glossary_db_version' );
        delete_option( 'citekit_glossary_schema' );
        delete_option( 'citekit_glossary_page' );
        delete_option( 'citekit_db_version' );
        delete_option( 'citekit_bib_style' );
        delete_option( 'citekit_bib_title' );
        delete_option( 'citekit_delete_on_uninstall' );
        delete_option( 'citekit_default_open' );
        delete_option( 'citekit_show_badge' );
        delete_option( 'citekit_cite_tag_repair' );
        delete_option( 'citekit_cap_grandfathered' );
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
            return ( function_exists( 'crm_fs' ) ? (bool) crm_fs()->can_use_premium_code() : false );
        }

    }
    add_filter( 'citekit_is_premium', 'citekit_license_active' );
    add_filter( 'citekit_sync_enabled', 'citekit_license_active' );
    final class CiteKit_Manager {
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
            'ama'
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
            'standard'
        ];

        private string $url;

        private string $dir;

        private static ?self $instance = null;

        private array $footnotes = [];

        public static function instance() : self {
            if ( self::$instance === null ) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct() {
            $this->url = plugin_dir_url( __FILE__ );
            $this->dir = plugin_dir_path( __FILE__ );
            add_action( 'wp_enqueue_scripts', [$this, 'enqueue_front'] );
            add_action( 'init', [$this, 'register_style_meta'] );
            add_action( 'init', [$this, 'maybe_add_owner_column'], 5 );
            add_action(
                'deleted_user',
                [$this, 'reassign_reference_owner'],
                10,
                2
            );
            add_action( 'admin_init', [$this, 'redirect_disabled_pricing'] );
            add_action( 'admin_enqueue_scripts', [$this, 'enqueue_admin'] );
            add_filter( 'admin_body_class', [$this, 'admin_body_class'] );
            register_activation_hook( __FILE__, [$this, 'activate'] );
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
            add_action( 'delete_post', [$this, 'on_post_deleted'] );
            add_action( 'trash_post', [$this, 'on_post_deleted'] );
            add_action( 'untrash_post', [$this, 'on_post_untrashed'] );
            add_action( 'wp_ajax_citekit_used_in', [$this, 'ajax_used_in'] );
            add_action( 'wp_ajax_citekit_check_links', [$this, 'ajax_check_links'] );
            add_action( 'wp_ajax_citekit_add_reference', [$this, 'ajax_add_reference'] );
            add_action( 'wp_ajax_citekit_delete_reference', [$this, 'ajax_delete_reference'] );
            add_action( 'wp_ajax_citekit_remove_from_post', [$this, 'ajax_remove_from_post'] );
            add_action( 'wp_ajax_citekit_check_links_batch', [$this, 'ajax_check_links_batch'] );
            add_action( 'wp_ajax_citekit_recalculate_counts', [$this, 'ajax_recalculate_counts'] );
            add_action( 'admin_post_citekit_create_example_post', [$this, 'create_example_post'] );
            add_action( 'wp_ajax_citekit_remove_cite', [$this, 'ajax_remove_cite'] );
            add_action( 'wp_ajax_citekit_save_row', [$this, 'ajax_save_row'] );
            add_action( 'wp_ajax_citekit_save_citation', [$this, 'ajax_save_citation'] );
            add_action( 'wp_ajax_citekit_get_citation', [$this, 'ajax_get_citation'] );
            add_action( 'admin_menu', [$this, 'add_library_menu'] );
            add_action( 'admin_menu', [$this, 'order_library_menu'], 999 );
            add_action( 'admin_init', [$this, 'register_settings'] );
            add_action( 'admin_init', [$this, 'maybe_upgrade_db'] );
            add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [$this, 'plugin_action_links'] );
            add_shortcode( 'cite', [$this, 'sc_cite'] );
            add_shortcode( 'tooltip', [$this, 'sc_tooltip'] );
            add_shortcode( 'footnote', [$this, 'sc_footnote'] );
            add_filter( 'the_content', [$this, 'reset_notes_for_render'], 9 );
            add_shortcode( 'footnotes', [$this, 'sc_footnotes'] );
            add_shortcode( 'bibliography', [$this, 'sc_bibliography'] );
        }

        private function source_type_labels() : array {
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
            ];
        }

        private function source_type_fields() : array {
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
            ];
        }

        public function add_source_config() : array {
            return [
                'ajax_url'         => admin_url( 'admin-ajax.php' ),
                'lookup_nonce'     => wp_create_nonce( CiteKit_Lookup::NONCE ),
                'box_nonce'        => wp_create_nonce( 'citekit_box_nonce' ),
                'premium'          => (bool) apply_filters( 'citekit_is_premium', false ),
                'sourceTypeLabels' => $this->source_type_labels(),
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
            $custom = ['<a href="' . admin_url( 'admin.php?page=citekit-getting-started' ) . '">Getting Started</a>', '<a href="' . admin_url( 'admin.php?page=citekit-settings' ) . '">Settings</a>'];
            return array_merge( $custom, $links );
        }

        private const DB_VERSION = '4.4.2';

        public const VERSION = '4.4.2';

        public function activate() : void {
            $this->maybe_upgrade_db();
        }

        public function maybe_upgrade_db() : void {
            $this->maybe_grandfather_cap();
            if ( get_option( 'citekit_db_version' ) === self::DB_VERSION ) {
                return;
            }
            $this->create_table();
            update_option( 'citekit_db_version', self::DB_VERSION );
            $this->recalculate_all_post_counts();
            $this->backfill_creators();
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
            $sql = "CREATE TABLE `{$t}` (\n\t\t\tuuid            VARCHAR(150)  NOT NULL,\n\t\t\tsource_type     VARCHAR(32)   NOT NULL DEFAULT 'webpage',\n\t\t\tauthor          VARCHAR(255)  DEFAULT '',\n\t\t\ttitle           TEXT,\n\t\t\tyear            VARCHAR(10)   DEFAULT '',\n\t\t\turl             TEXT,\n\t\t\tlink_status     VARCHAR(10)   DEFAULT '',\n\t\t\tlink_checked_at DATETIME      DEFAULT NULL,\n\t\t\tpost_count      SMALLINT      NOT NULL DEFAULT 0,\n\t\t\tjournal         VARCHAR(500)  DEFAULT NULL,\n\t\t\tjournal_abbrev  VARCHAR(500)  DEFAULT NULL,\n\t\t\tvolume          VARCHAR(50)   DEFAULT NULL,\n\t\t\tissue           VARCHAR(50)   DEFAULT NULL,\n\t\t\tpages           VARCHAR(50)   DEFAULT NULL,\n\t\t\tpublisher       VARCHAR(500)  DEFAULT NULL,\n\t\t\tplace           VARCHAR(255)  DEFAULT NULL,\n\t\t\teditor          VARCHAR(500)  DEFAULT NULL,\n\t\t\tcreators        LONGTEXT      DEFAULT NULL,\n\t\t\tedition         VARCHAR(50)   DEFAULT NULL,\n\t\t\tdoi             VARCHAR(255)  DEFAULT NULL,\n\t\t\tmodel           VARCHAR(255)  DEFAULT NULL,\n\t\t\tprompt          TEXT,\n\t\t\taccessed        VARCHAR(32)   DEFAULT NULL,\n\t\t\tissued          VARCHAR(32)   DEFAULT NULL,\n\t\t\tnumber          VARCHAR(100)  DEFAULT NULL,\n\t\t\tgenre           VARCHAR(160)  DEFAULT NULL,\n\t\t\tversion         VARCHAR(100)  DEFAULT NULL,\n\t\t\tisbn            VARCHAR(20)   DEFAULT NULL,\n\t\t\tissn            VARCHAR(20)   DEFAULT NULL,\n\t\t\tpmid            VARCHAR(20)   DEFAULT NULL,\n\t\t\tlanguage        VARCHAR(20)   DEFAULT NULL,\n\t\t\tnote            TEXT,\n\t\t\tcreated_by      BIGINT UNSIGNED NOT NULL DEFAULT 0,\n\t\t\tPRIMARY KEY  (uuid)\n\t\t) {$wpdb->get_charset_collate()};";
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

        private function recalculate_all_post_counts() : void {
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $posts = $wpdb->get_results( "SELECT ID, post_author, post_content FROM {$wpdb->posts}\n\t\t\t  WHERE post_status NOT IN('trash','auto-draft','inherit')\n\t\t\t    AND post_type IN({$this->post_types_in_sql()})\n\t\t\t    AND ( post_content LIKE '%[cite %'\n\t\t\t       OR post_content LIKE '%ck-cite-token%'\n\t\t\t       OR post_content LIKE '%\"citationId\":%' )", ARRAY_A );
            foreach ( $posts as $p ) {
                $ids = $this->extract_ids( $p['post_content'] );
                foreach ( $ids as $uuid ) {
                    $this->insert_placeholder( (string) $uuid, (int) $p['post_author'] );
                }
            }
            $uuids = $wpdb->get_col( "SELECT uuid FROM `{$t}`" );
            foreach ( $uuids as $uuid ) {
                $sc_like = '%[cite id="' . $wpdb->esc_like( $uuid ) . '"%';
                $block_like = '%"citationId":"' . $wpdb->esc_like( $uuid ) . '"%';
                $token_like = '%data-id="' . $wpdb->esc_like( $uuid ) . '"%';
                $count = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(DISTINCT ID) FROM {$wpdb->posts}\n\t\t\t\t  WHERE post_status NOT IN('trash','auto-draft','inherit')\n\t\t\t\t    AND post_type IN({$this->post_types_in_sql()})\n\t\t\t\t    AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s )",
                    $sc_like,
                    $block_like,
                    $token_like
                ) );
                $wpdb->update(
                    $t,
                    [
                        'post_count' => $count,
                    ],
                    [
                        'uuid' => $uuid,
                    ],
                    ['%d'],
                    ['%s']
                );
            }
        }

        public function on_post_deleted( int $post_id ) : void {
            $post = get_post( $post_id );
            if ( !$post ) {
                return;
            }
            $ids = $this->extract_ids( $post->post_content );
            if ( !$ids ) {
                return;
            }
            foreach ( $ids as $uuid ) {
                $this->update_post_count( $uuid );
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            foreach ( $ids as $uuid ) {
                $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_count FROM `{$t}` WHERE uuid=%s", $uuid ) );
                if ( $count === 0 ) {
                    $wpdb->delete( $t, [
                        'uuid' => $uuid,
                    ], ['%s'] );
                }
            }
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
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            foreach ( $ids as $uuid ) {
                $this->insert_placeholder( (string) $uuid, (int) $post->post_author );
                $this->update_post_count( $uuid );
            }
        }

        public function ajax_recalculate_counts() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( 'manage_options' ) ) {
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
            $posts_with_cites = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT ID) FROM {$wpdb->posts}\n\t\t\t  WHERE post_status='publish'\n\t\t\t    AND ( post_content LIKE '%[cite %'\n\t\t\t       OR post_content LIKE '%wp:citekit/cite%'\n\t\t\t       OR post_content LIKE '%ck-cite-token%' )" );
            wp_send_json_success( [
                'counts'           => $map,
                'total'            => $total,
                'posts_with_cites' => $posts_with_cites,
                'unused'           => $unused_count,
            ] );
        }

        public function enqueue_front() : void {
            wp_enqueue_style(
                'citekit-tooltip',
                $this->url . 'assets/css/tooltip.css',
                [],
                filemtime( $this->dir . 'assets/css/tooltip.css' )
            );
            wp_enqueue_script(
                'citekit-tooltip',
                $this->url . 'assets/js/tooltip.js',
                ['jquery'],
                filemtime( $this->dir . 'assets/js/tooltip.js' ),
                true
            );
        }

        public static function is_citekit_screen( string $hook ) : bool {
            if ( str_contains( $hook, 'citekit-getting-started' ) ) {
                return false;
            }
            foreach ( [
                'citekit-library',
                'citekit-settings',
                'citekit-glossary',
                'citekit-schema',
                'citekit-browser-extension',
                'citekit-web-sync'
            ] as $slug ) {
                if ( str_contains( $hook, $slug ) ) {
                    return true;
                }
            }
            return false;
        }

        public function admin_body_class( $classes ) {
            $screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
            if ( !$screen ) {
                return $classes;
            }
            $id = (string) $screen->id;
            if ( self::is_citekit_screen( $id ) ) {
                $classes .= ' citekit-admin';
            } elseif ( str_contains( $id, 'citekit-getting-started' ) ) {
                $classes .= ' citekit-gs';
            }
            return $classes;
        }

        public function enqueue_admin( string $hook ) : void {
            $is_library = str_contains( $hook, 'citekit-library' );
            $is_getting_started = str_contains( $hook, 'citekit-getting-started' );
            $is_settings = str_contains( $hook, 'citekit-settings' );
            $is_editor = in_array( $hook, ['post.php', 'post-new.php'], true );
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
                wp_add_inline_script( 'citekit-add-source', '( function () {' . '  document.addEventListener( "click", function ( e ) {' . '    var b = e.target.closest( "#ck-lib-add-source" ); if ( ! b ) return;' . '    e.preventDefault();' . '    if ( ! window.CiteKitAddSource ) return;' . '    window.CiteKitAddSource.open( {' . '      context: "library", title: "Add source to library",' . '      onSave: function ( f ) {' . '        window.CiteKitAddSource.saveToLibrary( f, function ( uuid ) { if ( uuid ) location.reload(); } );' . '      }' . '    } );' . '  } );' . '} )();', 'after' );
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
            ] );
            if ( $is_editor ) {
                wp_add_inline_script( 'citekit-admin', 'window.citekitSourceTypeFields = ' . wp_json_encode( $this->source_type_fields() ) . ';', 'before' );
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
            foreach ( $this->extract_ids( $new_html ) as $u ) {
                $this->insert_placeholder( (string) $u, get_current_user_id() );
                $this->update_post_count( (string) $u );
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
                $row = $wpdb->get_row( $wpdb->prepare( "SELECT title, author, post_count FROM `{$t}` WHERE uuid = %s", $u ) );
                if ( $row && (int) $row->post_count === 0 && trim( (string) $row->title ) === '' && trim( (string) $row->author ) === '' ) {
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
                        return current_user_can( 'edit_posts' );
                    },
                ] );
            }
        }

        private function resolve_post_style( string $block_override = '' ) : string {
            if ( !$this->is_premium_active() ) {
                return get_option( 'citekit_bib_style', 'apa' );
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
            if ( $block_override !== '' && in_array( $block_override, $allowed, true ) ) {
                return $block_override;
            }
            return get_option( 'citekit_bib_style', 'apa' );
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
            ];
            $allowed = apply_filters( 'citekit_allowed_styles', self::STYLES );
            $default = get_option( 'citekit_bib_style', 'apa' );
            $opts = [[
                'value' => '',
                'label' => 'Site default (' . ($labels[$default] ?? strtoupper( $default )) . ')',
            ]];
            foreach ( $allowed as $key ) {
                $opts[] = [
                    'value' => $key,
                    'label' => $labels[$key] ?? $key,
                ];
            }
            return $opts;
        }

        public function supported_post_types() : array {
            return $this->post_types();
        }

        private function post_types() : array {
            $types = apply_filters( 'citekit_post_types', ['post', 'page'] );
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

        public function add_meta_box() : void {
            add_meta_box(
                'citekit_citations',
                'CiteBox',
                [$this, 'render_meta_box'],
                $this->post_types()
            );
        }

        public function render_meta_box( WP_Post $post ) : void {
            $ids = $this->extract_ids( $post->post_content );
            if ( !$ids ) {
                echo '<p>' . esc_html__( 'No [cite] shortcodes found in this post.', 'citation-reference-manager' ) . '</p>';
                return;
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            wp_nonce_field( 'citekit_box_nonce', 'citekit_box_nonce' );
            $type_labels = $this->source_type_labels();
            $type_fields = $this->source_type_fields();
            $extra_labels = [
                'journal'        => __( 'Journal / Container', 'citation-reference-manager' ),
                'journal_abbrev' => __( 'Journal abbreviation', 'citation-reference-manager' ),
                'volume'         => __( 'Volume', 'citation-reference-manager' ),
                'issue'          => __( 'Issue', 'citation-reference-manager' ),
                'pages'          => __( 'Pages', 'citation-reference-manager' ),
                'editor'         => __( 'Editor(s)', 'citation-reference-manager' ),
                'publisher'      => __( 'Publisher', 'citation-reference-manager' ),
                'place'          => __( 'Place', 'citation-reference-manager' ),
                'edition'        => __( 'Edition', 'citation-reference-manager' ),
                'doi'            => __( 'DOI', 'citation-reference-manager' ),
                'model'          => __( 'Model', 'citation-reference-manager' ),
                'prompt'         => __( 'Prompt', 'citation-reference-manager' ),
                'accessed'       => __( 'Date accessed', 'citation-reference-manager' ),
                'number'         => __( 'Number', 'citation-reference-manager' ),
                'genre'          => __( 'Genre', 'citation-reference-manager' ),
                'version'        => __( 'Version', 'citation-reference-manager' ),
                'isbn'           => __( 'ISBN', 'citation-reference-manager' ),
                'issn'           => __( 'ISSN', 'citation-reference-manager' ),
                'pmid'           => __( 'PubMed ID', 'citation-reference-manager' ),
                'language'       => __( 'Language', 'citation-reference-manager' ),
            ];
            echo '<table class="widefat striped citebox"><thead><tr>' . '<th style="width:100px">' . esc_html__( 'ID', 'citation-reference-manager' ) . '</th>' . '<th>' . esc_html__( 'Author(s)', 'citation-reference-manager' ) . '</th>' . '<th>' . esc_html__( 'Title', 'citation-reference-manager' ) . '</th>' . '<th style="width:80px">' . esc_html__( 'Year', 'citation-reference-manager' ) . '</th>' . '<th>' . esc_html__( 'URL', 'citation-reference-manager' ) . '</th>' . '<th style="width:160px">' . esc_html__( 'Actions', 'citation-reference-manager' ) . '</th>' . '</tr></thead><tbody>';
            foreach ( $ids as $u ) {
                $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE uuid=%s", $u ) );
                if ( !$r ) {
                    $r = (object) [
                        'author'         => '',
                        'title'          => '',
                        'year'           => '',
                        'url'            => '',
                        'source_type'    => 'webpage',
                        'journal'        => '',
                        'journal_abbrev' => '',
                        'volume'         => '',
                        'issue'          => '',
                        'pages'          => '',
                        'publisher'      => '',
                        'place'          => '',
                        'editor'         => '',
                        'edition'        => '',
                        'doi'            => '',
                    ];
                }
                $short = ( strlen( $u ) > 13 ? substr( $u, 0, 8 ) . '…' : $u );
                $current_type = ( $r->source_type ?: 'webpage' );
                $declared_author_type = $this->declared_types( $r, 'author' );
                printf(
                    '<tr class="citebox" data-uuid="%1$s">
				   <td><span class="ck-ref-id" title="%1$s">%6$s</span></td>
				   <td><input name="ck_author[%1$s]" value="%2$s" class="regular-text" placeholder="%7$s">
				       <input type="hidden" name="ck_orig_author[%1$s]" value="%2$s">
				       <select name="ck_author_type[%1$s]" class="ck-author-type">%10$s</select>
				       <input type="hidden" name="ck_orig_author_type[%1$s]" value="%11$s"></td>
				   <td><input name="ck_title[%1$s]"  value="%3$s" class="regular-text">
				       <input type="hidden" name="ck_orig_title[%1$s]" value="%3$s"></td>
				   <td><input name="ck_year[%1$s]"   value="%4$s" style="width:70px">
				       <input type="hidden" name="ck_orig_year[%1$s]" value="%4$s"></td>
				   <td><input name="ck_url[%1$s]"    value="%5$s" class="regular-text">
				       <input type="hidden" name="ck_orig_url[%1$s]" value="%5$s"></td>
				   <td>
				     <button type="button" class="button ck-toggle-more" data-uuid="%1$s" aria-expanded="false">%8$s</button>
				     <button type="button" class="button ck-remove" data-uuid="%1$s">%9$s</button>
				     <input type="hidden" name="ck_more_touched[%1$s]" value="0" class="ck-more-touched">
				   </td>
				 </tr>',
                    esc_attr( $u ),
                    esc_attr( $r->author ),
                    esc_attr( $r->title ),
                    esc_attr( $r->year ),
                    esc_attr( $r->url ),
                    esc_html( $short ),
                    esc_attr__( 'Smith, J.; Doe, A.', 'citation-reference-manager' ),
                    esc_html__( 'More fields', 'citation-reference-manager' ),
                    esc_html__( 'Remove', 'citation-reference-manager' ),
                    $this->author_type_options( $declared_author_type ),
                    esc_attr( $declared_author_type )
                );
                if ( !$this->user_can_modify_reference( (string) $u ) ) {
                    echo '<tr class="citebox-locked" data-uuid="' . esc_attr( $u ) . '"><td colspan="6">' . '<div class="notice notice-warning inline"><p>' . esc_html__( 'This reference was added by someone else or appears in posts you can\'t edit, so changes to it here won\'t be saved. Ask an editor or administrator to update it.', 'citation-reference-manager' ) . '</p></div></td></tr>';
                }
                echo '<tr class="citebox-more" data-uuid="' . esc_attr( $u ) . '" hidden>';
                echo '<td colspan="6"><div class="ck-more-fields">';
                echo '<div class="ck-field-group ck-field-group--full">';
                echo '<label>' . esc_html__( 'Source type', 'citation-reference-manager' ) . '</label>';
                echo '<select name="ck_source_type[' . esc_attr( $u ) . ']" class="ck-source-type" data-uuid="' . esc_attr( $u ) . '">';
                foreach ( $type_labels as $val => $label ) {
                    printf(
                        '<option value="%s"%s>%s</option>',
                        esc_attr( $val ),
                        selected( $current_type, $val, false ),
                        esc_html( $label )
                    );
                }
                echo '</select>';
                echo '</div>';
                foreach ( $extra_labels as $field => $label ) {
                    $used_in = [];
                    foreach ( $type_fields as $type => $fields ) {
                        if ( in_array( $field, $fields, true ) ) {
                            $used_in[] = $type;
                        }
                    }
                    $visible = in_array( $current_type, $used_in, true );
                    printf(
                        '<div class="ck-field-group ck-field-%s" data-used-in="%s" %s>' . '<label>%s</label>' . '<input name="ck_%s[%s]" value="%s" class="regular-text">' . '</div>',
                        esc_attr( $field ),
                        esc_attr( implode( ',', $used_in ) ),
                        ( $visible ? '' : 'hidden' ),
                        esc_html( $label ),
                        esc_attr( $field ),
                        esc_attr( $u ),
                        esc_attr( $r->{$field} ?? '' )
                    );
                    if ( $field === 'editor' ) {
                        $declared_editor_type = $this->declared_types( $r, 'editor' );
                        printf(
                            '<div class="ck-field-group ck-field-editor_type" data-used-in="%s" %s>' . '<label>%s</label>' . '<select name="ck_editor_type[%s]" class="ck-author-type">%s</select>' . '<input type="hidden" name="ck_orig_editor_type[%s]" value="%s">' . '</div>',
                            esc_attr( implode( ',', $used_in ) ),
                            ( $visible ? '' : 'hidden' ),
                            esc_html__( 'Editor type', 'citation-reference-manager' ),
                            esc_attr( $u ),
                            $this->author_type_options( $declared_editor_type ),
                            esc_attr( $u ),
                            esc_attr( $declared_editor_type )
                        );
                    }
                }
                echo '</div></td></tr>';
            }
            echo '</tbody></table>';
        }

        public function save_meta_box( int $post_id ) : void {
            if ( empty( $_POST['citekit_box_nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['citekit_box_nonce'] ) ), 'citekit_box_nonce' ) || !current_user_can( 'edit_post', $post_id ) ) {
                return;
            }
            $authors = ( isset( $_POST['ck_author'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_author'] ) ) : [] );
            $titles = ( isset( $_POST['ck_title'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_title'] ) ) : [] );
            $years = ( isset( $_POST['ck_year'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_year'] ) ) : [] );
            $urls = ( isset( $_POST['ck_url'] ) ? array_map( 'esc_url_raw', wp_unslash( $_POST['ck_url'] ) ) : [] );
            $author_types = ( isset( $_POST['ck_author_type'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_author_type'] ) ) : [] );
            $orig_author_types = ( isset( $_POST['ck_orig_author_type'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_orig_author_type'] ) ) : [] );
            $editor_types = ( isset( $_POST['ck_editor_type'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_editor_type'] ) ) : [] );
            $orig_editor_types = ( isset( $_POST['ck_orig_editor_type'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_orig_editor_type'] ) ) : [] );
            $originals = [
                'author' => ( isset( $_POST['ck_orig_author'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_orig_author'] ) ) : [] ),
                'title'  => ( isset( $_POST['ck_orig_title'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_orig_title'] ) ) : [] ),
                'year'   => ( isset( $_POST['ck_orig_year'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_orig_year'] ) ) : [] ),
                'url'    => ( isset( $_POST['ck_orig_url'] ) ? array_map( 'esc_url_raw', wp_unslash( $_POST['ck_orig_url'] ) ) : [] ),
            ];
            $types = ( isset( $_POST['ck_source_type'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_source_type'] ) ) : [] );
            $journals = ( isset( $_POST['ck_journal'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_journal'] ) ) : [] );
            $journal_abbrevs = ( isset( $_POST['ck_journal_abbrev'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_journal_abbrev'] ) ) : [] );
            $volumes = ( isset( $_POST['ck_volume'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_volume'] ) ) : [] );
            $issues = ( isset( $_POST['ck_issue'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_issue'] ) ) : [] );
            $pages_in = ( isset( $_POST['ck_pages'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_pages'] ) ) : [] );
            $publishers = ( isset( $_POST['ck_publisher'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_publisher'] ) ) : [] );
            $places = ( isset( $_POST['ck_place'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_place'] ) ) : [] );
            $editions = ( isset( $_POST['ck_edition'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_edition'] ) ) : [] );
            $editors = ( isset( $_POST['ck_editor'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_editor'] ) ) : [] );
            $dois = ( isset( $_POST['ck_doi'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_doi'] ) ) : [] );
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $post = get_post( $post_id );
            $ids = $this->extract_ids( $post->post_content );
            $touched = ( isset( $_POST['ck_more_touched'] ) && is_array( $_POST['ck_more_touched'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ck_more_touched'] ) ) : [] );
            $this->preload_creator_rows( $ids );
            foreach ( $ids as $u ) {
                if ( !$this->user_can_modify_reference( (string) $u ) ) {
                    continue;
                }
                $row_touched = isset( $touched[$u] ) && $touched[$u] === '1';
                $submitted = [
                    'author' => sanitize_text_field( $authors[$u] ?? '' ),
                    'title'  => sanitize_text_field( $titles[$u] ?? '' ),
                    'year'   => sanitize_text_field( $years[$u] ?? '' ),
                    'url'    => esc_url_raw( $urls[$u] ?? '' ),
                ];
                $data = [];
                foreach ( $submitted as $field => $value ) {
                    if ( !array_key_exists( $u, $originals[$field] ) ) {
                        $data[$field] = $value;
                        continue;
                    }
                    if ( $value !== $originals[$field][$u] ) {
                        $data[$field] = $value;
                    }
                }
                if ( $row_touched ) {
                    $type = sanitize_text_field( $types[$u] ?? 'webpage' );
                    if ( !in_array( $type, self::SOURCE_TYPES, true ) ) {
                        $type = 'webpage';
                    }
                    $data['source_type'] = $type;
                    $data['journal'] = sanitize_text_field( $journals[$u] ?? '' );
                    $data['journal_abbrev'] = sanitize_text_field( $journal_abbrevs[$u] ?? '' );
                    $data['volume'] = sanitize_text_field( $volumes[$u] ?? '' );
                    $data['issue'] = sanitize_text_field( $issues[$u] ?? '' );
                    $data['pages'] = sanitize_text_field( $pages_in[$u] ?? '' );
                    $data['publisher'] = sanitize_text_field( $publishers[$u] ?? '' );
                    $data['place'] = sanitize_text_field( $places[$u] ?? '' );
                    $data['edition'] = sanitize_text_field( $editions[$u] ?? '' );
                    $data['editor'] = sanitize_text_field( $editors[$u] ?? '' );
                    $data['doi'] = sanitize_text_field( $dois[$u] ?? '' );
                }
                $type_now = $author_types[$u] ?? '';
                $type_was = $orig_author_types[$u] ?? '';
                $type_edit = ( $type_now !== $type_was && $type_now !== 'mixed' ? $type_now : '' );
                $etype_now = $editor_types[$u] ?? '';
                $etype_was = $orig_editor_types[$u] ?? '';
                $etype_edit = ( $etype_now !== $etype_was && $etype_now !== 'mixed' ? $etype_now : '' );
                if ( !$data && $type_edit === '' && $etype_edit === '' ) {
                    continue;
                }
                if ( $type_edit !== '' || $etype_edit !== '' ) {
                    $this->sync_creators(
                        $u,
                        $data,
                        $this->broadcast_type( $type_edit, (string) ($data['author'] ?? $submitted['author'] ?? '') ),
                        $this->broadcast_type( $etype_edit, (string) ($data['editor'] ?? $submitted['editor'] ?? '') )
                    );
                } else {
                    $this->sync_creators( $u, $data );
                }
                if ( !$data ) {
                    continue;
                }
                $cols = array_keys( $data );
                $owner_cols = ( $this->owner_column() ? ['created_by'] : [] );
                $placeholders = implode( ', ', array_fill( 0, count( $cols ) + 1, '%s' ) ) . (( $owner_cols ? ', %d' : '' ));
                $col_list = '`' . implode( '`, `', array_merge( ['uuid'], $cols, $owner_cols ) ) . '`';
                $updates = [];
                $update_args = [];
                foreach ( $data as $col => $val ) {
                    if ( $col === 'source_type' || $col === 'creators' ) {
                        $updates[] = "`{$col}` = %s";
                        $update_args[] = $val;
                    } else {
                        $updates[] = "`{$col}` = IF(%s != '', %s, `{$col}`)";
                        $update_args[] = $val;
                        $update_args[] = $val;
                    }
                }
                $sql = "INSERT INTO `{$t}` ({$col_list}) VALUES ({$placeholders}) " . "ON DUPLICATE KEY UPDATE " . implode( ', ', $updates );
                $args = array_merge(
                    [$u],
                    array_values( $data ),
                    ( $owner_cols ? [get_current_user_id()] : [] ),
                    $update_args
                );
                $wpdb->query( $wpdb->prepare( $sql, $args ) );
                unset($this->creator_row_cache[$u]);
            }
            $this->clear_creator_rows();
        }

        public function ajax_remove_cite() : void {
            check_ajax_referer( 'citekit_box_nonce', 'nonce' );
            $post_id = intval( $_POST['post_id'] ?? 0 );
            if ( !current_user_can( 'edit_post', $post_id ) ) {
                wp_send_json_error();
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            if ( !$uuid ) {
                wp_send_json_error();
            }
            $may_delete = $this->user_can_modify_reference( $uuid );
            $post = get_post( $post_id );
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
            if ( $count === 0 && $hits && $may_delete ) {
                $wpdb->delete( $wpdb->prefix . self::TABLE, [
                    'uuid' => $uuid,
                ], ['%s'] );
            }
            wp_send_json_success();
        }

        public function ajax_save_row() : void {
            check_ajax_referer( 'citekit_box_nonce', 'nonce' );
            $post_id = intval( $_POST['post_id'] ?? 0 );
            if ( !current_user_can( 'edit_post', $post_id ) ) {
                wp_send_json_error();
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            $field = sanitize_key( wp_unslash( $_POST['field'] ?? '' ) );
            $val = ( $field === 'url' ? esc_url_raw( wp_unslash( $_POST['value'] ?? '' ) ) : sanitize_text_field( wp_unslash( $_POST['value'] ?? '' ) ) );
            if ( !$uuid || !in_array( $field, [
                'author',
                'title',
                'year',
                'url'
            ], true ) ) {
                wp_send_json_error();
            }
            if ( !$this->user_can_modify_reference( $uuid ) ) {
                wp_send_json_error( [
                    'message' => 'You can\'t change this reference: someone else added it to the library, or it appears in posts you can\'t edit. Ask an editor or administrator to update it.',
                ], 403 );
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $data = [
                $field => $val,
            ];
            $this->sync_creators( $uuid, $data );
            $wpdb->update(
                $t,
                $data,
                [
                    'uuid' => $uuid,
                ],
                array_fill( 0, count( $data ), '%s' ),
                ['%s']
            );
            do_action( 'citekit_ref_changed', $uuid );
            wp_send_json_success();
        }

        public function ajax_get_citation() : void {
            check_ajax_referer( 'citekit_box_nonce', 'nonce' );
            if ( !current_user_can( 'edit_posts' ) ) {
                wp_send_json_error();
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            if ( !$uuid ) {
                wp_send_json_error( 'Missing UUID.' );
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT uuid, author, title, year, url, source_type, journal, journal_abbrev, volume, issue, pages, publisher, place, editor, edition, doi, model, prompt, accessed, issued, number, genre, version, isbn, issn, pmid, language, note, creators\n\t\t\t FROM `{$t}` WHERE uuid = %s", $uuid ), ARRAY_A );
            $empty = [
                'author'         => '',
                'title'          => '',
                'year'           => '',
                'url'            => '',
                'source_type'    => 'webpage',
                'journal'        => '',
                'journal_abbrev' => '',
                'volume'         => '',
                'issue'          => '',
                'pages'          => '',
                'publisher'      => '',
                'place'          => '',
                'editor'         => '',
                'edition'        => '',
                'doi'            => '',
                'model'          => '',
                'prompt'         => '',
                'accessed'       => '',
                'issued'         => '',
                'number'         => '',
                'genre'          => '',
                'version'        => '',
                'isbn'           => '',
                'issn'           => '',
                'pmid'           => '',
                'language'       => '',
                'note'           => '',
            ];
            if ( !$row ) {
                wp_send_json_success( $empty );
                return;
            }
            $empty['author_type'] = '';
            $empty['editor_type'] = '';
            $out = [];
            foreach ( $empty as $k => $default ) {
                if ( $k === 'author_type' || $k === 'editor_type' ) {
                    $declared = $this->declared_types( (object) $row, ( $k === 'editor_type' ? 'editor' : 'author' ) );
                    $out[$k] = ( in_array( $declared, ['person', 'organization'], true ) ? $declared : '' );
                    continue;
                }
                $out[$k] = ( $row[$k] !== null ? (string) $row[$k] : $default );
            }
            if ( $out['source_type'] === '' ) {
                $out['source_type'] = 'webpage';
            }
            if ( !$this->user_can_modify_reference( $uuid ) ) {
                $out['note'] = '';
                $out['prompt'] = '';
                $out['readonly'] = true;
            }
            wp_send_json_success( $out );
        }

        public function ajax_save_citation() : void {
            check_ajax_referer( 'citekit_box_nonce', 'nonce' );
            if ( !current_user_can( 'edit_posts' ) ) {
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
            $this->sync_creators(
                $uuid,
                $data,
                $this->broadcast_type( $author_type, (string) ($data['author'] ?? '') ),
                $this->broadcast_type( $editor_type, (string) ($data['editor'] ?? '') )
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
            $wpdb->query( $wpdb->prepare( $sql, $args ) );
            do_action( 'citekit_ref_changed', $uuid );
            wp_send_json_success();
        }

        public function ajax_used_in() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( 'manage_options' ) ) {
                wp_send_json_error();
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            if ( !$uuid ) {
                wp_send_json_error();
            }
            global $wpdb;
            $sc_like = '%[cite id="' . $wpdb->esc_like( $uuid ) . '"%';
            $block_like = '%"citationId":"' . $wpdb->esc_like( $uuid ) . '"%';
            $token_like = '%data-id="' . $wpdb->esc_like( $uuid ) . '"%';
            $posts = $wpdb->get_results( $wpdb->prepare(
                "SELECT ID, post_title, post_status FROM {$wpdb->posts}\n\t\t\t  WHERE post_status NOT IN('trash','auto-draft','inherit')\n\t\t\t    AND post_type IN({$this->post_types_in_sql()})\n\t\t\t    AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s )\n\t\t\t  ORDER BY post_title LIMIT 50",
                $sc_like,
                $block_like,
                $token_like
            ) );
            wp_send_json_success( array_map( fn( $p ) => [
                'id'     => $p->ID,
                'title'  => ( $p->post_title ?: '(Untitled)' ),
                'status' => $p->post_status,
                'url'    => get_edit_post_link( $p->ID, 'raw' ),
            ], $posts ) );
        }

        public function ajax_add_reference() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( 'manage_options' ) ) {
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
            if ( !current_user_can( 'manage_options' ) ) {
                wp_send_json_error();
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            if ( !$uuid ) {
                wp_send_json_error( 'Missing UUID.' );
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
            if ( !current_user_can( 'manage_options' ) ) {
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
            if ( $remaining_uses > 0 ) {
                global $wpdb;
                $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->prefix}" . self::TABLE . "` SET post_count = GREATEST(0, post_count - 1) WHERE uuid=%s", $uuid ) );
                wp_send_json_success( [
                    'deleted' => false,
                ] );
            }
            $this->update_post_count( $uuid );
            global $wpdb;
            $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_count FROM `{$wpdb->prefix}" . self::TABLE . "` WHERE uuid=%s", $uuid ) );
            if ( $count === 0 ) {
                $wpdb->delete( $wpdb->prefix . self::TABLE, [
                    'uuid' => $uuid,
                ], ['%s'] );
                wp_send_json_success( [
                    'deleted' => true,
                ] );
            }
            wp_send_json_success( [
                'deleted' => false,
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

        public function ajax_check_links_batch() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( 'manage_options' ) ) {
                wp_send_json_error();
            }
            $uuid = sanitize_text_field( wp_unslash( $_POST['uuid'] ?? '' ) );
            $url = wp_unslash( $_POST['url'] ?? '' );
            if ( !$uuid || !$url ) {
                wp_send_json_error( 'Missing parameters.' );
            }
            $status = $this->check_url_status( $url );
            $now = current_time( 'mysql' );
            global $wpdb;
            $wpdb->update(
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
            wp_send_json_success( [
                'uuid'       => $uuid,
                'status'     => $status,
                'checked_at' => $now,
            ] );
        }

        public function ajax_check_links() : void {
            check_ajax_referer( 'citekit_lib_nonce', 'nonce' );
            if ( !current_user_can( 'manage_options' ) ) {
                wp_send_json_error();
            }
            global $wpdb;
            $t = $wpdb->prefix . self::TABLE;
            $rows = $wpdb->get_results( "SELECT uuid, url FROM `{$t}` WHERE url != '' AND url IS NOT NULL", ARRAY_A );
            if ( empty( $rows ) ) {
                wp_send_json_success( [
                    'results'    => [],
                    'checked_at' => '',
                ] );
            }
            $result = [];
            $now = current_time( 'mysql' );
            foreach ( $rows as $row ) {
                $uuid = $row['uuid'];
                $url = $row['url'];
                $result[$uuid] = $this->check_url_status( $url );
                $wpdb->update(
                    $t,
                    [
                        'link_status'     => $result[$uuid],
                        'link_checked_at' => $now,
                    ],
                    [
                        'uuid' => $uuid,
                    ],
                    ['%s', '%s'],
                    ['%s']
                );
            }
            wp_send_json_success( [
                'results'    => $result,
                'checked_at' => $now,
            ] );
        }

        public function add_library_menu() : void {
            add_menu_page(
                'Citation Library',
                'CiteKit Library',
                'manage_options',
                'citekit-library',
                [$this, 'render_library_page'],
                'dashicons-book-alt',
                25
            );
            add_submenu_page(
                'citekit-library',
                'Citation Library',
                'Library',
                'manage_options',
                'citekit-library',
                [$this, 'render_library_page']
            );
            add_submenu_page(
                'citekit-library',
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
            add_submenu_page(
                'citekit-library',
                'Web Sync',
                'Web Sync',
                'manage_options',
                'citekit-web-sync',
                [$this, 'render_premium_locked_sync']
            );
            add_action( 'admin_head', [$this, 'premium_menu_styles'] );
        }

        public function order_library_menu() : void {
            global $submenu;
            if ( empty( $submenu['citekit-library'] ) ) {
                return;
            }
            $order = [
                'citekit-getting-started',
                'citekit-library',
                'citekit-glossary',
                'citekit-browser-extension',
                'citekit-settings',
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
            return (bool) apply_filters( 'citekit_is_premium', false );
        }

        public function premium_menu_styles() : void {
            ?>
		<style>
			#adminmenu a[href*="page=citekit-web-sync"] {
				opacity: .5;
				pointer-events: none;
			}
			#adminmenu a[href*="page=citekit-web-sync"]::after {
				content: "\f469"; /* dashicons-clock */
				font-family: dashicons;
				font-size: 13px;
				line-height: 1;
				margin-left: 6px;
				vertical-align: text-bottom;
				opacity: .85;
			}
		</style>
		<?php 
        }

        public function render_premium_locked_sync() : void {
            ?>
		<div class="wrap">
			<h1 style="display:flex;align-items:center;gap:10px;">Web Sync <span class="dashicons dashicons-clock" style="color:#9aa0a6;font-size:22px;width:22px;height:22px;"></span></h1>
			<div style="max-width:640px;margin-top:16px;padding:24px;border:1px solid #dcdcde;border-radius:8px;background:#fff;opacity:.7;">
				<span style="display:inline-block;font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#646970;background:#f0f0f1;border:1px solid #dcdcde;border-radius:999px;padding:3px 11px;margin:0 0 14px;">Coming soon</span>
				<p style="font-size:14px;color:#3c434a;margin:0 0 8px;">Sync your references to CiteKit Web so a single edit updates every citation across your connected sites.</p>
				<p style="font-size:13px;color:#646970;margin:0;">Web Sync isn&rsquo;t available yet — it&rsquo;s in active development and will light up here once it ships.</p>
			</div>
		</div>
		<?php 
        }

        private function render_premium_locked( string $title, string $desc ) : void {
            ?>
		<div class="wrap">
			<h1><?php 
            echo esc_html( $title );
            ?> <span class="dashicons dashicons-lock" style="color:#9aa0a6;font-size:22px;width:22px;height:22px;"></span></h1>
			<div style="max-width:640px;margin-top:16px;padding:24px;border:1px solid #dcdcde;border-radius:8px;background:#fff;">
				<p style="font-size:14px;color:#3c434a;margin-top:0;"><?php 
            echo wp_kses_post( $desc );
            ?></p>
				<p style="font-size:13px;color:#646970;margin-bottom:0;">This is a CiteKit Premium feature and unlocks automatically once a license is active on this site.</p>
			</div>
		</div>
		<?php 
        }

        public function register_settings() : void {
            register_setting( 'citekit_settings', 'citekit_bib_style', [
                'type'              => 'string',
                'sanitize_callback' => function ( $val ) {
                    $allowed = apply_filters( 'citekit_allowed_styles', self::STYLES );
                    return ( in_array( $val, $allowed, true ) ? $val : 'apa' );
                },
                'default'           => 'apa',
            ] );
            register_setting( 'citekit_settings', 'citekit_bib_title', [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'Works Cited',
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
            register_setting( 'citekit_settings', 'citekit_show_badge', [
                'type'              => 'string',
                'sanitize_callback' => function ( $val ) {
                    return ( $val ? '1' : '0' );
                },
                'default'           => $this->badge_default(),
            ] );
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
            $style = get_option( 'citekit_bib_style', 'apa' );
            $title = get_option( 'citekit_bib_title', 'Works Cited' );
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
            ];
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

			<form method="post" action="options.php">
				<?php 
            settings_fields( 'citekit_settings' );
            ?>

				<div class="ck-settings-grid">
					<div class="ck-settings-card">
						<div class="ck-settings-card-header">
							<div class="ck-settings-card-title">Bibliography</div>
							<div class="ck-settings-card-desc">Default citation style and heading used when <code>[bibliography]</code> is inserted without explicit attributes.</div>
						</div>
						<div class="ck-settings-card-body">
							<div class="ck-setting-row">
								<label class="ck-setting-label" for="citekit_bib_style">Citation style</label>
								<div class="ck-setting-control">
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
            if ( $this->is_premium_active() ) {
                ?>
										<p class="ck-setting-hint">Override per post in the editor's Citation Style panel, or with <code>[bibliography style="mla"]</code></p>
									<?php 
            }
            ?>
								</div>
							</div>
							<div class="ck-setting-row">
								<label class="ck-setting-label" for="citekit_bib_title">Bibliography heading</label>
								<div class="ck-setting-control">
									<input type="text" name="citekit_bib_title" id="citekit_bib_title"
									       value="<?php 
            echo esc_attr( $title );
            ?>"
									       class="ck-settings-input"
									       placeholder="Works Cited">
									<p class="ck-setting-hint">Override per-post with <code>[bibliography title="References"]</code></p>
								</div>
							</div>
							<div class="ck-setting-row">
								<label class="ck-setting-label" for="citekit_default_open">Default state</label>
								<div class="ck-setting-control">
									<select name="citekit_default_open" id="citekit_default_open" class="ck-settings-select">
										<option value="1" <?php 
            selected( $open_default, '1' );
            ?>>Open (expanded)</option>
										<option value="0" <?php 
            selected( $open_default, '0' );
            ?>>Closed (collapsed)</option>
									</select>
									<p class="ck-setting-hint">Whether the bibliography and footnotes boxes start expanded. Override per-post with <code>[footnotes open="0"]</code>.</p>
								</div>
							</div>
							<div class="ck-setting-row">
								<label class="ck-setting-label">CiteKit badge</label>
								<div class="ck-setting-control">
									<label style="display:flex;align-items:center;gap:8px;cursor:pointer">
										<input type="checkbox" name="citekit_show_badge" value="1"
											<?php 
            checked( '1', get_option( 'citekit_show_badge', $this->badge_default() ) );
            ?>>
										Show the CiteKit logo, linked to citekit.com, under bibliographies and footnotes
									</label>
								</div>
							</div>
						</div>
					</div>
				</div>

				<?php 
            do_action( 'citekit_settings_cards' );
            ?>

				<div class="ck-settings-card" style="margin-top:16px">
					<div class="ck-settings-card-header">
						<div class="ck-settings-card-title">Data &amp; Privacy</div>
						<div class="ck-settings-card-desc">Control what happens to your citation data when the plugin is deleted.</div>
					</div>
					<div class="ck-settings-card-body">
						<div class="ck-setting-row">
							<label class="ck-setting-label">On uninstall</label>
							<div class="ck-setting-control">
								<label style="display:flex;align-items:center;gap:8px;cursor:pointer">
									<input type="checkbox" name="citekit_delete_on_uninstall" value="1"
										<?php 
            checked( '1', get_option( 'citekit_delete_on_uninstall', '0' ) );
            ?>>
									Delete all citation data when the plugin is uninstalled
								</label>
								<p class="ck-setting-hint" style="margin-top:6px">&#9888; When checked, uninstalling CiteKit permanently deletes the citations table and all stored metadata. Leave unchecked (default) to keep your data safe across reinstalls.</p>
							</div>
						</div>
					</div>
				</div>

				<div class="ck-settings-footer">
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
		<?php 
        }

        public function render_getting_started_page() : void {
            ?>

		<div class="ck-gs-wrap">
			<?php 
            $this->render_masthead();
            ?>
			<?php 
            global $wpdb;
            $ck_t = $wpdb->prefix . self::TABLE;
            $ck_refs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$ck_t}`" );
            $ck_cited = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$ck_t}` WHERE post_count > 0" );
            $ck_bibs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content LIKE '%[bibliography%'" );
            $ck_step = ( $ck_refs === 0 ? 1 : (( $ck_cited === 0 ? 2 : (( $ck_bibs === 0 ? 3 : 0 )) )) );
            ?>
			<section class="ck-act">
				<div class="ck-act-eyebrow">
					<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 1.5l1.9 4 4.4.6-3.2 3 .8 4.4L8 11.4 4.1 13.5l.8-4.4-3.2-3 4.4-.6z"/></svg>
					Your first citation
				</div>
				<h1 class="ck-act-h"><?php 
            echo esc_html( ( 0 === $ck_step ? 'Your library, your citations and your bibliography are all working' : (( 1 === $ck_step ? 'Start by adding one source' : 'You\'re one step from a working bibliography' )) ) );
            ?></h1>
				<p class="ck-act-sub">Three things make a cited article. This reads your site as it is right now.</p>

				<div class="ck-act-steps">

					<div class="ck-act-step <?php 
            echo ( $ck_refs > 0 ? 'is-done' : (( 1 === $ck_step ? 'is-now' : '' )) );
            ?>">
						<div class="ck-act-top">
							<span class="ck-act-dot"><?php 
            echo ( $ck_refs > 0 ? '&#10003;' : '1' );
            ?></span>
							<h3>Add a source</h3>
						</div>
						<p>Paste a DOI, PubMed ID, ISBN, URL or YouTube link and the details fill themselves in.</p>
						<?php 
            if ( $ck_refs > 0 ) {
                ?>
							<span class="ck-act-count is-done"><?php 
                printf( esc_html( _n(
                    '%s reference in your library',
                    '%s references in your library',
                    $ck_refs,
                    'citation-reference-manager'
                ) ), esc_html( number_format_i18n( $ck_refs ) ) );
                ?></span>
						<?php 
            } else {
                ?>
							<a class="ck-l2-btn ck-l2-btn--key" href="<?php 
                echo esc_url( admin_url( 'admin.php?page=citekit-library' ) );
                ?>">Open the library</a>
						<?php 
            }
            ?>
					</div>

					<div class="ck-act-step <?php 
            echo ( $ck_cited > 0 ? 'is-done' : (( 2 === $ck_step ? 'is-now' : '' )) );
            ?>">
						<div class="ck-act-top">
							<span class="ck-act-dot"><?php 
            echo ( $ck_cited > 0 ? '&#10003;' : '2' );
            ?></span>
							<h3>Cite it in a post</h3>
						</div>
						<p>Drop <code>[cite]</code> after the sentence it supports, then pick the source from the editor sidebar.</p>
						<?php 
            if ( $ck_cited > 0 ) {
                ?>
							<span class="ck-act-count is-done"><?php 
                printf( esc_html( _n(
                    '%s reference cited',
                    '%s references cited',
                    $ck_cited,
                    'citation-reference-manager'
                ) ), esc_html( number_format_i18n( $ck_cited ) ) );
                ?></span>
						<?php 
            } elseif ( 2 === $ck_step ) {
                ?>
							<a class="ck-l2-btn ck-l2-btn--key" href="<?php 
                echo esc_url( admin_url( 'post-new.php' ) );
                ?>">Open a post to cite</a>
						<?php 
            } else {
                ?>
							<span class="ck-act-count">Waiting on your first source</span>
						<?php 
            }
            ?>
					</div>

					<div class="ck-act-step <?php 
            echo ( $ck_bibs > 0 ? 'is-done' : (( 3 === $ck_step ? 'is-now' : '' )) );
            ?>">
						<div class="ck-act-top">
							<span class="ck-act-dot"><?php 
            echo ( $ck_bibs > 0 ? '&#10003;' : '3' );
            ?></span>
							<h3>Publish the list</h3>
						</div>
						<p>Add <code>[bibliography]</code> at the end. Every source you cited is collected and formatted.</p>
						<?php 
            if ( $ck_bibs > 0 ) {
                ?>
							<span class="ck-act-count is-done"><?php 
                printf( esc_html( _n(
                    '%s published post has one',
                    '%s published posts have one',
                    $ck_bibs,
                    'citation-reference-manager'
                ) ), esc_html( number_format_i18n( $ck_bibs ) ) );
                ?></span>
						<?php 
            } elseif ( 3 === $ck_step ) {
                ?>
							<a class="ck-l2-btn ck-l2-btn--key" href="<?php 
                echo esc_url( admin_url( 'edit.php' ) );
                ?>">Add it to a post</a>
						<?php 
            } else {
                ?>
							<span class="ck-act-count">Waiting on your first citation</span>
						<?php 
            }
            ?>
					</div>

				</div>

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
                    'title' => 'Custom Citation Style Builder',
                    'desc'  => 'Build token-based styles like {author} ({year}). {title}. and apply them site-wide, per type, or per post.',
                    'url'   => admin_url( 'admin.php?page=citekit-schema' ),
                    'icon'  => 'dashicons-editor-code',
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

					<!-- Slide 2: CiteBox -->
					<div class="ck-slide" id="ck-slide-1">
						<div class="ck-slide-content">
							<div class="ck-slide-num">2</div>
							<h3>Fill in citation details with CiteBox</h3>
							<p>Every post with <code>[cite]</code> shortcodes gets a <strong>CiteBox</strong> panel in the editor sidebar. Here you can fill in the author, title, year, and URL for each citation — without leaving the post editor.</p>
							<p>Fields are saved instantly via AJAX. Metadata set here is shared across all posts that use the same citation ID.</p>
						</div>
						<div class="ck-slide-visual">
							<div class="ck-slide-visual-label">CiteBox Panel</div>
							<div class="ck-mock-metabox">
								<div class="ck-mock-metabox-head">CiteBox</div>
								<div class="ck-mock-metabox-row">
									<span class="ck-mock-id">who-2024</span>
									<input class="ck-mock-field" value="World Health Organization" readonly>
								</div>
								<div class="ck-mock-metabox-row">
									<span class="ck-mock-id">smith-climate-2023</span>
									<input class="ck-mock-field" value="Smith, J. et al." readonly>
								</div>
								<div class="ck-mock-metabox-row">
									<span class="ck-mock-id">a3f8c1d2-04be-4e7a…</span>
									<input class="ck-mock-field" value="Global Antimicrobial Report" readonly>
								</div>
								<div class="ck-mock-metabox-row">
									<span class="ck-mock-id">b72e905a-3d11-4f8c…</span>
									<input class="ck-mock-field" value="CDC Weekly Report" readonly>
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
					<p class="ck-def-purpose"><strong>Purpose:</strong> The formatted list of every source cited in the post, rendered in APA, MLA, Chicago, Harvard, IEEE, Vancouver, or AMA style.</p>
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
					<p>Override the citation style and heading on a per-post basis. Supports: apa, mla, chicago-ad, chicago-nb, harvard, ieee, vancouver, ama.</p>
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
						<h4>CiteBox Metabox</h4>
						<p>Edit author, title, year, and URL for every citation directly inside the post editor.</p>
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
						<h4>8 Citation Styles</h4>
						<p>APA, MLA, Chicago (Author-Date &amp; Notes-Bib), Harvard, IEEE, Vancouver, and AMA. Set a default or override per post.</p>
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
            <p>Generate a formatted citation from a URL, DOI, ISBN, or PubMed ID. Supports APA, MLA, Chicago, Harvard, IEEE, Vancouver, and AMA. Copy directly into your CiteBox.</p>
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
            $this->recalculate_all_post_counts();
            $rows = $wpdb->get_results( "SELECT * FROM `{$t}` ORDER BY author, title" );
            $total_refs = count( $rows );
            $posts_with_cites = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT ID) FROM {$wpdb->posts}\n\t\t\t  WHERE post_status='publish'\n\t\t\t    AND ( post_content LIKE '%[cite %'\n\t\t\t       OR post_content LIKE '%wp:citekit/cite%'\n\t\t\t       OR post_content LIKE '%ck-cite-token%' )" );
            $unused = 0;
            foreach ( $rows as $r ) {
                if ( ($r->post_count ?? 0) === 0 || ($r->post_count ?? 0) === '0' ) {
                    $unused++;
                }
            }
            $last_checked = $wpdb->get_var( "SELECT MAX(link_checked_at) FROM `{$t}` WHERE link_checked_at IS NOT NULL" );
            ?>
		<div class="wrap ck-wrap">
			<?php 
            $this->render_masthead();
            ?>

			<div class="ck-l2">

				<div class="ck-l2-bar">
					<span class="ck-l2-title">Reference library</span>
					<span class="ck-l2-sub">
						<b id="ck-metric-total"><?php 
            echo esc_html( $total_refs );
            ?></b> references ·
						<b id="ck-metric-posts"><?php 
            echo esc_html( $posts_with_cites );
            ?></b> posts citing them ·
						<b id="ck-metric-unused"><?php 
            echo esc_html( $unused );
            ?></b> unused
					</span>
					<div class="ck-l2-bar-right">
						<div class="ck-l2-find">
							<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="7" cy="7" r="4.5"/><path d="M10.5 10.5 14 14"/></svg>
							<input class="ck-l2-input" id="ckSearch" type="text" placeholder="Search references…">
						</div>
						<button type="button" class="ck-l2-btn" id="ck-import-open">Import</button>
						<details class="ck-export-menu">
							<summary class="ck-l2-btn">Export</summary>
							<div class="ck-export-pop">
								<button type="button" data-ck-export="bibtex">BibTeX (.bib)</button>
								<button type="button" data-ck-export="ris">RIS (.ris)</button>
								<button type="button" data-ck-export="csljson">CSL-JSON (.json)</button>
							</div>
						</details>
						<button type="button" class="ck-l2-btn ck-l2-btn--key" id="ck-lib-add-source">
							<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M8 3v10M3 8h10"/></svg>
							Add source
						</button>
					</div>
				</div>

				<div class="ck-l2-split">

					<div class="ck-l2-list">
						<div class="ck-l2-seg" role="tablist">
							<button type="button" class="ck-sg is-on" data-filter="">All <i><?php 
            echo esc_html( $total_refs );
            ?></i></button>
							<button type="button" class="ck-sg" data-filter="cited">Cited <i><?php 
            echo esc_html( max( 0, $total_refs - $unused ) );
            ?></i></button>
							<button type="button" class="ck-sg" data-filter="unused">Unused <i><?php 
            echo esc_html( $unused );
            ?></i></button>
							<button type="button" class="ck-sg" data-filter="broken">Link issues</button>
							<button type="button" class="ck-sg" data-filter="empty">Incomplete</button>
							<select class="ck-l2-hidden-filter" id="ckFilterStatus" aria-hidden="true" tabindex="-1">
								<option value=""></option>
							</select>

							<div class="ck-l2-seg-right">
								<?php 
            if ( $last_checked ) {
                ?>
									<span class="ck-l2-checked" id="ck-last-checked">Checked <?php 
                echo esc_html( date_i18n( 'M j, Y', strtotime( $last_checked ) ) );
                ?></span>
								<?php 
            } else {
                ?>
									<span class="ck-l2-checked" id="ck-last-checked" style="display:none"></span>
								<?php 
            }
            ?>
								<button type="button" class="ck-l2-btn ck-l2-btn--sm" id="ck-check-links">
									<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6.6 9.4a2.6 2.6 0 0 0 3.9.3l2-2a2.6 2.6 0 0 0-3.7-3.7l-1.1 1.1"/><path d="M9.4 6.6a2.6 2.6 0 0 0-3.9-.3l-2 2a2.6 2.6 0 0 0 3.7 3.7l1.1-1.1"/></svg>
									Check links
								</button>
							</div>
						</div>

						<div class="ck-l2-rows" id="ckBody">
						<?php 
            foreach ( $rows as $r ) {
                $post_count = (int) ($r->post_count ?? 0);
                $in_use = $post_count > 0;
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
						     data-unused="<?php 
                echo ( $in_use ? '0' : '1' );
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
									<span class="ck-status-cell" data-uuid="<?php 
                echo esc_attr( $r->uuid );
                ?>">
										<?php 
                if ( $display_status === 'unused' ) {
                    ?>
											<span class="ck-sc"><i class="ck-dot ck-dot--idle"></i>Unused</span>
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
							<div class="ck-li-act">
								<?php 
                if ( $post_count > 0 ) {
                    ?>
									<button type="button" class="ck-icn ck-used-in-btn" data-uuid="<?php 
                    echo esc_attr( $r->uuid );
                    ?>" title="<?php 
                    echo esc_attr( sprintf( _n(
                        'Used in %d post',
                        'Used in %d posts',
                        $post_count,
                        'citation-reference-manager'
                    ), $post_count ) );
                    ?>">
										<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3.2h7.2l2.8 2.8v6.8H3z"/><path d="M5.2 7.6h5.6M5.2 10h3.6"/></svg>
									</button>
								<?php 
                } else {
                    ?>
									<button type="button" class="ck-icn ck-trash ck-delete-btn" data-uuid="<?php 
                    echo esc_attr( $r->uuid );
                    ?>" title="Delete reference">
										<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.8 4.2h10.4M6.4 4.2V2.9h3.2v1.3M5 4.2l.6 8.4h4.8l.6-8.4M6.6 6.6v3.6M9.4 6.6v3.6"/></svg>
									</button>
								<?php 
                }
                ?>
							</div>
						</div>
						<?php 
            }
            ?>
						</div>

						<div class="ck-l2-foot">
							<span id="ckFooterCount">Showing <?php 
            echo esc_html( $total_refs );
            ?> references</span>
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

		<!-- POSTS MODAL -->
		<div class="ck-overlay" id="ckPostsOverlay">
			<div class="ck-modal" style="max-width:480px">
				<div class="ck-modal-header">
					<div class="ck-modal-title" id="ckPostsModalTitle">Posts using this reference</div>
					<button class="ck-modal-close" data-close="ckPostsOverlay">&times;</button>
				</div>
				<div style="padding:16px 20px 20px">
					<div class="ck-posts-ref-bar" id="ckPostsRefBar"></div>
					<div class="ck-posts-list" id="ckPostsList"></div>
				</div>
				<div class="ck-modal-footer">
					<button class="ck-btn ck-btn-ghost" data-close="ckPostsOverlay">Close</button>
				</div>
			</div>
		</div>

		<?php 
        }

        private function active_schema() : ?array {
            if ( !class_exists( 'CiteKit_Schema_Builder' ) || !class_exists( 'CiteKit_CSL' ) ) {
                return null;
            }
            $pid = (int) get_the_ID();
            if ( !$pid ) {
                global $post;
                $pid = ( isset( $post->ID ) ? (int) $post->ID : 0 );
            }
            if ( !$pid ) {
                return null;
            }
            return CiteKit_Schema_Builder::instance()->schema_for_post( $pid );
        }

        private function is_notes_mode() : bool {
            global $post;
            if ( !$post instanceof WP_Post ) {
                return false;
            }
            $meta = ( $this->is_premium_active() ? strtolower( trim( (string) get_post_meta( $post->ID, self::META_STYLE, true ) ) ) : '' );
            if ( $meta !== '' ) {
                return $meta === 'chicago-nb';
            }
            return get_option( 'citekit_bib_style', 'apa' ) === 'chicago-nb';
        }

        private function cite_as_note( string $id ) : string {
            global $post, $wpdb;
            if ( !$post instanceof WP_Post ) {
                return '';
            }
            $t = $wpdb->prefix . self::TABLE;
            $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE uuid=%s", $id ) );
            if ( !$r ) {
                return '';
            }
            $note = $this->format_note_entry( $r );
            $post_id = (int) $post->ID;
            if ( !isset( $this->footnotes[$post_id] ) ) {
                $this->footnotes[$post_id] = [];
            }
            $this->footnotes[$post_id][] = $note;
            $n = count( $this->footnotes[$post_id] );
            return '<sup class="ck-footnote ck-cite-note" id="fnref-' . $n . '" tabindex="0" data-ck-popup="' . self::popup_attr( $note ) . '">' . '<a href="#fn-' . $n . '" class="ck-footnote-ref">' . $n . '</a>' . '</sup>';
        }

        public function reset_notes_for_render( string $content ) : string {
            global $post;
            if ( $post instanceof WP_Post ) {
                unset($this->footnotes[(int) $post->ID]);
            }
            return $content;
        }

        public function sc_cite( array $a ) : string {
            $a = shortcode_atts( [
                'id' => '',
            ], $a );
            if ( !$a['id'] ) {
                return '';
            }
            if ( $this->is_notes_mode() ) {
                return $this->cite_as_note( $a['id'] );
            }
            $marker = '[' . $this->citation_number( $a['id'] ) . ']';
            $schema = $this->active_schema();
            if ( $schema && !empty( $schema['in_text'] ) ) {
                global $wpdb;
                $t = $wpdb->prefix . self::TABLE;
                $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE uuid=%s", $a['id'] ) );
                if ( $r ) {
                    $rendered = CiteKit_Schema_Render::render( $schema['in_text'], CiteKit_CSL::to_csl( $r ) );
                    if ( trim( $rendered ) !== '' ) {
                        $marker = $rendered;
                    }
                }
            }
            return '<span class="ck-cite" id="ref-' . esc_attr( $a['id'] ) . '"><a href="#cite-' . esc_attr( $a['id'] ) . '">' . $marker . '</a></span>';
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
                return '';
            }
            return '<span class="ck-tooltip ck-tooltip-symbol" tabindex="0" data-ck-popup="' . self::popup_attr( $tip ) . '">' . '<sup>' . esc_html( $marker ) . '</sup>' . '</span>';
        }

        public function sc_footnote( $atts, string $content = '' ) : string {
            global $post;
            if ( !$post instanceof WP_Post ) {
                return '';
            }
            $text = trim( wp_kses_post( $content ) );
            if ( $text === '' ) {
                return '';
            }
            $post_id = (int) $post->ID;
            if ( !isset( $this->footnotes[$post_id] ) ) {
                $this->footnotes[$post_id] = [];
            }
            $this->footnotes[$post_id][] = $text;
            $n = count( $this->footnotes[$post_id] );
            return '<sup class="ck-footnote" id="fnref-' . $n . '" tabindex="0" data-ck-popup="' . self::popup_attr( $text ) . '">' . '<a href="#fn-' . $n . '" class="ck-footnote-ref">' . $n . '</a>' . '</sup>';
        }

        private function render_footnotes_box(
            string $label,
            array $notes,
            bool $open,
            bool $backlinks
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
                $back = ( $backlinks ? ' <a href="#fnref-' . $n . '" class="ck-footnote-back" aria-label="' . esc_attr( sprintf( 'Back to reference %d', $n ) ) . '">&#8617;</a>' : '' );
                $list .= '<li id="fn-' . $n . '">' . $text . $back . '</li>';
            }
            return '<section class="ck-bibliography ck-footnotes-section" aria-label="' . esc_attr( $label ) . '">' . '<details class="ck-bibliography__details"' . (( $open ? ' open' : '' )) . '>' . '<summary class="ck-bibliography__summary">' . '<span class="ck-bibliography__title">' . '<span class="ck-bibliography__count">' . esc_html( $count ) . '</span> ' . '<span class="ck-bibliography__label">' . esc_html( $label ) . '</span>' . '</span>' . $caret . '</summary>' . '<div class="ck-bibliography__content">' . '<ol class="ck-footnotes">' . $list . '</ol>' . $this->bibliography_footer() . '</div></details></section>';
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
            if ( empty( $this->footnotes[$post_id] ) ) {
                return '';
            }
            return $this->render_footnotes_box(
                $title,
                $this->footnotes[$post_id],
                $open,
                true
            );
        }

        public function sc_bibliography( array $atts, ?string $content = null ) : string {
            $default_title = get_option( 'citekit_bib_title', 'Works Cited' );
            $atts = shortcode_atts( [
                'style'       => '',
                'title'       => $default_title,
                'description' => '',
                'open'        => get_option( 'citekit_default_open', '1' ),
            ], $atts );
            $style = $this->resolve_post_style( (string) $atts['style'] );
            $label = trim( (string) $atts['title'] );
            $desc = trim( (string) $atts['description'] );
            $open = !in_array( strtolower( (string) $atts['open'] ), [
                '0',
                'false',
                'no',
                'closed'
            ], true );
            $items = [];
            $schema = $this->active_schema();
            $numbering = ( $schema ? $schema['numbering'] ?? 'numbered' : 'numbered' );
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
                foreach ( $ids as $u ) {
                    $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE uuid=%s", $u ) );
                    if ( $r ) {
                        $rows[$u] = $r;
                    } else {
                        $missing[] = $u;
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
                $sort = ( $schema ? $schema['sort'] ?? 'citation-order' : 'citation-order' );
                if ( class_exists( 'CiteKit_CSL' ) && in_array( $sort, ['author', 'year-desc', 'year-asc'], true ) ) {
                    uasort( $rows, static function ( $x, $y ) use($sort) {
                        $cx = CiteKit_CSL::to_csl( $x );
                        $cy = CiteKit_CSL::to_csl( $y );
                        if ( $sort === 'author' ) {
                            return strcasecmp( (string) ($cx['author'][0]['family'] ?? ''), (string) ($cy['author'][0]['family'] ?? '') );
                        }
                        $yx = (int) ($cx['issued']['date-parts'][0][0] ?? 0);
                        $yy = (int) ($cy['issued']['date-parts'][0][0] ?? 0);
                        return ( $sort === 'year-asc' ? $yx <=> $yy : $yy <=> $yx );
                    } );
                }
                $use_schema = $schema && !empty( $schema['bibliography'] ) && class_exists( 'CiteKit_CSL' );
                $n = 0;
                foreach ( $rows as $u => $r ) {
                    $html = ( $use_schema ? CiteKit_Schema_Render::render( $schema['bibliography'], CiteKit_CSL::to_csl( $r ) ) : $this->format_entry( $r, $style, $u ) );
                    $items[] = [
                        'n'    => ++$n,
                        'id'   => $u,
                        'html' => $html,
                        'url'  => ( isset( $r->url ) ? (string) $r->url : '' ),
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
            $label = ( $label !== '' ? $label : 'Works Cited' );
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
                $list .= '<li class="ck-reference"' . $id_attr . '>' . '<p class="ck-reference__citation">' . (( $num !== '' ? $num . ' ' : '' )) . $it['html'] . $src . '</p></li>';
            }
            $desc_html = ( $desc !== '' ? '<p class="ck-bibliography__description">' . esc_html( $desc ) . '</p>' : '' );
            return '<section class="ck-bibliography" aria-label="' . esc_attr( $label ) . '">' . '<details class="ck-bibliography__details"' . (( $open ? ' open' : '' )) . '>' . '<summary class="ck-bibliography__summary">' . '<span class="ck-bibliography__title">' . '<span class="ck-bibliography__count">' . esc_html( $count ) . '</span> ' . '<span class="ck-bibliography__label">' . esc_html( $label ) . '</span>' . '</span>' . $caret . '</summary>' . '<div class="ck-bibliography__content">' . $desc_html . '<ol class="ck-bibliography__list">' . $list . '</ol>' . $this->bibliography_footer() . '</div></details></section>';
        }

        public function badge_default() : string {
            return '1';
        }

        private function bibliography_footer() : string {
            if ( '1' !== get_option( 'citekit_show_badge', $this->badge_default() ) ) {
                return '';
            }
            $url = 'https://citekit.com/bibliography-generator/?utm_source=embed_plugin&utm_medium=referral&utm_campaign=powered_by_badge';
            $src = plugins_url( 'assets/img/citekit-badge.svg', __FILE__ );
            $alt = 'CiteKit Bibliography Generator';
            return '<div class="ck-bibliography__footer">' . '<a class="ck-bibliography__logo" href="' . esc_url( $url ) . '" title="' . esc_attr( $alt ) . '" target="_blank" rel="nofollow noopener">' . '<img class="ck-bibliography__logo-img" src="' . esc_url( $src ) . '" alt="' . esc_attr( $alt ) . '" width="18" height="18"' . ' style="width:17.6px!important;height:17.6px!important;min-width:0!important;max-width:17.6px!important;max-height:17.6px!important" loading="lazy" decoding="async">' . '</a></div>';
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
            $html = self::strip_code_regions( $html );
            $ids = [];
            if ( preg_match_all( '/\\[cite\\s+id="([^"]+)"/i', $html, $m ) ) {
                $ids = array_merge( $ids, $m[1] );
            }
            if ( preg_match_all( '/wp:citekit\\/cite\\s+(\\{[^}]+\\})/i', $html, $bm ) ) {
                foreach ( $bm[1] as $json ) {
                    $decoded = json_decode( $json, true );
                    if ( !empty( $decoded['citationId'] ) ) {
                        $ids[] = $decoded['citationId'];
                    }
                }
            }
            if ( preg_match_all( '/class="ck-cite-token"[^>]*data-id="([^"]+)"/i', $html, $tm ) ) {
                $ids = array_merge( $ids, $tm[1] );
            }
            if ( preg_match_all( '/data-id="([^"]+)"[^>]*class="ck-cite-token"/i', $html, $tm2 ) ) {
                $ids = array_merge( $ids, $tm2[1] );
            }
            return array_unique( array_filter( $ids ) );
        }

        public function citation_number_public( string $uuid ) : int {
            return $this->citation_number( $uuid );
        }

        private function citation_number( string $uuid ) : int {
            global $post;
            if ( !$post ) {
                return 0;
            }
            $list = array_values( $this->extract_ids( $post->post_content ) );
            $idx = array_search( $uuid, $list, true );
            return ( $idx === false ? 0 : $idx + 1 );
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
            $cap = (string) apply_filters( 'citekit_manage_references_capability', 'edit_others_posts' );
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

        private function uuid_in_use( string $uuid ) : bool {
            global $wpdb;
            $sc_like = '%[cite id="' . $wpdb->esc_like( $uuid ) . '"%';
            $block_like = '%"citationId":"' . $wpdb->esc_like( $uuid ) . '"%';
            $token_like = '%data-id="' . $wpdb->esc_like( $uuid ) . '"%';
            return (bool) $wpdb->get_var( $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts}\n\t\t\t  WHERE post_status NOT IN('trash','auto-draft','inherit')\n\t\t\t    AND post_type IN({$this->post_types_in_sql()})\n\t\t\t    AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) LIMIT 1",
                $sc_like,
                $block_like,
                $token_like
            ) );
        }

        private function uuid_in_use_excluding( string $uuid, int $exclude_post_id ) : bool {
            global $wpdb;
            $sc_like = '%[cite id="' . $wpdb->esc_like( $uuid ) . '"%';
            $block_like = '%"citationId":"' . $wpdb->esc_like( $uuid ) . '"%';
            $token_like = '%data-id="' . $wpdb->esc_like( $uuid ) . '"%';
            return (bool) $wpdb->get_var( $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts}\n\t\t\t  WHERE post_status NOT IN('trash','auto-draft','inherit')\n\t\t\t    AND post_type IN({$this->post_types_in_sql()})\n\t\t\t    AND ID != %d\n\t\t\t    AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) LIMIT 1",
                $exclude_post_id,
                $sc_like,
                $block_like,
                $token_like
            ) );
        }

        private function update_post_count( string $uuid ) : void {
            global $wpdb;
            $sc_like = '%[cite id="' . $wpdb->esc_like( $uuid ) . '"%';
            $block_like = '%"citationId":"' . $wpdb->esc_like( $uuid ) . '"%';
            $token_like = '%data-id="' . $wpdb->esc_like( $uuid ) . '"%';
            $count = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(DISTINCT ID) FROM {$wpdb->posts}\n\t\t\t  WHERE post_status NOT IN('trash','auto-draft','inherit')\n\t\t\t    AND post_type IN({$this->post_types_in_sql()})\n\t\t\t    AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s )",
                $sc_like,
                $block_like,
                $token_like
            ) );
            $wpdb->update(
                $wpdb->prefix . self::TABLE,
                [
                    'post_count' => $count,
                ],
                [
                    'uuid' => $uuid,
                ],
                ['%d'],
                ['%s']
            );
        }

        private function truncate_url( string $url, int $max = 48 ) : string {
            $display = preg_replace( '#^https?://#', '', $url );
            return ( strlen( $display ) > $max ? substr( $display, 0, $max ) . '…' : $display );
        }

        private function format_entry( stdClass $r, string $style, string $uuid = '' ) : string {
            $type = ( isset( $r->source_type ) && $r->source_type ? $r->source_type : 'webpage' );
            $link = '';
            $author = $this->format_authors( (string) ($r->author ?? ''), $style, (string) ($r->creators ?? '') );
            if ( $type === 'ai' ) {
                $out = '<span class="ck-bib-entry ck-bib-' . esc_attr( $style ) . ' ck-bib-type-ai">' . $this->format_ai_entry( $r, $style ) . '</span>';
                return apply_filters(
                    'citekit_format_entry',
                    $out,
                    $r,
                    $style,
                    $uuid
                );
            }
            $out = '';
            switch ( $style ) {
                case 'apa':
                    $out = $this->fmt_apa(
                        $r,
                        $type,
                        $author,
                        $link
                    );
                    break;
                case 'mla':
                    $out = $this->fmt_mla(
                        $r,
                        $type,
                        $author,
                        $link
                    );
                    break;
                case 'chicago-ad':
                    $out = $this->fmt_chicago_ad(
                        $r,
                        $type,
                        $author,
                        $link
                    );
                    break;
                case 'chicago-nb':
                    $out = $this->fmt_chicago_nb(
                        $r,
                        $type,
                        $author,
                        $link
                    );
                    break;
                case 'harvard':
                    $out = $this->fmt_harvard(
                        $r,
                        $type,
                        $author,
                        $link
                    );
                    break;
                case 'ieee':
                    $out = $this->fmt_ieee(
                        $r,
                        $type,
                        $author,
                        $link
                    );
                    break;
                case 'vancouver':
                    $out = $this->fmt_vancouver(
                        $r,
                        $type,
                        $author,
                        $link
                    );
                    break;
                case 'ama':
                    $out = $this->fmt_ama(
                        $r,
                        $type,
                        $author,
                        $link
                    );
                    break;
                default:
                    $out = $this->fmt_apa(
                        $r,
                        $type,
                        $author,
                        $link
                    );
            }
            $out = '<span class="ck-bib-entry ck-bib-' . esc_attr( $style ) . ' ck-bib-type-' . esc_attr( $type ) . '">' . $out . '</span>';
            return apply_filters(
                'citekit_format_entry',
                $out,
                $r,
                $style,
                $uuid
            );
        }

        private function format_ai_entry( stdClass $r, string $style ) : string {
            $company = esc_html( trim( (string) ($r->author ?? '') ) );
            $tool = esc_html( trim( (string) ($r->title ?? '') ) );
            $model = esc_html( trim( (string) ($r->model ?? '') ) );
            $year = esc_html( trim( (string) ($r->year ?? '') ) );
            $url = esc_html( trim( (string) ($r->url ?? '') ) );
            $prompt = esc_html( trim( (string) ($r->prompt ?? '') ) );
            $acc_raw = trim( (string) ($r->accessed ?? '') );
            $ts = ( $acc_raw !== '' ? strtotime( $acc_raw ) : false );
            $tool_model = $tool . (( $model !== '' ? ' (' . $model . ')' : '' ));
            $long = ( $ts ? date_i18n( 'F j, Y', $ts ) : '' );
            $dmy = ( $ts ? date_i18n( 'j F Y', $ts ) : '' );
            $vanc = ( $ts ? date_i18n( 'Y M j', $ts ) : '' );
            $mla = ( $ts ? $this->ai_mla_date( $ts ) : '' );
            switch ( $style ) {
                case 'mla':
                    $s = '';
                    if ( $prompt !== '' ) {
                        $s .= '&ldquo;' . $prompt . '&rdquo; prompt. ';
                    }
                    $s .= $tool;
                    if ( $model !== '' ) {
                        $s .= ', ' . $model;
                    }
                    if ( $company !== '' ) {
                        $s .= ', ' . $company;
                    }
                    if ( $mla !== '' ) {
                        $s .= ', ' . $mla;
                    } elseif ( $year !== '' ) {
                        $s .= ', ' . $year;
                    }
                    if ( $url !== '' ) {
                        $s .= ', ' . $url;
                    }
                    return $s . '.';
                case 'chicago-ad':
                    $s = ( $company !== '' ? $company . '. ' : '' );
                    $s .= (( $year !== '' ? $year : 'n.d.' )) . '. ';
                    $s .= '<em>' . $tool_model . '</em>. Large language model. ';
                    return $s . $url;
                case 'chicago-nb':
                    $s = ( $company !== '' ? $company . ', ' : '' );
                    $s .= '<em>' . $tool_model . '</em>, large language model';
                    if ( $long !== '' ) {
                        $s .= ', accessed ' . $long;
                    }
                    if ( $url !== '' ) {
                        $s .= ', ' . $url;
                    }
                    return $s . '.';
                case 'harvard':
                    $s = ( $company !== '' ? $company . ' ' : '' );
                    $s .= '(' . (( $year !== '' ? $year : 'no date' )) . ') ';
                    $s .= '<em>' . $tool_model . '</em> [Large language model]. Available at: ' . $url;
                    if ( $dmy !== '' ) {
                        $s .= ' (Accessed: ' . $dmy . ')';
                    }
                    return $s . '.';
                case 'ieee':
                    $s = ( $company !== '' ? $company . ', ' : '' );
                    $s .= '&ldquo;' . $tool_model . ',&rdquo;';
                    if ( $year !== '' ) {
                        $s .= ' ' . $year;
                    }
                    return $s . '. [Online]. Available: ' . $url;
                case 'vancouver':
                    $s = ( $company !== '' ? $company . '. ' : '' );
                    $s .= $tool_model . ' [large language model]. ';
                    if ( $year !== '' ) {
                        $s .= $year;
                    }
                    if ( $vanc !== '' ) {
                        $s .= ' [cited ' . $vanc . ']';
                    }
                    if ( $year !== '' || $vanc !== '' ) {
                        $s .= '. ';
                    }
                    return $s . 'Available from: ' . $url;
                case 'ama':
                    $s = ( $company !== '' ? $company . '. ' : '' );
                    $s .= $tool_model . '. Large language model. ';
                    if ( $long !== '' ) {
                        $s .= 'Accessed ' . $long . '. ';
                    }
                    return $s . $url;
                case 'apa':
                default:
                    $s = ( $company !== '' ? $company . '. ' : '' );
                    $s .= '(' . (( $year !== '' ? $year : 'n.d.' )) . '). ';
                    $s .= '<em>' . $tool_model . '</em> [Large language model]. ';
                    return $s . $url;
            }
        }

        private function ai_mla_date( int $ts ) : string {
            $map = [
                1  => 'Jan.',
                2  => 'Feb.',
                3  => 'Mar.',
                4  => 'Apr.',
                5  => 'May',
                6  => 'June',
                7  => 'July',
                8  => 'Aug.',
                9  => 'Sept.',
                10 => 'Oct.',
                11 => 'Nov.',
                12 => 'Dec.',
            ];
            $d = (int) date_i18n( 'j', $ts );
            $m = (int) date_i18n( 'n', $ts );
            $y = date_i18n( 'Y', $ts );
            return $d . ' ' . ($map[$m] ?? '') . ' ' . $y;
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
                if ( (( ($c['role'] ?? 'author') === 'editor' ? 'editor' : 'author' )) !== $role ) {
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
            string $editor_type = ''
        ) : void {
            if ( !class_exists( 'CiteKit_Reference_Schema' ) ) {
                return;
            }
            $declared = $author_type !== '' || $editor_type !== '';
            if ( !$declared && !array_key_exists( 'author', $data ) && !array_key_exists( 'editor', $data ) ) {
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
                $data['creators'] = CiteKit_Reference_Schema::creators_to_json( $res['reference'] );
                return;
            }
            $data['creators'] = CiteKit_Reference_Schema::rebuild_creators( $author, $editor, (string) ($row['creators'] ?? '') );
        }

        private function format_authors(
            string $raw,
            string $style,
            string $creators_json = '',
            string $role = 'author'
        ) : string {
            $raw = trim( $raw );
            $parts = [];
            $orgs = [];
            $creators = ( $creators_json !== '' && class_exists( 'CiteKit_Reference_Schema' ) ? CiteKit_Reference_Schema::creators_from_json( $creators_json ) : [] );
            if ( $creators && !empty( $creators[$role] ) ) {
                foreach ( $creators[$role] as $n ) {
                    if ( !empty( $n['literal'] ) ) {
                        $parts[] = $n['literal'];
                        $orgs[] = true;
                        continue;
                    }
                    $name = trim( (string) ($n['family'] ?? '') );
                    if ( !empty( $n['given'] ) ) {
                        $name .= ', ' . $n['given'];
                    }
                    if ( !empty( $n['suffix'] ) ) {
                        $name .= ', ' . $n['suffix'];
                    }
                    if ( $name === '' ) {
                        continue;
                    }
                    $parts[] = $name;
                    $orgs[] = false;
                }
            } else {
                if ( $raw === '' ) {
                    return '';
                }
                $parts = array_values( array_filter( array_map( 'trim', preg_split( '/\\s*;\\s*/', $raw ) ) ) );
                foreach ( $parts as $part ) {
                    $orgs[] = $this->looks_like_organization( $part );
                }
            }
            if ( !$parts ) {
                return '';
            }
            $this->author_is_org = $orgs;
            if ( $style === 'ieee' ) {
                $formatted = $this->map_creator_names( $parts, 'author_to_initials_first' );
                return $this->join_authors_oxford( array_map( 'esc_html', $formatted ), 'ieee' );
            }
            if ( $style === 'vancouver' || $style === 'ama' ) {
                $formatted = array_map( 'esc_html', $this->map_creator_names( $parts, 'author_to_surname_initials' ) );
                if ( count( $formatted ) > 6 ) {
                    $keep = ( $style === 'ama' ? 3 : 6 );
                    return implode( ', ', array_slice( $formatted, 0, $keep ) ) . ', et al';
                }
                return implode( ', ', $formatted );
            }
            if ( $style === 'apa' ) {
                $formatted = $this->map_creator_names( $parts, 'author_to_initials_last' );
                return $this->join_authors_oxford( array_map( 'esc_html', $formatted ), 'apa' );
            }
            if ( $style === 'chicago-note' ) {
                $formatted = array_map( 'esc_html', $this->map_creator_names( $parts, 'normalize_first_last' ) );
                if ( count( $formatted ) >= 4 ) {
                    return $formatted[0] . ' et al.';
                }
                return $this->join_authors_oxford( $formatted, 'chicago' );
            }
            $inverted = $this->map_creator_names( $parts, 'normalize_last_first' );
            $natural = $this->map_creator_names( $parts, 'normalize_first_last' );
            $first = array_shift( $inverted );
            array_shift( $natural );
            if ( !$natural ) {
                return esc_html( $first );
            }
            return $this->join_authors_oxford( array_map( 'esc_html', array_merge( [$first], $natural ) ), $style );
        }

        private function map_creator_names( array $parts, string $method ) : array {
            $out = [];
            foreach ( array_values( $parts ) as $i => $part ) {
                $out[] = ( !empty( $this->author_is_org[$i] ) ? $part : $this->{$method}( $part ) );
            }
            return $out;
        }

        private $author_is_org = [];

        private function mb_cut( string $str, int $start, ?int $len = null ) : string {
            if ( function_exists( 'mb_substr' ) ) {
                return ( $len === null ? mb_substr( $str, $start ) : mb_substr( $str, $start, $len ) );
            }
            return ( $len === null ? substr( $str, $start ) : substr( $str, $start, $len ) );
        }

        private function mb_upper( string $str ) : string {
            return ( function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $str ) : strtoupper( $str ) );
        }

        private function initial_of( string $word ) : string {
            return $this->mb_upper( $this->mb_cut( $word, 0, 1 ) );
        }

        private function author_to_initials_last( string $name ) : string {
            $name = trim( $name );
            if ( $name === '' ) {
                return '';
            }
            if ( $this->looks_like_organization( $name ) ) {
                return $name;
            }
            if ( strpos( $name, ',' ) !== false ) {
                $parts = array_map( 'trim', explode( ',', $name, 2 ) );
                $last = $parts[0];
                $rest = $parts[1] ?? '';
            } else {
                $bits = preg_split( '/\\s+/', $name );
                if ( count( $bits ) < 2 ) {
                    return $name;
                }
                $last = array_pop( $bits );
                $rest = implode( ' ', $bits );
            }
            $initials = '';
            foreach ( preg_split( '/\\s+/', $rest ) as $b ) {
                if ( $b === '' ) {
                    continue;
                }
                $initials .= $this->initial_of( $b ) . '. ';
            }
            $initials = trim( $initials );
            return ( $initials !== '' ? $last . ', ' . $initials : $last );
        }

        private function author_to_surname_initials( string $name ) : string {
            $name = trim( $name );
            if ( $name === '' ) {
                return '';
            }
            if ( $this->looks_like_organization( $name ) ) {
                return $name;
            }
            if ( strpos( $name, ',' ) !== false ) {
                $parts = array_map( 'trim', explode( ',', $name, 2 ) );
                $last = $parts[0];
                $rest = $parts[1] ?? '';
            } else {
                $bits = preg_split( '/\\s+/', $name );
                if ( count( $bits ) < 2 ) {
                    return $name;
                }
                $last = array_pop( $bits );
                $rest = implode( ' ', $bits );
            }
            $initials = '';
            foreach ( preg_split( '/\\s+/', $rest ) as $b ) {
                if ( $b === '' ) {
                    continue;
                }
                $initials .= $this->initial_of( $b );
            }
            return ( $initials !== '' ? $last . ' ' . $initials : $last );
        }

        private function looks_like_organization( string $name ) : bool {
            if ( strpos( $name, ',' ) !== false ) {
                return false;
            }
            return (bool) preg_match( '/\\s/', $name );
        }

        private function normalize_last_first( string $name ) : string {
            $name = trim( $name );
            if ( $name === '' ) {
                return '';
            }
            if ( $this->looks_like_organization( $name ) ) {
                return $name;
            }
            if ( strpos( $name, ',' ) !== false ) {
                return $name;
            }
            $bits = preg_split( '/\\s+/', $name );
            if ( count( $bits ) < 2 ) {
                return $name;
            }
            $last = array_pop( $bits );
            return $last . ', ' . implode( ' ', $bits );
        }

        private function normalize_first_last( string $name ) : string {
            $name = trim( $name );
            if ( $name === '' ) {
                return '';
            }
            if ( $this->looks_like_organization( $name ) ) {
                return $name;
            }
            if ( strpos( $name, ',' ) === false ) {
                return $name;
            }
            $parts = array_map( 'trim', explode( ',', $name, 2 ) );
            if ( count( $parts ) !== 2 || $parts[1] === '' ) {
                return $parts[0];
            }
            return $parts[1] . ' ' . $parts[0];
        }

        private function author_to_initials_first( string $name ) : string {
            $name = trim( $name );
            if ( $name === '' ) {
                return '';
            }
            if ( $this->looks_like_organization( $name ) ) {
                return $name;
            }
            if ( strpos( $name, ',' ) !== false ) {
                $parts = array_map( 'trim', explode( ',', $name, 2 ) );
                $last = $parts[0];
                $rest = $parts[1] ?? '';
            } else {
                $bits = preg_split( '/\\s+/', $name );
                $last = array_pop( $bits );
                $rest = implode( ' ', $bits );
            }
            $initials = '';
            foreach ( preg_split( '/\\s+/', $rest ) as $b ) {
                if ( $b === '' ) {
                    continue;
                }
                $initials .= $this->initial_of( $b ) . '. ';
            }
            return trim( $initials . $last );
        }

        private function author_period( string $author ) : string {
            if ( $author === '' ) {
                return '';
            }
            $trimmed = rtrim( $author );
            return ( substr( $trimmed, -1 ) === '.' ? $trimmed . ' ' : $trimmed . '. ' );
        }

        private function join_authors_oxford( array $names, string $style ) : string {
            $n = count( $names );
            if ( $n === 0 ) {
                return '';
            }
            if ( $n === 1 ) {
                return $names[0];
            }
            if ( $n === 2 ) {
                $conj = ( $style === 'apa' ? ' &amp; ' : ' and ' );
                return $names[0] . $conj . $names[1];
            }
            $last = array_pop( $names );
            $conj = ( $style === 'apa' ? ', &amp; ' : ', and ' );
            return implode( ', ', $names ) . $conj . $last;
        }

        private function format_note_entry( stdClass $r ) : string {
            $type = ( $r->source_type ?: 'webpage' );
            $author = $this->format_authors( (string) ($r->author ?? ''), 'chicago-note', (string) ($r->creators ?? '') );
            $title = esc_html( (string) ($r->title ?? '') );
            $year = esc_html( (string) ($r->year ?? '') );
            $out = '';
            if ( $author !== '' ) {
                $out .= $author . ', ';
            }
            switch ( $type ) {
                case 'journal-article':
                    $out .= '&ldquo;' . $title . ',&rdquo; ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>';
                    }
                    if ( $r->volume ) {
                        $out .= ' ' . esc_html( $r->volume );
                    }
                    if ( $r->issue ) {
                        $out .= ', no. ' . esc_html( $r->issue );
                    }
                    if ( $year ) {
                        $out .= ' (' . $year . ')';
                    }
                    if ( $r->pages ) {
                        $out .= ': ' . esc_html( $r->pages );
                    }
                    $out .= '.';
                    break;
                case 'book':
                    $out .= '<em>' . $title . '</em>';
                    if ( $r->edition ) {
                        $out .= ', ' . esc_html( $r->edition ) . ' ed.';
                    }
                    $pub = $this->paren_pub( $r );
                    if ( $pub !== '' ) {
                        $out .= ' ' . $pub;
                    }
                    if ( $r->pages ) {
                        $out .= ', ' . esc_html( $r->pages );
                    }
                    $out .= '.';
                    break;
                case 'chapter':
                    $out .= '&ldquo;' . $title . ',&rdquo; in ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>';
                    }
                    if ( $r->editor ) {
                        $out .= ', ed. ' . $this->format_authors(
                            (string) $r->editor,
                            'chicago-note',
                            (string) ($r->creators ?? ''),
                            'editor'
                        );
                    }
                    $pub = $this->paren_pub( $r );
                    if ( $pub !== '' ) {
                        $out .= ' ' . $pub;
                    }
                    if ( $r->pages ) {
                        $out .= ', ' . esc_html( $r->pages );
                    }
                    $out .= '.';
                    break;
                default:
                    $out .= '&ldquo;' . $title . ',&rdquo;';
                    $tail = [];
                    if ( $r->journal ) {
                        $tail[] = '<em>' . esc_html( $r->journal ) . '</em>';
                    }
                    if ( $r->publisher ) {
                        $tail[] = esc_html( $r->publisher );
                    }
                    if ( $year ) {
                        $tail[] = $year;
                    }
                    if ( !empty( $r->url ) ) {
                        $tail[] = esc_html( $r->url );
                    }
                    if ( $tail ) {
                        $out .= ' ' . implode( ', ', $tail );
                    }
                    $out .= '.';
            }
            return $out;
        }

        private function paren_pub( stdClass $r ) : string {
            $bits = '';
            if ( $r->place ) {
                $bits .= esc_html( $r->place ) . ': ';
            }
            if ( $r->publisher ) {
                $bits .= esc_html( $r->publisher );
            }
            if ( $r->year ) {
                $bits = ( $bits !== '' ? $bits . ', ' . esc_html( $r->year ) : esc_html( $r->year ) );
            }
            return ( $bits !== '' ? '(' . $bits . ')' : '' );
        }

        private function editors_phrase( string $raw, string $style ) : string {
            $raw = trim( $raw );
            if ( $raw === '' ) {
                return '';
            }
            $parts = array_filter( array_map( 'trim', preg_split( '/\\s*;\\s*/', $raw ) ) );
            if ( !$parts ) {
                return '';
            }
            $plural = count( $parts ) > 1;
            if ( $style === 'vancouver' || $style === 'ama' ) {
                $vnames = implode( ', ', array_map( 'esc_html', array_map( [$this, 'author_to_surname_initials'], $parts ) ) );
                return $vnames . ', ' . (( $plural ? 'editors.' : 'editor.' ));
            }
            $names = $this->join_authors_oxford( array_map( 'esc_html', array_map( [$this, 'normalize_first_last'], $parts ) ), $style );
            switch ( $style ) {
                case 'apa':
                case 'ieee':
                case 'harvard':
                    return $names . ' (' . (( $plural ? 'Eds.' : 'Ed.' )) . ').';
                default:
                    return 'Edited by ' . $names . '.';
            }
        }

        private function fmt_apa(
            stdClass $r,
            string $type,
            string $author,
            string $link
        ) : string {
            $title = esc_html( $r->title );
            $year = ( $r->year ? '(' . esc_html( $r->year ) . ')' : '(n.d.)' );
            $out = '';
            if ( $author !== '' ) {
                $out .= $this->author_period( $author );
            }
            $out .= $year . '. ';
            switch ( $type ) {
                case 'journal-article':
                    $out .= $title . '. ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>';
                    }
                    if ( $r->volume ) {
                        $out .= ', <em>' . esc_html( $r->volume ) . '</em>';
                    }
                    if ( $r->issue ) {
                        $out .= '(' . esc_html( $r->issue ) . ')';
                    }
                    if ( $r->pages ) {
                        $out .= ', ' . esc_html( $r->pages );
                    }
                    $out .= '. ';
                    if ( $r->doi ) {
                        $out .= 'https://doi.org/' . esc_html( $r->doi ) . ' ';
                    }
                    $out .= $link;
                    break;
                case 'book':
                    $out .= '<em>' . $title . '</em>';
                    if ( $r->edition ) {
                        $out .= ' (' . esc_html( $r->edition ) . ' ed.)';
                    }
                    $out .= '. ';
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . '. ';
                    }
                    $out .= $link;
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'apa' ) . ' ';
                    }
                    break;
                case 'chapter':
                    $out .= $title . '. In ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>';
                    }
                    if ( $r->pages ) {
                        $out .= ' (pp. ' . esc_html( $r->pages ) . ')';
                    }
                    $out .= '. ';
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . '. ';
                    }
                    $out .= $link;
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'apa' ) . ' ';
                    }
                    break;
                case 'report':
                case 'thesis':
                    $out .= '<em>' . $title . '</em>. ';
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . '. ';
                    }
                    $out .= $link;
                    break;
                case 'news':
                    $out .= $title . '. ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>. ';
                    }
                    $out .= $link;
                    break;
                case 'video':
                case 'social':
                case 'wiki':
                case 'code':
                    $out .= '<em>' . $title . '</em>. ';
                    if ( $r->journal ) {
                        $out .= esc_html( $r->journal ) . '. ';
                    }
                    if ( $r->version ) {
                        $out .= esc_html( $r->version ) . '. ';
                    }
                    $out .= $link;
                    break;
                default:
                    $out .= '<em>' . $title . '</em>. ' . $link;
            }
            return $out;
        }

        private function fmt_mla(
            stdClass $r,
            string $type,
            string $author,
            string $link
        ) : string {
            $title = esc_html( $r->title );
            $year = esc_html( $r->year );
            $out = '';
            if ( $author !== '' ) {
                $out .= $author . '. ';
            }
            switch ( $type ) {
                case 'journal-article':
                    $out .= '&ldquo;' . $title . '.&rdquo; ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>';
                    }
                    if ( $r->volume ) {
                        $out .= ', vol. ' . esc_html( $r->volume );
                    }
                    if ( $r->issue ) {
                        $out .= ', no. ' . esc_html( $r->issue );
                    }
                    if ( $year ) {
                        $out .= ', ' . $year;
                    }
                    if ( $r->pages ) {
                        $out .= ', pp. ' . esc_html( $r->pages );
                    }
                    $out .= '. ' . $link;
                    break;
                case 'book':
                    $out .= '<em>' . $title . '</em>. ';
                    if ( $r->edition ) {
                        $out .= esc_html( $r->edition ) . ' ed., ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher );
                    }
                    if ( $year ) {
                        $out .= ', ' . $year;
                    }
                    $out .= '. ' . $link;
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'mla' ) . ' ';
                    }
                    break;
                case 'chapter':
                    $out .= '&ldquo;' . $title . '.&rdquo; ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>, ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher );
                    }
                    if ( $year ) {
                        $out .= ', ' . $year;
                    }
                    if ( $r->pages ) {
                        $out .= ', pp. ' . esc_html( $r->pages );
                    }
                    $out .= '. ' . $link;
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'mla' ) . ' ';
                    }
                    break;
                case 'news':
                    $out .= '&ldquo;' . $title . '.&rdquo; ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>';
                    }
                    if ( $year ) {
                        $out .= ', ' . $year;
                    }
                    $out .= '. ' . $link;
                    break;
                case 'report':
                case 'thesis':
                    $out .= '<em>' . $title . '</em>. ';
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . ', ';
                    }
                    if ( $year ) {
                        $out .= $year . '. ';
                    }
                    $out .= $link;
                    break;
                case 'video':
                case 'social':
                case 'wiki':
                case 'code':
                    $out .= '&ldquo;' . $title . '.&rdquo; ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>, ';
                    }
                    if ( $year ) {
                        $out .= $year . ', ';
                    }
                    $out .= $link;
                    break;
                default:
                    $out .= '&ldquo;' . $title . '.&rdquo; ';
                    if ( $year ) {
                        $out .= $year . ', ';
                    }
                    $out .= $link;
            }
            return $out;
        }

        private function fmt_chicago_ad(
            stdClass $r,
            string $type,
            string $author,
            string $link
        ) : string {
            $title = esc_html( $r->title );
            $year = esc_html( $r->year );
            $out = '';
            if ( $author !== '' ) {
                $out .= $author . '. ';
            }
            if ( $year ) {
                $out .= $year . '. ';
            }
            switch ( $type ) {
                case 'journal-article':
                    $out .= '&ldquo;' . $title . '.&rdquo; ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>';
                    }
                    if ( $r->volume ) {
                        $out .= ' ' . esc_html( $r->volume );
                    }
                    if ( $r->issue ) {
                        $out .= ', no. ' . esc_html( $r->issue );
                    }
                    if ( $r->pages ) {
                        $out .= ': ' . esc_html( $r->pages );
                    }
                    $out .= '. ';
                    if ( $r->doi ) {
                        $out .= 'https://doi.org/' . esc_html( $r->doi ) . '. ';
                    }
                    $out .= $link;
                    break;
                case 'book':
                    $out .= '<em>' . $title . '</em>. ';
                    if ( $r->edition ) {
                        $out .= esc_html( $r->edition ) . ' ed. ';
                    }
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . '. ';
                    }
                    $out .= $link;
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'chicago-ad' ) . ' ';
                    }
                    break;
                case 'chapter':
                    $out .= '&ldquo;' . $title . '.&rdquo; In ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>';
                    }
                    if ( $r->pages ) {
                        $out .= ', ' . esc_html( $r->pages );
                    }
                    $out .= '. ';
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . '. ';
                    }
                    $out .= $link;
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'chicago-ad' ) . ' ';
                    }
                    break;
                default:
                    $out .= '&ldquo;' . $title . '.&rdquo; ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>. ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . '. ';
                    }
                    $out .= $link;
            }
            return $out;
        }

        private function fmt_chicago_nb(
            stdClass $r,
            string $type,
            string $author,
            string $link
        ) : string {
            $title = esc_html( $r->title );
            $year = esc_html( $r->year );
            $out = '';
            if ( $author !== '' ) {
                $out .= $author . '. ';
            }
            switch ( $type ) {
                case 'journal-article':
                    $out .= '&ldquo;' . $title . '.&rdquo; ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>';
                    }
                    if ( $r->volume ) {
                        $out .= ' ' . esc_html( $r->volume );
                    }
                    if ( $r->issue ) {
                        $out .= ', no. ' . esc_html( $r->issue );
                    }
                    if ( $year ) {
                        $out .= ' (' . $year . ')';
                    }
                    if ( $r->pages ) {
                        $out .= ': ' . esc_html( $r->pages );
                    }
                    $out .= '. ';
                    if ( $r->doi ) {
                        $out .= 'https://doi.org/' . esc_html( $r->doi ) . '. ';
                    }
                    $out .= $link;
                    break;
                case 'book':
                    $out .= '<em>' . $title . '</em>. ';
                    if ( $r->edition ) {
                        $out .= esc_html( $r->edition ) . ' ed. ';
                    }
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher );
                    }
                    if ( $year ) {
                        $out .= ', ' . $year;
                    }
                    $out .= '. ' . $link;
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'chicago-nb' ) . ' ';
                    }
                    break;
                case 'chapter':
                    $out .= '&ldquo;' . $title . '.&rdquo; In ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>';
                    }
                    if ( $r->pages ) {
                        $out .= ', ' . esc_html( $r->pages );
                    }
                    $out .= '. ';
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher );
                    }
                    if ( $year ) {
                        $out .= ', ' . $year;
                    }
                    $out .= '. ' . $link;
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'chicago-nb' ) . ' ';
                    }
                    break;
                default:
                    $out .= '&ldquo;' . $title . '.&rdquo; ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>. ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . ', ';
                    }
                    if ( $year ) {
                        $out .= $year . '. ';
                    }
                    $out .= $link;
            }
            return $out;
        }

        private function fmt_harvard(
            stdClass $r,
            string $type,
            string $author,
            string $link
        ) : string {
            $title = esc_html( $r->title );
            $year = ( $r->year ? '(' . esc_html( $r->year ) . ')' : '(no date)' );
            $out = '';
            if ( $author !== '' ) {
                $out .= $author . ' ';
            }
            $out .= $year . ' ';
            switch ( $type ) {
                case 'journal-article':
                    $out .= '&lsquo;' . $title . '&rsquo;, ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>';
                    }
                    if ( $r->volume ) {
                        $out .= ', ' . esc_html( $r->volume );
                    }
                    if ( $r->issue ) {
                        $out .= '(' . esc_html( $r->issue ) . ')';
                    }
                    if ( $r->pages ) {
                        $out .= ', pp. ' . esc_html( $r->pages );
                    }
                    $out .= '. ';
                    if ( $r->doi ) {
                        $out .= 'doi: ' . esc_html( $r->doi ) . '. ';
                    }
                    $out .= $link;
                    break;
                case 'book':
                    $out .= '<em>' . $title . '</em>. ';
                    if ( $r->edition ) {
                        $out .= esc_html( $r->edition ) . ' edn. ';
                    }
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . '. ';
                    }
                    $out .= $link;
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'harvard' ) . ' ';
                    }
                    break;
                case 'chapter':
                    $out .= '&lsquo;' . $title . '&rsquo;, in ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>. ';
                    }
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher );
                    }
                    if ( $r->pages ) {
                        $out .= ', pp. ' . esc_html( $r->pages );
                    }
                    $out .= '. ' . $link;
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'harvard' ) . ' ';
                    }
                    break;
                default:
                    $out .= '&lsquo;' . $title . '&rsquo;. ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>. ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . '. ';
                    }
                    $out .= 'Available at: ' . $link;
            }
            return $out;
        }

        private function fmt_ieee(
            stdClass $r,
            string $type,
            string $author,
            string $link
        ) : string {
            $title = esc_html( $r->title );
            $year = esc_html( $r->year );
            $out = '';
            if ( $author !== '' ) {
                $out .= $author . ', ';
            }
            switch ( $type ) {
                case 'journal-article':
                    $out .= '&ldquo;' . $title . ',&rdquo; ';
                    $jrnl = ( ($r->journal_abbrev ?? '') !== '' ? $r->journal_abbrev : $r->journal );
                    if ( $jrnl ) {
                        $out .= '<em>' . esc_html( $jrnl ) . '</em>';
                    }
                    if ( $r->volume ) {
                        $out .= ', vol. ' . esc_html( $r->volume );
                    }
                    if ( $r->issue ) {
                        $out .= ', no. ' . esc_html( $r->issue );
                    }
                    if ( $r->pages ) {
                        $out .= ', pp. ' . esc_html( $r->pages );
                    }
                    if ( $year ) {
                        $out .= ', ' . $year;
                    }
                    $out .= '. ';
                    if ( $r->doi ) {
                        $out .= 'doi: ' . esc_html( $r->doi ) . '. ';
                    }
                    $out .= $link;
                    break;
                case 'book':
                    $out .= '<em>' . $title . '</em>, ';
                    if ( $r->edition ) {
                        $out .= esc_html( $r->edition ) . ' ed. ';
                    }
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher );
                    }
                    if ( $year ) {
                        $out .= ', ' . $year;
                    }
                    $out .= '. ' . $link;
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'ieee' ) . ' ';
                    }
                    break;
                case 'chapter':
                    $out .= '&ldquo;' . $title . ',&rdquo; in ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>. ';
                    }
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher );
                    }
                    if ( $year ) {
                        $out .= ', ' . $year;
                    }
                    if ( $r->pages ) {
                        $out .= ', pp. ' . esc_html( $r->pages );
                    }
                    $out .= '. ' . $link;
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'ieee' ) . ' ';
                    }
                    break;
                case 'video':
                case 'social':
                case 'wiki':
                case 'code':
                    $out .= '&ldquo;' . $title . ',&rdquo; ';
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>. ';
                    }
                    if ( $year ) {
                        $out .= $year . '. ';
                    }
                    $out .= '[Online]. Available: ' . $link;
                    break;
                default:
                    $out .= '&ldquo;' . $title . ',&rdquo; ';
                    if ( $year ) {
                        $out .= $year . '. ';
                    }
                    $out .= '[Online]. Available: ' . $link;
            }
            return $out;
        }

        private function fmt_vancouver(
            stdClass $r,
            string $type,
            string $author,
            string $link
        ) : string {
            $title = esc_html( $r->title );
            $year = esc_html( $r->year );
            $out = '';
            if ( $author !== '' ) {
                $out .= $author . '. ';
            }
            switch ( $type ) {
                case 'journal-article':
                    $out .= $title . '. ';
                    $jrnl = ( ($r->journal_abbrev ?? '') !== '' ? $r->journal_abbrev : $r->journal );
                    if ( $jrnl ) {
                        $out .= esc_html( $jrnl ) . '. ';
                    }
                    $loc = '';
                    if ( $year ) {
                        $loc .= $year;
                    }
                    if ( $r->volume ) {
                        $loc .= ';' . esc_html( $r->volume );
                    }
                    if ( $r->issue ) {
                        $loc .= '(' . esc_html( $r->issue ) . ')';
                    }
                    if ( $r->pages ) {
                        $loc .= ':' . esc_html( $r->pages );
                    }
                    if ( $loc ) {
                        $out .= $loc . '. ';
                    }
                    if ( $r->doi ) {
                        $out .= 'doi:' . esc_html( $r->doi ) . '. ';
                    }
                    $out .= $link;
                    break;
                case 'book':
                    $out .= $title . '. ';
                    if ( $r->edition ) {
                        $out .= esc_html( $r->edition ) . ' ed. ';
                    }
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . '; ';
                    }
                    if ( $year ) {
                        $out .= $year . '. ';
                    }
                    $out .= $link;
                    break;
                case 'chapter':
                    $out .= $title . '. In: ';
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'vancouver' ) . ' ';
                    }
                    if ( $r->journal ) {
                        $out .= esc_html( $r->journal ) . '. ';
                    }
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . '; ';
                    }
                    if ( $year ) {
                        $out .= $year . '.';
                    }
                    if ( $r->pages ) {
                        $out .= ' p. ' . esc_html( $r->pages ) . '.';
                    }
                    $out .= ' ' . $link;
                    break;
                case 'video':
                case 'social':
                case 'wiki':
                case 'code':
                    $out .= $title . '. ';
                    if ( $r->journal ) {
                        $out .= esc_html( $r->journal ) . '. ';
                    }
                    if ( $year ) {
                        $out .= $year . '. ';
                    }
                    $out .= $link;
                    break;
                default:
                    $out .= $title . '. ';
                    if ( $year ) {
                        $out .= $year . '. ';
                    }
                    $out .= $link;
            }
            return $out;
        }

        private function fmt_ama(
            stdClass $r,
            string $type,
            string $author,
            string $link
        ) : string {
            $title = esc_html( $r->title );
            $year = esc_html( $r->year );
            $out = '';
            if ( $author !== '' ) {
                $out .= $author . '. ';
            }
            switch ( $type ) {
                case 'journal-article':
                    $out .= $title . '. ';
                    $jrnl = ( ($r->journal_abbrev ?? '') !== '' ? $r->journal_abbrev : $r->journal );
                    if ( $jrnl ) {
                        $out .= '<em>' . esc_html( $jrnl ) . '</em>. ';
                    }
                    $loc = '';
                    if ( $year ) {
                        $loc .= $year;
                    }
                    if ( $r->volume ) {
                        $loc .= ';' . esc_html( $r->volume );
                    }
                    if ( $r->issue ) {
                        $loc .= '(' . esc_html( $r->issue ) . ')';
                    }
                    if ( $r->pages ) {
                        $loc .= ':' . esc_html( $r->pages );
                    }
                    if ( $loc ) {
                        $out .= $loc . '. ';
                    }
                    if ( $r->doi ) {
                        $out .= 'doi:' . esc_html( $r->doi ) . '. ';
                    }
                    $out .= $link;
                    break;
                case 'book':
                    $out .= '<em>' . $title . '</em>. ';
                    if ( $r->edition ) {
                        $out .= esc_html( $r->edition ) . ' ed. ';
                    }
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . '; ';
                    }
                    if ( $year ) {
                        $out .= $year . '. ';
                    }
                    $out .= $link;
                    break;
                case 'chapter':
                    $out .= $title . '. In: ';
                    if ( $r->editor ) {
                        $out .= $this->editors_phrase( $r->editor, 'ama' ) . ' ';
                    }
                    if ( $r->journal ) {
                        $out .= '<em>' . esc_html( $r->journal ) . '</em>. ';
                    }
                    if ( $r->place ) {
                        $out .= esc_html( $r->place ) . ': ';
                    }
                    if ( $r->publisher ) {
                        $out .= esc_html( $r->publisher ) . '; ';
                    }
                    if ( $year ) {
                        $out .= $year;
                    }
                    if ( $r->pages ) {
                        $out .= ':' . esc_html( $r->pages );
                    }
                    $out .= '. ' . $link;
                    break;
                case 'video':
                case 'social':
                case 'wiki':
                case 'code':
                    $out .= $title . '. ';
                    if ( $r->journal ) {
                        $out .= esc_html( $r->journal ) . '. ';
                    }
                    if ( $year ) {
                        $out .= $year . '. ';
                    }
                    $out .= $link;
                    break;
                default:
                    $out .= $title . '. ';
                    if ( $year ) {
                        $out .= $year . '. ';
                    }
                    $out .= $link;
            }
            return $out;
        }

    }

    CiteKit_Manager::instance();
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-blocks.php';
    new CiteKit_Blocks(CiteKit_Manager::instance(), plugin_dir_url( __FILE__ ), plugin_dir_path( __FILE__ ));
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-lookup.php';
    new CiteKit_Lookup();
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-reference-schema.php';
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-interop.php';
    new CiteKit_Interop(CiteKit_Manager::instance());
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-glossary-schema.php';
    CiteKit_Glossary_Schema::instance();
    // carry @fs_premium_only, so Freemius stripped the file from the free build
    if ( is_admin() ) {
        // file_exists first: this file used to be listed in the @fs_premium_only
        $ck_glossary_admin = plugin_dir_path( __FILE__ ) . 'includes/class-citekit-glossary-admin.php';
        if ( file_exists( $ck_glossary_admin ) ) {
            require_once $ck_glossary_admin;
            CiteKit_Glossary_Admin::instance();
        }
    }
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-cite-ingest.php';
    new CiteKit_Cite_Ingest(CiteKit_Manager::instance());
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-extension.php';
    new CiteKit_Extension(CiteKit_Manager::instance());
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-glossary.php';
    CiteKit_Glossary::instance();
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-glossary-pages.php';
    CiteKit_Glossary_Pages::instance();
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-glossary-seo.php';
    CiteKit_Glossary_SEO::instance();
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-citekit-glossary-links.php';
    CiteKit_Glossary_Links::instance();
}