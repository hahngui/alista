<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Policies\ProfilePolicy;
use App\Services\AccountDataService;
use App\Services\AccountService;
use App\Services\AuthCodeService;
use App\Services\Email;
use App\Services\GroupService;
use App\Services\ProfileService;

/** Área Meu perfil (PRD 4.1, 7, 10, 18.2): dados, preferências, perfis administrados, sessões e e-mail. */
final class ProfileController extends Controller
{
    /** Tempo para digitar o código do e-mail novo depois de confirmar que é a própria pessoa (s). */
    private const int EMAIL_CHANGE_WINDOW = 1800;

    private function profiles(): ProfileService
    {
        return $this->c->get(ProfileService::class);
    }

    public function index(Request $request): Response
    {
        $account = $this->account($request);
        $pid = $this->auth()->personalProfileId($account);
        return $this->page('profile/index', 'meu-perfil', [
            'title' => 'Meu perfil',
            'profile' => $this->profiles()->profile($pid),
            'prefs' => $this->profiles()->preferencesFor($account, $pid),
            'email' => $this->auth()->email(),
        ]);
    }

    public function updateBasics(Request $request): Response
    {
        $account = $this->account($request);
        try {
            $this->c->get(AccountService::class)->updateBasics($account, (string) $request->input('name', ''), self::intOrNull($request->input('birth_day')), self::intOrNull($request->input('birth_month')));
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->back('/meu-perfil', $e->getMessage(), 'error');
        }
        $this->auth()->refresh();
        return $this->back('/meu-perfil', 'Dados salvos.');
    }

    public function savePreferences(Request $request): Response
    {
        $account = $this->account($request);
        $pid = (int) $request->param('id');
        $to = $this->profileUrl($account, $pid);
        try {
            $this->profiles()->savePreferences($account, $pid, $request->body);
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->back($to . '#preferencias', $e->getMessage(), 'error');
        }
        return $this->back($to . '#preferencias', 'Preferências salvas.');
    }

    /** Nome, aniversário e gostos de uma vez (tela "Sobre"); responde JSON ao salvamento automático. */
    public function saveAbout(Request $request): Response
    {
        $account = $this->account($request);
        $pid = (int) $request->param('id');
        $to = $this->profileUrl($account, $pid);
        $input = array_intersect_key($request->body, array_flip(['name', 'birth_day', 'birth_month', 'likes', 'avoid', 'colors', 'notes']));
        try {
            $saved = $this->profiles()->saveAbout($account, $pid, $input);
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $request->wantsJson()
                ? $this->json(['ok' => false, 'message' => $e->getMessage()], 422)
                : $this->back($to . '#sobre', $e->getMessage(), 'error');
        }
        if ($to === '/meu-perfil') {
            $this->auth()->refresh();
        }
        return $request->wantsJson()
            ? $this->json(['ok' => true] + $saved)
            : $this->back($to . '#sobre', 'Tudo salvo.');
    }

    public function addSize(Request $request): Response
    {
        $account = $this->account($request);
        $pid = (int) $request->param('id');
        $to = $this->profileUrl($account, $pid);
        $item = trim((string) $request->input('item', ''));
        $size = trim((string) $request->input('size', ''));
        $brand = trim((string) $request->input('brand', ''));
        $note = trim((string) $request->input('note', ''));
        try {
            $id = $this->profiles()->addSize($account, $pid, $item, $size, $brand, $note);
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $request->wantsJson()
                ? $this->json(['ok' => false, 'message' => $e->getMessage()], 422)
                : $this->back($to . '#tamanhos', $e->getMessage(), 'error');
        }
        if ($request->wantsJson()) {
            return $this->json(['ok' => true, 'size' => [
                'id' => $id, 'item' => $item, 'size' => $size, 'brand' => $brand ?: null, 'note' => $note ?: null,
                'remove' => "/meu-perfil/tamanhos/$pid/$id/remover",
            ]]);
        }
        return $this->back($to . '#tamanhos', 'Tamanho adicionado.');
    }

