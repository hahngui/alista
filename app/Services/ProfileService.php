<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Secrets;
use App\Policies\ProfilePolicy;
use App\Services\Mail\EmailContent;
use App\Services\Mail\EmailService;

/**
 * Perfis destinatários, preferências e perfis administrados (PRD 7, 10).
 * Responsáveis adicionais entram por convite e aceite; transferir para conta própria exige
 * verificação da conta de destino e confirmação do responsável. Mudanças ficam em audit_events.
 */
final class ProfileService
{
    public const int REQUEST_DAYS = 7;
    private const array PREF_FIELDS = ['likes' => 1000, 'avoid' => 1000, 'colors' => 300, 'notes' => 1000];

    public function __construct(
        private Database $db,
        private ProfilePolicy $policy,
        private EmailService $email,
        private Audit $audit,
        private ?NotificationService $notifications = null,
        private ?RecipientExit $exit = null,
    ) {
    }

    /* ------------------------------------------------------------ leitura */

    /** @return array<string,mixed> */
    public function profile(int $profileId): array
    {
        return $this->db->one("SELECT id, kind, account_id, display_name, birth_day, birth_month FROM profiles WHERE id = ? AND status = 'active'", [$profileId])
            ?? throw new HttpException(404, 'Perfil não encontrado.');
    }

    /** Perfis que a conta organiza: o pessoal primeiro, depois os administrados. */
    public function managedBy(int $accountId): array
    {
        return $this->db->all(
            "SELECT p.id, p.kind, p.display_name, p.birth_day, p.birth_month FROM profiles p
              WHERE p.status = 'active' AND ((p.kind = 'personal' AND p.account_id = :a1)
                 OR (p.kind = 'managed' AND EXISTS (SELECT 1 FROM profile_managers pm WHERE pm.profile_id = p.id AND pm.account_id = :a2)))
              ORDER BY p.kind = 'managed', p.display_name",
            ['a1' => $accountId, 'a2' => $accountId],
        );
    }

    /** Responsáveis de um perfil administrado (nome; sem e-mail). */
    public function managers(int $profileId): array
    {
        return $this->db->all(
            'SELECT pm.account_id, pm.role, a.display_name FROM profile_managers pm JOIN accounts a ON a.id = pm.account_id
              WHERE pm.profile_id = ? ORDER BY pm.role, a.display_name',
            [$profileId],
        );
    }

    /**
     * Preferências para quem pode vê-las (PRD 7.1). Devolve null sem autorização.
     * @return array{likes:?string,avoid:?string,colors:?string,notes:?string,sizes:list<array<string,mixed>>}|null
     */
    public function preferencesFor(int $viewerId, int $profileId): ?array
    {
        if (!$this->policy->canViewPreferences($viewerId, $profileId)) {
            return null;
        }
        $p = $this->db->one('SELECT likes, avoid, colors, notes FROM profile_preferences WHERE profile_id = ?', [$profileId]) ?? [];
        return [
            'likes' => $p['likes'] ?? null, 'avoid' => $p['avoid'] ?? null, 'colors' => $p['colors'] ?? null, 'notes' => $p['notes'] ?? null,
            'sizes' => $this->db->all('SELECT id, item, size, brand, note FROM profile_sizes WHERE profile_id = ? ORDER BY id', [$profileId]),
        ];
    }

    /* ------------------------------------------------------------ preferências */

    /** @param array<string,mixed> $input campos vazios removem a informação */
    public function savePreferences(int $accountId, int $profileId, array $input): void
    {
        $this->requireManage($accountId, $profileId);
        $vals = [];
        foreach (self::PREF_FIELDS as $f => $max) {
            $v = trim((string) ($input[$f] ?? ''));
            if (mb_strlen($v) > $max) {
                throw new HttpException(422, "Use até $max caracteres em cada campo.");
            }
            $vals[$f] = $v === '' ? null : $v;
        }
        $this->db->run(
            'INSERT INTO profile_preferences (profile_id, likes, avoid, colors, notes) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE likes = VALUES(likes), avoid = VALUES(avoid), colors = VALUES(colors), notes = VALUES(notes)',
            [$profileId, $vals['likes'], $vals['avoid'], $vals['colors'], $vals['notes']],
        );
    }

