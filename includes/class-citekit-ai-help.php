<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Optional external help. Only fixed, non-sensitive diagnostic text is exported. */
final class CiteKit_AI_Help {
    public static function topics(): array {
        return [
            'reference' => 'A reference could not be created, filled in or updated, or conflicts with an existing reference.',
            'contributor' => 'Ambiguous contributor: CiteKit needs to distinguish a person from an organization. For a [cite] shortcode use author_type="organization" for an organization or Family, Given for a person. Explain why and show corrected examples.',
            'syntax' => 'A CiteKit dollar command could not be converted and was left as typed. Explain how to check command syntax, IDs, enabled modules and permissions.',
            'lookup' => 'Source lookup or search failed. Explain how to check identifiers, connectivity and manual entry.',
            'library' => 'A Reference Library operation failed. Explain how to diagnose saving, loading, link checks or library permissions.',
            'import' => 'A reference import or export operation failed. Explain how to check supported formats and data validation.',
            'sync' => 'CiteKit Web Sync could not connect or synchronize. Explain possible connection and permission issues without requesting credentials.',
            'glossary' => 'Glossary synchronization failed. Explain how to check the source format, publication/access settings and synchronization status.',
            'https' => 'The WordPress site is not using HTTPS. CiteKit publishing keys require a secure connection. Explain how to resolve this safely.',
            'style' => 'An extended citation style or Citator connection operation failed. Explain how to check style availability and connection settings.',
            'affiliate' => 'The affiliate User ID is invalid. CiteKit expects the numeric User ID from an approved account, not the Affiliate ID. Explain the difference.',
            'citebox' => 'CiteBox could not save or update a reference. Explain how to check reference IDs, validation and permissions.',
        ];
    }
    public static function topic( string $area, string $message = '' ): string {
        // Never send the raw notice: it can contain private reference data or service errors.
        return stripos( $message, 'Ambiguous contributor' ) !== false ? 'contributor' : $area;
    }
    public static function url( string $area, string $message = '' ): string {
        $topics = self::topics();
        $topic = $topics[ self::topic( $area, $message ) ] ?? 'A CiteKit operation failed.';
        $prompt = 'Help me troubleshoot CiteKit Reference Manager for WordPress, version ' . CiteKit_Manager::VERSION . '. Diagnostic: ' . $topic . ' Use the official documentation at https://citekit.com/docs/reference-manager-for-wordpress/ and the shortcode reference at https://citekit.com/wordpress-shortcode-reference-sheet/ as authoritative sources. Explain the likely cause, provide safe step-by-step fixes and a ready-to-paste example where appropriate. Link to relevant documentation. If more details are needed, ask me to share only a redacted error message. Do not invent unsupported features.';
        return 'https://chatgpt.com/?q=' . rawurlencode( $prompt );
    }
    public static function label(): string {
        return __( 'ⓘ Explain this error with AI', 'citation-reference-manager' );
    }
    public static function link( string $area, string $message = '' ): string {
        return '<a class="ck-ai-error-help" href="' . esc_url( self::url( $area, $message ) ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr__( 'Open ChatGPT in a new tab with a general diagnostic prompt; no private notice text is included.', 'citation-reference-manager' ) . '">' . esc_html( self::label() ) . '</a>';
    }
    public static function enqueue(): void {
        $file = dirname( __DIR__ ) . '/assets/js/ai-error-help.js';
        wp_enqueue_script( 'citekit-ai-error-help', plugins_url( 'assets/js/ai-error-help.js', dirname( __DIR__ ) . '/citation-reference-manager.php' ), [], filemtime( $file ), false );
        $urls = [];
        foreach ( self::topics() as $key => $topic ) { $urls[$key] = self::url( $key ); }
        wp_localize_script( 'citekit-ai-error-help', 'citekitAIHelpConfig', [ 'urls' => $urls, 'label' => self::label(), 'hint' => __( 'Open ChatGPT with a general diagnostic prompt, not private notice text.', 'citation-reference-manager' ) ] );
    }
}