    public function removeSize(Request $request): Response
    {
        $account = $this->account($request);
        $pid = (int) $request->param('id');
        $this->profiles()->removeSize($account, $pid, (int) $request->param('size'));
        return $request->wantsJson()
            ? $this->json(['ok' => true])
            : $this->back($this->profileUrl($account, $pid) . '#tamanhos', 'Tamanho removido.');
    }

    /* ------------------------------------------------------------ perfis administrados */

    public function managed(Request $request): Response
    {
        return $this->managedPage($this->account($request));
    }

    /** @param array<string,mixed> $form o que foi digitado no cadastro, quando volta com erro */
    private function managedPage(int $account, array $form = [], int $status = 200): Response
    {
        return $this->page('profile/managed-list', 'meu-perfil', [
            'title' => 'Perfis que você organiza',
            'profiles' => $this->profiles()->managedBy($account),
            'acting' => $this->auth()->actingProfileId(),
            'groups' => $this->myGroups($account),
            'form' => $form,
        ], $status);
    }

    /** @return list<array<string,mixed>> grupos em que a conta participa */
    private function myGroups(int $account): array
    {
        return array_values(array_filter($this->c->get(GroupService::class)->groupsFor($account), static fn ($g) => $g['status'] === 'approved'));
    }

    public function act(Request $request): Response
    {
        $this->account($request);
        $this->auth()->setActingProfile((int) $request->input('profile_id', 0));
        $to = self::safeReturn($request->input('volta'), '/minha-lista');
        $name = $this->auth()->actingAsName();
        return $this->back($to, $name === null ? 'Você voltou para a sua própria lista.' : "Agora você está cuidando da lista de $name.");
    }

    /** Perfil em uso agora (JSON), para a tela avisar que outra aba trocou o perfil (U01). Só o id. */
    public function current(Request $request): Response
    {
        $this->account($request);
        return $this->json(['profile' => $this->auth()->actingProfileId()]);
    }

    public function createManaged(Request $request): Response
    {
        $account = $this->account($request);
        try {
            $id = $this->profiles()->createManaged($account, (string) $request->input('name', ''), self::intOrNull($request->input('birth_day')), self::intOrNull($request->input('birth_month')));
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->managedPage($account, $request->body + ['error' => $e->getMessage()], 422);
        }
        $groups = array_intersect(array_map('intval', array_filter((array) $request->input('groups', []), 'is_scalar')), array_map('intval', array_column($this->myGroups($account), 'id')));
        foreach ($groups as $g) {
            $this->c->get(GroupService::class)->addManagedProfile($account, $g, $id);
        }
        return $this->back("/meu-perfil/perfis/$id", 'Perfil criado. Agora monte a lista.');
    }

    public function showManaged(Request $request): Response
    {
        $account = $this->account($request);
        $pid = (int) $request->param('id');
        if (!$this->c->get(ProfilePolicy::class)->isManagerOf($account, $pid)) {
            throw new HttpException(404, 'Perfil não encontrado.');
        }
        $s = $this->c->get(Session::class);
        $link = $s->get('_new_profile_link');
        $s->forget('_new_profile_link');
        $profile = $this->profiles()->profile($pid);
        return $this->page('profile/managed', 'meu-perfil', [
            'title' => $profile['display_name'],
            'profile' => $profile,
            'groups' => $this->myGroups($account),
            'inGroups' => array_map('intval', array_column($this->c->get(\App\Core\Database::class)->all('SELECT group_id FROM group_profiles WHERE profile_id = ?', [$pid]), 'group_id')),
            'prefs' => $this->profiles()->preferencesFor($account, $pid),
            'managers' => $this->profiles()->managers($pid),
            'requests' => $this->profiles()->openRequests($account, $pid),
            'accountId' => $account,
            'newLink' => is_array($link) && (int) $link['profile'] === $pid ? $link['url'] : null,
        ]);
    }

