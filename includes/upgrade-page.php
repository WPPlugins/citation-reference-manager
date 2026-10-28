<?php

defined( 'ABSPATH' ) || exit;

$crm_plan_id  = '61691';
$crm_upgrade  = function_exists( 'crm_fs' ) ? crm_fs()->get_upgrade_url() : '#';
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<style>
#ck-crm-up{
  --panel:#FFFFFF; --wash:#F4F6F9;
  --ink:#14203A; --ink-soft:#454F68; --muted:#868EA2;
  --line:#E4E7EF; --line-strong:#CFD4E0;
  --brand:#0F5E56; --brand-700:#0A443E; --brand-tint:#E6F1EE;
  margin:0; margin-left:-20px; padding:0; max-width:100%; background:var(--panel); color:var(--ink);
  font-family:"Inter",system-ui,sans-serif; font-size:14px; line-height:1.45; -webkit-font-smoothing:antialiased;
}
#ck-crm-up *{box-sizing:border-box;}
#ck-crm-up .mono{font-family:"JetBrains Mono",ui-monospace,monospace;}
#ck-crm-up h1,#ck-crm-up h2,#ck-crm-up h3{font-family:"Spectral",Georgia,serif;font-weight:500;margin:0;padding:0;letter-spacing:-.008em;}

#ck-crm-up .masthead{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:15px 40px;border-bottom:1px solid var(--ink);}
#ck-crm-up .mast-id{display:flex;align-items:center;gap:12px;}
#ck-crm-up .mast-logo{width:34px;height:34px;color:var(--brand);display:flex;}
#ck-crm-up .mast-logo svg{width:34px;height:34px;display:block;}
#ck-crm-up .mast-name{font-family:"Spectral",serif;font-size:18px;font-weight:600;line-height:1;}
#ck-crm-up .mast-name small{display:block;font-family:"Inter",sans-serif;font-size:10.5px;font-weight:500;letter-spacing:.14em;text-transform:uppercase;color:var(--muted);margin-top:4px;}
#ck-crm-up .mast-plan{font-family:"JetBrains Mono",monospace;font-size:10px;letter-spacing:.12em;color:var(--ink-soft);border:1px solid var(--line-strong);padding:6px 11px;}

#ck-crm-up .band{padding:34px 40px;border-bottom:1px solid var(--line);display:grid;grid-template-columns:1.06fr .94fr;gap:44px;align-items:center;}
#ck-crm-up .band h1{font-size:37px;line-height:1.07;letter-spacing:-.02em;}
#ck-crm-up .band h1 .em{font-style:italic;color:var(--brand);}
#ck-crm-up .band .desc{margin:15px 0 0;font-size:14.5px;line-height:1.6;color:var(--ink-soft);max-width:54ch;}
#ck-crm-up .band-text{min-width:0;}
#ck-crm-up .band-spec{min-width:0;}

#ck-crm-up .body{display:grid;grid-template-columns:1.08fr .92fr;}
#ck-crm-up .main-cell{padding:32px 42px 36px 40px;border-right:1px solid var(--line);}

#ck-crm-up .spec{border:1px solid var(--line-strong);background:var(--panel);box-shadow:0 22px 46px -30px rgba(20,32,58,.5);}
#ck-crm-up .spec-top{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 18px;border-bottom:1px solid var(--line);}
#ck-crm-up .spec-ttl{font-family:"Spectral",serif;font-size:15px;font-weight:600;}
#ck-crm-up .spec-tabs{display:flex;gap:2px;background:var(--wash);border:1px solid var(--line);border-radius:8px;padding:3px;}
#ck-crm-up .spec-tabs button{font-family:"JetBrains Mono",monospace;font-size:11px;letter-spacing:.02em;color:var(--ink-soft);background:transparent;border:0;border-radius:6px;padding:5px 11px;cursor:pointer;}
#ck-crm-up .spec-tabs button[aria-selected="true"]{background:var(--brand);color:#fff;}
#ck-crm-up .spec-body{padding:16px 18px 4px;}
#ck-crm-up .ref{display:grid;grid-template-columns:20px 1fr;gap:11px;padding:11px 0 13px;border-bottom:1px solid var(--line);}
#ck-crm-up .ref:last-child{border-bottom:0;}
#ck-crm-up .ref .n{font-family:"JetBrains Mono",monospace;font-size:12px;color:var(--brand);padding-top:1px;}
#ck-crm-up .ref .t{font-size:13px;line-height:1.62;color:var(--ink);}
#ck-crm-up .ref .t .j{font-style:italic;}
#ck-crm-up .ref .t .doi{color:var(--muted);}
#ck-crm-up .spec-foot{display:flex;align-items:center;gap:9px;padding:12px 18px;border-top:1px solid var(--line);background:var(--wash);font-size:12px;color:var(--ink-soft);}
#ck-crm-up .spec-foot .dot{width:6px;height:6px;border-radius:50%;background:var(--brand);flex:0 0 6px;}

