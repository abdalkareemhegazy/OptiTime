/**
 * How each of a semester's seven phases looks: its icon and its colour. The
 * colours run from the quiet of planning, through the busy middle of the
 * term, to the grey of a closed one.
 */

const PHASE_LOOK = {
  planning: { icon: 'bi bi-lightbulb', tone: '#64748b' },
  scheduling: { icon: 'bi bi-grid-3x3-gap', tone: '#6366f1' },
  registration: { icon: 'bi bi-person-plus', tone: '#0284c7' },
  in_progress: { icon: 'bi bi-book', tone: '#0d9488' },
  exams: { icon: 'bi bi-pencil-square', tone: '#d97706' },
  grading: { icon: 'bi bi-journal-check', tone: '#7c3aed' },
  closed: { icon: 'bi bi-lock', tone: '#475569' },
}

export function phaseLook(status) {
  return PHASE_LOOK[status] ?? PHASE_LOOK.planning
}
