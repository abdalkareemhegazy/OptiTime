import { reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { scheduleVersionsService } from '@/features/schedule-versions/api/scheduleVersions.service'
import {
  actionError,
  KEY,
  refusedChecklist,
  seatingProblems,
  versionLabel,
  versionTitle,
} from '@/features/schedule-versions/lib/versions'
import { apiErrorCode } from '@/lib/apiErrors'

const CALLS = {
  submit: (id, note) => scheduleVersionsService.submit(id, note),
  withdraw: (id) => scheduleVersionsService.withdraw(id),
  return: (id, note) => scheduleVersionsService.returnVersion(id, note),
  approve: (id, note) => scheduleVersionsService.approve(id, note),
  publish: (id, note) => scheduleVersionsService.publish(id, note),
}

const TOASTS = {
  submit: 'submitted',
  withdraw: 'withdrawn',
  return: 'returned',
  approve: 'approved',
  publish: 'published',
}

/**
 * The steps of a version's workflow, each asked for in a dialog before it
 * is taken (Phase 6, step 5): submitting runs the checklist first and shows
 * it; publishing says what the version replaces; a refusal stays in the
 * dialog with the checklist or the seating problems behind it.
 *
 * @param {{ onDone?: (kind: string, result: object) => void|Promise<void>, prepare?: (kind: string) => Promise<boolean> }} options
 *   `onDone` is told what was decided; `prepare` runs first (the board saves
 *   its unsaved changes) and stops the step by answering false
 */
export function useVersionDecisions({ onDone, prepare } = {}) {
  const { t } = useI18n()
  const toast = useToast()

  const decision = reactive({
    open: false,
    kind: 'submit',
    version: null,
    busy: false,
    error: '',
    checklist: null,
    checking: false,
    problems: [],
    replaces: [],
    scopeClash: false,
  })

  function reset(kind, version) {
    Object.assign(decision, {
      open: true,
      kind,
      version,
      busy: false,
      error: '',
      checklist: null,
      checking: false,
      problems: [],
      replaces: [],
      scopeClash: false,
    })
  }

  /** Opens the dialog for one step; submitting runs the checklist as it opens. */
  async function ask(kind, version) {
    if (!version?.id || !CALLS[kind]) return
    reset(kind, version)
    if (kind === 'publish') {
      try {
        const full = version.replaces ? version : await scheduleVersionsService.show(version.id)
        decision.replaces = (full.replaces ?? []).map((item) => versionLabel(item))
        decision.scopeClash = Boolean(full.scope_clash)
      } catch {
        // Publishing still says what it does; the server decides what it replaces.
      }
    }
    if (kind === 'submit') {
      if (prepare && !(await prepare(kind))) {
        decision.open = false
        return
      }
      await runCheck()
    }
  }

  /** The checklist, run now, for the dialog to show. */
  async function runCheck() {
    if (!decision.version?.id) return
    decision.checking = true
    decision.error = ''
    try {
      const { checklist } = await scheduleVersionsService.check(decision.version.id)
      decision.checklist = checklist
    } catch (error) {
      decision.error = actionError(error, 'check')
    } finally {
      decision.checking = false
    }
  }

  async function confirm(note = '') {
    const { kind, version } = decision
    if (!version?.id || decision.busy) return false
    decision.busy = true
    decision.error = ''
    decision.problems = []
    try {
      const result = await CALLS[kind](version.id, note)
      const saved = kind === 'publish' ? result.version : result
      decision.open = false
      toast.success(
        t(`${KEY}.toasts.${TOASTS[kind]}`, { name: versionTitle(saved?.id ? saved : version) }),
      )
      await onDone?.(kind, kind === 'publish' ? result : { version: saved })
      return true
    } catch (error) {
      const checklist = refusedChecklist(error)
      if (checklist) decision.checklist = checklist
      const problems = seatingProblems(error)
      if (apiErrorCode(error) === 'SCH_SEATING_PROBLEMS' && problems.length) {
        decision.error = t(`${KEY}.errors.seating`)
        decision.problems = problems
      } else {
        decision.error = actionError(error, kind)
      }
      return false
    } finally {
      decision.busy = false
    }
  }

  function close() {
    if (!decision.busy) decision.open = false
  }

  return { decision, ask, confirm, close, runCheck }
}
