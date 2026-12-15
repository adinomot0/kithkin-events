<?php // No SQL lives in this project. Every call below runs a stored procedure that is defined in SQL Server (SSMS).
function db(){static $db;if($db)return $db;$c=require __DIR__.'/config.php';
 try{$db=new PDO("sqlsrv:Server={$c['host']};Database={$c['name']};TrustServerCertificate=1",$c['user'],$c['pass']);
  $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);}
 catch(PDOException $x){error_log($x->getMessage());http_response_code(500);die('Cannot connect to the database. Check config.php and the pdo_sqlsrv driver.');}
 try{$st=$db->query("EXEC dbo.sp_stats");$s=$st->fetch();$st->closeCursor();}
 catch(PDOException $x){error_log($x->getMessage());die('Database not set up yet. Run database.sql and new_procedures.sql in SSMS first.');}
 if(!$s['organizers']){$u=$db->prepare("EXEC dbo.sp_user_create ?,?,?");$u->execute(['Organizer','admin@example.com',password_hash('admin123',PASSWORD_DEFAULT)]);$u->closeCursor();}
 return $db;}
function sp($name,$a=[]){$s=db()->prepare("EXEC dbo.$name ".implode(',',array_fill(0,count($a),'?')));$s->execute($a);return $s;}
function events_public($t='',$c=''){return sp('sp_events_public',[$t,$c])->fetchAll();}
function event_public($id){return sp('sp_event_get',[$id,1])->fetch()?:null;}
function event_get($id){return sp('sp_event_get',[$id,0])->fetch()?:null;}
function events_all(){return sp('sp_events_all')->fetchAll();}
function event_save($id,$d){sp('sp_event_save',array_merge([$id],$d));}
function seats_taken($id){return (int)sp('sp_seats_taken',[$id])->fetchColumn();}
function register($eid,$n,$e,$p,$code){return sp('sp_register',[$eid,$n,$e,$p,$code])->fetch();}
function reg_by_code($code,$eid){return sp('sp_reg_by_code',[$code,$eid])->fetch()?:null;}
function reg_cancel($code,$eid){sp('sp_cancel_registration',[$code,$eid]);}
function reg_remove($id){sp('sp_remove_guest',[$id]);}
function guests($eid=0,$t=''){return sp('sp_guests',[$eid,$t])->fetchAll();}
function upcoming_count(){return (int)sp('sp_stats')->fetchColumn();}
function user_by_email($e){return sp('sp_user_get',[$e])->fetch()?:null;}
