import { useI18n } from 'vue-i18n'
import { groupOptions } from '@/lib/groupOptions'
import { useLookupsStore } from '@/store/lookups.store'
import { localName } from '@/lib/names'

/**
 * The headings every dropdown shares (see `groupOptions`), in the reading
 * language: a department under its college, a course or a teacher under
 * their department, a room under its building, a building under its campus.
 *
 * A department's college is read from the reference data every signed-in
 * person has, so the same list looks the same on every page and for every
 * role. It is asked for when the page opens, so a list drawn later (a rule
 * added, a dialog opened) has its headings at once; the server answers `304`
 * when nothing changed.
 *
 * Call it in a component's setup, and use what it returns inside a
 * `computed`, which then follows the reference data and the reading language.
 */
export function useOptionGroups() {
  const { locale, t } = useI18n()
  const lookups = useLookupsStore()
  lookups.ensureLoaded()

  /** A name in the reading language, falling back to the other one. */
  function nameOf(entity) {
    const ar = String(entity?.name_ar ?? '').trim()
    const en = String(entity?.name_en ?? '').trim()
    return locale.value === 'ar' ? ar || en : en || ar
  }

  /** "CODE · Name", as the pickers of buildings and rooms read. */
  function placeLabel(entity) {
    return [String(entity?.code ?? '').trim(), nameOf(entity)].filter(Boolean).join(' · ')
  }

  /** Any list, under the headings `how.heading` gives. */
  function groupChoices(items, how) {
    return groupOptions(items, { locale: locale.value, other: t('common.groups.other'), ...how })
  }

  /** The college a department belongs to, by the department's id; '' when unknown. */
  function collegeOf(departmentId) {
    lookups.ensureLoaded()
    return localName(lookups.facultyOfDepartment(departmentId))
  }

  /** A department's name by its id; '' when unknown. */
  function departmentName(departmentId) {
    lookups.ensureLoaded()
    return localName(lookups.departmentById.get(String(departmentId ?? '')), locale.value)
  }

  /** Departments (`{ id, name }` unless `how` says otherwise) under their college. */
  function byCollege(items, how = {}) {
    const departmentId = how.departmentId ?? how.value ?? ((item) => item.id)
    return groupChoices(items, {
      value: (item) => item.id,
      label: (item) => item.name,
      ...how,
      heading: (item) => collegeOf(departmentId(item)),
    })
  }

  /** Buildings under their campus, each as "CODE · Name". */
  function byCampus(buildings, campuses, how = {}) {
    const campusById = new Map((campuses ?? []).map((campus) => [String(campus.id), campus]))
    const campusId = how.campusId ?? ((building) => building.campus_id)
    return groupChoices(buildings, {
      value: (building) => building.id,
      label: placeLabel,
      ...how,
      heading: (building) => nameOf(campusById.get(String(campusId(building) ?? ''))),
    })
  }

  /** Rooms under their building, each as "CODE · Name". */
  function byBuilding(rooms, buildings, how = {}) {
    const buildingById = new Map((buildings ?? []).map((row) => [String(row.id), row]))
    return groupChoices(rooms, {
      value: (room) => room.id,
      label: placeLabel,
      ...how,
      heading: (room) => {
        const building = room.building ?? buildingById.get(String(room.building_id ?? ''))
        return nameOf(building) || String(building?.code ?? '')
      },
    })
  }

  return { groupChoices, byCollege, byCampus, byBuilding, collegeOf, departmentName, nameOf }
}
