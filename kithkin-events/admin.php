<?php require 'inc.php';
$p=$_GET['p']??'dash';
if($p=='logout'){session_destroy();header('Location: admin.php?p=login');exit;}
if($p=='login'){$err='';
 if($_SERVER['REQUEST_METHOD']=='POST'){chk();$u=user_by_email(trim($_POST['email']));
  if($u&&password_verify($_POST['pw'],$u['hash'])){session_regenerate_id(true);$_SESSION['u']=$u['name'];header('Location: admin.php');exit;}$err='Email or password is incorrect.';}
 head('Sign in');?><section class="panel narrow"><h1>Sign in to your studio</h1><?php if($err)echo '<p class="note err" role="alert">'.e($err).'</p>';?>
 <form method="post"><input type="hidden" name="t" value="<?=csrf()?>"><label>Email<input type="email" name="email" required autofocus></label><label>Password<input type="password" name="pw" required></label><button class="btn wide">Sign in</button></form><p class="muted">Demo: admin@example.com / admin123</p></section><?php foot();exit;}
if(empty($_SESSION['u'])){header('Location: admin.php?p=login');exit;}
$id=(int)($_GET['id']??0);$eid=(int)($_GET['event']??0);$t=trim($_GET['q']??'');
if($p=='csv'){header('Content-Type:text/csv');header('Content-Disposition:attachment;filename=guests.csv');$o=fopen('php://output','w');fputcsv($o,['Event','Name','Email','Phone','Code','Registered']);
 foreach(guests($eid,$t)as$g)fputcsv($o,[$g['title'],$g['name'],$g['email'],$g['phone'],$g['code'],$g['created']]);exit;}
if($_SERVER['REQUEST_METHOD']=='POST'){chk();$do=$_POST['do']??'';
 if($do=='save'){$f=array_map('trim',$_POST);$miss=[];
  foreach(['title'=>'title','description'=>'description','date'=>'date','start'=>'start time','end'=>'end time','location'=>'location']as$k=>$n)if($f[$k]==='')$miss[]=$n;
  if($f['capacity']<1)$miss[]='max guests';
  if($f['start']!==''&&$f['end']!==''&&$f['end']<=$f['start'])$miss[]='an end time after the start time';
  if($miss){flash('Please fill in: '.implode(', ',$miss).'.');$_SESSION['old']=$f;header('Location: admin.php?p=edit&id='.$id);exit;}
  $pub=$f['status']=='published';
  event_save($id,[$f['title'],$f['category'],$f['description'],$f['date'],$f['start'],$f['end'],$f['location'],(int)$f['capacity'],$f['host'],$pub?'published':'draft']);
  flash($pub?'Event published.':'Draft saved.');header('Location: admin.php?p=events');exit;}
 if($do=='remove'){reg_remove((int)$_POST['rid']);flash('Guest removed.');header('Location: '.($_SERVER['HTTP_REFERER']??'admin.php?p=guests'));exit;}
 if($do=='mail'){$n=0;foreach(guests((int)$_POST['event'])as$g)if(@mail($g['email'],trim($_POST['subject']),trim($_POST['body'])))$n++;flash("Message sent to $n guests.");header('Location: admin.php');exit;}}
