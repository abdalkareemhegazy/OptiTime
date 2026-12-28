import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { scheduleVersionsService } from '@/features/schedule-versions/api/scheduleVersions.service'
import { actionError, KEY } from '@/features/schedule-versions/lib/versions'
import { useAuthStore } from '@/store/auth.store'

/**
 * A version's conflicts and quality (Phase 6, step 8), as its last check kept
 * them and made again when its lectures have changed since: the quality out
 * of 100 rule by rule, and every conflict typed, with the soft ones that were
 * set aside and why.
 *
 * @param {() => string} versionId  the version they are on, read when needed
 * @param {{ onChange?: (fields: object) => void }} options  told what the
 *   version's own fields now are (its quality and its open soft conflicts),
 *   so the screen's card follows
 */
export function useVersionConflicts(versionId, { onChange } = {}) {
  const { t } = useI18n()
  const toast = useToast()

  const data = ref(null)
  const loading = ref(false)
  const checking = ref(false)
  const error = ref('')
  let loadedFor = ''

  function reset() {
    data.value = null
    error.value = ''
    loadedFor = ''
  }

  function tell() {
    if (!data.value) return
    onChange?.({
      quality_score: data.value.quality?.score ?? null,
      soft_conflicts_count: data.value.conflicts.filter(
        (item) => item.severity === 'soft' && item.status === 'open',
      ).length,
    })
  }

  /** Loads them once per version; `again` checks the version's lectures now. */
  async function load({ force = false, again = false } = {}) {
    const id = versionId()
    if (!id) {
      reset()
      return
    }
    if (!force && !again && loadedFor === id && data.value) return
    if (again) checking.value = true
    else loading.value = true
    error.value = ''
    try {
      const [answer, names] = await Promise.all([
        scheduleVersionsService.conflicts(id, { again }),
        scheduleVersionsService.names(id),
      ])
      if (versionId() !== id) return
      data.value = { ...answer, names }
      loadedFor = id
      tell()
      if (again) toast.success(t(`${KEY}.quality.checked`))
    } catch (failure) {
      if (versionId() !== id) return
      if (again) toast.error(actionError(failure, 'quality'))
      else error.value = actionError(failure, 'quality')
    } finally {
      loading.value = false
      checking.value = false
    }
  }

  function mark(key, fields) {
    if (!data.value) return
    data.value = {
      ...data.value,
      conflicts: data.value.conflicts.map((item) =>
        item.key === key ? { ...item, ...fields } : item,
      ),
    }
    tell()
  }

  /** Sets a soft conflict aside with the reason; the list says so at once. */
  async function ignore(conflict, reason) {
    const id = versionId()
    if (!id) return
    try {
      const ignored = await scheduleVersionsService.ignoreConflict(id, conflict, reason)
      const me = useAuthStore().user
      mark(conflict.key, {
        status: 'ignored',
        note: ignored.note ?? reason,
        ignored_at: ignored.ignored_at ?? new Date().toISOString(),
        ignored_by: me
          ? { id: `${me.id}`, name: me.full_name ?? me.name ?? '', name_en: me.name_en ?? '' }
          : null,
      })
      toast.success(t('pages.timetableStudio.conflicts.aside.saved'))
    } catch (failure) {
      toast.error(actionError(failure, 'quality'))
      throw failure
    }
  }

  async function restore(conflict) {
    const id = versionId()
    if (!id) return
    try {
      await scheduleVersionsService.restoreConflict(id, conflict.key)
      mark(conflict.key, { status: 'open', note: null, ignored_at: null, ignored_by: null })
      toast.success(t('pages.timetableStudio.conflicts.aside.restored'))
    } catch (failure) {
      toast.error(actionError(failure, 'quality'))
      throw failure
    }
  }

  return { data, loading, checking, error, load, reset, ignore, restore }
}
