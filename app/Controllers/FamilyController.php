<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Policies\GroupPolicy;
use App\Policies\ProfilePolicy;
use App\Services\GroupService;
use App\Services\ProfileService;

/** Área Família (PRD 4.1, 4.2 "Grupo"): grupos, participantes, convites, aprovação e administração. */
final class FamilyController extends Controller
{
    private function groups(): GroupService
    {
        return $this->c->get(GroupService::class);
    }

    private function gid(Request $request): int
    {
        return (int) $request->param('id');
    }

    public function index(Request $request): Response
    {
        $account = $this->account($request);
        $groups = $this->groups()->groupsFor($account);
        return $this->page('family/index', 'familia', [
            'title' => 'Família',
            'approved' => array_values(array_filter($groups, static fn ($g) => $g['status'] === 'approved')),
            'pending' => array_values(array_filter($groups, static fn ($g) => $g['status'] === 'pending')),
            'managed' => array_values(array_filter($this->c->get(ProfileService::class)->managedBy($account), static fn ($p) => $p['kind'] === 'managed')),
            'people' => $this->c->get(\App\Policies\ProfilePolicy::class)->giftableProfiles($account),
        ]);
    }

    public function createForm(Request $request): Response
    {
        $this->account($request);
        return $this->page('family/create', 'familia', ['title' => 'Novo grupo']);
    }

    public function create(Request $request): Response
    {
        $account = $this->account($request);
        try {
            $id = $this->groups()->create($account, (string) $request->input('name', ''));
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->page('family/create', 'familia', ['title' => 'Novo grupo', 'name' => $request->input('name'), 'error' => $e->getMessage()], 422);
        }
        // O passo seguinte é sempre convidar: o link já vem pronto para mandar.
        $this->rememberInvite($id, $this->groups()->createInvitation($account, $id)['token']);
        return $this->back("/familia/grupos/$id", 'Grupo criado. Mande o convite para a família.');
    }

    public function show(Request $request): Response
    {
        $account = $this->account($request);
        $id = $this->gid($request);
        $policy = $this->c->get(GroupPolicy::class);
        $role = $policy->role($account, $id);
        if ($role === null) {
            // Sem participação aprovada: nenhum conteúdo do grupo (CA-01).
            throw new HttpException(404, 'Grupo não encontrado.');
        }
        $groups = $this->groups();
        $isAdmin = in_array($role, ['owner', 'admin'], true);
        $session = $this->c->get(Session::class);
        $newLink = $session->get('_new_invite');
        $session->forget('_new_invite');
        $inGroup = array_column($groups->managedProfiles($id), 'id');
        $mine = array_values(array_filter(
            $this->c->get(ProfileService::class)->managedBy($account),
            static fn ($p) => $p['kind'] === 'managed' && !in_array($p['id'], $inGroup, false),
        ));
        $group = $groups->group($id);
        return $this->page('family/group', 'familia', [
            'title' => $group['name'],
            'joined' => !empty($request->query['entrou']),
            'exchanges' => $this->c->get(\App\Services\ExchangeService::class)->forGroup($account, $id),
            'group' => $group,
            'role' => $role,
            'isAdmin' => $isAdmin,
            'occasions' => $this->c->get(\App\Services\OccasionService::class)->forGroup($account, $id),
            'accountId' => $account,
            'members' => $groups->members($id),
            'managedInGroup' => $groups->managedProfiles($id),
            'myManagedNotInGroup' => $mine,
            'myManagedIds' => array_map('intval', array_column(array_filter($this->c->get(ProfileService::class)->managedBy($account), static fn ($p) => $p['kind'] === 'managed'), 'id')),
            'pendingRequests' => $isAdmin ? $groups->pendingRequests($account, $id) : [],
            'invitations' => $isAdmin ? $groups->activeInvitations($account, $id) : [],
            'newLink' => is_array($newLink) && (int) $newLink['group'] === $id ? $newLink['url'] : null,
            'appUrl' => rtrim((string) $this->c->get(\App\Core\Config::class)->get('app.url', ''), '/'),
        ]);
    }

