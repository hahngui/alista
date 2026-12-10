<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Secrets;

/**
 * Provocações pelo WhatsApp: mensagens prontas com um link que gera prévia (Open Graph).
 *
 * Dois lados, e nenhum deles toca em reservas (PRD 3.1):
 *  - Dono da lista: manda um desejo ou a lista inteira ("já escolhi meu presente", "tô só esperando você comprar").
 *    O link /p/{token} é assinado por HMAC (sem tabela) e mostra só o que o dono escolheu mandar:
 *    nome do perfil, título e foto. Deixa de funcionar quando o desejo sai da lista ou deixa de estar compartilhado.
 *  - Quem presenteia: manda "já escolhi seu presente" com o link genérico /surpresa, que não diz o quê nem de qual lista.
 */
final class TeaseService
{
    /** Frases do dono para um desejo. */
    public const array WISH_PHRASES = [
        'Já escolhi meu presente 🎁 Olha só:',
        'Tô só esperando você comprar 👀',
        'Fica a dica 😉',
        'Se alguém perguntar, é isso aqui que eu quero 🥰',
    ];

    /** Frases do dono para a lista inteira. */
    public const array LIST_PHRASES = [
        'Já escolhi meus presentes 🎁 Tá tudo aqui:',
        'Tô só esperando vocês comprarem 👀',
        'Minha lista tá pronta. Agora não tem desculpa pra errar o presente 😄',
    ];

    /** Frases de quem presenteia. %s = nome de quem vai ganhar. */
    public const array GIVER_PHRASES = [
        'Já escolhi seu presente, %s 🤫',
        'Seu presente já tá garantido, %s 😏',
        'Nem adianta perguntar, %s: é surpresa 🎁',
    ];

    private const int MAC_CHARS = 16;

    public function __construct(private Database $db, private Secrets $secrets, private Config $config)
    {
    }

    /** Token público de um desejo (d) ou da lista de um perfil (l). */
    public function token(string $kind, int $id): string
    {
        return $kind . $id . '-' . $this->mac($kind, $id);
    }

    /** @return array{0:string,1:int}|null [tipo, id] se o token for válido. */
    public function parse(string $token): ?array
    {
        if (!preg_match('/^([dl])(\d{1,18})-([A-Za-z0-9_-]{' . self::MAC_CHARS . '})$/', $token, $m)) {
            return null;
        }
        $id = (int) $m[2];
        return hash_equals($this->mac($m[1], $id), $m[3]) ? [$m[1], $id] : null;
    }

    public function url(string $path): string
    {
        return rtrim((string) $this->config->get('app.url', ''), '/') . $path;
    }

    /** Link do WhatsApp com a mensagem pronta (a pessoa escolhe o contato no próprio WhatsApp). */
    public static function whatsapp(string $text): string
    {
        return 'https://wa.me/?text=' . rawurlencode($text);
    }

    /**
     * Opções do botão para um desejo do dono. Vazio quando o desejo não está compartilhado:
     * quem recebesse o link não conseguiria ver na A Lista.
     * @return list<array{label:string,href:string}>
     */
    public function wishOptions(int $wishId): array
    {
        if ($this->publicWish($wishId) === null) {
            return [];
        }
        $link = $this->url('/p/' . $this->token('d', $wishId));
        return array_map(static fn (string $p) => ['label' => $p, 'href' => self::whatsapp($p . "\n" . $link)], self::WISH_PHRASES);
    }

    /** @return list<array{label:string,href:string}> */
    public function listOptions(int $profileId): array
    {
        if ($this->sharedCount($profileId) === 0) {
            return [];
        }
        $link = $this->url('/p/' . $this->token('l', $profileId));
        return array_map(static fn (string $p) => ['label' => $p, 'href' => self::whatsapp($p . "\n" . $link)], self::LIST_PHRASES);
    }

    /** @return list<array{label:string,href:string}> */
    public function giverOptions(string $recipientName): array
    {
        $first = self::firstName($recipientName);
        $link = $this->url('/surpresa');
        return array_map(static function (string $p) use ($first, $link) {
            $text = sprintf($p, $first);
            return ['label' => $text, 'href' => self::whatsapp($text . "\n" . $link)];
        }, self::GIVER_PHRASES);
    }

