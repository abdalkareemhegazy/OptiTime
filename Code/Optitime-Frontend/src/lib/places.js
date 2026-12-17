import { localName, text } from '@/lib/names'

/**
 * Where each department is, by its id: its name and code, its college and
 * the college's colour, and whether both are switched on. The registers of
 * people, programmes and specialities name a row's place with it.
 */
export function placesOf(faculties, locale) {
  const places = new Map()
  for (const faculty of faculties) {
    for (const department of faculty.departments) {
      places.set(department.id, {
        departmentName: localName(department, locale),
        departmentCode: text(department.code),
        facultyId: faculty.id,
        facultyName: localName(faculty, locale),
        facultyColor: faculty.color ?? '',
        active: faculty.is_active && department.is_active,
      })
    }
  }
  return places
}