    /**
     * Salva de uma vez o que a tela "Sobre" mostra: nome, aniversário e gostos. Campo ausente no envio
     * fica como está (o salvamento automático manda só o que já dá para gravar, ex.: aniversário sem o mês
     * ainda não vai). Nada é gravado se algum campo enviado for inválido.
     *
     * @param array<string,mixed> $input
     * @return array{name:string,birthday:?string} o que ficou gravado, para a tela confirmar
     */
    public function saveAbout(int $accountId, int $profileId, array $input): array
    {
        $this->requireManage($accountId, $profileId);
        $row = $this->db->one('SELECT kind, account_id, display_name, birth_day, birth_month FROM profiles WHERE id = ?', [$profileId]);
        if ($row === null) {
            throw new HttpException(404, 'Perfil não encontrado.');
        }
        $own = $row['kind'] === 'personal' && (int) $row['account_id'] === $accountId;
        if ($row['kind'] === 'personal' && !$own) {
            throw new HttpException(403, 'Você não organiza esse perfil.');
        }
        $name = array_key_exists('name', $input) ? AccountService::validName((string) $input['name']) : (string) $row['display_name'];
        [$day, $month] = [$row['birth_day'] === null ? null : (int) $row['birth_day'], $row['birth_month'] === null ? null : (int) $row['birth_month']];
        if (array_key_exists('birth_day', $input) || array_key_exists('birth_month', $input)) {
            $int = static fn (mixed $v): ?int => is_numeric(is_string($v) ? trim($v) : $v) ? (int) $v : null;
            [$day, $month] = AccountService::validBirthday($int($input['birth_day'] ?? null), $int($input['birth_month'] ?? null));
        }
        $prefs = null;
        if (array_intersect_key($input, self::PREF_FIELDS) !== []) {
            $current = $this->db->one('SELECT likes, avoid, colors, notes FROM profile_preferences WHERE profile_id = ?', [$profileId]) ?? [];
            $prefs = [];
            foreach (self::PREF_FIELDS as $f => $max) {
                if (!array_key_exists($f, $input)) {
                    $prefs[$f] = $current[$f] ?? null;
                    continue;
                }
                $v = trim((string) $input[$f]);
                if (mb_strlen($v) > $max) {
                    throw new HttpException(422, "Use até $max caracteres em cada campo.");
                }
                $prefs[$f] = $v === '' ? null : $v;
            }
        }
        $this->db->transaction(function (Database $db) use ($accountId, $profileId, $own, $name, $day, $month, $prefs): void {
            $db->run('UPDATE profiles SET display_name = ?, birth_day = ?, birth_month = ? WHERE id = ?', [$name, $day, $month, $profileId]);
            if ($own) {
                $db->run('UPDATE accounts SET display_name = ? WHERE id = ?', [$name, $accountId]);
            }
            if ($prefs !== null) {
                $db->run(
                    'INSERT INTO profile_preferences (profile_id, likes, avoid, colors, notes) VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE likes = VALUES(likes), avoid = VALUES(avoid), colors = VALUES(colors), notes = VALUES(notes)',
                    [$profileId, $prefs['likes'], $prefs['avoid'], $prefs['colors'], $prefs['notes']],
                );
            }
        });
        return ['name' => $name, 'birthday' => \App\Core\Form::birthday($day, $month)];
    }

