import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { plansService } from '@/features/plans/api/plans.service'

const NOTHING = { faculties: [], programs: [], plans: [] }

/**
 * The programmes the person may read with all their study plans, and the
 * colleges and departments they are under: the plans' page keeps them, and a
 * plan's form reads them for what a new one is called.
 */
export const usePlansStore = defineStore('plans', () => {
  const faculties = shallowRef([])
  const programs = shallowRef([])
  const plans = shallowRef([])

  const { initialized, loading, loadError, refresh, ensureInitialized } = useShelf(
    plansService.getRegister,
    (register) => {
      faculties.value = register.faculties
      programs.value = register.programs
      plans.value = register.plans
    },
    NOTHING,
  )

  return { faculties, programs, plans, initialized, loading, loadError, refresh, ensureInitialized }
})
