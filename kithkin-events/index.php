<?php require 'inc.php';
$t=trim($_GET['q']??'');$c=$_GET['c']??'';$ev=events_public($t,$c);head('Events');?>
<section class="hero"><h1>Gatherings worth showing up for</h1><p>Pick an event, enter your name and email, and your pass appears right away. No account needed.</p>
<form class="search" role="search"><input name="q" value="<?=e($t)?>" placeholder="Search by title, place or host" aria-label="Search events"><select name="c" aria-label="Category" onchange="this.form.submit()"><option value="">All categories</option><?php foreach(CATS as$k)echo '<option'.($c==$k?' selected':'').'>'.e($k).'</option>';?></select><button class="btn">Search</button></form></section>
<?php if(!$ev)empty_state('No gatherings match','Try a different word or <a href="index.php">clear the filters</a>.');?>
<div class="grid"><?php foreach($ev as$x):$l=left($x);$pct=min(100,round($x['taken']/max(1,$x['capacity'])*100));?>
<article class="card"><div class="head"><time class="dt" datetime="<?=e($x['date'])?>"><b><?=date('j',strtotime($x['date']))?></b><?=date('M',strtotime($x['date']))?></time><span class="tag"><?=e($x['category'])?></span></div>
<h2><a href="event.php?id=<?=$x['id']?>"><?=e($x['title'])?></a></h2><p class="muted"><?=e(when($x))?><br><?=e($x['location'])?></p><p><?=e($x['description'])?></p>
<div class="bar" aria-hidden="true"><i style="width:<?=$pct?>%"></i></div>
<div class="row"><span class="seats <?=$l<1?'full':($l<=5?'low':'')?>"><?=$l<1?'Fully booked':$l.' seats left'?></span><a class="btn sm" href="event.php?id=<?=$x['id']?>"><?=$l<1?'View':'Register'?></a></div></article><?php endforeach;?></div>
<?php foot();