    public function addSize(int $accountId, int $profileId, string $item, string $size, ?string $brand, ?string $note): int
    {
        $this->requireManage($accountId, $profileId);
        $item = trim($item);
        $size = trim($size);
        $brand = trim((string) $brand);
        $note = trim((string) $note);
        if ($item === '' || $size === '' || mb_strlen($item) > 60 || mb_strlen($size) > 30 || mb_strlen($brand) > 60 || mb_strlen($note) > 200) {
            throw new HttpException(422, 'Informe a peça (até 60 caracteres) e o tamanho (até 30). Marca e observação são opcionais.');
        }
        if ((int) $this->db->scalar('SELECT COUNT(*) FROM profile_sizes WHERE profile_id = ?', [$profileId]) >= 30) {
            throw new HttpException(422, 'Limite de 30 tamanhos por perfil.');
        }
        return $this->db->insert('INSERT INTO profile_sizes (profile_id, item, size, brand, note) VALUES (?, ?, ?, ?, ?)', [$profileId, $item, $size, $brand ?: null, $note ?: null]);
    }

    public function removeSize(int $accountId, int $profileId, int $sizeId): void
    {
        $this->requireManage($accountId, $profileId);
        $this->db->run('DELETE FROM profile_sizes WHERE id = ? AND profile_id = ?', [$sizeId, $profileId]);
    }

    /* ------------------------------------------------------------ perfis administrados */

    public function createManaged(int $accountId, string $name, ?int $birthDay, ?int $birthMonth): int
    {
        $name = AccountService::validName($name);
        [$birthDay, $birthMonth] = AccountService::validBirthday($birthDay, $birthMonth);
        $count = (int) $this->db->scalar("SELECT COUNT(*) FROM profile_managers pm JOIN profiles p ON p.id = pm.profile_id AND p.status = 'active' WHERE pm.account_id = ?", [$accountId]);
        if ($count >= 20) {
            throw new HttpException(422, 'Limite de 20 perfis administrados por conta.');
        }
        return $this->db->transaction(function (Database $db) use ($accountId, $name, $birthDay, $birthMonth): int {
            $id = $db->insert("INSERT INTO profiles (kind, display_name, birth_day, birth_month) VALUES ('managed', ?, ?, ?)", [$name, $birthDay, $birthMonth]);
            $db->run("INSERT INTO profile_managers (profile_id, account_id, role) VALUES (?, ?, 'responsible')", [$id, $accountId]);
            $this->audit->log($accountId, 'profile.managed_created', 'profile', $id);
            return $id;
        });
    }

    public function updateManaged(int $accountId, int $profileId, string $name, ?int $birthDay, ?int $birthMonth): void
    {
        $this->requireManager($accountId, $profileId);
        [$birthDay, $birthMonth] = AccountService::validBirthday($birthDay, $birthMonth);
        $this->db->run('UPDATE profiles SET display_name = ?, birth_day = ?, birth_month = ? WHERE id = ?', [AccountService::validName($name), $birthDay, $birthMonth, $profileId]);
    }

    /**
     * Exclui o perfil administrado: sai dos grupos, desejos e preferências deixam de existir para a família,
     * e quem já tinha escolhido um presente é avisado (mesma regra da exclusão de conta).
     */
    public function deleteManaged(int $accountId, int $profileId): void
    {
        $this->requireManager($accountId, $profileId);
        $exit = $this->exit ?? throw new \LogicException('RecipientExit não configurado.');
        $affected = $this->db->transaction(function (Database $db) use ($accountId, $profileId, $exit): array {
            $affected = $exit->retire($db, $profileId);
            $exit->leaveExchanges($db, $profileId, $accountId, 'profile-' . $profileId);
            $db->run("UPDATE profile_requests SET status = 'revoked', decided_at = UTC_TIMESTAMP(6) WHERE profile_id = ? AND status IN ('pending','accepted')", [$profileId]);
            $db->run("UPDATE profiles SET status = 'deleted' WHERE id = ?", [$profileId]);
            $this->audit->log($accountId, 'profile.managed_deleted', 'profile', $profileId);
            return $affected;
        });
        $exit->tellGivers($affected, $accountId, 'profile-' . $profileId);
    }

