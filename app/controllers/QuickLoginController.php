<?php
declare(strict_types=1);
class QuickLoginController extends Controller
{
    public function quickLogin(): void
    {
        if (Auth::check()) $this->redirect('/streepsoft/dashboard');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($_POST['_token'] ?? null) || !$this->validateCSRFToken($_POST['_token'])) {
            http_response_code(403); exit;
        }
        $user = QuickLogin::consume($this->pdo);
        QuickLogin::revoke($this->pdo);
        if (!$user) $this->redirect('/streepsoft/login?error=quickLoginExpired');
        Auth::login($user);
        
        $_SESSION['last_activity'] = time();
        $this->registrarActividad('Inició sesión con inicio rápido');
        $this->redirect('/streepsoft/dashboard');
    }
}