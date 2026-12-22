<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/** Scoped, create-only publication ingestion. No WordPress passwords or browser keys accepted. */
trait CiteKit_Publishing {
 private $pub_principal = null;
 private function pub_table( $which ) { global $wpdb; return $wpdb->prefix . 'citekit_pub_' . $which; }
 private function pub_error( $message, $status = 422 ) { return new WP_Error( 'citekit_publication_error', $message, [ 'status' => $status ] ); }
 public function pub_install() {
  if ( get_option( 'citekit_pub_db_version' ) === '2' ) return;
  global $wpdb; $keys = $this->pub_table('keys'); $req = $this->pub_table('requests'); $chunks = $this->pub_table('chunks'); $charset = $wpdb->get_charset_collate();
  require_once ABSPATH . 'wp-admin/includes/upgrade.php';
  dbDelta("CREATE TABLE $keys (
  key_id char(64) NOT NULL,
  user_id bigint unsigned NOT NULL,
  label varchar(80) NOT NULL,
  permissions varchar(255) NOT NULL,
  created bigint unsigned NOT NULL,
  expires bigint unsigned NOT NULL,
  last_used bigint unsigned NOT NULL DEFAULT 0,
  revoked bigint unsigned NOT NULL DEFAULT 0,
  rate_window bigint unsigned NOT NULL DEFAULT 0,
  rate_count int unsigned NOT NULL DEFAULT 0,
  media_window bigint unsigned NOT NULL DEFAULT 0,
  media_count int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (key_id),
  KEY user_id (user_id)
  ) $charset;");
  dbDelta("CREATE TABLE $req (
  request_key char(64) NOT NULL,
  key_id char(64) NOT NULL,
  user_id bigint unsigned NOT NULL,
  digest char(64) NOT NULL,
  state varchar(16) NOT NULL,
  post_id bigint unsigned NOT NULL DEFAULT 0,
  created bigint unsigned NOT NULL,
  PRIMARY KEY  (request_key),
  KEY key_id (key_id)
  ) $charset;");
  dbDelta("CREATE TABLE $chunks (
  key_id char(64) NOT NULL,
  request_key char(64) NOT NULL,
  slot int unsigned NOT NULL,
  bytes int unsigned NOT NULL,
  sha256 char(64) NOT NULL,
  payload mediumblob NOT NULL,
  expires bigint unsigned NOT NULL,
  PRIMARY KEY  (key_id,request_key,slot),
  KEY expires (expires)
  ) $charset;");
  if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($keys))) === $keys && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($req))) === $req && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($chunks))) === $chunks && $wpdb->get_var("SHOW COLUMNS FROM `$keys` LIKE 'media_count'")==='media_count' && $wpdb->get_var("SHOW COLUMNS FROM `$keys` LIKE 'media_window'")==='media_window') update_option('citekit_pub_db_version','2',false);
 }
 private function pub_key_hash( $secret ) { return hash_hmac('sha256', 'publication:' . get_current_blog_id() . ':' . $secret, wp_salt('auth')); }
 public function pub_generate() {
  if (!current_user_can(self::capability()) || !current_user_can('edit_posts')) wp_die('Publishing connection not permitted.', '', ['response'=>403]);
  check_admin_referer('citekit_pub_generate');
  if (!is_ssl() || wp_parse_url(rest_url(),PHP_URL_SCHEME)!=='https') wp_die('Publishing keys require HTTPS.');
  $this->pub_install(); global $wpdb;
  $secret = 'ckp_' . bin2hex(random_bytes(32)); $id=$this->pub_key_hash($secret);
  $permissions=['draft','pending'];
  if (isset($_POST['allow_cpt']) && CiteKit_Manager::licensed()) $permissions[]='custom_types';
  if (isset($_POST['allow_refs'])) $permissions[]='references';
  if (isset($_POST['allow_media']) && current_user_can('upload_files')) $permissions[]='media';
  if (isset($_POST['allow_publish']) && (current_user_can('publish_posts')||current_user_can('publish_pages'))) $permissions[]='publish';
  $label=mb_substr(sanitize_text_field(wp_unslash($_POST['label']??'')),0,80) ?: 'Google Docs';
  $ok=$wpdb->insert($this->pub_table('keys'),['key_id'=>$id,'user_id'=>get_current_user_id(),'label'=>$label,'permissions'=>implode(',',$permissions),'created'=>time(),'expires'=>time()+90*DAY_IN_SECONDS]);
  if (!$ok) wp_die('Unable to create publishing key.');
  nocache_headers();
  wp_die('<h1>Your CiteKit publishing key</h1><p>Copy this key now. It is shown only once and expires in 90 days.</p><p><textarea readonly rows="3" style="width:100%;font-family:monospace" onclick="this.select()">'.esc_textarea($secret).'</textarea></p><p>Website URL: <code>'.esc_html(untrailingslashit(home_url())).'</code></p><p><a href="'.esc_url($this->page_url()).'">Return to Integrations</a></p>', 'CiteKit publishing key', ['response'=>200]);
 }
 public function pub_revoke() {
  if (!current_user_can(self::capability())) wp_die('Not permitted.', '', ['response'=>403]);
  $id=sanitize_key(wp_unslash($_POST['key_id']??'')); check_admin_referer('citekit_pub_revoke_'.$id);
  global $wpdb; $table=$this->pub_table('keys');
  if (preg_match('/^[a-f0-9]{64}$/D',$id)) {
   $row=$wpdb->get_row($wpdb->prepare("SELECT user_id FROM `$table` WHERE key_id=%s",$id));
   if ($row && ((int)$row->user_id===get_current_user_id() || current_user_can('manage_options'))) { $wpdb->update($table,['revoked'=>time()],['key_id'=>$id,'revoked'=>0]); if(get_option('citekit_pub_db_version')==='2')$wpdb->delete($this->pub_table('chunks'),['key_id'=>$id]); }
  }
  wp_safe_redirect($this->page_url()); exit;
 }
 public function pub_auth( WP_REST_Request $request ) {
  $this->pub_principal=null;
  if (!is_ssl()) return $this->pub_error('HTTPS is required.',403);
  $fail='citekit_pub_fail_'.md5(self::client_ip()); $n=(int)get_transient($fail);
  if ($n>=25) return $this->pub_error('Too many failed connection attempts.',429);
  $secret=(string)$request->get_header('x_citekit_publishing_key');
  global $wpdb; $table=$this->pub_table('keys');
  $row=preg_match('/^ckp_[a-f0-9]{64}$/D',$secret) ? $wpdb->get_row($wpdb->prepare("SELECT * FROM `$table` WHERE key_id=%s",$this->pub_key_hash($secret))) : null;
  if (!$row || $row->revoked || (int)$row->expires<=time()) {set_transient($fail,$n+1,900);return $this->pub_error('Invalid, expired or revoked publishing key.',401);}
  $user=get_userdata((int)$row->user_id);
  if (!$user || !user_can($user,self::capability()) || !user_can($user,'edit_posts') || (is_multisite()&&!is_user_member_of_blog($user->ID,get_current_blog_id())) || !empty($user->spam) || !empty($user->deleted)) return $this->pub_error('Publishing principal is no longer authorized.',403);
  $window=(int)floor(time()/60);
  // Separate rate buckets: a valid 20 MB document can require many 256 KiB chunks.
  $media=preg_match('~^/citekit/v1/publications/media/[0-9]+$~D',$request->get_route());
  $wc=$media?'media_window':'rate_window'; $cc=$media?'media_count':'rate_count'; $limit=$media?160:10;
  $ok=$wpdb->query($wpdb->prepare("UPDATE `$table` SET $cc=IF($wc=%d,$cc+1,1),$wc=%d,last_used=%d WHERE key_id=%s AND revoked=0 AND expires>%d AND ($wc<>%d OR $cc<%d)",$window,$window,time(),$row->key_id,time(),$window,$limit));
  if ($ok!==1) return $this->pub_error('Connection rate limit or revocation.',429);
  wp_set_current_user($user->ID); $this->pub_principal=$row; return true;
 }
 private function pub_has($scope) { return $this->pub_principal && in_array($scope,explode(',',$this->pub_principal->permissions),true); }
 private function pub_require($condition,$message='Invalid publication payload.') { if (!$condition) throw new InvalidArgumentException($message); }
 private function pub_id($id) {return is_string($id)&&preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D',$id);}
 private function pub_literal($text) {
  // Encode literal syntax, including dollar commands; do not run user-provided shortcodes.
  return strtr(htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8',true),['['=>'&#91;',']'=>'&#93;','$'=>'&#36;']);
 }
 private function pub_link($url) {
  $this->pub_require(is_string($url)&&strlen($url)<=2048&&!preg_match('/[\x00-\x20\[\]$]/',$url),'Unsafe hyperlink.');
  $this->pub_require(preg_match('~^(https?://|mailto:)~i',$url)&&esc_url_raw($url,['http','https','mailto'])!=='','Unsafe hyperlink.');
  return esc_url($url,['http','https','mailto']);
 }
 private function pub_style($id) {
  $this->pub_require(is_string($id)&&strlen($id)<=2048,'Invalid CSL style.');
  if ($id==='') return '';
  $id=preg_replace('~^https?://www\.zotero\.org/styles/~','',$id);
  $id=['chicago-author-date'=>'chicago-ad','chicago-fullnote-bibliography'=>'chicago-nb','modern-language-association'=>'mla','modern-language-association-9th-edition'=>'mla','american-medical-association'=>'ama'][$id]??$id;
  $allowed=array_column($this->manager->style_options_for_panel(),'value');
  $this->pub_require(in_array($id,$allowed,true),'Install or select the requested CSL style on the destination.');
  if ($id===$this->manager->default_style()) return '';
  $this->pub_require(CiteKit_Manager::licensed()&&current_user_can(CiteKit_Roles::POST_STYLE),'Requested citation style differs from the destination site default. Choose the site default in Publisher, set the same style in CiteKit Settings, or enable authorized Pro per-post styles.');
  return $id;
 }
 private function pub_reference($r) {
  $this->pub_require(is_array($r)&&$this->pub_id($r['id']??null)&&is_string($r['title']??null)&&trim($r['title'])!==''&&is_string($r['type']??null),'Invalid reference.');
  $this->pub_require(strlen(wp_json_encode($r))<=65536,'Reference too large.');
  // Accept either the existing canonical transfer format or CSL-JSON portable records.
  $native=$r;
  $type=$r['type'];
  if (!isset(CiteKit_Reference_Schema::TYPE_TO_STORAGE[$type])&&!isset(CiteKit_Reference_Schema::STORAGE_TO_TYPE[$type])) $native['type']=CiteKit_Reference_Schema::CSL_TO_TYPE[$type]??'';
  $this->pub_require($native['type']!=='','Unsupported reference type.');
  foreach (['container-title'=>'container','publisher-place'=>'place','page'=>'pages','DOI'=>'doi','ISBN'=>'isbn','ISSN'=>'issn','PMID'=>'pmid','URL'=>'url'] as $a=>$b) if (isset($r[$a])) $native[$b]=$r[$a];
  foreach (['issued','accessed'] as $f) if (isset($r[$f])&&is_array($r[$f])) {
   $d=$r[$f]['date-parts'][0]??null;
   $this->pub_require(is_array($d)&&count($d)>=1&&count($d)<=3&&is_int($d[0])&&$d[0]>=1&&$d[0]<=9999,'Invalid reference date.');
   $date=sprintf('%04d',$d[0]); if(isset($d[1])){$this->pub_require(is_int($d[1])&&$d[1]>=1&&$d[1]<=12,'Invalid reference month.');$date.=sprintf('-%02d',$d[1]);}if(isset($d[2])){$this->pub_require(is_int($d[2])&&checkdate($d[1],$d[2],$d[0]),'Invalid reference day.');$date.=sprintf('-%02d',$d[2]);}$native[$f]=$date;
  }
  if (!isset($native['creators'])) {
   $native['creators']=[];
   $this->pub_require(empty($r['translator']),'Translator metadata is not supported by the receiving library.');
   foreach (CiteKit_Reference_Schema::ROLE_TO_CSL as $role=>$variable) if (isset($r[$variable])) {
    $this->pub_require(is_array($r[$variable]),'Invalid CSL creator list.');
    foreach ($r[$variable] as $a) { $this->pub_require(is_array($a),'Invalid CSL creator.'); $native['creators'][]=isset($a['literal'])?['role'=>$role,'type'=>'organization','name'=>$a['literal']]:['role'=>$role,'type'=>'person','family'=>$a['family']??'','given'=>$a['given']??'','suffix'=>$a['suffix']??'']; }
   }
  }
  $n=CiteKit_Reference_Schema::normalize($this->to_attrs($native),'library');
  $this->pub_require(!$this->import_errors,'Invalid reference transfer metadata. Check creator roles and field lengths.');
  $issues=[];foreach($n['errors'] as $issue){$code=$issue['code']??'';$field=$issue['field']??'';if(preg_match('/^[A-Z_]+$/D',$code)&&preg_match('/^[a-z_]+$/D',$field))$issues[]=$code.' ('.$field.')';}
  $this->pub_require(!$n['errors'],'Invalid reference metadata'.($issues?': '.implode(', ',array_slice($issues,0,5)):'. Check required fields and identifiers.'));
  $loss=array_filter($this->import_warnings,static fn($w)=>strpos($w,'Not imported by this protocol: ')!==0);
  $this->pub_require(!$loss,'Some reference metadata exceeds or is not supported by the receiving library.');
  $row=CiteKit_Manager::sanitize_reference_row($this->storage_row($n['reference']));
  return ['id'=>$r['id'],'row'=>$row,'strong'=>CiteKit_Reference_Schema::strong_identifiers($n['reference'])];
 }
 private function pub_same_row($existing,$row) {
  foreach ($row as $k=>$v) if ((string)($existing->$k??'')!==(string)$v) return false;
  return true;
 }
 private function pub_match_reference($ref) {
  global $wpdb; $table=self::refs_table(); $id=$ref['id']; $strong=$ref['strong']; $found=[];
  if (strlen($id)<=36) { $own=$this->find_row($id); if($own){$this->pub_require(!$this->is_placeholder($own)&&($this->pub_same_row($own,$ref['row'])||$this->identifiers_agree($own,$strong)),'Reference ID conflicts with an existing site record.');$found[$own->uuid]=$own;} }
  foreach($strong as $kind=>$value) {
   if($kind==='doi') $query=$wpdb->prepare("SELECT * FROM `$table` WHERE LOWER(doi)=LOWER(%s) LIMIT 2",$value);
   elseif($kind==='pmid') $query=$wpdb->prepare("SELECT * FROM `$table` WHERE pmid=%s LIMIT 2",$value);
   elseif($kind==='isbn') $query=$wpdb->prepare("SELECT * FROM `$table` WHERE REPLACE(REPLACE(isbn,'-',''),' ','') IN (%s,%s) LIMIT 2",$value,$this->isbn_other($value)?:$value);
   else continue;
   $matches=$wpdb->get_results($query);$this->pub_require(is_array($matches)&&empty($wpdb->last_error),'Destination reference lookup failed.');
   foreach($matches as $r) { $this->pub_require(!$this->is_placeholder($r)&&$this->identifiers_agree($r,$strong),'Conflicting destination identifier.');$found[$r->uuid]=$r; }
  }
  $this->pub_require(count($found)<=1,'Ambiguous destination reference match.');
  if($found) { $site_id=(string)array_key_first($found); $this->pub_require($this->pub_id($site_id),'Destination reference has an unsupported identifier.'); return $site_id; }
  // Stable site-side ID for exact snapshots, avoiding global extension aliases or source-ID collisions.
  $hash=hash('sha256',$id.'|'.wp_json_encode($ref['row'])); $uuid=substr($hash,0,8).'-'.substr($hash,8,4).'-4'.substr($hash,13,3).'-a'.substr($hash,17,3).'-'.substr($hash,20,12);
  $existing=$this->find_row($uuid);
  if($existing) { $this->pub_require($this->pub_same_row($existing,$ref['row']),'Reference snapshot conflicts with destination.'); return $uuid; }
  return ['uuid'=>$uuid,'row'=>$ref['row']];
 }
 public function pub_cleanup_chunks() {
  if (get_option('citekit_pub_db_version')!=='2') return;
  global $wpdb; $table=$this->pub_table('chunks');
  $wpdb->query($wpdb->prepare("DELETE FROM `$table` WHERE expires<=%d",time()));
 }
 private function pub_request_hash($request_id) {
  return hash('sha256',(int)$this->pub_principal->user_id.':'.strtolower($request_id));
 }
 private function pub_valid_request_id($id) {
  return is_string($id)&&preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD',$id);
 }
 public function pub_stage_media(WP_REST_Request $request) {
  if (!$this->pub_principal || !$this->pub_has('media') || !current_user_can('upload_files')) return $this->pub_error('Key does not permit media uploads.',403);
  if (get_option('citekit_pub_db_version')!=='2') return $this->pub_error('Publishing media storage is unavailable. Contact the site administrator.',503);
  $rid=(string)$request->get_header('idempotency_key'); $slot=(string)($request->get_url_params()['slot']??''); $data=$request->get_body();
  if (!$this->pub_valid_request_id($rid)||!preg_match('/^(0|[1-9][0-9]{0,2})$/D',$slot)||(int)$slot>108) return $this->pub_error('Invalid media submission ID or chunk index.');
  if (strtolower(trim(explode(';',(string)$request->get_header('content_type'))[0]))!=='application/octet-stream') return $this->pub_error('Expected a binary image chunk.',415);
  $size=strlen($data); if (!$size||$size>262144) return $this->pub_error('Image chunk must be between 1 and 262144 bytes.',413);
  global $wpdb; $table=$this->pub_table('chunks'); $req=$this->pub_table('requests'); $kid=$this->pub_principal->key_id; $rid=$this->pub_request_hash($rid); $slot=(int)$slot; $hash=hash('sha256',$data);
  // Serialize quota checks across parallel Apps Script requests for this key, not across sites.
  $lock='ckpub:'.substr(hash('sha256',$table.':'.$kid),0,48);
  if ((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)',$lock))!=='1') return $this->pub_error('Media transfer busy. Retry the same preview.',503);
  try {
   if ($wpdb->query($wpdb->prepare("DELETE FROM `$table` WHERE key_id=%s AND expires<=%d",$kid,time()))===false) return $this->pub_error('Media storage unavailable.',503);
   $previous=$wpdb->get_row($wpdb->prepare("SELECT state,key_id FROM `$req` WHERE request_key=%s",$rid));
   if ($wpdb->last_error) return $this->pub_error('Publication storage unavailable.',503);
   if ($previous) { if ($previous->state==='done'&&hash_equals($previous->key_id,$kid)) return new WP_REST_Response(['ok'=>true,'slot'=>$slot],200); return $this->pub_error('Submission already reserved or failed. Check WordPress before retrying.',409); }
   $old=$wpdb->get_row($wpdb->prepare("SELECT bytes,sha256 FROM `$table` WHERE key_id=%s AND request_key=%s AND slot=%d",$kid,$rid,$slot));
   if ($wpdb->last_error) return $this->pub_error('Media storage unavailable.',503);
   if ($old) { if ((int)$old->bytes!==$size||!hash_equals($old->sha256,$hash)) return $this->pub_error('Image chunk changed. Preview again before submission.',409); return new WP_REST_Response(['ok'=>true,'slot'=>$slot],200); }
   $quota=$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(bytes),0) FROM `$table` WHERE key_id=%s",$kid));
   if ($wpdb->last_error||$quota===null) return $this->pub_error('Media storage unavailable.',503);
   $per=$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(bytes),0) FROM `$table` WHERE key_id=%s AND request_key=%s",$kid,$rid));
   if ($wpdb->last_error||$per===null) return $this->pub_error('Media storage unavailable.',503);
   if ((int)$quota+$size>24*1024*1024||(int)$per+$size>20*1024*1024) return $this->pub_error('Temporary media quota exceeded. Remove images or wait for expired uploads to clear.',413);
   if ($wpdb->insert($table,['key_id'=>$kid,'request_key'=>$rid,'slot'=>$slot,'bytes'=>$size,'sha256'=>$hash,'payload'=>base64_encode($data),'expires'=>time()+3600])!==1) return $this->pub_error('Could not save image chunk.',503);
   return new WP_REST_Response(['ok'=>true,'slot'=>$slot],200);
  } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock)); }
 }
 private function pub_staged_image($a,$rid,&$slots) {
  $size=$a['size']??null;$start=$a['start']??null;$count=$a['count']??null;$sha=$a['sha256']??null;
  $this->pub_require(is_string($rid)&&$rid!==''&&is_int($size)&&$size>0&&$size<=8*1024*1024&&is_int($start)&&$start>=0&&$start<=108&&is_int($count)&&$count===(int)ceil($size/262144)&&$start+$count<=109&&is_string($sha)&&preg_match('/^[a-f0-9]{64}$/D',$sha),'Invalid staged image manifest.');
  global $wpdb; $table=$this->pub_table('chunks'); $kid=$this->pub_principal->key_id; $data='';
  for($i=$start;$i<$start+$count;$i++) {
   $this->pub_require(!isset($slots[$i]),'Overlapping image chunks.');$slots[$i]=true;
   $row=$wpdb->get_row($wpdb->prepare("SELECT bytes,sha256,payload FROM `$table` WHERE key_id=%s AND request_key=%s AND slot=%d AND expires>%d",$kid,$rid,$i,time()));
   $this->pub_require($row&&!$wpdb->last_error,'Missing or expired image chunk. Retry the same preview.');
   $part=base64_decode($row->payload,true);$expected=min(262144,$size-strlen($data));
   $this->pub_require(is_string($part)&&strlen($part)===$expected&&(int)$row->bytes===$expected&&hash_equals($row->sha256,hash('sha256',$part)),'Image chunk integrity check failed.');$data.=$part;
  }
  $this->pub_require(strlen($data)===$size&&hash_equals($sha,hash('sha256',$data)),'Image integrity check failed.');return $data;
 }
 private function pub_delete_chunks($rid) {
  global $wpdb; if(get_option('citekit_pub_db_version')==='2')$wpdb->delete($this->pub_table('chunks'),['key_id'=>$this->pub_principal->key_id,'request_key'=>$rid]);
 }
 private function pub_assets($assets,$rid='') {
  $this->pub_require(is_array($assets)&&count($assets)<=30,'Too many images.'); $result=[];$total=0;$slots=[];
  foreach($assets as $a){$this->pub_require(is_array($a)&&$this->pub_id($a['id']??null)&&!isset($result[$a['id']])&&is_string($a['mime']??null),'Invalid image asset.');
   $ext=['image/png'=>'png','image/jpeg'=>'jpg','image/gif'=>'gif','image/webp'=>'webp'][$a['mime']]??null;
   $this->pub_require($ext,'Unsupported image type.');
   if(array_key_exists('data',$a)) { $this->pub_require(is_string($a['data'])&&strlen($a['data'])<=12*1024*1024,'Unsupported or oversized image.');$data=base64_decode($a['data'],true); }
   else { $this->pub_require(is_int($a['size']??null)&&$total+$a['size']<=20*1024*1024,'Invalid or oversized image.');$data=$this->pub_staged_image($a,$rid,$slots); }
   $this->pub_require(is_string($data)&&strlen($data)<=8*1024*1024&&($total+=strlen($data))<=20*1024*1024,'Invalid or oversized image.');
   $info=@getimagesizefromstring($data);$this->pub_require($info&&$info['mime']===$a['mime']&&$info[0]>0&&$info[1]>0&&$info[0]*$info[1]<=40000000,'Image content/type or dimensions are invalid.');
   $result[$a['id']]=['data'=>$data,'ext'=>$ext,'mime'=>$a['mime']];
  }return $result;
 }
 private function pub_render_atoms($atoms,$refs,$assets,&$used,&$images,&$bib,&$count) {
  $this->pub_require(is_array($atoms),'Invalid atoms.');$html='';
  foreach($atoms as $a){$this->pub_require(is_array($a)&&++$count<=30000,'Publication has too many elements.');$kind=$a['kind']??'';
   if($kind==='text'){
    $this->pub_require(is_string($a['text']??null)&&strlen($a['text'])<=1000000,'Invalid text atom.');$s=$this->pub_literal($a['text']);
    foreach(['bold'=>'strong','italic'=>'em','underline'=>'u','strike'=>'s'] as $flag=>$tag){$this->pub_require(is_bool($a[$flag]??null),'Invalid text formatting.');if($a[$flag])$s='<'.$tag.'>'.$s.'</'.$tag.'>';}
    $link=$a['link']??'';if($link!=='')$s='<a href="'.$this->pub_link($link).'">'.$s.'</a>';$html.=$s;
   }elseif($kind==='footnote'){
    $cap=CiteKit_Roles::ADD_FOOTNOTES;
    $this->pub_require(current_user_can($cap)&&CiteKit_Roles::available($cap)&&shortcode_exists('footnote'),'Destination footnotes are disabled or the account lacks permission.');
    $paras=$a['paragraphs']??null;$this->pub_require(is_array($paras)&&count($paras)>0&&count($paras)<=200,'Invalid native footnote.');$parts=[];
    foreach($paras as $para){$this->pub_require(is_array($para),'Invalid native footnote paragraph.');foreach($para as $atom){$this->pub_require(is_array($atom)&&(($atom['kind']??'')==='text'||(($atom['kind']??'')==='command'&&($atom['name']??'')==='cite')),'Unsupported native footnote element.');}$parts[]=$this->pub_render_atoms($para,$refs,$assets,$used,$images,$bib,$count);}
    $note=implode('<br>',$parts);$this->pub_require(trim(strip_tags($note))!=='','Empty native footnote.');$html.='[footnote publisher="1"]'.$note.'[/footnote]';
   }elseif($kind==='image'){
    $id=$a['id']??null;$this->pub_require($this->pub_id($id)&&isset($assets[$id])&&is_string($a['alt']??null)&&strlen($a['alt'])<=4096,'Unknown image.');$images[$id]=true;$asset=$assets[$id];
    $src=is_string($asset)?$this->pub_link($asset):'https://invalid.example/citekit-preview';$html.='<img src="'.$src.'" alt="'.$this->pub_literal($a['alt']).'">';
   }elseif($kind==='command'){
    $name=$a['name']??null;$args=$a['args']??null;$fields=['cite'=>['id','also'],'note'=>['text'],'tooltip'=>['term','definition'],'term'=>['slug'],'refs'=>['id'],'footnotes'=>[],'bibliography'=>[],'glossary'=>[]];
    $this->pub_require(is_string($name)&&isset($fields[$name])&&is_array($args)&&!array_diff(array_keys($args),$fields[$name]),'Unsupported publishing command.');
    foreach($fields[$name] as $f) if($f!=='also'||isset($args[$f])) $this->pub_require(is_string($args[$f]??null)&&trim($args[$f])!==''&&strlen($args[$f])<=4000&&!preg_match('/[\x00-\x1f\[\]$]/',$args[$f]),'Unsafe or missing command argument.');
    
    $cap=['cite'=>CiteKit_Roles::CITE,'bibliography'=>CiteKit_Roles::CITE,'note'=>CiteKit_Roles::ADD_FOOTNOTES,'footnotes'=>CiteKit_Roles::ADD_FOOTNOTES,'tooltip'=>CiteKit_Roles::ADD_TOOLTIPS,'term'=>CiteKit_Roles::USE_GLOSSARY,'glossary'=>CiteKit_Roles::USE_GLOSSARY,'refs'=>CiteKit_Roles::USE_SETS][$name];
    $shortcode=['note'=>'footnote','refs'=>'reference_set'][$name]??$name;
    $this->pub_require(current_user_can($cap)&&CiteKit_Roles::available($cap)&&shortcode_exists($shortcode),'Destination feature is disabled or the account lacks permission.');
    switch($name){
     case 'cite': $ids=array_merge([$args['id']],isset($args['also'])?array_map('trim',explode(',',$args['also'])):[]);$mapped=[];foreach($ids as $id){$this->pub_require($this->pub_id($id)&&isset($refs[$id]),'Missing cited reference.');$used[$id]=true;$v=$refs[$id];$mid=is_array($v)?$v['uuid']:$v;$this->pub_require($this->pub_id($mid),'Invalid destination identifier.');$mapped[]=$mid;}$first=array_shift($mapped);$html.='[cite id="'.esc_attr($first).'"'.($mapped?' also="'.esc_attr(implode(',',$mapped)).'"':'').']';break;
     case 'note': $html.='[footnote]'.$this->pub_literal($args['text']).'[/footnote]';break;
     case 'tooltip': $this->pub_require(strpos($args['definition'],'"')===false&&strpos($args['definition'],"'")===false,'Quotation marks in tooltip definitions are not supported yet.');$html.='[tooltip definition="'.$this->pub_literal($args['definition']).'"]'.$this->pub_literal($args['term']).'[/tooltip]';break;
     case 'term': $this->pub_require(shortcode_exists('term')&&$this->pub_id($args['slug'])&&sanitize_title($args['slug'])===$args['slug'],'Invalid destination glossary term.');$g=CiteKit_Glossary::instance();$set=$g->default_set();$this->pub_require($set&&$g->get_by_slug($args['slug'],$set['id']),'Destination glossary term does not exist.');$html.='[term slug="'.esc_attr($args['slug']).'"]';break;
     case 'refs': $this->pub_require(shortcode_exists('reference_set')&&$this->pub_id($args['id'])&&CiteKit_Reference_Sets::instance()->get($args['id']),'Destination reference set does not exist.');$html.='[reference_set id="'.esc_attr($args['id']).'"]';break;
     case 'bibliography': $this->pub_require(++$bib===1,'Only one bibliography is allowed.');$html.='[bibliography]';break;
     default: $this->pub_require(shortcode_exists($name),'Destination module is disabled.');$html.='['.$name.']';break;
    }
   }else throw new InvalidArgumentException('Unsupported publication atom.');
  }return $html;
 }
 private function pub_render_blocks($blocks,$refs,$assets,&$used,&$images,&$bib,&$count,$depth=0) {
  $this->pub_require(is_array($blocks)&&$depth<=3,'Unsupported block nesting.');$out='';$list='';$listid='';
  foreach($blocks as $b){$this->pub_require(is_array($b)&&++$count<=30000,'Too many blocks.');$kind=$b['kind']??'';$tag='';
   if($kind==='list_item'){$this->pub_require(is_bool($b['ordered']??null)&&is_string($b['list_id']??null),'Invalid list.');$tag=$b['ordered']?'ol':'ul';}
   if($list&&($tag!==$list||$listid!==($b['list_id']??''))){$out.='</'.$list.'>';$list='';}
   if($kind==='list_item'){if(!$list){$list=$tag;$listid=$b['list_id'];$out.='<'.$list.'>';}$out.='<li>'.$this->pub_render_atoms($b['atoms']??null,$refs,$assets,$used,$images,$bib,$count).'</li>';}
   elseif($kind==='paragraph'){$h=$b['heading']??null;$this->pub_require(is_int($h)&&$h>=0&&$h<=6,'Invalid heading.');$tag=$h?'h'.$h:'p';$out.='<'.$tag.'>'.$this->pub_render_atoms($b['atoms']??null,$refs,$assets,$used,$images,$bib,$count).'</'.$tag.'>';}
   elseif($kind==='table'){$rows=$b['rows']??null;$this->pub_require(is_array($rows)&&count($rows)>0&&count($rows)<=200,'Invalid table.');$out.='<table><tbody>';$width=null;foreach($rows as $row){$this->pub_require(is_array($row)&&count($row)>0&&count($row)<=30&&($width===null||$width===count($row)),'Invalid table row.');$width=count($row);$out.='<tr>';foreach($row as $cell)$out.='<td>'.$this->pub_render_blocks($cell,$refs,$assets,$used,$images,$bib,$count,$depth+1).'</td>';$out.='</tr>';}$out.='</tbody></table>';}
   else throw new InvalidArgumentException('Unsupported publication block.');
  }return $out.($list?'</'.$list.'>':'');
 }
 private function pub_allowed_type($type) {
  if (!is_string($type) || !preg_match('/^[a-z0-9_-]{1,20}$/D',$type)) return false;
  if (!in_array($type,['post','page'],true) && (!CiteKit_Manager::licensed() || !$this->pub_has('custom_types'))) return false;
  $pt=get_post_type_object($type);
  return $pt && $pt->public && in_array($type,$this->manager->supported_post_types(),true) && current_user_can($pt->cap->create_posts);
 }
 public function pub_types(WP_REST_Request $request) {
  $types=[];foreach($this->manager->supported_post_types() as $type) if($this->pub_allowed_type($type)) {$pt=get_post_type_object($type);$types[]=['slug'=>$type,'label'=>$pt->labels->singular_name,'custom'=>!in_array($type,['post','page'],true),'publish'=>$this->pub_has('publish')&&current_user_can($pt->cap->publish_posts)];}
  $response=new WP_REST_Response(['types'=>$types,'pro'=>CiteKit_Manager::licensed(),'custom_types'=>$this->pub_has('custom_types'),'default_style'=>$this->manager->default_style(),'styles'=>$this->manager->style_options_for_panel(),'media_chunks'=>get_option('citekit_pub_db_version')==='2','native_footnotes'=>true],200);$response->header('Cache-Control','no-store');return $response;
 }
 public function pub_receive(WP_REST_Request $request) {
  if(!$this->pub_principal) return $this->pub_error('Unauthorized.',401);
  if(strlen($request->get_body())>28*1024*1024)return $this->pub_error('Publication exceeds 28 MB.',413);
  $request_id=(string)$request->get_header('idempotency_key');if(!$this->pub_valid_request_id($request_id))return $this->pub_error('Valid idempotency key required.');
  $body=$request->get_json_params();if(!is_array($body)||($body['protocol']??null)!==1||($body['client']??null)!=='citekit-google-docs-v6')return $this->pub_error('Expected CiteKit V6 protocol 1.');
  $type=$body['post_type']??'';$status=$body['status']??'';
  if(!$this->pub_allowed_type($type)||!in_array($status,['draft','pending','publish'],true))return $this->pub_error('Post type not authorized or unsupported status.',403);
  $pt=get_post_type_object($type);if(!$pt||!in_array($type,$this->manager->supported_post_types(),true)||!current_user_can($pt->cap->create_posts)||!$this->pub_has($status)||($status==='publish'&&!current_user_can($pt->cap->publish_posts)))return $this->pub_error('Key or account lacks publication permission.',403);
  if(!empty($body['references'])&&(!$this->pub_has('references')||!current_user_can(CiteKit_Roles::CITE)))return $this->pub_error('Key does not permit reference imports.',403);
  if(!empty($body['assets'])&&(!$this->pub_has('media')||!current_user_can('upload_files')))return $this->pub_error('Key does not permit media uploads.',403);
  global $wpdb;$table=$this->pub_table('requests');$uid=(int)$this->pub_principal->user_id;$rid=$this->pub_request_hash($request_id);$digest=hash('sha256',$request->get_body());
  $old=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$table` WHERE request_key=%s",$rid));
  if($old){if(!hash_equals($old->digest,$digest))return $this->pub_error('Submission ID was already used for different content.',409);if($old->state==='done'&&$old->post_id&&($p=get_post((int)$old->post_id))&&(int)$p->post_author===$uid&&current_user_can('edit_post',(int)$p->ID)&&in_array($p->post_status,['draft','pending','publish'],true))return new WP_REST_Response(['ok'=>true,'post_id'=>(int)$p->ID,'status'=>$p->post_status],200);return $this->pub_error('Previous submission is pending or failed. Check WordPress before retrying.',409);}
  try{
   $this->pub_require(is_string($body['title']??null)&&trim($body['title'])!==''&&mb_strlen($body['title'])<=300,'Invalid publication title.');$title=sanitize_text_field($body['title']);$this->pub_require($title!=='','Invalid publication title.');
   $style=$this->pub_style($body['csl_style']??'');$assets=$this->pub_assets($body['assets']??null,$rid);$refs=[];$refs_in=$body['references']??null;$this->pub_require(is_array($refs_in)&&count($refs_in)<=500,'Too many references.');
   
   $seen_strong=[];
   foreach($refs_in as $index=>$r){try{$ref=$this->pub_reference($r);}catch(InvalidArgumentException $e){throw new InvalidArgumentException('Reference '.(count($refs)+1).': '.$e->getMessage());}$id=$ref['id'];$this->pub_require(!isset($refs[$id]),'Duplicate source reference ID.');$candidate=$this->pub_match_reference($ref);
    $matches=[];foreach($ref['strong'] as $kind=>$value){$key=$kind.':'.strtolower($value);if(isset($seen_strong[$key]))$matches[]=$seen_strong[$key];}
    foreach($matches as $match){$this->pub_require($match['row']===$ref['row']||(!is_array($candidate)&&$candidate===$match['target']),'Conflicting snapshots in the publication.');$candidate=$match['target'];}
    $refs[$id]=$candidate;foreach($ref['strong'] as $kind=>$value)$seen_strong[$kind.':'.strtolower($value)]=['row'=>$ref['row'],'target'=>$candidate];
   }
   $used=[];$images=[];$bib=0;$count=0;$this->pub_render_blocks($body['blocks']??null,$refs,$assets,$used,$images,$bib,$count);
   $this->pub_require(count($used)===count($refs)&&count($images)===count($assets),'Unreferenced metadata or assets supplied.');
  }catch(InvalidArgumentException $e){return $this->pub_error($e->getMessage());}catch(Throwable $e){return $this->pub_error('Publication validation failed.');}
  // Unique primary key makes the reservation atomic; never replay a partially completed mutation automatically.
  if($wpdb->insert($table,['request_key'=>$rid,'key_id'=>$this->pub_principal->key_id,'user_id'=>$uid,'digest'=>$digest,'state'=>'reserved','created'=>time()])!==1)return $this->pub_error('Submission already reserved or storage unavailable. Check WordPress.',409);
  $post_id=0;$created_media=[];
  try{
   foreach($refs as $id=>$ref)if(is_array($ref)){
    $row=$ref['row'];$row['uuid']=$ref['uuid'];$existing=$this->find_row($row['uuid']);
    $uuid=$existing&&$this->pub_same_row($existing,$ref['row'])?$existing->uuid:$this->manager->insert_imported_reference($row);
    if(!$uuid&&($existing=$this->find_row($row['uuid']))&&$this->pub_same_row($existing,$ref['row']))$uuid=$existing->uuid;
    if(!$uuid)throw new RuntimeException('Reference import failed.');$refs[$id]=$uuid;
   }
   if($assets){require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/media.php';require_once ABSPATH.'wp-admin/includes/image.php';}
   foreach($assets as $id=>$asset){$tmp=wp_tempnam('citekit-image');if(!$tmp)throw new RuntimeException('Cannot prepare media.');try{if(file_put_contents($tmp,$asset['data'])!==strlen($asset['data']))throw new RuntimeException('Cannot write media.');$name='citekit-'.wp_generate_uuid4().'.'.$asset['ext'];$check=wp_check_filetype_and_ext($tmp,$name);if($check['type']!==$asset['mime']||$check['ext']!==$asset['ext'])throw new RuntimeException('Media type rejected.');$aid=media_handle_sideload(['name'=>$name,'tmp_name'=>$tmp],0);if(is_wp_error($aid))throw new RuntimeException('Media upload failed.');$created_media[]=(int)$aid;$url=wp_get_attachment_url($aid);if(!$url||!preg_match('~^https?://~i',$url))throw new RuntimeException('Media URL unavailable.');$assets[$id]=$url;}finally{if(file_exists($tmp))@unlink($tmp);}}
   $used=[];$images=[];$bib=0;$count=0;$html=$this->pub_render_blocks($body['blocks'],$refs,$assets,$used,$images,$bib,$count);$html=wp_kses_post($html);
   // Recheck live key authorization immediately before creating a post.
   $keytable=$this->pub_table('keys');$live=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$keytable` WHERE key_id=%s",$this->pub_principal->key_id));if(!$live||$live->revoked||(int)$live->expires<=time()||!$this->pub_allowed_type($type))throw new RuntimeException('Publishing key revoked.');
   $p=wp_insert_post(wp_slash(['post_title'=>$title,'post_content'=>$html,'post_type'=>$type,'post_status'=>'draft','post_author'=>$uid,'meta_input'=>array_filter(['_citekit_publication_request'=>$rid,'_citekit_style'=>$style],static fn($x)=>$x!=='')]),true);
   if(is_wp_error($p)||!$p)throw new RuntimeException('Draft creation failed.');$post_id=(int)$p;
   $wpdb->update($table,['post_id'=>$post_id],['request_key'=>$rid]);
   foreach($created_media as $aid)wp_update_post(['ID'=>$aid,'post_parent'=>$post_id]);
   if($status!=='draft'){if(!current_user_can($pt->cap->create_posts)||($status==='publish'&&!current_user_can($pt->cap->publish_posts)))throw new RuntimeException('Post status no longer authorized.');$p=wp_update_post(['ID'=>$post_id,'post_status'=>$status],true);if(is_wp_error($p)||!$p)throw new RuntimeException('Status update failed.');}
   $actual=get_post_status($post_id);if(!in_array($actual,['draft','pending','publish'],true))throw new RuntimeException('Unexpected final status.');
   if($wpdb->update($table,['state'=>'done','post_id'=>$post_id],['request_key'=>$rid])===false)throw new RuntimeException('Could not confirm submission record.');
   $this->pub_delete_chunks($rid);
   return new WP_REST_Response(['ok'=>true,'post_id'=>$post_id,'status'=>$actual],201);
  }catch(Throwable $e){
   // Reference imports can already exist. Retain a record and avoid automatic duplicate creation.
   if(!$post_id)foreach($created_media as $aid)wp_delete_attachment($aid,true);
   $wpdb->update($table,['state'=>'failed','post_id'=>$post_id],['request_key'=>$rid]);
   $this->pub_delete_chunks($rid);
   return $this->pub_error($post_id?'Submission stopped after draft creation. Inspect the WordPress post before retrying.':'Submission failed. Some reference imports may remain. Inspect WordPress before retrying.',500);
  }
 }
 private function pub_render_panel() {
  global $wpdb;$table=$this->pub_table('keys');$rows=current_user_can('manage_options')?$wpdb->get_results("SELECT * FROM `$table` ORDER BY created DESC LIMIT 200"):$wpdb->get_results($wpdb->prepare("SELECT * FROM `$table` WHERE user_id=%d ORDER BY created DESC LIMIT 200",get_current_user_id()));
  ?>
  <div class="citekit-ext-connections-panel citekit-pub-panel">
   <h2>Writing add-ons · Publish documents to WordPress</h2><p>Generate a publishing key to submit documents from Google Docs or a version of LibreOffice Writer with CiteKit Publisher. Paste it into the add-on’s publishing settings. <strong>Keys expire after 90 days.</strong> No WordPress Application Password is required.</p>
   <?php if(current_user_can('edit_posts')&&is_ssl()&&wp_parse_url(rest_url(),PHP_URL_SCHEME)==='https'): ?>
   <form class="citekit-ext-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="citekit_pub_generate"><?php wp_nonce_field('citekit_pub_generate'); ?>
    <label for="citekit-pub-label">Publishing connection name</label><input type="text" name="label" id="citekit-pub-label" class="regular-text" maxlength="80" placeholder="e.g. Google Docs Publisher">
    <fieldset style="margin:12px 0"><legend class="screen-reader-text">Publishing permissions</legend><p>Default: create drafts and submit for review.</p><label><input type="checkbox" name="allow_cpt" <?php disabled(!CiteKit_Manager::licensed()); ?>> Publish to enabled custom post types (PRO*)</label><label><input type="checkbox" name="allow_refs" checked> Import cited references</label><?php if(current_user_can('upload_files')): ?><label><input type="checkbox" name="allow_media" checked> Upload publication images</label><?php endif; ?><?php if(current_user_can('publish_posts')||current_user_can('publish_pages')): ?><label><input type="checkbox" name="allow_publish"> Allow immediate publication</label><?php endif; ?></fieldset>
    <?php submit_button('Generate publishing key','primary','submit',false); ?>
   </form><?php else: ?><p>Publishing key creation requires HTTPS and permission to edit posts.</p><?php endif; ?><h2>Existing publishing connections</h2>
   <?php if(!$rows): ?><p>No publishing connections yet.</p><?php else: ?><div class="citekit-ext-table-wrap"><table class="widefat striped citekit-ext-table"><thead><tr><th>Name</th><th>User</th><th>Permissions</th><th>Expires</th><th>Last used</th><th>Status / action</th></tr></thead><tbody>
   <?php foreach($rows as $r): $u=get_userdata((int)$r->user_id); ?><tr><td><?php echo esc_html($r->label); ?></td><td><?php echo esc_html($u?$u->display_name:'Deleted user'); ?></td><td><?php echo esc_html(str_replace(',',', ',$r->permissions)); ?></td><td><?php echo esc_html(wp_date(get_option('date_format'),(int)$r->expires)); ?></td><td><?php echo $r->last_used?esc_html(wp_date(get_option('date_format').' '.get_option('time_format'),(int)$r->last_used)):'Never'; ?></td><td><?php if($r->revoked): ?>Revoked<?php elseif((int)$r->expires<=time()): ?>Expired<?php else: ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="citekit_pub_revoke"><input type="hidden" name="key_id" value="<?php echo esc_attr($r->key_id); ?>"><?php wp_nonce_field('citekit_pub_revoke_'.$r->key_id); ?><button class="button" type="submit">Revoke</button></form><?php endif; ?></td></tr><?php endforeach; ?>
   </tbody></table></div><?php endif; ?>
  </div>
  <?php
 }
}
