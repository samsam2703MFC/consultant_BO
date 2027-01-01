// ---------------------------------------------------------------------------
// Créer un mini-film — le panneau de la régie (01/01/2027, lot 3 de la spec
// `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md`,
// maquette validée `docs/maquettes/films-au-trait/8-creer-mini-film.png`).
//
// Un mini-film est un DÉCOR : « Le produit n'est jamais dans le film » (§9.4).
// Le produit se pose par-dessus, en vraie photo, par l'éditeur ou par le Social.
//
// LA GÉNÉRATION EST FERMÉE. Elle est le lot 4 : elle attend une clé Higgsfield
// et des crédits (0,08 crédit relevé le 01/01/2027). Ce module ne connaît aucune
// clé et n'appelle personne : il dit ce que ça coûterait, écrit la consigne, et
// explique pourquoi le bouton ne part pas. Rien n'est inventé — quand on n'a pas
// relevé le solde, l'écran dit qu'on ne l'a pas relevé.
// ---------------------------------------------------------------------------
import { getSetting } from './db.js';

// Les motifs sont ceux de la régie : un décor, jamais un produit, jamais une
// personne, jamais du texte. Chacun porte sa phrase, que la régie recopie.
export const MINIFILM_MOTIFS = [
  { id: 'neige', phrase: 'Neige fine qui tombe lentement, de haut en bas, en boucle parfaite. Lumière douce, aucune ombre portée.' },
  { id: 'vapeur', phrase: 'Vapeur chaude qui monte en volutes lentes, de bas en haut, en boucle parfaite. Lumière rasante et douce.' },
  { id: 'farine', phrase: 'Farine en suspension qui flotte et retombe très lentement, en boucle parfaite. Contre-jour doux, poussière lumineuse.' },
  { id: 'four', phrase: 'Lumière de four qui pulse très lentement, du chaud vers le doré, en boucle parfaite. Aucune flamme, aucune braise.' },
  { id: 'fondu', phrase: 'Fondu de couleur qui respire lentement d\u2019un bord à l\u2019autre, en boucle parfaite. Aucun contour, aucune forme reconnaissable.' },
  { id: 'autre', phrase: '' },
];
export const MINIFILM_FONDS = [
  { id: 'creme', hex: '#F5EFE4' }, { id: 'abricot', hex: '#E8A87C' },
  { id: 'noir', hex: '#14100E' }, { id: 'transparent', hex: '' },
];
export const MINIFILM_DUREES = [2, 3, 4, 5];
export const MINIFILM_AUTRE_MAX = 160;
// Les étiquettes que la régie PROPOSE selon le motif : elles partent avec le
// mini-film à la médiathèque, et c'est par elles qu'on le retrouve l'an prochain.
// « boucle » est toujours là : tous les mini-films bouclent.
const MINIFILM_ETIQUETTES = {
  neige: ['hiver', 'fête'], vapeur: ['chaud', 'atelier'], farine: ['atelier'],
  four: ['chaud', 'atelier'], fondu: [], autre: [],
};
// La clause de fin, TOUJOURS ajoutée par la régie : c'est elle, la garantie.
const MINIFILM_CLAUSE = 'Aucun objet, aucune personne, aucun texte, aucun logo.';

/** La consigne, écrite par la régie à partir des choix. Jamais tapée. */
export function minifilmConsigne({ motif, autre, fond, duree }) {
  const m = MINIFILM_MOTIFS.find((x) => x.id === motif);
  if (!m) throw Object.assign(new Error('motif inconnu'), { status: 422 });
  const f = MINIFILM_FONDS.find((x) => x.id === fond);
  if (!f) throw Object.assign(new Error('fond inconnu'), { status: 422 });
  const d = Number(duree);
  if (!MINIFILM_DUREES.includes(d)) throw Object.assign(new Error('durée hors barème'), { status: 422 });
  // « Autre… » : une description de DÉCOR, coupée court et nettoyée de ce qui
  // n'a rien à faire dans une consigne (retours à la ligne, guillemets).
  let phrase = m.phrase;
  if (motif === 'autre') {
    const t = String(autre || '').replace(/\s+/g, ' ').replace(/["'`<>]/g, '').trim().slice(0, MINIFILM_AUTRE_MAX);
    if (!t) throw Object.assign(new Error('décrivez le motif'), { status: 422 });
    phrase = t.replace(/[.\s]*$/, '') + ', en boucle parfaite. Lumière douce.';
  }
  const debut = f.hex ? `Fond ${f.id === 'creme' ? 'crème' : f.id} uni ${f.hex}.` : 'Fond transparent, aucun décor derrière.';
  return { consigne: `${debut} ${phrase} ${MINIFILM_CLAUSE}`, duree: d, fond: f.id, motif: m.id,
    etiquettes: [...(MINIFILM_ETIQUETTES[m.id] || []), 'boucle'] };
}

/**
 * Ce que l'écran montre du modèle et de ce que ça coûte. Le solde est celui
 * qu'on a RELEVÉ (réglages `minifilm_solde` / `minifilm_solde_le`), comme le
 * solde Anthropic que le PDG relève à la Console : aucune lecture en direct,
 * et aucun chiffre inventé quand personne ne l'a relevé.
 */
export function minifilmEtat() {
  const cout = Number(getSetting('minifilm_cout', '1')) || 1;
  const brut = getSetting('minifilm_solde', '');
  const solde = brut === '' || brut == null ? null : Number(brut);
  const assez = solde != null && solde >= cout;
  return {
    ouvert: false,                                   // lot 4 : la génération n'est pas branchée
    modele: getSetting('minifilm_modele', 'Higgsfield · décor seul'),
    cout, solde, solde_le: getSetting('minifilm_solde_le', '') || null,
    raison: assez ? 'bientot' : solde == null ? 'sans_releve' : 'pas_assez',
    motifs: MINIFILM_MOTIFS.map((m) => m.id), fonds: MINIFILM_FONDS, durees: MINIFILM_DUREES,
    autreMax: MINIFILM_AUTRE_MAX,
  };
}