#ck-crm-up .feat-title{font-family:"Spectral",Georgia,serif;font-size:20px;font-weight:600;color:var(--ink);margin:0 0 20px;letter-spacing:-.01em;}
#ck-crm-up .features{list-style:none;margin:0;padding:0;}
#ck-crm-up .features li{display:grid;grid-template-columns:40px 1fr;gap:14px;padding:17px 0;border-bottom:1px solid var(--line);}
#ck-crm-up .features li:last-child{border-bottom:0;}
#ck-crm-up .features .fn{font-family:"JetBrains Mono",ui-monospace,monospace;font-size:13.5px;font-weight:500;color:var(--brand);padding-top:4px;}
#ck-crm-up .features h3{font-size:16px;font-weight:600;}
#ck-crm-up .features p{margin:4px 0 0;font-size:13px;color:var(--ink-soft);line-height:1.55;}
#ck-crm-up .features code{font-family:"JetBrains Mono",monospace;font-size:12px;background:var(--wash);padding:1px 4px;border:1px solid var(--line);}

#ck-crm-up .price-cell{padding:32px 40px 36px 42px;}
#ck-crm-up .price-h h2{font-size:22px;}
#ck-crm-up .price-h p{margin:6px 0 0;font-size:12.5px;color:var(--muted);letter-spacing:.01em;}
#ck-crm-up .tiers{margin-top:22px;display:flex;flex-direction:column;gap:10px;}
#ck-crm-up .tier{display:flex;align-items:center;gap:14px;width:100%;text-align:left;cursor:pointer;background:var(--panel);border:1px solid var(--line);border-radius:11px;padding:15px 17px;transition:border-color .14s,background .14s,box-shadow .14s;}
#ck-crm-up .tier:hover{border-color:var(--line-strong);}
#ck-crm-up .tier .radio{width:18px;height:18px;border:1.5px solid var(--line-strong);border-radius:50%;position:relative;flex:0 0 18px;}
#ck-crm-up .tier .tb{flex:1;}
#ck-crm-up .tier .tn{font-weight:600;font-size:15px;display:flex;align-items:center;gap:9px;}
#ck-crm-up .tier .ts{font-size:12px;color:var(--muted);margin-top:2px;}
#ck-crm-up .tier .tp{font-family:"Spectral",serif;font-size:22px;letter-spacing:-.01em;}
#ck-crm-up .tier .pop{font-family:"JetBrains Mono",monospace;font-size:8.5px;letter-spacing:.07em;color:var(--brand);border:1px solid var(--brand);border-radius:4px;padding:2px 6px;font-weight:500;}
#ck-crm-up .tier[aria-checked="true"]{border-color:var(--brand);background:var(--brand-tint);box-shadow:inset 0 0 0 1px var(--brand);}
#ck-crm-up .tier[aria-checked="true"] .radio{border-color:var(--brand);}
#ck-crm-up .tier[aria-checked="true"] .radio::after{content:"";position:absolute;inset:3.5px;border-radius:50%;background:var(--brand);}
#ck-crm-up .tier[aria-checked="true"] .tn{color:var(--brand-700);}
#ck-crm-up .checkout{margin-top:24px;padding-top:22px;border-top:1px solid var(--line);}
#ck-crm-up .total{display:flex;align-items:baseline;justify-content:space-between;margin-bottom:18px;}
#ck-crm-up .total .lab{font-size:13px;color:var(--ink-soft);}
#ck-crm-up .total .amt{font-family:"Spectral",serif;font-size:38px;line-height:1;letter-spacing:-.02em;}
#ck-crm-up .total .amt small{font-family:"Inter",sans-serif;font-size:13px;color:var(--muted);margin-left:6px;}
#ck-crm-up .buy{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;cursor:pointer;font-family:"Inter",sans-serif;font-weight:600;font-size:15px;color:#fff;background:var(--brand);border:1px solid var(--brand-700);border-radius:10px;padding:15px;transition:background .14s;}
#ck-crm-up .buy:hover{background:var(--brand-700);}
#ck-crm-up .buy svg{width:16px;height:16px;}
#ck-crm-up .fine{margin:13px 0 0;font-size:11.5px;color:var(--muted);text-align:center;line-height:1.5;}

