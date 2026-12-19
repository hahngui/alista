<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\Logger;
use App\Policies\WishPolicy;
use App\Repositories\WishRepository;
use App\Services\Ai\AiFailed;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AiRequest;
use App\Services\Ai\AiResult;
use App\Services\DiscoveryService;
use App\Services\Http\FetchFailed;
use App\Services\Http\SafeHttpClient;
use App\Services\Http\UrlGuard;
use App\Services\Import\PageExtractor;
use App\Services\NotificationService;
use App\Services\PriceService;
use App\Services\UnitService;
use App\Services\WishService;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** HTTP falso para preços e pesquisa: páginas por URL, sem rede. */
final class PageHttp extends SafeHttpClient
{
    public int $calls = 0;
    /** @param array<string,string|\Throwable> $pages */
    public function __construct(public array $pages)
    {
        parent::__construct(new UrlGuard([], static fn () => ['93.184.216.34']));
    }

    public function get(string $url, array $accept = ['text/html'], ?int $maxBytes = null): array
    {
        $this->calls++;
        $p = $this->pages[$url] ?? new FetchFailed('http_404', 404);
        if ($p instanceof \Throwable) {
            throw $p;
        }
        return ['status' => 200, 'url' => $url, 'contentType' => 'text/html', 'body' => $p];
    }
}

/** Provedor falso que devolve dados e fontes citadas. */
final class SearchAi implements AiProvider
{
    public int $calls = 0;
    public function __construct(private \Closure $fn, private array $sources = [])
    {
    }
    public function name(): string { return 'openai'; }
    public function model(): string { return 'fake'; }
    public function configured(): bool { return true; }
    public function run(AiRequest $request, float $timeoutSeconds): AiResult
    {
        $this->calls++;
        return new AiResult(($this->fn)($request), 'openai', 'fake', 10, 10, $this->sources);
    }
}

/** E5: pesquisa de opções (CA-52), inspiração e acompanhamento de preço (CA-31, CA-51). */
final class DiscoveryPriceTest extends DatabaseTestCase
{
    private const URL = 'https://loja.exemplo.test/p/fone-xb200';

    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    private function page(string $price = '399.90'): string
    {
        return str_replace('"price":"399.90"', '"price":"' . $price . '"', (string) file_get_contents(ALISTA_ROOT . '/tests/fixtures/pages/produto-jsonld.html'));
    }

