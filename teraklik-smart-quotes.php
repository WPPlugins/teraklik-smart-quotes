<?php
/**
 * Plugin Name: TeraKlik Smart Quotes
 * Description: Keep a printable snapshot of cart variations, quantities and visible options when a signed-in shopper requests a quote.
 * Version: 1.0.2
 * Author: TeraKlik
 * Author URI: https://tools.teraklik.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * WC requires at least: 9.0
 * WC tested up to: 11.4
 * Text Domain: teraklik-smart-quotes
 */
namespace TeraKlik\SmartQuotes;
defined('ABSPATH') || exit;
add_action('before_woocommerce_init',static function(){
 if(class_exists('Automattic\WooCommerce\Utilities\FeaturesUtil'))\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables',__FILE__,true);
});
const PAGE = 'teraklik-smart-quotes';
const TITLE = 'Smart Quotes';
function txt($key,$default=''){
 if(isset($_POST[PAGE])){
  $operation=sanitize_text_field(wp_unslash($_POST[PAGE]));
  $record=isset($_POST['tkid'])?absint(wp_unslash($_POST['tkid'])):0;
  $proof=isset($_POST['_tk'])?sanitize_text_field(wp_unslash($_POST['_tk'])):'';
  if(!wp_verify_nonce($proof,PAGE.$operation.$record))return $default;
 }
 return isset($_POST[$key])?sanitize_text_field(wp_unslash($_POST[$key])):$default;
}
function must($ok,$why='Invalid request. Please refresh and try again.'){
 if(!$ok)throw new \RuntimeException(esc_html($why));
}
function manager(){
 return current_user_can('manage_woocommerce');
}
function esc($v){return esc_html((string)$v);}
function field($key,$value){
 return '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($value).'">';
}
function form($op,$id=0,$front=false){
 $url=$front?'':admin_url('admin.php?page='.PAGE);
 return '<form method="post" action="'.esc_url($url).'" enctype="multipart/form-data" class="tkform">'.field(PAGE,$op).field('tkid',$id).field('_tk',wp_create_nonce(PAGE.$op.$id));
}
function endform($label){return '<button type="submit" class="tkgo">'.esc($label).'</button></form>';}
function table($headers,$rows){
 $html='<div class="tkoverflow"><table><thead><tr>';
 foreach($headers as $v)$html.='<th>'.esc($v).'</th>';
 $html.='</tr></thead><tbody>';
 foreach($rows as $row){
  $html.='<tr>';
  foreach($row as $v)$html.='<td>'.esc($v).'</td>';
  $html.='</tr>';
 }
 return $html.'</tbody></table></div>';
}
function allowed(){
 $tags=wp_kses_allowed_html('post');
 foreach(['form'=>'action method enctype','select'=>'name required','option'=>'value selected','input'=>'type value min max step required name checked maxlength accept placeholder','textarea'=>'name rows required maxlength placeholder','button'=>'type name value','div'=>'role','label'=>'for','article'=>'','small'=>'','strong'=>'','code'=>''] as $tag=>$attrs)
  $tags[$tag]=array_merge($tags[$tag]??[],array_fill_keys(explode(' ',trim('class '.$attrs)),true));
 return $tags;
}
function styles(){
 wp_enqueue_style(PAGE,plugins_url('plugin.css',__FILE__),[],'1.0.2');
}
add_action('wp_enqueue_scripts',static function(){
 if(is_admin()||!function_exists('WC'))return;
 if(PAGE==='teraklik-sales-reconciliation')return;
 $post=is_singular()?(string)get_post_field('post_content',get_queried_object_id()):'';
 if(PAGE==='teraklik-smart-quotes'&&(is_cart()||has_shortcode($post,'teraklik_quotes')))styles();
 if(PAGE==='teraklik-stock-alerts'&&(is_product()||is_account_page()||has_shortcode($post,'teraklik_stock_alerts')))styles();
});
function &result_store(){
 static $results=[];
 return $results;
}
function heading(){
 return '<div class="tkdesk"><div class="tkhero"><small>TERAKLIK &nbsp; / &nbsp; '.(defined(__NAMESPACE__.'\\PRO')?'PRO':'FREE').'</small><strong>'.esc(TITLE).'</strong></div>';
}
function note($text,$error=false){return '<div role="status" class="'.($error?'tkerror':'tknote').'">'.esc($text).'</div>';}
function csv_download($name,$rows){
 nocache_headers();header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="'.$name.'.csv"');
 $stream=fopen('php://output','w');echo "\xEF\xBB\xBF";
 foreach($rows as $row){
  foreach($row as $k=>$v)if(is_string($v)&&preg_match('/^[\s\x00-\x1f]*[=+@-]/',$v)&&!preg_match('/^-?[0-9]+(\.\d+)?$/D',$v))$row[$k]="'".$v;
  fputcsv($stream,$row,',','"','');
 }
 exit;
}
function lock($key,$fn){
 $key=PAGE.'_lock_'.md5($key);
 if(!add_option($key,time(),'','no')){
  if(time()-(int)get_option($key)<900)throw new \RuntimeException('Already processing. Refresh shortly.');
  delete_option($key);must(add_option($key,time(),'','no'));
 }
 try{return $fn();}finally{delete_option($key);}
}
function onload(){
 add_action('admin_enqueue_scripts',__NAMESPACE__.'\\styles');
 if(!isset($_POST[PAGE]))return;
 $op=txt(PAGE);$id=absint(txt('tkid'));
 if(!manager()||!wp_verify_nonce(txt('_tk'),PAGE.$op.$id))wp_die('Not authorised.','',['response'=>403]);
 try{result_store()[PAGE]=note(handle($op,$id));}catch(\Throwable $e){result_store()[PAGE]=note($e->getMessage(),true);}
}
add_action('admin_menu',static function(){
 if(!class_exists('WooCommerce'))return;
 $hook=add_submenu_page('woocommerce','TeraKlik '.TITLE,TITLE,'manage_woocommerce',PAGE,static function(){
  if(!manager())return;
  echo wp_kses('<div class="wrap">'.heading().(result_store()[PAGE]??''),allowed());
  try{screen();}catch(\Throwable $e){echo wp_kses(note($e instanceof \RuntimeException?$e->getMessage():'Unable to display this record.',true),allowed());}
  echo '</div></div>';
 });
 if($hook)add_action('load-'.$hook,__NAMESPACE__.'\\onload');
},60);
add_action('init',static function(){register_post_type(TYPE,['public'=>false,'show_ui'=>false,'exclude_from_search'=>true,'rewrite'=>false,'can_export'=>false,'delete_with_user'=>true,'supports'=>[]]);});
/**
 * Upgrade private records from the pre-release 1.0.1 schema, preserving IDs and
 * source metadata. Only records matching the old Smart Quotes structure move.
 */