    public function updateManaged(Request $request): Response
    {
        $account = $this->account($request);
        $pid = (int) $request->param('id');
        try {
            $this->profiles()->updateManaged($account, $pid, (string) $request->input('name', ''), self::intOrNull($request->input('birth_day')), self::intOrNull($request->input('birth_month')));
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->back("/meu-perfil/perfis/$pid", $e->getMessage(), 'error');
        }
        return $this->back("/meu-perfil/perfis/$pid", 'Perfil salvo.');
    }

    public function deleteManaged(Request $request): Response
    {
        $account = $this->account($request);
        $this->profiles()->deleteManaged($account, (int) $request->param('id'));
        return $this->back('/meu-perfil/perfis', 'Perfil excluído.');
    }

    public function removeManager(Request $request): Response
    {
        $account = $this->account($request);
        $pid = (int) $request->param('id');
        $who = (int) $request->param('acc');
        try {
            $this->profiles()->removeManager($account, $pid, $who);
        } catch (HttpException $e) {
            if ($e->status !== 409) {
                throw $e;
            }
            return $this->back("/meu-perfil/perfis/$pid#responsaveis", $e->getMessage(), 'error');
        }
        return $who === $account
            ? $this->back('/meu-perfil/perfis', 'Você deixou de ser responsável por esse perfil.')
            : $this->back("/meu-perfil/perfis/$pid#responsaveis", 'Responsável retirado.');
    }

    public function createRequest(Request $request): Response
    {
        $account = $this->account($request);
        $pid = (int) $request->param('id');
        $kind = $request->input('kind') === 'transfer' ? 'transfer' : 'co_manager';
        try {
            $r = $this->profiles()->createRequest($account, $pid, $kind, (string) $request->input('email', ''));
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->back("/meu-perfil/perfis/$pid#responsaveis", $e->getMessage(), 'error');
        }
        $url = rtrim((string) $this->c->get(\App\Core\Config::class)->get('app.url', ''), '/') . '/perfil-convite/' . $r['token'];
        $this->c->get(Session::class)->set('_new_profile_link', ['profile' => $pid, 'url' => $url]);
        return $this->back("/meu-perfil/perfis/$pid#responsaveis", $r['emailed'] ? 'Convite enviado por e-mail.' : 'Não conseguimos enviar o e-mail. Copie o link e envie você mesmo.', $r['emailed'] ? 'success' : 'error');
    }

    public function revokeRequest(Request $request): Response
    {
        $account = $this->account($request);
        $pid = (int) $request->param('id');
        $this->profiles()->revokeRequest($account, $pid, (int) $request->param('req'));
        return $this->back("/meu-perfil/perfis/$pid#responsaveis", 'Convite cancelado.');
    }

    public function confirmTransfer(Request $request): Response
    {
        $account = $this->account($request);
        $pid = (int) $request->param('id');
        try {
            $this->profiles()->confirmTransfer($account, $pid, (int) $request->param('req'));
        } catch (HttpException $e) {
            if ($e->status !== 409) {
                throw $e;
            }
            return $this->back("/meu-perfil/perfis/$pid#responsaveis", $e->getMessage(), 'error');
        }
        return $this->back('/meu-perfil/perfis', 'Perfil transferido. Agora a lista é organizada pela própria pessoa.');
    }

    /* ------------------------------------------------------------ convite de perfil (destino) */

    public function requestShow(Request $request): Response
    {
        $token = (string) $request->param('token');
        $r = $this->profiles()->requestByToken($token);
        if ($r === null) {
            return $this->publicPage('profile/request', ['title' => 'Convite · A Lista', 'r' => null, 'noindex' => true], 410);
        }
        $account = $this->auth()->accountId();
        if ($account === null) {
            $this->c->get(Session::class)->set(AuthController::RETURN, '/perfil-convite/' . $token);
        }
        return $this->publicPage('profile/request', [
            'title' => 'Convite · A Lista', 'r' => $r, 'token' => $token, 'noindex' => true,
            'loggedIn' => $account !== null,
            'emailMatches' => $account !== null && $this->auth()->email() === $r['email'],
            'maskedEmail' => Email::mask((string) $r['email']),
            'myEmail' => $this->auth()->email(),
        ]);
    }

