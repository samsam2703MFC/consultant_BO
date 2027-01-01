// ---------------------------------------------------------------------------
// Higgsfield, vu par la régie (01/01/2027, lot 4 de la spec
// `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md`).
//
// Sam, 01/01/2027 : « Code le je mettrai la clé. »
//
// CE MODULE NE SERT QU'À FABRIQUER UN DÉCOR. Jamais un produit, jamais une
// personne, jamais du texte ni un logo : c'est `minifilm.js` qui écrit la
// consigne et y met sa clause, et c'est lui seul qui appelle ce module.
//
// LE CONTRAT HTTP n'est pas deviné : il est lu dans le SDK officiel
// `@higgsfield/client` (npm, v0.2.6) —
//   base          https://api.higgsfield.ai
//   identité      deux en-têtes, `hf-api-key` et `hf-secret`
//   dépôt         POST /files/generate-upload-url {content_type}
//                   → {upload_url, public_url}, puis PUT des octets sur upload_url
//   génération    POST <endpoint> {params}  → {id, jobs: [...]}
//   suivi         GET /v1/job-sets/<id>     → {jobs: [{status, results}]}
//   résultat      job.results.raw.url (et .min.url, plus légère)
//   refus         401 identité · 403 crédits · 422 et 400 entrée
//
// LA CLÉ vient de l'environnement du service (`/etc/signage/signage.env`),
// `SIG_HIGGSFIELD_KEY`, au format `<api_key_id>:<secret>` — celui de la CLI
// officielle `@higgsfield/cloud-cli`. Elle n'est jamais écrite dans un journal,
// jamais rendue par une route, jamais rangée en base. Sans elle, `hfPret()` est
// faux et l'écran dit qu'il manque la clé, au lieu d'essayer et d'échouer.
// ---------------------------------------------------------------------------

const HF_BASE = process.env.SIG_HIGGSFIELD_BASE || 'https://api.higgsfield.ai';

/** Le point d'entrée de la génération. Réglable : Higgsfield en ajoute. */
export const HF_ENDPOINT_DEFAUT = '/v1/image2video/dop';

export class HfError extends Error {
  constructor(status, message) { super(message); this.status = status; }
}

/** La clé et son secret, ou null. Jamais rendus ailleurs que dans les en-têtes. */
function identite() {
  const brut = String(process.env.SIG_HIGGSFIELD_KEY || '').trim();
  if (!brut) return null;
  // `<id>:<secret>` — on coupe au PREMIER deux-points : un secret peut en porter.
  const i = brut.indexOf(':');
  if (i < 1 || i === brut.length - 1) return null;

  return { key: brut.slice(0, i), secret: brut.slice(i + 1) };
}

/** Vrai si le serveur a de quoi appeler Higgsfield. Ne dit rien de la clé elle-même. */
export function hfPret() { return identite() !== null; }

/**
 * Un appel JSON. Rend le corps décodé, ou lève une HfError dont le message est
 * dit à l'écran — il ne contient jamais la clé, seulement ce que Higgsfield a
 * répondu.
 */
async function hfJson(methode, chemin, corps, { timeout = 60000 } = {}) {
  const id = identite();
  if (!id) throw new HfError(503, 'aucune clé Higgsfield sur ce serveur');
  const ctrl = new AbortController();
  const t = setTimeout(() => ctrl.abort(), timeout);
  let r;
  try {
    r = await fetch(HF_BASE + chemin, {
      method: methode,
      headers: { 'hf-api-key': id.key, 'hf-secret': id.secret, 'content-type': 'application/json', accept: 'application/json' },
      body: corps === undefined ? undefined : JSON.stringify(corps),
      signal: ctrl.signal,
    });
  } catch (e) {
    throw new HfError(504, `Higgsfield ne répond pas : ${String((e && e.message) || e).slice(0, 160)}`);
  } finally { clearTimeout(t); }

  const texte = await r.text().catch(() => '');
  let j = null;
  try { j = texte ? JSON.parse(texte) : null; } catch { /* ce n'est pas du JSON */ }
  if (!r.ok) {
    // Les quatre refus que le SDK distingue, dits en clair : ce sont ceux qu'on
    // peut corriger (la clé, l'abonnement, la consigne).
    const detail = (j && (j.detail || j.message || j.error)) || texte.slice(0, 200);
    const phrase = r.status === 401 ? 'clé Higgsfield refusée — vérifier SIG_HIGGSFIELD_KEY sur le serveur'
      : r.status === 403 ? 'crédits Higgsfield insuffisants'
        : r.status === 404 ? `Higgsfield ne connaît pas ce point d’entrée (${chemin})`
          : r.status === 422 || r.status === 400 ? `Higgsfield refuse la demande : ${typeof detail === 'string' ? detail : JSON.stringify(detail).slice(0, 200)}`
            : `Higgsfield : HTTP ${r.status}`;
    throw new HfError(r.status === 401 || r.status === 403 ? 502 : r.status === 404 ? 502 : 422, phrase);
  }

  return j || {};
}

