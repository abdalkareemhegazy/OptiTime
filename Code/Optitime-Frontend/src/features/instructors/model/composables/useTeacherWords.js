import { useI18n } from 'vue-i18n'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.teachers'
/** What a teacher's record may lack of their teaching; the rest is of their own record. */
const TEACHING = {
  academic_rank: `${KEY}.facts.rank`,
  specialization: `${KEY}.facts.specialization`,
  degrees: `${KEY}.file.degrees.title`,
}

/** A teacher's values said in words, the same in the table, the cards and the details. */
export function useTeacherWords() {
  const { t } = useI18n()
  const counted = useCounted()

  /** The hours they carry this term of the most agreed: «12 ساعة من 16». */
  const load = ({ hours, max }) =>
    t(`${KEY}.loadOf`, { hours: counted(`${KEY}.hours`, hours, { zero: true }), max })
  const sections = ({ sections: count }) => counted(`${KEY}.sections`, count, { zero: true })
  const courses = ({ courses: count }) => counted(`${KEY}.courses`, count, { zero: true })
  const week = ({ week: status }) => t(`${KEY}.week.${status}`)
  const rank = ({ rank: key }) => (key ? t(`pages.teachingProfile.ranks.${key}`) : '')
  /** What their record lacks, by name: «الرتبة، الشهادات، الهاتف». */
  const missing = ({ missing: fields }) =>
    fields
      .map((field) => t(TEACHING[field] ?? `pages.people.fields.${field}`))
      .join(t('pages.people.comma'))

  return { t, counted, load, sections, courses, week, rank, missing }
}
