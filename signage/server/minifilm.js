// ---------------------------------------------------------------------------
// Créer un mini-film — le panneau de la régie (01/01/2027, lot 3 de la spec
// `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md`,
// maquette validée `docs/maquettes/films-au-trait/8-creer-mini-film.png`).
//
// Un mini-film est un DÉCOR : « Le produit n'est jamais dans le film » (§9.4).
// Le produit se pose par-dessus, en vraie photo, par l'éditeur ou par le Social.
//
// LA GÉNÉRATION (01/01/2027, lot 4 ; Sam : « Code le je mettrai la clé »).
// Elle s'ouvre toute seule le jour où `SIG_HIGGSFIELD_KEY` est posée sur le
// serveur : ce module ne LIT jamais la clé, il demande seulement à
// `higgsfield.js` s'il y en a une. Sans clé, le bouton reste fermé et l'écran
// dit laquelle manque — au lieu d'essayer et d'échouer devant l'utilisateur.
//
// Le solde, lui, reste celui qu'on a RELEVÉ (réglages `minifilm_solde` /
// `minifilm_solde_le`) : Higgsfield ne publie pas de route de solde dans son
// SDK, et un chiffre inventé serait pire que pas de chiffre. Il sert à prévenir,
// jamais à interdire : c'est Higgsfield qui tranche, en refusant avec un 403 que
// l'écran répète tel quel.
// ---------------------------------------------------------------------------
import { getSetting } from './db.js';
import { hfPret, HF_ENDPOINT_DEFAUT } from './higgsfield.js';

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
  const cle = hfPret();
  // Le solde relevé PRÉVIENT, il n'interdit pas : il date du jour où on l'a noté,
  // et c'est Higgsfield qui sait. Sans clé, en revanche, rien ne peut partir.
  const maigre = solde != null && solde < cout;
  return {
    ouvert: cle,
    cle,
    modele: getSetting('minifilm_modele', 'Higgsfield · décor seul'),
    cout, solde, solde_le: getSetting('minifilm_solde_le', '') || null,
    raison: !cle ? 'sans_cle' : maigre ? 'pas_assez' : solde == null ? 'sans_releve' : '',
    motifs: MINIFILM_MOTIFS.map((m) => m.id), fonds: MINIFILM_FONDS, durees: MINIFILM_DUREES,
    autreMax: MINIFILM_AUTRE_MAX,
  };
}

/**
 * Ce qu'il faut pour générer : la consigne écrite par la régie, la couleur du
 * fond en hexadécimal (l'aplat de départ), la taille et le modèle.
 *
 * La consigne est TOUJOURS réécrite ici à partir des choix : une consigne venue
 * du navigateur pourrait avoir perdu sa clause en chemin, et c'est la clause qui
 * garantit qu'un mini-film est un décor.
 */
export function minifilmDemande({ motif, autre, fond, duree, largeur, hauteur }) {
  const c = minifilmConsigne({ motif, autre, fond, duree });
  const f = MINIFILM_FONDS.find((x) => x.id === c.fond);

  return {
    consigne: c.consigne,
    duree: c.duree,
    etiquettes: c.etiquettes,
    // `transparent` n'est pas une toile : le modèle a besoin d'une image de
    // départ, et le neutre de la charte est la crème — jamais le noir.
    fond: f && f.hex ? f.hex : '#F5EFE4',
    largeur, hauteur,
    modele: getSetting('minifilm_modele_id', 'dop-lite'),
    endpoint: getSetting('minifilm_endpoint', HF_ENDPOINT_DEFAUT),
  };
}