    /** Responsável sai ou retira outro responsável. Sempre resta pelo menos um. */
    public function removeManager(int $accountId, int $profileId, int $managerAccountId): void
    {
        $this->requireManager($accountId, $profileId);
        $count = (int) $this->db->scalar('SELECT COUNT(*) FROM profile_managers WHERE profile_id = ?', [$profileId]);
        if ($count <= 1) {
            throw new HttpException(409, 'O perfil precisa de pelo menos um responsável. Convide outra pessoa, transfira ou exclua o perfil.');
        }
        $this->db->run('DELETE FROM profile_managers WHERE profile_id = ? AND account_id = ?', [$profileId, $managerAccountId]);
        $this->audit->log($accountId, 'profile.manager_removed', 'profile', $profileId, ['account' => $managerAccountId]);
    }

    /* ------------------------------------------------------------ convites de responsável e transferência */

    /**
     * Convite para outro responsável ou transferência para conta própria. O link vai por e-mail
     * ao endereço informado; só a conta com esse e-mail verificado pode aceitar.
     * @param 'co_manager'|'transfer' $kind
     * @return array{token:string,id:int,emailed:bool}
     */
    public function createRequest(int $accountId, int $profileId, string $kind, string $rawEmail): array
    {
        $this->requireManager($accountId, $profileId);
        $email = Email::normalize($rawEmail) ?? throw new HttpException(422, 'Confira o e-mail.');
        $own = (string) $this->db->scalar('SELECT email FROM accounts WHERE id = ?', [$accountId]);
        if ($email === $own) {
            throw new HttpException(422, 'Use o e-mail de outra pessoa.');
        }
        $token = Secrets::token();
        $id = $this->db->transaction(function (Database $db) use ($accountId, $profileId, $kind, $email, $token): int {
            $db->run("UPDATE profile_requests SET status = 'revoked', decided_at = UTC_TIMESTAMP(6) WHERE profile_id = ? AND kind = ? AND status IN ('pending','accepted')", [$profileId, $kind]);
            return $db->insert(
                'INSERT INTO profile_requests (kind, profile_id, token_hash, email, created_by, expires_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(6) + INTERVAL ' . self::REQUEST_DAYS . ' DAY)',
                [$kind, $profileId, Secrets::tokenHash($token), $email, $accountId],
            );
        });
        $p = $this->profile($profileId);
        $from = (string) $this->db->scalar('SELECT display_name FROM accounts WHERE id = ?', [$accountId]);
        $link = $this->email->appUrl('/perfil-convite/' . $token);
        $content = $kind === 'co_manager'
            ? (new EmailContent('Convite para organizar um perfil', "$from convidou você para ser responsável pelo perfil de {$p['display_name']}."))
                ->paragraph("$from convidou você para ser responsável pelo perfil de {$p['display_name']} em A Lista. Responsáveis organizam a lista desse perfil e podem ver o que ainda está disponível para presentear.")
                ->paragraph('Para aceitar, abra o convite e entre com este e-mail.')
                ->button('Abrir o convite', $link)
            : (new EmailContent('Transferência de perfil', "$from quer transferir para você o perfil de {$p['display_name']}."))
                ->paragraph("$from quer transferir para você o perfil de {$p['display_name']} em A Lista, para que você mesmo organize a sua lista.")
                ->paragraph('Para aceitar, abra o link e entre com este e-mail.')
                ->button('Aceitar a transferência', $link)
                ->paragraph("Depois do seu aceite, $from confirma a transferência.");
        $content->note('O link vale por ' . self::REQUEST_DAYS . ' dias.');
        $emailed = $this->email->send('profile_request', "profile-request:$id", $this->email->compose(
            $email,
            $kind === 'co_manager' ? 'Convite para organizar um perfil em A Lista' : 'Transferência de perfil em A Lista',
            $content,
        ));
        $this->audit->log($accountId, 'profile.request_' . $kind, 'profile', $profileId);
        return ['token' => $token, 'id' => $id, 'emailed' => $emailed];
    }

