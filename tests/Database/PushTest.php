<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\App;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Logger;
use App\Policies\WishPolicy;
use App\Repositories\WishRepository;
use App\Services\CommunicationService;
use App\Services\NotificationService;
use App\Services\Push\WebPush;
use App\Services\PushService;
use App\Services\ReservationService;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** E6: Web Push por aparelho (PRD 15.2; CA-71, CA-72). */
final class PushTest extends DatabaseTestCase
{
    private const string ENDPOINT = 'https://fcm.googleapis.com/fcm/send/aparelho-1';

    /** @var list<array{url:string, headers:array<string,string>, body:string}> */
    private array $sent = [];
    private int $status = 201;
    private App $app;
    /** @var array{public:string, private_pem:string} */
    private array $keys;

    public function setUp(): void
    {
        parent::setUp();
        $this->sent = [];
        $this->status = 201;
        $this->keys = WebPush::generateKeys();
        $this->app = App::boot(DatabaseTestCase::testConfig());
        $this->app->c->instance(Database::class, $this->database);
    }

    private function webPush(): WebPush
    {
        return new WebPush($this->keys['public'], $this->keys['private_pem'], 'mailto:ops@exemplo.test', function (string $url, array $headers, string $body): int {
            $this->sent[] = compact('url', 'headers', 'body');
            return $this->status;
        });
    }

    private function push(?WebPush $wp = null): PushService
    {
        return new PushService($this->database, $this->app->c->get(CommunicationService::class), $wp ?? $this->webPush(), $this->app->c->get(Logger::class));
    }

    /** @return array{private:\OpenSSLAsymmetricKey, p256dh:string, auth:string} chaves de um "navegador" */
    private function browserKeys(): array
    {
        $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $d = openssl_pkey_get_details($k)['ec'];
        $pub = "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
        return ['private' => $k, 'p256dh' => WebPush::b64e($pub), 'auth' => WebPush::b64e(random_bytes(16))];
    }

