/**
 * Structure de navigation.
 *
 * Contrairement aux données métier, elle reste dans le code : ce sont des routes
 * et des libellés d'interface, pas du contenu éditable par le marketing. Le
 * modèle de données ne prévoit d'ailleurs aucune table pour cela.
 *
 * Les icônes sont celles du rail commun des portails (17/12/2026, `Rail.tsx`, le jeu `ICO` de rail.js) : un nom par
 * entrée, une notion = un tracé, comme dans la maquette docs/maquettes/rail-unifie/apres.html.
 */

export type Route =
  | 'dashboard'
  | 'calendar'
  | 'campaigns'
  | 'campaign'
  /** Éditeur des types de campagne — réseau seul, absent du menu franchisé. */
  | 'campaign-types'
  /** Les adresses du module et les réglages de cette version — réseau seul, lecture seule. */
  | 'addresses'
  /** Les réglages et les secrets du module, en base (mar_variable, mar_keys) — réseau seul. */
  | 'settings'
  /** Assistant de création — ouvert depuis « Campagnes », pas depuis le menu. */
  | 'builder'
  /** Compléter les campagnes à qui il manque une donnée pour mesurer leur retour — ouvert depuis « Campagnes ». */
  | 'campaign-fix'
  /** Générateur de brochures : leaflet A5, dépliant A4 3 volets, une version par boutique et par langue — réseau seul. */
  | 'brochures'
  /** Catalogues produits (prix du webshop, gammes), couverture et dernière page de la charte — réseau seul. */
  | 'catalogues'
  /** Les cartes de visite de chaque boutique (85 × 55 mm), un onglet des imprimés — réseau seul. */
  | 'business-cards'
  /** La médiathèque commune : photos et vidéos de tout le marketing (Social, campagnes, brochures, bâches) — réseau seul. */
  | 'media'
  | 'promotions'
  | 'bundles'
  | 'vouchers'
  /**
   * Le marketing en magasin : la régie d'affichage des écrans des magasins (dépôt signage),
   * affichée dans un cadre — l'espace magasin de la régie dans la version franchisé.
   */
  | 'instore'
  | 'agencies'
  | 'analysis'
  | 'crm'
  | 'funds'
  /** Écrans du module Social & Ads, réécrits dans le Marketing — réseau seul (voir SOCIAL_NATIVES). */
  | 'social-cal'
  | 'social-grid'
  | 'social-post'
  /** Le repost automatique : les posts de la Page de la marque repris par les Pages des boutiques. */
  | 'social-repost'
  | 'social-ctrl'
  /** Les posts publiés hors du module sur les Pages des boutiques : retirés après un délai de grâce, fil et e-mail de Trooper. */
  | 'social-hors'
  | 'social-google'
  | 'social-ads'
  | 'social-camp'
  | 'social-roi'
  | 'social-bilan'
  | 'social-suivi'
  | 'social-fr'
  | 'social-leads'
  /** Paramètres du module Social : un écran, ouvert sur un onglet ou une section. */
  | 'social-set-conn'
  /** Le compte Google : fiches des boutiques (Business Profile), Google Ads, Analytics 4. */
  | 'social-set-google'
  | 'social-set-cles'
  | 'social-set-ids'
  | 'social-set-pf'
  | 'social-set-version'
  | 'social-set-dsa'
  | 'social-set-tpl'
  | 'social-set-grp'
  | 'social-set-rights'
  | 'social-set-log'
  | 'social-set-tfb'
  /** Rédaction IA et charte : ouvert par « Créer un post » quand la clé manque (pas dans le menu). */
  | 'social-set-ia'
  /**
   * Espace franchisé du module Social (/social_franchisee), affiché dans un cadre —
   * version franchisé seule. La boutique et les droits viennent de la session de
   * ce module (l'ERP), jamais de l'adresse.
   */
  | 'sf-cal'
  | 'sf-pub'
  | 'sf-com'
  | 'sf-msg'
  | 'sf-google'
  | 'sf-camp'
  | 'sf-ig'

export type Role = 'BRAND_ADMIN' | 'FRANCHISEE'

export interface NavItem {
  route: Route
  label: string
  /** Le nom de son icône dans le jeu du rail commun (`ICO` de Rail.tsx). */
  icon: string
}

export interface NavGroup {
  label: string
  items: NavItem[]
  /** Bouton en tête du rail (« Nouvelle campagne »), porté par le groupe d'où il ouvre. */
  action?: { label: string; route: Route }
}

/*
 * Une icône par entrée (17/12/2026, rail commun) : les noms du jeu du rail (`ICO` de Rail.tsx, celui de rail.js), choisis
 * par la maquette docs/maquettes/rail-unifie/apres.html pour le rail du siège ; le menu du franchisé garde son contenu
 * et prend les icônes du même jeu.
 */