    public function requestAccept(Request $request): Response
    {
        $account = $this->account($request);
        $kind = $this->profiles()->accept($account, (string) $request->param('token'));
        return $kind === 'co_manager'
            ? $this->back('/meu-perfil/perfis', 'Pronto: agora você também é responsável por esse perfil.')
            : $this->back('/inicio', 'Aceite registrado. A transferência termina quando o responsável confirmar.');
    }

    /* ------------------------------------------------------------ sessões */

    public function sessions(Request $request): Response
    {
        $account = $this->account($request);
        return $this->page('profile/sessions', 'meu-perfil', ['title' => 'Aparelhos conectados', 'sessions' => $this->auth()->activeSessions($account)]);
    }

    public function revokeSession(Request $request): Response
    {
        $account = $this->account($request);
        $sid = (int) $request->param('sid');
        $own = (bool) $this->c->get(\App\Core\Database::class)->scalar('SELECT 1 FROM sessions WHERE id = ? AND account_id = ?', [$sid, $account]);
        if (!$own) {
            throw new HttpException(404, 'Sessão não encontrada.');
        }
        if ($sid === $this->auth()->sessionId()) {
            $this->auth()->logout();
            return Response::redirect('/');
        }
        $this->auth()->revoke($sid, 'user');
        return $this->back('/meu-perfil/sessoes', 'Aparelho desconectado.');
    }

    public function revokeAll(Request $request): Response
    {
        $account = $this->account($request);
        $n = $this->auth()->revokeAll($account, true);
        return $this->back('/meu-perfil/sessoes', $n > 0 ? 'Os outros aparelhos foram desconectados.' : 'Nenhum outro aparelho estava conectado.');
    }

    /* ------------------------------------------------------------ troca de e-mail (PRD 18.2) */

    public function emailForm(Request $request): Response
    {
        return $this->emailPage($request);
    }

    /** Cada passo mostra o próprio erro ao lado do campo e guarda o que foi digitado. */
    private function emailPage(Request $request, ?string $error = null, string $typed = ''): Response
    {
        $this->account($request);
        $change = $this->c->get(Session::class)->get('_email_change');
        $step = match (true) {
            is_array($change) && $this->auth()->recentlyReauthenticated(self::EMAIL_CHANGE_WINDOW) => 'confirm_new',
            $this->auth()->recentlyReauthenticated() => 'new',
            $this->pendingReauth() !== null => 'reauth_code',
            default => 'reauth',
        };
        $email = (string) $this->auth()->email();
        $newEmail = $change['email'] ?? null;
        return $this->page('profile/email', 'meu-perfil', [
            'title' => 'E-mail de acesso', 'step' => $step, 'email' => $email, 'newEmail' => $newEmail,
            'typed' => $typed, 'error' => $error,
            'wait' => $step === 'confirm_new' ? $this->codeWait((string) $newEmail, 'email_change') : $this->codeWait($email, 'reauth'),
        ], $error === null ? 200 : 422);
    }

    private function codeWait(string $email, string $purpose): int
    {
        return $this->c->get(AuthCodeService::class)->resendWait($email, $purpose);
    }

    /** Código "é você mesmo" já enviado e ainda dentro da validade. @return array{challenge_id:int,at:int}|null */
    private function pendingReauth(): ?array
    {
        $re = $this->c->get(Session::class)->get('_reauth');
        return is_array($re) && time() - (int) ($re['at'] ?? 0) < AuthCodeService::CODE_TTL ? $re : null;
    }

    private function sendReauth(Request $request, int $account, string $to): Response
    {
        $r = $this->c->get(AuthCodeService::class)->request((string) $this->auth()->email(), $request->ip, 'reauth', $account);
        if ($r['status'] !== 'sent') {
            return $this->back($to, $this->sendError($r), 'error');
        }
        $this->c->get(Session::class)->set('_reauth', ['challenge_id' => $r['challenge_id'], 'at' => time()]);
        return $this->back($to, 'Enviamos um código para ' . $this->auth()->email() . '.');
    }

