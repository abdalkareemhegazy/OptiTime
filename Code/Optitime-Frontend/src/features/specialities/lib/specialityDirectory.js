/**
 * The specialities directory, as this page reasons about it.
 *
 * A speciality is a heading teaching staff stand under, and the database
 * deletes an instructor the moment their speciality goes — taking their
 * sections, their lectures and the marks on them. So every row leads with the
 * people on it rather than with its own name, and a speciality nobody teaches
 * under is the only one that can simply be deleted.
 */

/** Codes are identifiers; the server trims them and keeps up to 50 characters. */
export const CODE_PATTERN = /^.{1,50}$/u
export const MAX_NAME_LENGTH = 150

function text(value) {
  return String(value ?? '').trim()
}

export function localizedName(entity, locale) {
  if (!entity) return ''
  const own = text(locale === 'ar' ? entity.name_ar : entity.name_en)
  return own || text(locale === 'ar' ? entity.name_en : entity.name_ar) || text(entity.code)
}

/**
 * Where a speciality stands.
 *
 * stranded — switched off, yet people still teach under it: no new instructor
 *            can be put here, and the ones already here are stuck under a
 *            heading the screens no longer offer.
 * staffed  — in use, as intended.
 * empty    — offered, but nobody teaches under it yet.
 * retired  — switched off and empty, which is what switching off is for.
 */
export function stateOf({ isActive, instructors }) {
  if (!isActive) return instructors > 0 ? 'stranded' : 'retired'
  return instructors > 0 ? 'staffed' : 'empty'
}

/** Everything a card, the editor header and the delete dialog show. */
export function decorateSpeciality(row, { locale } = {}) {
  const instructors = Number(row?.instructors_count) || 0
  const active = Number(row?.active_instructors_count) || 0
  const isActive = row?.is_active !== false
  const state = stateOf({ isActive, instructors })

  return {
    id: row?.id ?? '',
    row,
    code: text(row?.code),
    name: localizedName(row, locale),
    altName: text(locale === 'ar' ? row?.name_en : row?.name_ar),
    isActive,
    instructors,
    activeInstructors: active,
    offInstructors: Math.max(0, instructors - active),
    // The share of its staff with a live account, for the bar on the card.
    staffedPercent: instructors ? Math.round((active / instructors) * 100) : 0,
    sections: Number(row?.sections_count) || 0,
    lectures: Number(row?.lectures_count) || 0,
    graded: Number(row?.graded_count) || 0,
    state,
    // Deleting it would take its teaching staff with it, so it has to be a move.
    needsMove: instructors > 0,
    // Nobody here can teach: every account under it is switched off.
    allStaffOff: instructors > 0 && active === 0,
  }
}

const SORTERS = {
  code: (a, b) => a.code.localeCompare(b.code, undefined, { numeric: true }),
  name: (a, b) => a.name.localeCompare(b.name) || a.code.localeCompare(b.code),
  staff: (a, b) => b.instructors - a.instructors || a.name.localeCompare(b.name),
  sections: (a, b) => b.sections - a.sections || a.name.localeCompare(b.name),
}

/**
 * @param {{ query?: string, state?: string, sort?: string }} options
 *   state: all | staffed | empty | retired | stranded
 */
export function filterSpecialities(views, { query = '', state = 'all', sort = 'code' } = {}) {
  const needle = query.trim().toLowerCase()

  const result = views.filter((view) => {
    if (state !== 'all' && view.state !== state) return false
    if (!needle) return true
    return [view.code, view.name, view.altName].some((value) =>
      String(value || '')
        .toLowerCase()
        .includes(needle),
    )
  })

  return result.sort(SORTERS[sort] || SORTERS.code)
}

export function directoryTotals(views) {
  return views.reduce(
    (totals, view) => ({
      all: totals.all + 1,
      active: totals.active + (view.isActive ? 1 : 0),
      staffed: totals.staffed + (view.state === 'staffed' ? 1 : 0),
      empty: totals.empty + (view.state === 'empty' ? 1 : 0),
      retired: totals.retired + (view.state === 'retired' ? 1 : 0),
      stranded: totals.stranded + (view.state === 'stranded' ? 1 : 0),
      instructors: totals.instructors + view.instructors,
      activeInstructors: totals.activeInstructors + view.activeInstructors,
      sections: totals.sections + view.sections,
    }),
    {
      all: 0,
      active: 0,
      staffed: 0,
      empty: 0,
      retired: 0,
      stranded: 0,
      instructors: 0,
      activeInstructors: 0,
      sections: 0,
    },
  )
}

/**
 * Where the staff of one speciality could be moved: the switched-on ones, since
 * the server refuses to move anybody onto a speciality that is switched off.
 */
export function moveTargets(views, currentId) {
  return views
    .filter((view) => view.id !== currentId && view.isActive)
    .map((view) => ({
      id: view.id,
      code: view.code,
      name: view.name,
      instructors: view.instructors,
    }))
    .sort((a, b) => a.name.localeCompare(b.name))
}