const ICONS: Partial<Record<Route, string>> = {
  dashboard: 'board',
  calendar: 'cal',
  media: 'photo',
  campaigns: 'camp',
  promotions: 'offres',
  catalogues: 'livre',
  instore: 'ecran',
  'social-cal': 'calEd',
  'social-post': 'creer',
  'social-repost': 'boucle',
  'social-grid': 'grille',
  'social-ads': 'video',
  'social-leads': 'form',
  'social-bilan': 'bilan',
  'social-google': 'avis',
  'social-ctrl': 'controle',
  'social-fr': 'crm',
  crm: 'groupe',
  funds: 'fonds',
  'social-roi': 'perf',
  agencies: 'agences',
  'social-set-conn': 'liens',
  'social-set-google': 'recherche',
  'campaign-types': 'board',
  addresses: 'adresse',
  settings: 'cadenas',
  'sf-cal': 'calEd',
  'sf-pub': 'creer',
  'sf-com': 'messages',
  'sf-msg': 'mail',
  'sf-google': 'avis',
  'sf-camp': 'video',
  'sf-ig': 'grille',
}

/**
 * Écrans du module Social & Ads, réécrits dans le Marketing (docs/PORTAILS.md, étape 2f) : plus aucun ne passe
 * par un cadre. Une adresse `?ecran=social-…` (et les anciennes adresses de Social, qui y renvoient) les ouvre.
 */
export const SOCIAL_NATIVES: ReadonlySet<Route> = new Set<Route>(['social-bilan', 'social-suivi', 'social-roi', 'social-ctrl', 'social-hors', 'social-repost', 'social-google',
  'social-cal', 'social-ads', 'social-leads', 'social-grid', 'social-fr', 'social-camp', 'social-post',
  'social-set-conn', 'social-set-google', 'social-set-cles', 'social-set-ids', 'social-set-pf', 'social-set-version',
  'social-set-dsa', 'social-set-tpl', 'social-set-grp', 'social-set-rights', 'social-set-log', 'social-set-tfb', 'social-set-ia'])

/**
 * L'espace boutique d'un franchisé (/marketing/franchise/<page>) : une application à part ; ses entrées du menu
 * franchisé y mènent.
 */
export const ESPACE_BOUTIQUE: Partial<Record<Route, string>> = {
  'sf-cal': 'calendrier', 'sf-pub': 'publier', 'sf-com': 'commentaires', 'sf-msg': 'messages',
  'sf-google': 'avis-google', 'sf-camp': 'operations', 'sf-ig': 'instagram',
}

function item(route: Route, label: string): NavItem {
  return { route, label, icon: ICONS[route] ?? '' }
}

/*
 * Le menu (22/10/2026) : chaque donnée à une seule place. Ce qui se montrait
 * sous plusieurs entrées — trois écrans de ROI, deux de diffusion, trois
 * d'offres, Bilan et Suivi — devient une entrée à onglets (TABS, plus bas).
 * Sortis du menu : « Posts & pubs par campagne », ouvert depuis la campagne
 * elle-même ; « Présence locale » et « Médiathèque & kit », vides (rien ne
 * remplit leurs tables) et doublés par les avis Google et le kit de l'espace
 * franchisé ; « Diffusion » (Print & PLV, Newsletter, SMS & PWA), retirée du
 * menu et comme écran à la demande de la marque.
 */