    /** Confere o código "é você mesmo". Devolve a mensagem de erro, ou null se deu certo. */
    private function checkReauth(Request $request, int $account, int $challengeId): ?string
    {
        $r = $this->c->get(AuthCodeService::class)->verify($challengeId, (string) $request->input('code', ''), $request->ip, 'reauth');
        $ok = $r['status'] === 'ok' && $r['account_id'] === $account;
        if ($ok || in_array($r['status'], ['ok', 'expired', 'locked'], true)) {
            // Código gasto ou vencido: a tela volta para "Enviar código" em vez de insistir num campo que não serve mais.
            $this->c->get(Session::class)->forget('_reauth');
        }
        if ($ok) {
            $this->auth()->markReauthenticated();
        }
        return $ok ? null : $this->verifyError($r);
    }

    public function emailReauthSend(Request $request): Response
    {
        return $this->sendReauth($request, $this->account($request), '/meu-perfil/email');
    }

    public function emailReauthVerify(Request $request): Response
    {
        $account = $this->account($request);
        $re = $this->pendingReauth();
        if ($re === null) {
            return $this->back('/meu-perfil/email', 'O código venceu. Peça outro.', 'neutral');
        }
        $error = $this->checkReauth($request, $account, (int) $re['challenge_id']);
        return $error === null ? $this->back('/meu-perfil/email', 'Confirmado. Agora informe o novo e-mail.') : $this->emailPage($request, $error);
    }

    public function emailChangeSend(Request $request): Response
    {
        $account = $this->account($request);
        if (!$this->auth()->recentlyReauthenticated()) {
            return $this->back('/meu-perfil/email', 'Confirme que é você antes de trocar o e-mail.', 'error');
        }
        $new = Email::normalize((string) $request->input('email', ''));
        if ($new === null || $new === $this->auth()->email()) {
            return $this->emailPage($request, 'Digite um e-mail válido e diferente do atual.', (string) $request->input('email', ''));
        }
        if ($this->c->get(AccountService::class)->emailInUse($new, $account)) {
            return $this->emailPage($request, 'Esse e-mail já está em outra conta. Contas não são unidas automaticamente.', $new);
        }
        $r = $this->c->get(AuthCodeService::class)->request($new, $request->ip, 'email_change', $account);
        if ($r['status'] !== 'sent') {
            return $this->back('/meu-perfil/email', $this->sendError($r), 'error');
        }
        $this->c->get(Session::class)->set('_email_change', ['email' => $new, 'challenge_id' => $r['challenge_id']]);
        return $this->back('/meu-perfil/email', 'Enviamos um código para o novo e-mail.');
    }

    public function emailChangeVerify(Request $request): Response
    {
        $account = $this->account($request);
        $s = $this->c->get(Session::class);
        $ch = $s->get('_email_change');
        if (!is_array($ch) || !$this->auth()->recentlyReauthenticated(self::EMAIL_CHANGE_WINDOW)) {
            $s->forget('_email_change');
            return $this->back('/meu-perfil/email', 'Comece de novo a troca de e-mail.', 'error');
        }
        $r = $this->c->get(AuthCodeService::class)->verify((int) $ch['challenge_id'], (string) $request->input('code', ''), $request->ip, 'email_change');
        if ($r['status'] !== 'ok' || $r['account_id'] !== $account || $r['email'] !== $ch['email']) {
            if (in_array($r['status'], ['ok', 'expired', 'locked'], true)) {
                $s->forget('_email_change');
            }
            return $this->emailPage($request, $this->verifyError($r), (string) $ch['email']);
        }
        $this->c->get(AccountService::class)->applyEmailChange($account, $ch['email']);
        $s->forget('_email_change');
        $this->auth()->revokeAll($account, true, 'email_changed');
        $this->auth()->refresh();
        return $this->back('/meu-perfil', 'E-mail trocado. Os outros aparelhos foram desconectados.');
    }

    public function cancelEmailChange(Request $request): Response
    {
        $this->account($request);
        $s = $this->c->get(Session::class);
        $s->forget('_email_change');
        $s->forget('_reauth');
        return Response::redirect('/meu-perfil/email');
    }

