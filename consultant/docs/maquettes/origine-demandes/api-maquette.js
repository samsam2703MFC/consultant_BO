/* Le client d'API de la maquette : rien ne part, rien ne s'écrit. Les lectures rendent ce que la page a posé. */
export async function readOne(path){ return (window.MQ_LECTURES || {})[path] || null; }
export async function write(){ return { ok: false, error: 'maquette : rien ne s’écrit' }; }