const NETWORK: NavGroup[] = [
  // Le calendrier marketing réunit tout ce qui est prévu ou en cours, tous canaux confondus.
  // La médiathèque est commune à tout le marketing (posts, pubs, campagnes, brochures, bâches) :
  // elle se range avec les outils transversaux plutôt que sous un canal.
  {
    label: 'Pilotage',
    items: [item('dashboard', 'Tableau de bord'), item('calendar', 'Calendrier marketing'), item('media', 'Médiathèque')],
  },
  // La campagne au centre : on la crée par l'assistant ; ses posts, pubs et son
  // retour s'ouvrent depuis sa fiche. Les offres et le marketing en magasin en
  // font partie (30/10/2026) : les promotions de l'ERP (bundles, X achetés = Y,
  // quantité, remises, bons) et la régie des écrans des magasins.
  {
    label: 'Campagnes',
    action: { label: 'Nouvelle campagne', route: 'builder' },
    items: [
      item('campaigns', 'Campagnes'),
      item('promotions', 'Offres'),
      // Les imprimés (21/11/2026, Sam : « fusionner leaflet, brochure et catalogue ») : une seule entrée, deux onglets —
      // les catalogues produits (prix du webshop, gammes, pages de la marque) et les leaflets et dépliants de la
      // campagne (une version par boutique, son QR code vers son webshop).
      item('catalogues', 'Imprimés'),
      item('instore', 'Marketing en magasin'),
    ],
  },
  // Les écrans du module Social & Ads, affichés dans un cadre avec ses Pages et
  // son token Meta ; les commentaires et les messages privés se traitent dans
  // l'espace franchisé.
  {
    label: 'Réseaux sociaux',
    items: [
      item('social-cal', 'Calendrier éditorial'),
      item('social-post', 'Créer un post'),
      item('social-repost', 'Repost automatique'),
      item('social-grid', 'Grille Instagram'),
      item('social-ads', 'Publicités Meta'),
      item('social-leads', 'Formulaires de leads'),
    ],
  },
  {
    label: 'Boutiques',
    items: [
      item('social-bilan', 'Bilan des boutiques'),
      item('social-google', 'Avis & fiches Google'),
      // Une entrée, deux onglets (17/12/2026, rail commun) : le contrôle des posts du module et les publications faites
      // hors du module (TABS) ; l'adresse `?ecran=social-hors` d'un signet ouvre son onglet, l'entrée allumée.
      item('social-ctrl', 'Contrôle des publications'),
      item('social-fr', 'Espace franchisé'),
      item('crm', 'Fidélité & CRM'),
    ],
  },
  {
    label: 'Budget & performance',
    // Performance = le retour par opération (dépense Meta et ventes en caisse) ; la dépense par levier
    // est un onglet du fonds, dont elle reprend les sorties ; « Par trimestre », sans données, est retiré.
    items: [item('funds', 'Fonds marketing'), item('social-roi', 'Performance'), item('agencies', 'Agences & prestataires')],
  },
  // Un seul écran de réglages (Meta, Google, TFBuddy, modèles, droits…) ; les types
  // de campagne, la grille de la première étape de l'assistant, y rejoignent. « Administration » (17/12/2026) : le nom
  // de ce groupe dans les sept rails, toujours en dernier.
  {
    label: 'Administration',
    items: [
      item('social-set-conn', 'Paramètres & connexions'),
      // Google à part : un compte qui sert trois outils (fiches, Ads, Analytics), à raccorder avant tout usage.
      item('social-set-google', 'Compte Google'),
      item('campaign-types', 'Types de campagne'),
      // Où vit chaque écran et avec quels réglages cette version a été construite (sans secret).
      item('addresses', 'Adresses et réglages'),
      // Les réglages et les secrets du module, en base : il se déplace avec eux.
      item('settings', 'Variables et clés'),
    ],
  },
]

const FRANCHISE: NavGroup[] = [
  { label: 'Ma boutique', items: [item('dashboard', 'Tableau de bord'), item('calendar', 'Calendrier réseau')] },
  // Ses offres et ses écrans en boutique font partie de ses actions.
  {
    label: 'Mes actions',
    items: [item('campaigns', 'Mes campagnes'), item('promotions', 'Promotions & bons'), item('instore', 'Marketing en magasin')],
  },
  // L'espace franchisé du module Social & Ads : les réseaux sociaux de la boutique, dans le même menu.
  {
    label: 'Mes réseaux sociaux',
    items: [
      item('sf-cal', 'Calendrier & publications'),
      item('sf-pub', 'Créer un post'),
      item('sf-com', 'Commentaires'),
      item('sf-msg', 'Messages privés'),
      item('sf-google', 'Avis Google'),
      item('sf-camp', 'Publicités & opérations'),
      item('sf-ig', 'Grille Instagram'),
    ],
  },
  { label: 'Budget', items: [item('funds', 'Ma contribution')] },
]

export function navFor(role: Role): NavGroup[] {
  return role === 'FRANCHISEE' ? FRANCHISE : NETWORK
}

export interface Tab {
  route: Route
  label: string
}

/**
 * Entrées à onglets : la première route est celle du menu, les suivantes ses
 * onglets. Un écran n'appartient qu'à un groupe par périmètre.
 */
