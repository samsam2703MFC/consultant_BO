// « Publier en story » : la régie passe la main au community manager du module
// Marketing (plan du 18/12/2026, publication FB et IG par le community manager).
//
// Dans le cadre du Marketing (« Marketing en magasin »), un message au parent :
//   { type: 'regie:publier-story', filmId, storeId, storeName } (accueil, éditeur du film)
//   { type: 'regie:animation-prete', filmId, conv }        (éditeur ouvert par le
//                                                           community manager, ?retour=cm&conv=…)
// filmId : l'id de l'élément « scènes » de la bibliothèque (celui que
// /api/v1/story-films liste et que /api/v1/story-renders rend) ; null si le
// film qui passe n'a pas d'animation à scènes (le community manager demande).
// storeId : le magasin de la régie, ou null (réseau) ; storeName : son nom, par lequel le Marketing le retrouve
// (les numéros de magasin de la régie ne sont pas ceux du Marketing).
//
// Le message ne part que vers l'origine de la régie ou celle du Marketing
// (déduite de sa route de session, GET /api/v1/story-config) : un autre parent
// ne le reçoit pas. Hors cadre, la régie ouvre le Marketing à
// …/?ecran=calendar&publier=story&film=<id>&magasinNom=<nom>.
const apiUrl = (p) => new URL('api/v1' + p, location.href).toString();
let CFG = null;
export function storyConfig() {
  if (!CFG) {
    CFG = fetch(apiUrl('/story-config'), { credentials: 'same-origin' })
      .then((r) => (r.ok ? r.json() : {})).catch(() => ({}))
      .then((c) => { if (!c.marketingUrl) CFG = null; return c; });
  }
  return CFG;
}
export const inMarketingFrame = () => { try { return !!window.parent && window.parent !== window; } catch { return true; } };

// Adresse du Marketing (URL), ou null si la régie ne la connaît pas.
export async function marketingUrl() {
  const c = await storyConfig();
  if (!c || !c.marketingUrl) return null;
  try { return new URL(c.marketingUrl, location.href); } catch { return null; }
}

// Origines admises pour le parent : la régie elle-même, et le Marketing.
export async function marketingOrigins() {
  const m = await marketingUrl();
  return [...new Set([location.origin, m && m.origin].filter(Boolean))];
}

// Envoie le message (cadre) ou ouvre le Marketing (hors cadre).
// Rend { via: 'cadre' | 'lien', url? }.
export async function sendToMarketing(msg) {
  if (inMarketingFrame()) {
    for (const o of await marketingOrigins()) window.parent.postMessage(msg, o);
    return { via: 'cadre' };
  }
  const base = await marketingUrl();
  if (!base) throw new Error('adresse du module Marketing inconnue de la régie');
  const u = new URL(base.toString());
  u.searchParams.set('ecran', 'calendar');
  u.searchParams.set('publier', 'story');
  if (msg.filmId) u.searchParams.set('film', msg.filmId);
  if (msg.storeName) u.searchParams.set('magasinNom', msg.storeName);
  if (msg.conv) u.searchParams.set('conv', msg.conv);
  const url = u.toString();
  // Nouvel onglet (la régie reste ouverte) ; bloqué par le navigateur : dans cet onglet.
  const w = window.open(url, '_blank');
  if (w) { try { w.opener = null; } catch { /* autre origine */ } } else location.assign(url);
  return { via: 'lien', url };
}

// Arrivée depuis le community manager : ?retour=cm&conv=<id> (et ?cw=libre&orient=story).
export function arrivalFromUrl(search = location.search) {
  const q = new URLSearchParams(search);
  const conv = String(q.get('conv') || '').replace(/[^\w-]/g, '').slice(0, 64);
  const retourCm = q.get('retour') === 'cm' && !!conv;
  const libre = q.get('cw') === 'libre' || retourCm;
  if (!libre) return null;
  const orient = ['story', 'portrait', 'paysage'].includes(q.get('orient')) ? q.get('orient') : (retourCm ? 'story' : 'paysage');
  return { libre: true, orient: retourCm ? 'story' : orient, conv: retourCm ? conv : '' };
}