    /** @return array<string,mixed>|null pedido válido (pendente ou aceito e dentro da validade) */
    public function requestByToken(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{20,100}$/', $token)) {
            return null;
        }
        return $this->db->one(
            "SELECT r.id, r.kind, r.profile_id, r.email, r.status, r.created_by, r.accepted_by, p.display_name AS profile_name, a.display_name AS from_name
               FROM profile_requests r JOIN profiles p ON p.id = r.profile_id AND p.status = 'active' AND p.kind = 'managed'
               JOIN accounts a ON a.id = r.created_by
              WHERE r.token_hash = ? AND r.status IN ('pending','accepted') AND r.expires_at > UTC_TIMESTAMP(6)",
            [Secrets::tokenHash($token)],
        );
    }

    /** Pedidos em aberto de um perfil (para a tela do responsável). */
    public function openRequests(int $accountId, int $profileId): array
    {
        $this->requireManager($accountId, $profileId);
        $rows = $this->db->all(
            "SELECT r.id, r.kind, r.email, r.status, r.expires_at, a.display_name AS accepted_name
               FROM profile_requests r LEFT JOIN accounts a ON a.id = r.accepted_by
              WHERE r.profile_id = ? AND r.status IN ('pending','accepted') AND r.expires_at > UTC_TIMESTAMP(6) ORDER BY r.id DESC",
            [$profileId],
        );
        foreach ($rows as &$r) {
            $r['email'] = Email::mask((string) $r['email']);
        }
        return $rows;
    }

    /** Aceite pela conta de destino (e-mail precisa ser o convidado e estar verificado pela sessão). */
    public function accept(int $accountId, string $token): string
    {
        $r = $this->requestByToken($token) ?? throw new HttpException(410, 'Este link não está mais válido.');
        $email = (string) $this->db->scalar('SELECT email FROM accounts WHERE id = ?', [$accountId]);
        if ($email !== $r['email']) {
            throw new HttpException(403, 'Este convite foi enviado para outro e-mail. Entre com o e-mail que recebeu o link.');
        }
        if ($r['status'] !== 'pending') {
            return (string) $r['kind'];
        }
        if ($r['kind'] === 'co_manager') {
            $this->db->transaction(function (Database $db) use ($r, $accountId): void {
                $db->run("INSERT IGNORE INTO profile_managers (profile_id, account_id, role) VALUES (?, ?, 'co_responsible')", [$r['profile_id'], $accountId]);
                $db->run("UPDATE profile_requests SET status = 'confirmed', accepted_by = ?, accepted_at = UTC_TIMESTAMP(6), decided_at = UTC_TIMESTAMP(6) WHERE id = ?", [$accountId, $r['id']]);
                $this->audit->log($accountId, 'profile.manager_added', 'profile', (int) $r['profile_id'], ['invited_by' => (int) $r['created_by']]);
            });
        } else {
            $this->db->run("UPDATE profile_requests SET status = 'accepted', accepted_by = ?, accepted_at = UTC_TIMESTAMP(6) WHERE id = ? AND status = 'pending'", [$accountId, $r['id']]);
        }
        // Quem convidou não tinha como saber do aceite; na transferência, ainda falta a confirmação dele.
        $who = (string) $this->db->scalar('SELECT display_name FROM accounts WHERE id = ?', [$accountId]);
        $this->notifications?->notify(
            (int) $r['created_by'],
            'group',
            $r['kind'] === 'transfer' ? "$who aceitou receber o perfil de {$r['profile_name']}" : "$who também cuida do perfil de {$r['profile_name']}",
            $r['kind'] === 'transfer' ? 'Falta você confirmar a transferência.' : null,
            '/meu-perfil/perfis/' . (int) $r['profile_id'] . '#responsaveis',
            'profile-accepted:' . $r['id'],
        );
        return (string) $r['kind'];
    }

    public function revokeRequest(int $accountId, int $profileId, int $requestId): void
    {
        $this->requireManager($accountId, $profileId);
        $this->db->run("UPDATE profile_requests SET status = 'revoked', decided_at = UTC_TIMESTAMP(6) WHERE id = ? AND profile_id = ? AND status IN ('pending','accepted')", [$requestId, $profileId]);
    }

    /**
     * Confirmação do responsável após o aceite: o perfil administrado vira o perfil pessoal da conta
     * de destino. Aplica-se a surpresa do perfil pessoal; a visão do titular nunca inclui reservas (CA-49).
     * A conta de destino precisa ter o perfil pessoal ainda sem desejos nem grupos.
     */
    public function confirmTransfer(int $accountId, int $profileId, int $requestId): void
    {
        $this->requireManager($accountId, $profileId);
        $this->db->transaction(function (Database $db) use ($accountId, $profileId, $requestId): void {
            $r = $db->one("SELECT id, accepted_by FROM profile_requests WHERE id = ? AND profile_id = ? AND kind = 'transfer' AND status = 'accepted' AND expires_at > UTC_TIMESTAMP(6) FOR UPDATE", [$requestId, $profileId])
                ?? throw new HttpException(409, 'A transferência ainda não foi aceita ou expirou.');
            $target = (int) $r['accepted_by'];
            $old = $db->one("SELECT id FROM profiles WHERE kind = 'personal' AND account_id = ? FOR UPDATE", [$target]);
            if ($old !== null) {
                $oldId = (int) $old['id'];
                $busy = (bool) $db->scalar('SELECT 1 FROM wishes WHERE profile_id = ? LIMIT 1', [$oldId])
                    || (bool) $db->scalar('SELECT 1 FROM group_profiles WHERE profile_id = ? LIMIT 1', [$oldId]);
                if ($busy) {
                    throw new HttpException(409, 'A conta de destino já tem uma lista própria. Por enquanto, a transferência só funciona para uma conta que ainda não tem desejos nem grupos.');
                }
                $db->run('DELETE FROM profile_preferences WHERE profile_id = ?', [$oldId]);
                $db->run('DELETE FROM profile_sizes WHERE profile_id = ?', [$oldId]);
                $db->run('DELETE FROM profile_managers WHERE profile_id = ?', [$oldId]);
                $db->run('DELETE FROM profile_requests WHERE profile_id = ?', [$oldId]);
                $db->run('DELETE FROM profiles WHERE id = ?', [$oldId]);
            }
            $db->run('DELETE FROM profile_managers WHERE profile_id = ?', [$profileId]);
            $db->run("UPDATE profiles SET kind = 'personal', account_id = ? WHERE id = ?", [$target, $profileId]);
            $db->run("UPDATE profile_requests SET status = 'confirmed', decided_at = UTC_TIMESTAMP(6) WHERE id = ?", [$requestId]);
            $db->run("UPDATE profile_requests SET status = 'revoked', decided_at = UTC_TIMESTAMP(6) WHERE profile_id = ? AND id <> ? AND status IN ('pending','accepted')", [$profileId, $requestId]);
            // A pessoa continua nos grupos em que o perfil já estava; sem isso ela entraria numa conta sem família.
            // Quem já teve participação encerrada num deles não volta por aqui.
            $db->run(
                "INSERT IGNORE INTO memberships (group_id, account_id, role, status, decided_at, decided_by)
                 SELECT gp.group_id, ?, 'member', 'approved', UTC_TIMESTAMP(6), ? FROM group_profiles gp JOIN family_groups g ON g.id = gp.group_id AND g.status = 'active' WHERE gp.profile_id = ?",
                [$target, $accountId, $profileId],
            );
            $this->audit->log($accountId, 'profile.transferred', 'profile', $profileId, ['to' => $target]);
            $this->notifications?->notify($target, 'group', 'Sua lista agora é sua', 'A transferência terminou. Os desejos e gostos já cadastrados estão na sua conta.', '/minha-lista', 'profile-transferred:' . $requestId);
        });
    }

    /* ------------------------------------------------------------ internos */

    private function requireManage(int $accountId, int $profileId): void
    {
        if (!$this->policy->canManage($accountId, $profileId)) {
            throw new HttpException(403, 'Você não organiza esse perfil.');
        }
    }

    private function requireManager(int $accountId, int $profileId): void
    {
        if (!$this->policy->isManagerOf($accountId, $profileId)) {
            throw new HttpException(403, 'Você não é responsável por esse perfil.');
        }
    }
}