    /** @return array{marina:int, ana:int, beto:int, wish:int, offer:int} */
    private function scene(): array
    {
        $marina = $this->makeAccount('Marina');
        $ana = $this->makeAccount('Ana');
        $beto = $this->makeAccount('Beto');
        $group = $this->makeGroup($marina, [$ana]);
        foreach ([$marina, $ana] as $a) {
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$group, $this->personalProfile($a), $a]);
        }
        $wish = (new WishRepository($this->database))->create(['profile_id' => $this->personalProfile($marina), 'author_account_id' => $marina, 'title' => 'Fone XB-200', 'status' => 'active', 'quantity_requested' => 1]);
        $this->shareWish($wish, $group, $marina);
        $policy = new WishPolicy($this->database);
        $wishes = new WishService($this->database, $policy, new UnitService($this->database, $policy, new NotificationService($this->database)));
        $offer = $wishes->addOffer($marina, $wish, ['url' => self::URL, 'merchant_name' => 'Loja Exemplo', 'price_cents' => 39990, 'currency' => 'BRL', 'price_kind' => 'exact']);
        return compact('marina', 'ana', 'beto', 'wish', 'offer');
    }

    private function prices(PageHttp $http): PriceService
    {
        return new PriceService($this->database, new WishPolicy($this->database), $http, new PageExtractor(), new NotificationService($this->database), new Logger(sys_get_temp_dir() . '/alista-test.log'), 24);
    }

    private function due(): void
    {
        $this->database->run('UPDATE offer_checks SET next_check_at = UTC_TIMESTAMP(6) - INTERVAL 1 MINUTE');
    }

    public function testPriceWatchAlertsOnceAndKeepsLastPrice(): void
    {
        $s = $this->scene();
        $http = new PageHttp([self::URL => $this->page('399.90')]);
        $svc = $this->prices($http);
        $this->assertSame(404, $this->assertThrows(\App\Core\HttpException::class, fn () => $svc->watch($s['beto'], $s['offer'], ['mode' => 'target', 'target' => '380,00']))->status);
        $r = $svc->watch($s['ana'], $s['offer'], ['mode' => 'target', 'target' => '380,00']);
        $this->assertTrue($r['ok']);
        $this->assertSame(1, $svc->checkDue());
        $this->assertSame(0, $svc->checkDue()); // reagendada para daqui a 24 h
        $this->assertSame(0, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE category = 'price'"));

        $http->pages[self::URL] = $this->page('359.90');
        $this->due();
        $svc->checkDue();
        $this->due();
        $svc->checkDue(); // mesmo preço: sem novo aviso
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND category = 'price'", [$s['ana']]));

        // Fonte falha: último preço preservado e marcado como falha (CA-51).
        $http->pages[self::URL] = new FetchFailed('timeout');
        $this->due();
        $svc->checkDue();
        $mine = $svc->mine($s['ana']);
        $this->assertFalse((bool) $mine[0]['history'][0]['ok']);
        $this->assertSame(35990, (int) $svc->latest($svc->offer($s['ana'], $s['offer']))['price_cents']);
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE category = 'price'"));

        // A oferta e o desejo não mudam (CA-31); a titular não recebe nada.
        $this->assertSame(39990, (int) $this->database->scalar('SELECT price_cents FROM offers WHERE id = ?', [$s['offer']]));
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM notifications WHERE account_id = ?', [$s['marina']]));
        $this->assertSame([], $svc->mine($s['marina']));
    }

    public function testDropAndRestockModes(): void
    {
        $s = $this->scene();
        $http = new PageHttp([self::URL => $this->page('399.90')]);
        $svc = $this->prices($http);
        $svc->checkDue();
        $this->assertTrue($svc->watch($s['ana'], $s['offer'], ['mode' => 'drop', 'percent' => '10'])['ok']);
        $http->pages[self::URL] = $this->page('370.00'); // -7,5%: não avisa
        $this->due();
        $svc->checkDue();
        $this->assertSame(0, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE category = 'price'"));
        $http->pages[self::URL] = $this->page('349.00');
        $this->due();
        $svc->checkDue();
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE category = 'price'"));
        $this->assertContains('caiu', (string) $this->database->scalar("SELECT title FROM notifications WHERE category = 'price'"));
    }

    private function discovery(PageHttp $http, array $providers): DiscoveryService
    {
        $gw = new AiGateway($providers, $this->database, new Logger(sys_get_temp_dir() . '/alista-test.log'));
        return new DiscoveryService($this->database, new WishPolicy($this->database), $gw, $http, new PageExtractor(), new UrlGuard([], static fn () => ['93.184.216.34']));
    }

    public function testSearchKeepsOnlyCitedValidatedLinks(): void
    {
        $s = $this->scene();
        $other = 'https://outra.exemplo.test/fone';
        $ai = new SearchAi(static fn (AiRequest $r) => ['options' => [
            ['title' => 'Fone na Loja', 'url' => self::URL, 'merchant' => 'Loja Exemplo', 'reason' => 'Mesmo modelo'],
            ['title' => 'Link inventado', 'url' => 'https://inventada.exemplo.test/x', 'merchant' => null, 'reason' => null],
            ['title' => 'Script', 'url' => 'javascript:alert(1)', 'merchant' => null, 'reason' => null],
            ['title' => 'Outra loja', 'url' => $other, 'merchant' => 'Outra', 'reason' => null],
        ]], [['url' => self::URL, 'title' => null], ['url' => 'https://www.outra.exemplo.test/fone/', 'title' => null]]);
        $http = new PageHttp([self::URL => $this->page('399.90')]);
        $svc = $this->discovery($http, [$ai]);

        $r = $svc->search($s['ana'], $s['wish'], 'buy');
        $this->assertSame('done', $r['status']);
        $this->assertSame([self::URL, $other], array_column($r['results'], 'url'));
        $this->assertTrue($r['results'][0]['verified']);
        $this->assertSame(39990, $r['results'][0]['price_cents']);
        $this->assertFalse($r['results'][1]['verified']); // página não lida: fica a conferir, sem preço
        $this->assertSame(null, $r['results'][1]['price_cents']);

        // A IA recebeu só o desejo, nunca nomes ou reservas.
        $this->assertSame($r['id'], $svc->search($s['ana'], $s['wish'], 'buy')['id']); // cache
        $this->assertSame(1, $ai->calls);
        $this->assertThrows(\App\Core\HttpException::class, fn () => $svc->search($s['beto'], $s['wish'], 'buy'));
        $this->assertThrows(\App\Core\HttpException::class, fn () => $svc->result($s['marina'], $r['id']));

        $down = new SearchAi(static fn () => throw new AiFailed('http_503', 'openai'));
        $f = $this->discovery($http, [$down])->search($s['ana'], $s['wish'], 'similar');
        $this->assertSame('failed', $f['status']);
        $this->assertSame([], $f['results']);
    }

    public function testInspirationWithAndWithoutAi(): void
    {
        $s = $this->scene();
        $http = new PageHttp([]);
        $none = $this->discovery($http, []);
        $r = $none->ideas($s['ana'], ['hobbies' => 'cozinhar e ler']);
        $this->assertSame('examples', $r['source']);
        $this->assertTrue(count($r['ideas']) > 0);
        $seen = '';
        $ai = new SearchAi(static function (AiRequest $req) use (&$seen) {
            $seen = $req->data;
            return ['ideas' => [['title' => 'Aula de fermentação natural', 'why' => 'Você gosta de cozinhar.', 'type' => 'experience'], ['title' => 'x', 'why' => null, 'type' => 'bad']]];
        });
        $r = $this->discovery($http, [$ai])->ideas($s['ana'], ['hobbies' => 'cozinhar', 'budget' => 'até R$ 200']);
        $this->assertSame('ai', $r['source']);
        $this->assertSame(['Aula de fermentação natural'], array_column($r['ideas'], 'title'));
        $this->assertNotContains('Ana', $seen);
    }

    public function testPagesRender(): void
    {
        $s = $this->scene();
        $ana = new Browser($this->database);
        $ana->login('ana@exemplo.test');
        $wishPage = $ana->get('/desejos/' . $s['wish'])->body;
        $this->assertContains('Acompanhar preço', $wishPage);
        $this->assertContains('Ver opções de compra', $wishPage);
        $this->assertSame(200, $ana->get('/precos/novo?oferta=' . $s['offer'])->status);
        $res = $ana->post('/precos', ['oferta' => (string) $s['offer'], 'mode' => 'target', 'target' => '350,00', 'channel' => 'app']);
        $this->assertContains('/precos#acompanhamento-', $res->headers['Location']);
        $this->assertContains('Fone XB-200', $ana->get('/precos')->body);
        $search = $ana->post('/desejos/' . $s['wish'] . '/opcoes', ['modo' => 'buy']);
        $this->assertContains('/pesquisas/', $search->headers['Location']);
        $this->assertContains('A pesquisa automática ainda não está ligada', $ana->get($search->headers['Location'])->body);
        $this->assertSame(200, $ana->get('/minha-lista/inspiracao')->status);
        $this->assertContains('/minha-lista/inspiracao?ver=ideias', $ana->post('/minha-lista/inspiracao', ['hobbies' => 'música'])->headers['Location']);
        $this->assertContains('Ingresso para show', $ana->get('/minha-lista/inspiracao?ver=ideias')->body);
        $draft = $ana->post('/minha-lista/inspiracao/adicionar', ['title' => 'Ingresso para show', 'type' => 'experience', 'why' => 'Exemplo de música.']);
        $this->assertContains('/editar', $draft->headers['Location']);

        $marina = new Browser($this->database, $ana->mail, '198.51.100.32');
        $marina->login('marina@exemplo.test', 'Marina');
        $owner = $marina->get('/desejos/' . $s['wish'])->body;
        $this->assertNotContains('350,00', $owner);
        $this->assertSame(404, $marina->get($search->headers['Location'])->status);
    }
}
