import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { programsService } from '@/features/programs/api/programs.service'

const NOTHING = { programs: [], faculties: [], schemes: [] }

/**
 * The programmes the person may read, the colleges and departments they are
 * under, and the grading schemes there are. The programmes' page keeps them;
 * the students', the study plans' and the requirements' pages read them here.
 */
export const useProgramsStore = defineStore('programs', () => {
  const programs = shallowRef([])
  const faculties = shallowRef([])
  const schemes = shallowRef([])

  const { initialized, loading, loadError, refresh, ensureInitialized } = useShelf(
    programsService.getRegister,
    (register) => {
      programs.value = register.programs
      faculties.value = register.faculties
      schemes.value = register.schemes
    },
    NOTHING,
  )

  function put(row) {
    programs.value = [...programs.value.filter((one) => one.id !== row.id), row].sort((a, b) =>
      a.code.localeCompare(b.code),
    )
    return row
  }

  /** Each of these throws what the API refused, for the caller to say. */
  const saveProgram = async (id, body) =>
    put(await (id ? programsService.updateProgram(id, body) : programsService.createProgram(body)))

  const setOpen = async (id, isOpen) =>
    put(await programsService.updateProgram(id, { is_active: isOpen }))

  async function removeProgram(id) {
    await programsService.deleteProgram(id)
    programs.value = programs.value.filter((one) => one.id !== id)
  }

  return {
    programs,
    faculties,
    schemes,
    initialized,
    loading,
    loadError,
    refresh,
    ensureInitialized,
    saveProgram,
    setOpen,
    removeProgram,
  }
})
