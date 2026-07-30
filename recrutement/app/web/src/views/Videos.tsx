import { useState } from 'react'
import { RUBY, ABR, INK, MUT, FNT } from '../lib/theme'
import BackButton from '../components/BackButton'
import { api } from '../lib/api'
import type { Video } from '../lib/types'

export default function Videos({
  videos,
  onBack,
  onOpenQuiz,
  onWatched,
}: {
  videos: Video[]
  onBack: () => void
  onOpenQuiz: () => void
  onWatched: () => void
}) {
  const [sel, setSel] = useState(0)
  const [marking, setMarking] = useState(false)
  const v = videos[sel] || videos[0]
  const seen = videos.filter((vi) => vi.progress >= 100).length

  // Pas encore de fichiers vidéo : « lire » vaut lecture — la progression
  // est enregistrée (et le badge Curieux tombe à 3 vidéos vues).
  const watch = async () => {
    if (!v || v.locked || marking) return
    setMarking(true)
    try { await api.videoProgress(v.id, 100); onWatched() } catch { /* réessayable */ }
    setMarking(false)
  }

  if (!v) {
    return (
      <main className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '32px 28px 72px', animation: 'laUp .35s ease both' }}>
        <BackButton onClick={onBack} />
        <h1 style={{ fontWeight: 400, fontSize: '32px', letterSpacing: '-.02em', margin: '0 0 14px' }}>Vidéothèque</h1>
        <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: MUT, maxWidth: '52ch' }}>
          Les vidéos du parcours « Comment ça marche » seront bientôt disponibles ici.
        </p>
      </main>
    )
  }

  return (
    <main className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '32px 28px 72px', animation: 'laUp .35s ease both' }}>
      <BackButton onClick={onBack} />
      <div style={{ marginBottom: 26 }}>
        <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>Comment ça marche</p>
        <h1 style={{ fontWeight: 400, fontSize: '32px', letterSpacing: '-.02em', margin: 0 }}>Vidéothèque</h1>
      </div>

      <div className="la-cols" style={{ display: 'grid', gridTemplateColumns: '1.5fr 1fr', gap: 24, alignItems: 'start' }}>
        <div>
          <div style={{ position: 'relative', aspectRatio: '16/9', background: '#F4EFE8', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, display: 'flex', alignItems: 'center', justifyContent: 'center', overflow: 'hidden' }}>
            <img src={`img/${v.thumb}`} alt="" style={{ maxWidth: '44%', maxHeight: '70%', opacity: 0.9 }} />
            <button
              onClick={watch}
              title={v.progress >= 100 ? 'Vidéo vue' : 'Marquer comme vue'}
              aria-label={v.progress >= 100 ? 'Vidéo vue' : 'Regarder la vidéo'}
              style={{ position: 'absolute', inset: 0, margin: 'auto', width: 64, height: 64, borderRadius: '50%', background: v.progress >= 100 ? '#1A6629' : RUBY, border: 'none', cursor: v.progress >= 100 ? 'default' : 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', boxShadow: '0 10px 30px rgba(141,29,44,.35)', opacity: marking ? 0.6 : 1, transition: 'background .25s' }}
            >
              {v.progress >= 100
                ? <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" strokeWidth={2.4} strokeLinecap="round" strokeLinejoin="round"><path d="M5 13l4 4L19 7" /></svg>
                : <svg width="24" height="24" viewBox="0 0 24 24" fill="#fff"><path d="M8 5v14l11-7z" /></svg>}
            </button>
            <span style={{ position: 'absolute', bottom: 12, right: 12, background: 'rgba(35,34,32,.82)', color: '#fff', fontSize: '11px', padding: '3px 8px', borderRadius: 6 }}>{v.progress >= 100 ? 'Vu ✓' : v.duration}</span>
          </div>
          <h2 style={{ fontWeight: 400, fontSize: '22px', letterSpacing: '-.01em', margin: '18px 0 8px' }}>{v.title}</h2>
          <p style={{ fontSize: '14px', lineHeight: 1.6, color: MUT, margin: '0 0 20px', maxWidth: '56ch' }}>
            Une vidéo courte du parcours « Comment ça marche ». Regardez-la en entier, puis validez vos acquis avec un court quiz pour débloquer un badge.
          </p>
          <div style={{ display: 'flex', alignItems: 'center', gap: 16, background: '#F9EEF0', border: '1px solid rgba(141,29,44,.16)', borderRadius: 14, padding: '18px 20px', flexWrap: 'wrap' }}>
            <div style={{ flex: 1, minWidth: 180 }}>
              <div style={{ fontSize: '14px', fontWeight: 600, color: INK, marginBottom: 3 }}>Quiz express · 3 questions</div>
              <div style={{ fontSize: '12.5px', color: MUT }}>Réussissez pour gagner le badge « Connaisseur ».</div>
            </div>
            <button onClick={onOpenQuiz} className="la-cta" style={{ display: 'inline-flex', alignItems: 'center', gap: 8, background: ABR, color: '#6b4420', border: 'none', borderRadius: 999, padding: '12px 20px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s,gap .25s' }}>
              Commencer le quiz →
            </button>
          </div>
        </div>

        <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: 12 }}>
          <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: FNT, fontWeight: 500, padding: '8px 9px 10px' }}>{videos.length} vidéo{videos.length > 1 ? 's' : ''} · {seen} vue{seen > 1 ? 's' : ''}</div>
          {videos.map((vi, i) => {
            const on = i === sel && !vi.locked
            return (
              <div
                key={vi.title}
                onClick={() => !vi.locked && setSel(i)}
                style={{
                  display: 'flex',
                  gap: 12,
                  alignItems: 'center',
                  padding: 9,
                  borderRadius: 12,
                  cursor: vi.locked ? 'default' : 'pointer',
                  background: on ? '#F9EEF0' : 'transparent',
                  border: '1px solid ' + (on ? 'rgba(141,29,44,.22)' : 'transparent'),
                  opacity: vi.locked ? 0.55 : 1,
                  transition: 'background .2s',
                }}
              >
                <div style={{ width: 62, height: 44, borderRadius: 8, background: '#F4EFE8', flex: '0 0 auto', display: 'flex', alignItems: 'center', justifyContent: 'center', overflow: 'hidden' }}>
                  <img src={`img/${vi.thumb}`} alt="" style={{ maxWidth: '74%', maxHeight: '74%', opacity: 0.85 }} />
                </div>
                <div style={{ minWidth: 0, flex: 1 }}>
                  <div style={{ fontSize: '12.5px', fontWeight: 500, color: INK, lineHeight: 1.3 }}>{vi.title}</div>
                  <div style={{ height: 3, borderRadius: 999, background: '#F0EBE2', overflow: 'hidden', marginTop: 6 }}>
                    <div style={{ height: 3, borderRadius: 999, width: Math.max(vi.progress, 0) + '%', background: RUBY, marginTop: 0 }} />
                  </div>
                </div>
                <span style={{ fontSize: '10.5px', color: MUT, flex: '0 0 auto', whiteSpace: 'nowrap' }}>{vi.status}</span>
              </div>
            )
          })}
        </div>
      </div>
    </main>
  )
}
