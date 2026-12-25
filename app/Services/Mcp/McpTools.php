<?php
declare(strict_types=1);

namespace App\Services\Mcp;

use App\Core\Container;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Logger;
use App\Policies\ProfilePolicy;
use App\Projections\WishProjection;
use App\Repositories\WishRepository;
use App\Services\Import\ImportService;
use App\Services\ReservationService;
use App\Services\WishInput;
use App\Services\WishPresenter;
use App\Services\WishService;

/**
 * Ferramentas do MCP. Cada uma reaproveita os serviços e policies do app, então valem as mesmas regras da tela:
 * - lista do dono sai por WishProjection::forOwner e consultas sem reservas (o dono nunca sabe o que foi escolhido);
 * - lista de outra pessoa sai por forGiver (só "disponível / já escolhido / você reservou", nunca quem);
 * - autorreserva é recusada pela ReservationService; sem grupos informados, publica em todos os grupos da pessoa (padrão desde 19/12/2026).
 */
final class McpTools
{
    private const array OAUTH = [['type' => 'oauth2', 'scopes' => [OAuthServer::SCOPE]]];

    public function __construct(private Container $c, private string $appUrl)
    {
        $this->appUrl = rtrim($appUrl, '/');
    }

    /** Definições em ordem fixa (ajuda cache do cliente). @return list<array<string,mixed>> */
    public function definitions(): array
    {
        $id = static fn (string $d) => ['type' => 'integer', 'minimum' => 1, 'description' => $d];
        $tools = [
            [
                'name' => 'ver_minha_lista',
                'title' => 'Ver minha lista',
                'description' => 'Mostra os desejos da lista da pessoa conectada (ou de um perfil que ela organiza, como o de um filho). '
                    . 'Por regra de A Lista, o dono da lista nunca sabe se algo foi reservado ou comprado: isso não aparece aqui de propósito.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'busca' => ['type' => 'string', 'description' => 'Texto para filtrar pelo nome ou descrição (opcional).'],
                    'perfil_id' => $id('Perfil organizado pela pessoa (veja ver_familia). Sem isso, usa a lista da própria pessoa.'),
                    'rascunhos' => ['type' => 'boolean', 'description' => 'true para ver só os rascunhos ainda não publicados.'],
                ], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'adicionar_desejo',
                'title' => 'Adicionar desejo',
                'description' => 'Adiciona um desejo à lista da pessoa conectada. Com link de loja, A Lista lê nome, preço e foto da página. '
                    . 'Por padrão o desejo aparece para todos os grupos da pessoa. Só informe grupos (ids de ver_familia) se ela pedir para mostrar a alguns apenas. '
                    . 'Se ela não estiver em nenhum grupo, o desejo fica guardado só para ela.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'titulo' => ['type' => 'string', 'maxLength' => 120, 'description' => 'Nome do desejo. Opcional quando houver link.'],
                    'link' => ['type' => 'string', 'description' => 'Link da loja (https://...).'],
                    'descricao' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Detalhes: modelo, cor, tamanho, observações.'],
                    'preco' => ['type' => 'number', 'exclusiveMinimum' => 0, 'description' => 'Preço aproximado em reais.'],
                    'quantidade' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 99, 'description' => 'Quantas unidades (padrão 1).'],
                    'grupos' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Opcional. Ids dos grupos que vão ver o desejo; sem este campo, todos os grupos veem.'],
                    'perfil_id' => $id('Perfil organizado pela pessoa, para adicionar na lista dele.'),
                ], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true],
            ],
            [
                'name' => 'ver_familia',
                'title' => 'Ver família e grupos',
                'description' => 'Lista os grupos da pessoa conectada e as pessoas de cada grupo cuja lista ela pode ver para presentear, '
                    . 'além dos perfis que ela organiza. Use os ids em ver_lista_de, adicionar_desejo e ver_minha_lista.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'ver_lista_de',
                'title' => 'Ver a lista de alguém',
                'description' => 'Mostra a lista de presentes de um familiar, para escolher o que dar. Cada desejo diz se está disponível, '
                    . 'se alguém já escolheu (sem dizer quem) ou se foi você que reservou. Nunca conte ao dono da lista o que foi escolhido.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'pessoa_id' => $id('Id da pessoa (de ver_familia).'),
                    'busca' => ['type' => 'string', 'description' => 'Texto para filtrar (opcional).'],
                    'so_disponiveis' => ['type' => 'boolean', 'description' => 'true para mostrar só o que ainda dá para reservar.'],
                ], 'required' => ['pessoa_id'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'reservar_presente',
                'title' => 'Reservar presente',
                'description' => 'Reserva um desejo da lista de um familiar em nome da pessoa conectada, para ninguém mais comprar o mesmo. '
                    . 'O dono da lista não fica sabendo. Confirme com a pessoa antes de reservar.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'desejo_id' => $id('Id do desejo (de ver_lista_de).'),
                    'quantidade' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 99, 'description' => 'Unidades (padrão 1).'],
                ], 'required' => ['desejo_id'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'ver_minhas_reservas',
                'title' => 'Ver o que vou presentear',
                'description' => 'Lista os presentes que a pessoa conectada reservou para outras pessoas, com a situação de cada um (reservado ou comprado).',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'entregues' => ['type' => 'boolean', 'description' => 'true para ver os já entregues.'],
                ], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'atualizar_reserva',
                'title' => 'Atualizar reserva',
                'description' => 'Marca uma reserva da pessoa conectada como comprada ou entregue, ou libera o presente para outra pessoa escolher. '
                    . 'Liberar algo já comprado exige confirmar=true; pergunte antes.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'reserva_id' => $id('Id da reserva (de ver_minhas_reservas).'),
                    'acao' => ['type' => 'string', 'enum' => ['comprei', 'entreguei', 'liberar'], 'description' => 'O que aconteceu.'],
                    'confirmar' => ['type' => 'boolean', 'description' => 'Confirma liberar um presente já comprado.'],
                ], 'required' => ['reserva_id', 'acao'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
        ];
        foreach ($tools as &$t) {
            $t['securitySchemes'] = self::OAUTH;
            $t['_meta'] = ['securitySchemes' => self::OAUTH];
        }
        return $tools;
    }

    /**
     * Executa a ferramenta. Erros de regra viram resultado com isError (o assistente lê a mensagem).
     * @return array{content:list<array>,structuredContent?:array,isError?:bool}
     */
    public function call(string $name, array $args, int $accountId): array
    {
        try {
            $data = match ($name) {
                'ver_minha_lista' => $this->myList($accountId, $args),
                'adicionar_desejo' => $this->addWish($accountId, $args),
                'ver_familia' => $this->family($accountId),
                'ver_lista_de' => $this->listOf($accountId, $args),
                'reservar_presente' => $this->reserve($accountId, $args),
                'ver_minhas_reservas' => $this->myReservations($accountId, $args),
                'atualizar_reserva' => $this->updateReservation($accountId, $args),
                default => throw new McpError(-32602, 'Ferramenta desconhecida: ' . $name),
            };
        } catch (HttpException $e) {
            return ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true];
        } catch (\InvalidArgumentException $e) {
            return ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true];
        } catch (McpError $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Falha nossa: o assistente recebe um texto que dá para repassar, em vez de um erro mudo.
            $this->c->get(Logger::class)->error('Ferramenta do MCP falhou', ['tool' => $name, 'type' => $e::class, 'message' => mb_substr($e->getMessage(), 0, 300), 'at' => basename($e->getFile()) . ':' . $e->getLine()]);
            return ['content' => [['type' => 'text', 'text' => 'Algo deu errado em A Lista. Confira no app se a ação foi feita antes de tentar de novo.']], 'isError' => true];
        }
        return [
            'content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]],
            'structuredContent' => $data,
        ];
    }

    /* ------------------------------------------------------------ ferramentas */

    private function myList(int $account, array $a): array
    {
        $profile = $this->ownProfile($account, $a['perfil_id'] ?? null);
        $draft = (bool) ($a['rascunhos'] ?? false);
        $res = $this->c->get(WishRepository::class)->searchForOwner($profile, ['q' => self::str($a['busca'] ?? ''), 'status' => $draft ? 'draft' : 'active'], 100);
        $offers = $this->primaryOffers(array_map(static fn ($r) => (int) $r['id'], $res['items']));
        $items = [];
        foreach ($res['items'] as $row) {
            $p = WishProjection::forOwner($row);
            $items[] = array_filter([
                'id' => $p['id'],
                'titulo' => $p['title'],
                'descricao' => $p['description'],
                'variacao' => self::variant($p),
                'preco' => WishPresenter::price($row),
                'quantidade' => $p['quantity_requested'],
                'favorito' => $p['is_favorite'] ?: null,
                'rascunho' => $p['status'] === 'draft' ?: null,
                'link_loja' => $offers[$p['id']] ?? null,
                'abrir' => $this->url($p['status'] === 'draft' ? '/desejos/' . $p['id'] . '/editar' : '/desejos/' . $p['id']),
            ], static fn ($v) => $v !== null && $v !== '');
        }
        return [
            'lista_de' => (string) $this->c->get(Database::class)->scalar('SELECT display_name FROM profiles WHERE id = ?', [$profile]),
            'total' => $res['total'],
            'desejos' => $items,
            'observacao' => 'Por regra de A Lista, a lista do dono não mostra o que já foi reservado ou comprado.',
        ];
    }

    private function addWish(int $account, array $a): array
    {
        $profile = $this->ownProfile($account, $a['perfil_id'] ?? null);
        $wishes = $this->c->get(WishService::class);
        $link = WishInput::completeUrl(self::str($a['link'] ?? ''));
        $title = self::str($a['titulo'] ?? '');
        if ($link === '' && mb_strlen($title) < 2) {
            throw new \InvalidArgumentException('Diga o nome do desejo ou mande o link da loja.');
        }
        if ($link !== '' && !preg_match('#^https?://#i', $link)) {
            throw new \InvalidArgumentException('Não reconheci o link. Mande o endereço completo da página do produto, começando com https://');
        }
        $fields = array_filter([
            'title' => $title,
            'description' => self::str($a['descricao'] ?? ''),
            'quantity' => isset($a['quantidade']) ? max(1, min(99, (int) $a['quantidade'])) : null,
            'manual_price' => isset($a['preco']) && is_numeric($a['preco']) && (float) $a['preco'] > 0 ? number_format((float) $a['preco'], 2, ',', '') : null,
        ], static fn ($v) => $v !== null && $v !== '');

        if ($link !== '') {
            $job = $this->c->get(ImportService::class)->startUrl($account, $profile, $link, 'mcp|' . bin2hex(random_bytes(12)));
            $wishId = (int) $job['wish_id'];
            if ($fields !== []) {
                $wishes->saveDraft($account, $wishId, $fields);
            }
        } else {
            $wishId = $wishes->createDraft($account, $profile, $fields + ['type' => 'product'], array_keys($fields));
        }

        $groups = array_values(array_filter(array_map('intval', (array) ($a['grupos'] ?? [])), static fn ($g) => $g > 0));
        if (!isset($a['grupos'])) {
            // Padrão desde 19/12/2026: todos os grupos veem; a pessoa tira depois se quiser.
            $groups = array_map(static fn ($g) => (int) $g['id'], $wishes->shareableGroups($account, $profile));
        }
        $published = false;
        if ($groups !== []) {
            $input = WishService::inputFromRow($wishes->ownedWish($account, $wishId)) + ['groups' => $groups];
            $input['groups'] = $groups;
            $r = $wishes->save($account, $wishId, $input);
            if (!$r['ok']) {
                $msg = implode(' ', array_values($r['errors']));
                return $this->wishSummary($account, $wishId) + ['publicado' => false, 'aviso' => 'Ficou como rascunho: ' . $msg];
            }
            $published = true;
        }
        $out = $this->wishSummary($account, $wishId) + ['publicado' => $published];
        if (!$published) {
            $out['aviso'] = 'Ficou como rascunho privado porque a pessoa ainda não está em nenhum grupo (ou nenhum foi escolhido). Para a família ver, entre em um grupo ou informe os grupos.';
            $out['grupos_disponiveis'] = array_map(static fn ($g) => ['id' => (int) $g['id'], 'nome' => (string) $g['name']], $wishes->shareableGroups($account, $profile));
        }
        return $out;
    }

    private function wishSummary(int $account, int $wishId): array
    {
        $w = $this->c->get(WishService::class)->ownedWish($account, $wishId);
        $p = WishProjection::forOwner($w);
        return array_filter([
            'id' => $wishId,
            'titulo' => $p['title'],
            'descricao' => $p['description'],
            'variacao' => self::variant($p),
            'preco' => WishPresenter::price($w + $this->offerPriceCols($wishId)),
            'quantidade' => $p['quantity_requested'],
            'link_loja' => $w['source_url'] ?? null,
            'abrir' => $this->url($w['status'] === 'draft' ? '/desejos/' . $wishId . '/editar' : '/desejos/' . $wishId),
        ], static fn ($v) => $v !== null && $v !== '');
    }

    private function family(int $account): array
    {
        $db = $this->c->get(Database::class);
        $groups = $db->all(
            "SELECT g.id, g.name FROM memberships m JOIN family_groups g ON g.id = m.group_id AND g.status = 'active'
              WHERE m.account_id = ? AND m.status = 'approved' ORDER BY g.name",
            [$account],
        );
        $personal = (int) $db->scalar("SELECT id FROM profiles WHERE kind = 'personal' AND account_id = ?", [$account]);
        $out = [];
        foreach ($groups as $g) {
            $people = $db->all(
                "SELECT p.id, p.display_name, p.kind, p.birth_day, p.birth_month FROM group_profiles gp
                   JOIN profiles p ON p.id = gp.profile_id AND p.status = 'active'
                  WHERE gp.group_id = ? ORDER BY p.display_name",
                [(int) $g['id']],
            );
            $out[] = [
                'grupo_id' => (int) $g['id'],
                'grupo' => (string) $g['name'],
                'pessoas' => array_map(static fn ($p) => array_filter([
                    'id' => (int) $p['id'],
                    'nome' => (string) $p['display_name'],
                    'e_voce' => (int) $p['id'] === $personal ?: null,
                    'aniversario' => $p['birth_day'] !== null && $p['birth_month'] !== null ? sprintf('%02d/%02d', (int) $p['birth_day'], (int) $p['birth_month']) : null,
                ], static fn ($v) => $v !== null), $people),
            ];
        }
        $managed = $db->all(
            "SELECT p.id, p.display_name FROM profile_managers pm JOIN profiles p ON p.id = pm.profile_id AND p.status = 'active'
              WHERE pm.account_id = ? ORDER BY p.display_name",
            [$account],
        );
        return [
            'voce' => ['perfil_id' => $personal, 'nome' => (string) $db->scalar('SELECT display_name FROM accounts WHERE id = ?', [$account])],
            'grupos' => $out,
            'perfis_que_voce_organiza' => array_map(static fn ($p) => ['id' => (int) $p['id'], 'nome' => (string) $p['display_name']], $managed),
        ];
    }

    private function listOf(int $account, array $a): array
    {
        $profile = (int) ($a['pessoa_id'] ?? 0);
        $policy = $this->c->get(ProfilePolicy::class);
        if ($policy->isOwnPersonal($account, $profile)) {
            // Mesmo pedido explícito não revela reservas ao titular.
            return ['aviso' => 'Essa é a sua própria lista. Use ver_minha_lista: por regra de A Lista, você não vê o que foi escolhido para você.'];
        }
        if ($profile < 1 || !$policy->canViewAsGiver($account, $profile)) {
            throw new HttpException(404, 'Pessoa não encontrada entre os seus grupos. Use ver_familia para ver os ids.');
        }
        $f = ['q' => self::str($a['busca'] ?? '')];
        if (!empty($a['so_disponiveis'])) {
            $f['availability'] = 'available';
        }
        $rows = $this->c->get(WishRepository::class)->searchForGiver($profile, $account, $f);
        $offers = $this->primaryOffers(array_map(static fn ($r) => (int) $r['id'], $rows));
        $items = [];
        foreach ($rows as $row) {
            $p = WishProjection::forGiver($row);
            $items[] = array_filter([
                'id' => $p['id'],
                'titulo' => $p['title'],
                'descricao' => $p['description'],
                'variacao' => self::variant($p),
                'alternativas' => $p['alternatives'],
                'preco' => WishPresenter::price($row),
                'favorito' => $p['is_favorite'] ?: null,
                'situacao' => match ($p['state']) {
                    'mine' => 'você reservou',
                    'chosen' => 'já escolhido por alguém',
                    default => 'disponível',
                },
                'unidades_disponiveis' => $p['quantity_available'] > 1 ? $p['quantity_available'] : null,
                'link_loja' => $offers[$p['id']] ?? null,
                'abrir' => $this->url('/desejos/' . $p['id']),
            ], static fn ($v) => $v !== null && $v !== '');
        }
        return [
            'lista_de' => (string) $this->c->get(Database::class)->scalar('SELECT display_name FROM profiles WHERE id = ?', [$profile]),
            'desejos' => $items,
        ];
    }

    private function reserve(int $account, array $a): array
    {
        $wishId = (int) ($a['desejo_id'] ?? 0);
        $qty = (int) ($a['quantidade'] ?? 1);
        $r = $this->c->get(ReservationService::class)->reserve($account, $wishId, $qty, 'mcp|' . bin2hex(random_bytes(12)));
        $title = (string) $this->c->get(Database::class)->scalar(
            'SELECT s.title FROM reservation_snapshots s WHERE s.reservation_id = ?',
            [$r['reservations'][0] ?? 0],
        );
        return [
            'reservado' => true,
            'titulo' => $title,
            'unidades' => count($r['reservations']),
            'reservas' => $r['reservations'],
            'aviso' => 'Pronto. Ninguém mais vai escolher este presente, e o dono da lista não fica sabendo.',
            'abrir' => $this->url('/vou-presentear'),
        ];
    }

    private function myReservations(int $account, array $a): array
    {
        $rows = $this->c->get(ReservationService::class)->mine($account, (bool) ($a['entregues'] ?? false));
        return ['reservas' => array_map(fn ($r) => array_filter([
            'reserva_id' => (int) $r['id'],
            'titulo' => (string) $r['title'],
            'variacao' => $r['variant'],
            'para' => (string) $r['recipient_name'],
            'situacao' => match ((string) $r['status']) { 'purchased' => 'comprado', 'delivered' => 'entregue', default => 'reservado' },
            'reservado_em' => substr((string) $r['created_at'], 0, 10),
            'desejo_ainda_visivel' => (bool) $r['has_access'],
            'abrir' => $r['has_access'] ? $this->url('/desejos/' . (int) $r['wish_id']) : null,
        ], static fn ($v) => $v !== null && $v !== ''), $rows)];
    }

    private function updateReservation(int $account, array $a): array
    {
        $to = match ((string) ($a['acao'] ?? '')) {
            'comprei' => 'purchased',
            'entreguei' => 'delivered',
            'liberar' => 'released',
            default => throw new \InvalidArgumentException('Ação deve ser comprei, entreguei ou liberar.'),
        };
        $r = $this->c->get(ReservationService::class)->transition($account, (int) ($a['reserva_id'] ?? 0), $to, (bool) ($a['confirmar'] ?? false));
        return [
            'ok' => true,
            'situacao' => match ($r['status']) { 'purchased' => 'comprado', 'delivered' => 'entregue', 'released' => 'liberado para outra pessoa', default => 'reservado' },
        ];
    }

    /* ------------------------------------------------------------ apoio */

    /** Perfil da própria pessoa ou que ela organiza (visão de dono). */
    private function ownProfile(int $account, mixed $profileId): int
    {
        $db = $this->c->get(Database::class);
        if ($profileId === null || (int) $profileId < 1) {
            return (int) $db->scalar("SELECT id FROM profiles WHERE kind = 'personal' AND account_id = ?", [$account]);
        }
        if (!$this->c->get(ProfilePolicy::class)->canManage($account, (int) $profileId)) {
            throw new HttpException(403, 'Você não organiza a lista desse perfil.');
        }
        return (int) $profileId;
    }

    /** @param list<int> $ids @return array<int,string> link da oferta principal (dado público de loja) */
    private function primaryOffers(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->c->get(Database::class)->all(
            'SELECT wish_id, url FROM offers WHERE is_primary = 1 AND wish_id IN (' . implode(',', array_map('intval', $ids)) . ')',
        );
        return array_column($rows, 'url', 'wish_id');
    }

    private function offerPriceCols(int $wishId): array
    {
        $o = $this->c->get(Database::class)->one(
            'SELECT price_cents AS offer_price_cents, currency AS offer_currency, price_kind AS offer_price_kind FROM offers WHERE wish_id = ? AND is_primary = 1 LIMIT 1',
            [$wishId],
        );
        return $o ?? [];
    }

    private static function variant(array $p): ?string
    {
        $v = implode(' · ', array_filter([$p['variant_model'] ?? null, $p['variant_color'] ?? null, $p['variant_size'] ?? null]));
        return $v === '' ? null : $v;
    }

    private static function str(mixed $v): string
    {
        return is_scalar($v) ? trim((string) $v) : '';
    }

    private function url(string $path): string
    {
        return $this->appUrl . $path;
    }
}