#ck-crm-up .foot{border-top:1px solid var(--line);padding:19px 40px;display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap;}
#ck-crm-up .foot-links{display:flex;gap:28px;}
#ck-crm-up .foot-links a{color:var(--ink-soft);text-decoration:none;font-size:13px;}
#ck-crm-up .foot-links a:hover{color:var(--brand);}
#ck-crm-up .foot-meta{font-family:"JetBrains Mono",monospace;font-size:11px;letter-spacing:.05em;color:var(--muted);}

@media (max-width:940px){
  #ck-crm-up .band{grid-template-columns:1fr;gap:26px;}
  #ck-crm-up .body{grid-template-columns:1fr;}
  #ck-crm-up .main-cell{border-right:0;border-bottom:1px solid var(--line);}
  #ck-crm-up .band h1{font-size:30px;}
}
</style>

<div id="ck-crm-up">

  <header class="masthead">
    <div class="mast-id">
      <span class="mast-logo" aria-hidden="true">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400" width="34" height="34" role="img" aria-label="CiteKit">
          <path fill="currentColor" d="M34 34 H122 C127 34 130 37 130 42 V46 C130 51 127 54 122 54 H84 C78 54 74 58 74 64 V332 C74 338 78 342 84 342 H122 C127 342 130 345 130 350 V354 C130 359 127 362 122 362 H34 C29 362 26 359 26 354 V42 C26 37 29 34 34 34 Z"/>
          <path fill="currentColor" d="M253 105 L246 107 L239 113 L233 113 L220 107 L204 104 L174 107 L163 111 L146 121 L136 130 L126 143 L118 159 L112 181 L111 202 L114 224 L119 239 L128 255 L142 270 L162 282 L184 288 L217 288 L235 283 L253 273 L268 256 L273 243 L273 233 L266 230 L261 234 L254 246 L246 254 L236 260 L221 264 L210 264 L190 258 L175 245 L169 236 L163 221 L159 197 L160 170 L167 146 L173 136 L181 128 L195 121 L210 120 L229 126 L245 141 L258 164 L264 166 L269 164 L272 160 L272 156 L258 110 Z"/>
          <path fill="currentColor" d="M366 34 H278 C273 34 270 37 270 42 V46 C270 51 273 54 278 54 H316 C322 54 326 58 326 64 V332 C326 338 322 342 316 342 H278 C273 342 270 345 270 350 V354 C270 359 273 362 278 362 H366 C371 362 374 359 374 354 V42 C374 37 371 34 366 34 Z"/>
        </svg>
      </span>
      <div class="mast-name">CiteKit<small>Reference Manager</small></div>
    </div>
    <span class="mast-plan">FREE PLAN</span>
  </header>

  <section class="band">
    <div class="band-text">
      <h1>Do more with your <span class="em">references</span>.</h1>
      <p class="desc">With CiteKit Premium, you can build custom citation styles, edit references site-wide, search your library without leaving the editor, support custom content types, create richer footnotes, and publish structured citation metadata.</p>
    </div>
    <div class="band-spec">
      <div class="spec">
        <div class="spec-top">
          <span class="spec-ttl">Bibliography</span>
          <div class="spec-tabs" role="tablist" id="crmStyleTabs">
            <button role="tab" aria-selected="true"  data-style="apa">APA</button>
            <button role="tab" aria-selected="false" data-style="mla">MLA</button>
            <button role="tab" aria-selected="false" data-style="chi">Chicago</button>
          </div>
        </div>
        <div class="spec-body" id="crmRefList">
          <div class="ref"><span class="n">1</span><span class="t" data-ref="1"></span></div>
          <div class="ref"><span class="n">2</span><span class="t" data-ref="2"></span></div>
        </div>
        <div class="spec-foot"><span class="dot"></span> Switch styles across your whole site &mdash; or design your own.</div>
      </div>
    </div>
  </section>

  <div class="body">
    <div class="main-cell">

      <h2 class="feat-title">CiteKit Premium for serious publishers</h2>
      <ul class="features">
        <li><span class="fn">[1]</span><div><h3>Custom Citation Style Builder</h3><p>Build your own in-text and bibliography formats &mdash; author order, punctuation, italics, separators &mdash; with a live preview. Apply it site-wide, to one post type, or to a single post.</p></div></li>
        <li><span class="fn">[2]</span><div><h3>Multi-style switching</h3><p>Give any post its own citation style &mdash; APA on one article, MLA on another &mdash; instead of one style for the whole site. Set it in the post editor or on the bibliography.</p></div></li>
        <li><span class="fn">[3]</span><div><h3>Global citation editing</h3><p>Edit a reference straight from your Reference Library and the change propagates to every post that cites it &mdash; fix an author, title, or URL in one place, without opening a single post.</p></div></li>
        <li><span class="fn">[4]</span><div><h3>In-post reference search</h3><p>Search your Reference Library and insert a predefined reference right from the post editor &mdash; pick from sources you&rsquo;ve already added instead of re-entering them.</p></div></li>
        <li><span class="fn">[5]</span><div><h3>Custom post type support</h3><p>Use CiteKit on all posts, pages, and custom post types &mdash; products, reviews, docs, courses, or your own &mdash; and apply a custom-built citation style per post.</p></div></li>
        <li><span class="fn">[6]</span><div><h3>Citation metadata</h3><p>Output <code>schema.org</code> / JSON-LD data for every cited source, so search engines and reference tools can read, verify, and credit them &mdash; structured data that helps your SEO.</p></div></li>
        <li><span class="fn">[7]</span><div><h3>Rich footnotes &amp; tooltips</h3><p>A native rich footnote and tooltip editor &mdash; add formatting, links, lists, images, alt text, and captions directly in WordPress, without writing custom markup.</p></div></li>
      </ul>

    </div>

    <div class="price-cell">
      <div class="price-h">
        <h2>Choose your license</h2>
        <p>Billed yearly &middot; updates &amp; support included</p>
      </div>
      <div class="tiers" id="crmTiers">
        <button type="button" class="tier" role="radio" aria-checked="true"  data-licenses="1"   data-price="129"><span class="radio"></span><span class="tb"><span class="tn">Single site</span><span class="ts">One production install</span></span><span class="tp">$129</span></button>
        <button type="button" class="tier" role="radio" aria-checked="false" data-licenses="10"  data-price="229"><span class="radio"></span><span class="tb"><span class="tn">10 sites <span class="pop">POPULAR</span></span><span class="ts">Freelancers &amp; studios</span></span><span class="tp">$229</span></button>
        <button type="button" class="tier" role="radio" aria-checked="false" data-licenses="50"  data-price="449"><span class="radio"></span><span class="tb"><span class="tn">50 sites</span><span class="ts">Agencies &amp; publishers</span></span><span class="tp">$449</span></button>
        <button type="button" class="tier" role="radio" aria-checked="false" data-licenses="100" data-price="599"><span class="radio"></span><span class="tb"><span class="tn">100 sites</span><span class="ts">Networks &amp; large agencies</span></span><span class="tp">$599</span></button>
      </div>
      <div class="checkout">
        <div class="total"><span class="lab">Total</span><span class="amt" id="crmAmt">$129<small>/ year</small></span></div>
        <button class="buy" type="button" id="crmBuy">Get Premium
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </button>
        <p class="fine">14-day money-back guarantee &middot; secure checkout via Freemius</p>
      </div>
    </div>
  </div>

  <footer class="foot">
    <nav class="foot-links"><a href="https://citekit.com/docs/">Docs</a><a href="https://citekit.com/changelog/">Changelog</a><a href="https://citekit.com/support/">Support</a></nav>
    <div class="foot-meta">citekit.com &middot; Reference Manager</div>
  </footer>

