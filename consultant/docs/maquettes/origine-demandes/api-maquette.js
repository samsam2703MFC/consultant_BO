/* Le client d'API de la maquette : rien ne part, rien ne s'écrit (l'écriture demandée est notée dans MQ_ECRITS, pour les
 * vérifications de verifier.cjs). Les lectures rendent ce que la page a posé. */
export async function readOne(path){ return (window.MQ_LECTURES || {})[path] || null; }
export async function write(src, methode, path, corps){ (window.MQ_ECRITS = window.MQ_ECRITS || []).push({ methode, path, corps }); return { ok: false, error: 'maquette : rien ne s’écrit' }; }
