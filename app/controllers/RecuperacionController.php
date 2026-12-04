<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

class RecuperacionController extends Controller
{
    private function page(string $view): void {
        if (Auth::check()) $this->redirect('/streepsoft/dashboard');
        $msg = $_SESSION['recovery_message'] ?? ''; unset($_SESSION['recovery_message']);
        $this->view('auth/'.$view, ['mensajeRecuperacion'=>$msg]);
    }


    public function inicio(): void 
    { 
        $this->page('logincorreo'); 
    }

    public function codigo(): void 
    { 
        if (empty($_SESSION['recovery_user'])) 
            $this->redirect('/streepsoft/recuperacion');
        $this->page('verificarCodigo'); 
    }

    public function nueva(): void 
    { 
        if (empty($_SESSION['recovery_grant']) || ($_SESSION['recovery_until'] ?? 0) <= time()) 
            $this->redirect('/streepsoft/recuperacion'); 
        $this->page('actualizarContraseña'); 
    
    }


    private function go(string $path, string $msg): void 
    { 
        $_SESSION['recovery_message']=$msg; 
        $this->redirect('/streepsoft/recuperacion'.$path);
    }
    
    private function row(string $user): ?array {
        $q=$this->pdo->prepare('SELECT *, (recovery_blocked_until > NOW()) AS blocked_now, (expired_session > NOW()) AS code_valid, (recovery_last_request > DATE_SUB(NOW(), INTERVAL 60 SECOND)) AS cooldown FROM usuarios WHERE usuario=? FOR UPDATE'); 
        $q->execute([$user]); 
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function update(string $sql,array $args): void { 
        $q=$this->pdo->prepare($sql); 
        $q->execute($args); 
    }
    
    private function blocked(array $u): bool 
    { 
        return !empty($u['recovery_blocked_until']) && (int)$u['blocked_now'] === 1; 
    }

    public function procesar(): void {
        if (Auth::check() || !is_string($_POST['_token'] ?? null) || !$this->validateCSRFToken($_POST['_token'])) { http_response_code(403); exit; }
        
        try {
            if (isset($_POST['enviar_correo'])) $this->send();
            if (isset($_POST['verificar_pin'])) $this->verify();
            if (isset($_POST['cambiar_password'])) $this->resetPassword();
        } catch (Throwable $e) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); error_log('Recovery operation failed'); $this->go('', 'No se pudo completar la recuperación. Intenta más tarde.'); }
        