function migrate_legacy_records(){
 if(get_option('teraklik_sq_schema_version')==='2')return;
 $complete=true;
 $page=1;
 do{
  $ids=get_posts(['post_type'=>'tkq_request','post_status'=>'private','posts_per_page'=>100,'paged'=>$page,'orderby'=>'ID','order'=>'ASC','fields'=>'ids']);
  $remaining=0;
  foreach($ids as $id){
   $legacy=get_post_meta($id,'_tkdata',true);
   if(!is_array($legacy)||!isset($legacy['uid'],$legacy['items'],$legacy['ccy'],$legacy['state'],$legacy['versions'])||!is_array($legacy['items'])||!is_array($legacy['versions'])){$remaining++;continue;}
   if(!metadata_exists('post',$id,DATA_KEY))update_post_meta($id,DATA_KEY,wp_slash($legacy));
   if(get_post_meta($id,DATA_KEY,true)!==$legacy){$complete=false;$remaining++;continue;}
   $moved=wp_update_post(['ID'=>$id,'post_type'=>TYPE],true);
   if(is_wp_error($moved)||!$moved){$complete=false;$remaining++;}
  }
  // Successful moves disappear from the old query; advance only past records left behind.
  if($remaining===count($ids))$page++;
  elseif($remaining>0){$complete=false;break;}
 }while(count($ids)===100);
 if($complete)update_option('teraklik_sq_schema_version','2',false);
}
add_action('init',__NAMESPACE__.'\\migrate_legacy_records',20);
function record($id){
 $id=absint($id);must($id&&get_post_type($id)===TYPE&&get_post_status($id)==='private','Record unavailable.');
 $r=get_post_meta($id,DATA_KEY,true);must(is_array($r));return $r;
}
function save($r,$id=0){
 if(!$id){
  $id=wp_insert_post(['post_type'=>TYPE,'post_status'=>'private','post_title'=>TITLE,'post_author'=>$r['uid']??0],true);
  must(!is_wp_error($id)&&$id,'Could not create record.');
 }
 must(get_post_type($id)===TYPE);
 $result=update_post_meta($id,DATA_KEY,wp_slash($r));
 must($result||record($id)===$r,'Could not save changes.');
 return $id;
}
function records($args=[]){
 return get_posts($args+['post_type'=>TYPE,'post_status'=>'private','posts_per_page'=>30,'orderby'=>'ID','order'=>'DESC','fields'=>'ids']);
}
function front_action($fn){
 if(!isset($_POST[PAGE]))return '';
 $op=txt(PAGE);$id=absint(txt('tkid'));
 try{
  must(wp_verify_nonce(txt('_tk'),PAGE.$op.$id),'Refresh this page and try again.');
  return note($fn($op,$id));
 }catch(\Throwable $e){return note($e instanceof \RuntimeException?$e->getMessage():'Unable to process the request. Please contact the store.',true);}
}
const TYPE='teraklik_sq_request';
const DATA_KEY='teraklik_sq_data';
function capture($cart){
 must($cart&&!$cart->is_empty(),'Add products to your cart first.');
 $items=[];
 foreach($cart->get_cart() as $row){
  $p=$row['data'];$qty=$row['quantity'];
  must($qty>0&&$qty==(int)$qty,'Use whole quantities.');
  $options=trim(wp_strip_all_tags(html_entity_decode(wc_get_formatted_cart_item_data($row,true),ENT_QUOTES,'UTF-8')));
  $items[]=['id'=>$p->get_id(),'name'=>$p->get_name(),'sku'=>$p->get_sku(),'qty'=>(int)$qty,'attr'=>$row['variation']??[],'details'=>$options,'amount'=>wc_format_decimal($row['line_total'],wc_get_price_decimals())];
 }
 return $items;
}
function qurl($id){return add_query_arg('teraklik_sq_quote',$id,home_url('/'));}
function request_quote($op,$id){
 must(is_user_logged_in(),'Sign in to request a quote.');
 if($op!=='request')return apply_filters('teraklik_q_customer','',$op,$id)?:throw new \RuntimeException('Unsupported action.');
 $uid=get_current_user_id();$items=capture(WC()->cart);
 must(hash_equals(wp_hash(serialize([$items,get_woocommerce_currency()])),txt('snapshot')),'Cart changed. Refresh and check the items again.');
 return lock('new'.$uid,static function()use($uid,$items){
  must(!get_transient('teraklik_sq_recent_'.$uid),'Please wait a minute between requests.');
  $r=['uid'=>$uid,'items'=>$items,'ccy'=>get_woocommerce_currency(),'company'=>substr(txt('company'),0,140),'message'=>substr(txt('message'),0,600),'state'=>'Requested','versions'=>[]];
  $id=save($r);set_transient('teraklik_sq_recent_'.$uid,1,60);
  wp_mail(get_option('admin_email'),'New quotation request #'.$id,admin_url('admin.php?page='.PAGE.'&qid='.$id));
  wp_mail(wp_get_current_user()->user_email,'Your quotation request #'.$id,'Sign in to check your request at '.qurl($id));
  return 'Request #'.$id.' saved. View it below.';
 });
}
function quote_table($r,$prices=null){
 $rows=[];$total=0;
 foreach($r['items'] as $i=>$item){
  $amt=$prices[$i]??$item['amount'];$total+=(float)$amt;
  $rows[]=[$item['sku'],$item['name'],implode(' / ',array_values($item['attr'])).' '.$item['details'],$item['qty'],$amt];
 }
 return table(['SKU','Product','Options','Qty','Line total'],$rows).'<p><b>Merchandise · '.esc($r['ccy'].' '.wc_format_decimal($total,wc_get_price_decimals())).'</b> · Excludes taxes, fees and shipping.</p>';
}
function render_quote($id,$admin=false,$print=false){
 $r=record($id);must(($admin||($print&&manager()))?manager():($r['uid']===get_current_user_id()&&is_user_logged_in()));
 $u=get_userdata($r['uid']);
 echo wp_kses('<article><h2>#'.(int)$id.' · '.esc($r['state']).'</h2><p>'.esc(get_the_date('Y-m-d',$id).' · '.$r['company'].' · '.($u?$u->display_name:'Former customer')).'</p>',allowed());
 if($admin&&$u)echo wp_kses('<p>'.esc($u->user_email).'</p>',allowed());
 echo wp_kses('<p>'.esc($r['message']).'</p><h3>Requested items</h3>'.quote_table($r),allowed());
 do_action('teraklik_q_versions',$id,$r,$admin);
 echo wp_kses('<p><a href="'.esc_url(qurl($id)).'">Open print view / Save PDF</a></p>',allowed());
 if($admin){
  if(!$r['versions'])echo wp_kses(form('state',$id).'<label>Request status<select name="state"><option>Requested</option><option>Replied</option><option>Closed</option></select></label>'.endform('Update'),allowed());
  do_action('teraklik_q_manage',$id,$r);
 }
 echo '</article>';
}
function customer_panel(){
 if(!function_exists('WC'))return '';
 if(!is_user_logged_in())return '<p><a href="'.esc_url(wp_login_url(wc_get_cart_url())).'">Sign in to request a quotation</a></p>';
 ob_start();echo wp_kses(heading().front_action(__NAMESPACE__.'\\request_quote'),allowed());
 if(WC()->cart&&!WC()->cart->is_empty()){
  try{
   $items=capture(WC()->cart);
   echo wp_kses('<article><h3>Request a quote for this cart</h3>'.quote_table(['items'=>$items,'ccy'=>get_woocommerce_currency()]).form('request',0,true).field('snapshot',wp_hash(serialize([$items,get_woocommerce_currency()]))).'<label>Company<input name="company" maxlength="140" value="'.esc_attr(get_user_meta(get_current_user_id(),'billing_company',true)).'"></label><label>Additional requirements<textarea name="message" maxlength="600"></textarea></label>'.endform('Send request').'</article>',allowed());
  }catch(\Throwable $e){echo wp_kses(note($e instanceof \RuntimeException?$e->getMessage():'Unable to display this record.',true),allowed());}
 }
 foreach(records(['author'=>get_current_user_id(),'posts_per_page'=>10]) as $id)echo wp_kses('<p><a href="'.esc_url(qurl($id)).'">Request #'.(int)$id.' · '.esc(record($id)['state']).'</a></p>',allowed());
 echo '</div>';return ob_get_clean();
}
add_shortcode('teraklik_quotes',__NAMESPACE__.'\\customer_panel');
add_filter('the_content',static function($html){
 if(function_exists('is_cart')&&is_cart()&&is_main_query()&&in_the_loop()&&!has_shortcode((string)get_post_field('post_content',get_the_ID()),'teraklik_quotes')&&!is_admin()&&!is_feed())$html.=customer_panel();
 return $html;
},30);
add_action('template_redirect',static function(){
 $quote_id=filter_input(INPUT_GET,'teraklik_sq_quote',FILTER_VALIDATE_INT);
 if($quote_id===null)$quote_id=filter_input(INPUT_GET,'tk_quote',FILTER_VALIDATE_INT);
 if(!$quote_id||!function_exists('WC'))return;
 nocache_headers();if(!is_user_logged_in())auth_redirect();
 $id=absint($quote_id);
 try{$r=record($id);must($r['uid']===get_current_user_id()||manager());}catch(\Throwable $e){wp_die('Quote unavailable.','',['response'=>403]);}
 $msg=front_action(__NAMESPACE__.'\\request_quote');
 echo '<!doctype html><html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Quote #'.(int)$id.'</title>';styles();wp_print_styles([PAGE]);echo '<style>body{max-width:960px;margin:4% auto;padding:15px}@media print{form,a,button,.tknote{display:none}.tkdesk .tkhero strong{color:black}details>article{display:none}}</style>';echo wp_kses(heading().'<h2>'.esc(get_bloginfo('name')).'</h2>'.$msg,allowed());
 render_quote($id,false,true);
 echo '<button class="tkgo" onclick="window.print()">Print / Save PDF</button> &nbsp; <a href="'.esc_url(wc_get_cart_url()).'">Back to cart</a></div></html>';exit;
});
function handle($op,$id){
 return lock('quote'.$id,static function()use($op,$id){
  $r=record($id);
  if($op==='state'){
   must(!$r['versions']&&in_array(txt('state'),['Requested','Replied','Closed'],true));$r['state']=txt('state');save($r,$id);return 'Status updated.';
  }
  return apply_filters('teraklik_q_admin_action','',$op,$id,$r)?:throw new \RuntimeException('Action unavailable.');
 });
}
function screen(){
 echo '<article>Customers can request quotes on the cart page when signed in. Use <code>[teraklik_quotes]</code> on a separate page if your theme replaces the cart. Keep customer pages out of public caches.</article>';
 do_action('teraklik_q_dashboard');
 $id=absint(filter_input(INPUT_GET,'qid',FILTER_VALIDATE_INT)??txt('tkid'));
 if($id){echo wp_kses('<a href="'.esc_url(admin_url('admin.php?page='.PAGE)).'">← All requests</a>',allowed());render_quote($id,true);return;}
 $page=max(1,absint(filter_input(INPUT_GET,'pg',FILTER_VALIDATE_INT)??1));$ids=records(['paged'=>$page]);
 foreach($ids as $id){
  $r=record($id);echo wp_kses('<article><a href="'.esc_url(admin_url('admin.php?page='.PAGE.'&qid='.$id)).'"><b>#'.(int)$id.' · '.esc($r['company']?:'Individual').'</b></a> &nbsp; '.esc($r['state'].' · '.get_the_date('Y-m-d',$id).' · '.count($r['items']).(count($r['items'])===1?' line':' lines')).'</article>',allowed());
 }
 if(!$ids)echo wp_kses(note('No more requests.'),allowed());
 if($page>1)echo wp_kses('<a href="'.esc_url(add_query_arg('pg',$page-1)).'">Newer</a> ',allowed());
 if(count($ids)===30)echo wp_kses('<a href="'.esc_url(add_query_arg('pg',$page+1)).'">Older</a>',allowed());
}