    /** Decifra como o navegador faria (RFC 8291), para conferir o que sai do servidor. */
    private function decrypt(string $body, array $ua): string
    {
        $salt = substr($body, 0, 16);
        $idlen = ord($body[20]);
        $asPublic = substr($body, 21, $idlen);
        $data = substr($body, 21 + $idlen);
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $asPublic), 64, "\n") . "-----END PUBLIC KEY-----\n";
        $shared = openssl_pkey_derive(openssl_pkey_get_public($pem), $ua['private'], 32);
        $uaPublic = WebPush::b64d($ua['p256dh']);
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $uaPublic . $asPublic, WebPush::b64d($ua['auth']));
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $plain = openssl_decrypt(substr($data, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($data, -16));
        $this->assertTrue($plain !== false, 'decifra');
        $this->assertSame("\x02", substr($plain, -1));
        return substr($plain, 0, -1);
    }

    public function testEncryptionAndVapidAreValid(): void
    {
        $wp = $this->webPush();
        $this->assertTrue($wp->configured());
        $this->assertFalse((new WebPush($this->keys['public'], WebPush::generateKeys()['private_pem'], 'mailto:x@y.z'))->configured(), 'chave privada de outro par');
        $ua = $this->browserKeys();
        $this->assertSame(201, $wp->send(self::ENDPOINT, $ua['p256dh'], $ua['auth'], '{"ok":true}'));
        $req = $this->sent[0];
        $this->assertSame('{"ok":true}', $this->decrypt($req['body'], $ua));
        $this->assertSame('aes128gcm', $req['headers']['Content-Encoding']);
        $this->assertTrue((bool) preg_match('/^vapid t=([^.]+)\.([^.]+)\.([^,]+), k=(.+)$/', $req['headers']['Authorization'], $m));
        $this->assertSame($this->keys['public'], $m[4]);
        $claims = json_decode(WebPush::b64d($m[2]), true);
        $this->assertSame('https://fcm.googleapis.com', $claims['aud']);
        // Assinatura ES256 (r||s) confere com a chave pública.
        $sig = WebPush::b64d($m[3]);
        $this->assertSame(64, strlen($sig));
        $int = static fn (string $b) => (($b = ltrim($b, "\0")) !== '' && ord($b[0]) > 127 ? "\0" . $b : ($b === '' ? "\0" : $b));
        $r = $int(substr($sig, 0, 32));
        $s = $int(substr($sig, 32));
        $der = "\x30" . chr(4 + strlen($r) + strlen($s)) . "\x02" . chr(strlen($r)) . $r . "\x02" . chr(strlen($s)) . $s;
        $pub = openssl_pkey_get_details(openssl_pkey_get_private($this->keys['private_pem']))['key'];
        $this->assertSame(1, openssl_verify($m[1] . '.' . $m[2], $der, $pub, OPENSSL_ALGO_SHA256));
    }

    public function testSubscriptionValidationAndAccountSwitch(): void
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $ua = $this->browserKeys();
        foreach (['http://fcm.googleapis.com/x', 'https://exemplo.test/push', 'https://169.254.169.254/latest', 'https://googleapis.com.evil.test/x'] as $bad) {
            $this->assertThrows(HttpException::class, fn () => $this->push()->subscribe($ana, null, $bad, $ua['p256dh'], $ua['auth'], 'Teste'));
        }
        $this->assertThrows(HttpException::class, fn () => $this->push()->subscribe($ana, null, self::ENDPOINT, 'curta', $ua['auth'], 'Teste'));
        $this->push()->subscribe($ana, null, self::ENDPOINT, $ua['p256dh'], $ua['auth'], 'iPhone');
        $this->assertTrue($this->push()->isActive($ana, self::ENDPOINT));
        // Outra conta ativa no mesmo aparelho: a anterior deixa de receber (CA-72).
        $this->push()->subscribe($bia, null, self::ENDPOINT, $ua['p256dh'], $ua['auth'], 'iPhone');
        $this->assertFalse($this->push()->isActive($ana, self::ENDPOINT));
        $this->assertTrue($this->push()->isActive($bia, self::ENDPOINT));
        $this->assertSame(1, (int) $this->database->scalar('SELECT COUNT(*) FROM push_subscriptions'));
    }

    public function testPendingNoticesGoOutGenericAndRespectPreferences(): void
    {
        $marina = $this->makeAccount('Marina');
        $ana = $this->makeAccount('Ana');
        $group = $this->makeGroup($marina, [$ana]);
        $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$group, $this->personalProfile($marina), $marina]);
        $wish = (new WishRepository($this->database))->create(['profile_id' => $this->personalProfile($marina), 'author_account_id' => $marina, 'title' => 'Bicicleta azul', 'status' => 'active', 'quantity_requested' => 1]);
        $this->shareWish($wish, $group, $marina);
        (new ReservationService($this->database, new WishPolicy($this->database), new NotificationService($this->database)))->reserve($ana, $wish, 1, 'k1');
        $res = (int) $this->database->scalar('SELECT id FROM reservations WHERE author_account_id = ?', [$ana]);
        $this->database->run("UPDATE notifications SET push_state = 'skipped'");

        $ua = $this->browserKeys();
        $this->push()->subscribe($ana, null, self::ENDPOINT, $ua['p256dh'], $ua['auth'], 'Android');
        $notes = new NotificationService($this->database);
        $id = (int) $notes->notify($ana, 'reservation', 'Bicicleta azul para Marina mudou', 'Detalhes de Bicicleta azul', '/vou-presentear', null, 'reservation', $res);

        $this->assertSame(1, $this->push()->processPending());
        $payload = json_decode($this->decrypt($this->sent[0]['body'], $ua), true);
        $this->assertSame('/avisos/' . $id, $payload['url']);
        $this->assertNotContains('Bicicleta', json_encode($payload, JSON_UNESCAPED_UNICODE));
        $this->assertNotContains('Marina', json_encode($payload, JSON_UNESCAPED_UNICODE));
        $this->assertSame('sent', $this->database->scalar('SELECT push_state FROM notifications WHERE id = ?', [$id]));
        $this->assertSame(0, $this->push()->processPending(), 'não repete');

        // Preferência desligada: não sai.
        $this->app->c->get(CommunicationService::class)->save($ana, ['email' => ['reservation' => 1], 'push' => []]);
        $id2 = (int) $notes->notify($ana, 'reservation', 'Outro', null, null, null, 'reservation', $res);
        $this->assertSame(0, $this->push()->processPending());
        $this->assertSame('skipped', $this->database->scalar('SELECT push_state FROM notifications WHERE id = ?', [$id2]));

        // Assinatura encerrada no serviço (410) é apagada.
        $this->app->c->get(CommunicationService::class)->save($ana, ['email' => ['reservation' => 1], 'push' => ['reservation' => 1]]);
        $this->status = 410;
        $notes->notify($ana, 'reservation', 'Mais um', null, null, null, 'reservation', $res);
        $this->assertSame(0, $this->push()->processPending());
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM push_subscriptions'));

        // Sem chaves configuradas, nada é tentado e a central segue com o aviso.
        $this->sent = [];
        $id4 = (int) $notes->notify($ana, 'reservation', 'Sem chave', null, null, null, 'reservation', $res);
        $this->assertSame(0, $this->push(new WebPush('', '', ''))->processPending());
        $this->assertSame([], $this->sent);
        $this->assertSame('skipped', $this->database->scalar('SELECT push_state FROM notifications WHERE id = ?', [$id4]));
    }

    public function testLogoutUnlinksTheDevice(): void
    {
        $this->makeAccount('Ana');
        $b = new Browser($this->database);
        $b->config = DatabaseTestCase::testConfig()->with(['push' => ['public_key' => $this->keys['public'], 'private_key' => $this->keys['private_pem'], 'subject' => 'mailto:ops@exemplo.test']]);
        $b->login('ana@exemplo.test');
        $this->assertContains('Ativar neste aparelho', $b->get('/avisos/preferencias')->body);
        $ua = $this->browserKeys();
        $res = $b->post('/avisos/push', ['endpoint' => self::ENDPOINT, 'p256dh' => $ua['p256dh'], 'auth' => $ua['auth']]);
        $this->assertSame(200, $res->status);
        $this->assertSame(true, json_decode($b->post('/avisos/push/estado', ['endpoint' => self::ENDPOINT])->body, true)['active']);
        $this->assertTrue($this->database->scalar('SELECT session_id FROM push_subscriptions') !== null);
        $bad = $b->post('/avisos/push', ['endpoint' => 'https://exemplo.test/x', 'p256dh' => $ua['p256dh'], 'auth' => $ua['auth']]);
        $this->assertSame(422, $bad->status);
        $b->post('/sair');
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM push_subscriptions'));
    }
}
