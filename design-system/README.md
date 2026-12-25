A Lista é o app de desejos e presentes: cada pessoa monta sua lista, compartilha com quem ama, e quem presenteia combina a escolha sem estragar a surpresa. A identidade é a **Direção 02 — Afeto**: calor humano, plano e simples, sem estética sazonal, infantil ou de luxo.

Assinatura: **Desejos compartilhados. Surpresas preservadas.** (opcional). Descritor: **Seu app de desejos e presentes.** Domínio: alista.com.br.

## Princípios

1. **A surpresa é protegida.** Quem recebe nunca descobre o que já foi escolhido. Isso vale para texto, ícone, ordem, contagem e cor.
2. **Clareza antes de metáfora.** O texto diz o que acontece.
3. **Coral expressa, ameixa estrutura.** O coral dá o calor; a ameixa dá leitura e hierarquia.
4. **Linhas contínuas, curvas e cantos arredondados.** Nada pontiagudo, nada de brilho.

## Conteúdo e voz

- Português do Brasil, frases curtas, tom próximo e gentil. Fale com a pessoa como “você”; quando a pessoa fala com o app, use a primeira pessoa (“Minha lista”, “Vou dar esse!”).
- Caixa de frase em títulos e botões (“Sua lista começa aqui.”). Caixa alta só no estilo `eyebrow`.
- Use as frases do produto como referência: “Adicione um desejo”, “Novo desejo”, “Vou dar esse!”, “Já foi escolhido”, “Reservado por você”, “As escolhas não aparecem para Marina.”, “Boas ideias para dar e ganhar.”
- Mensagens de erro dizem o que fazer (“Cole um link completo, começando com https://”). Confirmações explicam a consequência para as outras pessoas.
- Não prometa o que o produto não garante: A Lista não vende nem processa compras, e nunca diga que não haverá presentes repetidos.
- Sem emoji em interface. Sem luxo como sinônimo de afeto.
- Convites e peças públicas nunca mostram desejos, nomes de quem reservou ou dados privados. Exemplos (Marina, Família Oliveira) são fictícios.

## Privacidade de reservas

Esta é a regra que define o produto. Aplique em toda tela nova.

| Quem vê | O que aparece | Componente |
|---|---|---|
| Dono da lista | Nenhum indicador de reserva ou compra: sem selo, contagem, avatar ou mudança de ordem | WishCard `role: owner` (“Ver detalhes ›”) |
| Familiar autorizado | “Já foi escolhido”, neutro, sem identidade de quem reservou | WishCard `role: giver`, `state: chosen` |
| Quem reservou | “Reservado por você” e, no futuro, “Já comprei” | WishCard `role: giver`, `state: mine` + Checkbox |

- Os estados são garantidos pelo backend e pela autorização. O WishCard ignora `state` quando `role` é `owner`, mas isso é a segunda barreira: dados de reserva não devem nem sair do servidor para o dono (veja `php/exemplo.php`).
- Favorito é pessoal (FavoriteButton) e nunca significa reserva.
- Reservar e cancelar reserva passam por Dialog, que explica o que os outros vão ver.

## Cor

- Fundo de tela `background` (creme); cartões, campos, diálogos e barras em `surface`.
- Títulos e estrutura em `brand-plum`; texto corrido em `text`; texto auxiliar em `text-secondary`.
- Ação principal: fundo `brand-action` com texto `surface` (5,66:1), hover em `brand-action-hover`. **Nunca** texto branco sobre `brand-coral` (3,42:1) nem coral como cor de texto pequeno.
- `brand-coral` é para o símbolo, o grafismo e ilustrações. `brand-blush` é apoio: avatar, passo numerado, “Reservado por você”, faixa do grafismo.
- Estados de reserva em `state-neutral` e `brand-blush` com texto `brand-plum`.
- Feedback em `success`, `warning`, `error` sobre os fundos `success-soft`, `warning-soft`, `error-soft`, sempre com ícone e palavra; nunca só a cor.
- `dark-surface` recebe toasts, marca negativa e peças escuras; `overlay` é o véu dos diálogos.
- Adições do DS que não estão no kit: `brand-action-hover`, os três `*-soft` e `overlay`. Todas passam 4,5:1 com o texto indicado na nota.
- Não aplique degradês nem sombras coloridas.

## Tipografia

- Família única: **Inter**, variável com eixo óptico, servida pelos arquivos em `fonts/` (latin e latin-ext, pesos 100–900, licença SIL OFL 1.1 em `licenses/`). Títulos usam o corte Display pelo eixo óptico (`opsz` 32) via `font-display`; interface e texto em `font-sans`. Pesos usados: 400, 500, 600 e 700.
- Escala: `display` 48/52, `h1` 36/42, `h2` 28/34, `h3` 22/28, `body` 16/24, `body-strong` 16/24 peso 600, `small` 14/20, `caption` 12/16, `button` 16/20 peso 600, `eyebrow` 12/16 peso 700 em caixa alta com 0,12em.
- Títulos em peso 700 (`h3` em 600) com tracking negativo e cor `brand-plum`; a landing usa títulos maiores, com entrelinha 1.
- Texto nunca truncado à força: deixe quebrar linha.

## Espaço, forma e layout

- Grade de 4 px (`space-4` a `space-64`). Margem lateral móvel `space-20`; intervalo entre cartões `space-12`–`space-16`; padding de painéis e diálogos `space-24`.
- Raios: `radius-control` (12 px) para botões, campos, estados, alertas e toasts; `radius-card` (20 px) para cartões, painéis e diálogos; `radius-pill` para chips, botões de ícone e interruptor; `radius-small` para peças internas.
- Bordas finas em `border`, sem sombras na interface. A elevação de diálogos vem do véu `overlay`.
- Controles entre 48 e 56 px de altura (`touch-target`, `control-height-lg`).

## Estados e interação

- Foco de teclado sempre visível: anel de 3 px (`focus-ring-width`) em `brand-plum`, afastado 3 px. Funciona sobre `background` (10,56:1) e `surface` (11,37:1).
- Rótulos de campo permanentes; placeholder só como exemplo; “(opcional)” no que não é obrigatório.
- Todo campo formatado usa máscara (`mask` no TextField): moeda R$ 0.000,00 (formata ao sair do campo; 300 é R$ 300,00), data, hora, telefone com +55 editável e 8 ou 9 dígitos, CEP, CPF/CNPJ (inclusive CNPJ alfanumérico) e cartão.
- Animações discretas: `duration-fast` (150 ms) para controles, `duration-normal` (220 ms) para toasts, interruptor e troca de estado. Tudo para com `prefers-reduced-motion`.

## Iconografia e ilustração

- Ícones de linha **Lucide 0.460.0** (licença ISC em `licenses/`): grade de 24 px (`icon-size`), traço de 2 px, pontas e junções arredondadas, cor herdada do texto. O conjunto em uso está no componente Icon; o kit original não trazia biblioteca de ícones, e o Lucide segue exatamente a especificação dele.
- Ilustrações de produto do kit (`produto-fone`, `produto-livro`, `produto-caneca`) e `produto-presente`: linha em `brand-plum` com traço 2,2 dentro do quadro `brand-cream` de 76 px.
- Sem emoji, mascotes ou figuras de pessoas desenhadas.

## Marca

- Use o componente Logo (SVG exatos do kit embutidos) ou os arquivos em `assets/Marca` e `assets/Simbolo`. Padrão: `logo_horizontal_cor`; sobre `brand-plum` ou `dark-surface`, as versões negativas. Largura mínima 138 px (digital) ou 35 mm (impresso).
- Área de proteção: 20% da altura do símbolo em todos os lados.
- Símbolo sozinho a partir de 48 px; de 24 a 32 px use `simbolo_micro`; favicon tem arquivo próprio.
- Não esticar, inclinar, recolorir, aplicar sombra ou degradê, nem colocar sobre áreas movimentadas de fotos. Sobre foto, use uma faixa sólida creme ou ameixa.
- PDFs vetoriais, PNGs em vários tamanhos, ícones de app, peças de redes sociais (PNG e SVG editável) e o manual completo estão nos grupos de Assets.
- O símbolo não passou por busca de anterioridade nem validação jurídica.

## Fotografia

- Pessoas diversas em situações cotidianas, luz natural, enquadramento simples, fundos neutros.
- Produtos e experiências em diferentes faixas de preço.
- Só imagens próprias, autorizadas ou licenciadas. Nunca revele dados de terceiros.

## Componentes e código

- **CSS**: `tokens.css` (variáveis, estilos de texto e `@font-face`) + `components/bundle.css` (classes `al-*`).
- **Props**: `components/index.d.ts`, uma interface `<Componente>Props` por componente. As mesmas chaves valem no PHP.
- **JS**: `components/bundle.js` expõe `window.ALista` (máscaras, abas, alternâncias, diálogos, copiar, contador, `ALista.toast()`); roda sozinho ao carregar.
- **PHP**: `php/ALista.php` (PHP 8.1+, alvo 8.3), classe `ALista\UI` com um método por componente e `ALista\Mask` para formatar e validar no servidor. Instalação na seção “Uso em PHP”.
- Telas de referência montadas só com componentes: TresPerspectivas, NovoDesejo e Landing.
