<?php
require_once __DIR__.'/config.php';

$page = $_GET['page'] ?? (current_user() ? 'dashboard' : 'welcome');
$u = current_user();

if (isset($_GET['lang']) && in_array($_GET['lang'], ['en','kr'], true)) {
    $_SESSION['lang']=$_GET['lang'];
    if ($u) { $pdo->prepare('UPDATE users SET language=? WHERE id=?')->execute([$_GET['lang'],$u['id']]); }
    redirect($_GET['return'] ?? 'dashboard');
}
if ($u && !isset($_SESSION['lang'])) $_SESSION['lang']=$u['language'];

if ($_SERVER['REQUEST_METHOD']==='POST') {
    $action=$_POST['action'] ?? '';
    try {
        if ($action==='login') {
            $stmt=$pdo->prepare("SELECT * FROM users WHERE email=? AND status='active' LIMIT 1");
            $stmt->execute([trim($_POST['email'] ?? '')]); $user=$stmt->fetch();
            if ($user && password_verify($_POST['password'] ?? '',$user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user']=['id'=>$user['id'],'name'=>$user['full_name'],'email'=>$user['email'],'role'=>$user['role'],'language'=>$user['language']];
                $_SESSION['lang']=$user['language']; flash('Welcome back, '.$user['full_name'].'.'); redirect('dashboard');
            }
            flash('Email or password was not correct.','error'); redirect('login');
        }
        if ($action==='register') {
            $name=trim($_POST['name'] ?? ''); $email=filter_var($_POST['email'] ?? '',FILTER_VALIDATE_EMAIL);
            $password=$_POST['password'] ?? '';
            if (!$name || !$email || strlen($password)<8) throw new RuntimeException('Enter a name, valid email and password of at least 8 characters.');
            $q=$pdo->prepare("INSERT INTO users(full_name,email,phone,password_hash,role,language) VALUES(?,?,?,?, 'patient',?)");
            $q->execute([$name,$email,trim($_POST['phone'] ?? ''),password_hash($password,PASSWORD_DEFAULT),($_POST['language']??'en')==='kr'?'kr':'en']);
            flash('Account created. Please sign in.'); redirect('login');
        }
        if ($action==='logout') { $_SESSION=[]; session_destroy(); header('Location: index.php'); exit; }
        require_login(); $u=current_user();

        if ($action==='appointment') {
            require_role(['patient']);
            $ref='MQ-AP-'.strtoupper(bin2hex(random_bytes(3)));
            $q=$pdo->prepare("INSERT INTO appointments(patient_id,hospital_id,department_id,appointment_at,reference_code,status) VALUES(?,?,?,?,?,'requested')");
            $q->execute([$u['id'],(int)$_POST['hospital_id'],(int)$_POST['department_id'],$_POST['appointment_at'],$ref]);
            log_action($pdo,'Appointment request created','appointment',(int)$pdo->lastInsertId());
            flash("Appointment request submitted. Reference: $ref"); redirect('appointments');
        }
        if ($action==='queue') {
            require_role(['patient','receptionist']);
            $patientId=$u['role']==='patient'?$u['id']:(int)($_POST['patient_id']??0);
            if (!$patientId) throw new RuntimeException('Choose a patient account for the demo ticket.');
            $count=$pdo->prepare("SELECT COUNT(*) FROM queue_tickets WHERE department_id=? AND service_date=CURDATE()");
            $count->execute([(int)$_POST['department_id']]); $num=(int)$count->fetchColumn()+1;
            $ticket='MQ-OPD-'.str_pad((string)$num,3,'0',STR_PAD_LEFT);
            $q=$pdo->prepare("INSERT INTO queue_tickets(patient_id,hospital_id,department_id,ticket_no,service_date) VALUES(?,?,?,?,CURDATE())");
            $q->execute([$patientId,(int)$_POST['hospital_id'],(int)$_POST['department_id'],$ticket]);
            log_action($pdo,'Queue ticket created','queue_ticket',(int)$pdo->lastInsertId());
            flash("Queue ticket created: $ticket"); redirect($u['role']==='patient'?'myqueue':'staff');
        }
        if ($action==='symptom') {
            require_role(['patient']);
            if (empty($_POST['consent'])) throw new RuntimeException('Consent is required before submitting a symptom report.');
            $desc=trim($_POST['description']??'');
            if (strlen($desc)<5) throw new RuntimeException('Please provide a little more detail, or ask staff for help.');
            $q=$pdo->prepare("INSERT INTO symptom_reports(patient_id,description,onset,duration,severity,language,consent) VALUES(?,?,?,?,?,?,1)");
            $q->execute([$u['id'],$desc,trim($_POST['onset']??''),trim($_POST['duration']??''),$_POST['severity']??'not_sure',$_SESSION['lang']??'en']);
            $rid=(int)$pdo->lastInsertId();
            if (!empty($_FILES['audio']['name']) && is_uploaded_file($_FILES['audio']['tmp_name'])) {
                $f=$_FILES['audio'];
                if ($f['size']>8*1024*1024) throw new RuntimeException('Audio must be 8 MB or smaller.');
                $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
                $allowed=['audio/webm','audio/ogg','audio/mpeg','audio/wav','audio/mp4','video/webm'];
                if (!in_array($mime,$allowed,true)) throw new RuntimeException('Unsupported audio format. You can submit the text report instead.');
                $filename=bin2hex(random_bytes(18)).'.audio';
                if (!move_uploaded_file($f['tmp_name'],AUDIO_DIR.$filename)) throw new RuntimeException('Audio upload failed. Please retry or submit text only.');
                $q=$pdo->prepare('INSERT INTO voice_assets(report_id,private_filename,mime_type,file_size) VALUES(?,?,?,?)');
                $q->execute([$rid,$filename,$mime,(int)$f['size']]);
            }
            log_action($pdo,'Symptom report submitted','symptom_report',$rid);
            flash('Your report was submitted for staff review. This does not mean a clinician has reviewed it.'); redirect('symptoms');
        }
        if ($action==='queue_status') {
            require_role(['receptionist','admin']);
            $id=(int)$_POST['ticket_id']; $status=$_POST['status']??'';
            $allowed=['called','recalled','in_service','completed','cancelled','no_show'];
            if (!in_array($status,$allowed,true)) throw new RuntimeException('Invalid queue action.');
            $q=$pdo->prepare('UPDATE queue_tickets SET status=?,called_by=? WHERE id=?');
            $q->execute([$status,$u['id'],$id]); log_action($pdo,'Queue status changed to '.$status,'queue_ticket',$id);
            flash('Queue ticket updated.'); redirect('staff');
        }
        if ($action==='review_report') {
            require_role(['clinician','admin']);
            $id=(int)$_POST['report_id']; $q=$pdo->prepare("UPDATE symptom_reports SET status='under_review' WHERE id=?"); $q->execute([$id]);
            log_action($pdo,'Symptom report opened for review','symptom_report',$id); flash('Report marked as under review.'); redirect('clinical');
        }
        if ($action==='publish_alert') {
            require_role(['admin']);
            $title=trim($_POST['title']??''); $msg=trim($_POST['message']??''); $source=trim($_POST['source']??'');
            if (!$title||!$msg||!$source) throw new RuntimeException('Complete all alert fields.');
            $q=$pdo->prepare("INSERT INTO health_alerts(title,message,source_name,source_url,published_at,expires_at,status) VALUES(?,?,?,?,NOW(),?,'approved')");
            $q->execute([$title,$msg,$source,trim($_POST['url']??''),$_POST['expires_at']?:null]);
            log_action($pdo,'Demo alert published','health_alert',(int)$pdo->lastInsertId());
            flash('Demo notice published. Only use verified source information in a real deployment.'); redirect('alerts');
        }
        throw new RuntimeException('Unknown action.');
    } catch (Throwable $ex) {
        flash($ex instanceof PDOException ? 'The request could not be saved. Check the selected records and try again.' : $ex->getMessage(),'error');
        redirect($page);
    }
}

function header_html(string $title): void {
    $u=current_user(); $lang=$_SESSION['lang']??'en';
    echo '<!doctype html><html lang="'.($lang==='kr'?'kri':'en').'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e($title).' · MediQueue</title><link rel="stylesheet" href="assets/style.css"></head><body>';
    echo '<header class="topbar"><a class="brand" href="index.php"><img src="assets/MediQueue_Logo.png" alt="MediQueue logo"></a><div class="top-actions"><a class="lang" href="index.php?lang=en&return='.urlencode($_GET['page']??'dashboard').'">EN</a><a class="lang" href="index.php?lang=kr&return='.urlencode($_GET['page']??'dashboard').'">KRIO*</a>';
    if ($u) echo '<span class="user-chip">'.e($u['name']).' · '.e($u['role']).'</span><form method="post" class="inline"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><button class="btn btn-outline" name="action" value="logout">Sign out</button></form>';
    else echo '<a class="btn btn-primary" href="index.php?page=login">Sign in</a>';
    echo '</div></header><main class="container">';
    if (!empty($_SESSION['flash'])) { $f=$_SESSION['flash']; unset($_SESSION['flash']); echo '<div class="notice '.e($f['type']).'" role="status">'.e($f['message']).'</div>'; }
}
function footer_html(): void {
    echo '</main><footer class="footer">MediQueue student prototype · Fictional data only · Not a medical diagnosis or emergency service</footer><script src="assets/app.js"></script></body></html>';
}
function page_title(string $title,string $sub=''): void { echo '<div class="page-heading"><div><p class="eyebrow">MEDIQUEUE · SIERRA LEONE</p><h1>'.e($title).'</h1>'.($sub?'<p class="muted">'.e($sub).'</p>':'').'</div></div>'; }
function field(string $label,string $html): void { echo '<label class="field"><span>'.e($label).'</span>'.$html.'</label>'; }

header_html(ucfirst($page));
if ($page==='welcome') {
    echo '<section class="hero"><div><span class="pill">Inclusive healthcare access</span><h1>Healthcare access made simple.</h1><p>Request appointments, follow a sample queue and share your needs with authorised healthcare staff through a clear, accessible interface.</p><div class="actions"><a class="btn btn-primary" href="index.php?page=register">Create patient account</a><a class="btn btn-outline" href="index.php?page=login">Sign in</a></div><p class="small muted">Choose English or the draft Krio interface. Krio wording requires fluent-speaker review before real use.</p></div><div class="hero-card"><h2>Care, clearly organised</h2><div class="feature-row"><b>01</b><span>Book an appointment request</span></div><div class="feature-row"><b>02</b><span>View your queue ticket status</span></div><div class="feature-row"><b>03</b><span>Share symptoms by text or voice</span></div><div class="feature-row"><b>04</b><span>Read reviewed health education</span></div></div></section>';
    echo '<section class="warning"><strong>Important:</strong> MediQueue is a classroom prototype. It does not diagnose, prescribe, monitor emergencies or connect to live hospital systems. If you may be experiencing an emergency, seek urgent in-person help; do not wait for this website.</section>';
    echo '<section class="grid three"><article class="card"><h3>Patient-first design</h3><p>Large controls, clear labels, simple navigation and language choice.</p></article><article class="card"><h3>Staff workflows</h3><p>Reception staff manage sample queues; clinicians review patient-submitted reports.</p></article><article class="card"><h3>Privacy by design</h3><p>Role checks, consent, password hashing and fictional demonstration data.</p></article></section>';
} elseif ($page==='login') {
    page_title('Welcome back','Sign in to your MediQueue account.');
    echo '<div class="auth-card card"><form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="login">';
    field('Email','<input type="email" name="email" required autocomplete="username">'); field('Password','<input type="password" name="password" required autocomplete="current-password">');
    echo '<button class="btn btn-primary full">Sign in</button></form><p class="muted">New patient? <a href="index.php?page=register">Create an account</a></p><div class="demo-box"><b>Demo accounts</b><br>patient@mediqueue.test / Patient123!<br>reception@mediqueue.test / Staff123!<br>clinician@mediqueue.test / Doctor123!<br>admin@mediqueue.test / Admin123!</div></div>';
} elseif ($page==='register') {
    page_title('Create your patient account','Only minimum demonstration details are requested.');
    echo '<div class="auth-card card"><form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="register">';
    field('Full name','<input name="name" required maxlength="120">'); field('Email','<input type="email" name="email" required>'); field('Phone (optional)','<input name="phone">'); field('Preferred language','<select name="language"><option value="en">English</option><option value="kr">Krio (draft)</option></select>'); field('Password (minimum 8 characters)','<input type="password" name="password" minlength="8" required>');
    echo '<p class="small muted">Do not enter real medical information in this classroom prototype.</p><button class="btn btn-primary full">Create account</button></form></div>';
} elseif ($page==='dashboard') {
    require_login(); $u=current_user(); page_title('Good day, '.$u['name'],'Your healthcare access, organised in one place.');
    if ($u['role']==='patient') {
        $q=$pdo->prepare("SELECT q.*,d.name department FROM queue_tickets q JOIN departments d ON d.id=q.department_id WHERE q.patient_id=? ORDER BY q.id DESC LIMIT 1"); $q->execute([$u['id']]); $ticket=$q->fetch();
        $q=$pdo->prepare("SELECT a.*,h.name hospital,d.name department FROM appointments a JOIN hospitals h ON h.id=a.hospital_id JOIN departments d ON d.id=a.department_id WHERE a.patient_id=? ORDER BY appointment_at DESC LIMIT 1"); $q->execute([$u['id']]); $appt=$q->fetch();
        echo '<section class="grid three"><article class="stat-card"><span>Upcoming appointment</span><h3>'.($appt?e(date('d M, H:i',strtotime($appt['appointment_at']))):'None yet').'</h3><p>'.($appt?e($appt['status'].' · '.$appt['reference_code']):'Request a sample appointment').'</p></article><article class="stat-card"><span>Latest queue ticket</span><h3>'.($ticket?e($ticket['ticket_no']):'No ticket').'</h3><p>'.($ticket?e(str_replace('_',' ',$ticket['status'])):'Join a service queue').'</p></article><article class="stat-card"><span>Language</span><h3>'.(($_SESSION['lang']??'en')==='en'?'English':'Krio draft').'</h3><p>Change at any time</p></article></section>';
        echo '<h2 class="section-title">What would you like to do?</h2><section class="grid two"><a class="action-card" href="index.php?page=appointments"><span>＋</span><h3>Book appointment</h3><p>Find a demonstration facility and request a slot.</p></a><a class="action-card" href="index.php?page=myqueue"><span>≋</span><h3>My queue</h3><p>View your ticket number and current status.</p></a><a class="action-card" href="index.php?page=symptomform"><span>♡</span><h3>Symptom help</h3><p>Submit a patient-described report by text or voice.</p></a><a class="action-card" href="index.php?page=library"><span>▤</span><h3>Health library</h3><p>Read general educational information and source notes.</p></a><a class="action-card" href="index.php?page=alerts"><span>!</span><h3>Health alerts</h3><p>See approved demonstration notices.</p></a><a class="action-card" href="index.php?page=myhealth"><span>＋</span><h3>My health</h3><p>Review your own submitted information.</p></a></section>';
    } else {
        echo '<section class="grid three"><a class="action-card" href="index.php?page=staff"><span>≋</span><h3>Queue management</h3><p>Manage waiting and called tickets.</p></a><a class="action-card" href="index.php?page=clinical"><span>♡</span><h3>Symptom reports</h3><p>Review patient-submitted reports (clinician access).</p></a><a class="action-card" href="index.php?page=appointments"><span>▤</span><h3>Appointments</h3><p>Review your demonstration workflow.</p></a></section>';
    }
    echo '<div class="warning"><b>Safety boundary:</b> MediQueue is not monitored continuously. A submitted report is not a diagnosis and does not mean a clinician has reviewed it.</div>';
} elseif ($page==='appointments') {
    require_login(); page_title('Appointments','Appointment requests are not confirmed until the facility confirms them.');
    if ($u['role']==='patient') {
        $h=$pdo->query('SELECT * FROM hospitals ORDER BY id')->fetchAll(); $deps=$pdo->query('SELECT * FROM departments ORDER BY name')->fetchAll();
        echo '<div class="card"><form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="appointment">';
        field('Facility','<select name="hospital_id" required>'.implode('',array_map(fn($r)=>'<option value="'.$r['id'].'">'.e($r['name']).' — DEMO DATA</option>',$h)).'</select>');
        field('Department','<select name="department_id" required>'.implode('',array_map(fn($r)=>'<option value="'.$r['id'].'">'.e($r['name']).'</option>',$deps)).'</select>');
        field('Requested date and time','<input type="datetime-local" name="appointment_at" min="'.date('Y-m-d\TH:i').'" required>');
        echo '<button class="btn btn-primary">Submit appointment request</button></form></div>';
    }
    $sql="SELECT a.*,u.full_name,h.name hospital,d.name department FROM appointments a JOIN users u ON u.id=a.patient_id JOIN hospitals h ON h.id=a.hospital_id JOIN departments d ON d.id=a.department_id";
    if ($u['role']==='patient') { $q=$pdo->prepare($sql.' WHERE a.patient_id=? ORDER BY a.created_at DESC'); $q->execute([$u['id']]); } else { $q=$pdo->query($sql.' ORDER BY a.created_at DESC'); }
    echo '<div class="card table-wrap"><h3>Appointment requests</h3><table><tr><th>Patient</th><th>Facility / department</th><th>Date</th><th>Reference</th><th>Status</th></tr>';
    foreach($q as $r) echo '<tr><td>'.e($r['full_name']).'</td><td>'.e($r['hospital'].' / '.$r['department']).'</td><td>'.e($r['appointment_at']).'</td><td>'.e($r['reference_code']).'</td><td><span class="status">'.e($r['status']).'</span></td></tr>';
    echo '</table></div>';
} elseif ($page==='myqueue') {
    require_role(['patient']); page_title('My queue','Your ticket status is shown as recorded by staff.');
    $q=$pdo->prepare("SELECT q.*,h.name hospital,d.name department FROM queue_tickets q JOIN hospitals h ON h.id=q.hospital_id JOIN departments d ON d.id=q.department_id WHERE q.patient_id=? ORDER BY q.id DESC"); $q->execute([$u['id']]);
    echo '<div class="card"><h3>Join a service queue</h3><form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="queue">';
    $h=$pdo->query('SELECT * FROM hospitals')->fetchAll(); $dep=$pdo->query('SELECT * FROM departments')->fetchAll();
    field('Facility','<select name="hospital_id">'.implode('',array_map(fn($r)=>'<option value="'.$r['id'].'">'.e($r['name']).' (demo)</option>',$h)).'</select>');
    field('Department','<select name="department_id">'.implode('',array_map(fn($r)=>'<option value="'.$r['id'].'">'.e($r['name']).'</option>',$dep)).'</select>');
    echo '<button class="btn btn-primary">Join queue</button></form></div><div class="grid two">';
    foreach($q as $r) echo '<article class="ticket"><span class="eyebrow">QUEUE TICKET</span><h2>'.e($r['ticket_no']).'</h2><b>'.e(str_replace('_',' ',$r['status'])).'</b><p>'.e($r['department']).' · '.e($r['hospital']).'</p><small>Updated '.e($r['updated_at']).'</small></article>';
    echo '</div>';
} elseif ($page==='symptomform') {
    require_role(['patient']); page_title('Symptom help','Describe what you are experiencing. This is patient-reported information, not a diagnosis.');
    echo '<div class="warning"><b>Emergency:</b> Do not delay urgent in-person care to complete this form. MediQueue is not an emergency monitoring service.</div><div class="card"><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="symptom">';
    field('Describe your symptoms in your own words','<textarea name="description" rows="5" required minlength="5" placeholder="Example: I have had a headache since yesterday..."></textarea>');
    field('When did it begin?','<input name="onset" placeholder="Example: This morning">'); field('How long has it lasted?','<input name="duration" placeholder="Example: About two days">');
    field('How would you describe the severity?','<select name="severity"><option value="not_sure">Not sure</option><option value="mild">Mild</option><option value="moderate">Moderate</option><option value="severe">Severe</option></select>');
    field('Optional voice recording (maximum 8 MB)','<input type="file" name="audio" accept="audio/*">');
    echo '<label class="check"><input type="checkbox" name="consent" value="1" required> I understand this report is shared with authorised clinical staff for the demonstration. I consent to submit it. I understand a recording is not monitored immediately.</label><button class="btn btn-primary">Review consent and submit</button></form></div>';
} elseif ($page==='symptoms') {
    require_login(); page_title('My symptom reports','Reports are patient descriptions and must be assessed by a qualified clinician.');
    $sql='SELECT * FROM symptom_reports'; if($u['role']==='patient'){$q=$pdo->prepare($sql.' WHERE patient_id=? ORDER BY id DESC');$q->execute([$u['id']]);} else {$q=$pdo->query($sql.' ORDER BY id DESC');}
    echo '<div class="card table-wrap"><table><tr><th>Submitted</th><th>Description</th><th>Language</th><th>Status</th></tr>';
    foreach($q as $r) echo '<tr><td>'.e($r['created_at']).'</td><td>'.e(mb_strimwidth($r['description'],0,90,'…')).'</td><td>'.e($r['language']).'</td><td>'.e($r['status']).'</td></tr>';
    echo '</table></div>';
} elseif ($page==='staff') {
    require_role(['receptionist','admin']); page_title('Staff queue','Reception staff control queue progression. Clinical priority is always a human decision.');
    $h=$pdo->query('SELECT * FROM hospitals')->fetchAll(); $dep=$pdo->query('SELECT * FROM departments')->fetchAll(); $patients=$pdo->query("SELECT id,full_name FROM users WHERE role='patient' ORDER BY full_name")->fetchAll();
    echo '<div class="card"><h3>Walk-in registration</h3><form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="queue">';
    field('Patient','<select name="patient_id" required>'.implode('',array_map(fn($r)=>'<option value="'.$r['id'].'">'.e($r['full_name']).'</option>',$patients)).'</select>');
    field('Facility','<select name="hospital_id">'.implode('',array_map(fn($r)=>'<option value="'.$r['id'].'">'.e($r['name']).'</option>',$h)).'</select>');
    field('Department','<select name="department_id">'.implode('',array_map(fn($r)=>'<option value="'.$r['id'].'">'.e($r['name']).'</option>',$dep)).'</select>');
    echo '<button class="btn btn-primary">Create walk-in ticket</button></form></div>';
    $rows=$pdo->query("SELECT q.*,u.full_name,d.name department FROM queue_tickets q JOIN users u ON u.id=q.patient_id JOIN departments d ON d.id=q.department_id WHERE q.service_date=CURDATE() ORDER BY q.created_at")->fetchAll();
    echo '<div class="card table-wrap"><h3>Today’s queue</h3><table><tr><th>Ticket</th><th>Patient</th><th>Department</th><th>Status</th><th>Update</th></tr>';
    foreach($rows as $r){echo '<tr><td>'.e($r['ticket_no']).'</td><td>'.e($r['full_name']).'</td><td>'.e($r['department']).'</td><td>'.e($r['status']).'</td><td><form method="post" class="inline"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="queue_status"><input type="hidden" name="ticket_id" value="'.$r['id'].'"><select name="status"><option value="called">Call next</option><option value="recalled">Recall</option><option value="in_service">In service</option><option value="completed">Complete</option><option value="cancelled">Cancel</option><option value="no_show">No-show</option></select><button class="btn btn-small">Save</button></form></td></tr>';}
    echo '</table></div>';
} elseif ($page==='clinical') {
    require_role(['clinician','admin']); page_title('Clinical review','Only authorised clinical staff can review reports. This demo does not create diagnoses or prescriptions.');
    $rows=$pdo->query("SELECT s.*,u.full_name FROM symptom_reports s JOIN users u ON u.id=s.patient_id ORDER BY s.created_at DESC")->fetchAll();
    echo '<div class="grid two">';
    foreach($rows as $r){echo '<article class="card"><span class="status">'.e($r['status']).'</span><h3>'.e($r['full_name']).'</h3><p>'.e($r['description']).'</p><p class="small muted">Patient-reported · '.e($r['language']).' · '.e($r['created_at']).'</p><form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="review_report"><input type="hidden" name="report_id" value="'.$r['id'].'"><button class="btn btn-primary btn-small">Mark under review</button></form></article>';}
    echo '</div>';
} elseif ($page==='library') {
    page_title('Health library','General education only. Check source and review status; this is not individual medical advice.');
    $rows=$pdo->query("SELECT * FROM health_articles WHERE status='approved' ORDER BY id DESC")->fetchAll();
    foreach($rows as $r) echo '<article class="card article"><span class="pill">'.e($r['category']).'</span><h2>'.e($r['title']).'</h2><p>'.e($r['summary']).'</p><p>'.e($r['content']).'</p><small>Source: '.e($r['source_name']).' · Review date: '.e($r['reviewed_on']??'Not clinically reviewed for deployment').'</small>'.($r['source_url']?'<p><a target="_blank" rel="noopener" href="'.e($r['source_url']).'">Open source</a></p>':'').'</article>';
} elseif ($page==='alerts') {
    page_title('Health alerts','Only approved notices appear here. The seed content is demonstration data, not a current public-health alert.');
    $rows=$pdo->query("SELECT * FROM health_alerts WHERE status='approved' AND (expires_at IS NULL OR expires_at>NOW()) ORDER BY published_at DESC")->fetchAll();
    if(!$rows) echo '<div class="empty">There are no approved current notices in this demonstration.</div>';
    foreach($rows as $r) echo '<article class="card article"><span class="pill">Approved demo notice</span><h2>'.e($r['title']).'</h2><p>'.e($r['message']).'</p><small>Source: '.e($r['source_name']).' · Published: '.e($r['published_at']).' · Expires: '.e($r['expires_at']??'Not specified').'</small>'.($r['source_url']?'<p><a target="_blank" rel="noopener" href="'.e($r['source_url']).'">Original notice</a></p>':'').'</article>';
    if($u && $u['role']==='admin') echo '<div class="card"><h3>Publish a sourced demonstration notice</h3><form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="publish_alert">'.'<label class="field"><span>Title</span><input name="title" required></label><label class="field"><span>Message</span><textarea name="message" required></textarea></label><label class="field"><span>Source organisation</span><input name="source" required></label><label class="field"><span>Source URL</span><input type="url" name="url"></label><label class="field"><span>Expiry</span><input type="datetime-local" name="expires_at"></label><button class="btn btn-primary">Publish demo notice</button></form></div>';
} elseif ($page==='myhealth') {
    require_role(['patient']); page_title('My health','Your own demonstration information only.');
    $q=$pdo->prepare('SELECT * FROM appointments WHERE patient_id=? ORDER BY id DESC');$q->execute([$u['id']]);
    echo '<div class="card"><h3>Appointments</h3><ul>';foreach($q as $r)echo '<li>'.e($r['reference_code']).' · '.e($r['status']).' · '.e($r['appointment_at']).'</li>';echo '</ul><a href="index.php?page=symptoms">View symptom reports</a></div>';
} elseif ($page==='settings') {
    require_login(); page_title('Settings and help','Language and account help.');
    echo '<div class="card"><h3>Language</h3><p>English is available. Krio labels are provisional placeholders and require review by fluent local speakers before any real patient use.</p><a class="btn btn-outline" href="index.php?lang=en&return=settings">English</a> <a class="btn btn-outline" href="index.php?lang=kr&return=settings">Krio draft</a><div class="warning">Never use this student prototype for real medical records or emergencies.</div></div>';
} else {
    http_response_code(404); page_title('Page not found'); echo '<a href="index.php">Return home</a>';
}
footer_html();
