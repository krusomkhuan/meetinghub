<?php
// เครื่องมือทดสอบร่วม แต่ละชุดมีฐานข้อมูลชั่วคราวและพอร์ตของตัวเอง จึงรันพร้อมกันได้ (tests/run.sh)
declare(strict_types=1);
require_once __DIR__ . '/../includes/polyfill.php';
if (PHP_SAPI !== 'cli') { exit; }
define('TEST_DB', 'meetinghub_dev_test_' . basename($argv[0], '_test.php'));
define('PORT', 8800 + crc32(TEST_DB) % 900);
putenv('MH_TEST_DB=' . TEST_DB);
$c = require __DIR__ . '/../config/config.php';
if ($c['db_name'] !== TEST_DB || $c['base_url'] !== '/meetinghub-dev') {
    fwrite(STDERR, "หยุด: config ไม่ได้ชี้ไปฐานข้อมูลทดสอบของ meetinghub-dev\n");
    exit(1);
}
$root = new PDO('mysql:host=' . $c['db_host'] . ';charset=utf8mb4', $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS ' . TEST_DB);
$root->exec('CREATE DATABASE ' . TEST_DB . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

$FAILED = 0; $PASSED = 0;
function check(string $name, bool $ok, string $info = ''): void
{
    global $FAILED, $PASSED;
    $ok ? $PASSED++ : $FAILED++;
    if (!$ok) { echo "FAIL  $name" . ($info !== '' ? "  [$info]" : '') . "\n"; }
}
function finish(): void
{
    global $FAILED, $PASSED, $root, $server;
    if (isset($server)) { proc_terminate($server); }
    $root->exec('DROP DATABASE IF EXISTS ' . TEST_DB);
    echo basename($GLOBALS['argv'][0]) . ": ผ่าน $PASSED ไม่ผ่าน $FAILED\n";
    exit($FAILED ? 1 : 0);
}
function start_server(): void
{
    global $server;
    $server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . PORT, '-t', dirname(__DIR__, 2)], [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', PORT); $i++) { usleep(100000); }
}
/** เบราว์เซอร์จำลอง หนึ่งตัวต่อหนึ่งผู้ใช้ */
class Client
{
    private $ch;
    public int $code = 0;
    public string $to = '';
    public string $body = '';
    public function __construct() { $this->ch = curl_init(); curl_setopt_array($this->ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '']); }
    private function go(string $path, ?array $post): string
    {
        curl_setopt($this->ch, CURLOPT_URL, 'http://127.0.0.1:' . PORT . '/meetinghub-dev/' . $path);
        curl_setopt($this->ch, CURLOPT_HTTPGET, $post === null);
        if ($post !== null) { curl_setopt($this->ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
        $this->body = (string) curl_exec($this->ch);
        $this->code = curl_getinfo($this->ch, CURLINFO_HTTP_CODE);
        $this->to = preg_replace('~^.*?/meetinghub-dev/~', '', (string) curl_getinfo($this->ch, CURLINFO_REDIRECT_URL));
        if (preg_match('/(Warning|Fatal error|Deprecated|Notice)<\/b>|(Warning|Fatal error|Deprecated|Notice): /', $this->body, $m)) { check("PHP error: $path", false, substr(strip_tags($this->body), 0, 300)); }
        return $this->body;
    }
    public function get(string $path): string { return $this->go($path, null); }
    public function post(string $path, array $data, ?string $form = null): string
    {
        $this->get($form ?? $path);
        preg_match('/name="csrf" value="([^"]+)/', $this->body, $m);
        return $this->go($path, ['csrf' => $m[1] ?? ''] + $data);
    }
}
