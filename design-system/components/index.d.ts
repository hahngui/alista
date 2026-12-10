/**
 * A Lista — props dos componentes.
 * As mesmas chaves valem para a biblioteca PHP: UI::button(['label' => '...', 'variant' => 'secondary']).
 * HTML: classes al-* de components/bundle.css. Comportamento: components/bundle.js (window.ALista).
 */

type IconName =
  | 'house' | 'heart' | 'users' | 'plus' | 'share-2' | 'gift' | 'link' | 'check' | 'x'
  | 'chevron-right' | 'chevron-left' | 'chevron-down' | 'search' | 'lock' | 'eye' | 'eye-off'
  | 'pencil' | 'trash-2' | 'bell' | 'user' | 'copy' | 'calendar' | 'settings' | 'log-out'
  | 'external-link' | 'info' | 'circle-check' | 'triangle-alert' | 'circle-alert' | 'mail'
  | 'message-circle' | 'ellipsis' | 'list' | 'image' | 'shopping-bag' | 'arrow-left' | 'filter'
  | 'minus' | 'upload' | 'trending-down' | 'trending-up' | 'shuffle' | 'refresh-cw' | 'clock'
  | 'cloud-off' | 'users-round' | 'message-circle-question' | 'package-check'
  | 'produto-fone' | 'produto-livro' | 'produto-caneca' | 'produto-presente';

/** Atributos HTML extras repassados ao elemento principal. */
type Attrs = Record<string, string | number | boolean | null>;

export interface LogoProps {
  /** Assinatura. Padrão: horizontal. */
  layout?: 'horizontal' | 'vertical' | 'descritor' | 'simbolo' | 'micro';
  /** Versão de cor. vertical e descritor só existem em 'cor'; negativas só sobre brand-plum ou dark-surface. */
  tone?: 'cor' | 'negativa' | 'negativa-cor' | 'mono-ameixa' | 'mono-preto';
  /** Largura em px (número) ou unidade CSS. */
  width?: number | string;
  /** Texto alternativo. Padrão "A Lista"; null = decorativo. */
  label?: string | null;
  /** false = <img> apontando para assets/ em vez do SVG embutido. Padrão true. */
  inline?: boolean;
  class?: string;
}

export interface IconProps {
  name: IconName;
  /** Padrão 24. */
  size?: number;
  /** Espessura do traço. Padrão 2. */
  stroke?: number;
  /** Rótulo acessível; sem ele o ícone é decorativo. */
  label?: string;
  class?: string;
}

export interface ButtonProps {
  label: string;
  /** Padrão primary (coral de ação). */
  variant?: 'primary' | 'secondary';
  /** compact = 44 px, para dentro de cartões. */
  size?: 'md' | 'compact';
  block?: boolean;
  icon?: IconName;
  iconEnd?: IconName;
  /** Com href, renderiza <a> com cara de botão. */
  href?: string;
  type?: 'button' | 'submit' | 'reset';
  name?: string;
  value?: string;
  disabled?: boolean;
  class?: string;
  attrs?: Attrs;
}

export interface IconButtonProps {
  icon: IconName;
  /** Obrigatório: vira aria-label. */
  label: string;
  variant?: 'plain' | 'outline' | 'filled';
  /** Define aria-pressed e liga a alternância (alista.js). */
  pressed?: boolean;
  type?: 'button' | 'submit';
  class?: string;
  attrs?: Attrs;
}

export interface LinkProps {
  label: string;
  href?: string;
  /** Seta › no fim. Padrão true. */
  chevron?: boolean;
  class?: string;
  attrs?: Attrs;
}

export interface FavoriteButtonProps {
  /** Entra no rótulo "Favoritar …". */
  itemName: string;
  pressed?: boolean;
  name?: string;
  value?: string;
}

export type MaskType = 'moeda' | 'data' | 'hora' | 'telefone' | 'cep' | 'cpf-cnpj' | 'cartao';

