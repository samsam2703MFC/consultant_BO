import {
  apercuEditeur,
  demanderPropositions,
  ecouteAssistant,
  illustrationsEditeur,
  lireAssistant,
  produitsEditeur,
  programmerEditeur,
  pubEditeur,
  voixAssistant,
} from './api'
import type {
  ApercuSiege,
  ApiEditeur,
  EtatEditeur,
  Illustrations,
  MagasinEditeur,
  MagasinProposition,
  ProduitsSiege,
  Programmation,
  PropositionSiege,
  PubEditeur,
  ReponseSiege,
} from '../social/api-trooper-siege'

/**
 * L'éditeur unique dans l'espace boutique (17/12/2026, maquette docs/maquettes/editeur-unique-magasin) : l'écran du
 * siège (src/views/social/TrooperSiege.tsx), bloqué sur la boutique de la session et sa langue. Sa Page Facebook
 * seulement : ni Instagram, ni Page de la marque (le serveur refuse Instagram). Les règles du réseau restent.
 */
export function apiMagasin(): ApiEditeur {
  let magasin: MagasinEditeur | null = null
  const sienne = (): MagasinProposition[] =>
    magasin ? [{ id: magasin.id, nom: magasin.nom, langue: magasin.langue, ok: magasin.facebook, raison: magasin.facebook ? null : 'pas de Page Facebook reliée' }] : []
  return {
    mode: 'magasin',
    lire: async () => {
      const x = await lireAssistant<EtatEditeur>()
      magasin = x.magasin ?? null
      const m = magasin ? [{ id: magasin.id, nom: magasin.nom, langues: [magasin.langue], langue: magasin.langue, facebook: magasin.facebook, instagram: false }] : []
      return { ...x, magasins: m, instagramUnique: false }
    },
    demander: async (corps) => {
      const r = await demanderPropositions<ReponseSiege>(corps)
      return { ...r, propositions: (r.propositions || []).map((p) => ({ ...p, magasins: sienne() })) }
    },
    apercu: (proposition) => apercuEditeur<ApercuSiege>(proposition),
    produits: () => produitsEditeur<ProduitsSiege>(),
    illustrations: (produit) => illustrationsEditeur<Illustrations>(produit),
    programmer: (propositions: PropositionSiege[]) => programmerEditeur<Programmation>(propositions),
    pub: () => pubEditeur<PubEditeur>(),
    voix: voixAssistant,
    ecoute: ecouteAssistant,
  }
}
