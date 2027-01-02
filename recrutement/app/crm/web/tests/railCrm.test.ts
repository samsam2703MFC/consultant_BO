// Le rail commun du Recrutement (17/12/2026) : un signet vers un écran devenu onglet ouvre cet onglet, l'entrée qui le
// porte allumée (Review Focus 1). Lancer : node --test --experimental-strip-types tests/*.test.ts
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { lireRoute, vueDeRoute } from '../src/route.ts'
import { ECRANS_AGENCES, ecranDe, entreeAllumee, railRecrutement } from '../src/railCrm.ts'

/** L'entrée allumée par une adresse, comme au chargement (lireRoute → vueDeRoute → ecranDe → la règle de Rail.tsx). */
function allumeePar(hash: string, portee = 'vivants'): { vue: string | null; ecran: string; entree: string | null } {
  const r = lireRoute(hash)
  const vue = r ? vueDeRoute(r) : null
  const p = r?.page === 'nouveaux' || r?.page === 'questionnaires' ? r.page : portee
  const ecran = vue ? ecranDe(vue, p) : ''
  return { vue, ecran, entree: entreeAllumee(railRecrutement({}), ecran) }
}

test('Agences porte trois onglets : agences, retours, biens', () => {
  assert.deepEqual(ECRANS_AGENCES, ['agences', 'retours', 'biens'])
  const ag = railRecrutement({}).flatMap((g) => g.items).find((it) => it.id === 'agences')
  assert.deepEqual(ag?.ecrans, ['agences', 'retours', 'biens'])
})

test('le signet #/retours ouvre l’onglet Retours, « Agences » allumée', () => {
  assert.deepEqual(allumeePar('#/retours'), { vue: 'retours', ecran: 'retours', entree: 'agences' })
})

test('les anciennes adresses des écrans devenus onglets', () => {
  assert.deepEqual(allumeePar('#/retours-agences'), { vue: 'retours', ecran: 'retours', entree: 'agences' })
  assert.deepEqual(allumeePar('#/biens-proposes'), { vue: 'biens', ecran: 'biens', entree: 'agences' })
  assert.deepEqual(allumeePar('#/biens-proposes/annonces'), { vue: 'biens', ecran: 'biens', entree: 'agences' })
  assert.deepEqual(allumeePar('#/biens'), { vue: 'biens', ecran: 'biens', entree: 'agences' })
  assert.deepEqual(allumeePar('#/agences/12'), { vue: 'agences', ecran: 'agences', entree: 'agences' })
})

test('les autres signets gardent leur entrée', () => {
  assert.equal(allumeePar('#/candidats').entree, 'parcours')
  assert.equal(allumeePar('#/nouveaux').entree, 'nouveaux')
  assert.equal(allumeePar('#/questionnaires/tous').entree, 'questionnaires')
  assert.equal(allumeePar('#/emplacements/carte').entree, 'emplacements')
  assert.equal(allumeePar('#/emplacements').entree, 'emplacements')
  assert.equal(allumeePar('#/localisations').entree, 'lieux')
  assert.equal(allumeePar('#/contrats/conditions').entree, 'contrats')
  assert.equal(allumeePar('#/parametres/meta').entree, 'settings')
  assert.equal(allumeePar('#/guides').entree, 'franchises')
  // Un écran hors du rail (ouvert par un lien) n'allume rien, et compte sous sa propre clé.
  assert.deepEqual(allumeePar('#/countdown/3'), { vue: 'countdown', ecran: 'countdown', entree: null })
})

test('le rail : les groupes de l’annexe, dans l’ordre, Administration en dernier', () => {
  const g = railRecrutement({})
  assert.deepEqual(g.map((x) => x.titre), ['Candidats', 'Acquisition', 'Développement', 'Dossiers', 'Administration'])
  assert.deepEqual(g.map((x) => x.items.map((it) => it.label)), [
    ['Candidats', 'Nouveaux', 'Questionnaires', 'Rendez-vous', 'Messagerie'],
    ['Leads', 'Commerciaux', 'Newsletters', 'Analyse'],
    ['Étude de faisabilité', 'Assistant expansion', 'Agences', 'Emplacements', 'Localisations', 'Réseau'],
    ['Candidats franchisés', 'Contrats', 'Fichiers', 'Documents', 'Application mobile'],
    ['Paramètres', 'Aide'],
  ])
  // Aucun lien vers une autre application : la liste des portails y mène.
  assert.equal(g.flatMap((x) => x.items).some((it) => it.ext || /↗/.test(it.label)), false)
})

test('les clés : [A-Za-z0-9_-], et recrutement-<écran> tient dans 40 caractères', () => {
  for (const it of railRecrutement({}).flatMap((g) => g.items)) {
    for (const k of [it.id, ...(it.ecrans ?? [])]) {
      assert.match(k, /^[A-Za-z0-9_-]{1,28}$/)
      assert.ok(('recrutement-' + k).length <= 40)
    }
  }
})

test('les compteurs d’aujourd’hui restent, en chiffres ; rien à 0', () => {
  const n = (g: ReturnType<typeof railRecrutement>, id: string) => g.flatMap((x) => x.items).find((it) => it.id === id)?.n
  const g = railRecrutement({ parcours: 6, nouveaux: 3, agences: 2, settings: 0 })
  assert.equal(n(g, 'parcours'), 6)
  assert.equal(n(g, 'nouveaux'), 3)
  assert.equal(n(g, 'agences'), 2)
  assert.equal(n(g, 'settings'), 0)
  assert.equal(n(g, 'leads'), undefined)
})

test('ecranDe : Nouveaux et Questionnaires sont des écrans à part du Parcours', () => {
  assert.equal(ecranDe('parcours', 'vivants'), 'parcours')
  assert.equal(ecranDe('parcours', 'atraiter'), 'parcours')
  assert.equal(ecranDe('parcours', 'nouveaux'), 'nouveaux')
  assert.equal(ecranDe('parcours', 'questionnaires'), 'questionnaires')
  assert.equal(ecranDe('retours', 'nouveaux'), 'retours')
})

test('la teinte du rail s’accroche à la place de l’entrée : Nouveaux 2e, Questionnaires 3e du 1er groupe', () => {
  // styles.css colore `.sidebar__group:first-child .sidebar__item:nth-of-type(2|3)` (or, vert) : Rail.tsx ne pose pas
  // d'identifiant sur ses entrées. Déplacer l'une des deux ici = déplacer la couleur dans le rail.
  const g = railRecrutement({})
  assert.equal(g[0].titre, 'Candidats')
  assert.equal(g[0].items[1].id, 'nouveaux')
  assert.equal(g[0].items[2].id, 'questionnaires')
})
