<?php // ALL SQL LIVES HERE. Pages call these functions and never touch the database directly.
function db(){static $db;if($db)return $db;$c=require __DIR__.'/config.php';
 try{$db=new PDO("sqlsrv:Server={$c['host']};Database={$c['name']};TrustServerCertificate=1",$c['user'],$c['pass']);}
 catch(PDOException $x){error_log($x->getMessage());http_response_code(500);die('Cannot connect to the database. Check config.php and the pdo_sqlsrv driver.');}
 $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);install($db);return $db;}
function q($sql,$a=[]){$s=db()->prepare($sql);$s->execute($a);return $s;}
function install($db){
 $db->exec("IF OBJECT_ID('users','U') IS NULL CREATE TABLE users(id INT IDENTITY PRIMARY KEY,name NVARCHAR(100),email NVARCHAR(255) UNIQUE,hash NVARCHAR(255))");
 $db->exec("IF OBJECT_ID('events','U') IS NULL CREATE TABLE events(id INT IDENTITY PRIMARY KEY,title NVARCHAR(200),category NVARCHAR(60),description NVARCHAR(MAX),[date] DATE,[start] TIME(0),[end] TIME(0),location NVARCHAR(200),capacity INT,host NVARCHAR(100),status NVARCHAR(20) DEFAULT 'draft')");
 $db->exec("IF OBJECT_ID('registrations','U') IS NULL CREATE TABLE registrations(id INT IDENTITY PRIMARY KEY,event_id INT,name NVARCHAR(100),email NVARCHAR(255),phone NVARCHAR(40),code NVARCHAR(20) UNIQUE,created DATETIME2(0) DEFAULT SYSDATETIME(),cancelled INT DEFAULT 0,CONSTRAINT uq_reg UNIQUE(event_id,email))");
 if($db->query("SELECT COUNT(*) FROM users")->fetchColumn())return;
 $db->prepare("INSERT INTO users(name,email,hash)VALUES('Organizer','admin@example.com',?)")->execute([password_hash('admin123',PASSWORD_DEFAULT)]);
 $i=$db->prepare("INSERT INTO events(title,category,description,[date],[start],[end],location,capacity,host,status)VALUES(?,?,?,?,?,?,?,?,?,'published')");
 foreach([['Ceramic Glazing & Form Masterclass','Ceramic Arts','Hands-on glazing and trimming. Materials and aprons provided.',7,'10:00','13:00','Studio A, Downtown Arts',24,'Elena Rostova'],
  ['Wild Foraging & Botanical Distillation','Outdoor','A guided walk and distilling demo. Wear sturdy shoes.',14,'08:30','12:00','Highwood Forest Ridge',20,'Soren Lindqvist'],
  ['Morning Tea & Silent Journaling','Mindful Living','Forty-five quiet minutes with oolong and a notebook.',21,'09:00','10:30','Zen Courtyard',15,'Kenji Takahashi']] as $r)
  $i->execute([$r[0],$r[1],$r[2],date('Y-m-d',strtotime("+$r[3] days")),$r[4],$r[5],$r[6],$r[7],$r[8]]);}
const EV="SELECT e.*,(SELECT COUNT(*) FROM registrations r WHERE r.event_id=e.id AND r.cancelled=0) taken FROM events e";
function events_public($t='',$c=''){$s=EV." WHERE e.status='published' AND e.[date]>=CAST(GETDATE() AS DATE)";$a=[];
 if($t){$s.=" AND (e.title LIKE ? OR e.location LIKE ? OR e.host LIKE ?)";$a=["%$t%","%$t%","%$t%"];}
 if($c){$s.=" AND e.category=?";$a[]=$c;}return q($s." ORDER BY e.[date],e.[start]",$a)->fetchAll();}
function event_public($id){return q(EV." WHERE e.id=? AND e.status='published'",[$id])->fetch()?:null;}
function event_get($id){return q(EV." WHERE e.id=?",[$id])->fetch()?:null;}
function events_all(){return q(EV." ORDER BY e.[date] DESC")->fetchAll();}
function event_save($id,$d){
 if($id){$d[]=$id;q("UPDATE events SET title=?,category=?,description=?,[date]=?,[start]=?,[end]=?,location=?,capacity=?,host=?,status=? WHERE id=?",$d);}
 else q("INSERT INTO events(title,category,description,[date],[start],[end],location,capacity,host,status)VALUES(?,?,?,?,?,?,?,?,?,?)",$d);}
function seats_taken($id){return (int)q("SELECT COUNT(*) FROM registrations WHERE event_id=? AND cancelled=0",[$id])->fetchColumn();}
function reg_find($eid,$email){return q("SELECT * FROM registrations WHERE event_id=? AND email=?",[$eid,$email])->fetch()?:null;}
function reg_by_code($code,$eid){return q("SELECT * FROM registrations WHERE code=? AND event_id=? AND cancelled=0",[$code,$eid])->fetch()?:null;}
function reg_create($eid,$n,$e,$p,$code){q("INSERT INTO registrations(event_id,name,email,phone,code)VALUES(?,?,?,?,?)",[$eid,$n,$e,$p,$code]);}
function reg_revive($eid,$n,$e,$p,$code){q("UPDATE registrations SET cancelled=0,code=?,name=?,phone=? WHERE event_id=? AND email=?",[$code,$n,$p,$eid,$e]);}
function reg_cancel($code,$eid){q("UPDATE registrations SET cancelled=1 WHERE code=? AND event_id=?",[$code,$eid]);}
function reg_remove($id){q("UPDATE registrations SET cancelled=1 WHERE id=?",[$id]);}
function guests($eid=0,$t=''){$s="SELECT r.*,e.title FROM registrations r JOIN events e ON e.id=r.event_id WHERE r.cancelled=0";$a=[];
 if($eid){$s.=" AND r.event_id=?";$a[]=$eid;}if($t){$s.=" AND (r.name LIKE ? OR r.email LIKE ? OR r.code LIKE ?)";array_push($a,"%$t%","%$t%","%$t%");}
 return q($s." ORDER BY r.created DESC",$a)->fetchAll();}
function upcoming_count(){return (int)q("SELECT COUNT(*) FROM events WHERE status='published' AND [date]>=CAST(GETDATE() AS DATE)")->fetchColumn();}
function user_by_email($e){return q("SELECT * FROM users WHERE email=?",[$e])->fetch()?:null;}
