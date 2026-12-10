import { useCallback, useEffect, useRef, useState } from 'react'
import './social.css'
import './hors-module.css'
import { dShort } from '../../lib/social/format'
import {
  emailHorsModule,
  gesteHorsModule,
  lireHorsModule,
  lirePublicationHorsModule,
  reglerHorsModule,
  relireHorsModule,
} from '../../lib/social/api-hors-module'
import type { EmailTrooper, EtatHorsModule, GesteHorsModule, PublicationHorsModule, ReglageHorsModule, VueHorsModule } from '../../lib/social/api-hors-module'
import Erreur, { TexteAvecRemedes } from '../../components/Erreur'

/**
 * Contrôle des publications — les posts publiés hors du module sur les Pages des boutiques (maquette du 09/12/2026,
 * six points validés par Sam le 10/12). Le guet du serveur (api/social/src/horsmodule.php) relit les Pages et les
 * comptes Instagram des boutiques toutes les heures ; une publication qui ne vient pas du module est retirée après le
 * délai de grâce — seulement si le retrait automatique est allumé (éteint d'office) —, puis le Cockpit note le fil du
 * franchisé et envoie l'e-mail de Trooper. L'écran montre ce qui est vu, ce qui sera retiré et quand, et permet de
 * garder une publication (exception) ou de la retirer tout de suite.
 */

type Filtre = 'attente' | 'retire' | 'garde' | 'erreur' | 'tous'

const dt = (x: string | null | undefined) => (x ? `${dShort(String(x).slice(0, 10))} · ${String(x).slice(11, 16)}` : '—')
const reseau = (c: string) => (c === 'instagram' ? 'Instagram' : 'Facebook')

/** « Retrait dans 21 h », « dans 40 min », ou l'heure quand c'est loin. */
function dans(x: string, maintenant: string): string {
  const ms = Date.parse(x.replace(' ', 'T')) - Date.parse(maintenant.replace(' ', 'T'))
  if (!Number.isFinite(ms)) return dt(x)
  if (ms <= 0) return 'Retrait au prochain passage'
  const min = Math.round(ms / 60000)
  return min < 60 ? `Retrait dans ${min} min` : min < 48 * 60 ? `Retrait dans ${Math.round(min / 60)} h` : `Retrait le ${dt(x)}`
}

function etatDe(p: PublicationHorsModule, r: ReglageHorsModule | null, maintenant: string): [string, string] {
  const e: EtatHorsModule = p.etat
  if (e === 'en_cours') return ['is-attente', 'Retrait en cours…']
  if (e === 'attente') return r?.actif ? ['is-attente', dans(p.retraitLe, maintenant)] : ['is-pause', 'À retirer · retrait éteint']
  if (e === 'retire') return ['is-retire', `✓ Retiré le ${dShort(String(p.traiteLe ?? '').slice(0, 10))}`]
  if (e === 'garde') return ['is-garde', p.par === 'automatique' ? 'Exception · partage' : 'Gardé (exception)']
  return ['is-erreur', '⚠ Non retiré']
}

function source(p: PublicationHorsModule): string {
  const bits = [p.type || 'Publication']
  if (p.etat === 'retire') bits.push(p.avis === 'ok' ? 'noté au fil' : p.avis === 'erreur' ? 'fil et e-mail à refaire' : 'fil et e-mail en attente')
  if (p.etat === 'erreur' && p.motif) bits.push(p.motif)
  if (p.etat === 'garde' && p.motif) bits.push(p.motif)
  return bits.join(' · ')
}

