<?php
// Run once after importing the database, then DELETE this file for safety.
require_once __DIR__ . '/../includes/functions.php';
$message='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$name=trim($_POST['name']??'');$email=strtolower(trim($_POST['email']??''));$password=$_POST['password']??'';
 if(mb_strlen($name)<2||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<10){$message='Use a valid name/email and a password of at least 10 characters.';}
 else{try{$s=db()->prepare("INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,'admin')");$s->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);$message='Admin account created. Delete scripts/setup-admin.php now, then sign in.';}catch(PDOException $e){$message=$e->getCode()==='23000'?'That email is already registered.':'Could not create account; check the database settings.';}}
}
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Setup admin</title><link rel="stylesheet" href="../assets/css/style.css"></head><body><main class="page-shell"><div class="auth-wrap"><div class="panel"><h1 style="font-size:2rem">Create first admin</h1><p>Use this page once after importing the SQL database. Delete this file after successful setup.</p><?php if($message):?><div class="alert"><?=e($message)?></div><?php endif;?><form method="post"><?=csrf_field()?><div class="form-group"><label>Admin name</label><input name="name" required></div><div class="form-group" style="margin-top:12px"><label>Admin email</label><input name="email" type="email" required></div><div class="form-group" style="margin-top:12px"><label>Password (10+ characters)</label><input name="password" type="password" minlength="10" required></div><div class="actions"><button class="btn">Create admin</button></div></form></div></div></main></body></html>