    public function invite(Request $request): Response
    {
        $account = $this->account($request);
        $id = $this->gid($request);
        $email = trim((string) $request->input('email', ''));
        try {
            $r = $this->groups()->createInvitation($account, $id, $email === '' ? null : $email);
        } catch (HttpException $e) {
            if (!in_array($e->status, [422, 429], true)) {
                throw $e;
            }
            return $this->back("/familia/grupos/$id#convidar", $e->getMessage(), 'error');
        }
        $this->rememberInvite($id, $r['token']);
        $msg = match ($r['emailed']) {
            true => 'Convite enviado por e-mail. O link também está abaixo para copiar.',
            false => 'Não conseguimos enviar o e-mail agora. Copie o link abaixo e envie você mesmo.',
            default => 'Link de convite criado. Copie e compartilhe.',
        };
        return $this->back("/familia/grupos/$id#convidar", $msg, $r['emailed'] === false ? 'error' : 'success');
    }

    /** O link inteiro só existe agora (o banco guarda o hash): fica na sessão para aparecer na próxima tela. */
    private function rememberInvite(int $groupId, string $token): void
    {
        $url = rtrim((string) $this->c->get(\App\Core\Config::class)->get('app.url', ''), '/') . '/convite/' . $token;
        $this->c->get(Session::class)->set('_new_invite', ['group' => $groupId, 'url' => $url]);
    }

    /** Ação que outra pessoa (ou um segundo toque) já resolveu volta ao grupo com a explicação, não a uma página de erro. */
    private function act(int $groupId, callable $do, string $done, string $anchor = ''): Response
    {
        try {
            $do();
        } catch (HttpException $e) {
            if ($e->status !== 409) {
                throw $e;
            }
            return $this->back("/familia/grupos/$groupId$anchor", $e->getMessage(), 'neutral');
        }
        return $this->back("/familia/grupos/$groupId$anchor", $done);
    }

    public function revokeInvite(Request $request): Response
    {
        $account = $this->account($request);
        $id = $this->gid($request);
        $this->groups()->revokeInvitation($account, $id, (int) $request->param('inv'));
        return $this->back("/familia/grupos/$id#convidar", 'Convite cancelado. O link deixou de funcionar.');
    }

    public function approve(Request $request): Response
    {
        $account = $this->account($request);
        $id = $this->gid($request);
        $this->assertInGroup((int) $request->param('m'), $id);
        return $this->act($id, fn () => $this->groups()->approve($account, (int) $request->param('m')), 'Entrada aprovada.');
    }

    public function decline(Request $request): Response
    {
        $account = $this->account($request);
        $id = $this->gid($request);
        $this->assertInGroup((int) $request->param('m'), $id);
        return $this->act($id, fn () => $this->groups()->decline($account, (int) $request->param('m')), 'Pedido recusado.');
    }

    public function remove(Request $request): Response
    {
        $account = $this->account($request);
        $id = $this->gid($request);
        $this->assertInGroup((int) $request->param('m'), $id);
        return $this->act($id, fn () => $this->groups()->remove($account, (int) $request->param('m')), 'A pessoa saiu do grupo.', '#membros');
    }

    public function role(Request $request): Response
    {
        $account = $this->account($request);
        $id = $this->gid($request);
        $this->assertInGroup((int) $request->param('m'), $id);
        $role = (string) $request->input('role', '');
        return $this->act($id, fn () => $this->groups()->setRole($account, (int) $request->param('m'), $role), $role === 'admin' ? 'Agora essa pessoa administra o grupo.' : 'Essa pessoa não administra mais o grupo.', '#membros');
    }

    public function transfer(Request $request): Response
    {
        $account = $this->account($request);
        $id = $this->gid($request);
        $this->assertInGroup((int) $request->param('m'), $id);
        return $this->act($id, fn () => $this->groups()->transferOwnership($account, (int) $request->param('m')), 'Pronto. O grupo tem uma nova pessoa responsável, e você continua ajudando a administrar.', '#membros');
    }

    public function rename(Request $request): Response
    {
        $account = $this->account($request);
        $id = $this->gid($request);
        try {
            $this->groups()->rename($account, $id, (string) $request->input('name', ''));
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->back("/familia/grupos/$id#administrar", $e->getMessage(), 'error');
        }
        return $this->back("/familia/grupos/$id", 'Nome do grupo atualizado.');
    }