const TABS: Record<Role, Tab[][]> = {
  BRAND_ADMIN: [
    [
      // 21/11/2026 (fusion des imprimés, étape 3) : catalogues, leaflets et dépliants se font au même endroit ; l'ancien
      // générateur des brochures de campagne reste ouvert, pour relire et reprendre ce qui y a été réglé.
      { route: 'catalogues', label: 'Catalogues, leaflets, dépliants' },
      // 27/11/2026 (Sam : « rajouter pour chaque magasin les cartes de visite ») : une carte par boutique, ses coordonnées
      // lues là où la dernière page des catalogues les lit.
      { route: 'business-cards', label: 'Cartes de visite' },
      { route: 'brochures', label: 'Ancien générateur' },
    ],
    [
      { route: 'promotions', label: 'Promotions' },
      { route: 'bundles', label: 'Bundles & menus' },
      { route: 'vouchers', label: 'Bons' },
    ],
    [
      { route: 'funds', label: 'Mouvements' },
      { route: 'analysis', label: 'Par levier' },
    ],
    [
      { route: 'social-bilan', label: 'Classement' },
      { route: 'social-suivi', label: 'Abonnés & budget' },
    ],
    // « Contrôle des publications » (17/12/2026, rail commun) : les posts publiés par le module, contrôlés à la main ou
    // par la vérification automatique, puis ceux publiés hors du module sur les Pages des boutiques.
    [
      { route: 'social-ctrl', label: 'Contrôle des posts' },
      { route: 'social-hors', label: 'Hors du module' },
    ],
    // Les réglages du module Social (audit du 27/11/2026) : sans onglets, ces écrans n'étaient joignables que par leur
    // adresse, alors que les messages d'erreur y renvoient (« Paramètres → API Meta → Clés d’accès Meta »). Les libellés
    // sont ceux que citent ces messages.
    [
      { route: 'social-set-conn', label: 'Connexions des boutiques' },
      { route: 'social-set-cles', label: 'API Meta' },
      { route: 'social-set-ia', label: 'Rédaction IA' },
      { route: 'social-set-tpl', label: 'Modèles' },
      { route: 'social-set-grp', label: 'Groupes' },
      { route: 'social-set-rights', label: 'Droits' },
      { route: 'social-set-log', label: 'Journal' },
      { route: 'social-set-tfb', label: 'API TFBuddy' },
    ],
  ],
  FRANCHISEE: [
    [
      { route: 'promotions', label: 'Promotions' },
      { route: 'vouchers', label: 'Bons' },
    ],
  ],
}

/**
 * Les sections de l'onglet « API Meta » (identifiants, plateformes, version, DSA) : une adresse chacune, un seul onglet.
 */
const ALIAS_ONGLET: Partial<Record<Route, Route>> = {
  'social-set-ids': 'social-set-cles',
  'social-set-pf': 'social-set-cles',
  'social-set-version': 'social-set-cles',
  'social-set-dsa': 'social-set-cles',
}

/** L'onglet qui affiche cette route (elle-même, ou l'onglet dont elle est une section). */
export function tabRoute(route: Route): Route {
  return ALIAS_ONGLET[route] ?? route
}

/** Les onglets de l'entrée qui affiche cette route, s'il y en a. */
export function tabsFor(role: Role, route: Route): Tab[] | null {
  const onglet = tabRoute(route)
  return TABS[role].find((group) => group.some((tab) => tab.route === onglet)) ?? null
}

/** Les écrans ouverts depuis une entrée sans en être un onglet : ils l'allument. */
const RATTACHES: Partial<Record<Route, Route>> = { 'campaign-fix': 'campaigns' }

/** L'entrée du menu qui affiche cette route : elle-même, ou la tête de son groupe d'onglets. */
export function menuRoute(role: Role, route: Route): Route {
  return RATTACHES[route] ?? tabsFor(role, route)?.[0].route ?? route
}

/**
 * Les écrans comptés sous une entrée du rail (17/12/2026, l'écran « Usage des portails ») : ses onglets, et les écrans
 * qui l'allument. Une entrée sans onglet n'a que le sien.
 */
export function ecransDe(role: Role, route: Route): Route[] {
  const onglets = tabsFor(role, route)?.map((tab) => tab.route) ?? [route]
  const rattaches = (Object.keys(RATTACHES) as Route[]).filter((r) => RATTACHES[r] === route)

  return [...onglets, ...rattaches]
}

/** Titre de page, qui suit le rôle : « Campagnes » côté réseau, « Mes campagnes » côté boutique. */
export function titleFor(role: Role, route: Route, resuming = false): string {
  if (route === 'campaign-fix') return 'Compléter les campagnes'

  const head = menuRoute(role, route)
  for (const group of navFor(role)) {
    for (const entry of group.items) {
      if (entry.route === head) return entry.label
    }
  }

  // Ouvert depuis la fiche d'une campagne, plus depuis le menu.
  if (route === 'social-camp') return 'Posts & pubs par campagne'
  // Un réglage du module Social hors onglets (il n'en reste pas, mais l'adresse peut en nommer un nouveau).
  if (route.startsWith('social-set-')) return 'Paramètres & connexions'

  if (route === 'campaign') return 'Suivi de campagne'
  // Reprendre un brouillon et en créer un ne se ressemblent pas : sans cette
  // distinction, l'écran annonce « Nouvelle campagne » alors qu'il en rouvre une.
  if (route === 'builder') return resuming ? 'Reprendre la campagne' : 'Nouvelle campagne'

  return ''
}