    /* ------------------------------------------------------------ exportação e exclusão (PRD 20.3, CA-60, CA-63) */

    public function exportData(Request $request): Response
    {
        $account = $this->account($request);
        $data = $this->c->get(AccountDataService::class)->export($account);
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return new Response($json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="a-lista-meus-dados-' . gmdate('Y-m-d') . '.json"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function deleteForm(Request $request): Response
    {
        return $this->deletePage($request);
    }

    private function deletePage(Request $request, ?string $error = null): Response
    {
        $account = $this->account($request);
        $step = match (true) {
            $this->auth()->recentlyReauthenticated() => 'confirm',
            $this->pendingReauth() !== null => 'reauth_code',
            default => 'reauth',
        };
        return $this->page('profile/delete', 'meu-perfil', [
            'title' => 'Excluir conta', 'step' => $step,
            'blockers' => $this->c->get(AccountDataService::class)->blockerItems($account),
            'wait' => $this->codeWait((string) $this->auth()->email(), 'reauth'),
            'error' => $error,
        ], $error === null ? 200 : 422);
    }

    public function deleteReauthSend(Request $request): Response
    {
        return $this->sendReauth($request, $this->account($request), '/meu-perfil/excluir');
    }

    public function deleteReauthVerify(Request $request): Response
    {
        $account = $this->account($request);
        $re = $this->pendingReauth();
        if ($re === null) {
            return $this->back('/meu-perfil/excluir', 'O código venceu. Peça outro.', 'neutral');
        }
        $error = $this->checkReauth($request, $account, (int) $re['challenge_id']);
        return $error === null ? $this->back('/meu-perfil/excluir', 'Confirmado. Falta só o último passo.') : $this->deletePage($request, $error);
    }

    public function deleteAccount(Request $request): Response
    {
        $account = $this->account($request);
        if (!$this->auth()->recentlyReauthenticated()) {
            return $this->back('/meu-perfil/excluir', 'Confirme que é você antes de excluir a conta.', 'error');
        }
        if (mb_strtolower(trim((string) $request->input('confirm', ''))) !== 'excluir') {
            return $this->deletePage($request, 'Escreva a palavra EXCLUIR para confirmar.');
        }
        try {
            $this->c->get(AccountDataService::class)->delete($account);
        } catch (HttpException $e) {
            return $this->back('/meu-perfil/excluir', $e->getMessage(), 'error');
        }
        $this->auth()->logout();
        return Response::redirect('/entrar?conta=excluida');
    }

    /** Nome amigável do aparelho a partir do User-Agent (sem guardar nada além do texto truncado). */
    public static function deviceName(?string $ua): string
    {
        $ua = (string) $ua;
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Aparelho',
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => null,
        };
        return $browser ? "$browser no $os" : $os;
    }

    /* ------------------------------------------------------------ internos */

    private function profileUrl(int $account, int $pid): string
    {
        return $this->c->get(ProfilePolicy::class)->isOwnPersonal($account, $pid) ? '/meu-perfil' : "/meu-perfil/perfis/$pid";
    }

    private function sendError(array $r): string
    {
        return match ($r['status']) {
            'wait' => "Aguarde {$r['wait']} segundos para pedir outro código.",
            'throttled' => 'Muitos pedidos de código em pouco tempo. Aguarde alguns minutos.',
            'invalid' => 'Digite um e-mail válido.',
            default => 'Não conseguimos enviar o e-mail agora. Tente de novo em instantes.',
        };
    }

    private function verifyError(array $r): string
    {
        return match ($r['status']) {
            'incomplete' => 'O código tem 6 números. Confira no e-mail e digite todos.',
            'wrong' => 'Código incorreto. Você tem mais ' . $r['remaining'] . ($r['remaining'] === 1 ? ' tentativa.' : ' tentativas.'),
            'locked' => 'Muitas tentativas com este código. Peça outro.',
            'throttled' => 'Muitas tentativas nesta rede. Aguarde alguns minutos.',
            default => 'Este código expirou ou já foi usado. Peça outro.',
        };
    }
}