export interface TextFieldProps {
  label: string;
  name?: string;
  id?: string;
  /** Com mask, números e strings decimais são formatados (moeda: 249.9 → "R$ 249,90"). */
  value?: string | number;
  type?: 'text' | 'email' | 'url' | 'password' | 'search' | 'number';
  placeholder?: string;
  /** Formata enquanto digita e define inputmode, placeholder e maxlength. */
  mask?: MaskType;
  help?: string;
  /** Substitui a ajuda, marca aria-invalid e pinta a borda de error. */
  error?: string;
  required?: boolean;
  /** Acrescenta "(opcional)" ao rótulo. */
  optional?: boolean;
  disabled?: boolean;
  readonly?: boolean;
  inputmode?: string;
  autocomplete?: string;
  maxlength?: number;
  class?: string;
  attrs?: Attrs;
}

export interface TextAreaProps {
  label: string;
  name?: string;
  id?: string;
  value?: string;
  placeholder?: string;
  /** Padrão 4. */
  rows?: number;
  /** Liga o contador uso/limite. */
  maxlength?: number;
  help?: string;
  error?: string;
  required?: boolean;
  optional?: boolean;
  attrs?: Attrs;
}

export interface SelectProps {
  label: string;
  name?: string;
  id?: string;
  /** [valor => rótulo] ou lista de rótulos. */
  options: Record<string, string> | string[];
  value?: string;
  /** Primeira opção vazia e desativada. */
  placeholder?: string;
  help?: string;
  error?: string;
  required?: boolean;
  optional?: boolean;
  disabled?: boolean;
  attrs?: Attrs;
}

export interface CheckboxProps {
  label: string;
  name?: string;
  id?: string;
  /** Padrão "1". */
  value?: string;
  checked?: boolean;
  help?: string;
  disabled?: boolean;
  attrs?: Attrs;
}

export interface SwitchProps {
  label: string;
  name?: string;
  id?: string;
  value?: string;
  checked?: boolean;
  help?: string;
  disabled?: boolean;
  attrs?: Attrs;
}

export interface ShareLinkProps {
  url: string;
  /** Padrão "Link do convite". */
  label?: string;
  help?: string;
  /** Padrão "Copiar". */
  buttonLabel?: string;
  /** Toast depois de copiar. Padrão "Link copiado." */
  copiedMessage?: string;
  id?: string;
}

export interface ChipProps {
  label: string;
  selected?: boolean;
  icon?: IconName;
  /** true = só um chip ligado por grupo. */
  single?: boolean;
  name?: string;
  value?: string;
  attrs?: Attrs;
}

export interface ChipsProps {
  items: ChipProps[];
  /** Nome acessível do grupo. Padrão "Filtros". */
  label?: string;
  single?: boolean;
}

export interface TabsProps {
  items: { label: string; content?: string; selected?: boolean }[];
  /** Nome acessível do conjunto. Padrão "Seções". */
  label?: string;
  id?: string;
}

export interface AlertProps {
  message: string;
  title?: string;
  /** Padrão info. error e warning usam role="alert". */
  tone?: 'info' | 'success' | 'warning' | 'error';
  dismissible?: boolean;
  attrs?: Attrs;
}

export interface ToastProps {
  message: string;
  tone?: 'neutral' | 'success' | 'error';
  action?: { label: string; href?: string };
}

export interface ToastRegionProps {
  items?: ToastProps[];
  /** true = no fluxo da página (preview); padrão = fixa no rodapé. */
  inline?: boolean;
}

export interface DialogProps {
  id?: string;
  title: string;
  text?: string;
  /** HTML extra no corpo. */
  content?: string;
  /** Props do botão de confirmação. Padrão: "Confirmar", primary. */
  confirm?: Partial<ButtonProps>;
  /** Padrão "Cancelar". */
  cancelLabel?: string;
  /** URL para POST; sem ela, method="dialog" (fecha e devolve returnValue "confirm"). */
  action?: string;
  /** HTML de inputs ocultos (ex.: id do desejo, token CSRF). */
  hidden?: string;
  open?: boolean;
}

export interface SkeletonProps {
  /** Padrão 3. */
  count?: number;
  label?: string;
}

export interface ReservationStateProps {
  /** chosen = "Já foi escolhido" (familiar); mine = compromisso de quem vê. Nunca para o dono da lista. */
  state: 'chosen' | 'mine';
  /** Só com mine. reserved (padrão) | bought | delivered. Para os outros, todas as etapas são "Já foi escolhido". */
  stage?: 'reserved' | 'bought' | 'delivered';
  /** Só com mine: unidades que são suas; acima de 1 aparece "· N unidades". */
  units?: number;
  icon?: boolean;
}

