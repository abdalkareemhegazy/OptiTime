import { defineStore } from 'pinia'
import { ref } from 'vue'
import { GENERATION_STORAGE_KEY } from '@/constants/storageKeys'

const IDLE = Object.freeze({
  active: false,
  algorithm: '',
  jobId: '',
  status: 'queued',
  progress: 0,
  message: '',
})

/** After a day the server has long finished a run, or failed it. */
const A_DAY = 24 * 60 * 60 * 1000

const numberOr = (value, fallback) =>
  value !== null && value !== undefined && Number.isFinite(Number(value)) ? Number(value) : fallback

/**
 * The timetable being generated, followed from any page: the server goes on
 * with it when the board is left, and the pill in the top bar leads back.
 */
export const useGenerationStore = defineStore('generation', () => {
  const run = ref({ ...IDLE })

  function start(algorithm) {
    run.value = { ...IDLE, active: true, algorithm: `${algorithm || 'genetic'}`.toLowerCase() }
  }

  function update(news = {}) {
    const last = run.value
    if (!last.active) return
    run.value = {
      ...last,
      jobId: news.jobId ?? last.jobId,
      status: `${news.status || last.status || 'queued'}`.toLowerCase(),
      progress: Math.max(0, Math.min(100, numberOr(news.progress, last.progress))),
      queuePosition: Math.max(0, numberOr(news.queuePosition, last.queuePosition ?? 0)),
      // What the engine is doing, said by the run itself (Phase 6, step 7):
      // its movement, the best penalty yet and that penalty over time.
      phase: news.phase ?? last.phase ?? '',
      best: numberOr(news.best, last.best ?? null),
      live: Array.isArray(news.live) ? news.live : (last.live ?? []),
      engine: news.engine && typeof news.engine === 'object' ? news.engine : (last.engine ?? null),
      // Only a message the caller gave is kept. The status is put into words
      // where it is shown, so it follows the language on screen.
      message: news.message ?? '',
    }
  }

  function finish() {
    run.value = { ...IDLE }
  }

  /** Keeps a run this person started, to be picked up after a reload; null forgets it. */
  function remember(job) {
    try {
      if (job) window.localStorage.setItem(GENERATION_STORAGE_KEY, JSON.stringify(job))
      else window.localStorage.removeItem(GENERATION_STORAGE_KEY)
    } catch {
      // Storage unavailable (private mode): it is still followed for this visit.
    }
  }

  /** The run this person started earlier in this browser, if it may still be going. */
  function remembered(userId) {
    try {
      const job = JSON.parse(window.localStorage.getItem(GENERATION_STORAGE_KEY) || 'null')
      const going = job?.jobId && Date.now() - Number(job.startedAt || 0) < A_DAY
      return going && job.userId === userId ? job : null
    } catch {
      return null
    }
  }

  return { run, start, update, finish, remember, remembered }
})
