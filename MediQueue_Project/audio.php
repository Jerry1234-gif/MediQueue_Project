<?php
require_once __DIR__.'/config.php';
require_login();
$id=(int)($_GET['id']??0); $u=current_user();
$q=$pdo->prepare('SELECT v.*,s.patient_id FROM voice_assets v JOIN symptom_reports s ON s.id=v.report_id WHERE v.id=?');
$q->execute([$id]);$row=$q->fetch();
if(!$row || ($u['role']==='patient' && (int)$row['patient_id']!==(int)$u['id']) || !in_array($u['role'],['patient','clinician','admin'],true)){http_response_code(404);exit('Not found');}
$path=AUDIO_DIR.$row['private_filename']; if(!is_file($path)){http_response_code(404);exit('Audio unavailable');}
header('Content-Type: '.$row['mime_type']);header('Content-Length: '.filesize($path));header('X-Content-Type-Options: nosniff');readfile($path);
