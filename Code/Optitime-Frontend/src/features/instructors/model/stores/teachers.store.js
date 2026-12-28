import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { instructorsService } from '@/features/instructors/api/instructors.service'

const NOTHING = { faculties: [], specializations: [], term: null, options: null, teachers: [] }

/**
 * The teachers the person may read, the colleges and departments they are
 * filed under, the specializations, the term whose weeks are collected, and
 * what a teaching profile may hold: what the teachers' page keeps.
 */
export const useTeachersStore = defineStore('teachers', () => {
  const faculties = shallowRef([])
  const specializations = shallowRef([])
  const term = shallowRef(null)
  const options = shallowRef(null)
  const teachers = shallowRef([])

  const { initialized, loading, loadError, refresh, ensureInitialized } = useShelf(
    instructorsService.getRegister,
    (register) => {
      faculties.value = register.faculties
      specializations.value = register.specializations
      term.value = register.term
      options.value = register.options
      teachers.value = register.teachers
    },
    NOTHING,
  )

  return {
    faculties,
    specializations,
    term,
    options,
    teachers,
    initialized,
    loading,
    loadError,
    refresh,
    ensureInitialized,
  }
})