/**
 * Dépose des octets chez Higgsfield et rend leur adresse publique : c'est la
 * seule façon de lui donner une image de départ (il ne prend pas un fichier
 * joint, il prend une URL).
 */
export async function hfDeposer(octets, type) {
  const { upload_url: vers, public_url: publique } = await hfJson('POST', '/files/generate-upload-url', { content_type: type });
  if (!vers || !publique) throw new HfError(502, 'Higgsfield n’a pas donné d’adresse de dépôt');
  const ctrl = new AbortController();
  const t = setTimeout(() => ctrl.abort(), 120000);
  let r;
  try {
    r = await fetch(vers, { method: 'PUT', headers: { 'content-type': type }, body: octets, signal: ctrl.signal });
  } catch (e) {
    throw new HfError(504, `dépôt chez Higgsfield interrompu : ${String((e && e.message) || e).slice(0, 160)}`);
  } finally { clearTimeout(t); }
  if (!r.ok) throw new HfError(502, `Higgsfield refuse le dépôt (HTTP ${r.status})`);

  return publique;
}

/** Lance une génération. Rend l'identifiant du lot de travaux. */
export async function hfGenerer(endpoint, params) {
  const j = await hfJson('POST', endpoint, { params });
  if (!j.id) throw new HfError(502, 'Higgsfield n’a pas rendu de numéro de travail');

  return String(j.id);
}

const HF_FINIS = new Set(['completed', 'failed', 'canceled', 'nsfw']);

/**
 * Attend la fin d'un lot et rend l'adresse de la vidéo.
 * `onTick` reçoit l'état à chaque tour : la régie s'en sert pour dire où on en est.
 */
export async function hfAttendre(jobSetId, { timeout = 600000, pas = 5000, onTick } = {}) {
  const debut = Date.now();
  for (;;) {
    const j = await hfJson('GET', `/v1/job-sets/${encodeURIComponent(jobSetId)}`, undefined, { timeout: 30000 });
    const jobs = Array.isArray(j.jobs) ? j.jobs : [];
    const etats = jobs.map((x) => String(x.status || ''));
    if (onTick) { try { onTick(etats); } catch { /* l'appelant se débrouille */ } }

    // « nsfw » d'abord : c'est un refus, pas une panne, et il se dit autrement.
    if (etats.includes('nsfw')) throw new HfError(422, 'Higgsfield a écarté ce décor (contenu jugé inapproprié) — changez de motif');
    if (etats.includes('failed')) throw new HfError(502, 'Higgsfield n’a pas pu faire ce décor');
    if (etats.includes('canceled')) throw new HfError(502, 'la génération a été annulée chez Higgsfield');
    const fini = jobs.find((x) => String(x.status) === 'completed' && x.results);
    if (fini) {
      const u = (fini.results.raw && fini.results.raw.url) || (fini.results.min && fini.results.min.url) || '';
      if (!u) throw new HfError(502, 'Higgsfield dit que c’est fini, sans donner de fichier');

      return String(u);
    }
    if (jobs.length && etats.every((e) => HF_FINIS.has(e))) throw new HfError(502, 'Higgsfield a fini sans rien rendre');
    if (Date.now() - debut > timeout) throw new HfError(504, `Higgsfield n’a pas fini en ${Math.round(timeout / 1000)} s`);
    await new Promise((ok) => setTimeout(ok, pas));
  }
}

/** Rapatrie la vidéo produite. Rend un Buffer ; 50 Mo au plus, comme une source. */
export async function hfTelecharger(url, { max = 50 * 1024 * 1024 } = {}) {
  const ctrl = new AbortController();
  const t = setTimeout(() => ctrl.abort(), 180000);
  let r;
  try { r = await fetch(url, { signal: ctrl.signal }); }
  catch (e) { throw new HfError(504, `téléchargement interrompu : ${String((e && e.message) || e).slice(0, 160)}`); }
  finally { clearTimeout(t); }
  if (!r.ok) throw new HfError(502, `le fichier de Higgsfield ne se lit pas (HTTP ${r.status})`);
  const buf = Buffer.from(await r.arrayBuffer());
  if (buf.length > max) throw new HfError(502, `le fichier rendu pèse ${Math.round(buf.length / 1048576)} Mo`);
  // Un MP4 porte sa boîte `ftyp` : on vérifie avant de le ranger comme une vidéo.
  if (buf.length < 1024 || buf.subarray(4, 8).toString('latin1') !== 'ftyp') {
    throw new HfError(502, 'ce que Higgsfield a rendu n’est pas un MP4');
  }

  return buf;
}
