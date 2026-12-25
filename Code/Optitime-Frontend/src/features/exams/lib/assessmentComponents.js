/**
 * What a subject's grade is made of: its components, each counting for its
 * weight out of 100 and entered out of its own maximum.
 *
 * Every mark used to be four fixed parts of 25. A subject now has the parts
 * the university gives it — theory 20, practical 30, attendance 10 and a final
 * exam of 40, say — and the total is the sum of mark ÷ maximum × weight.
 */

export const MAX_COMPONENTS = 12
export const MAX_MARK = 1000
export const MAX_NAME = 100

/**
 * Each kind of component, with the icon and colour it is drawn with (`pale`
 * takes dark ink on it). Its names are data, in both languages: a component
 * made of it is called by them until it is given its own.
 */
export const COMPONENT_TYPES = Object.freeze([
  {
    value: 'theory',
    name_ar: 'نظري',
    name_en: 'Theory',
    icon: 'bi bi-book',
    tone: 'var(--ot-brand-600)',
  },
  {
    value: 'lab',
    name_ar: 'عملي',
    name_en: 'Practical',
    icon: 'bi bi-cpu',
    tone: 'var(--ot-emerald)',
  },
  {
    value: 'oral',
    name_ar: 'شفهي',
    name_en: 'Oral',
    icon: 'bi bi-mic',
    tone: 'var(--ot-violet)',
  },
  {
    value: 'attendance',
    name_ar: 'حضور',
    name_en: 'Attendance',
    icon: 'bi bi-person-check',
    tone: 'var(--ot-brand-300)',
    pale: true,
  },
  {
    value: 'participation',
    name_ar: 'مشاركة',
    name_en: 'Participation',
    icon: 'bi bi-chat-dots',
    tone: 'var(--ot-cyan-soft)',
    pale: true,
  },
  {
    value: 'quiz',
    name_ar: 'اختبار قصير',
    name_en: 'Quiz',
    icon: 'bi bi-patch-question',
    tone: 'var(--ot-brand-400)',
  },
  {
    value: 'assignment',
    name_ar: 'وظائف',
    name_en: 'Assignments',
    icon: 'bi bi-journal-text',
    tone: 'var(--ot-cyan)',
  },
  {
    value: 'project',
    name_ar: 'مشروع',
    name_en: 'Project',
    icon: 'bi bi-kanban',
    tone: 'var(--ot-brand-500)',
  },
  {
    value: 'presentation',
    name_ar: 'عرض تقديمي',
    name_en: 'Presentation',
    icon: 'bi bi-easel',
    tone: 'var(--ot-pink)',
  },
  {
    value: 'midterm',
    name_ar: 'امتحان منتصف الفصل',
    name_en: 'Midterm exam',
    icon: 'bi bi-hourglass-split',
    tone: 'var(--ot-seal)',
  },
  {
    value: 'final',
    name_ar: 'الامتحان النهائي',
    name_en: 'Final exam',
    icon: 'bi bi-flag',
    tone: 'var(--ot-brand-800)',
  },
  {
    value: 'other',
    name_ar: 'غير ذلك',
    name_en: 'Other',
    icon: 'bi bi-three-dots',
    tone: 'var(--ot-text-faint)',
  },
])

const TYPE_BY_VALUE = new Map(COMPONENT_TYPES.map((row) => [row.value, row]))

export function typeOf(value) {
  return TYPE_BY_VALUE.get(value) ?? TYPE_BY_VALUE.get('other')
}

export function numberOf(value) {
  const n = Number(value)
  return Number.isFinite(n) ? n : null
}

/** Trailing zeros off: 25, 12.5, 33.33. */
export function formatNumber(value) {
  const n = Number(value)
  if (!Number.isFinite(n)) return ''
  return `${Math.round(n * 100) / 100}`
}

/** A component as the screens read it. */
export function normalizeComponent(raw) {
  return {
    id: `${raw?.id ?? ''}`,
    name_ar: `${raw?.name_ar ?? ''}`,
    name_en: `${raw?.name_en ?? ''}`,
    type: `${raw?.type ?? 'other'}`,
    weight: numberOf(raw?.weight) ?? 0,
    max_mark: numberOf(raw?.max_mark) ?? 0,
    is_final_exam: Boolean(raw?.is_final_exam),
    marks: Number(raw?.marks) || 0,
    highest: raw?.highest === null || raw?.highest === undefined ? null : Number(raw.highest),
  }
}

/**
 * A student's total from their marks: each component's mark over its
 * maximum, times its weight. Complete once every component has a mark.
 *
 * @param {Array} components
 * @param {Record<string, number|null>} marks component id → mark
 */
export function totalOf(components, marks) {
  let total = 0
  let marked = 0
  for (const component of components) {
    const value = marks?.[component.id]
    if (value === null || value === undefined || value === '') continue
    const mark = Number(value)
    if (!Number.isFinite(mark)) continue
    marked += 1
    total += (mark / Math.max(0.01, component.max_mark)) * component.weight
  }
  return {
    total: Math.round(Math.min(100, total) * 100) / 100,
    marked,
    complete: components.length > 0 && marked === components.length,
  }
}

export function weightsTotal(rows) {
  const sum = rows.reduce((total, row) => total + (numberOf(row.weight) ?? 0), 0)
  return Math.round(sum * 100) / 100
}

/**
 * The strip a set is drawn as: each component as wide as its weight, in
 * order, in its type's colour. Short of 100 leaves a gap; over 100 is squeezed.
 */
export function stripOf(rows) {
  const total = Math.max(100, weightsTotal(rows))
  return rows.map((row) => {
    const type = typeOf(row.type)
    const weight = numberOf(row.weight) ?? 0
    return {
      key: row.key ?? row.id ?? row.name_en,
      type: row.type,
      tone: type.tone,
      pale: Boolean(type.pale),
      icon: type.icon,
      weight,
      width: Math.max(0, (weight / total) * 100),
      name_ar: row.name_ar,
      name_en: row.name_en,
      is_final_exam: Boolean(row.is_final_exam),
    }
  })
}
