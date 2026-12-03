<?php
declare(strict_types=1);

final class DocumentoStorage
{
    private array $config;
    private ?string $token = null;
    public function __construct()
    {
        $path = dirname(__DIR__, 2).'/config/storage.local.php';
        $this->config = is_file($path) ? require $path : ['driver'=>'local'];
    }
    private function base(): string { return dirname(__DIR__, 2).'/storage/documentos_jugadores'; }
    private function local(string $ref): string
    {
        if (!preg_match('~^[1-9][0-9]*/[a-f0-9]{36}\.pdf$~D', $ref)) return '';
        $base = realpath($this->base());
        $path = realpath($this->base().'/'.$ref);
        return $base && $path && str_starts_with($path, $base.DIRECTORY_SEPARATOR) ? $path : '';
    }
    private function id(string $ref): string
    {
        if (!preg_match('~^drive:([A-Za-z0-9_-]{1,200})$~D', $ref, $m)) throw new RuntimeException('Referencia Drive invalida.');
        return $m[1];
    }
    // Only known Google error codes are logged; never log bodies, URLs or tokens.
    private static function errorCode(string $body): string
    {
        $data = json_decode($body, true);
        if (!is_array($data)) return 'respuesta_no_json';
        $error = $data['error'] ?? null;
        $allowed = ['invalid_grant','invalid_client','invalid_request','unauthorized_client',
            'unsupported_grant_type','invalid_scope','access_denied','temporarily_unavailable',
            'server_error','badRequest','invalid','authError','insufficientPermissions',
            'notFound','forbidden','storageQuotaExceeded','rateLimitExceeded','userRateLimitExceeded',
            'dailyLimitExceeded','backendError','internalError','accessNotConfigured',
            'fileNotDownloadable','teamDriveMembershipRequired','INVALID_ARGUMENT',
            'UNAUTHENTICATED','PERMISSION_DENIED','NOT_FOUND','RESOURCE_EXHAUSTED',
            'FAILED_PRECONDITION','INTERNAL','UNAVAILABLE','DEADLINE_EXCEEDED'];
        $candidates = is_array($error) ? [$error['errors'][0]['reason'] ?? null, $error['status'] ?? null] : [$error];
        foreach ($candidates as $code) {
            if (is_string($code) && in_array($code, $allowed, true)) return $code;
        }
        return 'codigo_no_reconocido';
    }
    private static function etapa(string $method, string $url): string
    {
        if ($url === 'https://oauth2.googleapis.com/token') return 'oauth_refresh';
        return match ($method) {
            'POST' => 'iniciar_carga', 'PUT' => 'enviar_pdf',
            'GET' => 'leer_pdf', 'PATCH' => 'enviar_papelera', default => 'operacion_drive',
        };
    }
    private function request(string $method, string $url, array $headers, ?string $body = null, int $limit = 1048576): array
    {
        if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL no disponible.');
        $ch = curl_init($url); $response = ''; $received = [];
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_CONNECTTIMEOUT=>10, CURLOPT_TIMEOUT=>90, CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION=>static function($ch, $line) use (&$received) {
                if (strpos($line, ':') !== false) { [$key,$value] = explode(':',$line,2); $received[strtolower(trim($key))] = trim($value); }
                return strlen($line);
            }, CURLOPT_WRITEFUNCTION=>static function($ch,$chunk) use (&$response,$limit) {
                if (strlen($response)+strlen($chunk)>$limit) return 0;
                $response .= $chunk; return strlen($chunk);
            }]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $ok = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $errno = curl_errno($ch); curl_close($ch);
        if ($ok === false || $status < 200 || $status >= 300) {
            $code = self::errorCode($response);
            throw new RuntimeException('Drive etapa='.self::etapa($method,$url).
                ' HTTP '.$status.' / transporte '.$errno.' / codigo='.$code);
        }
        return [$response,$received];
    }
    private function auth(): string
    {
        if ($this->token !== null) return 'Authorization: Bearer '.$this->token;
        foreach (['client_id','client_secret','refresh_token'] as $key) if (empty($this->config[$key])) throw new RuntimeException('Configuracion OAuth incompleta.');
        [$body] = $this->request('POST','https://oauth2.googleapis.com/token',['Content-Type: application/x-www-form-urlencoded'],http_build_query([
            'client_id'=>$this->config['client_id'],'client_secret'=>$this->config['client_secret'],'refresh_token'=>$this->config['refresh_token'],'grant_type'=>'refresh_token']));
        $data = json_decode($body,true,512,JSON_THROW_ON_ERROR);
        if (empty($data['access_token'])) throw new RuntimeException('OAuth sin token.');
        $this->token = $data['access_token']; return 'Authorization: Bearer '.$this->token;
    }
    public function guardar(string $tmp, int $jugador): string
    {
        $name = bin2hex(random_bytes(18)).'.pdf';
        $driver = $this->config['driver'] ?? 'local';
        if ($driver === 'local') {
            $dir = $this->base().'/'.$jugador;
            if (!is_dir($dir) && !mkdir($dir,0750,true) && !is_dir($dir)) throw new RuntimeException('No se pudo crear directorio.');
            if (!move_uploaded_file($tmp,$dir.'/'.$name)) throw new RuntimeException('No se pudo guardar archivo.');
            return $jugador.'/'.$name;
        }
        if ($driver !== 'drive') throw new RuntimeException('Driver desconocido.');
        $size = filesize($tmp);
        if (!$size || $size > 10*1024*1024) throw new RuntimeException('Tamano invalido.');
        $meta = ['name'=>$name,'mimeType'=>'application/pdf'];
        $folder = $this->config['folder_id'] ?? '';
        if ($folder !== '') { $this->id('drive:'.$folder); $meta['parents'] = [$folder]; }
        $auth = $this->auth();
        [, $headers] = $this->request('POST','https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&fields=id,size,md5Checksum',[$auth,'Content-Type: application/json','X-Upload-Content-Type: application/pdf','X-Upload-Content-Length: '.$size],json_encode($meta,JSON_THROW_ON_ERROR));
        $url = $headers['location'] ?? '';
        if (!preg_match('~^https://www\.googleapis\.com/upload/drive/v3/files\?[^\r\n]+$~D',$url)) throw new RuntimeException('Sesion de carga invalida.');
        $content = file_get_contents($tmp);
        if ($content === false || strlen($content)!==$size) throw new RuntimeException('Lectura incompleta.');
        [$body] = $this->request('PUT',$url,[$auth,'Content-Type: application/pdf','Content-Length: '.$size],$content);
        $data = json_decode($body,true,512,JSON_THROW_ON_ERROR);
        $ref = 'drive:'.($data['id'] ?? ''); $this->id($ref);
        if ((int)($data['size'] ?? 0)!==$size || !hash_equals(md5($content),$data['md5Checksum'] ?? '')) {
            $this->limpiar($ref); throw new RuntimeException('Verificacion de integridad fallida.');
        }
        return $ref;
    }
    public function leer(string $ref): string
    {
        if (str_starts_with($ref,'drive:')) {
            [$body] = $this->request('GET','https://www.googleapis.com/drive/v3/files/'.$this->id($ref).'?alt=media',[$this->auth()],null,10*1024*1024);
        } else {
            $path = $this->local($ref);
            if (!$path || !is_file($path) || filesize($path)>10*1024*1024) throw new RuntimeException('Archivo local no disponible.');
            $body = file_get_contents($path);
        }
        if (!is_string($body) || !str_starts_with($body,'%PDF-')) throw new RuntimeException('Contenido PDF invalido.');
        return $body;
    }
    public function limpiar(string $ref): void
    {
        try {
            if (str_starts_with($ref,'drive:')) {
                $this->request('PATCH','https://www.googleapis.com/drive/v3/files/'.$this->id($ref).'?fields=id,trashed',[$this->auth(),'Content-Type: application/json'],'{"trashed":true}');
            } else {
                $path = $this->local($ref);
                if ($path && !unlink($path)) throw new RuntimeException('No se pudo eliminar archivo local.');
            }
        } catch (Throwable $e) { error_log('DocumentoStorage limpieza pendiente: '.$e->getMessage()); }
    }
}