        $this->redirect('/streepsoft/recuperacion');
    }

    private function send(): void {
        $user=$_POST['usuario'] ?? ''; if (!is_string($user) || !filter_var($user,FILTER_VALIDATE_EMAIL) || strlen($user)>50) $this->go('', 'Revisa el correo ingresado.');
        
        unset($_SESSION['recovery_grant'],$_SESSION['recovery_until']);
        
        $_SESSION['recovery_user']=$user;
        
        $generic='Si la cuenta está disponible, recibirás un código. Si no llega, espera antes de volver a solicitarlo.';
        
        $this->pdo->beginTransaction(); $u=$this->row($user);
        
        if (!$u || $this->blocked($u) || !empty($u['cooldown'])) { $this->pdo->rollBack(); $this->go('/codigo',$generic); }
        
        $pin=(string)random_int(100000,999999); $challenge=bin2hex(random_bytes(32));
        
        $this->update('UPDATE usuarios SET pin_recuperacion=?, token_password=?, expired_session=DATE_ADD(NOW(), INTERVAL 5 MINUTE), recovery_last_request=NOW(), recovery_attempts=IF(recovery_blocked_until IS NULL,recovery_attempts,0), recovery_send_failures=IF(recovery_blocked_until IS NULL,recovery_send_failures,0), recovery_blocked_until=NULL WHERE id=?',[password_hash($pin,PASSWORD_DEFAULT),hash('sha256',$challenge),$u['id']]);
        
        $_SESSION['recovery_challenge']=$challenge;
        
        $this->pdo->commit();
        
        try {
            require_once __DIR__.'/../../vendor/autoload.php';
            $path=__DIR__.'/../../config/mail.local.php'; if (!is_file($path)) throw new RuntimeException('Mail not configured');
            $cfg=require $path; $mail=new PHPMailer(true); $mail->isSMTP(); $mail->Host='smtp.gmail.com'; $mail->SMTPAuth=true; $mail->Username=$cfg['username']; $mail->Password=$cfg['password']; $mail->SMTPSecure=PHPMailer::ENCRYPTION_STARTTLS; $mail->Port=587; $mail->Timeout=15; $mail->CharSet='UTF-8'; $mail->setFrom($cfg['username'],'StreepSoft'); $mail->addAddress($u['usuario']); $mail->Subject='Recuperación de contraseña'; $mail->Body="Tu código de seguridad es $pin. Expira en 5 minutos. Si no lo solicitaste, ignora este mensaje."; $mail->send();
            $this->update('UPDATE usuarios SET recovery_send_failures=0 WHERE id=? AND token_password=?',[$u['id'],hash('sha256',$challenge)]);
        } catch (Throwable $e) {
            $this->update('UPDATE usuarios SET recovery_blocked_until=IF(recovery_send_failures>=2,DATE_ADD(NOW(),INTERVAL 2 HOUR),NULL), recovery_send_failures=recovery_send_failures+1,pin_recuperacion=NULL,token_password=NULL,expired_session=NULL WHERE id=? AND token_password=?',[$u['id'],hash('sha256',$challenge)]); error_log('Recovery mail delivery failed');
        }
        $this->go('/codigo',$generic);
    }
    
    private function verify(): void {
        $user=$_SESSION['recovery_user'] ?? ''; $challenge=$_SESSION['recovery_challenge'] ?? ''; $parts=$_POST['pin'] ?? []; $pin=is_array($parts)&&count($parts)===6&&count(array_filter($parts,'is_string'))===6 ? implode('',$parts) : '';
        
        $this->pdo->beginTransaction(); $u=$this->row($user);
        
        if (!$u || $this->blocked($u) || empty($u['pin_recuperacion']) || empty($u['expired_session']) || empty($u['code_valid']) || !$challenge || !hash_equals((string)$u['token_password'],hash('sha256',$challenge))) 
            { $this->pdo->rollBack(); $this->go('', 'Código no disponible o vencido. Si hay bloqueo, espera dos horas.'); 
        }
       
        if (!preg_match('/\A[0-9]{6}\z/',$pin) || !password_verify($pin,$u['pin_recuperacion'])) {
            $n=(int)$u['recovery_attempts']+1;
            if ($n>=3) $this->update('UPDATE usuarios SET recovery_attempts=?, recovery_blocked_until=DATE_ADD(NOW(),INTERVAL 2 HOUR),pin_recuperacion=NULL,token_password=NULL,expired_session=NULL WHERE id=?',[$n,$u['id']]);
            else $this->update('UPDATE usuarios SET recovery_attempts=? WHERE id=?',[$n,$u['id']]);
            $this->pdo->commit(); $this->go($n>=3?'':'/codigo',$n>=3?'Recuperación bloqueada durante dos horas.':'Código incorrecto.');
        }
        $grant=bin2hex(random_bytes(32)); 
        
        $this->update(
            'UPDATE usuarios SET pin_recuperacion=NULL,token_password=?,expired_session=DATE_ADD(NOW(),INTERVAL 5 MINUTE),recovery_attempts=0 WHERE id=?',[hash('sha256',$grant),$u['id']]); 
        
        $this->pdo->commit(); session_regenerate_id(true); $_SESSION['recovery_grant']=$grant; $_SESSION['recovery_until']=time()+300; unset($_SESSION['recovery_challenge']); 
        $this->redirect('/streepsoft/recuperacion/nueva');
    }
    
    private function resetPassword(): void {
        
        $user=$_SESSION['recovery_user'] ?? ''; $grant=$_SESSION['recovery_grant'] ?? ''; $p=$_POST['password'] ?? null;
        
        if (!$grant || ($_SESSION['recovery_until'] ?? 0)<=time()) $this->go('', 'Sesión de recuperación vencida.');
        
        if (!is_string($p)||strlen($p)<8||strlen($p)>72||$p!==($_POST['confirmar_password']??null)||!preg_match('/[A-Z]/',$p)||!preg_match('/[0-9]/',$p)||!preg_match('/[^A-Za-z0-9]/',$p)) $this->go('/nueva','Verifica las contraseñas y los requisitos de seguridad.');
        
        $this->pdo->beginTransaction(); $u=$this->row($user);
        
        if (!$u || $this->blocked($u) || !empty($u['pin_recuperacion']) || empty($u['code_valid']) || !hash_equals((string)$u['token_password'],hash('sha256',$grant))) { $this->pdo->rollBack(); $this->go('', 'Autorización vencida o inválida.'); }
        
        $this->update('UPDATE usuarios SET contrasena=?,pin_recuperacion=NULL,token_password=NULL,expired_session=NULL,request_password=1,recovery_attempts=0,recovery_send_failures=0,recovery_blocked_until=NULL WHERE id=?',[password_hash($p,PASSWORD_DEFAULT),$u['id']]);
        
        $this->update('DELETE FROM quick_login_tokens WHERE user_id=?',[$u['id']]); $this->pdo->commit(); QuickLogin::revoke($this->pdo); unset($_SESSION['recovery_user'],$_SESSION['recovery_grant'],$_SESSION['recovery_until']); session_regenerate_id(true); $this->registrarActividad('Cambió su contraseña (recuperación)', (int) $u['id']); $this->redirect('/streepsoft/login?password=success');
    }
}