    public function leave(Request $request): Response
    {
        $account = $this->account($request);
        $id = $this->gid($request);
        try {
            $this->groups()->leave($account, $id);
        } catch (HttpException $e) {
            if ($e->status !== 409) {
                throw $e;
            }
            return $this->back("/familia/grupos/$id#sair", $e->getMessage(), 'error');
        }
        return $this->back('/familia', 'Você saiu do grupo.');
    }

    public function close(Request $request): Response
    {
        $account = $this->account($request);
        $id = $this->gid($request);
        // Maiúsculas, acentos e espaços a mais não importam: o que vale é a pessoa ter escrito o nome.
        if (self::plain((string) $request->input('confirm_name', '')) !== self::plain((string) $this->groups()->group($id)['name'])) {
            return $this->back("/familia/grupos/$id#sair", 'O nome digitado não é o deste grupo. Nada foi encerrado.', 'error');
        }
        $this->groups()->close($account, $id);
        return $this->back('/familia', 'Grupo encerrado. Convites, acessos e compartilhamentos dele foram retirados.');
    }

    public function addProfile(Request $request): Response
    {
        $account = $this->account($request);
        $id = $this->gid($request);
        $this->groups()->addManagedProfile($account, $id, (int) $request->input('profile_id', 0));
        return $this->back(self::safeReturn($request->input('volta'), "/familia/grupos/$id#administrados"), 'Perfil incluído. O grupo já vê os desejos dele.');
    }

    public function removeProfile(Request $request): Response
    {
        $account = $this->account($request);
        $id = $this->gid($request);
        $this->groups()->removeManagedProfile($account, $id, (int) $request->param('p'));
        return $this->back(self::safeReturn($request->input('volta'), "/familia/grupos/$id#administrados"), 'Perfil retirado do grupo.');
    }

    /** Perfil de um familiar (PRD 4.2 "Perfil"): preferências autorizadas e responsáveis do administrado. */
    public function profile(Request $request): Response
    {
        $account = $this->account($request);
        $pid = (int) $request->param('id');
        $profiles = $this->c->get(ProfileService::class);
        $policy = $this->c->get(ProfilePolicy::class);
        if ($policy->isOwnPersonal($account, $pid)) {
            return Response::redirect('/meu-perfil');
        }
        $prefs = $profiles->preferencesFor($account, $pid);
        if ($prefs === null) {
            throw new HttpException(404, 'Perfil não encontrado.');
        }
        $p = $profiles->profile($pid);
        // Lista para quem presenteia (E2/E3): só disponibilidade reduzida, nunca quem escolheu.
        $wishes = null;
        $wishFilters = \App\Controllers\MyListController::filters($request);
        if ($policy->canViewAsGiver($account, $pid)) {
            $rows = $this->c->get(\App\Repositories\WishRepository::class)->searchForGiver($pid, $account, $wishFilters);
            $wishes = array_map([\App\Services\WishPresenter::class, 'giverCard'], $rows);
        }
        return $this->page('family/profile', 'familia', [
            'title' => $p['display_name'],
            'wishes' => $wishes,
            'wishFilters' => $wishFilters,
            'profile' => $p,
            'prefs' => $prefs,
            'managers' => $p['kind'] === 'managed' ? $profiles->managers($pid) : [],
            'canManage' => $policy->canManage($account, $pid),
        ]);
    }

    private static function plain(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        if (class_exists(\Normalizer::class)) {
            $name = preg_replace('/\p{Mn}+/u', '', \Normalizer::normalize($name, \Normalizer::FORM_D) ?: $name) ?? $name;
        }
        return mb_strtolower($name);
    }

    private function assertInGroup(int $membershipId, int $groupId): void
    {
        $g = $this->c->get(\App\Core\Database::class)->scalar('SELECT group_id FROM memberships WHERE id = ?', [$membershipId]);
        if ((int) $g !== $groupId) {
            throw new HttpException(404, 'Participação não encontrada.');
        }
    }
}