export default function HorsModuleView() {
  const [d, setD] = useState<VueHorsModule | null>(null)
  const [err, setErr] = useState('')
  const [busy, setBusy] = useState(false)
  const [filtre, setFiltre] = useState<Filtre>('attente')
  const [sel, setSel] = useState<PublicationHorsModule | null>(null)
  const [mail, setMail] = useState<EmailTrooper | null>(null)
  const [mailErr, setMailErr] = useState('')
  const [toast, setToast] = useState('')
  const tt = useRef<number | undefined>(undefined)
  const busyRef = useRef(false)

  const annoncer = useCallback((m: string) => {
    window.clearTimeout(tt.current)
    setToast(m)
    tt.current = window.setTimeout(() => setToast(''), 4200)
  }, [])
  useEffect(() => () => window.clearTimeout(tt.current), [])

  const charger = useCallback(() => {
    lireHorsModule()
      .then((v) => {
        setD(v)
        setErr('')
      })
      .catch((e: unknown) => setErr(e instanceof Error ? e.message : 'erreur'))
  }, [])
  useEffect(() => {
    charger()
  }, [charger])

  // Une ligne choisie : relue avec sa capture.
  const ouvrir = (p: PublicationHorsModule) => {
    setSel(p)
    lirePublicationHorsModule(p.id)
      .then((x) => setSel((s) => (s && s.id === p.id ? x.publication : s)))
      .catch(() => {})
  }

  const occupe = async <T,>(f: () => Promise<T>): Promise<T | undefined> => {
    if (busyRef.current) return undefined
    busyRef.current = true
    setBusy(true)
    try {
      return await f()
    } catch (e: unknown) {
      annoncer(e instanceof Error ? e.message : 'erreur')
      return undefined
    } finally {
      busyRef.current = false
      setBusy(false)
    }
  }

  const regler = (patch: Partial<ReglageHorsModule>, ok: string) =>
    occupe(async () => {
      setD(await reglerHorsModule(patch))
      annoncer(ok)
    })

  const relire = () =>
    occupe(async () => {
      const v = await relireHorsModule()
      setD(v)
      const g = v.guet
      annoncer(
        g.erreurs.length && !g.lus
          ? `Lecture en échec : ${g.erreurs[0]}`
          : `${g.comptes} compte${g.comptes > 1 ? 's' : ''} relu${g.comptes > 1 ? 's' : ''} · ${g.nouveaux} nouvelle${g.nouveaux > 1 ? 's' : ''} publication${g.nouveaux > 1 ? 's' : ''} hors module` +
            (v.retraits.retires ? ` · ${v.retraits.retires} retirée${v.retraits.retires > 1 ? 's' : ''}` : ''),
      )
    })

  const geste = (p: PublicationHorsModule, g: GesteHorsModule, ok: string, corps: Record<string, unknown> = {}) =>
    occupe(async () => {
      const x = await gesteHorsModule(p.id, g, corps)
      setSel((s) => (s && s.id === p.id ? { ...x.publication, capture: s.capture } : s))
      charger()
      annoncer(x.publication.etat === 'erreur' && g === 'retirer' ? `Retrait refusé : ${x.publication.motif ?? ''}` : ok)
    })

  const retirer = (p: PublicationHorsModule) => {
    if (!window.confirm(`Retirer maintenant cette publication de la Page ${reseau(p.canal)} de ${p.compteNom} ?\n\nElle sera supprimée chez Meta (c’est définitif) ; le franchisé recevra l’e-mail de Trooper et le fil sera noté.`)) return
    geste(p, 'retirer', 'Publication retirée · fil et e-mail envoyés au Cockpit')
  }
  const garder = (p: PublicationHorsModule) => {
    const motif = window.prompt('Garder cette publication (exception). Pourquoi ? (facultatif)', '')
    if (motif === null) return
    geste(p, 'garder', 'Publication gardée (exception)', { motif })
  }

  const voirEmail = (p: PublicationHorsModule) => {
    setMail(null)
    setMailErr('')
    setMail({ sujet: '…', html: '', a: [], copie: [], ia: false, langue: 'fr' })
    emailHorsModule(p.id)
      .then(setMail)
      .catch((e: unknown) => {
        setMail(null)
        setMailErr(e instanceof Error ? e.message : 'erreur')
      })
  }
  useEffect(() => {
    if (!mail) return
    const f = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setMail(null)
    }
    window.addEventListener('keydown', f)
    return () => window.removeEventListener('keydown', f)
  }, [mail])

  const r = d?.reglage ?? null
  const k = d?.kpi
  const nomShop = (id: string) => d?.boutiques.find((b) => b.id === id)?.name ?? id
  const lignes = (d?.lignes ?? []).filter((p) =>
    filtre === 'tous' ? true : filtre === 'attente' ? p.etat === 'attente' || p.etat === 'en_cours' : p.etat === filtre,
  )
  const compte = (f: Filtre) =>
    (d?.lignes ?? []).filter((p) => (f === 'tous' ? true : f === 'attente' ? p.etat === 'attente' || p.etat === 'en_cours' : p.etat === f)).length
  const guet = d?.guet ?? null
  const relueIl = guet?.le ? dt(guet.le) : null

  return (
    <div className="social-native hm">
      <div className="filters">
        <div className="filters__row">
          <span className="muted social-native__periode">Pages Facebook et comptes Instagram des boutiques · publications faites hors du module Social</span>
          <span className="media__spacer" />
          <button type="button" className={`btn btn--primary${busy ? ' is-busy' : ''}`} onClick={relire} disabled={!d}>
            {busy ? 'Un instant…' : '↻ Relire les Pages'}
          </button>
        </div>
      </div>

      {!d && !err ? <p className="muted">Lecture des publications…</p> : null}
      {err ? <Erreur>{err}</Erreur> : null}

      {d && r && k ? (
        <>
          <div className="kpi-row hm__tuiles">
            {(
              [
                ['À retirer', k.aRetirer, r.actif ? `délai de grâce de ${r.delaiH} h en cours` : 'retrait automatique éteint'],
                ['Retirés ce mois', k.retiresMois, 'fil et e-mail de Trooper'],
                ['Gardés (exception)', k.gardes, 'partages de la marque compris'],
                ['Échecs', k.echecs, k.echecs ? 'refusés par Meta : à réessayer' : 'aucun'],
              ] as [string, number, string][]
            ).map(([label, v, note]) => (
              <div key={label} className="kpi">
                <div className="kpi__label">{label}</div>
                <div className="kpi__value">{v}</div>
                <div className="kpi__note">{note}</div>
              </div>
            ))}
          </div>

          <div className="hm__regle">
            <button
              type="button"
              className={`hm__bascule${r.actif ? ' is-on' : ''}`}
              aria-pressed={r.actif}
              disabled={busy}
              onClick={() => {
                if (!r.actif && !window.confirm(`Allumer le retrait automatique ?\n\nToute publication faite hors du module sur la Page d’une boutique depuis le ${r.depuis ? dShort(r.depuis) : 'jour même'} sera supprimée chez Meta ${r.delaiH} h après sa détection, et le franchisé recevra l’e-mail de Trooper.`)) return
                regler({ actif: !r.actif }, r.actif ? 'Retrait automatique éteint : rien ne sera plus retiré' : 'Retrait automatique allumé')
              }}
            >
              <span className={`hm__sw${r.actif ? ' is-on' : ''}`} />
              Retrait automatique
            </button>
            <span className="hm__sep" />
            <label>
              Délai de grâce
              <input
                type="number"
                min={1}
                max={168}
                defaultValue={r.delaiH}
                key={`d${r.delaiH}`}
                aria-label="Délai de grâce en heures"
                onBlur={(e) => {
                  const v = Number(e.target.value)
                  if (v && v !== r.delaiH) regler({ delaiH: v }, `Délai de grâce : ${v} h`)
                }}
              />
              h
            </label>
            <span className="hm__sep" />
            <button
              type="button"
              className={`hm__bascule${r.instagram ? ' is-on' : ''}`}
              aria-pressed={r.instagram}
              disabled={busy}
              onClick={() => regler({ instagram: !r.instagram }, r.instagram ? 'Instagram n’est plus contrôlé' : 'Instagram contrôlé')}
            >
              <span className={`hm__sw${r.instagram ? ' is-on' : ''}`} />
              Instagram
            </button>
            <span className="hm__sep" />
            <label>
              Posts publiés depuis le
              <input
                type="date"
                defaultValue={r.depuis ?? ''}
                key={`p${r.depuis ?? ''}`}
                max={d.maintenant.slice(0, 10)}
                aria-label="Date de départ"
                onBlur={(e) => {
                  if (e.target.value && e.target.value !== r.depuis) regler({ depuis: e.target.value }, `Date de départ : ${dShort(e.target.value)}`)
                }}
              />
            </label>
            <span className="muted">· contrôle toutes les heures{relueIl ? ` · relu le ${relueIl}` : ''}</span>
          </div>

          {!d.metaConfigure ? (
            <div className="hm__eteint is-erreur">
              <TexteAvecRemedes texte="Connexion à Meta non faite : la clé d’accès se saisit dans Paramètres → API Meta → Clés d’accès Meta." />
            </div>
          ) : !r.actif ? (
            <div className="hm__eteint">
              Retrait automatique éteint : les Pages sont relues et les publications hors module listées, rien n’est supprimé. « Retirer » reste possible à la main.
            </div>
          ) : null}
          {guet && guet.erreurs.length ? (
            <div className="hm__eteint is-erreur">
              Lecture incomplète : {guet.erreurs.slice(0, 3).join(' · ')}
              {guet.erreurs.length > 3 ? ` · et ${guet.erreurs.length - 3} autre(s)` : ''}
            </div>
          ) : null}

          <div className="hm__puces" role="tablist">
            {(
              [
                ['attente', 'À retirer'],
                ['retire', 'Retirés'],
                ['garde', 'Gardés'],
                ['erreur', 'Échecs'],
                ['tous', 'Tous'],
              ] as [Filtre, string][]
            ).map(([f, label]) => (
              <button
                key={f}
                type="button"
                role="tab"
                aria-selected={filtre === f}
                className={`filter${filtre === f ? ' is-on' : ''}`}
                onClick={() => setFiltre(f)}
              >
                {label} · {compte(f)}
              </button>
            ))}
          </div>

          <div className="hm__corps">
            <div className="hm__table">
              <div className="hm__tr is-th">
                <span className="hm__c-res">Réseau</span>
                <span className="hm__c-post">Publication</span>
                <span className="hm__c-bout">Boutique</span>
                <span className="hm__c-quand">Publiée</span>
                <span className="hm__c-etat">État</span>
                <span className="hm__c-act" />
              </div>
              {lignes.length === 0 ? (
                <div className="hm__vide">
                  {filtre === 'attente' ? 'Aucune publication hors module à retirer.' : 'Rien ici pour les 60 derniers jours.'}
                </div>
              ) : null}
              {lignes.map((p) => {
                const [cl, lab] = etatDe(p, r, d.maintenant)
                return (
                  <div
                    key={p.id}
                    className={`hm__tr${sel?.id === p.id ? ' is-sel' : ''}`}
                    role="button"
                    tabIndex={0}
                    onClick={() => ouvrir(p)}
                    onKeyDown={(e) => {
                      if (e.key === 'Enter') ouvrir(p)
                    }}
                  >
                    <span className="hm__c-res">
                      <span className="hm__reseau">{reseau(p.canal)}</span>
                    </span>
                    <span className="hm__c-post">
                      <span className="hm__vign">{p.image ? <img src={p.image} alt="" loading="lazy" onError={(e) => (e.currentTarget.style.display = 'none')} /> : null}</span>
                      <span className="hm__txt">
                        <div className="hm__t">{p.titre}</div>
                        <div className="hm__s">{source(p)}</div>
                      </span>
                    </span>
                    <span className="hm__c-bout">{nomShop(p.shop)}</span>
                    <span className="hm__c-quand">{dt(p.publieLe)}</span>
                    <span className="hm__c-etat">
                      <span className={`hm__etat ${cl}`} title={p.etat === 'erreur' ? (p.motif ?? '') : undefined}>
                        {lab}
                      </span>
                    </span>
                    <span className="hm__c-act" onClick={(e) => e.stopPropagation()}>
                      {p.etat === 'attente' ? (
                        <>
                          <button type="button" className="btn btn--sm" disabled={busy} onClick={() => garder(p)}>
                            Garder
                          </button>
                          <button type="button" className="btn btn--sm" disabled={busy} onClick={() => retirer(p)}>
                            Retirer
                          </button>
                        </>
                      ) : p.etat === 'erreur' ? (
                        <button type="button" className="btn btn--sm" disabled={busy} onClick={() => retirer(p)}>
                          Réessayer
                        </button>
                      ) : p.etat === 'retire' ? (
                        <button type="button" className="btn btn--sm" onClick={() => ouvrir(p)}>
                          Voir la capture
                        </button>
                      ) : p.etat === 'garde' ? (
                        <button type="button" className="btn btn--sm" disabled={busy} onClick={() => geste(p, 'reprendre', 'De nouveau à retirer (le délai de grâce repart)')}>
                          Reprendre
                        </button>
                      ) : null}
                    </span>
                  </div>
                )
              })}
            </div>

            {sel ? (
              <aside className="hm__tiroir" aria-label="Publication choisie">
                <h3>
                  {nomShop(sel.shop)} · {reseau(sel.canal)}
                </h3>
                <div className="muted" style={{ fontSize: 12 }}>
                  Publiée le {dt(sel.publieLe)} · hors module
                </div>
                <div className="hm__apercu">
                  {sel.capture ? <img src={sel.capture} alt="Capture de la publication" /> : sel.image && sel.etat !== 'retire' ? <img src={sel.image} alt="" /> : null}
                  <div className="hm__apercu-texte">{sel.texte || <span className="muted">(sans texte)</span>}</div>
                </div>
                <div className="hm__pourquoi">
                  Ni dans le calendrier de Social, ni un repost, ni une publication de Trooper, ni une publicité du réseau.
                </div>
                <div className="hm__lgn">
                  <span>Capture gardée</span>
                  <span>{sel.aCapture ? '✓ image + texte' : 'texte seul'}</span>
                </div>
                {sel.etat === 'attente' || sel.etat === 'en_cours' ? (
                  <div className="hm__lgn">
                    <span>Retrait prévu</span>
                    <span>{r.actif ? dt(sel.retraitLe) : 'retrait automatique éteint'}</span>
                  </div>
                ) : null}
                {sel.etat === 'retire' ? (
                  <>
                    <div className="hm__lgn">
                      <span>Retirée</span>
                      <span>
                        {dt(sel.traiteLe)}
                        {sel.par ? ` · ${sel.par}` : ''}
                      </span>
                    </div>
                    <div className="hm__lgn">
                      <span>Fil et e-mail</span>
                      <span>{sel.avisDetail ?? 'en attente du Cockpit'}</span>
                    </div>
                  </>
                ) : (
                  <>
                    <div className="hm__lgn">
                      <span>E-mail au franchisé</span>
                      <span>après le retrait</span>
                    </div>
                    <div className="hm__lgn">
                      <span>Fil du franchisé</span>
                      <span>après le retrait</span>
                    </div>
                  </>
                )}
                {sel.motif ? (
                  <div className="hm__lgn">
                    <span>{sel.etat === 'erreur' ? 'Refus de Meta' : 'Motif'}</span>
                    <span>{sel.motif}</span>
                  </div>
                ) : null}
                {sel.permalink && sel.etat !== 'retire' ? (
                  <div className="hm__lgn">
                    <span>Sur la Page</span>
                    <span>
                      <a href={sel.permalink} target="_blank" rel="noreferrer">
                        Ouvrir ↗
                      </a>
                    </span>
                  </div>
                ) : null}
                <div className="hm__gestes">
                  {sel.etat === 'attente' ? (
                    <>
                      <button type="button" className="btn" disabled={busy} onClick={() => garder(sel)}>
                        Garder (exception)
                      </button>
                      <button type="button" className="btn btn--primary" disabled={busy} onClick={() => retirer(sel)}>
                        Retirer maintenant
                      </button>
                    </>
                  ) : null}
                  {sel.etat === 'erreur' ? (
                    <button type="button" className="btn btn--primary" disabled={busy} onClick={() => retirer(sel)}>
                      Réessayer le retrait
                    </button>
                  ) : null}
                  {sel.etat === 'retire' && sel.avis !== 'ok' ? (
                    <button type="button" className="btn btn--primary" disabled={busy} onClick={() => geste(sel, 'prevenir', 'Fil et e-mail envoyés au Cockpit')}>
                      Refaire le fil et l’e-mail
                    </button>
                  ) : null}
                  {sel.etat !== 'garde' ? (
                    <button type="button" className="btn" onClick={() => voirEmail(sel)}>
                      👁 Voir l’e-mail de Trooper
                    </button>
                  ) : null}
                </div>
                {mailErr ? <Erreur inline>{mailErr}</Erreur> : null}
              </aside>
            ) : null}
          </div>
        </>
      ) : null}

      {mail ? (
        <div className="hm__mail-fond" onClick={() => setMail(null)}>
          <div className="hm__mail" role="dialog" aria-label="E-mail de Trooper" onClick={(e) => e.stopPropagation()}>
            <div className="hm__mail-tete">
              <div>
                <b>De</b>Trooper · L’Atelier By
              </div>
              <div>
                <b>À</b>
                {mail.a.length ? mail.a.join(', ') : 'aucune adresse (fiche du magasin dans le Cockpit)'}
                {mail.copie.length ? ` · copie : ${mail.copie.join(', ')}` : ''}
              </div>
              <div>
                <b>Objet</b>
                {mail.sujet}
              </div>
            </div>
            {mail.html ? <iframe title="Aperçu de l’e-mail" sandbox="" srcDoc={mail.html} /> : <p className="hm__vide">Trooper écrit l’e-mail…</p>}
            <div className="hm__mail-pied">
              <span>
                Aperçu · rien n’est envoyé · {mail.ia ? 'texte rédigé par l’IA' : 'texte fixe (l’IA n’a pas répondu)'} · {mail.langue === 'nl' ? 'néerlandais' : 'français'}
              </span>
              <button type="button" className="btn btn--sm" onClick={() => setMail(null)}>
                Fermer
              </button>
            </div>
          </div>
        </div>
      ) : null}

      {toast ? <div className="hm__toast" role="status">{toast}</div> : null}
    </div>
  )
}
