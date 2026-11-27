<?php
require_once __DIR__.'/config.php';
$users=[
 ['Demo Patient','patient@mediqueue.test','Patient123!','patient','en'],
 ['Demo Receptionist','reception@mediqueue.test','Staff123!','receptionist','en'],
 ['Demo Clinician','clinician@mediqueue.test','Doctor123!','clinician','en'],
 ['Demo Administrator','admin@mediqueue.test','Admin123!','admin','en'],
];
foreach($users as [$name,$email,$password,$role,$lang]){
 $q=$pdo->prepare('SELECT id FROM users WHERE email=?');$q->execute([$email]);
 if(!$q->fetch()){$ins=$pdo->prepare('INSERT INTO users(full_name,email,password_hash,role,language) VALUES(?,?,?,?,?)');$ins->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),$role,$lang]);}
}
echo "Demo accounts created. Delete seed.php now for safety.";
