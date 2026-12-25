<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Policies\ProfilePolicy;
use App\Policies\WishPolicy;

/**
 * Perguntas anônimas (PRD 13.1). O autor nunca é exposto a quem responde; a pergunta não carrega
 * contexto de reserva, sorteio ou coletivo. Texto simples, com limites de frequência, bloqueio e denúncia.
 */
final class QuestionService
{
    public const int PER_PROFILE_DAY = 5;
    public const int PER_AUTHOR_DAY = 20;

    public function __construct(
        private Database $db,
        private ProfilePolicy $profiles,
        private WishPolicy $wishes,
        private NotificationService $notifications,
    ) {
    }

    public function ask(int $authorId, int $profileId, ?int $wishId, string $body): int
    {
        if ($this->profiles->isOwnPersonal($authorId, $profileId) || !$this->profiles->canViewAsGiver($authorId, $profileId)) {
            throw new HttpException(404, 'Perfil não encontrado.');
        }
        if ($wishId !== null) {
            $owner = $this->db->scalar('SELECT profile_id FROM wishes WHERE id = ?', [$wishId]);
            if ((int) $owner !== $profileId || !$this->wishes->canViewAsGiver($authorId, $wishId)) {
                throw new HttpException(404, 'Desejo não encontrado.');
            }
        }
        if ($this->controllers($profileId) === [$authorId]) {
            throw new HttpException(422, 'Você cuida deste perfil: a pergunta voltaria para você.');
        }
        $body = mb_substr(WishInput::multiline($body), 0, 500);
        if (mb_strlen($body) < 3) {
            throw new HttpException(422, 'Escreva a pergunta.');
        }
        if ($this->db->scalar('SELECT 1 FROM question_blocks WHERE profile_id = ? AND author_account_id = ?', [$profileId, $authorId])) {
            throw new HttpException(422, 'Não foi possível enviar perguntas para esta pessoa.');
        }
        $today = (int) $this->db->scalar('SELECT COUNT(*) FROM questions WHERE author_account_id = ? AND profile_id = ? AND created_at > UTC_TIMESTAMP(6) - INTERVAL 1 DAY', [$authorId, $profileId]);
        $all = (int) $this->db->scalar('SELECT COUNT(*) FROM questions WHERE author_account_id = ? AND created_at > UTC_TIMESTAMP(6) - INTERVAL 1 DAY', [$authorId]);
        if ($today >= self::PER_PROFILE_DAY || $all >= self::PER_AUTHOR_DAY) {
            throw new HttpException(429, 'Você já enviou muitas perguntas hoje. Tente amanhã.');
        }
        $id = $this->db->insert('INSERT INTO questions (profile_id, wish_id, author_account_id, body) VALUES (?, ?, ?, ?)', [$profileId, $wishId, $authorId, $body]);
        foreach ($this->controllers($profileId) as $acc) {
            if ($acc === $authorId) {
                continue;
            }
            $this->notifications->notify($acc, 'question', 'Você recebeu uma pergunta', 'Alguém da família quer acertar no presente. Responda quando puder.', '/perguntas', 'question:' . $id, 'question', $id);
        }
        return $id;
    }

    /** Perguntas recebidas pelos perfis que a conta controla. Nenhuma coluna de autoria sai daqui. @return list<array> */
    public function inbox(int $accountId): array
    {
        return $this->db->all(
            "SELECT q.id, q.profile_id, q.wish_id, q.body, q.answer, q.status, q.created_at, q.answered_at, p.display_name AS profile_name, w.title AS wish_title
               FROM questions q JOIN profiles p ON p.id = q.profile_id LEFT JOIN wishes w ON w.id = q.wish_id
              WHERE q.status IN ('open','answered')
                AND ((p.kind = 'personal' AND p.account_id = ?) OR (p.kind = 'managed' AND EXISTS (SELECT 1 FROM profile_managers pm WHERE pm.profile_id = p.id AND pm.account_id = ?)))
                AND q.author_account_id <> ?
              ORDER BY q.status = 'open' DESC, q.created_at DESC LIMIT 100",
            [$accountId, $accountId, $accountId],
        );
    }

    /** Perguntas que a conta enviou, com respostas. @return list<array> */
    public function sent(int $accountId): array
    {
        $rows = $this->db->all(
            "SELECT q.id, q.body, q.answer, q.status, q.created_at, q.answered_at, q.author_seen_at, p.display_name AS profile_name, w.title AS wish_title, q.wish_id
               FROM questions q JOIN profiles p ON p.id = q.profile_id LEFT JOIN wishes w ON w.id = q.wish_id
              WHERE q.author_account_id = ? ORDER BY q.created_at DESC LIMIT 100",
            [$accountId],
        );
        $this->db->run("UPDATE questions SET author_seen_at = UTC_TIMESTAMP(6) WHERE author_account_id = ? AND status = 'answered' AND author_seen_at IS NULL", [$accountId]);
        return $rows;
    }

