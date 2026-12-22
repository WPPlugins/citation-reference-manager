<?php
defined( 'ABSPATH' ) || exit;

// Keep the SDK's authenticated application, nonce, consent and status refresh intact.
if ( ! is_admin() ) { return; }
( static function ( $fs ) {
    $parent = 'citekit-library';
    $key = static function () { return 'ck_rm_partner_' . get_current_user_id(); };
    add_action( 'admin_menu', static function () use ( $fs, $parent ) {
        global $submenu;
        if ( empty( $submenu[ $parent ] ) ) { return; }
        $slug = wp_parse_url( $fs->_get_admin_page_url( 'affiliation' ), PHP_URL_QUERY );
        parse_str( (string) $slug, $args );
        foreach ( $submenu[ $parent ] as $index => $row ) {
            if ( ! empty( $args['page'] ) && $row[2] === $args['page'] ) {
                $submenu[ $parent ][ $index ][0] = 'Affiliate Program';
            }
        }
    }, PHP_INT_MAX );

    // Only the same administrator and connected account can use this short-lived suggestion.
    add_filter( 'ck_rm_partner_prefill', static function ( $saved ) use ( $fs, $key ) {
        if ( '' !== (string) $saved || ! current_user_can( 'manage_options' ) ) { return $saved; }
        $uid = get_transient( $key() );
        if ( ! $uid ) { return $saved; }
        $user = $fs->get_user();
        $data = $fs->get_affiliate_application_data();
        return ( $user && (string) $user->id === $uid && 'active' === ( $data['status'] ?? '' ) ) ? $uid : $saved;
    } );
    add_filter( 'pre_update_option_citekit_badge_affiliate_url', static function ( $value ) use ( $key ) {
        delete_transient( $key() );
        return $value;
    } );

    $fs->add_filter( '/forms/affiliation.php', static function ( $html ) use ( $fs, $key ) {
        if ( ! current_user_can( 'manage_options' ) ) { return ''; }
        $html = str_replace(
            '<label class="input-label">How will you promote us?</label>',
            '<label class="input-label" for="promotion_method_description">How will you promote CiteKit?</label>',
            $html
        );
        $html = str_replace(
            array( ' Log in to your affiliate area at: <a href="https://users.freemius.com/login"', '>https://users.freemius.com/login</a>' ),
            array( ' <a href="https://users.freemius.com/login"', '>Affiliate login</a>' ),
            $html
        );
        $html = preg_replace(
            '~<label for="legal_consent_checkbox">.*?</label>~s',
            '<label for="legal_consent_checkbox">I agree to the <a href="https://citekit.com/affiliate-program/terms/" target="_blank" rel="noopener noreferrer">CiteKit Affiliate Program Terms</a>.</label>',
            $html, 1
        ) ?? $html;
        $affiliate = $fs->get_affiliate();
        $data = $fs->get_affiliate_application_data();
        $status = $affiliate->status ?? ( empty( $data ) ? 'new' : 'unknown' );
        $titles = array( 'new'=>'Join the affiliate program', 'pending'=>'Under review', 'active'=>'Approved',
            'rejected'=>'Application declined', 'blocked'=>'Account blocked', 'suspended'=>'Account suspended' );
        $user = $fs->get_user();
        // Freemius retrieved this record through the current user scope. Never use affiliate->id.
        $uid = (string) ( $user->id ?? '' );
        $verified = 'active' === $status && 'active' === ( $data['status'] ?? '' )
            && preg_match( '/^[1-9][0-9]{0,19}$/D', $uid )
            && ( ! isset( $affiliate->user_id ) || (string) $affiliate->user_id === $uid );
        if ( $verified ) { set_transient( $key(), $uid, 30 * MINUTE_IN_SECONDS ); }
        else { delete_transient( $key() ); }
        $prefix = 'https://citekit.com/recommend/bibliography-generator/';
        $link = $verified ? $prefix . $uid . '/' : '';
        $settings = admin_url( 'admin.php?page=citekit-settings' );
        $refresh = $fs->_get_admin_page_url( 'affiliation' );
        ob_start();
        ?>
<style>
.ck-program{--red:#7b1e2b;--line:#e3e4e6;margin:0 !important;background:white;color:#14203a;border:1px solid var(--line);font:14px/1.6 system-ui,sans-serif}
.ck-program *{box-sizing:border-box}.ck-program a{color:var(--red)}
.ck-program .ck-row{display:flex;align-items:center;justify-content:space-between;gap:24px;padding:20px 3%;border-bottom:1px solid var(--line);flex-wrap:wrap}

.ck-program .ck-masthead {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin: 0;
  padding: 14px 24px;
  background: #fff;
  border-bottom: 1px solid #e3e4e6;
}
.ck-program .ck-mast-id { display: flex; align-items: center; gap: 12px; }
.ck-program .ck-mast-logo { width: 24px; height: 24px; color: #000; display: flex; flex: 0 0 24px; }
.ck-program .ck-mast-logo svg { width: 24px; height: 24px; display: block; }
.ck-program .ck-mast-name { font-family: Spectral, Georgia, "Times New Roman", serif; font-size: 18px; font-weight: 600; color: #1d2327; line-height: 1; }
.ck-program .ck-mast-name small { display: block; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", sans-serif; font-size: 10.5px; font-weight: 500; letter-spacing: .14em; text-transform: uppercase; color: #50575e; margin-top: 4px; }
.ck-program .ck-mast-tag { font-family: "JetBrains Mono", ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 10.5px; letter-spacing: .08em; text-transform: uppercase; color: #7b1e2b; background: #f6f1f1; border: 1px solid #e6dcdc; border-radius: 11px; padding: 5px 12px; white-space: nowrap; }
.ck-program .ck-masthead{line-height:1.4;color:#1d2327;}.ck-program em{color:var(--red)}
.ck-program h1,.ck-program h2{font:normal 28px/1.2 Georgia;color:#14203a;margin:0;padding:0}
.ck-program h1{font-size:38px}.ck-program .ck-hero{padding-block:32px}
.ck-program .ck-metrics{display:flex;background:#fbfbfc;border:1px solid var(--line);border-radius:7px;padding:15px 0}
.ck-metrics div{text-align:center;padding:0 15px;font-size:12px}.ck-metrics div+div{border-left:1px solid var(--line)}
.ck-metrics b{display:block;color:var(--red);font:26px Georgia;margin-bottom:5px}
.ck-program .ck-cols{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);gap:4%;padding:30px 3%;align-items:start}
.ck-program aside{padding:24px;border:1px solid var(--line);background:#fbfbfc;border-radius:7px}
.ck-program p{font-size:14px;line-height:1.6;color:#50575e}
.ck-program aside h2{font-size:23px}.ck-program hr{margin:22px 0}
.ck-program .ck-output{display:block;overflow-wrap:anywhere;background:#fff;border:1px solid #ccc;padding:10px;margin:10px 0;font:13px/1.6 monospace}
.ck-program #fs_affiliation_content_wrapper,.ck-program #poststuff,.ck-program #poststuff .inside,.ck-program #poststuff .postbox{margin:0;padding:0;border:none;box-shadow:none;min-width:0;width:100%;background:transparent}
.ck-program #fs_affiliation_content_wrapper #application_messages_container,.ck-program #fs_affiliation_content_wrapper .entry-content>h3,.ck-program #fs_affiliation_content_wrapper .entry-content>ul{display:none}
.ck-program #fs_affiliation_content_wrapper label,.ck-program #fs_affiliation_content_wrapper p:not(.description){font-size:14px!important;line-height:1.6!important}
.ck-program input[type=text],.ck-program textarea{width:100%;max-width:100%;padding:7px 10px}
.ck-program #submit_button,.ck-program #apply_button,.ck-program .ck-copy{background:var(--red);border-color:var(--red);color:white;padding:5px 16px;height:auto;font-size:14px;border-radius:5px}
@media(max-width:900px){.ck-program .ck-cols{display:block}.ck-program aside{margin-top:22px}.ck-program .ck-metrics div{padding:0 7px}.ck-program .ck-metrics b{font-size:20px}}
.ck-program .ck-status-heading{display:flex;align-items:center;gap:10px}
.ck-program .ck-refresh{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;flex:none;text-decoration:none;border-radius:50%}
.ck-program .ck-refresh:hover,.ck-program .ck-refresh:focus-visible{background:#f6f1f1;color:#5c1620}
.ck-program .ck-refresh:focus-visible{outline:2px solid currentColor;outline-offset:2px}
</style>
<div class="ck-program">
<?php CiteKit_Manager::masthead(); ?>
<div class="ck-row ck-hero"><div><h1>Publish, promote, <em>earn.</em></h1><p>Earn when readers buy CiteKit through your referral link.</p></div>
<div class="ck-metrics"><div><b>25%</b>Standard rate</div><div><b>60 days</b>Referral window</div><div><b>$100</b>Minimum payout</div></div></div>
<div class="ck-cols"><section><div class="ck-status-heading"><h2><?php echo esc_html( $titles[ $status ] ?? 'Status unavailable' ); ?></h2>
<a class="ck-refresh" href="<?php echo esc_url( $refresh ); ?>" title="Refresh status" aria-label="Refresh status"><span class="dashicons dashicons-update" aria-hidden="true"></span></a></div>
<?php if ( 'new' === $status ) : ?>
<p>Free to join. No paid license required. Freemius processes your application and may ask you to verify your email.</p>
<?php elseif ( 'pending' === $status ) : ?>
<p>We’ll email you a decision. Refresh this page to check your application.</p>
<?php elseif ( 'unknown' === $status ) : ?>
<p>We could not confirm your application status. Refresh before applying again.</p>
<?php elseif ( 'active' === $status && ! $verified ) : ?>
<p>We could not confirm the ID. Check Earn in your account before using a referral link.</p>
<?php endif; ?>
<?php if ( 'unknown' !== $status ) { echo $html; } // Native SDK markup, including its AJAX handler. ?>
</section>
<aside><h2><?php echo $verified ? 'Your referral link' : 'Already approved?'; ?></h2>
<?php if ( $verified ) : ?>
<p>ID <strong><?php echo esc_html( $uid ); ?></strong></p>
<output class="ck-output"><?php echo esc_html( $link ); ?></output>
<button type="button" class="button ck-copy">Copy link</button> <span role="status" class="ck-feedback"></span>
<p><a href="<?php echo esc_url( $settings ); ?>">Open Settings →</a> Review and save your ID there. An existing ID stays unchanged.</p>
<?php else : ?>
<p>Open <strong>Earn</strong> in your account. The last number in the referral link is your User ID. Your Affiliate ID is a separate number.</p>
<label> User ID (optional)<input class="ck-manual" type="text" inputmode="numeric" maxlength="20" autocomplete="off"></label>
<output class="ck-output" aria-live="polite">https://citekit.com/</output>
<button type="button" class="button ck-copy">Copy link</button> <span role="status" class="ck-feedback"></span>
<p>Preview only. Leave blank for a direct link to CiteKit. Save your approved ID in <a href="<?php echo esc_url( $settings ); ?>">Settings</a>.</p>
<?php endif; ?>
<a href="https://customers.freemius.com/" target="_blank" rel="noopener noreferrer">Manage your account ↗</a>
<hr><h2>How earnings work</h2><p>Earn 25% on eligible initial purchases within 60 days of a referral. Higher rates may apply based on performance.</p>
<p>A $129 annual license earns $32.25 at the standard rate.</p><p>Payments go out monthly via PayPal when your approved balance reaches $100. Refunds may reverse commissions.</p>
<a href="https://citekit.com/affiliate-program/terms/" target="_blank" rel="noopener noreferrer">View affiliate terms ↗</a></aside></div></div>
<script>
jQuery(function($){
 const page=document.querySelector('.ck-program');
 if(!page)return;
 const find=s=>page.querySelector(s), input=find('.ck-manual'), out=find('.ck-output'), copy=find('.ck-copy'), note=find('.ck-feedback');
 if(input)input.oninput=()=>{
   const id=input.value.trim();
   copy.disabled=!!id&&!/^[1-9][0-9]{0,19}$/.test(id);
   out.textContent=copy.disabled?'Enter a positive numeric User ID.':id?<?php echo wp_json_encode( $prefix ); ?>+id+'/':'https://citekit.com/';
   note.textContent='';
 };
 copy.onclick=async()=>{
   try{await navigator.clipboard.writeText(out.textContent);note.textContent='Copied';}
   catch(e){const range=document.createRange();range.selectNodeContents(out);const sel=window.getSelection();sel.removeAllRanges();sel.addRange(range);note.textContent='Link selected. Use Copy.';}
 };
 // The SDK listens for typing, but its prefilled domain never fires an input event.
 const domain=find('#domain'), add=find('#add_domain'), extras=find('#extra_domains_container');
 if(domain && add && extras && !domain.readOnly && find('#apply_button')){
   const syncDomains=()=>{
     const incomplete=[domain,...extras.querySelectorAll('input.domain')].some(field=>!field.value.trim());
     add.classList.toggle('disabled',incomplete);
     add.setAttribute('aria-disabled',String(incomplete));
   };
   $(page).on('input change', 'input.domain',syncDomains)
     .on('click','#add_domain,.remove-domain',syncDomains);
   new MutationObserver(syncDomains).observe(extras,{childList:true,subtree:true});
   syncDomains();
 }
 if(find('#apply_button'))$(find('#apply_button')).trigger('click');
});
</script>
        <?php
        return ob_get_clean();
    } );
} )( crm_fs() );