if($p=='dash'){head('Overview',1,'dash');echo flash();$all=guests();?>
<h1>Overview</h1><div class="stats"><div><b><?=upcoming_count()?></b>Upcoming events</div><div><b><?=count($all)?></b>Registered guests</div></div>
<section class="panel"><h2>Latest registrations</h2><?php if(!$all)empty_state('No registrations yet','They appear here the moment someone signs up.');else{?><div class="tw"><table><tr><th>Event<th>Guest<th>Email<th>Registered</tr><?php foreach(array_slice($all,0,6)as$g)echo '<tr><td>'.e($g['title']).'<td>'.e($g['name']).'<td>'.e($g['email']).'<td>'.e($g['created']).'</tr>';?></table></div><?php }?></section>
<section class="panel"><h2>Email your guests</h2><form method="post"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="mail">
<label>To<select name="event"><option value="0">Everyone registered</option><?php foreach(events_all()as$x)echo '<option value="'.$x['id'].'">'.e($x['title']).'</option>';?></select></label>
<label>Subject<input name="subject" required></label><label>Message<textarea name="body" rows="4" required></textarea></label><button class="btn" onclick="return confirm('Send this email now?')">Send email</button></form></section><?php foot();exit;}
if($p=='events'){$evs=events_all();head('Events',1,'events');echo flash();?><div class="row"><h1>Events</h1><a class="btn" href="admin.php?p=edit">New event</a></div>
<?php if(!$evs)empty_state('No events yet','Create your first gathering to start taking registrations.');else{?><div class="tw"><table><tr><th>Event<th>Date<th>Seats<th>Status<th></tr><?php foreach($evs as$x)echo '<tr><td><b>'.e($x['title']).'</b><br><small>'.e($x['location']).'</small><td>'.e($x['date']).'<td>'.$x['taken'].' / '.$x['capacity'].'<td><span class="pill '.e($x['status']).'">'.e($x['status']).'</span><td class="nw"><a href="admin.php?p=edit&id='.$x['id'].'">Edit</a> · <a href="admin.php?p=guests&event='.$x['id'].'">Guests</a>'.($x['status']=='published'?' · <a href="event.php?id='.$x['id'].'">View</a>':'').'</tr>';?></table></div><?php }foot();exit;}
if($p=='edit'){$x=['title'=>'','category'=>CATS[0],'description'=>'','date'=>'','start'=>'10:00','end'=>'12:00','location'=>'','capacity'=>20,'host'=>$_SESSION['u'],'status'=>'draft'];
 if($id)$x=event_get($id)?:$x;
 if(!empty($_SESSION['old'])){$x=array_merge($x,$_SESSION['old']);unset($_SESSION['old']);}
 foreach(['start','end']as$k)$x[$k]=substr($x[$k],0,5);
 head($id?'Edit event':'New event',1,'events');echo flash();?><h1><?=$id?'Edit event':'New event'?></h1>
<form method="post" class="panel"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="save">
<label>Title<input name="title" value="<?=e($x['title'])?>" required></label>
<label>Category<select name="category"><?php foreach(CATS as$k)echo '<option'.($x['category']==$k?' selected':'').'>'.e($k).'</option>';?></select></label>
<label>Description<textarea name="description" rows="4" required><?=e($x['description'])?></textarea></label>
<div class="cols"><label>Date<input type="date" name="date" value="<?=e($x['date'])?>" required></label><label>Starts<input type="time" name="start" value="<?=e($x['start'])?>" required></label><label>Ends<input type="time" name="end" value="<?=e($x['end'])?>" required></label></div>
<label>Location<input name="location" value="<?=e($x['location'])?>" required></label>
<div class="cols"><label>Max guests<input type="number" min="1" name="capacity" value="<?=e($x['capacity'])?>" required></label><label>Host<input name="host" value="<?=e($x['host'])?>"></label>
<label>Status<select name="status"><option value="draft"<?=$x['status']=='draft'?' selected':''?>>Draft (hidden)</option><option value="published"<?=$x['status']=='published'?' selected':''?>>Published (visible)</option></select></label></div>
<div class="row"><a href="admin.php?p=events">Cancel</a><button class="btn">Save event</button></div></form><?php foot();exit;}
if($p=='guests'){$g=guests($eid,$t);head('Guests',1,'guests');echo flash();?><div class="row"><h1>Guests</h1><a class="btn ghost" href="admin.php?p=csv&event=<?=$eid?>&q=<?=urlencode($t)?>">Download CSV</a></div>
<form class="search"><input type="hidden" name="p" value="guests"><input name="q" value="<?=e($t)?>" placeholder="Search name, email or code" aria-label="Search guests"><select name="event" aria-label="Event" onchange="this.form.submit()"><option value="0">All events</option><?php foreach(events_all()as$x)echo '<option value="'.$x['id'].'"'.($eid==$x['id']?' selected':'').'>'.e($x['title']).'</option>';?></select><button class="btn">Search</button></form>
<?php if(!$g)empty_state('No guests found','Registrations appear here as soon as someone signs up.');else{?><div class="tw"><table><tr><th>Guest<th>Email<th>Event<th>Code<th></tr>
<?php foreach($g as$r)echo '<tr><td>'.e($r['name']).'<td>'.e($r['email']).'<td>'.e($r['title']).'<td><code>'.e($r['code']).'</code><td><form method="post" onsubmit="return confirm(\'Remove this guest?\')"><input type="hidden" name="t" value="'.csrf().'"><input type="hidden" name="do" value="remove"><input type="hidden" name="rid" value="'.$r['id'].'"><button class="link">Remove</button></form></tr>';?></table></div><p class="muted"><?=count($g)?> guests</p><?php }foot();}