export interface PrivacyNoteProps {
  text: string;
}

export interface WishCardProps {
  title: string;
  description?: string;
  /** Ilustração do kit. Padrão produto-presente. */
  thumb?: IconName;
  /** Foto própria ou licenciada; substitui thumb. */
  image?: string;
  href?: string;
  /** owner = dono da lista (estado ignorado, sempre "Ver detalhes"); giver = quem presenteia. */
  role?: 'owner' | 'giver';
  /** Só para giver. Padrão free ("Vou dar esse!"). */
  state?: 'free' | 'chosen' | 'mine';
  /** Mostra o coração de favorito pessoal. */
  favorite?: boolean;
  /** Unidades pedidas (1 a 99). owner vê "N pedidas"; giver só vê disponibilidade quando > 1. */
  requested?: number;
  /** Só owner: unidades que ele registrou como recebidas. */
  received?: number;
  /** Só giver com state free: unidades ainda livres ("Restam N unidades"). Vem do servidor. */
  available?: number;
  /** Só giver com state mine: etapa e unidades do próprio compromisso. */
  stage?: 'reserved' | 'bought' | 'delivered';
  units?: number;
  /** id + reserveName: o botão "Vou dar esse!" vira submit com name=reserveName e value=id. */
  id?: string;
  reserveName?: string;
  reserveAttrs?: Attrs;
  attrs?: Attrs;
}

export interface WishListProps {
  role?: 'owner' | 'giver';
  items: WishCardProps[];
}

export interface EmptyStateProps {
  /** Padrão "Sua lista começa aqui." */
  title?: string;
  text?: string;
  action?: ButtonProps;
}

export interface AvatarProps {
  /** Gera a inicial e o rótulo acessível. */
  name: string;
  initial?: string;
  image?: string;
  size?: 'sm' | 'md' | 'lg';
  decorative?: boolean;
}

export interface GroupRowProps {
  name: string;
  meta?: string;
  image?: string;
  /** Vira link com seta. */
  href?: string;
}

export interface AppHeaderProps {
  /** Raiz: nome para o avatar à direita. */
  user?: string;
  /** HTML à direita (substitui o avatar). */
  end?: string;
  /** Tela interna: botão voltar + título no lugar da marca. */
  title?: string;
  backHref?: string;
}

export interface BottomNavProps {
  /** URLs das cinco áreas do PRD: Início, Família, Minha lista, Vou presentear, Meu perfil. */
  hrefs?: Partial<Record<'Início' | 'Família' | 'Minha lista' | 'Vou presentear' | 'Meu perfil', string>>;
  /** Substitui as cinco áreas. Evite: a navegação principal do app é fixa (PRD 4.1). */
  items?: { label: string; icon: IconName; href?: string; current?: boolean }[];
  /** Rótulo do item atual. */
  current?: string;
  label?: string;
}

export interface StepCardProps {
  number?: number | string;
  title: string;
  text: string;
}

export interface LandingHeroProps {
  eyebrow?: string;
  title?: string;
  text?: string;
  cta?: ButtonProps;
  /** Arquivo de assets/. Padrão app_arredondado.svg. */
  image?: string;
  imageAlt?: string;
}

export interface ActingAsProps {
  /** Nome do perfil em uso. */
  name: string;
  /** personal (padrão) | managed (perfil administrado). */
  kind?: 'personal' | 'managed';
  /** Só managed: quem administra ("você", "Ana"). */
  responsible?: string;
  image?: string;
  /** Página de troca de perfil. Sem ela, a faixa é só informativa. */
  switchHref?: string;
  switchLabel?: string;
  /** Padrão "Atuando como". */
  eyebrow?: string;
  attrs?: Attrs;
}

export interface QuantityStepperProps {
  name?: string;
  /** Padrão "Quantidade". */
  label?: string;
  value?: number;
  /** Padrão 1. */
  min?: number;
  /** Padrão 99 (limite operacional do PRD 8.1). */
  max?: number;
  help?: string;
  error?: string;
  disabled?: boolean;
  id?: string;
  attrs?: Attrs;
}

