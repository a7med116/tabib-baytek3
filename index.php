<?php
/*************************************************
 * طبيب بيتك - index.php (واجهة + API داخلي)
 * متطلبات: PHP 8+ مع PDO MySQL
 *************************************************/
const DB_HOST='127.0.0.1'; const DB_NAME='tabib_beitak';
const DB_USER='root'; const DB_PASS='';
const APP_NAME='طبيب بيتك';

header_remove('X-Powered-By'); mb_internal_encoding('UTF-8');

/** اتصال PDO */
function db(): PDO {
  static $pdo=null;
  if($pdo===null){
    $dsn = 'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4';
    $pdo=new PDO($dsn,DB_USER,DB_PASS,[
      PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    ]);
  }
  return $pdo;
}
function json_out($data,$code=200){ http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
function str_clean(?string $s): string{ $s=$s??''; $s=trim($s); return mb_substr($s,0,500); }

$action=$_REQUEST['action']??'';
if($action){
  try{
    switch($action){

      /* التخصصات */
      case 'specialties': {
        $rows=db()->query("SELECT id,name FROM specialties ORDER BY name")->fetchAll();
        json_out(['ok'=>true,'results'=>$rows]);
      }

      /* البحث في الأمراض */
      case 'search_diseases':{
        $q=str_clean($_GET['q']??''); $spec=str_clean($_GET['specialty']??''); $icd=str_clean($_GET['icd']??'');
        $sql="SELECT d.id,d.name,d.description,d.icd_code,s.name AS specialty
              FROM diseases d LEFT JOIN specialties s ON s.id=d.specialty_id WHERE 1=1";
        $bind=[];
        if($q!==''){ $sql.=" AND (d.name LIKE :q OR d.description LIKE :q)"; $bind[':q']="%$q%"; }
        if($spec!=='' && $spec!=='جميع التخصصات'){ $sql.=" AND s.name=:spec"; $bind[':spec']=$spec; }
        if($icd!==''){ $sql.=" AND d.icd_code LIKE :icd"; $bind[':icd']="%$icd%"; }
        $sql.=" ORDER BY d.name LIMIT 150";
        $st=db()->prepare($sql); $st->execute($bind); $rows=$st->fetchAll();
        if($rows){
          $ids=implode(',',array_map('intval',array_column($rows,'id')));
          $tx=db()->query("SELECT disease_id,summary FROM treatments WHERE disease_id IN ($ids)")->fetchAll();
          $map=[]; foreach($tx as $t){ $map[$t['disease_id']]=$t['summary']; }
          foreach($rows as &$r){ $r['treatment']=$map[$r['id']]??null; }
        }
        json_out(['ok'=>true,'results'=>$rows,'count'=>count($rows)]);
      }

      /* التشخيص بالأعراض */
      case 'diagnose':{
        $sym=str_clean($_POST['symptoms']??$_GET['symptoms']??'');
        if($sym==='') json_out(['ok'=>false,'error'=>'اكتب الأعراض مفصولة بفواصل.'],422);
        $input=array_filter(array_map(fn($x)=>mb_strtolower(trim($x)),explode(',',$sym)));
        if(!$input) json_out(['ok'=>false,'error'=>'لا توجد أعراض صالحة.'],422);

        // مطابقة الأعراض المسجّلة
        $inQ=implode(',',array_fill(0,count($input),'?'));
        $st=db()->prepare("SELECT id,name FROM symptoms WHERE LOWER(name) IN ($inQ)");
        $st->execute($input); $symRows=$st->fetchAll();
        $symIds=$symRows?array_column($symRows,'id'):[]; $out=[];

        if($symIds){
          $inIds=implode(',',array_fill(0,count($symIds),'?'));
          $sql="SELECT ds.disease_id, SUM(ds.weight) AS score
                FROM disease_symptom ds WHERE ds.symptom_id IN ($inIds)
                GROUP BY ds.disease_id ORDER BY score DESC LIMIT 10";
          $st=db()->prepare($sql); $st->execute($symIds); $scored=$st->fetchAll();

          if($scored){
            $ids=implode(',',array_map('intval',array_column($scored,'disease_id')));
            $info=db()->query("SELECT d.id,d.name,d.description,d.icd_code,s.name AS specialty
                               FROM diseases d LEFT JOIN specialties s ON s.id=d.specialty_id
                               WHERE d.id IN ($ids)")->fetchAll();
            $map=[]; foreach($info as $r){ $map[$r['id']]=$r; }
            $tx=db()->query("SELECT disease_id,summary FROM treatments WHERE disease_id IN ($ids)")->fetchAll();
            $mapTx=[]; foreach($tx as $t){ $mapTx[$t['disease_id']]=$t['summary']; }
            foreach($scored as $row){
              $d=$map[$row['disease_id']]??null; if(!$d) continue;
              $out[]=['name'=>$d['name'],'icd_code'=>$d['icd_code'],'specialty'=>$d['specialty'],'description'=>$d['description'],'treatment'=>$mapTx[$row['disease_id']]??null,'score'=>(int)$row['score']];
            }
          }
        }

        // ذكاء اصطناعي مجاني مبسط (قواعد + كلمات مفتاحية) كاقتراح إضافي
        $ai_tip=null; $lower=mb_strtolower(implode(' ',$input));
        if(str_contains($lower,'حمى')||str_contains($lower,'حرارة')) $ai_tip='الحمى قد تشير لعدوى. راقب الحرارة واشرب سوائل، وإن استمرت أو ظهرت أعراض إنذار راجع الطوارئ.';
        elseif(str_contains($lower,'سعال')&&str_contains($lower,'جاف')) $ai_tip='السعال الجاف قد يرتبط بحساسية/ربو/فيروس. تجنّب المهيجات واستشر طبيب صدرية لو صاحبَه صفير.';
        elseif(str_contains($lower,'عطش')||str_contains($lower,'تبول')) $ai_tip='العطش والتبول المتكرر قد يشيران لارتفاع السكر. يُنصح بقياس سكر صائم ومراجعة باطنة/غدد.';
        elseif(str_contains($lower,'صداع')&&str_contains($lower,'دوخة')) $ai_tip='الصداع مع الدوخة قد يرتبط بضغط/جفاف/أسباب أخرى. افحص الضغط واشرب سوائل واستشر طبيب عند اللزوم.';

        json_out(['ok'=>true,'query'=>$input,'results'=>$out,'ai_tip'=>$ai_tip]);
      }

      /* الاشتراك المبسّط */
      case 'subscribe':{
        $name=str_clean($_POST['name']??''); $email=str_clean($_POST['email']??''); $plan=str_clean($_POST['plan']??'basic');
        $prices=['basic'=>20.00,'pro'=>35.00,'premium'=>50.00]; if(!isset($prices[$plan])) $plan='basic';
        if($email==='') json_out(['ok'=>false,'error'=>'البريد مطلوب.'],422);
        $pdo=db(); $pdo->beginTransaction();
        try{
          $st=$pdo->prepare("SELECT id FROM users WHERE email=?"); $st->execute([$email]); $uid=$st->fetchColumn();
          if(!$uid){ $st=$pdo->prepare("INSERT INTO users(name,email) VALUES(?,?)"); $st->execute([$name?:null,$email]); $uid=(int)$pdo->lastInsertId(); }
          $starts=(new DateTime('now'))->format('Y-m-d H:i:s'); $ends=(new DateTime('+30 days'))->format('Y-m-d H:i:s');
          $st=$pdo->prepare("INSERT INTO subscriptions(user_id,plan,price_egp,starts_at,ends_at,status) VALUES(?,?,?,?,?,'active')");
          $st->execute([$uid,$plan,$prices[$plan],$starts,$ends]);
          $pdo->commit();
          json_out(['ok'=>true,'user_id'=>$uid,'plan'=>$plan,'price_egp'=>$prices[$plan],'starts_at'=>$starts,'ends_at'=>$ends]);
        }catch(Throwable $e){ $pdo->rollBack(); json_out(['ok'=>false,'error'=>'فشل الاشتراك.'],500); }
      }

      /* تذكرة دعم */
      case 'support_ticket':{
        $name=str_clean($_POST['name']??''); $email=str_clean($_POST['email']??''); $subject=str_clean($_POST['subject']??'مشكلة عامة'); $body=trim($_POST['body']??'');
        if($email===''||$body==='') json_out(['ok'=>false,'error'=>'البريد وشرح المشكلة مطلوبان.'],422);
        $st=db()->prepare("INSERT INTO tickets(name,email,subject,body) VALUES(?,?,?,?)"); $st->execute([$name?:null,$email,$subject,$body]);
        json_out(['ok'=>true,'ticket_id'=>(int)db()->lastInsertId()]);
      }

      /* دردشة + رد AI مبسط */
      case 'chat_post':{
        $email=str_clean($_POST['email']??''); $msg=trim($_POST['message']??'');
        if($email===''||$msg==='') json_out(['ok'=>false,'error'=>'البريد والرسالة مطلوبان.'],422);
        $pdo=db(); $st=$pdo->prepare("SELECT id FROM users WHERE email=?"); $st->execute([$email]); $uid=(int)($st->fetchColumn()?:0);
        if(!$uid){ $st=$pdo->prepare("INSERT INTO users(email) VALUES(?)"); $st->execute([$email]); $uid=(int)$pdo->lastInsertId(); }
        $st=$pdo->prepare("INSERT INTO chats(user_id,channel,message,is_doctor) VALUES(?,?,?,0)"); $st->execute([$uid,'text',$msg]);

        $lower=mb_strtolower($msg); $reply="هذه إجابة تعليمية لا تغني عن الطبيب. صف لي الأعراض ومدتها وشدتها.";
        if(str_contains($lower,'طفل')||str_contains($lower,'ابني')) $reply="بالنسبة للأطفال: راقب الحرارة، السوائل، علامات الخطر (خمول شديد/تنهّد/زرقة). أخبرني بالعمر والوزن والأعراض.";
        if(str_contains($lower,'ألم')&&str_contains($lower,'صدر')) $reply="ألم الصدر قد يكون خطيرًا. إذا كان مع ضيق نفس/تعرق/ألم يمتد للذراع الأيسر اتصل بالطوارئ فورًا.";
        $st=$pdo->prepare("INSERT INTO chats(user_id,channel,message,is_doctor) VALUES(?,?,?,1)"); $st->execute([$uid,'text',$reply]);
        json_out(['ok'=>true,'user_id'=>$uid,'reply'=>$reply]);
      }

      /* أقرب مستشفيات (هارفرسين) */
      case 'hospitals_near':{
        $lat=(float)($_GET['lat']??0); $lng=(float)($_GET['lng']??0); $km=(float)($_GET['km']??50);
        if(!$lat && !$lng) json_out(['ok'=>false,'error'=>'إحداثيات غير صالحة.'],422);
        $sql="SELECT id,name,governorate,address,phone,latitude,longitude,
              ( 6371 * ACOS( COS(RADIANS(:lat)) * COS(RADIANS(latitude))
                * COS(RADIANS(longitude)-RADIANS(:lng)) + SIN(RADIANS(:lat)) * SIN(RADIANS(latitude)) ) ) AS distance_km
              FROM hospitals WHERE latitude IS NOT NULL AND longitude IS NOT NULL
              HAVING distance_km <= :km ORDER BY distance_km ASC LIMIT 100";
        $st=db()->prepare($sql); $st->execute([':lat'=>$lat,':lng'=>$lng,':km'=>$km]); $rows=$st->fetchAll();
        json_out(['ok'=>true,'count'=>count($rows),'results'=>$rows]);
      }

      /* أسعار الخطط */
      case 'plans':{
        json_out(['ok'=>true,'results'=>[
          ['code'=>'basic','name'=>'الأساسية','price_egp'=>20],
          ['code'=>'pro','name'=>'المتقدمة','price_egp'=>35],
          ['code'=>'premium','name'=>'الشاملة','price_egp'=>50],
        ]]);
      }

      default: json_out(['ok'=>false,'error'=>'Unknown action'],404);
    }
  }catch(Throwable $e){ json_out(['ok'=>false,'error'=>'Server error','detail'=>$e->getMessage()],500); }
}

/* إن لم توجد action → اعرض الواجهة */
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <title><?= APP_NAME ?> | منصة طبية شاملة</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="قاعدة أمراض، تشخيص بالأعراض، دردشة، اشتراكات، وخريطة مستشفيات مصر.">
  <link rel="stylesheet" href="styles.css">
  <!-- Leaflet for maps -->
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
  <div class="topbar">⚕ تنبيه: هذه المنصة لا تغني عن مراجعة الطبيب. في الطوارئ اتصل 123 فورًا.</div>

  <header class="site-header container">
    <a class="brand" href="#"><span class="brand-mark">طبيب</span><span class="brand-accent">بيتك</span></a>
    <nav class="main-nav">
      <a href="#diagnosis">التشخيص</a>
      <a href="#database">قاعدة الأمراض</a>
      <a href="#chat">الدردشة والاشتراكات</a>
      <a href="#support">الدعم الفني</a>
      <a href="#map">المستشفيات</a>
      <a href="#emergency" class="btn-emergency">الطوارئ</a>
    </nav>
  </header>

  <main class="container">
    <!-- التشخيص -->
    <section id="diagnosis" class="section">
      <div class="section-head">
        <h2>التشخيص المبدئي بالأعراض</h2>
        <p class="muted">اكتب الأعراض مفصولة بفواصل (مثال: حمى، سعال جاف، ضيق نفس).</p>
      </div>
      <div class="card form-grid">
        <label class="form-field form-col-2">
          <span>الأعراض</span>
          <input id="symptomsInput" type="text" placeholder="عطش زائد، تبول متكرر، تعب عام">
        </label>
        <div class="form-actions form-col-2">
          <button class="btn btn-primary" id="diagnoseBtn">تحليل الأعراض</button>
          <button class="btn btn-outline" id="clearDiag">مسح</button>
        </div>
        <div id="diagResult" class="form-col-2"></div>
      </div>
    </section>

    <!-- قاعدة البيانات -->
    <section id="database" class="section">
      <div class="section-head"><h2>قاعدة بيانات الأمراض</h2></div>
      <div class="card">
        <form id="dbForm" class="db-search" onsubmit="return false;">
          <input id="q" type="search" placeholder="ابحث عن مرض...">
          <select id="spec"><option>جميع التخصصات</option></select>
          <input id="icd" type="text" placeholder="رمز ICD (اختياري)">
          <button class="btn btn-primary" id="searchBtn" type="button">بحث</button>
        </form>
        <div class="table-wrap">
          <div class="table-header"><span>المرض</span><span>الوصف المختصر</span><span>العلاج المقترح</span><span>التخصص</span><span>ICD</span></div>
          <div id="rows"></div>
        </div>
      </div>
    </section>

    <!-- الاشتراكات + الدردشة -->
    <section id="chat" class="section">
      <div class="section-head"><h2>الدردشة مع الطبيب والاشتراكات</h2><p class="muted">خطط تبدأ من 20 جنيه/شهر.</p></div>
      <div class="plans">
        <article class="plan-card"><header><h3>الأساسية</h3><p><strong>20</strong> جنيه/شهر</p></header><button class="btn btn-primary" onclick="subscribe('basic')">اشترك</button></article>
        <article class="plan-card plan-featured"><header><div class="badge">الأكثر اختيارًا</div><h3>المتقدمة</h3><p><strong>35</strong> جنيه/شهر</p></header><button class="btn btn-primary" onclick="subscribe('pro')">اشترك</button></article>
        <article class="plan-card"><header><h3>الشاملة</h3><p><strong>50</strong> جنيه/شهر</p></header><button class="btn btn-primary" onclick="subscribe('premium')">اشترك</button></article>
      </div>

      <div class="card">
        <div class="form-grid">
          <label class="form-field"><span>اسمك</span><input id="chatName" type="text" placeholder="اختياري"></label>
          <label class="form-field"><span>بريدك</span><input id="chatEmail" type="email" placeholder="name@example.com"></label>
          <label class="form-field form-col-2"><span>رسالتك</span><input id="chatMsg" type="text" placeholder="اكتب سؤالك الصحي..."></label>
          <div class="form-actions form-col-2"><button class="btn btn-outline" id="sendChat">إرسال</button></div>
          <div id="chatOut" class="form-col-2"></div>
        </div>
      </div>
    </section>

    <!-- الدعم -->
    <section id="support" class="section">
      <div class="section-head"><h2>الدعم الفني</h2></div>
      <div class="card form-grid">
        <label class="form-field"><span>الاسم</span><input id="supName" type="text"></label>
        <label class="form-field"><span>البريد</span><input id="supEmail" type="email"></label>
        <label class="form-field"><span>الموضوع</span><input id="supSubject" type="text" placeholder="مثال: مشكلة في الاشتراك"></label>
        <label class="form-field form-col-2"><span>وصف المشكلة</span><textarea id="supBody" rows="4"></textarea></label>
        <div class="form-actions form-col-2"><button class="btn btn-primary" id="sendTicket">إرسال</button></div>
        <div id="supOut" class="form-col-2"></div>
      </div>
    </section>

    <!-- المستشفيات -->
    <section id="map" class="section">
      <div class="section-head"><h2>خريطة المستشفيات (قريبة منك)</h2><p class="muted">نستخدم موقعك لاقتراح أقرب مستشفى.</p></div>
      <div class="map-layout card">
        <div id="mapid" class="map-placeholder"></div>
        <aside>
          <div class="form-grid">
            <label class="form-field"><span>المسافة (كم)</span><input id="km" type="number" value="50"></label>
            <div class="form-actions"><button class="btn btn-outline" id="findHosp">اعثر على الأقرب</button></div>
          </div>
          <div id="hospOut" style="margin-top:10px"></div>
        </aside>
      </div>
    </section>

    <!-- الطوارئ -->
    <section id="emergency" class="section">
      <div class="card">
        <h2>أرقام الطوارئ في مصر</h2>
        <ul class="emergency-grid">
          <li><span class="badge">الإسعاف</span><strong>123</strong></li>
          <li><span class="badge">النجدة</span><strong>122</strong></li>
          <li><span class="badge">المطافئ</span><strong>180</strong></li>
          <li><span class="badge">الكهرباء</span><strong>121</strong></li>
          <li><span class="badge">الغاز</span><strong>129</strong></li>
        </ul>
        <p class="muted">لأي أعراض شديدة أو طارئة: اتصل فورًا.</p>
      </div>
    </section>
  </main>

  <footer class="container" style="padding:20px 0;color:#475569">
    <small>© <?= date('Y') ?> <?= APP_NAME ?> — منصة معلومات طبية لا تغني عن مراجعة الطبيب.</small>
  </footer>

  <!-- مكتبة Leaflet -->
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
  <script src="script.js"></script>
</body>
</html>
