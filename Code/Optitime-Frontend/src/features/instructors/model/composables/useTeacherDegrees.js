import { computed, ref } from 'vue'
import { MAX_DEGREES, nextDegree, yearOf } from '@/features/instructors/lib/teacherDegrees'

/**
 * A teacher's degrees as their file edits them: a line each, one open at a
 * time, a new one open as it is added. What the server refused of a degree is
 * let go once it is changed, and of all of them once one is taken off, since
 * their places move.
 *
 * @param {object} draft the file's draft, holding `degrees`
 * @param {import('vue').ShallowRef<Record<string, string>>} refused by field
 */
export function useTeacherDegrees(draft, refused) {
  const open = ref('')
  const forget = (gone) =>
    (refused.value = Object.fromEntries(
      Object.entries(refused.value).filter(([field]) => !gone(field)),
    ))

  function add() {
    if (draft.degrees.length >= MAX_DEGREES) return
    const row = nextDegree(draft.degrees)
    draft.degrees = [...draft.degrees, row]
    open.value = row.key
  }

  function set(key, field, value) {
    const at = draft.degrees.findIndex((row) => row.key === key)
    draft.degrees = draft.degrees.map((row) =>
      row.key === key ? { ...row, [field]: field === 'year' ? yearOf(value) : value } : row,
    )
    forget((name) => name === `degrees.${at}.${field}`)
  }

  function remove(key) {
    draft.degrees = draft.degrees.filter((row) => row.key !== key)
    forget((name) => name.startsWith('degrees.'))
  }

  /** Opens the first degree something is wrong with. */
  function showWrong(fields) {
    const field = fields.find((name) => name.startsWith('degrees.'))
    if (field) open.value = draft.degrees[Number(field.split('.')[1])]?.key ?? open.value
  }

  return {
    open,
    full: computed(() => (draft.degrees?.length ?? 0) >= MAX_DEGREES),
    add,
    set,
    remove,
    toggle: (key) => (open.value = open.value === key ? '' : key),
    showWrong,
  }
}
