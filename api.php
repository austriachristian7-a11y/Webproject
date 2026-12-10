<?php
declare(strict_types=1);
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
ini_set('session.use_trans_sid','0');
session_name('servicestore_session');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>!empty($_SERVER['HTTPS'])&&strtolower((string)$_SERVER['HTTPS'])!=='off','httponly'=>true,'samesite'=>'Lax']);
session_start();
require_once __DIR__.'/config.php';
enforce_session_timeout();
$action=(string)($_GET['action']??'');$method=strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'));$data=request_data();$pdo=db();$user=current_user();
try {
 if($action==='session'&&$method==='GET')json_response(['user'=>$user,'csrf_token'=>session_csrf_token()]);
 if($action==='payment-info'&&$method==='GET'){$row=$pdo->query('SELECT bank_name,bank_account_name,bank_account_number,gcash_name,gcash_number,gcash_qr,maya_name,maya_number,maya_qr FROM payment_settings WHERE id=1')->fetch()?:[];json_response(['settings'=>$row]);}
 if($action==='login'&&$method==='POST'){$email=strtolower(trim((string)($data['email']??'')));$keys=[login_lookup_hash('email',$email),login_lookup_hash('ip',(string)($_SERVER['REMOTE_ADDR']??''))];if(login_is_limited($pdo,$keys))json_response(['error'=>'Too many sign-in attempts. Wait 15 minutes and try again.'],429);$q=$pdo->prepare('SELECT id,name,email,password_hash,role,session_version,totp_secret,totp_enabled FROM users WHERE email=?');$q->execute([$email]);$account=$q->fetch();if(!$account||!password_verify((string)($data['password']??''),(string)$account['password_hash'])){record_login_failure($pdo,$keys);json_response(['error'=>'Email or password is incorrect.'],401);}clear_login_failures($pdo,$keys);if((int)$account['totp_enabled']===1){$_SESSION['pending_2fa_user_id']=(int)$account['id'];$_SESSION['pending_2fa_since']=time();json_response(['requires_2fa'=>true]);}$csrf=set_authenticated_user($account);refresh_session_user($pdo);audit_activity($pdo,'Signed in','Account',(int)$account['id']);json_response(['user'=>current_user(),'csrf_token'=>$csrf]);}
 if($action==='verify-2fa'&&$method==='POST'){if(empty($_SESSION['pending_2fa_user_id'])||time()-(int)($_SESSION['pending_2fa_since']??0)>300)json_response(['error'=>'Sign in again to complete verification.'],401);$id=(int)$_SESSION['pending_2fa_user_id'];$q=$pdo->prepare('SELECT id,name,email,role,session_version,totp_secret,totp_enabled FROM users WHERE id=?');$q->execute([$id]);$account=$q->fetch();$keys=[login_lookup_hash('2fa-user',(string)$id),login_lookup_hash('ip',(string)($_SERVER['REMOTE_ADDR']??''))];if(!$account||!verify_totp((string)$account['totp_secret'],(string)($data['code']??''))){record_login_failure($pdo,$keys);json_response(['error'=>'The authenticator code is not valid.'],422);}clear_login_failures($pdo,$keys);$csrf=set_authenticated_user($account);refresh_session_user($pdo);json_response(['user'=>current_user(),'csrf_token'=>$csrf]);}
 if($action==='register'&&$method==='POST'){if(!filter_var((string)($data['email']??''),FILTER_VALIDATE_EMAIL)||strlen((string)($data['password']??''))<8||trim((string)($data['name']??''))==='')json_response(['error'=>'Enter your name, a valid email, and a password with at least 8 characters.'],422);try{$q=$pdo->prepare("INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,'Customer')");$q->execute([clean_text($data['name'],120),strtolower(trim($data['email'])),password_hash((string)$data['password'],PASSWORD_DEFAULT)]);}catch(PDOException $e){if($e->getCode()==='23000')json_response(['error'=>'That email is already registered.'],409);throw $e;}$q=$pdo->prepare('SELECT id,name,email,role,session_version FROM users WHERE id=?');$q->execute([(int)$pdo->lastInsertId()]);$account=$q->fetch();$csrf=set_authenticated_user($account);audit_activity($pdo,'Created account','Account',(int)$account['id']);json_response(['user'=>current_user(),'csrf_token'=>$csrf],201);}
 if($action==='logout'&&$method==='POST'){require_csrf();if($user)audit_activity($pdo,'Signed out','Account',(int)$user['id']);$_SESSION=[];session_regenerate_id(true);session_csrf_token();json_response(['ok'=>true,'csrf_token'=>$_SESSION['csrf_token']]);}
 if($action==='forgot-password'&&$method==='POST'){$email=strtolower(clean_text($data['email']??'',190));$keys=[login_lookup_hash('forgot-email',$email),login_lookup_hash('forgot-ip',(string)($_SERVER['REMOTE_ADDR']??''))];if(!login_is_limited($pdo,$keys)&&filter_var($email,FILTER_VALIDATE_EMAIL)){$q=$pdo->prepare("SELECT id,name,email FROM users WHERE email=? AND role='Customer'");$q->execute([$email]);if($a=$q->fetch()){$token=bin2hex(random_bytes(32));$pdo->prepare('INSERT INTO password_reset_requests(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 1 HOUR))')->execute([$a['id'],hash('sha256',$token)]);$url=rtrim(APP_BASE_URL,'/').'/index.php?account_action=reset-password&token='.rawurlencode($token);try{send_customer_notice($email,'Reset your shop password','Use this one-time link within one hour to reset your password: '.$url);}catch(Throwable $e){error_log($e->getMessage());}}record_login_failure($pdo,$keys);}json_response(['ok'=>true,'message'=>'If an account matches that email, a password reset link will be sent.']);}
 if($action==='reset-password'&&$method==='POST'){$token=(string)($data['token']??'');$new=(string)($data['new_password']??'');if(strlen($new)<8||!preg_match('/[A-Z]/',$new)||!preg_match('/[a-z]/',$new)||!preg_match('/\d/',$new)||$new!==($data['confirm_password']??''))json_response(['error'=>'Use at least 8 characters with uppercase, lowercase, and a number; both passwords must match.'],422);$q=$pdo->prepare('SELECT r.id,r.user_id,u.name,u.email FROM password_reset_requests r JOIN users u ON u.id=r.user_id WHERE r.token_hash=? AND r.used_at IS NULL AND r.expires_at>NOW()');$q->execute([hash('sha256',$token)]);$a=$q->fetch();if(!$a)json_response(['error'=>'This reset link is invalid or expired. Request a new one.'],422);$pdo->beginTransaction();$pdo->prepare('UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$a['user_id']]);$pdo->prepare('UPDATE password_reset_requests SET used_at=NOW() WHERE id=?')->execute([$a['id']]);$pdo->commit();audit_activity_for_user($pdo,['id'=>$a['user_id'],'name'=>$a['name'],'role'=>'Customer'],'Reset password','Account',$a['user_id']);try{send_customer_notice($a['email'],'Your password was changed','Your shop account password was changed. If this was not you, contact the store.');}catch(Throwable $e){error_log($e->getMessage());}json_response(['ok'=>true,'message'=>'Password reset. Sign in with your new password.']);}
 if($action==='confirm-email-change'&&$method==='POST'){$token=(string)($data['token']??'');$q=$pdo->prepare('SELECT r.*,u.name FROM email_change_requests r JOIN users u ON u.id=r.user_id WHERE r.token_hash=? AND r.confirmed_at IS NULL AND r.expires_at>NOW()');$q->execute([hash('sha256',$token)]);$r=$q->fetch();if(!$r)json_response(['error'=>'This email verification link is invalid or expired.'],422);try{$pdo->beginTransaction();$pdo->prepare('UPDATE users SET email=?,session_version=session_version+1 WHERE id=? AND email=?')->execute([$r['new_email'],$r['user_id'],$r['old_email']]);$undo=bin2hex(random_bytes(32));$pdo->prepare('UPDATE email_change_requests SET confirmed_at=NOW(),undo_token_hash=?,undo_expires_at=DATE_ADD(NOW(),INTERVAL 7 DAY) WHERE id=?')->execute([hash('sha256',$undo),$r['id']]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();json_response(['error'=>'We could not complete this email change. Sign in and try another address.'],409);}audit_activity_for_user($pdo,['id'=>$r['user_id'],'name'=>$r['name'],'role'=>'Customer'],'Changed email address','Account',$r['user_id']);$url=rtrim(APP_BASE_URL,'/').'/index.php?account_action=undo-email-change&token='.rawurlencode($undo);try{send_customer_notice($r['old_email'],'Your email address was changed','Your email address was changed. If this was not you, use this link within 7 days: '.$url);}catch(Throwable $e){error_log($e->getMessage());}json_response(['ok'=>true,'message'=>'Your email address is verified and updated.']);}
 if($action==='undo-email-change'&&$method==='POST'){$token=(string)($data['token']??'');$q=$pdo->prepare('SELECT r.*,u.name,u.email AS current_email FROM email_change_requests r JOIN users u ON u.id=r.user_id WHERE r.undo_token_hash=? AND r.undone_at IS NULL AND r.undo_expires_at>NOW()');$q->execute([hash('sha256',$token)]);$r=$q->fetch();if(!$r||strcasecmp($r['new_email'],$r['current_email'])!==0)json_response(['error'=>'This recovery link is invalid or expired.'],422);$pdo->beginTransaction();$pdo->prepare('UPDATE users SET email=?,session_version=session_version+1 WHERE id=?')->execute([$r['old_email'],$r['user_id']]);$pdo->prepare('UPDATE email_change_requests SET undone_at=NOW() WHERE id=?')->execute([$r['id']]);$pdo->commit();audit_activity_for_user($pdo,['id'=>$r['user_id'],'name'=>$r['name'],'role'=>'Customer'],'Reversed email change','Account',$r['user_id']);json_response(['ok'=>true,'message'=>'The email change was reversed. Please sign in again using the previous email.']);}
 if(in_array($method,['POST','PATCH','DELETE'],true)&&!in_array($action,['login','register','verify-2fa','forgot-password','reset-password','confirm-email-change','undo-email-change'],true))require_csrf();
 if(in_array($action,['profile','addresses','email-change-request','account-password','orders','appointments','receipt','inventory','shop-categories','payment-settings','payments-to-verify','payment-proof','verify-payment','activity-log','team','security-settings','2fa-setup','2fa-confirm','2fa-disable'],true))$user=require_user();
 if($action==='profile'&&$method==='PATCH'){if(($user['role']??'')!=='Customer')json_response(['error'=>'Customer profile access only.'],403);$name=clean_text($data['name']??'',120);if($name==='')json_response(['error'=>'Enter your name.'],422);$pdo->prepare('UPDATE users SET name=? WHERE id=?')->execute([$name,$user['id']]);$_SESSION['user']['name']=$name;audit_activity($pdo,'Updated profile','Account',(int)$user['id']);json_response(['ok'=>true,'user'=>current_user()]);}
 if($action==='addresses'&&$method==='GET'){if(($user['role']??'')!=='Customer')json_response(['error'=>'Customer address access only.'],403);$q=$pdo->prepare('SELECT id,full_name,mobile_number,street,barangay,city,province,postal_code,landmark,label,is_default FROM addresses WHERE user_id=? ORDER BY is_default DESC,id DESC');$q->execute([$user['id']]);json_response(['addresses'=>$q->fetchAll()]);}
 if($action==='addresses'&&in_array($method,['POST','PATCH'],true)){if(($user['role']??'')!=='Customer')json_response(['error'=>'Customer address access only.'],403);$id=(int)($data['id']??0);if($method==='PATCH'&&($data['task']??'')==='set-default'){$q=$pdo->prepare('SELECT id FROM addresses WHERE id=? AND user_id=?');$q->execute([$id,$user['id']]);if(!$q->fetchColumn())json_response(['error'=>'Address not found.'],404);$pdo->beginTransaction();$pdo->prepare('UPDATE addresses SET is_default=0 WHERE user_id=?')->execute([$user['id']]);$pdo->prepare('UPDATE addresses SET is_default=1 WHERE id=? AND user_id=?')->execute([$id,$user['id']]);$pdo->commit();audit_activity($pdo,'Changed default address','Address',$id);json_response(['ok'=>true]);}$a=['full_name'=>clean_text($data['full_name']??'',120),'mobile_number'=>trim((string)($data['mobile_number']??'')),'street'=>clean_text($data['street']??'',180),'barangay'=>clean_text($data['barangay']??'',100),'city'=>clean_text($data['city']??'',100),'province'=>clean_text($data['province']??'',100),'postal_code'=>trim((string)($data['postal_code']??'')),'landmark'=>clean_text($data['landmark']??'',255),'label'=>(string)($data['label']??'Home'),'is_default'=>!empty($data['is_default'])?1:0];if($a['full_name']===''||!preg_match('/^\+639\d{9}$/',$a['mobile_number'])||$a['street']===''||$a['barangay']===''||$a['city']===''||$a['province']===''||!preg_match('/^\d{4}$/',$a['postal_code'])||!in_array($a['label'],['Home','Work','Other'],true))json_response(['error'=>'Complete the address fields. Use +639 followed by 9 digits and a 4-digit postal code.'],422);if($method==='POST'){$pdo->beginTransaction();$pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE')->execute([$user['id']]);$q=$pdo->prepare('SELECT COUNT(*) FROM addresses WHERE user_id=?');$q->execute([$user['id']]);$count=(int)$q->fetchColumn();if($count>=5){$pdo->rollBack();json_response(['error'=>'You can save up to 5 addresses. Remove one before adding another.'],422);}$a['is_default']=$count===0||$a['is_default'];if($a['is_default'])$pdo->prepare('UPDATE addresses SET is_default=0 WHERE user_id=?')->execute([$user['id']]);$pdo->prepare('INSERT INTO addresses(user_id,full_name,mobile_number,street,barangay,city,province,postal_code,landmark,label,is_default) VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute([$user['id'],$a['full_name'],$a['mobile_number'],$a['street'],$a['barangay'],$a['city'],$a['province'],$a['postal_code'],$a['landmark'],$a['label'],$a['is_default']]);$id=(int)$pdo->lastInsertId();$pdo->commit();audit_activity($pdo,'Added address','Address',$id,$a['label']);json_response(['ok'=>true,'id'=>$id],201);}$q=$pdo->prepare('SELECT id FROM addresses WHERE id=? AND user_id=?');$q->execute([$id,$user['id']]);if(!$q->fetchColumn())json_response(['error'=>'Address not found.'],404);$pdo->beginTransaction();if($a['is_default'])$pdo->prepare('UPDATE addresses SET is_default=0 WHERE user_id=?')->execute([$user['id']]);$pdo->prepare('UPDATE addresses SET full_name=?,mobile_number=?,street=?,barangay=?,city=?,province=?,postal_code=?,landmark=?,label=?,is_default=? WHERE id=? AND user_id=?')->execute([$a['full_name'],$a['mobile_number'],$a['street'],$a['barangay'],$a['city'],$a['province'],$a['postal_code'],$a['landmark'],$a['label'],$a['is_default'],$id,$user['id']]);$pdo->commit();audit_activity($pdo,'Edited address','Address',$id,$a['label']);json_response(['ok'=>true]);}
 if($action==='addresses'&&$method==='DELETE'){if(($user['role']??'')!=='Customer')json_response(['error'=>'Customer address access only.'],403);$id=(int)($data['id']??0);$q=$pdo->prepare('SELECT is_default FROM addresses WHERE id=? AND user_id=?');$q->execute([$id,$user['id']]);$wasDefault=$q->fetchColumn();if($wasDefault===false)json_response(['error'=>'Address not found.'],404);$pdo->beginTransaction();$pdo->prepare('DELETE FROM addresses WHERE id=? AND user_id=?')->execute([$id,$user['id']]);if((int)$wasDefault===1){$q=$pdo->prepare('SELECT id FROM addresses WHERE user_id=? ORDER BY id DESC LIMIT 1');$q->execute([$user['id']]);if($next=$q->fetchColumn())$pdo->prepare('UPDATE addresses SET is_default=1 WHERE id=? AND user_id=?')->execute([$next,$user['id']]);}$pdo->commit();audit_activity($pdo,'Deleted address','Address',$id);json_response(['ok'=>true]);}
 if($action==='email-change-request'&&$method==='POST'){if(($user['role']??'')!=='Customer')json_response(['error'=>'Customer account access only.'],403);$ip=(string)($_SERVER['REMOTE_ADDR']??'');$keys=[login_lookup_hash('account-password-user',(string)$user['id']),login_lookup_hash('account-password-ip',$ip)];if(login_is_limited($pdo,$keys))json_response(['error'=>'Too many attempts. Wait 15 minutes and try again.'],429);$q=$pdo->prepare('SELECT password_hash FROM users WHERE id=?');$q->execute([$user['id']]);if(!password_verify((string)($data['current_password']??''),(string)$q->fetchColumn())){record_login_failure($pdo,$keys);json_response(['error'=>'We could not verify this request. Check your password and try again.'],422);}clear_login_failures($pdo,$keys);$email=strtolower(clean_text($data['email']??'',190));if(!filter_var($email,FILTER_VALIDATE_EMAIL))json_response(['error'=>'Enter a valid email address.'],422);$neutral='If the email can be changed, verification instructions have been sent.';$q=$pdo->prepare('SELECT id FROM users WHERE email=? AND id<>?');$q->execute([$email,$user['id']]);if(strcasecmp($email,(string)$user['email'])===0||$q->fetchColumn())json_response(['ok'=>true,'message'=>$neutral]);$token=bin2hex(random_bytes(32));$pdo->prepare('DELETE FROM email_change_requests WHERE user_id=? AND confirmed_at IS NULL')->execute([$user['id']]);$pdo->prepare('INSERT INTO email_change_requests(user_id,old_email,new_email,token_hash,expires_at) VALUES(?,?,?,?,DATE_ADD(NOW(),INTERVAL 1 HOUR))')->execute([$user['id'],$user['email'],$email,hash('sha256',$token)]);$url=rtrim(APP_BASE_URL,'/').'/index.php?account_action=verify-email&token='.rawurlencode($token);try{send_customer_notice($email,'Verify your new email address','Use this one-time link within one hour to confirm your new email address: '.$url);}catch(Throwable $e){error_log($e->getMessage());json_response(['error'=>'We could not send the verification email. Try again later.'],502);}audit_activity($pdo,'Requested email change','Account',(int)$user['id']);json_response(['ok'=>true,'message'=>$neutral]);}
 if($action==='account-password'&&$method==='POST'){if(($user['role']??'')!=='Customer')json_response(['error'=>'Customer account access only.'],403);$ip=(string)($_SERVER['REMOTE_ADDR']??'');$keys=[login_lookup_hash('account-password-user',(string)$user['id']),login_lookup_hash('account-password-ip',$ip)];if(login_is_limited($pdo,$keys))json_response(['error'=>'Too many attempts. Wait 15 minutes and try again.'],429);$q=$pdo->prepare('SELECT password_hash FROM users WHERE id=?');$q->execute([$user['id']]);$current=(string)($data['current_password']??'');if(!password_verify($current,(string)$q->fetchColumn())){record_login_failure($pdo,$keys);json_response(['error'=>'We could not verify this request. Check your password and try again.'],422);}$new=(string)($data['new_password']??'');if(strlen($new)<8||!preg_match('/[A-Z]/',$new)||!preg_match('/[a-z]/',$new)||!preg_match('/\d/',$new)||$new!==($data['confirm_password']??'')||hash_equals($current,$new))json_response(['error'=>'Choose a different password with at least 8 characters, uppercase, lowercase, and a number; both fields must match.'],422);clear_login_failures($pdo,$keys);$pdo->prepare('UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$user['id']]);$_SESSION['user']['session_version']=(int)$_SESSION['user']['session_version']+1;session_regenerate_id(true);$_SESSION['session_rotated_at']=time();$_SESSION['csrf_token']=bin2hex(random_bytes(32));audit_activity($pdo,'Changed password','Account',(int)$user['id']);try{send_customer_notice($user['email'],'Your password was changed','Your shop account password was changed. Other signed-in sessions have been signed out.');}catch(Throwable $e){error_log($e->getMessage());}json_response(['ok'=>true,'csrf_token'=>$_SESSION['csrf_token']]);}
 if ($action === 'payment-info' && $method === 'GET') {
        $row = $pdo->query('SELECT bank_name,bank_account_name,bank_account_number,gcash_name,gcash_number,gcash_qr,maya_name,maya_number,maya_qr FROM payment_settings WHERE id=1')->fetch() ?: [];
        json_response(['settings' => $row]);
    }
    if ($action === 'payment-settings' && $method === 'POST') {
        require_permission('roles.manage');
        $fields = ['bank_name'=>clean_text($_POST['bank_name'] ?? '',120),'bank_account_name'=>clean_text($_POST['bank_account_name'] ?? '',120),'bank_account_number'=>clean_text($_POST['bank_account_number'] ?? '',80),'gcash_name'=>clean_text($_POST['gcash_name'] ?? '',120),'gcash_number'=>clean_text($_POST['gcash_number'] ?? '',40),'maya_name'=>clean_text($_POST['maya_name'] ?? '',120),'maya_number'=>clean_text($_POST['maya_number'] ?? '',40)];
        $old = $pdo->query('SELECT gcash_qr,maya_qr FROM payment_settings WHERE id=1')->fetch() ?: [];
        $qrDir = __DIR__ . '/assets/uploads/payment-qr';
        if (!is_dir($qrDir) && !mkdir($qrDir,0755,true) && !is_dir($qrDir)) json_response(['error'=>'Could not prepare QR image storage.'],500);
        foreach (['gcash','maya'] as $wallet) {
            $path = $old[$wallet.'_qr'] ?? null;
            if (isset($_FILES[$wallet.'_qr']) && $_FILES[$wallet.'_qr']['error'] !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES[$wallet.'_qr']; $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
                if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5*1024*1024 || !in_array($mime,['image/jpeg','image/png','image/webp'],true)) json_response(['error'=>'Wallet QR images must be JPG, PNG, or WebP up to 5 MB.'],422);
                $ext = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]; $name = bin2hex(random_bytes(18)).'.'.$ext;
                if (!move_uploaded_file($file['tmp_name'],$qrDir.'/'.$name)) json_response(['error'=>'Could not save QR image.'],500);
                $path = 'assets/uploads/payment-qr/'.$name;
            }
            $fields[$wallet.'_qr'] = $path;
        }
        $stmt = $pdo->prepare('UPDATE payment_settings SET bank_name=?,bank_account_name=?,bank_account_number=?,gcash_name=?,gcash_number=?,gcash_qr=?,maya_name=?,maya_number=?,maya_qr=? WHERE id=1');
        $stmt->execute([$fields['bank_name'],$fields['bank_account_name'],$fields['bank_account_number'],$fields['gcash_name'],$fields['gcash_number'],$fields['gcash_qr'],$fields['maya_name'],$fields['maya_number'],$fields['maya_qr']]);
        audit_activity($pdo,'Updated manual payment details','Payment settings',1);
        json_response(['ok'=>true]);
    }
    if ($action === 'payment-proof' && $method === 'GET') {
        require_permission('orders.view');
        $orderId = (int)($_GET['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT o.user_id,p.proof_path FROM payment_submissions p JOIN orders o ON o.id=p.order_id WHERE o.id=?'); $stmt->execute([$orderId]); $proof = $stmt->fetch();
        if (!$proof) json_response(['error'=>'Proof not found.'],404);
        $privateRoot = __DIR__ . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'private-payment-proofs';
        $file = $privateRoot . DIRECTORY_SEPARATOR . basename((string)$proof['proof_path']);
        if (!is_file($file)) json_response(['error'=>'Proof file is unavailable.'],404);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file) ?: 'application/octet-stream';
        header('Content-Type: '.$mime); header('Content-Length: '.filesize($file)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); header('Content-Disposition: inline; filename="payment-proof"'); readfile($file); exit;
    }
    if ($action === 'payments' && $method === 'GET') {
        require_permission('orders.view');
        $filter = (string)($_GET['status'] ?? 'Pending');
        $clauses=[];$params=[];
        if ($filter==='Pending') $clauses[]="o.status='Pending verification'";
        elseif ($filter==='Approved') $clauses[]="o.payment_status='Paid'";
        elseif ($filter==='Rejected') $clauses[]="o.status='Payment rejected'";
        elseif ($filter!=='All') json_response(['error'=>'Invalid payment filter.'],422);
        $methodFilter=(string)($_GET['method']??''); if ($methodFilter!=='') { if(!in_array($methodFilter,['Debit Card (Bank Transfer)','GCash','Maya'],true))json_response(['error'=>'Invalid payment method.'],422);$clauses[]='o.payment_method=?';$params[]=$methodFilter; }
        $from=(string)($_GET['from']??'');$to=(string)($_GET['to']??'');if($from!==''&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)){$clauses[]='DATE(p.submitted_at)>=?';$params[]=$from;}if($to!==''&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$to)){$clauses[]='DATE(p.submitted_at)<=?';$params[]=$to;}
        $where=$clauses?' WHERE '.implode(' AND ',$clauses):'';
        $stmt=$pdo->prepare("SELECT o.id,o.total,o.status,o.payment_status,o.payment_method,o.created_at,o.billing_name,o.billing_email,u.name AS customer,p.reference_number,p.amount_paid,p.payment_date,p.note,p.submitted_at,p.duplicate_reference,p.rejection_reason,p.verified_at,reviewer.name AS verified_by_name,RIGHT(p.proof_path,4) AS proof_extension FROM orders o JOIN users u ON u.id=o.user_id LEFT JOIN payment_submissions p ON p.order_id=o.id LEFT JOIN users reviewer ON reviewer.id=p.verified_by$where ORDER BY p.submitted_at DESC,o.id DESC LIMIT 200");
        $stmt->execute($params); json_response(['payments'=>$stmt->fetchAll()]);
    }
    if ($action === 'payments' && $method === 'PATCH') {
        $actor=require_permission('orders.manage'); $orderId=(int)($data['id']??0); $decision=(string)($data['decision']??'');
        $stmt=$pdo->prepare('SELECT o.status,o.total,o.payment_status,p.reference_number,p.amount_paid,p.duplicate_reference FROM orders o JOIN payment_submissions p ON p.order_id=o.id WHERE o.id=?');$stmt->execute([$orderId]);$payment=$stmt->fetch();
        if (!$payment || $payment['status']!=='Pending verification') json_response(['error'=>'This payment is no longer waiting for review.'],409);
        if ($decision==='approve') {
            if ((int)($payment['duplicate_reference']??0)===1) json_response(['error'=>'This reference is flagged as a duplicate. Ask the customer for a unique payment reference before approval.'],409);
            $pdo->prepare("UPDATE orders SET status='Processing',payment_status='Paid',paid_at=NOW() WHERE id=?")->execute([$orderId]);
            $pdo->prepare('UPDATE payment_submissions SET verified_by=?,verified_at=NOW(),rejection_reason=NULL WHERE order_id=?')->execute([$actor['id'],$orderId]);
            audit_activity($pdo,'Approved manual payment','Order',$orderId,'Reference '.$payment['reference_number']);
            $sent=false;try{email_paid_order($pdo,$orderId);$sent=true;}catch(Throwable $mailError){error_log('Manual payment approval email failed: '.$mailError->getMessage());}
            json_response(['ok'=>true,'email_sent'=>$sent]);
        }
        if ($decision==='reject') {
            $reason=clean_text($data['reason']??'',255); if ($reason==='') json_response(['error'=>'Enter a rejection reason.'],422);
            $pdo->prepare("UPDATE orders SET status='Payment rejected',payment_status='Rejected' WHERE id=?")->execute([$orderId]);
            $pdo->prepare('UPDATE payment_submissions SET verified_by=?,verified_at=NOW(),rejection_reason=? WHERE order_id=?')->execute([$actor['id'],$reason,$orderId]);
            audit_activity($pdo,'Rejected manual payment','Order',$orderId,$reason);
            $contact=$pdo->prepare('SELECT billing_email,billing_name FROM orders WHERE id=?');$contact->execute([$orderId]);$to=$contact->fetch();$sent=false;try{send_customer_notice((string)$to['billing_email'],'Action needed for order #'.$orderId,'Hi '.$to['billing_name']."\r\n\r\nWe could not verify the payment proof for order #{$orderId}. Reason: {$reason}\r\nPlease sign in to your account, open My orders, and upload corrected payment details.");$sent=true;}catch(Throwable $mailError){error_log('Payment rejection email failed: '.$mailError->getMessage());}
            json_response(['ok'=>true,'email_sent'=>$sent]);
        }
        json_response(['error'=>'Choose approve or reject.'],422);
    }
    if ($action === 'payment-resubmit' && $method === 'POST') {
        $orderId=(int)($_POST['order_id']??0);$reference=clean_text($_POST['reference_number']??'',120);$amount=(float)($_POST['amount_paid']??0);$when=(string)($_POST['payment_date']??'');$note=clean_text($_POST['payment_note']??'',500);
        $stmt=$pdo->prepare("SELECT total,status,user_id FROM orders WHERE id=? AND user_id=?");$stmt->execute([$orderId,$user['id']]);$order=$stmt->fetch();
        if(!$order||$order['status']!=='Payment rejected')json_response(['error'=>'This order is not awaiting a replacement proof.'],409);
        if($reference===''||!preg_match('/^\d+(?:\.\d{1,2})?$/',(string)($_POST['amount_paid']??''))||(int)round($amount*100)!==(int)round((float)$order['total']*100)||!isset($_FILES['proof'])||$_FILES['proof']['error']!==UPLOAD_ERR_OK)json_response(['error'=>'Enter a reference, exact order amount, payment date, and replacement proof.'],422);
        $date=DateTime::createFromFormat('!Y-m-d\TH:i',$when);if(!$date||$date->format('Y-m-d\TH:i')!==$when)json_response(['error'=>'Enter the payment date and time.'],422);
        $file=$_FILES['proof'];$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);if($file['size']>5*1024*1024||!in_array($mime,['image/jpeg','image/png','application/pdf'],true))json_response(['error'=>'Proof must be JPG, PNG, or PDF up to 5 MB.'],422);
        $dir=__DIR__ . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'private-payment-proofs';if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))json_response(['error'=>'Private proof storage is unavailable.'],500);
        $ext=['image/jpeg'=>'jpg','image/png'=>'png','application/pdf'=>'pdf'][$mime];$name=bin2hex(random_bytes(24)).'.'.$ext;if(!move_uploaded_file($file['tmp_name'],$dir.DIRECTORY_SEPARATOR.$name))json_response(['error'=>'Could not save replacement proof.'],500);
        $duplicate=$pdo->prepare('SELECT COUNT(*) FROM payment_submissions WHERE LOWER(reference_number)=LOWER(?) AND order_id<>?');$duplicate->execute([$reference,$orderId]);
        $old=$pdo->prepare('SELECT proof_path,reference_number FROM payment_submissions WHERE order_id=?');$old->execute([$orderId]);$oldRow=$old->fetch();$oldName=$oldRow['proof_path']??null;
        $isDuplicate=(int)$duplicate->fetchColumn()>0;
        $pdo->prepare("UPDATE payment_submissions SET reference_number=?,amount_paid=?,payment_date=?,proof_path=?,note=?,duplicate_reference=?,submitted_at=NOW(),verified_by=NULL,verified_at=NULL,rejection_reason=NULL WHERE order_id=?")->execute([$reference,$amount,$date->format('Y-m-d H:i:s'),$name,$note,$isDuplicate?1:0,$orderId]);
        if($isDuplicate)$pdo->prepare('UPDATE payment_submissions SET duplicate_reference=1 WHERE LOWER(reference_number)=LOWER(?)')->execute([$reference]);
        if(is_array($oldRow)&&strcasecmp((string)$oldRow['reference_number'],$reference)!==0){$remaining=$pdo->prepare('SELECT COUNT(*) FROM payment_submissions WHERE LOWER(reference_number)=LOWER(?)');$remaining->execute([$oldRow['reference_number']]);if((int)$remaining->fetchColumn()<=1)$pdo->prepare('UPDATE payment_submissions SET duplicate_reference=0 WHERE LOWER(reference_number)=LOWER(?)')->execute([$oldRow['reference_number']]);}
        $pdo->prepare("UPDATE orders SET status='Pending verification',payment_status='Awaiting confirmation' WHERE id=?")->execute([$orderId]);
        if(is_string($oldName)&&$oldName!==$name){$oldFile=__DIR__ . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'private-payment-proofs'.DIRECTORY_SEPARATOR.basename($oldName);if(is_file($oldFile))unlink($oldFile);}
        audit_activity($pdo,'Resubmitted payment proof','Order',$orderId);json_response(['ok'=>true]);
    }
    if ($action === 'security-2fa' && $method === 'GET') {
        $admin = require_permission('security.manage');
        $stmt = $pdo->prepare('SELECT totp_enabled FROM users WHERE id=?');
        $stmt->execute([$admin['id']]);
        json_response(['enabled' => (bool) $stmt->fetchColumn()]);
    }
    if ($action === 'security-2fa' && $method === 'POST') {
        $admin = require_permission('security.manage');
        $task = (string) ($data['task'] ?? '');
        if ($task === 'begin') {
            $secret = base32_encode_secret(random_bytes(20));
            $_SESSION['pending_totp_secret'] = $secret;
            $_SESSION['pending_totp_since'] = time();
            $label = rawurlencode('Core Components:' . $admin['email']);
            $issuer = rawurlencode('Core Components');
            json_response(['secret' => $secret, 'otpauth_uri' => "otpauth://totp/{$label}?secret={$secret}&issuer={$issuer}&algorithm=SHA1&digits=6&period=30"]);
        }
        if ($task === 'enable') {
            $secret = (string) ($_SESSION['pending_totp_secret'] ?? '');
            if (time() - (int) ($_SESSION['pending_totp_since'] ?? 0) > 600) {
                unset($_SESSION['pending_totp_secret'], $_SESSION['pending_totp_since']);
                json_response(['error' => 'Authenticator setup expired. Start setup again.'], 422);
            }
            $attemptKeys = [login_lookup_hash('email', (string) $admin['email']), login_lookup_hash('ip', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'))];
            if (login_is_limited($pdo, $attemptKeys)) json_response(['error' => 'Too many code attempts. Wait 15 minutes and try again.'], 429);
            if ($secret === '' || !verify_totp($secret, (string) ($data['code'] ?? ''))) {
                record_login_failure($pdo, $attemptKeys);
                json_response(['error' => 'The code did not match. Enter the current code from your authenticator app.'], 422);
            }
            clear_login_failures($pdo, $attemptKeys);
            $stmt = $pdo->prepare('UPDATE users SET totp_secret=?,totp_enabled=1,session_version=session_version+1 WHERE id=?');
            $stmt->execute([$secret, $admin['id']]);
            unset($_SESSION['pending_totp_secret'], $_SESSION['pending_totp_since']);
            $_SESSION['user']['session_version'] = (int) ($_SESSION['user']['session_version'] ?? 0) + 1;
            session_regenerate_id(true);
            $_SESSION['session_rotated_at'] = time();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            audit_activity($pdo, 'Enabled two-factor authentication', 'Security', $admin['id']);
            json_response(['ok' => true, 'enabled' => true, 'csrf_token' => $_SESSION['csrf_token']]);
        }
        if ($task === 'disable') {
            $stmt = $pdo->prepare('SELECT password_hash,totp_secret,totp_enabled FROM users WHERE id=?');
            $stmt->execute([$admin['id']]);
            $account = $stmt->fetch();
            $attemptKeys = [login_lookup_hash('email', (string) $admin['email']), login_lookup_hash('ip', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'))];
            if (login_is_limited($pdo, $attemptKeys)) json_response(['error' => 'Too many code attempts. Wait 15 minutes and try again.'], 429);
            if (!$account || !(int) $account['totp_enabled'] || !password_verify((string) ($data['password'] ?? ''), $account['password_hash']) || !verify_totp((string) $account['totp_secret'], (string) ($data['code'] ?? ''))) {
                record_login_failure($pdo, $attemptKeys);
                json_response(['error' => 'Enter your current password and a valid authenticator code to turn off two-factor authentication.'], 422);
            }
            clear_login_failures($pdo, $attemptKeys);
            $stmt = $pdo->prepare('UPDATE users SET totp_secret=NULL,totp_enabled=0,session_version=session_version+1 WHERE id=?');
            $stmt->execute([$admin['id']]);
            $_SESSION['user']['session_version'] = (int) ($_SESSION['user']['session_version'] ?? 0) + 1;
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            audit_activity($pdo, 'Disabled two-factor authentication', 'Security', $admin['id']);
            json_response(['ok' => true, 'enabled' => false, 'csrf_token' => $_SESSION['csrf_token']]);
        }
        if ($task === 'change-password') {
            $current = (string) ($data['current_password'] ?? '');
            $newPassword = (string) ($data['new_password'] ?? '');
            $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id=?');
            $stmt->execute([$admin['id']]);
            $hash = (string) $stmt->fetchColumn();
            if (!password_verify($current, $hash)) json_response(['error' => 'Current password is incorrect.'], 422);
            if (strlen($newPassword) < 12 || $newPassword === $current) json_response(['error' => 'Choose a new password with at least 12 characters that differs from your current password.'], 422);
            $stmt = $pdo->prepare('UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=?');
            $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $admin['id']]);
            $_SESSION['user']['session_version'] = (int) ($_SESSION['user']['session_version'] ?? 0) + 1;
            session_regenerate_id(true);
            $_SESSION['session_rotated_at'] = time();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            audit_activity($pdo, 'Changed password', 'Security', $admin['id']);
            json_response(['ok' => true, 'csrf_token' => $_SESSION['csrf_token']]);
        }
        json_response(['error' => 'Unknown security action.'], 422);
    }
    if ($action === 'admin-users' && $method === 'GET') {
        require_permission('roles.manage');
        $users = $pdo->query("SELECT id,name,email,role,permissions_customized,totp_enabled,created_at FROM users WHERE role IN ('Owner','Manager','Staff') ORDER BY FIELD(role,'Owner','Manager','Staff'),name")->fetchAll();
        $permissionQuery = $pdo->prepare('SELECT permission FROM user_permissions WHERE user_id=? ORDER BY permission');
        foreach ($users as &$teamUser) {
            $permissionQuery->execute([(int) $teamUser['id']]);
            $teamUser['permissions'] = $permissionQuery->fetchAll(PDO::FETCH_COLUMN);
        }
        unset($teamUser);
        json_response(['users' => $users]);
    }
    if ($action === 'admin-users' && $method === 'POST') {
        $owner = require_permission('roles.manage');
        $name = clean_text($data['name'] ?? '', 120);
        $email = strtolower(trim(clean_text($data['email'] ?? '', 190)));
        $password = (string) ($data['password'] ?? '');
        $role = (string) ($data['role'] ?? '');
        $emailValid = preg_match('/^[^@\s]+@[^@\s]+$/', $email) === 1;
        $allowedPermissions = ['orders.view','orders.manage','products.view','products.create','inventory.view','inventory.manage','customers.view','promotions.manage','reports.view','appointments.view','appointments.manage'];
        $rawPermissions = $data['permissions'] ?? [];
        if (!is_array($rawPermissions)) $rawPermissions = [];
        $validPermissions = array_values(array_filter($rawPermissions, static fn($permission) => is_string($permission) && in_array($permission, $allowedPermissions, true)));
        if (count($validPermissions) !== count($rawPermissions)) json_response(['error' => 'One or more selected privileges are invalid. Refresh the page and try again.'], 422);
        $requestedPermissions = array_values(array_unique($validPermissions));
        foreach (['orders.manage'=>'orders.view','inventory.manage'=>'inventory.view','products.create'=>'products.view','appointments.manage'=>'appointments.view'] as $actionPermission=>$viewPermission) {
            if (in_array($actionPermission, $requestedPermissions, true)) $requestedPermissions[] = $viewPermission;
        }
        if ($role === 'Staff') $requestedPermissions[] = 'dashboard.view';
        $requestedPermissions = array_values(array_unique($requestedPermissions));
        if ($name === '' || strlen($name) > 120 || !$emailValid || !in_array($role, ['Manager','Staff'], true) || strlen($password) < 12)
            json_response(['error' => 'Enter a name, an email or sign-in name like staff@demo, Manager or Staff role, and a password of at least 12 characters.'], 422);
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('INSERT INTO users(name,email,password_hash,role,permissions_customized) VALUES(?,?,?,?,?)');
            $stmt->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),$role,$role === 'Staff' ? 1 : 0]);
        } catch (PDOException $e) {
            $pdo->rollBack();
            if ($e->getCode() === '23000') json_response(['error' => 'An account with that email already exists.'], 409);
            throw $e;
        }
        $id = (int) $pdo->lastInsertId();
        if ($role === 'Staff' && $requestedPermissions) {
            $insertPermission = $pdo->prepare('INSERT INTO user_permissions(user_id,permission) VALUES(?,?)');
            foreach ($requestedPermissions as $permission) $insertPermission->execute([$id,$permission]);
        }
        $pdo->commit();
        audit_activity($pdo, 'Created staff account', 'User', $id, 'Assigned role ' . $role . ($role === 'Staff' ? '; privileges: ' . implode(', ', $requestedPermissions) : ''));
        json_response(['ok' => true, 'id' => $id], 201);
    }
    if ($action === 'admin-users' && $method === 'PATCH') {
        $owner = require_permission('roles.manage');
        $id = (int) ($data['id'] ?? 0);
        if (array_key_exists('permissions', $data)) {
            $permissions = $data['permissions'];
            if ($id < 1 || !is_array($permissions)) json_response(['error' => 'Choose valid staff privileges.'], 422);
            $stmt = $pdo->prepare('SELECT role FROM users WHERE id=?');
            $stmt->execute([$id]);
            if ($stmt->fetchColumn() !== 'Staff') json_response(['error' => 'Privileges can only be customized for Staff accounts.'], 422);
            $allowed = ['orders.view','orders.manage','products.view','products.create','inventory.view','inventory.manage','customers.view','promotions.manage','reports.view','appointments.view','appointments.manage'];
            $valid = array_values(array_filter($permissions, static fn($permission) => is_string($permission) && in_array($permission, $allowed, true)));
            if (count($valid) !== count($permissions)) json_response(['error' => 'One or more selected privileges are invalid.'], 422);
            $valid = array_values(array_unique($valid));
            foreach (['orders.manage'=>'orders.view','inventory.manage'=>'inventory.view','products.create'=>'products.view','appointments.manage'=>'appointments.view'] as $actionPermission=>$viewPermission) {
                if (in_array($actionPermission, $valid, true)) $valid[] = $viewPermission;
            }
            $valid = array_values(array_unique($valid));
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM user_permissions WHERE user_id=?')->execute([$id]);
            if ($valid) {
                $insert = $pdo->prepare('INSERT INTO user_permissions(user_id,permission) VALUES(?,?)');
                foreach ($valid as $permission) $insert->execute([$id,$permission]);
            }
            $pdo->prepare('UPDATE users SET permissions_customized=1 WHERE id=?')->execute([$id]);
            $pdo->commit();
            audit_activity($pdo, 'Changed staff privileges', 'User', $id, $valid ? implode(', ', $valid) : 'No optional privileges');
            json_response(['ok' => true]);
        }
        $role = (string) ($data['role'] ?? '');
        if ($id < 1 || !in_array($role, ['Owner','Manager','Staff','Customer'], true)) json_response(['error' => 'Choose a valid account role.'], 422);
        if ($id === (int) $owner['id'] && $role !== 'Owner') json_response(['error' => 'You cannot remove your own Owner role.'], 422);
        $stmt = $pdo->prepare('SELECT role FROM users WHERE id=?');
        $stmt->execute([$id]);
        $oldRole = $stmt->fetchColumn();
        if (!is_string($oldRole)) json_response(['error' => 'Account not found.'], 404);
        if ($oldRole === 'Owner' && $role !== 'Owner' && (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='Owner'")->fetchColumn() <= 1)
            json_response(['error' => 'At least one Owner account must remain.'], 422);
        $stmt = $pdo->prepare('UPDATE users SET role=?,permissions_customized=IF(?=\'Staff\',permissions_customized,0) WHERE id=?');
        $stmt->execute([$role,$role,$id]);
        if ($role !== 'Staff') $pdo->prepare('DELETE FROM user_permissions WHERE user_id=?')->execute([$id]);
        audit_activity($pdo, 'Changed account role', 'User', $id, $oldRole . ' → ' . $role);
        json_response(['ok' => true]);
    }
    if ($action === 'activity-log' && $method === 'GET') {
        require_permission('activity.view');
        $limit = min(200, max(20, (int) ($_GET['limit'] ?? 100)));
        $stmt = $pdo->query('SELECT id,actor_name,actor_role,action,entity,entity_id,details,ip_address,created_at FROM activity_log ORDER BY id DESC LIMIT ' . $limit);
        json_response(['activities' => $stmt->fetchAll()]);
    }
    if ($action === 'categories' && $method === 'GET') {
        $sql = 'SELECT c.name,c.image_path,COUNT(p.id) AS product_count FROM shop_categories c LEFT JOIN products p ON p.category=c.name AND p.active=1 GROUP BY c.name,c.image_path HAVING COUNT(p.id)>0 ORDER BY c.name';
        json_response(['categories' => $pdo->query($sql)->fetchAll()]);
    }
    if ($action === 'categories' && $method === 'POST') {
        require_permission('products.create');
        $category = clean_text($data['category'] ?? '', 80);
        if ($category === '')
            json_response(['error' => 'Choose a category.'], 422);
        $stmt = $pdo->prepare('SELECT image_path FROM shop_categories WHERE name=?');
        $stmt->execute([$category]);
        $existing = $stmt->fetch();
        if (!$existing)
            json_response(['error' => 'That category is not available.'], 404);
        if (!isset($_FILES['image']) || $_FILES['image']['error'] === UPLOAD_ERR_NO_FILE)
            json_response(['error' => 'Choose a category picture to upload.'], 422);
        $file = $_FILES['image'];
        if ($file['error'] !== UPLOAD_ERR_OK)
            json_response(['error' => 'The category picture could not be uploaded.'], 422);
        if ($file['size'] > 5 * 1024 * 1024)
            json_response(['error' => 'Choose an image smaller than 5 MB.'], 422);
        $imageInfo = @getimagesize($file['tmp_name']);
        $mime = $imageInfo['mime'] ?? '';
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!$imageInfo || !isset($extensions[$mime]))
            json_response(['error' => 'Use a JPG, PNG, or WebP category picture.'], 422);
        $uploadDir = __DIR__ . '/assets/uploads/categories';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true))
            json_response(['error' => 'The category picture folder is unavailable.'], 500);
        $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename))
            json_response(['error' => 'The category picture could not be saved.'], 500);
        $imagePath = 'assets/uploads/categories/' . $filename;
        $stmt = $pdo->prepare('UPDATE shop_categories SET image_path=? WHERE name=?');
        $stmt->execute([$imagePath, $category]);
        audit_activity($pdo, 'Updated category image', 'Category', $category);
        $oldPath = (string) ($existing['image_path'] ?? '');
        if (str_starts_with($oldPath, 'assets/uploads/categories/') && is_file(__DIR__ . '/' . $oldPath))
            unlink(__DIR__ . '/' . $oldPath);
        json_response(['ok' => true, 'image_path' => $imagePath]);
    }
    if ($action === 'categories' && $method === 'PATCH') {
        require_permission('products.create');
        $category = clean_text($data['category'] ?? '', 80);
        $newName = clean_text($data['new_name'] ?? '', 80);
        if ($category === '' || $newName === '')
            json_response(['error' => 'Enter a category name.'], 422);
        $stmt = $pdo->prepare('SELECT name FROM shop_categories WHERE name=?');
        $stmt->execute([$category]);
        if (!$stmt->fetch())
            json_response(['error' => 'That category is not available.'], 404);
        if ($newName !== $category) {
            $stmt = $pdo->prepare('SELECT name FROM shop_categories WHERE name=?');
            $stmt->execute([$newName]);
            if ($stmt->fetch())
                json_response(['error' => 'A category with that name already exists.'], 409);
        }
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE products SET category=? WHERE category=?');
            $stmt->execute([$newName, $category]);
            if ($newName !== $category) {
                $stmt = $pdo->prepare('UPDATE shop_categories SET name=? WHERE name=?');
                $stmt->execute([$newName, $category]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction())
                $pdo->rollBack();
            throw $e;
        }
        audit_activity($pdo, 'Renamed category', 'Category', $newName, $category . ' → ' . $newName);
        json_response(['ok' => true, 'name' => $newName]);
    }
    if ($action === 'categories' && $method === 'DELETE') {
        require_permission('products.delete');
        $category = clean_text($data['category'] ?? '', 80);
        if ($category === '')
            json_response(['error' => 'Choose a category to delete.'], 422);
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT name FROM shop_categories WHERE name=? FOR UPDATE');
            $stmt->execute([$category]);
            if (!$stmt->fetch()) {
                $pdo->rollBack();
                json_response(['error' => 'That category is not available.'], 404);
            }
            // Keep product rows so historical order receipts remain valid, but remove
            // every product in the category from the active inventory and storefront.
            $stmt = $pdo->prepare('UPDATE products SET active=0 WHERE category=?');
            $stmt->execute([$category]);
            $stmt = $pdo->prepare('DELETE FROM shop_categories WHERE name=?');
            $stmt->execute([$category]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction())
                $pdo->rollBack();
            throw $e;
        }
        audit_activity($pdo, 'Deleted category', 'Category', $category, 'Products in category were deactivated');
        json_response(['ok' => true]);
    }
    if ($action === 'store-banner' && $method === 'GET') {
        json_response(['banners' => $pdo->query('SELECT id,image_path,created_at FROM store_banners ORDER BY id')->fetchAll()]);
    }
    if ($action === 'store-banner' && $method === 'POST') {
        require_permission('promotions.manage');
        if (!isset($_FILES['image']) || $_FILES['image']['error'] === UPLOAD_ERR_NO_FILE)
            json_response(['error' => 'Choose a banner picture to upload.'], 422);
        $file = $_FILES['image'];
        if ($file['error'] !== UPLOAD_ERR_OK)
            json_response(['error' => 'The banner picture could not be uploaded.'], 422);
        if ($file['size'] > 5 * 1024 * 1024)
            json_response(['error' => 'Choose an image smaller than 5 MB.'], 422);
        $imageInfo = @getimagesize($file['tmp_name']);
        $mime = $imageInfo['mime'] ?? '';
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!$imageInfo || !isset($extensions[$mime]))
            json_response(['error' => 'Use a JPG, PNG, or WebP banner picture.'], 422);
        $uploadDir = __DIR__ . '/assets/uploads/banners';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true))
            json_response(['error' => 'The banner picture folder is unavailable.'], 500);
        $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename))
            json_response(['error' => 'The banner picture could not be saved.'], 500);
        $imagePath = 'assets/uploads/banners/' . $filename;
        try {
            $stmt = $pdo->prepare('INSERT INTO store_banners(image_path) VALUES(?)');
            $stmt->execute([$imagePath]);
        } catch (Throwable $e) {
            if (is_file(__DIR__ . '/' . $imagePath)) unlink(__DIR__ . '/' . $imagePath);
            throw $e;
        }
        $bannerId = (int) $pdo->lastInsertId();
        audit_activity($pdo, 'Added slideshow banner', 'Store banner', $bannerId);
        json_response(['ok' => true, 'id' => $bannerId, 'image_path' => $imagePath], 201);
    }
    if ($action === 'store-banner' && $method === 'DELETE') {
        require_permission('promotions.manage');
        $id = (int) ($data['id'] ?? 0);
        if ($id < 1)
            json_response(['error' => 'Choose a banner slide to remove.'], 422);
        $stmt = $pdo->prepare('SELECT image_path FROM store_banners WHERE id=?');
        $stmt->execute([$id]);
        $imagePath = $stmt->fetchColumn();
        if (!is_string($imagePath))
            json_response(['error' => 'That banner slide is no longer available.'], 404);
        $stmt = $pdo->prepare('DELETE FROM store_banners WHERE id=?');
        $stmt->execute([$id]);
        if (str_starts_with($imagePath, 'assets/uploads/banners/') && is_file(__DIR__ . '/' . $imagePath))
            unlink(__DIR__ . '/' . $imagePath);
        audit_activity($pdo, 'Removed slideshow banner', 'Store banner', $id);
        json_response(['ok' => true]);
    }
    if ($action === 'products' && $method === 'GET') {
        $products = $pdo->query('SELECT p.id,p.sku,p.name,p.category,p.description,p.icon,p.image_path,p.price,p.old_price,p.stock,p.created_at,(SELECT COALESCE(SUM(oi.quantity),0) FROM order_items oi WHERE oi.product_id=p.id) AS sold_count FROM products p WHERE p.active=1 ORDER BY p.id')->fetchAll();
        json_response(['products' => $products]);
    }
    if ($action === 'receipt' && $method === 'GET') {
        if (is_admin_role((string) $user['role'])) require_permission('orders.view');
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT o.id,o.user_id,u.name AS customer,u.email AS account_email,o.total,o.status,o.created_at,o.billing_name,o.billing_email,o.billing_address,o.payment_method,o.payment_status FROM orders o JOIN users u ON u.id=o.user_id WHERE o.id=?');
        $stmt->execute([$id]);
        $receipt = $stmt->fetch();
        if (!$receipt || (!is_admin_role((string) $user['role']) && (int) $receipt['user_id'] !== (int) $user['id'])) json_response(['error' => 'Receipt not found.'], 404);
        $stmt = $pdo->prepare('SELECT product_name,quantity,unit_price FROM order_items WHERE order_id=? ORDER BY id');
        $stmt->execute([$id]);
        $receipt['items'] = $stmt->fetchAll();
        $receipt['receipt_number'] = 'CC-' . str_pad((string) $receipt['id'], 8, '0', STR_PAD_LEFT);
        $receipt['billing_name'] = $receipt['billing_name'] ?: $receipt['customer'];
        $receipt['billing_email'] = $receipt['billing_email'] ?: $receipt['account_email'];
        json_response(['receipt' => $receipt]);
    }
    if ($action === 'orders' && $method === 'GET') {
        if (is_admin_role((string) $user['role'])) require_permission('orders.view');
        $sql = "SELECT o.id,o.user_id,u.name AS customer,o.total,o.status,o.created_at,o.billing_name,o.billing_email,o.payment_method,o.payment_status,MAX(ps.reference_number) AS reference_number,MAX(ps.amount_paid) AS amount_paid,MAX(ps.payment_date) AS payment_date,MAX(ps.rejection_reason) AS rejection_reason,GROUP_CONCAT(CONCAT(oi.product_name,' × ',oi.quantity) ORDER BY oi.id SEPARATOR ', ') AS items FROM orders o JOIN users u ON u.id=o.user_id JOIN order_items oi ON oi.order_id=o.id LEFT JOIN payment_submissions ps ON ps.order_id=o.id";
        $params = [];
        if (!is_admin_role((string) $user['role'])) {
            $sql .= ' WHERE o.user_id=?';
            $params[] = $user['id'];
        }
        $sql .= ' GROUP BY o.id,o.user_id,u.name,o.total,o.status,o.created_at,o.billing_name,o.billing_email,o.payment_method,o.payment_status ORDER BY o.created_at DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        json_response(['orders' => $stmt->fetchAll()]);
    }
    if ($action === 'admin-dashboard' && $method === 'GET') {
        $dashboardUser = require_permission('dashboard.view');
        $reportScope = ($_GET['scope'] ?? '') === 'reports';
        if ($reportScope) require_permission('reports.view');
        $canViewSales = has_permission($dashboardUser, 'reports.view');
        $canViewProducts = has_permission($dashboardUser, 'products.view');
        $period = (string) ($_GET['period'] ?? '7d');
        if (!in_array($period, ['7d', '30d', '12m'], true))
            $period = '7d';
        $summary = [
            'today_sales' => $canViewSales ? (float) $pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status='Paid' AND paid_at>=CURRENT_DATE AND paid_at<DATE_ADD(CURRENT_DATE,INTERVAL 1 DAY)")->fetchColumn() : null,
            'total_orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
            'pending_orders' => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status='Pending verification'")->fetchColumn(),
            'low_stock' => (int) $pdo->query('SELECT COUNT(*) FROM products WHERE active=1 AND stock<10')->fetchColumn(),
            'new_customers' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='Customer' AND DATE(created_at)=CURRENT_DATE")->fetchColumn()
        ];
        if ($period === '12m') {
            $sql = "SELECT DATE_FORMAT(paid_at,'%Y-%m-01') AS day,SUM(total) AS sales FROM orders WHERE payment_status='Paid' AND paid_at>=DATE_SUB(CURRENT_DATE,INTERVAL 11 MONTH) GROUP BY DATE_FORMAT(paid_at,'%Y-%m') ORDER BY day";
            $chartFormat = 'month';
        } else {
            $days = $period === '30d' ? 30 : 7;
            $sql = "SELECT DATE(paid_at) AS day,SUM(total) AS sales FROM orders WHERE payment_status='Paid' AND paid_at>=DATE_SUB(CURRENT_DATE,INTERVAL " . ($days - 1) . " DAY) GROUP BY DATE(paid_at) ORDER BY day";
            $chartFormat = 'day';
        }
        $salesRows = $pdo->query($sql)->fetchAll();
        $salesByDate = [];
        foreach ($salesRows as $row)
            $salesByDate[(string) $row['day']] = (float) $row['sales'];
        $chart = [];
        if ($chartFormat === 'month') {
            for ($i = 11; $i >= 0; $i--) {
                $date = new DateTimeImmutable('first day of this month');
                $date = $date->modify('-' . $i . ' months');
                $key = $date->format('Y-m-01');
                $chart[] = ['label' => $date->format('M'), 'sales' => $canViewSales ? ($salesByDate[$key] ?? 0) : 0];
            }
        } else {
            $days = $period === '30d' ? 30 : 7;
            for ($i = $days - 1; $i >= 0; $i--) {
                $date = new DateTimeImmutable('today');
                $date = $date->modify('-' . $i . ' days');
                $key = $date->format('Y-m-d');
                $chart[] = ['label' => $period === '7d' ? $date->format('D') : $date->format('M j'), 'sales' => $canViewSales ? ($salesByDate[$key] ?? 0) : 0];
            }
        }
        $bestSellers = $canViewProducts ? $pdo->query("SELECT p.id,p.name,p.sku,p.image_path,p.icon,COALESCE(SUM(CASE WHEN o.payment_status<>'Failed' AND o.status<>'Cancelled' THEN oi.quantity ELSE 0 END),0) AS units_sold FROM products p LEFT JOIN order_items oi ON oi.product_id=p.id LEFT JOIN orders o ON o.id=oi.order_id WHERE p.active=1 GROUP BY p.id,p.name,p.sku,p.image_path,p.icon ORDER BY units_sold DESC,p.name LIMIT 5")->fetchAll() : [];
        $lowStock = $pdo->query('SELECT id,name,sku,stock,image_path,icon FROM products WHERE active=1 AND stock<10 ORDER BY stock ASC,name LIMIT 8')->fetchAll();
        $orderTotalSelect = $canViewSales ? 'o.total' : 'NULL AS total';
        $recentOrders = $pdo->query("SELECT o.id,u.name AS customer,{$orderTotalSelect},o.status,o.payment_status,o.created_at,GROUP_CONCAT(CONCAT(oi.product_name,' × ',oi.quantity) ORDER BY oi.id SEPARATOR ', ') AS items FROM orders o JOIN users u ON u.id=o.user_id JOIN order_items oi ON oi.order_id=o.id GROUP BY o.id,u.name,o.total,o.status,o.payment_status,o.created_at ORDER BY o.created_at DESC LIMIT 8")->fetchAll();
        json_response(['summary' => $summary, 'chart' => $chart, 'best_sellers' => $bestSellers, 'low_stock_items' => $lowStock, 'recent_orders' => $recentOrders, 'period' => $period]);
    }
    if ($action === 'orders' && $method === 'POST') {
        $billingName = clean_text($data['billing_name'] ?? '', 120);
        $billingEmail = strtolower(clean_text($data['billing_email'] ?? '', 190));
        $billingAddress = clean_text($data['billing_address'] ?? '', 1500);
        $paymentMethod = (string) ($data['payment_method'] ?? '');
        $paymentChoices=['Debit Card (Bank Transfer)','GCash','Maya'];
        $reference=clean_text($data['reference_number']??'',120); $amountInput=trim((string)($data['amount_paid']??''));
        $paymentDate=trim((string)($data['payment_date']??'')); $note=clean_text($data['payment_note']??'',500);
        if ($billingName === '' || !filter_var($billingEmail, FILTER_VALIDATE_EMAIL) || $billingAddress === '' || !in_array($paymentMethod,$paymentChoices,true) || $reference==='' || !preg_match('/^\d+(?:\.\d{1,2})?$/',$amountInput))
            json_response(['error' => 'Complete billing details, choose a payment method, and enter the transfer reference.'], 422);
        $payConfig=$pdo->query('SELECT * FROM payment_settings WHERE id=1')->fetch() ?: [];
        $configured = $paymentMethod === 'Debit Card (Bank Transfer)'
            ? (!empty($payConfig['bank_name']) && !empty($payConfig['bank_account_name']) && !empty($payConfig['bank_account_number']))
            : ($paymentMethod === 'GCash'
                ? (!empty($payConfig['gcash_name']) && !empty($payConfig['gcash_number']) && !empty($payConfig['gcash_qr']))
                : (!empty($payConfig['maya_name']) && !empty($payConfig['maya_number']) && !empty($payConfig['maya_qr'])));
        if(!$configured)json_response(['error'=>'The selected store payment account is not fully configured yet. Contact the store administrator.'],422);
        $parsedDate=DateTime::createFromFormat('!Y-m-d\TH:i',$paymentDate);
        if (!$parsedDate || $parsedDate->format('Y-m-d\TH:i')!==$paymentDate) json_response(['error'=>'Enter the payment date and time.'],422);
        if (!isset($_FILES['proof']) || $_FILES['proof']['error']!==UPLOAD_ERR_OK) json_response(['error'=>'Upload your proof of payment.'],422);
        $proof=$_FILES['proof']; $proofMime=(new finfo(FILEINFO_MIME_TYPE))->file($proof['tmp_name']);
        if ($proof['size']>5*1024*1024 || !in_array($proofMime,['image/jpeg','image/png','application/pdf'],true)) json_response(['error'=>'Payment proof must be a JPG, PNG, or PDF file no larger than 5 MB.'],422);
        $requestedItems = $data['items'] ?? [['product_id' => $data['product_id'] ?? 0, 'quantity' => $data['quantity'] ?? 0]];
        if (is_string($requestedItems)) $requestedItems=json_decode($requestedItems,true);
        if (!is_array($requestedItems) || count($requestedItems) < 1 || count($requestedItems) > 30)
            json_response(['error' => 'Add between 1 and 30 products to your order.'], 422);
        $quantities = [];
        foreach ($requestedItems as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $quantity = (int) ($item['quantity'] ?? 0);
            if ($productId < 1 || $quantity < 1 || $quantity > 99)
                json_response(['error' => 'Each product quantity must be between 1 and 99.'], 422);
            $quantities[$productId] = ($quantities[$productId] ?? 0) + $quantity;
            if ($quantities[$productId] > 99)
                json_response(['error' => 'Each product quantity must be 99 or less.'], 422);
        }
        $pdo->beginTransaction();
        try {
            $products = [];
            $total = 0.0;
            $find = $pdo->prepare('SELECT id,name,price,stock FROM products WHERE id=? AND active=1 FOR UPDATE');
            foreach ($quantities as $productId => $quantity) {
                $find->execute([$productId]);
                $product = $find->fetch();
                if (!$product || $product['stock'] < $quantity) {
                    $pdo->rollBack();
                    json_response(['error' => 'A product is unavailable or there is not enough stock. Review your cart and try again.'], 409);
                }
                $products[] = [$product, $quantity];
                $total += (float) $product['price'] * $quantity;
            }
            if ((int)round(((float)$amountInput)*100)!==(int)round($total*100)) { $pdo->rollBack(); json_response(['error'=>'The amount paid must match the order total exactly.'],422); }
            $proofDir=__DIR__ . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'private-payment-proofs';
            if (!is_dir($proofDir) && !mkdir($proofDir,0750,true) && !is_dir($proofDir)) { $pdo->rollBack(); json_response(['error'=>'Private proof storage is unavailable.'],500); }
            $extension=['image/jpeg'=>'jpg','image/png'=>'png','application/pdf'=>'pdf'][$proofMime]; $proofName=bin2hex(random_bytes(24)).'.'.$extension;
            if (!move_uploaded_file($proof['tmp_name'],$proofDir.DIRECTORY_SEPARATOR.$proofName)) { $pdo->rollBack(); json_response(['error'=>'Could not save payment proof.'],500); }
            $stmt = $pdo->prepare("INSERT INTO orders(user_id,total,status,billing_name,billing_email,billing_address,payment_method,payment_status) VALUES(?,?,'Pending verification',?,?,?,?,'Awaiting confirmation')");
            $stmt->execute([$user['id'], $total, $billingName, $billingEmail, $billingAddress, $paymentMethod]);
            $orderId = (int) $pdo->lastInsertId();
            $insert = $pdo->prepare('INSERT INTO order_items(order_id,product_id,product_name,quantity,unit_price) VALUES(?,?,?,?,?)');
            $update = $pdo->prepare('UPDATE products SET stock=stock-? WHERE id=?');
            foreach ($products as [$product, $quantity]) {
                $insert->execute([$orderId, $product['id'], $product['name'], $quantity, $product['price']]);
                $update->execute([$quantity, $product['id']]);
            }
            $duplicate=$pdo->prepare('SELECT COUNT(*) FROM payment_submissions WHERE LOWER(reference_number)=LOWER(?)'); $duplicate->execute([$reference]); $isDuplicate=(int)$duplicate->fetchColumn()>0;
            $paymentInsert=$pdo->prepare('INSERT INTO payment_submissions(order_id,method,reference_number,amount_paid,payment_date,proof_path,note,duplicate_reference) VALUES(?,?,?,?,?,?,?,?)');
            $paymentInsert->execute([$orderId,$paymentMethod,$reference,(float)$amountInput,$parsedDate->format('Y-m-d H:i:s'),$proofName,$note,$isDuplicate?1:0]);
            if($isDuplicate)$pdo->prepare('UPDATE payment_submissions SET duplicate_reference=1 WHERE LOWER(reference_number)=LOWER(?)')->execute([$reference]);
            audit_activity($pdo,'Submitted payment proof','Order',$orderId,$isDuplicate?'Duplicate reference flagged':'Manual payment proof submitted');
            $pdo->commit();
            $emailSent=false;try{email_order_received($pdo,$orderId);$emailSent=true;}catch(Throwable $mailError){error_log('Payment review email failed: '.$mailError->getMessage());}
            json_response(['ok' => true, 'order_id' => $orderId,'total'=>$total,'payment_method'=>$paymentMethod,'duplicate_reference'=>$isDuplicate,'email_sent'=>$emailSent], 201);
        } catch (Throwable $e) {
            if ($pdo->inTransaction())
                $pdo->rollBack();
            throw $e;
        }
    }
    if ($action === 'orders' && $method === 'PATCH') {
        require_permission('orders.manage');
        $id = (int) ($data['id'] ?? 0);
        if (isset($data['payment_status'])) {
            json_response(['error'=>'Payments must be confirmed through the manual payment review page.'],403);
        }
        $status = (string) ($data['status'] ?? '');
        if (!in_array($status, ['Processing', 'Shipped', 'Delivered', 'Cancelled'], true))
            json_response(['error' => 'Invalid order status.'], 422);
        $stmt = $pdo->prepare('SELECT payment_status,status FROM orders WHERE id=?');
        $stmt->execute([$id]);
        $orderState=$stmt->fetch();
        if (!$orderState) json_response(['error'=>'Order not found.'],404);
        if ($orderState['payment_status']!=='Paid' && $status!=='Cancelled') json_response(['error'=>'Only manually approved orders can move into fulfillment.'],422);
        $stmt = $pdo->prepare('UPDATE orders SET status=? WHERE id=?');
        $stmt->execute([$status, $id]);
        if ($status==='Cancelled') release_order_stock($pdo,$id);
        audit_activity($pdo, 'Updated order status', 'Order', $id, 'Order status: ' . $status);
        json_response(['ok' => true]);
    }
    if ($action === 'paid-receipt-email' && $method === 'POST') {
        require_permission('orders.manage');
        $id = (int) ($data['id'] ?? 0);
        try {
            email_paid_order($pdo, $id);
            audit_activity($pdo, 'Emailed paid receipt', 'Order', $id);
            json_response(['ok' => true]);
        } catch (Throwable $emailError) {
            error_log('Paid receipt email retry failed for order ' . $id . ': ' . $emailError->getMessage());
            json_response(['error' => 'The receipt email could not be sent. Check MAIL_USERNAME and MAIL_PASSWORD in config.php, then try again.'], 502);
        }
    }
    if ($action === 'appointments' && $method === 'GET') {
        if (is_admin_role((string) $user['role'])) require_permission('appointments.view');
        $sql = 'SELECT a.id,a.user_id,u.name AS customer,a.service,a.service_mode,a.visit_date,a.visit_time,a.address,a.status FROM appointments a JOIN users u ON u.id=a.user_id';
        $params = [];
        if (!is_admin_role((string) $user['role'])) {
            $sql .= ' WHERE a.user_id=?';
            $params[] = $user['id'];
        }
        $sql .= ' ORDER BY a.visit_date,a.visit_time';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        json_response(['appointments' => $stmt->fetchAll()]);
    }
    if ($action === 'appointments' && $method === 'POST') {
        $service = clean_text($data['service'] ?? '', 80);
        $serviceMode = (string) ($data['service_mode'] ?? '');
        $date = (string) ($data['visit_date'] ?? '');
        $time = (string) ($data['visit_time'] ?? '');
        $address = clean_text($data['address'] ?? '');
        if (!in_array($service, ['Standard cleaning', 'Deep cleaning', 'Troubleshooting'], true) || !in_array($serviceMode, ['Walk-in', 'Home Service'], true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time) || ($serviceMode === 'Home Service' && $address === ''))
            json_response(['error' => 'Complete all required appointment fields.'], 422);
        if ($date < date('Y-m-d'))
            json_response(['error' => 'Choose a future date.'], 422);
        $stmt = $pdo->prepare("INSERT INTO appointments(user_id,service,service_mode,visit_date,visit_time,address,status) VALUES(?,?,?,?,?,?, 'Pending')");
        $stmt->execute([$user['id'], $service, $serviceMode, $date, $time, $address]);
        json_response(['ok' => true, 'id' => (int) $pdo->lastInsertId()], 201);
    }
    if ($action === 'appointments' && $method === 'PATCH') {
        require_permission('appointments.manage');
        $id = (int) ($data['id'] ?? 0);
        $status = (string) ($data['status'] ?? '');
        if (!in_array($status, ['Pending', 'Confirmed', 'Cancelled', 'Completed'], true))
            json_response(['error' => 'Invalid appointment status.'], 422);
        $stmt = $pdo->prepare('UPDATE appointments SET status=? WHERE id=?');
        $stmt->execute([$status, $id]);
        audit_activity($pdo, 'Updated appointment status', 'Appointment', $id, 'Status: ' . $status);
        json_response(['ok' => true]);
    }
    if ($action === 'inventory' && $method === 'GET') {
        $inventoryUser = require_user();
        if (!has_permission($inventoryUser, 'inventory.view') && !has_permission($inventoryUser, 'products.view'))
            json_response(['error' => 'Your account does not have permission to view the product catalog.'], 403);
        json_response(['products' => $pdo->query('SELECT id,sku,name,category,description,icon,image_path,price,old_price,stock FROM products WHERE active=1 ORDER BY id')->fetchAll()]);
    }
    if ($action === 'inventory' && $method === 'POST') {
        require_permission('products.create');
        $sku = clean_text($data['sku'] ?? '', 40);
        $nameInput = trim((string) ($data['name'] ?? ''));
        $name = clean_text($nameInput, 160);
        $category = clean_text($data['category'] ?? '', 80);
        $description = clean_text($data['description'] ?? '', 1000);
        $icon = clean_text($data['icon'] ?? '📦', 20);
        $price = (float) ($data['price'] ?? 0);
        $oldPriceInput = trim((string) ($data['old_price'] ?? ''));
        $oldPrice = $oldPriceInput === '' ? null : (float) $oldPriceInput;
        $stock = (int) ($data['stock'] ?? 0);
        if (mb_strlen($nameInput) > 160)
            json_response(['error' => 'Product name must be 160 characters or fewer.'], 422);
        if ($sku === '' || $name === '' || $category === '' || $price < 0 || ($oldPrice !== null && ($oldPrice <= $price || $oldPrice < 0)) || $stock < 0)
            json_response(['error' => 'Complete the product fields with valid price and stock.'], 422);
        $imagePath = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['image'];
            if ($file['error'] !== UPLOAD_ERR_OK)
                json_response(['error' => 'The product image could not be uploaded.'], 422);
            if ($file['size'] > 5 * 1024 * 1024)
                json_response(['error' => 'Choose an image smaller than 5 MB.'], 422);
            $imageInfo = @getimagesize($file['tmp_name']);
            $mime = $imageInfo['mime'] ?? '';
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!$imageInfo || !isset($extensions[$mime]))
                json_response(['error' => 'Use a JPG, PNG, or WebP product image.'], 422);
            $uploadDir = __DIR__ . '/assets/uploads';
            if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true))
                json_response(['error' => 'The product image folder is unavailable.'], 500);
            $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
            if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename))
                json_response(['error' => 'The product image could not be saved.'], 500);
            $imagePath = 'assets/uploads/' . $filename;
        }
        $stmt = $pdo->prepare('INSERT INTO products(sku,name,category,description,icon,image_path,price,old_price,stock) VALUES(?,?,?,?,?,?,?,?,?)');
        $productId = 0;
        try {
            $stmt->execute([$sku, $name, $category, $description, $icon, $imagePath, $price, $oldPrice, $stock]);
            $productId = (int) $pdo->lastInsertId();
            $categoryStmt = $pdo->prepare('INSERT IGNORE INTO shop_categories (name) VALUES (?)');
            $categoryStmt->execute([$category]);
        } catch (PDOException $e) {
            if ($imagePath && is_file(__DIR__ . '/' . $imagePath))
                unlink(__DIR__ . '/' . $imagePath);
            if ($e->getCode() === '23000')
                json_response(['error' => 'That SKU is already in use.'], 409);
            throw $e;
        }
        audit_activity($pdo, 'Added product', 'Product', $productId, $name);
        json_response(['ok' => true], 201);
    }
    if ($action === 'inventory' && $method === 'PATCH') {
        require_permission('inventory.manage');
        $id = (int) ($data['id'] ?? 0);
        $stock = (int) ($data['stock'] ?? -1);
        if ($stock < 0)
            json_response(['error' => 'Stock must be zero or more.'], 422);
        $previous = $pdo->prepare('SELECT name,stock FROM products WHERE id=? AND active=1');
        $previous->execute([$id]);
        $product = $previous->fetch();
        if (!$product) json_response(['error' => 'Product not found.'], 404);
        $stmt = $pdo->prepare('UPDATE products SET stock=? WHERE id=?');
        $stmt->execute([$stock, $id]);
        audit_activity($pdo, 'Adjusted product stock', 'Product', $id, $product['name'] . ': ' . $product['stock'] . ' → ' . $stock);
        json_response(['ok' => true]);
    }
    if ($action === 'inventory' && $method === 'DELETE') {
        require_permission('products.delete');
        $id = (int) ($data['id'] ?? 0);
        if ($id < 1)
            json_response(['error' => 'Choose a product to delete.'], 422);
        $productStmt = $pdo->prepare('SELECT name FROM products WHERE id=? AND active=1');
        $productStmt->execute([$id]);
        $productName = $productStmt->fetchColumn();
        if (!is_string($productName)) json_response(['error' => 'That product is no longer in inventory.'], 404);
        $stmt = $pdo->prepare('UPDATE products SET active=0 WHERE id=? AND active=1');
        $stmt->execute([$id]);
        if ($stmt->rowCount() < 1)
            json_response(['error' => 'That product is no longer in inventory.'], 404);
        audit_activity($pdo, 'Deleted product', 'Product', $id, $productName);
        json_response(['ok' => true]);
    }
    if ($action === 'customers' && $method === 'GET') {
        require_permission('customers.view');
        json_response(['customers' => $pdo->query('SELECT u.id,u.name,u.email,(SELECT COUNT(*) FROM orders o WHERE o.user_id=u.id) AS order_count,(SELECT COUNT(*) FROM appointments a WHERE a.user_id=u.id) AS appointment_count,(SELECT COALESCE(SUM(o.total),0) FROM orders o WHERE o.user_id=u.id) AS lifetime_value FROM users u WHERE u.role="Customer" ORDER BY u.name')->fetchAll()]);
    }
    json_response(['error' => 'Endpoint not found.'], 404);
} catch (Throwable $error) {
    error_log($error->__toString());
    json_response(['error' => 'The server could not complete the request. Check the PHP error log.'], 500);
}
