import { ecransDe, menuRoute, navFor } from '../lib/navigation'
import type { NavGroup, Role, Route } from '../lib/navigation'
import { Portails, type Portail } from './Portails'
import { Rail, type RailDef } from './Rail'
import '../styles/rail.css'

interface SidebarProps {
  role: Role
  route: Route
  onNavigate: (route: Route) => void
  /** D'où vient l'identité, et qui est connecté. */
  account?: { via: 'erp' | 'dev' | 'service' | null; label: string | null; portails?: Portail[] }
  onLogin?: () => void
  onLogout?: () => void
}

/**
 * La définition du rail du Marketing (17/12/2026, rail commun des portails) : le menu de `navFor(role)` tel quel —
 * celui du siège comme celui du franchisé, qui garde son contenu et prend le dessin du rail —, une icône par entrée, et
 * pour une entrée à onglets la liste des écrans qu'elle porte (l'un d'eux ouvert l'allume, et l'écran « Usage des
 * portails » les range sous elle). L'action en tête (« Nouvelle campagne ») est celle du groupe qui la porte.
 */
export function railMarketing(role: Role, groupes: NavGroup[] = navFor(role)): RailDef {
  const action = groupes.find((g) => g.action)?.action
  return {
    portail: 'marketing',
    // Chemin relatif à la racine d'installation : l'application est servie sous /marketing, où « /img/logo.png »
    // désignerait la racine du domaine (Vite ne réécrit pas les URL écrites dans le JSX).
    logo: `${import.meta.env.BASE_URL}img/logo.png`,
    action: action ? { label: action.label, id: action.route } : undefined,
    groupes: groupes.map((g) => ({
      titre: g.label,
      items: g.items.map((entry) => {
        const ecrans = ecransDe(role, entry.route)
        return { id: entry.route, label: entry.label, ico: entry.icon, ecrans: ecrans.length > 1 ? ecrans : undefined }
      }),
    })),
  }
}

/** Le nom et le rôle du pied, lus dans le libellé de la session (« Sam Admin · réseau » → « Sam Admin », « Réseau »). */
function compteDe(label: string | null): { nom: string; role: string } {
  const [nom, ...reste] = (label ?? '').split(' · ')
  const role = reste.join(' · ')
  return { nom: nom.trim() || 'Connecté par l’ERP', role: role ? role.charAt(0).toUpperCase() + role.slice(1) : '' }
}

export default function Sidebar({ role, route, onNavigate, account, onLogin, onLogout }: SidebarProps) {
  const def = railMarketing(role)

  // Le sélecteur des portails (12/12/2026) : seulement pour un compte venu du cockpit par la connexion commune, avec ses
  // portails permis ; une connexion par l'ERP n'en a pas.
  if (account?.portails?.length) def.portails = <Portails courant="marketing" liste={account.portails} />

  // Qui est connecté, et comment. L'identité de développement se voit : elle ouvre le module à tout visiteur ; son nom
  // mène à la connexion par l'ERP.
  if (account?.via === 'erp') {
    def.compte = compteDe(account.label)
  } else if (account) {
    def.compte = {
      nom: account.via === 'dev' ? 'Identité de développement' : 'Accès sans connexion',
      role: onLogin ? 'Se connecter avec l’ERP' : '',
      onClick: onLogin,
    }
  }

  return (
    <Rail
      def={def}
      // Un onglet allume l'entrée qui le porte (« Hors du module » → « Contrôle des publications »).
      actif={menuRoute(role, route)}
      onNavigate={(id) => onNavigate(id as Route)}
      onQuitter={account?.via === 'erp' ? onLogout : undefined}
    />
  )
}
