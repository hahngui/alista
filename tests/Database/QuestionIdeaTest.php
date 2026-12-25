<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\HttpException;
use App\Policies\ProfilePolicy;
use App\Policies\WishPolicy;
use App\Repositories\WishRepository;
use App\Services\IdeaService;
use App\Services\NotificationService;
use App\Services\QuestionService;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Perguntas anônimas e ideias privadas (PRD 13). */
final class QuestionIdeaTest extends DatabaseTestCase
{
    private QuestionService $questions;
    private IdeaService $ideas;

    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $n = new NotificationService($this->database);
        $this->questions = new QuestionService($this->database, new ProfilePolicy($this->database), new WishPolicy($this->database), $n);
        $this->ideas = new IdeaService($this->database, new ProfilePolicy($this->database), new WishPolicy($this->database), $n);
    }

    /** @return array{marina:int, ana:int, beto:int, carla:int, wish:int} */
    private function scene(): array
    {
        $marina = $this->makeAccount('Marina');
        $ana = $this->makeAccount('Ana');
        $beto = $this->makeAccount('Beto');
        $carla = $this->makeAccount('Carla'); // fora do grupo
        $group = $this->makeGroup($marina, [$ana, $beto]);
        foreach ([$marina, $ana, $beto] as $a) {
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$group, $this->personalProfile($a), $a]);
        }
        $wish = (new WishRepository($this->database))->create(['profile_id' => $this->personalProfile($marina), 'author_account_id' => $marina, 'title' => 'Tênis de corrida', 'status' => 'active', 'quantity_requested' => 1]);
        $this->shareWish($wish, $group, $marina);
        return compact('marina', 'ana', 'beto', 'carla', 'wish');
    }

    public function testQuestionIsAnonymousAndLimited(): void
    {
        $s = $this->scene();
        $mp = $this->personalProfile($s['marina']);
        $q = $this->questions->ask($s['ana'], $mp, $s['wish'], '<b>Qual</b> número você calça?');

        $inbox = $this->questions->inbox($s['marina']);
        $this->assertSame(1, count($inbox));
        $this->assertFalse(array_key_exists('author_account_id', $inbox[0]));
        $this->assertSame('Tênis de corrida', $inbox[0]['wish_title']);

        // Quem pergunta não vê a pergunta na própria caixa; fora do grupo e para si mesmo: 404.
        $this->assertSame([], $this->questions->inbox($s['ana']));
        $this->assertSame(404, $this->assertThrows(HttpException::class, fn () => $this->questions->ask($s['carla'], $mp, null, 'Oi, tudo bem?'))->status);
        $this->assertSame(404, $this->assertThrows(HttpException::class, fn () => $this->questions->ask($s['marina'], $mp, null, 'Pergunta para mim'))->status);
        // Só a destinatária responde.
        $this->assertThrows(HttpException::class, fn () => $this->questions->answer($s['beto'], $q, '38'));
        $this->questions->answer($s['marina'], $q, '38');
        $sent = $this->questions->sent($s['ana']);
        $this->assertSame('38', $sent[0]['answer']);
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND category = 'question'", [$s['ana']]));

        // Limite diário por perfil.
        for ($i = 0; $i < QuestionService::PER_PROFILE_DAY - 1; $i++) {
            $this->questions->ask($s['ana'], $mp, null, 'Pergunta ' . $i);
        }
        $this->assertSame(429, $this->assertThrows(HttpException::class, fn () => $this->questions->ask($s['ana'], $mp, null, 'Mais uma'))->status);

        // Bloqueio impede o mesmo autor, sem afetar outros.
        $q2 = $this->questions->ask($s['beto'], $mp, null, 'Gosta de chocolate?');
        $this->questions->block($s['marina'], $q2);
        $this->assertThrows(HttpException::class, fn () => $this->questions->ask($s['beto'], $mp, null, 'E de bala?'));
        $this->assertSame([], $this->questions->blocked($s['ana']));
        $this->assertSame(1, (int) $this->questions->blocked($s['marina'])[0]['n']);
        $this->assertThrows(HttpException::class, fn () => $this->questions->unblockAll($s['ana'], $mp));
        $this->questions->unblockAll($s['marina'], $mp);
        $this->assertTrue($this->questions->ask($s['beto'], $mp, null, 'E de bala?') > 0);
        $this->questions->report($s['marina'], $q, 'teste');
        $this->assertSame('reported', $this->database->scalar('SELECT status FROM questions WHERE id = ?', [$q]));
    }

    public function testIdeaStaysAwayFromRecipient(): void
    {
        $s = $this->scene();
        $mp = $this->personalProfile($s['marina']);
        $r = $this->ideas->create($s['ana'], $mp, ['title' => 'Aula de cerâmica', 'budget' => '150,00']);
        $this->assertTrue($r['ok']);
        $id = $r['id'];
        $this->assertSame(15000, (int) $this->database->scalar('SELECT budget_cents FROM ideas WHERE id = ?', [$id]));

        // Destinatária: 404 e fora das elegíveis; não vira colaboradora.
        $this->assertThrows(HttpException::class, fn () => $this->ideas->view($s['marina'], $id));
        $v = $this->ideas->view($s['ana'], $id);
        $this->assertSame(['Beto'], array_column($v['eligible'], 'display_name'));
        $this->assertThrows(HttpException::class, fn () => $this->ideas->addCollaborator($s['ana'], $id, $s['marina']));
        $this->assertThrows(HttpException::class, fn () => $this->ideas->addCollaborator($s['ana'], $id, $s['carla']));
        $this->assertThrows(HttpException::class, fn () => $this->ideas->create($s['marina'], $mp, ['title' => 'Para mim']));

        $this->ideas->addCollaborator($s['ana'], $id, $s['beto']);
        $this->assertSame('Aula de cerâmica', $this->ideas->view($s['beto'], $id)['idea']['title']);
        $this->assertThrows(HttpException::class, fn () => $this->ideas->addCollaborator($s['beto'], $id, $s['beto']));
        $this->ideas->setBuyer($s['beto'], $id, $s['beto']);
        $this->assertThrows(HttpException::class, fn () => $this->ideas->setBuyer($s['ana'], $id, $s['carla']));

        // Vínculo com desejo da lista; a lista da destinatária não muda.
        $this->ideas->linkWish($s['ana'], $id, $s['wish']);
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM reservations'));
        $this->assertSame([], $this->ideas->mine($s['marina']));
        $this->assertSame(1, count($this->ideas->mine($s['beto'])));
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM notifications WHERE account_id = ?', [$s['marina']]));

        $this->ideas->addLink($s['ana'], $id, 'https://loja.exemplo.com/ceramica', 'Ateliê');
        $this->assertThrows(HttpException::class, fn () => $this->ideas->addLink($s['ana'], $id, 'javascript:alert(1)', ''));
    }

    public function testPagesRender(): void
    {
        $s = $this->scene();
        $ana = new Browser($this->database);
        $ana->login('ana@exemplo.test');
        $mp = $this->personalProfile($s['marina']);

        $this->assertContains('Perguntar sem se identificar', $ana->get('/desejos/' . $s['wish'])->body);
        $this->assertContains('Anotar uma ideia', $ana->get('/familia/perfis/' . $mp)->body);
        $res = $ana->post('/perguntas', ['profile_id' => (string) $mp, 'wish_id' => (string) $s['wish'], 'pergunta' => 'Qual cor você prefere?', 'volta' => '/desejos/' . $s['wish']]);
        $this->assertSame('/desejos/' . $s['wish'], $res->headers['Location']);

        $res = $ana->post('/vou-presentear/ideias', ['profile_id' => (string) $mp, 'title' => 'Kit de jardinagem', 'budget' => '90,00']);
        $this->assertContains('/vou-presentear/ideias/', $res->headers['Location']);
        $idea = $res->headers['Location'];
        $page = $ana->get($idea);
        $this->assertSame(200, $page->status);
        $this->assertContains('não avisa a família nem reserva nada', $page->body);
        $this->assertContains('Kit de jardinagem', $ana->get('/vou-presentear/ideias')->body);
        $this->assertSame(200, $ana->get('/vou-presentear/ideias/nova?perfil=' . $mp)->status);
        $this->assertContains('Ideias para surpreender', $ana->get('/vou-presentear')->body);

        $marina = new Browser($this->database, $ana->mail, '198.51.100.31');
        $marina->login('marina@exemplo.test', 'Marina');
        $this->assertSame(404, $marina->get($idea)->status);
        $inbox = $marina->get('/perguntas')->body;
        $this->assertContains('Qual cor você prefere?', $inbox);
        $this->assertNotContains('Ana', $inbox);
        $this->assertNotContains('Kit de jardinagem', $marina->get('/minha-lista')->body);
        $this->assertSame(200, $ana->get('/perguntas?ver=enviadas')->status);
    }

    public function testClosedQuestionKeepsAnswerAndRefusesNewOne(): void
    {
        $s = $this->scene();
        $mp = $this->personalProfile($s['marina']);
        $q = $this->questions->ask($s['ana'], $mp, null, 'Qual número você calça?');
        $this->questions->answer($s['marina'], $q, '38');
        $this->questions->report($s['marina'], $q, 'teste');
        $this->assertSame(409, $this->assertThrows(HttpException::class, fn () => $this->questions->answer($s['marina'], $q, '39'))->status);
        $ana = new Browser($this->database);
        $ana->login('ana@exemplo.test');
        $this->assertContains('</strong> 38', $ana->get('/perguntas?ver=enviadas')->body);
    }

    public function testIdeaArchiveLeaveAndTypedTextSurvivesError(): void
    {
        $s = $this->scene();
        $mp = $this->personalProfile($s['marina']);
        $id = $this->ideas->create($s['ana'], $mp, ['title' => 'Aula de cerâmica'])['id'];
        $this->ideas->addCollaborator($s['ana'], $id, $s['beto']);
        $notes = fn (): int => (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND title LIKE 'Você ficou de comprar%'", [$s['beto']]);
        $this->ideas->setBuyer($s['ana'], $id, $s['beto']);
        $this->ideas->setBuyer($s['ana'], $id, $s['beto']);
        $this->assertSame(1, $notes());

        // Beto não tira a Ana, mas pode sair.
        $this->assertThrows(HttpException::class, fn () => $this->ideas->removeCollaborator($s['beto'], $id, $s['ana']));
        $beto = new Browser($this->database);
        $beto->login('beto@exemplo.test');
        $this->assertContains('Sair desta ideia', $beto->get("/vou-presentear/ideias/$id")->body);
        $this->assertSame('/vou-presentear/ideias', $beto->post("/vou-presentear/ideias/$id/remover-colaborador", ['conta' => (string) $s['beto']])->headers['Location']);
        $this->assertSame([], $this->ideas->mine($s['beto']));
        $this->assertSame(null, $this->ideas->view($s['ana'], $id)['idea']['buyer_account_id']);

        $ana = new Browser($this->database, $beto->mail, '198.51.100.32');
        $ana->login('ana@exemplo.test', 'Ana');
        $res = $ana->post("/vou-presentear/ideias/$id/editar", ['title' => '', 'notes' => 'Texto que eu digitei']);
        $this->assertSame("/vou-presentear/ideias/$id#editar", $res->headers['Location']);
        $this->assertContains('Texto que eu digitei', $ana->get("/vou-presentear/ideias/$id")->body);
        $this->assertNotContains('Texto que eu digitei', $ana->get("/vou-presentear/ideias/$id")->body);

        $ana->post("/vou-presentear/ideias/$id/situacao", ['para' => 'archived']);
        $this->assertContains('Ver arquivadas (1)', $ana->get('/vou-presentear/ideias')->body);
        $this->assertContains('Aula de cerâmica', $ana->get('/vou-presentear/ideias?ver=arquivadas')->body);
    }
}