    /**
     * Dados públicos de um desejo: só conteúdo que o dono escolheu mandar. Nada de reserva, preço ou loja.
     * @return array{id:int,title:string,profile_id:int,profile_name:string,media_id:?int}|null
     */
    public function publicWish(int $wishId): ?array
    {
        $row = $this->db->one(
            "SELECT w.id, w.title, w.profile_id, w.main_media_id, p.display_name
               FROM wishes w JOIN profiles p ON p.id = w.profile_id AND p.status = 'active'
              WHERE w.id = ? AND w.status = 'active' AND " . self::SHARED,
            [$wishId],
        );
        if ($row === null) {
            return null;
        }
        return [
            'id' => (int) $row['id'], 'title' => (string) $row['title'], 'profile_id' => (int) $row['profile_id'],
            'profile_name' => (string) $row['display_name'], 'media_id' => $this->mediaOf((int) $row['id'], $row['main_media_id']),
        ];
    }

    /**
     * Lista pública de um perfil: nome e até $limit desejos compartilhados, na ordem do dono.
     * @return array{profile_id:int,profile_name:string,total:int,items:list<array{token:string,title:string,has_image:bool}>}|null
     */
    public function publicList(int $profileId, int $limit = 6): ?array
    {
        $name = $this->db->scalar("SELECT display_name FROM profiles WHERE id = ? AND status = 'active'", [$profileId]);
        $total = $this->sharedCount($profileId);
        if ($name === null || $total === 0) {
            return null;
        }
        $rows = $this->db->all(
            "SELECT w.id, w.title, w.main_media_id FROM wishes w
              WHERE w.profile_id = ? AND w.status = 'active' AND " . self::SHARED . '
              ORDER BY w.is_favorite DESC, w.sort_position IS NULL, w.sort_position, w.created_at DESC, w.id DESC
              LIMIT ' . max(1, $limit),
            [$profileId],
        );
        $items = [];
        foreach ($rows as $r) {
            $items[] = [
                'token' => $this->token('d', (int) $r['id']), 'title' => (string) $r['title'],
                'has_image' => $this->mediaOf((int) $r['id'], $r['main_media_id']) !== null,
            ];
        }
        return ['profile_id' => $profileId, 'profile_name' => (string) $name, 'total' => $total, 'items' => $items];
    }

    /** Desejo com foto que representa a lista na prévia (o primeiro, na ordem do dono). */
    public function listCoverWish(int $profileId): ?int
    {
        $rows = $this->db->all(
            "SELECT w.id, w.main_media_id FROM wishes w
              WHERE w.profile_id = ? AND w.status = 'active' AND " . self::SHARED . '
              ORDER BY w.is_favorite DESC, w.sort_position IS NULL, w.sort_position, w.created_at DESC, w.id DESC LIMIT 20',
            [$profileId],
        );
        foreach ($rows as $r) {
            if ($this->mediaOf((int) $r['id'], $r['main_media_id']) !== null) {
                return (int) $r['id'];
            }
        }
        return null;
    }

    public static function firstName(string $name): string
    {
        $name = trim($name);
        return $name === '' ? '' : (string) preg_split('/\s+/u', $name)[0];
    }

    /** Compartilhado com ao menos um grupo ativo (mesma regra da visão de quem presenteia). */
    private const string SHARED = "EXISTS (SELECT 1 FROM wish_shares s JOIN family_groups g ON g.id = s.group_id AND g.status = 'active' WHERE s.wish_id = w.id)";

    private function sharedCount(int $profileId): int
    {
        return (int) $this->db->scalar(
            "SELECT COUNT(*) FROM wishes w WHERE w.profile_id = ? AND w.status = 'active' AND " . self::SHARED,
            [$profileId],
        );
    }

    /** Imagem principal ativa do desejo (ou a primeira da galeria). */
    private function mediaOf(int $wishId, mixed $mainId): ?int
    {
        $id = $this->db->scalar(
            "SELECT id FROM media WHERE wish_id = ? AND deleted_at IS NULL AND role IN ('main','gallery')
              ORDER BY id = ? DESC, role = 'main' DESC, position, id LIMIT 1",
            [$wishId, (int) ($mainId ?? 0)],
        );
        return $id === null ? null : (int) $id;
    }

    private function mac(string $kind, int $id): string
    {
        $raw = $this->secrets->mac('provocacao', $kind . ':' . $id);
        return substr(rtrim(strtr(base64_encode($raw), '+/', '-_'), '='), 0, self::MAC_CHARS);
    }
}