    public function answer(int $accountId, int $questionId, string $text): void
    {
        $q = $this->controlled($accountId, $questionId);
        if (!in_array($q['status'], ['open', 'answered'], true)) {
            throw new HttpException(409, 'Essa pergunta já foi encerrada.');
        }
        $text = mb_substr(WishInput::multiline($text), 0, 1000);
        if ($text === '') {
            throw new HttpException(422, 'Escreva a resposta.');
        }
        $this->db->run("UPDATE questions SET answer = ?, answered_by = ?, status = 'answered', answered_at = UTC_TIMESTAMP(6), author_seen_at = NULL WHERE id = ?", [$text, $accountId, $questionId]);
        $this->notifications->notify((int) $q['author_account_id'], 'question', 'Sua pergunta foi respondida', null, '/perguntas?ver=enviadas', 'question-answer:' . $questionId . ':' . time(), 'question', $questionId);
    }

    public function close(int $accountId, int $questionId): void
    {
        $this->controlled($accountId, $questionId);
        $this->db->run("UPDATE questions SET status = 'closed' WHERE id = ?", [$questionId]);
    }

    /** Bloqueia o autor desta pergunta para este perfil, sem revelar quem é. */
    public function block(int $accountId, int $questionId): void
    {
        $q = $this->controlled($accountId, $questionId);
        $this->db->run('INSERT IGNORE INTO question_blocks (profile_id, author_account_id) VALUES (?, ?)', [(int) $q['profile_id'], (int) $q['author_account_id']]);
        $this->db->run("UPDATE questions SET status = 'closed' WHERE id = ?", [$questionId]);
    }

    /**
     * Perfis com remetentes bloqueados. Só a quantidade: ligar o bloqueio a cada pergunta deixaria comparar autores.
     * @return list<array{id:int, display_name:string, n:int}>
     */
    public function blocked(int $accountId): array
    {
        return $this->db->all(
            "SELECT p.id, p.display_name, COUNT(*) AS n FROM question_blocks b JOIN profiles p ON p.id = b.profile_id
              WHERE (p.kind = 'personal' AND p.account_id = ?) OR (p.kind = 'managed' AND EXISTS (SELECT 1 FROM profile_managers pm WHERE pm.profile_id = p.id AND pm.account_id = ?))
              GROUP BY p.id, p.display_name ORDER BY p.display_name",
            [$accountId, $accountId],
        );
    }

    /** Desfaz os bloqueios do perfil, todos juntos, sem dizer de quem eram. */
    public function unblockAll(int $accountId, int $profileId): void
    {
        if (!$this->profiles->canManage($accountId, $profileId)) {
            throw new HttpException(404, 'Perfil não encontrado.');
        }
        $this->db->run('DELETE FROM question_blocks WHERE profile_id = ?', [$profileId]);
    }

    /** Denúncia: só então o trecho fica disponível para a operação (PRD 13.1). */
    public function report(int $accountId, int $questionId, string $reason): void
    {
        $this->controlled($accountId, $questionId);
        $this->db->run('INSERT INTO question_reports (question_id, reporter_id, reason) VALUES (?, ?, ?)', [$questionId, $accountId, mb_substr(WishInput::text($reason), 0, 300) ?: null]);
        $this->db->run("UPDATE questions SET status = 'reported' WHERE id = ?", [$questionId]);
    }

    private function controlled(int $accountId, int $questionId): array
    {
        $q = $this->db->one('SELECT * FROM questions WHERE id = ?', [$questionId]);
        if ($q === null || !$this->profiles->canManage($accountId, (int) $q['profile_id'])) {
            throw new HttpException(404, 'Pergunta não encontrada.');
        }
        return $q;
    }

    /** @return list<int> */
    private function controllers(int $profileId): array
    {
        $p = $this->db->one('SELECT kind, account_id FROM profiles WHERE id = ?', [$profileId]);
        if ($p === null) {
            return [];
        }
        return $p['kind'] === 'personal'
            ? [(int) $p['account_id']]
            : array_map('intval', array_column($this->db->all('SELECT account_id FROM profile_managers WHERE profile_id = ?', [$profileId]), 'account_id'));
    }
}
