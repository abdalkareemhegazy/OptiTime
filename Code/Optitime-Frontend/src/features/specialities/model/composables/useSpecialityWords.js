import { useI18n } from 'vue-i18n'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.specialities'

/** A speciality's values in words, as its table, its cards and its details say them. */
export function useSpecialityWords() {
  const { t, locale } = useI18n()
  const counted = useCounted()

  return {
    t,
    locale,
    counted,
    teachers: (view) => counted(`${KEY}.teachers`, view.teachers, { zero: true }),
    /** Whether its teachers can teach: their accounts on, some off, or all. */
    accounts(view) {
      if (!view.teachers) return ''
      if (view.off === view.teachers) return t(`${KEY}.allOff`)
      return view.off ? counted(`${KEY}.someOff`, view.off) : t(`${KEY}.allOn`)
    },
    /** The department most of its teachers are in. */
    place(view) {
      const first = view.where[0]
      if (!first) return t(`${KEY}.nowhere`)
      return first.departmentName || t(`${KEY}.noDepartment`)
    },
    /** How many other departments, or the college of the only one. */
    others: (view) =>
      view.where.length > 1
        ? counted(`${KEY}.moreDepartments`, view.where.length - 1)
        : (view.where[0]?.facultyName ?? ''),
    sections: (view) => counted(`${KEY}.sections`, view.sections, { zero: true }),
    lectures: (view) => counted(`${KEY}.lectures`, view.lectures, { zero: true }),
  }
}
