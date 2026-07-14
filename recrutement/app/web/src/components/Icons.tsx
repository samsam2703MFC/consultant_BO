import type { CSSProperties } from 'react'

type P = { size?: number; stroke?: string; width?: number; style?: CSSProperties }

const svg = (
  children: React.ReactNode,
  { size = 24, stroke = 'currentColor', width = 1.6, style }: P,
) => (
  <svg
    width={size}
    height={size}
    viewBox="0 0 24 24"
    fill="none"
    stroke={stroke}
    strokeWidth={width}
    strokeLinecap="round"
    strokeLinejoin="round"
    style={style}
  >
    {children}
  </svg>
)

export const Lock = (p: P) =>
  svg(
    <>
      <rect x="5" y="11" width="14" height="9" rx="2" />
      <path d="M8 11V8a4 4 0 0 1 8 0v3" />
    </>,
    { width: 1.7, ...p },
  )

export const Check = (p: P) => svg(<path d="M5 12.5l4 4L19 7" />, { width: 2.1, ...p })

export const Bell = (p: P) =>
  svg(
    <>
      <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9" />
      <path d="M13.7 21a2 2 0 0 1-3.4 0" />
    </>,
    p,
  )

export const Clock = (p: P) =>
  svg(
    <>
      <circle cx="12" cy="12" r="9" />
      <path d="M12 8v5l3 2" />
    </>,
    p,
  )

export const Chevron = ({ dir = 'right', ...p }: P & { dir?: 'left' | 'right' }) =>
  svg(<path d={dir === 'left' ? 'M15 6l-6 6 6 6' : 'M9 6l6 6-6 6'} />, { width: 1.7, ...p })

// ---- Badge medallion line-art, keyed by DB `icon` field ----
const BADGE_PATHS: Record<string, React.ReactNode> = {
  baguette: (
    <>
      <ellipse cx="12" cy="12" rx="9" ry="3.6" transform="rotate(-32 12 12)" />
      <path d="M8 13.5l1.4-2M11 11.5l1.4-2M14 9.5l1.4-2" />
    </>
  ),
  eye: (
    <>
      <path d="M2 12s4-6.5 10-6.5S22 12 22 12s-4 6.5-10 6.5S2 12 2 12z" />
      <circle cx="12" cy="12" r="2.6" />
    </>
  ),
  book: (
    <>
      <path d="M12 6.5C10 5 7 4.5 4 5.5v12c3-1 6-.5 8 1 2-1.5 5-2 8-1v-12c-3-1-6-.5-8 1z" />
      <path d="M12 6.5v12" />
    </>
  ),
  mixer: (
    <>
      <path d="M4 11h16v3a6 6 0 0 1-6 6h-4a6 6 0 0 1-6-6z" />
      <path d="M12 11V4M9 6.5h6" />
    </>
  ),
  seal: (
    <>
      <circle cx="12" cy="9.5" r="5.5" />
      <path d="M8.5 14l-1 7 4.5-2.4L16.5 21l-1-7" />
    </>
  ),
  apron: (
    <path d="M9 4a3 3 0 0 0 6 0M8 4.5C5 5.5 4.2 8 4 11h4M16 4.5C19 5.5 19.8 8 20 11h-4M8 10v8a2 2 0 0 0 2 2h4a2 2 0 0 0 2-2v-8" />
  ),
  toque: (
    <path d="M7 13a4 4 0 0 1-1-7.8A4 4 0 0 1 13 3.4 4 4 0 0 1 18 5.2 4 4 0 0 1 17 13M7 13v5a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1v-5" />
  ),
  quill: <path d="M20 4C11 6 6.5 11.5 5.5 20M20 4c-.4 8-5 12.5-12.5 13.8M11.5 13H8.5" />,
  key: (
    <>
      <circle cx="8" cy="12" r="3.8" />
      <path d="M11.8 12H21M18 12v3M15 12v2.2" />
    </>
  ),
}

export const BadgeIcon = ({ name, ...p }: P & { name: string }) =>
  svg(BADGE_PATHS[name] ?? BADGE_PATHS.baguette, { width: 1.4, ...p })

// ---- Document icons ----
const DOC_PATHS: Record<string, React.ReactNode> = {
  file: (
    <>
      <path d="M7 3h7l4 4v14H7z" />
      <path d="M14 3v4h4" />
    </>
  ),
  help: (
    <>
      <circle cx="12" cy="12" r="9" />
      <path d="M9.5 9.5a2.5 2.5 0 0 1 4.5 1.5c0 1.5-2 2-2 3M12 17h.01" />
    </>
  ),
  'file-lines': (
    <>
      <path d="M7 3h7l4 4v14H7z" />
      <path d="M10 13h5M10 16h3" />
    </>
  ),
  'file-list': (
    <>
      <path d="M7 3h7l4 4v14H7z" />
      <path d="M10 11h5M10 14h5M10 17h3" />
    </>
  ),
}

export const DocIcon = ({ name, ...p }: P & { name: string }) =>
  svg(DOC_PATHS[name] ?? DOC_PATHS.file, { width: 1.5, ...p })
