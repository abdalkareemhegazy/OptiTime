import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { semestersService } from '@/features/semesters/api/semesters.service'
import { sayMoment } from '@/features/semesters/lib/windows'
import { localName } from '@/lib/names'

const KEY = 'pages.semestersManagement.myTurn'

/**
 * The signed-in student's registration turn, read once the page opens: when
 * their registration opens for the term whose registration is open or next,
 * and with which group. Said as one line; nothing when there is no turn to
 * tell of, or it is over.
 */
export function useMyRegistration() {
  const { t, locale } = useI18n()
  const registration = ref(null)

  onMounted(async () => {
    try {
      registration.value = await semestersService.getMyRegistration()
    } catch {
      registration.value = null
    }
  })

  const turn = computed(() => {
    const row = registration.value
    if (!row || row.state === 'closed') return null
    const term = localName(row.semester)
    const group = row.group
      ? (locale.value === 'ar' ? row.group.name_ar : row.group.name_en) || ''
      : ''
    const at = sayMoment(row.opens_at, locale.value)
    const until = sayMoment(row.closes_at, locale.value)
    let text
    if (row.state === 'open') text = t(`${KEY}.open`, { term, until })
    else if (group) text = t(`${KEY}.withGroup`, { term, at, group })
    else if (row.staggered) text = t(`${KEY}.lastTurn`, { term, at })
    else text = t(`${KEY}.opens`, { term, at })
    return { state: row.state, text }
  })

  return { registration, turn }
}
