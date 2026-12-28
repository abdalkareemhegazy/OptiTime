import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { keptFirst } from '@/api/fresh'
import { scheduleVersionsService } from '@/features/schedule-versions/api/scheduleVersions.service'
import { actionError, KEY } from '@/features/schedule-versions/lib/versions'

/** Open ones first, then the newest: the order the server lists them in. */
function ordered(list) {
  return [...list].sort(
    (a, b) =>
      Number(a.resolved) - Number(b.resolved) ||
      String(b.created_at ?? '').localeCompare(String(a.created_at ?? '')),
  )
}

/**
 * A version's review comments (Phase 6, step 5), for whichever screen shows
 * them: the versions page's panel, the approvals page, the board's drawer.
 *
 * @param {() => string} versionId  the version they are on, read when needed
 * @param {{ onChange?: (openDelta: number) => void }} options  told how the
 *   count of open comments moved, so the screen's own count follows
 */
export function useVersionComments(versionId, { onChange } = {}) {
  const { t } = useI18n()
  const toast = useToast()

  const comments = ref([])
  const loading = ref(false)
  const busy = ref('')
  let loadedFor = ''

  async function load(force = false) {
    const id = versionId()
    if (!id) {
      comments.value = []
      loadedFor = ''
      return
    }
    if (!force && loadedFor === id) return
    loading.value = true
    try {
      await keptFirst(
        (get) => scheduleVersionsService.comments(id, get),
        (found) => {
          if (versionId() !== id) return
          comments.value = ordered(found)
          loadedFor = id
          loading.value = false
        },
      )
    } catch (error) {
      toast.error(actionError(error, 'comments'))
    } finally {
      loading.value = false
    }
  }

  /** @returns {Promise<boolean>} whether it was saved */
  async function add({ body, lectureId = null }) {
    const id = versionId()
    if (!id || busy.value) return false
    busy.value = 'add'
    try {
      const comment = await scheduleVersionsService.addComment(id, body, lectureId)
      comments.value = ordered([comment, ...comments.value])
      onChange?.(1)
      toast.success(t(`${KEY}.toasts.commented`))
      return true
    } catch (error) {
      toast.error(actionError(error, 'comment'))
      return false
    } finally {
      busy.value = ''
    }
  }

  async function resolve(comment, resolved) {
    if (!comment?.id || busy.value) return false
    busy.value = `resolve:${comment.id}`
    try {
      const saved = await scheduleVersionsService.resolveComment(comment.id, resolved)
      comments.value = ordered(comments.value.map((item) => (item.id === saved.id ? saved : item)))
      onChange?.(resolved ? -1 : 1)
      toast.success(t(`${KEY}.toasts.${resolved ? 'resolved' : 'reopened'}`))
      return true
    } catch (error) {
      toast.error(actionError(error, 'comment'))
      return false
    } finally {
      busy.value = ''
    }
  }

  async function remove(comment) {
    if (!comment?.id || busy.value) return false
    busy.value = `remove:${comment.id}`
    try {
      await scheduleVersionsService.deleteComment(comment.id)
      comments.value = comments.value.filter((item) => item.id !== comment.id)
      if (!comment.resolved) onChange?.(-1)
      toast.success(t(`${KEY}.toasts.commentDeleted`))
      return true
    } catch (error) {
      toast.error(actionError(error, 'comment'))
      return false
    } finally {
      busy.value = ''
    }
  }

  function reset() {
    comments.value = []
    loadedFor = ''
  }

  return { comments, loading, busy, load, add, resolve, remove, reset }
}
