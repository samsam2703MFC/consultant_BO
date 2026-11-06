/**
 * La tablette du magasin a DÉMÉNAGÉ (lot 5 de la fusion « Manuel du réseau », 6 nov. 2026) : le client veut UNE
 * SEULE tablette par magasin, celle du Cockpit › Formation (sop/tablette.html) — le PIN du MAGASIN ouvre l'appareil
 * (le même qu'ici : les magasins du CRM y sont repris avec leur PIN), puis le PIN de l'employé signe ; « Ma journée »,
 * le pas à pas des standards, lu / quiz / vu faire.
 *
 * Cette page (/crm/manuel/, l'ancienne application installée sur les tablettes) ne fait plus que le dire et y mener.
 * `GET /mo/demenage` donne l'adresse (mo_guide_base + sop/tablette.html) et, si l'appareil a encore sa session du
 * CRM, son magasin : le lien pré-choisit sa boutique (?shop=). Plus aucune session n'est ouverte ici.
 * Serveur : app/crm/api/lib/manuel.php (mo_demenage).
 */
import { useEffect, useState } from 'react'

const API = '../api'
const CLE_JETON = 'atelierby.manuel.jeton'
type Demenage = { tablette: string; lien: string; magasin: string | null }

export default function AppManuel() {
  const [d, setD] = useState<Demenage | null>(null)
  const [erreur, setErreur] = useState(false)

  async function lire() {
    setErreur(false)
    const h: Record<string, string> = {}
    try { const j = localStorage.getItem(CLE_JETON); if (j) h['X-App-Token'] = j } catch { /* stockage fermé : pas de magasin pré-choisi */ }
    try {
      const r = await fetch(`${API}/mo/demenage`, { headers: h, credentials: 'include' })
      const x = (await r.json().catch(() => null)) as Demenage | null
      if (r.ok && x && typeof x.lien === 'string' && /^https?:\/\//.test(x.lien)) setD(x)
      else setErreur(true)
    } catch { setErreur(true) }
  }
  useEffect(() => { lire() }, [])

  return (
    <main className="dm">
      <div className="dm-carte">
        <img src="../img/logo.png" alt="L'Atelier By" className="dm-logo" />
        <section lang="fr">
          <h1>La tablette du magasin a déménagé</h1>
          <p>Le manuel et les standards sont maintenant sur la tablette du Cockpit. Le PIN du magasin reste le même ; chaque employé s’identifie ensuite avec son PIN.</p>
        </section>
        <section lang="nl" className="dm-nl">
          <h2>De tablet van de winkel is verhuisd</h2>
          <p>Het handboek en de standaarden staan nu op de tablet van de Cockpit. De pincode van de winkel blijft dezelfde; daarna meldt elke medewerker zich aan met zijn pincode.</p>
        </section>
        {d?.magasin && <p className="dm-mag"><span>Magasin · Winkel</span>{d.magasin}</p>}
        {d && <a className="dm-bt" href={d.lien}>Ouvrir la nouvelle tablette · Nieuwe tablet openen</a>}
        {!d && !erreur && <p className="dm-attente">…</p>}
        {!d && erreur && (
          <div className="dm-erreur">
            <p>Pas de connexion · Geen verbinding</p>
            <button type="button" className="dm-bt dm-bt--sec" onClick={lire}>Réessayer · Opnieuw</button>
          </div>
        )}
        {d && (
          <p className="dm-pied">
            <span lang="fr">Ajoutez la nouvelle adresse à l’écran d’accueil de la tablette.</span>{' '}
            <span lang="nl">Zet het nieuwe adres op het beginscherm van de tablet.</span>
            <span className="dm-url">{d.tablette}</span>
          </p>
        )}
      </div>
    </main>
  )
}
