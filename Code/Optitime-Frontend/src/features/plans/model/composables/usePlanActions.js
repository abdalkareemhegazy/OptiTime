import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { plansService } from '@/features/plans/api/plans.service'
import { planErrorKey } from '@/features/plans/lib/planErrors'
import { usePlansStore } from '@/features/plans/model/stores/plans.store'

const KEY = 'pages.plans'

/**
 * Approving a draft, archiving an approved plan and deleting a draft, each
 * asked first and saying how it went. What the server answers is the page.
 *
 * @param {{ plan: import('vue').ShallowRef<any> }} page
 */
export function usePlanActions({ plan }) {
  const { t } = useI18n()
  const toast = useToast()
  const router = useRouter()
  const store = usePlansStore()

  /** What is being asked: 'activate', 'archive' or 'delete'. */
  const asking = ref('')
  const busy = ref(false)
  const error = ref('')

  /** The plan approved for the same programme and year, which approving this one retires. */
  const replaces = computed(() => {
    const { id, effective_from_year: year, versions = [] } = plan.value ?? {}
    return (
      versions.find(
        (one) => one.id !== id && one.status === 'active' && one.effective_from_year === year,
      ) ?? null
    )
  })

  function ask(what) {
    asking.value = what
    error.value = ''
  }

  async function confirm() {
    if (busy.value) return
    const { id, code } = plan.value
    busy.value = true
    error.value = ''
    try {
      if (asking.value === 'delete') {
        await plansService.remove(id)
        toast.success(t(`${KEY}.toasts.deleted`, { code }))
        asking.value = ''
        router.replace({ name: 'study-plans' })
      } else {
        const answer = await plansService[asking.value](id)
        plan.value = answer
        const replaced = answer.replaced?.code
        toast.success(
          t(`${KEY}.toasts.${replaced ? 'replacing' : asking.value}`, { code, old: replaced }),
        )
        asking.value = ''
      }
      store.refresh()
    } catch (problem) {
      error.value = t(planErrorKey(problem, 'action'))
    } finally {
      busy.value = false
    }
  }

  return { asking, busy, error, replaces, ask, confirm, cancel: () => (asking.value = '') }
}