</div>

<script>
(function(){
  var REFS = {
    apa: {
      1: 'Hale, R. (2025). Reading the citation graph. <span class="j">Journal of Open Science, 12</span>(3), 44&ndash;52. <span class="doi">https://doi.org/10.1000/jos.2025.0344</span>',
      2: 'Okafor, N., &amp; Lindqvist, M. (2024). Structured references for the web. <span class="j">Web Publishing Review, 8</span>(1), 3&ndash;19.'
    },
    mla: {
      1: 'Hale, Rowan. &ldquo;Reading the Citation Graph.&rdquo; <span class="j">Journal of Open Science</span>, vol. 12, no. 3, 2025, pp. 44&ndash;52.',
      2: 'Okafor, Ngozi, and Mikael Lindqvist. &ldquo;Structured References for the Web.&rdquo; <span class="j">Web Publishing Review</span>, vol. 8, no. 1, 2024, pp. 3&ndash;19.'
    },
    chi: {
      1: 'Hale, Rowan. 2025. &ldquo;Reading the Citation Graph.&rdquo; <span class="j">Journal of Open Science</span> 12 (3): 44&ndash;52.',
      2: 'Okafor, Ngozi, and Mikael Lindqvist. 2024. &ldquo;Structured References for the Web.&rdquo; <span class="j">Web Publishing Review</span> 8 (1): 3&ndash;19.'
    }
  };
  function paint(style){
    var els = document.querySelectorAll('#crmRefList .t');
    for (var i=0;i<els.length;i++){ els[i].innerHTML = REFS[style][els[i].getAttribute('data-ref')]; }
  }
  var tabs = document.querySelectorAll('#crmStyleTabs button');
  for (var i=0;i<tabs.length;i++){
    tabs[i].addEventListener('click', (function(b){ return function(){
      for (var j=0;j<tabs.length;j++){ tabs[j].setAttribute('aria-selected', tabs[j]===b?'true':'false'); }
      paint(b.getAttribute('data-style'));
    };})(tabs[i]));
  }
  paint('apa');

  var tiers = [].slice.call(document.querySelectorAll('#crmTiers .tier')), amt = document.getElementById('crmAmt'), cur = tiers[0];
  tiers.forEach(function(t){ t.addEventListener('click', function(){
    cur = t;
    tiers.forEach(function(x){ x.setAttribute('aria-checked', x===t?'true':'false'); });
    amt.innerHTML = '$' + t.getAttribute('data-price') + '<small>/ year</small>';
  }); });

  var PLAN_ID = '<?php echo esc_js( $crm_plan_id ); ?>';
  var UPGRADE_URL = '<?php echo esc_url( $crm_upgrade ); ?>';
  var buy = document.getElementById('crmBuy');
  buy.addEventListener('click', function(e){
    e.preventDefault();
    if (PLAN_ID && window.FS && FS.Checkout) {
      new FS.Checkout({ product_id: '37176', plan_id: PLAN_ID, public_key: 'pk_dd95f05c50f1ff2f6a3cf92104881' })
        .open({ name: 'CiteKit', billing_cycle: 'annual', licenses: cur.getAttribute('data-licenses'),
                purchaseCompleted: function(){ if (window.location) window.location.reload(); } });
    } else if (UPGRADE_URL && UPGRADE_URL !== '#') {
      window.location = UPGRADE_URL;
    }
  });
})();
</script>
