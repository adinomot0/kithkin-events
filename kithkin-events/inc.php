<?php
session_start();require __DIR__.'/data.php';
const CATS=['Ceramic Arts','Culinary','Outdoor','Printmaking & Paper','Mindful Living'];
const APP_NAME='Hearthwell';   // change the whole site's name here
const CODE_PREFIX='HW-';       // ticket codes will look like HW-A1B2C3
function e($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function csrf(){return $_SESSION['t']??=bin2hex(random_bytes(16));}
function chk(){if(!hash_equals(csrf(),$_POST['t']??''))die('Your session expired. Go back, refresh and try again.');}
function flash($m=null){if($m){$_SESSION['f']=$m;return;}$f=$_SESSION['f']??'';unset($_SESSION['f']);return $f?'<p class="toast" role="status">'.e($f).'</p>':'';}
function left($x){return max(0,$x['capacity']-$x['taken']);}
function when($x){return date('D, M j, Y',strtotime($x['date'])).' · '.date('g:i A',strtotime($x['start'])).'–'.date('g:i A',strtotime($x['end']));}
function field($label,$name,$val,$err,$type='text',$opt='',$hint='',$ac=''){$m=$err[$name]??'';
 return '<label>'.e($label).($opt?' <i>'.$opt.'</i>':'').'<input type="'.$type.'" name="'.$name.'" value="'.e($val).'" autocomplete="'.$ac.'"'.($m?' aria-invalid="true"':'').($opt?'':' required').'>'.($m?'<small class="bad">'.e($m).'</small>':($hint?'<small>'.e($hint).'</small>':'')).'</label>';}
function head($t,$admin=false,$cur=''){
 echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($t).' | '.e(APP_NAME).'</title><link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/style.css?v='.filemtime(__DIR__.'/assets/style.css').'"><body class="'.($admin?'adm':'pub').'"><a class="skip" href="#main">Skip to content</a>';
 if(!$admin){echo '<header class="top"><a class="brand" href="index.php">'.e(APP_NAME).'</a><nav><a href="index.php">Events</a><a class="btn sm" href="admin.php">Organizer</a></nav></header><main id="main" class="wrap">';return;}
 $GLOBALS['adm']=1;echo '<div class="shell"><aside><a class="brand" href="admin.php">Organizer Studio</a><nav>';
 foreach(['dash'=>'Overview','events'=>'Events','guests'=>'Guests']as$k=>$v)echo '<a href="admin.php?p='.$k.'"'.($cur==$k?' class="on" aria-current="page"':'').'>'.$v.'</a>';
 echo '</nav><a href="index.php">← Public site</a><a href="admin.php?p=logout">Log out</a><div class="who">Signed in as '.e($_SESSION['u']??'').'</div></aside><main id="main" class="wrap">';}
function foot(){echo '</main>'.(isset($GLOBALS['adm'])?'</div>':'').'<footer>© '.date('Y').' '.e(APP_NAME).'</footer>';}
function empty_state($h,$p){echo '<div class="empty"><h2>'.e($h).'</h2><p>'.$p.'</p></div>';}