export interface ImportDropzoneProps {
  /** URL do POST multipart. */
  action?: string;
  /** Campos ocultos (CSRF, perfil). HTML pronto. */
  hidden?: string;
  linkName?: string;
  linkLabel?: string;
  fileName?: string;
  help?: string;
  error?: string;
  submitLabel?: string;
  /** Link para cadastrar à mão ("Prefiro digitar"). */
  manualHref?: string;
  id?: string;
}

export interface ImportStatusProps {
  state: 'processing' | 'partial' | 'multiple' | 'blocked' | 'failed' | 'done';
  title?: string;
  message?: string;
  retryHref?: string;
  manualHref?: string;
}

export interface ImportCandidatesProps {
  items: { value?: string; title: string; meta?: string; image?: string; thumb?: IconName; checked?: boolean }[];
  name?: string;
  /** Padrão "Qual destes?". */
  label?: string;
}

export interface FieldSourceProps {
  /** imported = veio da loja; suggested = sugestão da IA; check = precisa conferir. */
  source?: 'imported' | 'suggested' | 'check';
  label?: string;
}

export interface SaveIndicatorProps {
  state?: 'saving' | 'saved' | 'offline' | 'error';
  text?: string;
}

export interface ProgressProps {
  value: number;
  max?: number;
  /** Nome acessível, aparece à esquerda. */
  label?: string;
  /** Texto à direita, ex.: "R$ 300,00 de R$ 500,00". Padrão: porcentagem. */
  text?: string;
}

export interface PriceHistoryProps {
  /** Do mais antigo ao mais novo. amount null = falha de leitura naquele dia. */
  points: { date: string; amount: number | null }[];
  /** ISO 4217. Padrão BRL. Nunca converte. */
  currency?: string;
  target?: number;
  store?: string;
  checkedAt?: string;
  stale?: boolean;
  unavailable?: boolean;
  paused?: boolean;
  label?: string;
}

export interface CollectiveCardProps {
  title: string;
  /** coordinator | participant | member (não participa). O destinatário nunca recebe este componente. */
  role?: 'coordinator' | 'participant' | 'member';
  status?: 'open' | 'committed' | 'buying' | 'bought' | 'delivered' | 'cancelled' | 'closed';
  recipient?: string;
  /** Meta e combinado, em BRL. */
  goal?: number;
  committed?: number;
  /** Só participant: a própria contribuição. */
  mine?: number;
  coordinator?: string;
  /** Só coordinator. */
  participants?: number;
  deadline?: string;
  /** Pendência de resolução (ex.: devolução a registrar). */
  pending?: string;
  href?: string;
  /** Só member com status open. */
  joinHref?: string;
  privacy?: string;
  attrs?: Attrs;
}

export interface SecretSantaCardProps {
  title: string;
  state?: 'invited' | 'waiting' | 'drawn' | 'redrawn';
  date?: string;
  /** Faixa de valor, já formatada. */
  budget?: string;
  inviter?: string;
  acceptBy?: string;
  /** Só drawn/redrawn: o próprio sorteado de quem vê. */
  drawnName?: string;
  drawnHref?: string;
  /** Organizador: mostra confirmed/total, nunca a relação de sorteio. */
  organizer?: boolean;
  confirmed?: number;
  total?: number;
  /** Só invited: vira form POST com os botões Participar / Agora não (name="resposta"). */
  action?: string;
  hidden?: string;
  attrs?: Attrs;
}

export interface NoticeItemProps {
  title: string;
  text?: string;
  category?: 'invite' | 'occasion' | 'price' | 'wish' | 'collective' | 'secret' | 'question' | 'reminder' | 'system';
  unread?: boolean;
  time?: string;
  href?: string;
  attrs?: Attrs;
}

export interface NoticeListProps {
  items: NoticeItemProps[];
  label?: string;
  emptyTitle?: string;
  emptyText?: string;
}

/** API do bundle.js */
export interface AListaGlobal {
  /** Liga máscaras, abas, alternâncias, diálogos, copiar, contadores, quantidade e área de importação dentro de root (idempotente). */
  init(root?: ParentNode): ParentNode;
  toast(message: string, options?: { tone?: 'neutral' | 'success' | 'error'; timeout?: number }): HTMLElement;
  open(dialogId: string): void;
  close(dialogId: string, returnValue?: string): void;
  mask(type: MaskType, value: string): string;
  masks: Record<MaskType, (value: string) => string>;
}

declare global {
  interface Window { ALista: AListaGlobal; }
}
